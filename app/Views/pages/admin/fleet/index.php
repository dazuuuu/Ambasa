<?php
/** @var array $buses */
?>
<div class="admin-card">
  <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:16px; flex-wrap:wrap; gap:10px;">
    <div class="admin-card-title" style="margin:0;">Buses (<?= count($buses) ?>)</div>
    <a href="/admin/fleet/create" class="admin-btn" style="text-decoration:none; display:inline-block;">+ Add Bus</a>
  </div>

  <?php if (empty($buses)): ?>
    <p style="color:var(--admin-text-soft); font-size:0.88rem;">No buses yet. Add one to get started.</p>
  <?php else: ?>
    <div style="overflow-x:auto;">
    <table style="width:100%; border-collapse:collapse; white-space:nowrap;">
      <thead>
        <tr style="text-align:left; font-size:0.72rem; letter-spacing:0.06em; text-transform:uppercase; color:var(--admin-text-soft);">
          <th style="padding:10px 8px; border-bottom:1px solid var(--admin-border);">Bus</th>
          <th style="padding:10px 8px; border-bottom:1px solid var(--admin-border);">Plate</th>
          <th style="padding:10px 8px; border-bottom:1px solid var(--admin-border);">Driver</th>
          <th style="padding:10px 8px; border-bottom:1px solid var(--admin-border);">Co-driver</th>
          <th style="padding:10px 8px; border-bottom:1px solid var(--admin-border);">Seats</th>
          <th style="padding:10px 8px; border-bottom:1px solid var(--admin-border);"></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($buses as $bus): ?>
          <tr style="font-size:0.85rem;">
            <td style="padding:12px 8px; border-bottom:1px solid var(--admin-border); font-weight:700;"><?= e($bus['name']) ?></td>
            <td style="padding:12px 8px; border-bottom:1px solid var(--admin-border);"><?= e($bus['plate_number']) ?></td>
            <td style="padding:12px 8px; border-bottom:1px solid var(--admin-border); color:var(--admin-text-soft);"><?= e(trim($bus['driver_full_name'] ?? '') ?: '—') ?></td>
            <td style="padding:12px 8px; border-bottom:1px solid var(--admin-border); color:var(--admin-text-soft);"><?= e(trim($bus['crew_full_name'] ?? '') ?: '—') ?></td>
            <td style="padding:12px 8px; border-bottom:1px solid var(--admin-border);"><?= (int) $bus['total_seats'] ?></td>
            <td style="padding:12px 8px; border-bottom:1px solid var(--admin-border); text-align:right; white-space:nowrap;">
              <a href="/admin/fleet/<?= (int) $bus['id'] ?>/edit" class="admin-logout" style="width:auto; padding:5px 10px; text-decoration:none; display:inline-block;">Edit</a>
              <form method="post" action="/admin/fleet/<?= (int) $bus['id'] ?>/delete" style="display:inline;" onsubmit="return confirm('Delete this bus? This cannot be undone.');">
                <?= csrf_field() ?>
                <button type="submit" class="admin-logout" style="width:auto; padding:5px 10px; color:var(--admin-red, #d33);">Delete</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    </div>
  <?php endif; ?>
</div>
