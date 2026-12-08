<?php
require_once "../../config/db.php";

$type = $_GET['type'] ?? 'service';

if ($type === 'service') {
    $data = $db->query("
        SELECT c.name label, COUNT(*) total
        FROM services s
        JOIN service_categories c ON c.id=s.category_id
        GROUP BY c.id
    ")->fetchAll(PDO::FETCH_ASSOC);

    $labels = array_column($data,'label');
    $values = array_column($data,'total');

    $chart = [
        'type' => 'bar',
        'data' => [
            'labels' => $labels,
            'datasets' => [[
                'data' => $values,
                'backgroundColor' => 'rgba(59,130,246,0.5)',
                'borderColor' => '#3b82f6',
                'borderWidth' => 1
            ]]
        ]
    ];
}

if ($type === 'agent') {
    $data = $db->query("
        SELECT u.full_name label, COUNT(*) total
        FROM services s
        JOIN users u ON u.id=s.agent_id
        GROUP BY u.id
        ORDER BY total DESC
        LIMIT 5
    ")->fetchAll(PDO::FETCH_ASSOC);

    $labels = array_column($data,'label');
    $values = array_column($data,'total');

    $chart = [
        'type' => 'bar',
        'data' => [
            'labels' => $labels,
            'datasets' => [[
                'data' => $values,
                'backgroundColor' => 'rgba(16,185,129,0.5)',
                'borderColor' => '#10b981'
            ]]
        ]
    ];
}

$url = 'https://quickchart.io/chart?c=' . urlencode(json_encode($chart));
header('Content-Type: image/png');
readfile($url);
exit;
