<?php
/** @var array $popularDestinations */
?>
<?= component('public/home/hero') ?>
<?= component('public/home/featured', ['popularDestinations' => $popularDestinations ?? []]) ?>
<?= component('public/home/testimonials') ?>
