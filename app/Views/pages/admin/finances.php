<?php
/** @var array $rows, array $breakdown, array $offices, array $agents
 * @var string $dataset, string $from, string $to, int $officeId, int $agentId, bool $isScopedOffice, bool $isFrontdesk */
$kes = static fn (float $v): string => number_format($v, 2);
$signed = static fn (float $v): string => ($v >= 0 ? '+' : '−') . number_format(abs($v), 2);
$period = date('j M Y', strtotime($from)) . ($from === $to ? '' : ' – ' . date('j M Y', strtotime($to)));
$quarterOf = static fn (string $d): string => 'Q' . (int) ceil((int) date('n', strtotime($d)) / 3);
$months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

$groupTable = static function (string $title, array $data, ?array $order = null) use ($kes) {
    $rows = $order ? array_merge(array_fill_keys($order, null), $data) : $data;
    echo '<div><h3>' . e($title) . '</h3><table class="tr-group"><thead><tr><th>Group</th><th>Transactions</th><th>Revenue</th><th>Expenses</th><th>Net</th><th>Approved Rev.</th><th>Approved Exp.</th></tr></thead><tbody>';
    $tt = $tr = $te = $tn = $tar = $tae = 0;
    foreach ($rows as $label => $v) {
        if (!$v) { $v = ['transactions' => 0, 'revenue' => 0.0, 'expenses' => 0.0, 'approved_revenue' => 0.0, 'approved_expenses' => 0.0]; }
        $net = $v['revenue'] - $v['expenses'];
        $tt += $v['transactions']; $tr += $v['revenue']; $te += $v['expenses']; $tn += $net;
        $tar += $v['approved_revenue']; $tae += $v['approved_expenses'];
        echo '<tr><td>' . e((string) $label) . '</td><td>' . $v['transactions'] . '</td><td>' . ($v['revenue'] ? $kes($v['revenue']) : '—') . '</td><td>' . ($v['expenses'] ? $kes($v['expenses']) : '—') . '</td><td>' . ($net ? $kes($net) : '—') . '</td><td>' . ($v['approved_revenue'] ? $kes($v['approved_revenue']) : '—') . '</td><td>' . ($v['approved_expenses'] ? $kes($v['approved_expenses']) : '—') . '</td></tr>';
    }
    echo '<tr class="tot"><td>Total</td><td>' . $tt . '</td><td>' . ($tr ? $kes($tr) : '—') . '</td><td>' . ($te ? $kes($te) : '—') . '</td><td>' . ($tn ? $kes($tn) : '—') . '</td><td>' . ($tar ? $kes($tar) : '—') . '</td><td>' . ($tae ? $kes($tae) : '—') . '</td></tr>';
    echo '</tbody></table></div>';
};
?>
<style>
.tr-page{flex:none;min-width:0;background:#fff;color:#111;font-variant-numeric:tabular-nums;border-radius:10px;padding:28px 30px;border:1px solid var(--admin-border)}
.tr-page h1{margin:0;font-size:1.5rem;letter-spacing:.02em;font-weight:800}
.tr-page .sub{margin:4px 0 0;font-size:.84rem;color:#666}
.tr-page .head-line{display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:10px}
.tr-page .currency{font-size:.84rem;color:#444}
.tr-filters{display:flex;flex-wrap:wrap;gap:12px;align-items:end;margin:18px 0 22px;font-size:.84rem}
.tr-filters label{display:grid;gap:6px;color:#333}
.tr-filters select,.tr-filters input{border:1px solid #ccc;border-radius:6px;padding:8px 10px;font:inherit;background:#fff;color:#111}
.tr-filters button{border:1px solid #111;background:#111;color:#fff;border-radius:6px;padding:9px 18px;font:inherit;font-weight:600;cursor:pointer}
.tr-table-wrap{overflow-x:auto;border:1px solid #ccc;border-radius:6px}
table.tr-main{border-collapse:collapse;width:100%;font-size:.78rem;white-space:nowrap}
table.tr-main th{background:#eaeaea;color:#111;font-weight:700;text-align:left;padding:10px 12px;border:1px solid #ccc}
table.tr-main td{padding:9px 12px;border:1px solid #ddd;text-align:left}
table.tr-main tbody tr:nth-child(even){background:#fafafa}
.tr-empty{padding:22px;text-align:center;color:#888;font-size:.86rem}
.tr-summary h2{font-size:1.15rem;font-weight:800;border-bottom:2px solid #111;padding-bottom:8px;margin:30px 0 18px}
.tr-summary-grid{display:grid;grid-template-columns:1fr 1fr;gap:28px 36px;min-width:0}
.tr-summary-grid>div{min-width:0;overflow-x:auto}
.tr-summary-grid h3{font-size:.92rem;font-weight:700;margin:0 0 8px}
table.tr-group{border-collapse:collapse;width:100%;font-size:.78rem;margin-bottom:20px;min-width:420px}
table.tr-group th{background:#eaeaea;font-weight:700;text-align:left;padding:7px 10px;border:1px solid #ccc}
table.tr-group td{padding:7px 10px;border:1px solid #ddd}
table.tr-group td:not(:first-child){text-align:right}
table.tr-group th:not(:first-child){text-align:right}
table.tr-group tr.tot{background:#eee;font-weight:700}
.tr-net{margin:-6px 0 18px;font-size:.85rem;font-weight:600}
@media(max-width:860px){.tr-summary-grid{grid-template-columns:1fr}}
@media print{.tr-filters{display:none}}
</style>
<div class="tr-page">
  <div class="head-line">
    <div>
      <h1>FINANCE REPORT</h1>
      <p class="sub"><?= e(\App\Services\TransactionRegister::DATASETS[$dataset] ?? 'Finances') ?> · <?= e($period) ?></p>
    </div>
    <div class="currency">Currency: KES</div>
  </div>

  <form class="tr-filters" method="get">
    <label>Dataset
      <select name="dataset" onchange="this.form.submit()">
        <?php foreach (\App\Services\TransactionRegister::DATASETS as $key => $label): ?>
          <option value="<?= e($key) ?>" <?= $dataset === $key ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <?php if (!$isScopedOffice): ?>
    <label>Office
      <select name="office" onchange="this.form.submit()">
        <option value="0" <?= $officeId === 0 ? 'selected' : '' ?>>All offices</option>
        <?php foreach ($offices as $o): ?>
          <option value="<?= (int) $o['id'] ?>" <?= $officeId === (int) $o['id'] ? 'selected' : '' ?>><?= e($o['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <?php endif; ?>
    <?php if (!$isFrontdesk): ?>
    <label>Frontdesk
      <select name="agent" onchange="this.form.submit()">
        <option value="0" <?= $agentId === 0 ? 'selected' : '' ?>>All frontdesk</option>
        <?php foreach ($agents as $a): ?>
          <option value="<?= (int) $a['id'] ?>" <?= $agentId === (int) $a['id'] ? 'selected' : '' ?>><?= e($a['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <?php endif; ?>
    <label>From <input type="date" name="from" value="<?= e($from) ?>" max="<?= e($to) ?>"></label>
    <label>To <input type="date" name="to" value="<?= e($to) ?>"></label>
    <button type="submit">Apply</button>
  </form>

  <div class="tr-table-wrap">
    <table class="tr-main">
      <thead><tr>
        <th>Transaction ID</th><th>Date</th><th>Month</th><th>Quarter</th><th>Year</th>
        <th>Office</th><th>Department</th><th>Transaction Type</th><th>Category</th>
        <th>Amount (KES)</th><th>Payment Method</th><th>Approval Status</th><th>Responsible Person</th>
        <th>Amount with Sign (KES)</th><th>Reference / Notes</th>
      </tr></thead>
      <tbody>
        <?php if (!$rows): ?>
          <tr><td colspan="15" class="tr-empty">No transactions in this range.</td></tr>
        <?php else: foreach (array_slice($rows, 0, 500) as $r): $ts = strtotime($r['date']); ?>
          <tr>
            <td><?= e($r['id']) ?></td>
            <td><?= e(date('d M Y', $ts)) ?></td>
            <td><?= $months[(int) date('n', $ts) - 1] ?></td>
            <td><?= $quarterOf($r['date']) ?></td>
            <td><?= date('Y', $ts) ?></td>
            <td><?= e($r['office']) ?></td>
            <td><?= e($r['department']) ?></td>
            <td><?= e($r['type']) ?></td>
            <td><?= e($r['category']) ?></td>
            <td><?= $kes($r['amount']) ?></td>
            <td><?= e($r['method']) ?></td>
            <td><?= e($r['approval']) ?></td>
            <td><?= e($r['person']) ?></td>
            <td><?= $signed($r['sign']) ?></td>
            <td><?= e($r['notes']) ?></td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
  <?php if (count($rows) > 500): ?><p class="sub">Showing the latest 500 of <?= count($rows) ?> transactions. Totals below cover all of them.</p><?php endif; ?>

  <div class="tr-summary">
    <h2>SUMMARY &amp; TOTALS</h2>
    <div class="tr-summary-grid">
      <div>
        <h3>Overall Financial Summary</h3>
        <?php $o = $breakdown['overall']; $net = $o['revenue'] - $o['expenses']; $anet = $o['approved_revenue'] - $o['approved_expenses']; ?>
        <table class="tr-group"><thead><tr><th>Group</th><th>Transactions</th><th>Revenue</th><th>Expenses</th><th>Net</th><th>Approved Rev.</th><th>Approved Exp.</th></tr></thead>
        <tbody>
          <tr><td>All statuses</td><td><?= $o['transactions'] ?></td><td><?= $o['revenue'] ? $kes($o['revenue']) : '—' ?></td><td><?= $o['expenses'] ? $kes($o['expenses']) : '—' ?></td><td><?= $net ? $kes($net) : '—' ?></td><td><?= $o['approved_revenue'] ? $kes($o['approved_revenue']) : '—' ?></td><td><?= $o['approved_expenses'] ? $kes($o['approved_expenses']) : '—' ?></td></tr>
          <tr class="tot"><td>Total</td><td><?= $o['transactions'] ?></td><td><?= $o['revenue'] ? $kes($o['revenue']) : '—' ?></td><td><?= $o['expenses'] ? $kes($o['expenses']) : '—' ?></td><td><?= $net ? $kes($net) : '—' ?></td><td><?= $o['approved_revenue'] ? $kes($o['approved_revenue']) : '—' ?></td><td><?= $o['approved_expenses'] ? $kes($o['approved_expenses']) : '—' ?></td></tr>
        </tbody></table>
        <p class="tr-net">Approved net: <?= $anet ? $kes($anet) : '—' ?></p>
      </div>
      <div><?php $groupTable('By Approval Status', $breakdown['approval'], ['Approved', 'Pending', 'Rejected']); ?></div>

      <?php if (!$isFrontdesk): ?>
      <div><?php $groupTable('By Office', $breakdown['office']); ?></div>
      <div><?php $groupTable('By Responsible Person', $breakdown['person']); ?></div>
      <?php endif; ?>

      <div><?php $groupTable('By Department', $breakdown['department']); ?></div>
      <div><?php $groupTable('By Payment Method', $breakdown['method']); ?></div>

      <div><?php $groupTable('By Category', $breakdown['category']); ?></div>
      <div><?php $groupTable('By Month (selected range)', $breakdown['month'], $months); ?></div>
    </div>
  </div>
</div>
