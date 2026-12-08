<?php
require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";
require_once "../../vendor/autoload.php";

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;

$spreadsheet = new Spreadsheet();

/* =========================
   SHEET 1 — REVENUE (RAW)
========================= */
$sheet1 = $spreadsheet->getActiveSheet();
$sheet1->setTitle('Revenue - All');

$sheet1->fromArray([
    'Date','State','LGA','Agent','Business','Service','Revenue'
], null, 'A1');

$revenueRows = $db->query("
    SELECT DATE(t.created_at), st.name, lg.name, u.full_name,
           s.business_name, c.name, t.amount
    FROM transactions t
    JOIN services s ON s.id=t.service_id
    JOIN users u ON u.id=s.agent_id
    JOIN service_categories c ON c.id=s.category_id
    JOIN states st ON st.id=s.state_id
    JOIN lgas lg ON lg.id=s.lga_id
    WHERE t.status='paid'
")->fetchAll(PDO::FETCH_NUM);

$sheet1->fromArray($revenueRows, null, 'A2');

/* =========================
   SHEET 2 — REVENUE SUMMARY
========================= */
$sheet2 = $spreadsheet->createSheet();
$sheet2->setTitle('Revenue Summary');

$row = 1;

/* Total Revenue */
$totalRevenue = $db->query("
    SELECT COALESCE(SUM(amount),0)
    FROM transactions
    WHERE status='paid'
")->fetchColumn();

$sheet2->setCellValue("A{$row}", "TOTAL REVENUE");
$sheet2->setCellValue("B{$row}", $totalRevenue);
$row += 2;

/* Revenue by State */
$sheet2->setCellValue("A{$row}", "Revenue by State");
$row++;

$sheet2->fromArray(['State','Revenue'], null, "A{$row}");
$row++;

$stateRevenue = $db->query("
    SELECT st.name, SUM(t.amount)
    FROM transactions t
    JOIN services s ON s.id=t.service_id
    JOIN states st ON st.id=s.state_id
    WHERE t.status='paid'
    GROUP BY st.id
")->fetchAll(PDO::FETCH_NUM);

$sheet2->fromArray($stateRevenue, null, "A{$row}");
$row += count($stateRevenue) + 2;

/* Revenue by Service */
$sheet2->setCellValue("A{$row}", "Revenue by Service Category");
$row++;

$sheet2->fromArray(['Category','Revenue'], null, "A{$row}");
$row++;

$categoryRevenue = $db->query("
    SELECT c.name, SUM(t.amount)
    FROM transactions t
    JOIN services s ON s.id=t.service_id
    JOIN service_categories c ON c.id=s.category_id
    WHERE t.status='paid'
    GROUP BY c.id
")->fetchAll(PDO::FETCH_NUM);

$sheet2->fromArray($categoryRevenue, null, "A{$row}");

/* =========================
   SHEET 3 — SERVICES (RAW)
========================= */
$sheet3 = $spreadsheet->createSheet();
$sheet3->setTitle('Services - All');

$sheet3->fromArray([
    'Date','State','LGA','Category','Agent','Fee','Status'
], null, 'A1');

$services = $db->query("
    SELECT DATE(s.created_at), st.name, lg.name,
           c.name, u.full_name, s.registration_fee, s.status
    FROM services s
    JOIN states st ON st.id=s.state_id
    JOIN lgas lg ON lg.id=s.lga_id
    JOIN service_categories c ON c.id=s.category_id
    JOIN users u ON u.id=s.agent_id
")->fetchAll(PDO::FETCH_NUM);

$sheet3->fromArray($services, null, 'A2');

/* =========================
   SHEET 4 — AGENT PERFORMANCE
========================= */
$sheet4 = $spreadsheet->createSheet();
$sheet4->setTitle('Agent Performance');

$row = 1;

$sheet4->setCellValue("A{$row}", "Agent Performance Summary");
$row += 2;

/* Agent → Services */
$sheet4->fromArray(['Agent','Total Services'], null, "A{$row}");
$row++;

$agentServices = $db->query("
    SELECT u.full_name, COUNT(s.id)
    FROM services s
    JOIN users u ON u.id=s.agent_id
    GROUP BY u.id
")->fetchAll(PDO::FETCH_NUM);

$sheet4->fromArray($agentServices, null, "A{$row}");
$row += count($agentServices) + 2;

/* Agent → Revenue */
$sheet4->fromArray(['Agent','Total Revenue'], null, "A{$row}");
$row++;

$agentRevenue = $db->query("
    SELECT u.full_name, SUM(t.amount)
    FROM transactions t
    JOIN services s ON s.id=t.service_id
    JOIN users u ON u.id=s.agent_id
    WHERE t.status='paid'
    GROUP BY u.id
")->fetchAll(PDO::FETCH_NUM);

$sheet4->fromArray($agentRevenue, null, "A{$row}");

/* =========================
   SHEET 5 — CHARTS
========================= */
$sheet5 = $spreadsheet->createSheet();
$sheet5->setTitle('Charts');

$serviceChart = new Drawing();
$serviceChart->setPath(
    'https://quickchart.io/chart?c=' . urlencode(json_encode([
        'type'=>'bar',
        'data'=>[
            'labels'=>array_column($categoryRevenue,0),
            'datasets'=>[['data'=>array_column($categoryRevenue,1)]]
        ]
    ]))
);
$serviceChart->setCoordinates('A1');
$serviceChart->setWorksheet($sheet5);

$agentChart = new Drawing();
$agentChart->setPath(
    'https://quickchart.io/chart?c=' . urlencode(json_encode([
        'type'=>'bar',
        'data'=>[
            'labels'=>array_column($agentServices,0),
            'datasets'=>[['data'=>array_column($agentServices,1)]]
        ]
    ]))
);
$agentChart->setCoordinates('A20');
$agentChart->setWorksheet($sheet5);

/* =========================
   OUTPUT
========================= */
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="Reports.xlsx"');

$writer = new Xlsx($spreadsheet);
$writer->save('php://output');
exit;
