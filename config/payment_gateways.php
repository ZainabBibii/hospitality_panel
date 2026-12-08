<?php
/**
 * DisNaija – payment gateway helpers (Paystack, Flutterwave, Stripe, PayPal).
 * Gateway keys live in the payment_gateways table (Super Admin → Payment Settings).
 */

function gateway_config(PDO $db, string $gateway): ?array
{
    $stmt = $db->prepare("SELECT * FROM payment_gateways WHERE LOWER(gateway) = ? AND status = 'active' LIMIT 1");
    $stmt->execute([strtolower($gateway)]);
    $config = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$config) {
        return null;
    }
    $extra = json_decode($config['extra_config'] ?? '{}', true);
    $config['extra'] = is_array($extra) ? $extra : [];
    return $config;
}

function gateway_http(string $method, string $url, string $secret, ?array $body = null): array
{
    $curl = curl_init($url);
    $options = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_CONNECTTIMEOUT => 15,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_HTTPHEADER => [
            "Authorization: Bearer $secret",
            "Content-Type: application/json",
            "Accept: application/json",
        ],
    ];
    if ($body !== null) {
        $options[CURLOPT_POSTFIELDS] = json_encode($body);
    }
    curl_setopt_array($curl, $options);

    $raw = curl_exec($curl);
    $http = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
    $error = curl_error($curl);
    curl_close($curl);

    if ($raw === false) {
        throw new RuntimeException('Payment gateway unreachable: ' . $error);
    }

    $json = json_decode($raw, true);
    return ['http' => $http, 'body' => is_array($json) ? $json : []];
}

/**
 * Starts a checkout. Returns ['url' => checkout URL, 'gateway_reference' => id to verify with].
 */
function gateway_initialize(PDO $db, string $gateway, array $booking, string $email, string $returnBase): array
{
    $config = gateway_config($db, $gateway);
    if (!$config) {
        throw new RuntimeException('This payment method is not available.');
    }

    $secret = (string) $config['secret_key'];
    $currency = $config['extra']['currency'] ?? ($gateway === 'stripe' || $gateway === 'paypal' ? 'USD' : 'NGN');
    $reference = $booking['booking_reference'];
    $amount = (float) $booking['total_amount'];
    $successUrl = $returnBase . '/success?reference=' . urlencode($reference);
    $cancelUrl = $returnBase . '/cancel?reference=' . urlencode($reference);
    $description = 'Room booking ' . $reference;

    switch ($gateway) {
        case 'paystack':
            $res = gateway_http('POST', 'https://api.paystack.co/transaction/initialize', $secret, [
                'email' => $email,
                'amount' => (int) round($amount * 100),
                'currency' => $currency,
                'reference' => $reference,
                'callback_url' => $successUrl,
                'metadata' => ['booking_reference' => $reference],
            ]);
            if (empty($res['body']['data']['authorization_url'])) {
                throw new RuntimeException($res['body']['message'] ?? 'Paystack could not start the payment.');
            }
            return ['url' => $res['body']['data']['authorization_url'], 'gateway_reference' => $reference];

        case 'flutterwave':
            $res = gateway_http('POST', 'https://api.flutterwave.com/v3/payments', $secret, [
                'tx_ref' => $reference,
                'amount' => $amount,
                'currency' => $currency,
                'redirect_url' => $successUrl,
                'customer' => ['email' => $email],
                'customizations' => ['title' => 'DisNaija room booking', 'description' => $description],
            ]);
            if (empty($res['body']['data']['link'])) {
                throw new RuntimeException($res['body']['message'] ?? 'Flutterwave could not start the payment.');
            }
            return ['url' => $res['body']['data']['link'], 'gateway_reference' => $reference];

        case 'stripe':
            require_once __DIR__ . '/../vendor/autoload.php';
            \Stripe\Stripe::setApiKey($secret);
            $session = \Stripe\Checkout\Session::create([
                'mode' => 'payment',
                'payment_method_types' => ['card'],
                'customer_email' => $email,
                'client_reference_id' => $reference,
                'line_items' => [[
                    'price_data' => [
                        'currency' => strtolower($currency),
                        'product_data' => ['name' => $description],
                        'unit_amount' => (int) round($amount * 100),
                    ],
                    'quantity' => 1,
                ]],
                'success_url' => $successUrl . '&session_id={CHECKOUT_SESSION_ID}',
                'cancel_url' => $cancelUrl,
                'metadata' => ['booking_reference' => $reference],
            ]);
            return ['url' => $session->url, 'gateway_reference' => $session->id];

        case 'paypal':
            $business = $config['extra']['client_id'] ?? $config['public_key'] ?? null;
            if (!$business) {
                throw new RuntimeException('PayPal is not fully configured.');
            }
            $url = 'https://www.paypal.com/cgi-bin/webscr?' . http_build_query([
                'cmd' => '_xclick',
                'business' => $business,
                'item_name' => $description,
                'invoice' => $reference,
                'amount' => number_format($amount, 2, '.', ''),
                'currency_code' => $currency,
                'return' => $successUrl,
                'cancel_return' => $cancelUrl,
            ]);
            return ['url' => $url, 'gateway_reference' => $reference];
    }

    throw new RuntimeException('Unsupported payment method.');
}

/**
 * Confirms with the gateway that the booking was paid in full.
 * Returns 'paid', 'pending' (cannot be confirmed automatically yet) or 'failed'.
 */
function gateway_verify(PDO $db, array $booking): string
{
    $gateway = strtolower((string) $booking['payment_gateway']);
    $config = gateway_config($db, $gateway);
    if (!$config) {
        return 'pending';
    }

    $secret = (string) $config['secret_key'];
    $expectedMinor = (int) round((float) $booking['total_amount'] * 100);

    switch ($gateway) {
        case 'paystack':
            $res = gateway_http('GET', 'https://api.paystack.co/transaction/verify/' . rawurlencode($booking['booking_reference']), $secret);
            $data = $res['body']['data'] ?? [];
            if (($data['status'] ?? '') === 'success' && (int) ($data['amount'] ?? 0) >= $expectedMinor) {
                return 'paid';
            }
            return in_array($data['status'] ?? '', ['failed', 'abandoned', 'reversed'], true) ? 'failed' : 'pending';

        case 'flutterwave':
            $res = gateway_http('GET', 'https://api.flutterwave.com/v3/transactions/verify_by_reference?tx_ref=' . rawurlencode($booking['booking_reference']), $secret);
            $data = $res['body']['data'] ?? [];
            if (($data['status'] ?? '') === 'successful' && (float) ($data['amount'] ?? 0) >= (float) $booking['total_amount']) {
                return 'paid';
            }
            return ($data['status'] ?? '') === 'failed' ? 'failed' : 'pending';

        case 'stripe':
            require_once __DIR__ . '/../vendor/autoload.php';
            \Stripe\Stripe::setApiKey($secret);
            $session = \Stripe\Checkout\Session::retrieve((string) $booking['payment_reference']);
            if ($session->payment_status === 'paid' && (int) $session->amount_total >= $expectedMinor) {
                return 'paid';
            }
            return $session->status === 'expired' ? 'failed' : 'pending';

        case 'paypal':
            // Classic PayPal checkout cannot be verified server-side without IPN;
            // the owner/admin confirms these from the bookings dashboard.
            return 'pending';
    }

    return 'pending';
}
