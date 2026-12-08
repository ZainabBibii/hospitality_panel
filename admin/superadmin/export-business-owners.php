<?php
require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";

// Fetch all business owners
$owners = $db->query("
    SELECT 
        u.id,
        u.full_name,
        u.username,
        u.email,
        u.phone,
        u.status,
        u.business_name,
        s.name AS state_name,
        l.name AS lga_name,
        COUNT(DISTINCT sv.id) AS services_count,
        GROUP_CONCAT(DISTINCT cat.name SEPARATOR ', ') AS business_type,
        u.created_at
    FROM users u
    LEFT JOIN states s ON s.id = u.state_id
    LEFT JOIN lgas l ON l.id = u.lga_id
    LEFT JOIN services sv ON sv.owner_id = u.id
    LEFT JOIN service_categories cat ON cat.id = sv.category_id
    WHERE u.role = 4
    GROUP BY u.id
    ORDER BY u.id DESC
")->fetchAll(PDO::FETCH_ASSOC);

// Set headers for CSV download
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename=business_owners_' . date('Y-m-d') . '.csv');

// Open output stream
$output = fopen('php://output', 'w');

// Column headers
fputcsv($output, [
    'ID', 'Full Name', 'Username', 'Email', 'Phone', 'Business Name',
    'State', 'LGA', 'Business Type', 'Number of Services', 'Status', 'Date Registered'
]);

// Output rows
foreach ($owners as $o) {
    fputcsv($output, [
        $o['id'],
        $o['full_name'],
        $o['username'],
        $o['email'],
        $o['phone'],
        $o['business_name'],
        $o['state_name'] ?: 'N/A',
        $o['lga_name'] ?: 'N/A',
        $o['business_type'] ?: 'N/A',
        $o['services_count'],
        $o['status'] ? 'Active' : 'Suspended',
        date('Y-m-d', strtotime($o['created_at']))
    ]);
}

fclose($output);
exit;
