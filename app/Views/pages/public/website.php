<section class="hero hero-page">
  <div class="container">
    <div class="breadcrumb"><a href="/">Home</a> &rsaquo; <?= \App\Services\Website::SECTIONS[$activePage] ?></div>
    <h1><?= $activePage === 'services' ? 'Our <strong>Services</strong>' : 'Ambasa <strong>Blog</strong>' ?></h1>
  </div>
</section>
<?= component('public/shared/content-list', ['kind' => $activePage, 'entries' => $entries]) ?>
