<?php

require_once "../../config/db.php";
require_once "../helpers/response.php";
require_once "../helpers/mailer.php";

/* =====================================================
   VALIDATE SERVICE ID
===================================================== */

$serviceId = $_POST['service_id'] ?? null;

if (!$serviceId) {

    jsonResponse(
        false,
        "Service ID required"
    );

    exit;
}

/* =====================================================
   FETCH SERVICE
===================================================== */

$stmt = $db->prepare("
    SELECT *
    FROM services
    WHERE id = ?
    LIMIT 1
");

$stmt->execute([
    $serviceId
]);

$service = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$service) {

    jsonResponse(
        false,
        "Service not found"
    );

    exit;
}

/* =====================================================
   VALIDATE IMAGES
===================================================== */

$stmt = $db->prepare("
    SELECT COUNT(*)
    FROM service_images
    WHERE service_id = ?
");

$stmt->execute([
    $serviceId
]);

$imageCount = (int)$stmt->fetchColumn();

if ($imageCount <= 0) {

    jsonResponse(
        false,
        "Upload at least one image"
    );

    exit;
}

/* =====================================================
   VALIDATE FACILITIES
===================================================== */

$stmt = $db->prepare("
    SELECT COUNT(*)
    FROM service_facilities
    WHERE service_id = ?
");

$stmt->execute([
    $serviceId
]);

$facilityCount = (int)$stmt->fetchColumn();

if ($facilityCount <= 0) {

    jsonResponse(
        false,
        "Add at least one facility"
    );

    exit;
}

/* =====================================================
   FETCH CLASSIFICATION RULES
===================================================== */

$stmt = $db->prepare("
    SELECT
        id,
        max_score,
        weight
    FROM classification_rules
    WHERE category_id = ?
    AND (
        state_id = ?
        OR state_id IS NULL
    )
    AND status = 1
");

$stmt->execute([
    $service['category_id'],
    $service['state_id']
]);

$rules = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (empty($rules)) {

    jsonResponse(
        false,
        "No classification rules found"
    );

    exit;
}

/* =====================================================
   CALCULATE TOTAL SCORE
===================================================== */

$totalScore = 0;

$maxScore = 0;

foreach ($rules as $rule) {

    $stmtScore = $db->prepare("
        SELECT score
        FROM service_scores
        WHERE service_id = ?
        AND rule_id = ?
        LIMIT 1
    ");

    $stmtScore->execute([
        $serviceId,
        $rule['id']
    ]);

    $score = $stmtScore->fetchColumn();

    if ($score === false) {

        jsonResponse(
            false,
            "Complete all classification questions"
        );

        exit;
    }

    $totalScore += (
        $score * $rule['weight']
    );

    $maxScore += (
        $rule['max_score'] * $rule['weight']
    );
}

/* =====================================================
   PREVENT DIVISION ERROR
===================================================== */

if ($maxScore <= 0) {

    jsonResponse(
        false,
        "Invalid score configuration"
    );

    exit;
}

/* =====================================================
   CALCULATE PERCENTAGE
===================================================== */

$percentage = (
    $totalScore / $maxScore
) * 100;

/* =====================================================
   GENERATE STAR RATING
===================================================== */

$rating = 1;

if ($percentage >= 85) {

    $rating = 5;

} elseif ($percentage >= 70) {

    $rating = 4;

} elseif ($percentage >= 55) {

    $rating = 3;

} elseif ($percentage >= 40) {

    $rating = 2;
}

/* =====================================================
   GENERATE INVOICE NUMBER
===================================================== */

$invoiceNumber = $service['invoice_number'] ?? '';

if (empty($invoiceNumber)) {

    $invoiceNumber =
        "INV-" .
        strtoupper(
            substr(md5(time()), 0, 10)
        );
}

/* =====================================================
   FETCH REGISTRATION FEE
===================================================== */

$stmtRate = $db->prepare("
    SELECT fee_amount
    FROM standard_rate_chart
    WHERE star_category = ?
    LIMIT 1
");

$stmtRate->execute([
    $rating
]);

$rate = $stmtRate->fetch(PDO::FETCH_ASSOC);

$registrationFee = 0;

if (
    $rate &&
    isset($rate['fee_amount'])
) {

    $registrationFee =
        (float)$rate['fee_amount'];
}

/* =====================================================
   UPDATE SERVICE
===================================================== */

$stmt = $db->prepare("
    UPDATE services
    SET
        rating = :rating,
        registration_fee = :registration_fee,
        invoice_number = :invoice_number,
        status = 'submitted',
        questionnaire_completed = 1,
        submitted_at = NOW(),
        updated_at = NOW()
    WHERE id = :service_id
");

$stmt->execute([

    'rating' => $rating,

    'registration_fee' => $registrationFee,

    'invoice_number' => $invoiceNumber,

    'service_id' => $serviceId

]);

/* =====================================================
   FETCH OWNER
===================================================== */

$stmtOwner = $db->prepare("
    SELECT
        full_name,
        email
    FROM users
    WHERE id = ?
    LIMIT 1
");

$stmtOwner->execute([
    $service['owner_id']
]);

$owner = $stmtOwner->fetch(PDO::FETCH_ASSOC);

/* =====================================================
   FETCH AGENT
===================================================== */

$stmtAgent = $db->prepare("
    SELECT
        email
    FROM users
    WHERE id = ?
    LIMIT 1
");

$stmtAgent->execute([
    $service['agent_id']
]);

$agent = $stmtAgent->fetch(PDO::FETCH_ASSOC);

$agentEmail =
    $agent['email'] ?? null;

/* =====================================================
   SEND SUBMISSION EMAIL
===================================================== */

try {

    if (
        $owner &&
        !empty($owner['email'])
    ) {

        $submittedMail =
            sendServiceSubmittedEmail(

                $db,

                $owner['email'],

                $owner['full_name'],

                $service['business_name'],

                $invoiceNumber,

                $rating,

                date(
                    "F d, Y h:i A"
                )

            );

        if (!$submittedMail) {

            error_log(
                "Service submitted email failed"
            );
        }
    }

} catch (Exception $e) {

    error_log(
        "Service submit email error: " .
        $e->getMessage()
    );
}

/* =====================================================
   SEND BILLING EMAIL
===================================================== */

try {

    if (
        $owner &&
        !empty($owner['email'])
    ) {

        $billingMail =
            sendBillingMail(

                $serviceId,

                $owner['email'],

                $agentEmail,

                $service['business_name'],

                $rating,

                $rating,

                $registrationFee,

                date(
                    "F d, Y",
                    strtotime("+7 days")
                ),

                ""

            );

        if (!$billingMail) {

            error_log(
                "Billing email failed"
            );
        }
    }

} catch (Exception $e) {

    error_log(
        "Billing mail exception: " .
        $e->getMessage()
    );
}

/* =====================================================
   SUCCESS RESPONSE
===================================================== */

jsonResponse(
    true,
    "Service submitted successfully",
    [

        "service_id" => $serviceId,

        "invoice_number" => $invoiceNumber,

        "rating" => $rating,

        "amount" => $registrationFee,

        "percentage" => round(
            $percentage,
            2
        )

    ]
);