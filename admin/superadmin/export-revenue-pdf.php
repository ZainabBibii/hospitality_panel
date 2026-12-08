<?php
require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";
require_once "../../vendor/tcpdf/tcpdf.php";

$pdf = new TCPDF('L');
$pdf->SetFont('helvetica','',9);

/* =========================
   REVENUE SECTION
========================= */
$pdf->AddPage();
$pdf->writeHTML('<h2>Revenue Report</h2>');

$rows = $db->query("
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

$html = "<table border='1' cellpadding='4'><tr>
<th>Date</th><th>State</th><th>LGA</th><th>Agent</th>
<th>Business</th><th>Service</th><th>Revenue</th></tr>";

foreach ($rows as $r) {
    $html .= "<tr><td>".implode("</td><td>",$r)."</td></tr>";
}
$html .= "</table>";
$pdf->writeHTML($html);

/* =========================
   SERVICE SECTION + CHART
========================= */
$pdf->AddPage();
$pdf->writeHTML('<h2>Service Report</h2>');
$pdf->Image(
    $_SERVER['REQUEST_SCHEME'].'://'.$_SERVER['HTTP_HOST'].'chart-image.php?type=service',
    10, 25, 260, 90
);
$pdf->Ln(95);

/* =========================
   AGENT SECTION + CHART
========================= */
$pdf->AddPage();
$pdf->writeHTML('<h2>Agent Performance</h2>');
$pdf->Image(
    $_SERVER['REQUEST_SCHEME'].'://'.$_SERVER['HTTP_HOST'].'chart-image.php?type=agent',
    10, 25, 260, 90
);

$pdf->Output('reports.pdf','D');
exit;

