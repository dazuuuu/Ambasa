<?php
/** @var array $rows, array $routes, string $tab, string $search, string $date, string $route, int $page, int $pages */
$tabs = [
    'active' => 'Active Bookings',
    'inactive' => 'Inactive Bookings',
    'reservations' => 'Reservation Bookings',
];
$channelBadge = fn($c) => '<span style="background:' . ($c === 'office' ? '#722ed1' : '#2f7bd6') . '; color:white; padding:2px 10px; border-radius:4px; font-size:0.76rem; font-weight:700; white-space:nowrap;">' . ($c === 'office' ? 'OFFICE' : 'ONLINE') . '</span>';
$payMethodLabel = function ($m, $mode = null) {
    $label = ['mpesa' => 'M-Pesa', 'cash' => 'Cash', 'manual' => 'Manual', 'pending' => '—'][$m] ?? ucfirst($m);
    if ($mode === 'paybill') $label .= ' (Paybill)';
    if ($mode === 'agent') $label .= ' (Agent)';
    return $label;
};
?>
<div class="admin-card">
  <div style="display:flex; align-items:flex-start; justify-content:space-between; flex-wrap:wrap; gap:12px; margin-bottom:10px;">
    <div>
      <div class="admin-card-title" style="margin:0;">Booking list</div>
      <p style="margin:4px 0 0; color:var(--admin-text-soft); font-size:0.86rem;">List of all bookings on the system from different channels.</p>
    </div>
    <a href="/admin/bookings" class="admin-btn" style="text-decoration:none; background:#7cb305;">Add a booking</a>
  </div>

  <nav style="display:flex; gap:20px; border-bottom:1px solid var(--admin-border); margin-bottom:16px; font-size:0.86rem;">
    <?php foreach ($tabs as $key => $label): ?>
      <a href="?tab=<?= e($key) ?>" style="padding:0 0 10px; text-decoration:none;
          color:<?= $tab === $key ? 'var(--admin-text)' : '#d33' ?>;
          border-bottom:<?= $tab === $key ? '2px solid var(--admin-text)' : '2px solid transparent' ?>;
          font-weight:<?= $tab === $key ? '600' : '400' ?>;"><?= e($label) ?></a>
    <?php endforeach; ?>
  </nav>

  <form method="get" style="display:flex; gap:10px; flex-wrap:wrap; align-items:end; justify-content:space-between; margin-bottom:16px;">
    <input type="hidden" name="tab" value="<?= e($tab) ?>">
    <?php if ($tab === 'reservations'): ?>
      <div style="display:flex; gap:10px; flex-wrap:wrap;">
        <div class="field" style="margin:0;">
          <label>Travel date</label>
          <input type="date" name="date" value="<?= e($date) ?>">
        </div>
        <div class="field" style="margin:0; min-width:220px;">
          <label>Route</label>
          <select name="route">
            <option value="">All routes</option>
            <?php foreach ($routes as $r): $val = $r['origin'].'|'.$r['destination']; ?>
              <option value="<?= e($val) ?>" <?= $route === $val ? 'selected' : '' ?>><?= e($r['origin']) ?> &rsaquo; <?= e($r['destination']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
    <?php endif; ?>
    <div style="display:flex; gap:8px; flex:1; min-width:240px; justify-content:flex-end;">
      <input type="text" name="q" value="<?= e($search) ?>" placeholder="Search by name, phone, seat, booking ID or PNR" style="flex:1; max-width:320px; padding:9px 12px; border:1px solid var(--admin-border); border-radius:4px;">
      <button type="submit" class="admin-btn">Search</button>
    </div>
  </form>

  <?php if (empty($rows)): ?>
    <p style="color:var(--admin-text-soft); font-size:0.88rem;">No bookings found.</p>
  <?php else: ?>
    <div style="overflow-x:auto;">
    <table style="width:100%; border-collapse:collapse; white-space:nowrap;">
      <thead>
        <tr style="text-align:left; font-size:0.72rem; letter-spacing:0.06em; text-transform:uppercase; color:var(--admin-text-soft);">
          <th style="padding:10px 8px; border-bottom:1px solid var(--admin-border);">Booking ID</th>
          <th style="padding:10px 8px; border-bottom:1px solid var(--admin-border);">Travel date</th>
          <th style="padding:10px 8px; border-bottom:1px solid var(--admin-border);">Pickup</th>
          <th style="padding:10px 8px; border-bottom:1px solid var(--admin-border);">Drop-off</th>
          <th style="padding:10px 8px; border-bottom:1px solid var(--admin-border);">Booking channel</th>
          <th style="padding:10px 8px; border-bottom:1px solid var(--admin-border);">Payment type</th>
          <th style="padding:10px 8px; border-bottom:1px solid var(--admin-border);">Payment status</th>
          <th style="padding:10px 8px; border-bottom:1px solid var(--admin-border);">Booked by</th>
          <th style="padding:10px 8px; border-bottom:1px solid var(--admin-border);">Status</th>
          <th style="padding:10px 8px; border-bottom:1px solid var(--admin-border);"></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($rows as $r): ?>
          <tr style="font-size:0.85rem;">
            <td style="padding:12px 8px; border-bottom:1px solid var(--admin-border);"><?= e($r['receipt_number']) ?></td>
            <td style="padding:12px 8px; border-bottom:1px solid var(--admin-border);"><?= e(date('M j, Y', strtotime($r['travel_date']))) ?></td>
            <td style="padding:12px 8px; border-bottom:1px solid var(--admin-border);"><?= e($r['pickup_point'] ?: $r['origin']) ?></td>
            <td style="padding:12px 8px; border-bottom:1px solid var(--admin-border);"><?= e($r['dropoff_point'] ?: $r['destination']) ?></td>
            <td style="padding:12px 8px; border-bottom:1px solid var(--admin-border);"><?= $channelBadge($r['channel']) ?></td>
            <td style="padding:12px 8px; border-bottom:1px solid var(--admin-border);"><?= e($payMethodLabel($r['payment_method'], $r['mpesa_mode'] ?? null)) ?></td>
            <?php $awaitingApproval = $r['payment_status']==='pending' && $r['channel']==='online'; ?>
            <td style="padding:12px 8px; border-bottom:1px solid var(--admin-border); color:<?= $r['payment_status']==='paid' ? 'inherit' : ($awaitingApproval ? '#e8a33d' : '#d33') ?>; font-weight:600;">
              <?= $r['payment_status']==='paid' ? 'Paid' : ($r['payment_status']==='failed' ? 'Failed' : ($awaitingApproval ? 'Awaiting approval' : 'Unpaid')) ?>
            </td>
            <td style="padding:12px 8px; border-bottom:1px solid var(--admin-border);"><?= e($r['booked_by_name'] ?: ($r['channel']==='online' ? 'Online' : '—')) ?></td>
            <td style="padding:12px 8px; border-bottom:1px solid var(--admin-border);"><?= $r['payment_status']==='failed' ? 'Inactive' : 'Active' ?></td>
            <td style="padding:12px 8px; border-bottom:1px solid var(--admin-border); text-align:right; white-space:nowrap;">
              <?php if ($awaitingApproval): ?>
                <form method="post" action="/admin/online-approvals/<?= e($r['group_token']) ?>/approve" style="display:inline;" onsubmit="return confirm('Confirm the Paybill payment has been received, then approve?');">
                  <?= csrf_field() ?>
                  <input type="hidden" name="redirect" value="<?= e($_SERVER['REQUEST_URI'] ?? '/admin/booking-list') ?>">
                  <button type="submit" class="admin-btn" style="width:auto; padding:5px 10px; font-size:0.78rem;">Approve</button>
                </form>
                <form method="post" action="/admin/online-approvals/<?= e($r['group_token']) ?>/reject" style="display:inline;" onsubmit="return confirm('Reject this booking? The seat(s) will be freed up.');">
                  <?= csrf_field() ?>
                  <input type="hidden" name="redirect" value="<?= e($_SERVER['REQUEST_URI'] ?? '/admin/booking-list') ?>">
                  <button type="submit" class="admin-logout" style="width:auto; padding:5px 10px; font-size:0.78rem; color:var(--admin-red, #d33);">Not received</button>
                </form>
              <?php endif; ?>
              <a href="/admin/bookings/ticket/<?= (int) $r['id'] ?>" style="color:#d33; text-decoration:underline;">View</a>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    </div>

    <?php if ($pages > 1): ?>
      <div style="display:flex; gap:6px; flex-wrap:wrap; margin-top:16px;">
        <?php
        $qs = fn($p) => '?' . http_build_query(['tab'=>$tab,'q'=>$search,'date'=>$date,'route'=>$route,'page'=>$p]);
        ?>
        <a href="<?= e($qs(1)) ?>" class="admin-logout" style="width:auto; padding:6px 12px; text-decoration:none;">First</a>
        <?php for ($p = max(1,$page-2); $p <= min($pages,$page+2); $p++): ?>
          <a href="<?= e($qs($p)) ?>" class="<?= $p===$page ? 'admin-btn' : 'admin-logout' ?>" style="width:auto; padding:6px 12px; text-decoration:none;"><?= $p ?></a>
        <?php endfor; ?>
        <a href="<?= e($qs($pages)) ?>" class="admin-logout" style="width:auto; padding:6px 12px; text-decoration:none;">Last</a>
      </div>
    <?php endif; ?>
  <?php endif; ?>
</div>
