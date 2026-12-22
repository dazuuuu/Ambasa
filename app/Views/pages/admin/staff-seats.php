<?php
/** @var array $rows, array $routes, string $date, string $route */
?>
<div class="admin-card">
  <div class="admin-card-title" style="margin-bottom:4px;">Seats list</div>
  <p style="color:var(--admin-text-soft); font-size:0.86rem; margin:0 0 16px;">List of all locked staff seats.</p>

  <form method="get" style="display:flex; gap:10px; flex-wrap:wrap; align-items:end; justify-content:flex-end; margin-bottom:18px;">
    <div class="field" style="margin:0;">
      <label>Travel date</label>
      <input type="date" name="date" value="<?= e($date) ?>">
    </div>
    <div class="field" style="margin:0; min-width:220px;">
      <label>Route</label>
      <select name="route">
        <option value="">---------</option>
        <?php foreach ($routes as $r): $val = $r['origin'].'|'.$r['destination']; ?>
          <option value="<?= e($val) ?>" <?= $route === $val ? 'selected' : '' ?>><?= e($r['origin']) ?> &rsaquo; <?= e($r['destination']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <button type="submit" class="admin-btn">Search</button>
  </form>

  <?php if (empty($rows)): ?>
    <p style="color:var(--admin-text-soft); font-size:0.88rem;">No seats are currently locked on an upcoming trip.</p>
  <?php else: ?>
    <div style="overflow-x:auto;">
    <table style="width:100%; border-collapse:collapse; white-space:nowrap;">
      <thead>
        <tr style="text-align:left; font-size:0.72rem; letter-spacing:0.06em; text-transform:uppercase; color:var(--admin-text-soft);">
          <th style="padding:10px 8px; border-bottom:1px solid var(--admin-border);">ID</th>
          <th style="padding:10px 8px; border-bottom:1px solid var(--admin-border);">Travel date</th>
          <th style="padding:10px 8px; border-bottom:1px solid var(--admin-border);">Trip</th>
          <th style="padding:10px 8px; border-bottom:1px solid var(--admin-border);">Schedule</th>
          <th style="padding:10px 8px; border-bottom:1px solid var(--admin-border);">Seat numbers</th>
          <th style="padding:10px 8px; border-bottom:1px solid var(--admin-border);">Locked by</th>
          <th style="padding:10px 8px; border-bottom:1px solid var(--admin-border);">Locked at</th>
          <th style="padding:10px 8px; border-bottom:1px solid var(--admin-border);">Comment</th>
          <th style="padding:10px 8px; border-bottom:1px solid var(--admin-border);"></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($rows as $t): ?>
          <tr style="font-size:0.85rem;">
            <td style="padding:12px 8px; border-bottom:1px solid var(--admin-border);">SS<?= (int) $t['id'] ?></td>
            <td style="padding:12px 8px; border-bottom:1px solid var(--admin-border);"><?= e(date('M j, Y', strtotime($t['travel_date']))) ?></td>
            <td style="padding:12px 8px; border-bottom:1px solid var(--admin-border);"><?= e(mb_strtoupper($t['origin'])) ?>-<?= e(mb_strtoupper($t['destination'])) ?></td>
            <td style="padding:12px 8px; border-bottom:1px solid var(--admin-border);"><?= e(date('g:i a', strtotime($t['departure_time']))) ?></td>
            <td style="padding:12px 8px; border-bottom:1px solid var(--admin-border);"><?= e(implode(', ', $t['seat_labels'])) ?></td>
            <td style="padding:12px 8px; border-bottom:1px solid var(--admin-border);"><?= e($t['locked_by_name'] ?? '—') ?></td>
            <td style="padding:12px 8px; border-bottom:1px solid var(--admin-border);"><?= $t['locked_seats_at'] ? e(date('M j, Y g:i a', strtotime($t['locked_seats_at']))) : '—' ?></td>
            <td style="padding:12px 8px; border-bottom:1px solid var(--admin-border);"><?= e($t['locked_seats_comment'] ?? '—') ?></td>
            <td style="padding:12px 8px; border-bottom:1px solid var(--admin-border); text-align:right;">
              <form method="post" action="/admin/staff-seats/<?= (int) $t['id'] ?>/delete" onsubmit="return confirm('Unlock these seats? They will become available immediately.');">
                <?= csrf_field() ?>
                <input type="hidden" name="group_index" value="<?= (int) $t['group_index'] ?>">
                <button type="submit" class="admin-logout" style="width:auto; padding:6px 14px; background:#d33; color:white; border:none;">Delete</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    </div>
  <?php endif; ?>
</div>
