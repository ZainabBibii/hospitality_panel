<?php
/**
 * Retired endpoint.
 *
 * This endpoint inserted bookings marked "paid" without any payment or login check.
 * Bookings are now created by api/payments/create_payment.php (pending, server-priced)
 * and confirmed by api/payments/verify_payment.php after the gateway confirms payment.
 */
require_once __DIR__ . "/../helpers/response.php";
jsonResponse(false, "This booking endpoint has been retired. Please update the DisNaija app.", null, 410);
