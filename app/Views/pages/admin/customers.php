<?php
/** @var array $customers, string $search */
?>
<div class="admin-card">
  <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:16px; flex-wrap:wrap; gap:10px;">
    <div class="admin-card-title" style="margin:0;">Customers (<?= count($customers) ?>)</div>
    <div style="display:flex; gap:8px; flex-wrap:wrap;">
      <form method="get" action="/admin/customers" style="display:flex; gap:8px;">
        <input type="text" name="q" value="<?= e($search) ?>" placeholder="Search name or phone" style="padding:8px 12px; border-radius:8px; border:1px solid var(--admin-border);">
        <button type="submit" class="admin-btn">Search</button>
      </form>
      <a href="/admin/customers/export.xlsx<?= $search !== '' ? '?q=' . urlencode($search) : '' ?>" class="admin-logout" style="width:auto; padding:10px 16px; text-decoration:none;">Download Excel</a>
    </div>
  </div>

  <p style="color:var(--admin-text-soft); font-size:0.84rem; margin:0 0 16px;">
    Everyone who has travelled with us, or sent/received a parcel — combined into one directory by name and phone.
  </p>

  <?php if (empty($customers)): ?>
    <p style="color:var(--admin-text-soft); font-size:0.88rem;">No customers found.</p>
  <?php else: ?>
    <div style="overflow-x:auto;">
    <table class="admin-table">
      <thead>
        <tr>
          <th>Name</th>
          <th>Phone</th>
          <th>Trips</th>
          <th>Parcels Sent</th>
          <th>Parcels Received</th>
          <th>Total Spent (Trips)</th>
          <th>Last Activity</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($customers as $c): ?>
          <tr>
            <td><?= e($c['name']) ?></td>
            <td><?= e($c['phone'] ?: '—') ?></td>
            <td><?= (int) $c['trips'] ?></td>
            <td><?= (int) $c['parcels_sent'] ?></td>
            <td><?= (int) $c['parcels_received'] ?></td>
            <td>KES <?= money($c['total_spent']) ?></td>
            <td><?= e(date('d M Y', strtotime($c['last_activity']))) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    </div>
  <?php endif; ?>
</div>
