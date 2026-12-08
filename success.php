<?php
/** Payment gateway return page (the mobile app intercepts this URL inside its web view). */
$reference = htmlspecialchars((string) ($_GET['reference'] ?? ''), ENT_QUOTES, 'UTF-8');
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Payment received – DisNaija</title>
<style>body{font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;background:#f5f7fb;display:flex;min-height:100vh;align-items:center;justify-content:center;margin:0}
.card{background:#fff;border-radius:16px;padding:32px;max-width:420px;text-align:center;box-shadow:0 10px 30px rgba(0,0,0,.06)}h1{font-size:22px;margin:12px 0}p{color:#555}</style></head>
<body><div class="card"><div style="font-size:48px">✅</div><h1>Payment received</h1>
<p>Return to the DisNaija app to see your booking confirmation.</p>
<?php if ($reference): ?><p><small>Booking reference: <b><?= $reference ?></b></small></p><?php endif; ?></div></body></html>
