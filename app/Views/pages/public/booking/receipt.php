<?php
/** @var array $p */
$paid = $p['payment_status'] === 'paid';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Receipt <?= e($p['receipt_number']) ?> — Ambasa Liner</title>
<style>
  body { font-family: "Segoe UI", Arial, sans-serif; background:#f4f6f8; margin:0; padding:30px; color:#0b1624; }
  .ticket { max-width:420px; margin:0 auto; background:#fff; border:1px solid #e4e8ec; border-radius:14px; padding:30px; }
  .ticket h1 { font-size:1.1rem; margin:0 0 2px; }
  .ticket .sub { color:#55697d; font-size:0.82rem; margin:0 0 20px; }
  .row { display:flex; justify-content:space-between; padding:9px 0; border-bottom:1px dashed #e4e8ec; font-size:0.88rem; }
  .row span:first-child { color:#55697d; }
  .row span:last-child { font-weight:700; text-align:right; }
  .status { display:inline-block; margin-top:16px; padding:6px 14px; border-radius:999px; font-size:0.76rem; font-weight:700; }
  .status.paid { background:rgba(22,163,74,0.12); color:#157a53; }
  .status.pending { background:rgba(217,119,6,0.12); color:#b06a16; }
  .thanks { margin-top:22px; text-align:center; color:#55697d; font-size:0.85rem; }
  .brand { text-align:center; font-weight:800; letter-spacing:0.05em; color:#1f6fe0; margin-bottom:6px; }
  .dl { display:block; text-align:center; margin-top:18px; }
  .dl a { display:inline-block; padding:10px 20px; border-radius:8px; background:#1f6fe0; color:#fff; font-weight:700; font-size:0.85rem; text-decoration:none; }
</style>
</head>
<body>
  <div class="ticket">
    <div class="brand">AMBASA LINER</div>
    <h1><?= e($p['passenger_name']) ?></h1>
    <p class="sub">Receipt No. <?= e($p['receipt_number']) ?></p>

    <div class="row"><span>Route</span><span><?= e($p['origin']) ?> &rsaquo; <?= e($p['destination']) ?></span></div>
    <div class="row"><span>Bus</span><span><?= e($p['bus_name']) ?><?= !empty($p['plate_number']) ? ' (' . e($p['plate_number']) . ')' : '' ?></span></div>
    <?php if (!empty($p['driver_name'])): ?>
      <div class="row"><span>Driver</span><span><?= e($p['driver_name']) ?></span></div>
    <?php endif; ?>
    <div class="row"><span>Travel date</span><span><?= e(date('d M Y', strtotime($p['travel_date']))) ?></span></div>
    <div class="row"><span>Departure</span><span><?= e(date('H:i', strtotime($p['departure_time']))) ?></span></div>
    <div class="row"><span>Seat</span><span><?= e($p['seat_label'] ?? $p['seat_number']) ?></span></div>
    <div class="row"><span>Fare</span><span>KES <?= money($p['amount']) ?></span></div>
    <?php if ($p['mpesa_receipt']): ?>
      <div class="row"><span>M-Pesa Ref</span><span><?= e($p['mpesa_receipt']) ?></span></div>
    <?php endif; ?>

    <div style="text-align:center;">
      <span class="status <?= $paid ? 'paid' : 'pending' ?>"><?= $paid ? 'PAID' : 'PAY AT OFFICE' ?></span>
    </div>

    <div class="dl">
      <a href="/book/receipt/<?= e($p['receipt_number']) ?>?download=pdf">Download PDF</a>
    </div>

    <p class="thanks">Thank you for travelling with Ambasa Liner. Safe journey!</p>
  </div>
</body>
</html>
