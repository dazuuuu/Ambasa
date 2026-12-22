<?php /** @var array $logs, array $staffList, string $from, string $to, int $adminId, string $query, int $page, bool $hasMore */ ?>
<div class="admin-card" style="margin-bottom:20px;">
  <div class="admin-card-title" style="margin:0 0 6px;">Activity Logs</div>
  <p style="color:var(--admin-text-soft); font-size:0.85rem; margin:0 0 16px;">
    Every page opened and every action taken by every logged-in account — who did it and exactly when.
    While someone is in Live Preview, actions are logged under the real account being used, not the superadmin.
  </p>

  <form method="get" action="/admin/activity-logs" class="admin-row" style="display:flex; gap:10px; flex-wrap:wrap; align-items:flex-end; margin-bottom:18px;">
    <div class="field">
      <label>From</label>
      <input type="date" name="from" value="<?= e($from) ?>" required>
    </div>
    <div class="field">
      <label>To</label>
      <input type="date" name="to" value="<?= e($to) ?>" required>
    </div>
    <div class="field">
      <label>Staff</label>
      <select name="admin_id">
        <option value="0">Everyone</option>
        <?php foreach ($staffList as $s): ?>
          <option value="<?= (int) $s['id'] ?>" <?= $adminId === (int) $s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="field" style="flex:1; min-width:180px;">
      <label>Search (page or action)</label>
      <input type="text" name="q" value="<?= e($query) ?>" placeholder="e.g. parcels, reset, trip/37">
    </div>
    <button type="submit" class="admin-btn" style="width:auto; padding:9px 20px;">Search</button>
  </form>

  <?php if (!$logs): ?>
    <p style="color:var(--admin-text-soft); font-size:0.88rem;">No activity found for these filters.</p>
  <?php else: ?>
    <div style="overflow-x:auto;">
    <table class="admin-table">
      <thead><tr><th>When</th><th>Who</th><th>Account type</th><th>Action</th><th>Page</th></tr></thead>
      <tbody>
        <?php foreach ($logs as $log): ?>
          <tr style="font-size:0.85rem;">
            <td style="white-space:nowrap;"><?= e(date('M j, Y · H:i:s', strtotime($log['created_at']))) ?></td>
            <td><?= e($log['admin_name'] ?: 'Unknown') ?></td>
            <td><?= e(ucfirst((string) $log['account_type'])) ?></td>
            <td><span style="background:<?= $log['method']==='POST' ? '#d4380d' : '#2f7bd6' ?>; color:white; padding:1px 8px; border-radius:4px; font-size:0.72rem; font-weight:700;"><?= $log['method']==='POST' ? 'ACTION' : 'VIEWED' ?></span></td>
            <td style="word-break:break-all;"><?= e($log['summary'] ?: $log['path']) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    </div>
    <div style="display:flex; gap:12px; margin-top:14px;">
      <?php if ($page > 1): ?><a href="?<?= e(http_build_query(['from'=>$from,'to'=>$to,'admin_id'=>$adminId,'q'=>$query,'page'=>$page-1])) ?>">&larr; Previous</a><?php endif; ?>
      <?php if ($hasMore): ?><a href="?<?= e(http_build_query(['from'=>$from,'to'=>$to,'admin_id'=>$adminId,'q'=>$query,'page'=>$page+1])) ?>">Next &rarr;</a><?php endif; ?>
    </div>
  <?php endif; ?>
</div>
