<?php
/** @var array $customers, string $search */
$days = [];
$unique = 0;
foreach ($customers as $customer) {
    $days[$customer['activity_date']][] = $customer;
    $unique = max($unique,(int)$customer['customer_number']);
}
?>
<style>
.customer-directory {flex:none;min-width:0}
.customer-directory .toolbar,.customer-directory form,.customer-directory h2 {display:flex;flex-wrap:wrap;gap:10px;align-items:center}
.customer-directory .toolbar,.customer-directory h2 {justify-content:space-between}
.customer-directory input {padding:10px 12px;border-radius:8px;border:1px solid var(--admin-border);background:var(--admin-panel);color:inherit;min-width:0;flex:1}
.customer-directory .admin-logout {width:auto;padding:10px 14px}
.customer-directory p,.customer-directory small {color:var(--admin-text-soft);font-size:.85rem;font-weight:400}
.customer-directory h2 {font-size:1rem;margin:0 0 14px}
.customer-directory section {margin-top:16px;break-inside:avoid}
.customer-directory table {white-space:nowrap;font-variant-numeric:tabular-nums}
.customer-directory tr>:nth-child(n+3) {text-align:right}
.customer-directory th[scope=row] {font-weight:600}
</style>
<div class="customer-directory">
  <div class="admin-card">
    <div class="toolbar">
      <div class="admin-card-title">Customers (<?= number_format($unique) ?>)</div>
      <form method="get" action="/admin/customers">
        <input type="search" name="q" value="<?= e($search) ?>" aria-label="Search name or phone" placeholder="Search name or phone">
        <button class="admin-btn">Search</button>
        <?php if ($search !== ''): ?><a href="/admin/customers">Clear</a><?php endif; ?>
        <a href="/admin/customers/export.xlsx<?= $search !== '' ? '?q=' . urlencode($search) : '' ?>" class="admin-logout">Download Excel</a>
      </form>
    </div>
    <p>Customers appear on each date a booking or parcel was recorded. Daily spending includes tickets and parcels sent.</p>
    <?php if (!$days): ?><p>No customers found.</p><?php endif; ?>
  </div>
  <?php foreach ($days as $date=>$rows): ?>
    <section class="admin-card">
      <h2>
        <time datetime="<?= e($date) ?>"><?= date('l, j F Y',strtotime($date)) ?></time>
        <small><?= number_format(count($rows)) ?> <?= count($rows)===1?'customer':'customers' ?></small>
      </h2>
      <div style="overflow-x:auto">
        <table class="admin-table">
          <thead><tr><th>Name</th><th>Phone</th><th>Trips</th><th>Parcels sent</th><th>Parcels received</th><th>Daily spend (KES)</th></tr></thead>
          <tbody>
            <?php foreach ($rows as $c): ?>
              <tr>
                <th scope="row"><?= e($c['name']) ?></th>
                <td><?= e($c['phone'] ?: '—') ?></td>
                <td><?= (int)$c['trips'] ?></td>
                <td><?= (int)$c['parcels_sent'] ?></td>
                <td><?= (int)$c['parcels_received'] ?></td>
                <td><?= number_format((float)$c['total_spent'],2) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
          <tfoot>
            <tr><th colspan="2" style="text-align:right;">Total</th>
              <th><?= array_sum(array_column($rows,'trips')) ?></th>
              <th><?= array_sum(array_column($rows,'parcels_sent')) ?></th>
              <th><?= array_sum(array_column($rows,'parcels_received')) ?></th>
              <th><?= number_format(array_sum(array_column($rows,'total_spent')),2) ?></th>
            </tr>
          </tfoot>
        </table>
      </div>
    </section>
  <?php endforeach; ?>
</div>
