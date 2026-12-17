<!doctype html>
<html lang="en"><head><meta charset="utf-8"><title>Receipt · <?= e($record['receipt']) ?></title>
<style>
body{font:14px/1.5 monospace;max-width:72mm;margin:10px auto;overflow-wrap:anywhere}
h1{font-size:18px}strong{display:block;border-block:1px dashed;padding:8px 0}
@media print{button{display:none}}
</style></head><body>
<h1>Ambasa Liner</h1>
<h2><?= e(\App\Services\ExtraSale::TYPES[$record['category']]) ?></h2>
<p>Receipt <?= e($record['receipt']) ?><br><?= e($record['created_at']) ?></p>
<?php if ($record['receipt_number']): ?><p>Ticket <?= e($record['receipt_number']) ?></p><?php endif; ?>
<p><?= e($record['description']) ?></p>
<strong>KES <?= number_format($record['amount'],2) ?> · <?= $record['method']==='cash'?'Cash':'M-Pesa' ?></strong>
<p>Served by <?= e($record['name']) ?></p>
<button onclick="window.print()">Print receipt</button>
</body></html>
