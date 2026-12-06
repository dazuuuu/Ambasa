<?php
/**
 * @var array $topRoutes      [['label'=>..,'count'=>..], ...]
 * @var array $byStatus       [['status'=>..,'c'=>..], ...]
 * @var int $totalBookings
 */
$maxCount = max([1, ...array_column($topRoutes, 'count')]);

$statusMeta = [
    'completed' => ['label' => 'Completed', 'color' => '#35c483'],
    'confirmed' => ['label' => 'Confirmed', 'color' => '#4f8ef7'],
    'cancelled' => ['label' => 'Cancelled', 'color' => '#ef4b86'],
];
$countsByStatus = [];
foreach ($byStatus as $row) {
    $countsByStatus[$row['status']] = (int) $row['c'];
}
?>
<div class="admin-row admin-row-2b">
  <div class="admin-card">
    <div class="admin-card-title">Fleet Utilization</div>
    <?php foreach (array_slice($topRoutes, 0, 3) as $route):
        $pct = (int) round($route['count'] / $maxCount * 100); ?>
      <div class="admin-progress-item">
        <div class="top"><span><?= e($route['label']) ?></span><span><?= $pct ?>%</span></div>
        <div class="admin-progress-track">
          <div class="admin-progress-fill" style="width:<?= $pct ?>%; background:linear-gradient(90deg,var(--admin-purple),var(--admin-pink));"></div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>

  <div class="admin-card">
    <div class="admin-card-title">Booking Outcomes</div>
    <div class="admin-donuts">
      <?php foreach ($statusMeta as $key => $meta):
          $count = $countsByStatus[$key] ?? 0;
          $pct = $totalBookings > 0 ? (int) round($count / $totalBookings * 100) : 0;
          $deg = round($pct * 3.6, 1); ?>
        <div class="admin-donut">
          <div class="name"><span class="dot" style="background:<?= $meta['color'] ?>"></span><?= $meta['label'] ?></div>
          <div class="ring" style="background: conic-gradient(<?= $meta['color'] ?> <?= $deg ?>deg, var(--admin-panel-alt) 0deg);">
            <span class="pct"><?= $pct ?>%</span>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</div>
