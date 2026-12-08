<?php
require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";

/* =============================
   FETCH HISTORY FOR EXPORT
============================= */
$rows = $db->query("
    SELECT
        nl.created_at,
        nl.channel,
        nl.status,

        CONCAT(
            IF(st.name IS NULL, 'All States', st.name),
            ' / ',
            IF(lg.name IS NULL, 'All LGAs', lg.name),
            ' / ',
            IF(r.name IS NULL, 'All Users', r.name)
        ) AS audience,

        COUNT(u.id) AS recipients

    FROM notification_logs nl
    LEFT JOIN states st ON st.id = nl.state_id
    LEFT JOIN lgas lg ON lg.id = nl.lga_id
    LEFT JOIN roles r ON r.id = nl.role_id

    LEFT JOIN users u
        ON (nl.state_id IS NULL OR u.state_id = nl.state_id)
       AND (nl.lga_id IS NULL OR u.lga_id = nl.lga_id)
       AND (nl.role_id IS NULL OR u.role = nl.role_id)

    GROUP BY nl.id
    ORDER BY nl.created_at DESC
")->fetchAll(PDO::FETCH_ASSOC);

/* =============================
   FORCE CSV DOWNLOAD
============================= */
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename=notification-history.csv');

$output = fopen('php://output', 'w');

/* CSV HEADERS */
fputcsv($output, [
    'Date',
    'Channel',
    'Audience',
    'Status',
    'Recipients'
]);

/* CSV ROWS */
foreach ($rows as $r) {
    fputcsv($output, [
        date('Y-m-d', strtotime($r['created_at'])),
        strtoupper($r['channel']),
        $r['audience'],
        ucfirst($r['status']),
        $r['recipients']
    ]);
}

fclose($output);
exit;
