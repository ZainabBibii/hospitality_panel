<?php
require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";

// Filters (optional)
$search = $_GET['search'] ?? '';
$state_filter = $_GET['state'] ?? '';
$lga_filter = $_GET['lga'] ?? '';

// Build WHERE conditions
$where = ["u.role = 3"]; // Only agents
$params = [];

if (!empty($search)) {
    $where[] = "u.full_name LIKE :search";
    $params['search'] = "%$search%";
}
if (!empty($state_filter)) {
    $where[] = "u.state_id = :state_id";
    $params['state_id'] = $state_filter;
}
if (!empty($lga_filter)) {
    $where[] = "u.lga_id = :lga_id";
    $params['lga_id'] = $lga_filter;
}

$where_sql = implode(" AND ", $where);

// Fetch agents
$stmt = $db->prepare("
    SELECT 
        u.full_name,
        u.email,
        u.phone,
        st.name AS state,
        lg.name AS lga,
        COUNT(sv.id) AS total_submissions,
        SUM(CASE WHEN sv.status = 'approved' THEN 1 ELSE 0 END) AS approved,
        SUM(CASE WHEN sv.status = 'pending' THEN 1 ELSE 0 END) AS pending,
        SUM(CASE WHEN sv.status = 'rejected' THEN 1 ELSE 0 END) AS rejected
    FROM users u
    LEFT JOIN states st ON st.id = u.state_id
    LEFT JOIN lgas lg ON lg.id = u.lga_id
    LEFT JOIN services sv ON sv.agent_id = u.id
    WHERE $where_sql
    GROUP BY u.id
    ORDER BY u.id DESC
");
$stmt->execute($params);
$agents = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Set headers for download
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename=agents_export_' . date('Y-m-d') . '.csv');

// Open output stream
$output = fopen('php://output', 'w');

// Column headers
fputcsv($output, [
    'Full Name', 'Email', 'Phone', 'State', 'LGA', 
    'Total Submissions', 'Approved', 'Pending', 'Rejected'
]);

// Output data
foreach ($agents as $agent) {
    fputcsv($output, [
        $agent['full_name'],
        $agent['email'],
        $agent['phone'],
        $agent['state'],
        $agent['lga'],
        $agent['total_submissions'],
        $agent['approved'],
        $agent['pending'],
        $agent['rejected']
    ]);
}

fclose($output);
exit;
