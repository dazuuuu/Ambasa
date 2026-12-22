<div class="admin-card no-print">
  <form class="desk-row" action="/admin/reports" method="get" style="align-items:end">
    <input type="hidden" name="tab" value="<?= e($tab) ?>">
    <label>From<input type="date" required name="from" value="<?= e($from) ?>"></label>
    <label>To<input type="date" required name="to" value="<?= e($to) ?>"></label>
    <button class="admin-btn">Show report</button>
    <a class="admin-logout" href="/admin/reports?tab=<?= e($tab) ?>">Today</a>
    <a class="admin-logout" href="/admin/reports?tab=<?= e($tab) ?>&amp;from=<?= date('Y-m-01') ?>">This month</a>
  </form>
</div>
