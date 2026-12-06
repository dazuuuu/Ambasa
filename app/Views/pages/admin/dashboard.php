<?php
/**
 * @var int $todayCount
 * @var float $todayRevenue
 * @var array $revenueByDay
 * @var array $topRoutes
 * @var array $byMethod
 * @var array $byStatus
 * @var int $totalBookings
 * @var int $newPassengers
 * @var array $trend
 */
?>
<?= component('admin/dashboard/stats-cards', [
    'todayCount' => $todayCount,
    'todayRevenue' => $todayRevenue,
    'revenueByDay' => $revenueByDay,
    'topRoutes' => $topRoutes,
    'byMethod' => $byMethod,
    'byStatus' => $byStatus,
]) ?>

<?= component('admin/dashboard/revenue-chart', [
    'topRoutes' => $topRoutes,
    'byStatus' => $byStatus,
    'totalBookings' => $totalBookings,
]) ?>

<?= component('admin/dashboard/recent-activity', [
    'newPassengers' => $newPassengers,
    'trend' => $trend,
]) ?>
