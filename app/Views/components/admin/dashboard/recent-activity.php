<?php
/**
 * @var int $newPassengers
 * @var array $trend   date => count
 */
$values = array_values($trend);
$max = max([1, ...$values]);
$count = count($values);
$points = [];
foreach ($values as $i => $v) {
    $x = $count > 1 ? round($i / ($count - 1) * 100, 2) : 0;
    $y = round(36 - ($v / $max * 32), 2);
    $points[] = "{$x},{$y}";
}
$polyline = implode(' ', $points);
?>
<div class="admin-row admin-row-3">
  <div class="admin-card admin-activity-card">
    <h3>New Passengers</h3>
    <p><?= $newPassengers ?> unique passengers booked a ticket in the last 30 days &mdash; a good sign for repeat ridership on the Nairobi corridor.</p>
    <a href="/admin/dashboard">View more</a>
  </div>

  <div class="admin-card admin-activity-card">
    <h3>Fleet Notices</h3>
    <p>No open maintenance tickets right now. Next scheduled service check is due across the Marsabit route fleet this week.</p>
    <a href="/admin/dashboard">View more</a>
  </div>

  <div class="admin-card admin-line-chart">
    <div class="admin-card-title">14-Day Booking Trend</div>
    <svg viewBox="0 0 100 40" preserveAspectRatio="none">
      <polyline points="<?= e($polyline) ?>" fill="none" stroke="#8b6ff0" stroke-width="2" vector-effect="non-scaling-stroke" />
    </svg>
  </div>
</div>
