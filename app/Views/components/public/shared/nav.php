<?php
/** @var string $activePage */
$activePage = $activePage ?? '';
?>
<header class="site-header" id="siteHeader">
  <div class="container">
    <nav class="navbar">
      <?php $logoPath = \App\Services\Website::logo(); $logoVersion = @filemtime(BASE_PATH . '/public' . $logoPath) ?: time(); ?>
      <a href="/" class="brand"><img src="<?= e($logoPath) ?>?v=<?= $logoVersion ?>" alt="Ambasa Liner" style="max-width:min(42vw,240px);object-fit:contain"></a>
      <ul class="nav-links" id="navLinks">
        <li><a href="/" class="<?= $activePage === 'home' ? 'active' : '' ?>">Home</a></li>
        <li><a href="/destinations" class="<?= $activePage === 'destinations' ? 'active' : '' ?>">Destinations</a></li>
        <li><a href="/services" class="<?= $activePage === 'services' ? 'active' : '' ?>">Services</a></li>
        <li><a href="/blog" class="<?= $activePage === 'blog' ? 'active' : '' ?>">Blog</a></li>
        <li><a href="/about" class="<?= $activePage === 'about' ? 'active' : '' ?>">About Us</a></li>
        <li><a href="/contact" class="<?= $activePage === 'contact' ? 'active' : '' ?>">Contact Us</a></li>
      </ul>
      <div class="nav-right">
        <?php if (online_booking_enabled()): ?>
          <a href="/book" class="nav-cta <?= $activePage === 'book' ? 'active' : '' ?>">Book Now</a>
        <?php else: ?>
          <a href="/book" class="nav-cta <?= $activePage === 'book' ? 'active' : '' ?>" style="opacity:0.75;">Coming Soon</a>
        <?php endif; ?>
        <button class="nav-toggle" id="navToggle" aria-label="Toggle menu" aria-expanded="false">
          <span></span><span></span><span></span>
        </button>
      </div>
    </nav>
  </div>
</header>
