<?php
require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";

/* ===============================
   HEADERS (CSV DOWNLOAD)
================================ */
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename=commission-report-' . date('Y-m-d') . '.csv');

$output = fopen('php://output', 'w');

/* ===============================
   CSV COLUMN HEADERS
================================ */
fputcsv($output, [
    'Owner Name',
    'Business Name',
    'Business Type',
    'Total Services',
    'Total Revenue',
    'Commission Rate (%)',
    'Commission Owed',
    'Commission Paid',
    'Balance',
    'Last Payout',
    'Status'
]);

/* ===============================
   FILTERS (SAME AS PAGE)
================================ */
$where = ["u.role = 4"];
$params = [];

if (!empty($_GET['owner'])) {
    $where[] = "u.full_name LIKE :owner";
    $params[':owner'] = '%' . $_GET['owner'] . '%';
}
if (!empty($_GET['business'])) {
    $where[] = "u.business_name LIKE :business";
    $params[':business'] = '%' . $_GET['business'] . '%';
}
if (!empty($_GET['state']) && $_GET['state'] !== 'all') {
    $where[] = "u.state_id = :state";
    $params[':state'] = $_GET['state'];
}

$whereSql = implode(" AND ", $where);

/* ===============================
   MAIN QUERY
================================ */
$sql = "
SELECT 
    u.id AS owner_id,
    u.full_name AS owner_name,
    u.business_name,

    GROUP_CONCAT(DISTINCT sc.name SEPARATOR ', ') AS business_type,

    COUNT(DISTINCT s.id) AS total_services,

    (
        SELECT COALESCE(SUM(t.amount),0)
        FROM transactions t
        WHERE t.owner_id = u.id
          AND t.type = 'classification_fee'
          AND t.status = 'paid'
    ) AS total_revenue,

    COALESCE((
        SELECT cs.percentage
        FROM services s2
        JOIN commission_settings cs ON cs.category_id = s2.category_id
        WHERE s2.owner_id = u.id
        LIMIT 1
    ), 10) AS commission_rate,

    (
        SELECT COALESCE(SUM(p.amount),0)
        FROM payouts p
        WHERE p.owner_id = u.id
    ) AS paid,

    (
        SELECT MAX(p.payout_date)
        FROM payouts p
        WHERE p.owner_id = u.id
    ) AS last_payout

FROM users u
LEFT JOIN services s ON s.owner_id = u.id
LEFT JOIN service_categories sc ON sc.id = s.category_id
WHERE $whereSql
GROUP BY u.id
ORDER BY u.full_name ASC
";

$stmt = $db->prepare($sql);
$stmt->execute($params);

/* ===============================
   WRITE ROWS
================================ */
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {

    $commissionOwed = ($row['total_revenue'] * $row['commission_rate']) / 100;
    $balance = $commissionOwed - $row['paid'];

    $status = $balance <= 0 ? 'Paid' : 'Pending';

    fputcsv($output, [
        $row['owner_name'],
        $row['business_name'],
        $row['business_type'],
        $row['total_services'],
        number_format($row['total_revenue'], 2),
        $row['commission_rate'],
        number_format($commissionOwed, 2),
        number_format($row['paid'], 2),
        number_format($balance, 2),
        $row['last_payout'] ?: '-',
        $status
    ]);
}

fclose($output);
exit;
