<?php
// DEBUG MODE
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";
require __DIR__ . '/../../vendor/autoload.php'; // PhpSpreadsheet

use TCPDF;

// Fetch data
$totalServices = $db->query("SELECT COUNT(*) FROM services")->fetchColumn();
$totalUsers = $db->query("SELECT COUNT(*) FROM users")->fetchColumn();
$classRevenue = $db->query("SELECT IFNULL(SUM(amount),0) FROM transactions WHERE type='classification_fee'")->fetchColumn();
$commissionRevenue = $db->query("SELECT IFNULL(SUM(amount),0) FROM transactions WHERE type='commission'")->fetchColumn();
$totalRevenue = $classRevenue + $commissionRevenue;

$userRoleCounts = $db->query("SELECT role, COUNT(*) AS total FROM users GROUP BY role")->fetchAll(PDO::FETCH_KEY_PAIR);

// Create PDF
$pdf = new TCPDF();
$pdf->SetCreator(PDF_CREATOR);
$pdf->SetAuthor('Admin');
$pdf->SetTitle('Dashboard Report');
$pdf->AddPage();

// Title
$pdf->SetFont('helvetica', 'B', 16);
$pdf->Cell(0, 10, 'Dashboard Report', 0, 1, 'C');
$pdf->Ln(5);

// Content
$pdf->SetFont('helvetica', '', 12);

$html = '<table border="1" cellpadding="5">
<tr><th>Metric</th><th>Value</th></tr>
<tr><td>Total Services</td><td>'.$totalServices.'</td></tr>
<tr><td>Total Users</td><td>'.$totalUsers.'</td></tr>
<tr><td>Super Admins</td><td>'.($userRoleCounts[1] ?? 0).'</td></tr>
<tr><td>State Admins</td><td>'.($userRoleCounts[2] ?? 0).'</td></tr>
<tr><td>Agents</td><td>'.($userRoleCounts[3] ?? 0).'</td></tr>
<tr><td>Business Owners</td><td>'.($userRoleCounts[4] ?? 0).'</td></tr>
<tr><td>Normal Users</td><td>'.($userRoleCounts[5] ?? 0).'</td></tr>
<tr><td>Commissions</td><td>₦'.number_format($commissionRevenue).'</td></tr>
<tr><td>Total Revenue</td><td>₦'.number_format($totalRevenue).'</td></tr>
</table>';

$pdf->writeHTML($html, true, false, true, false, '');

// Output PDF
$pdf->Output('dashboard-report.pdf', 'D');
exit;
