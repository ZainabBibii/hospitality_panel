<?php
// DEBUG MODE
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";
require __DIR__ . '/../../vendor/autoload.php'; // PhpSpreadsheet

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

// Fetch data
$totalServices = $db->query("SELECT COUNT(*) FROM services")->fetchColumn();
$totalUsers = $db->query("SELECT COUNT(*) FROM users")->fetchColumn();
$classRevenue = $db->query("SELECT IFNULL(SUM(amount),0) FROM transactions WHERE type='classification_fee'")->fetchColumn();
$commissionRevenue = $db->query("SELECT IFNULL(SUM(amount),0) FROM transactions WHERE type='commission'")->fetchColumn();
$totalRevenue = $classRevenue + $commissionRevenue;

$userRoleCounts = $db->query("SELECT role, COUNT(*) AS total FROM users GROUP BY role")->fetchAll(PDO::FETCH_KEY_PAIR);

// Create Spreadsheet
$spreadsheet = new Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();
$sheet->setTitle('Dashboard Report');

// Header
$sheet->setCellValue('A1', 'Metric');
$sheet->setCellValue('B1', 'Value');

// Data
$sheet->setCellValue('A2', 'Total Services');
$sheet->setCellValue('B2', $totalServices);

$sheet->setCellValue('A3', 'Total Users');
$sheet->setCellValue('B3', $totalUsers);

$sheet->setCellValue('A4', 'Super Admins');
$sheet->setCellValue('B4', $userRoleCounts[1] ?? 0);

$sheet->setCellValue('A5', 'State Admins');
$sheet->setCellValue('B5', $userRoleCounts[2] ?? 0);

$sheet->setCellValue('A6', 'Agents');
$sheet->setCellValue('B6', $userRoleCounts[3] ?? 0);

$sheet->setCellValue('A7', 'Business Owners');
$sheet->setCellValue('B7', $userRoleCounts[4] ?? 0);

$sheet->setCellValue('A8', 'Normal Users');
$sheet->setCellValue('B8', $userRoleCounts[5] ?? 0);

$sheet->setCellValue('A9', 'Commissions');
$sheet->setCellValue('B9', $commissionRevenue);

$sheet->setCellValue('A10', 'Total Revenue');
$sheet->setCellValue('B10', $totalRevenue);

// Auto-size columns
foreach (range('A', 'B') as $col) {
    $sheet->getColumnDimension($col)->setAutoSize(true);
}

// Output
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment;filename="dashboard-report.xlsx"');
header('Cache-Control: max-age=0');

$writer = new Xlsx($spreadsheet);
$writer->save('php://output');
exit;
