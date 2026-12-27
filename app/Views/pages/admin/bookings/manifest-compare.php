<?php /** @var array $rangeA, array $rangeB */
$fmt = function (array $r) {
    return date('d M Y', strtotime($r['from'])) . ' – ' . date('d M Y', strtotime($r['to']));
};
$winner = $rangeA['revenue'] > $rangeB['revenue'] ? 'A' : ($rangeB['revenue'] > $rangeA['revenue'] ? 'B' : null);
?>
<div class="admin-card" style="margin-bottom:20px;">
  <div class="admin-card-title" style="margin-bottom:6px;">Compare Manifests</div>
  <p style="color:var(--admin-text-soft); font-size:0.85rem; margin:0 0 14px;">
    Pick two date ranges to compare bookings, revenue, and the best-selling office and day in each.
  </p>
  <form method="get" action="/admin/reports/manifest/compare" style="display:flex; gap:20px; flex-wrap:wrap; align-items:flex-end;">
    <div style="display:flex; gap:10px; flex-wrap:wrap; align-items:flex-end;">
      <div class="field" style="margin:0;">
        <label>Range A — from</label>
        <input type="date" name="a_from" value="<?= e($rangeA['from']) ?>">
      </div>
      <div class="field" style="margin:0;">
        <label>Range A — to</label>
        <input type="date" name="a_to" value="<?= e($rangeA['to']) ?>">
      </div>
    </div>
    <div style="display:flex; gap:10px; flex-wrap:wrap; align-items:flex-end;">
      <div class="field" style="margin:0;">
        <label>Range B — from</label>
        <input type="date" name="b_from" value="<?= e($rangeB['from']) ?>">
      </div>
      <div class="field" style="margin:0;">
        <label>Range B — to</label>
        <input type="date" name="b_to" value="<?= e($rangeB['to']) ?>">
      </div>
    </div>
    <div class="field" style="margin:0;">
      <button type="submit" class="admin-btn" style="width:auto; padding:9px 20px;">Compare</button>
    </div>
  </form>
</div>

<?php if ($winner): ?>
  <div class="admin-card" style="margin-bottom:20px; background:#f6ffed; border-color:#52c41a;">
    <strong>Range <?= $winner ?></strong> (<?= e($fmt($winner === 'A' ? $rangeA : $rangeB)) ?>) sold more overall —
    KES <?= money(($winner === 'A' ? $rangeA : $rangeB)['revenue']) ?>
    vs KES <?= money(($winner === 'A' ? $rangeB : $rangeA)['revenue']) ?>.
  </div>
<?php endif; ?>

<div style="display:flex; gap:16px; flex-wrap:wrap;">
  <?php foreach (['A' => $rangeA, 'B' => $rangeB] as $label => $range): ?>
    <div class="admin-card" style="flex:1; min-width:320px;">
      <div class="admin-card-title" style="margin-bottom:4px;">Range <?= $label ?></div>
      <p style="color:var(--admin-text-soft); font-size:0.82rem; margin:0 0 12px;"><?= e($fmt($range)) ?></p>

      <div style="display:flex; gap:16px; margin-bottom:14px;">
        <div>
          <div style="font-size:0.74rem; color:var(--admin-text-soft); text-transform:uppercase;">Bookings</div>
          <div style="font-size:1.25rem; font-weight:700;"><?= (int) $range['bookings'] ?></div>
        </div>
        <div>
          <div style="font-size:0.74rem; color:var(--admin-text-soft); text-transform:uppercase;">Revenue</div>
          <div style="font-size:1.25rem; font-weight:700;">KES <?= money($range['revenue']) ?></div>
        </div>
      </div>

      <?php if ($range['best_office']): ?>
        <div style="padding:8px 10px; border-radius:6px; background:var(--admin-panel-alt); margin-bottom:8px; font-size:0.84rem;">
          <strong>Best-selling office:</strong> <?= e($range['best_office']['office_name']) ?>
          · <?= (int) $range['best_office']['bookings'] ?> bookings · KES <?= money($range['best_office']['revenue']) ?>
        </div>
      <?php endif; ?>
      <?php if ($range['best_day']): ?>
        <div style="padding:8px 10px; border-radius:6px; background:var(--admin-panel-alt); margin-bottom:12px; font-size:0.84rem;">
          <strong>Best-selling day:</strong> <?= e(date('d M Y (D)', strtotime($range['best_day']['travel_date']))) ?>
          · <?= (int) $range['best_day']['bookings'] ?> bookings · KES <?= money($range['best_day']['revenue']) ?>
        </div>
      <?php endif; ?>

      <?php if ($range['by_office']): ?>
        <div style="overflow-x:auto;">
          <table class="admin-excel-table">
            <thead><tr><th>Office</th><th>Bookings</th><th>Revenue</th></tr></thead>
            <tbody>
              <?php foreach ($range['by_office'] as $row): ?>
                <tr>
                  <td><?= e($row['office_name']) ?></td>
                  <td><?= (int) $row['bookings'] ?></td>
                  <td>KES <?= money($row['revenue']) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php else: ?>
        <p style="color:var(--admin-text-soft); font-size:0.85rem;">No bookings in this range.</p>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>
</div>
