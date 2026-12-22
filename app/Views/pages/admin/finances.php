<?php
$kes = static fn(int $cents): string => number_format($cents/100,2);
$columns = ['bookings'=>'Office bookings','parcels'=>'Parcels','online'=>'Online bookings','extras'=>'Extra sales',
    'gross'=>'Total received','approved'=>'Approved expenses','net'=>'Net collections'];
$filter = $office ? '&office='.$office : '';
$period = date('j M Y',strtotime($from)).($from===$to?'':' – '.date('j M Y',strtotime($to)));
?>
<style>
.finances { flex:none;min-width:0;font-variant-numeric:tabular-nums; }
.finances h1,.finances h2,.finances h3,.finances p { margin:0 }
.finances h1 {font-size:1.55rem}
.finances h2 {margin:24px 0 10px;font-size:1.12rem}
.finances h3 {font-size:1rem}
.finances a,.finances summary {color:var(--admin-blue);font-weight:600;cursor:pointer}
.finances .line {display:flex;flex-wrap:wrap;gap:12px;align-items:center;justify-content:space-between}
.finances .filters {display:flex;flex-wrap:wrap;align-items:end;gap:12px;margin:18px 0;font-size:.86rem}
.finances label {display:grid;gap:6px;min-width:0}
.finances input,.finances select {border:1px solid var(--admin-border);border-radius:6px;padding:9px;background:var(--admin-panel);color:inherit;font:inherit;min-width:0}
.finances .metrics {display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,160px),1fr));gap:10px;margin-bottom:14px}
.finances .metrics div {padding:16px;background:var(--admin-panel);border:1px solid var(--admin-border);border-radius:10px}
.finances small,.finances p {color:var(--admin-text-soft);font-size:.84rem;line-height:1.6}
.finances .metrics strong {display:block;font-size:1.23rem;overflow-wrap:anywhere;margin-top:5px}
.finances [data-kind=approved],.finances [data-kind=pending] {color:var(--admin-red)}
.finances [data-kind=net],.finances .positive {color:var(--admin-green);font-weight:700}
.finances .expense {color:var(--admin-red)}
.finances .branch {margin-bottom:14px;padding:0;overflow:hidden}
.finances .branch>.line,.finances details {padding:13px 16px;font-size:.84rem}
.finances .figures {display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,130px),1fr));border-block:1px solid var(--admin-border);background:var(--admin-panel-alt)}
.finances .figures div {padding:12px 16px;overflow-wrap:anywhere}
.finances .figures b {display:block;margin-top:5px;font-size:.94rem}
.finances details {border-top:1px solid var(--admin-border)}
.finances table {font-size:.82rem;white-space:nowrap;margin-top:12px}
.finances table :is(td,th) {padding:9px;text-align:right}
.finances table tr>:first-child {text-align:left}
@media(max-width:600px){.finances .metrics,.finances .figures{grid-template-columns:repeat(2,minmax(0,1fr))}.finances .filters label{flex:1 1 125px}.finances .metrics div{padding:10px}}
@media print {.finances .filters,.finances a,.finances button,.finances details:not([open]){display:none}.finances .branch{break-inside:avoid}.finances .figures{grid-template-columns:repeat(7,1fr)}}
</style>
<div class="finances">
  <header class="line">
    <div><h1>Office finances</h1><p><?= e($period) ?> · <?= e($choices[$office]['name'] ?? 'All offices') ?> · KES</p></div>
    <button type="button" class="admin-btn" onclick="window.print()">Print</button>
  </header>
  <form class="filters" action="/admin/finances" method="get">
    <label>From<input type="date" name="from" value="<?= e($from) ?>" max="<?= e($today) ?>" required></label>
    <label>To<input type="date" name="to" value="<?= e($to) ?>" max="<?= e($today) ?>" required></label>
    <?php if (!$scope): ?>
      <label>Office<select name="office"><option value="0">All offices</option>
        <?= office_options($choices, $office) ?>
      </select></label>
    <?php endif; ?>
    <button class="admin-btn">Apply</button>
    <a href="/admin/finances?from=<?= $today.e($filter) ?>">Today</a>
    <a href="/admin/finances?from=<?= substr($today,0,8).'01'.e($filter) ?>">This month</a>
  </form>
  <div class="metrics">
    <?php foreach (['gross'=>'Total received','approved'=>'Approved expenses','net'=>'Net collections','pending'=>'Pending expenses','handover'=>'Staff handovers','mpesa_paybill'=>'M-Pesa Paybill','mpesa_agent'=>'M-Pesa Agent'] as $key=>$label): ?>
      <div><small><?= $label ?></small><strong class="<?= in_array($key,['approved','pending']) || $totals[$key]<0?'expense':($key==='net'?'positive':'') ?>"><?= $kes($totals[$key]) ?></strong></div>
    <?php endforeach; ?>
  </div>
  <p>Net collections deduct approved expenses only. Staff handovers show funds already collected from sellers and are excluded from revenue totals.</p>
  <p>Payments are grouped by sale date and seller’s office. Online bookings appear last and follow the departure office filter.</p>
  <?php $lastTown=null; foreach ($branches as $id=>$branch):
      $town = $branch['main_location'] ?: 'Location not set';
      $values = $branch['totals'];
      if ($lastTown!==mb_strtolower($town)): ?>
        <h2><?= e($town) ?></h2>
      <?php endif; $lastTown=mb_strtolower($town); ?>
      <section class="admin-card branch">
        <div class="line">
          <h3><?= e($branch['name']) ?></h3>
          <?php if ($id !== 'online'): ?><a href="/admin/reports?tab=expenses&amp;office_id=<?= (int)$id ?>&amp;from=<?= $from ?>&amp;to=<?= $to ?>"><?= $id?'Expense history':'All expense history' ?></a><?php endif; ?>
        </div>
        <div class="figures">
          <?php foreach ($columns as $key=>$label): ?>
            <div><small><?= $label ?></small><b data-kind="<?= $key ?>" class="<?= $values[$key]<0?'expense':'' ?>"><?= $kes($values[$key]) ?></b></div>
          <?php endforeach; ?>
        </div>
        <div class="line">
          <span class="expense">Pending expenses &nbsp; <?= $kes($values['pending']) ?></span>
          <span>Staff handovers &nbsp; <?= $kes($values['handover']) ?></span>
          <?php if (!$branch['days']): ?><small>No activity in this period</small><?php endif; ?>
        </div>
        <?php if ($branch['days']): ?>
          <details>
            <summary>Daily breakdown</summary>
            <div style="overflow-x:auto">
              <table>
                <thead><tr><th>Sale date</th>
                  <?php $daily=$columns+['pending'=>'Pending expenses','rejected'=>'Rejected expenses','handover'=>'Staff handovers'];
                    foreach ($daily as $label): ?><th><?= $label ?></th><?php endforeach; ?>
                </tr></thead>
                <tbody><?php foreach ($branch['days'] as $date=>$day): ?>
                  <tr><th scope="row"><?php if ($id === 'online'): ?><?= e($date) ?><?php else: ?><a href="/admin/reports?tab=sales_collection&amp;sale_date=<?= e($date) ?>&amp;office_id_report=<?= (int)$id ?>"><?= e($date) ?></a><?php endif; ?></th>
                  <?php foreach ($daily as $key=>$label): ?><td data-kind="<?= $key ?>"><?= $kes($day[$key]) ?></td><?php endforeach; ?></tr>
                <?php endforeach; ?></tbody>
              </table>
            </div>
            <?php if ($id !== 'online'): ?><p>Select a date to review expenses and collect funds.</p><?php endif; ?>
          </details>
        <?php endif; ?>
      </section>
  <?php endforeach; ?>
  <?php if (!$branches): ?><p>No offices available.</p><?php endif; ?>
</div>
