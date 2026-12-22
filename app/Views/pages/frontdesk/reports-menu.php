<?php /** @var array $tiles */
$tiles = array_values(array_filter($tiles, fn($tile) => $tile['url']));
?>
<div class="reports-tile-grid">
  <?php foreach ($tiles as $tile): ?>
    <a class="reports-tile" href="<?= e($tile['url']) ?>"><?= e(strtoupper($tile['label'])) ?></a>
  <?php endforeach; ?>
  <?php if (!$tiles): ?>
    <p style="color:#9aa3b2;">You don't have access to any reports yet. Ask an admin to grant report access.</p>
  <?php endif; ?>
</div>
