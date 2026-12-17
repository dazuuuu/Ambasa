<?php
/** @var array $popularDestinations */
?>
<?= component('public/home/hero', ['hero' => $hero, 'segments'=>$segments]) ?>
<?php if ($services): ?>
  <?= component('public/shared/content-list', ['kind' => 'services', 'entries' => $services, 'preview' => true]) ?>
<?php endif; ?>
<?php if ($blog): ?>
  <?= component('public/shared/content-list', ['kind' => 'blog', 'entries' => $blog, 'preview' => true]) ?>
<?php endif; ?>
<?= component('public/home/featured', ['popularDestinations' => $popularDestinations ?? []]) ?>
<?= component('public/home/testimonials') ?>
