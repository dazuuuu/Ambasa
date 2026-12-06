<?php
/** @var string $activePage */
$activePage = $activePage ?? '';
?>
<div class="topbar">
  <div class="container">
    <div class="topbar-socials">
      <a href="#" aria-label="Facebook">f</a>
      <a href="#" aria-label="Twitter">x</a>
      <a href="#" aria-label="Instagram">in</a>
    </div>
    <div class="topbar-info">
      <span>&#9200; Mon&ndash;Sun: 06:00 &ndash; 21:00</span>
      <span>&#9742; +254 700 111 555</span>
      <span>&#9993; info@ambasaliners.com</span>
    </div>
  </div>
</div>

<header class="site-header" id="siteHeader">
  <div class="container">
    <nav class="navbar">
      <a href="/" class="brand"><img src="/assets/img/logo-ambasa-liner.png" alt="Ambasa Liner"></a>
      <div class="nav-right">
        <ul class="nav-links" id="navLinks">
          <li><a href="/" class="<?= $activePage === 'home' ? 'active' : '' ?>">Home</a></li>
          <li><a href="/destinations" class="<?= $activePage === 'destinations' ? 'active' : '' ?>">Destinations</a></li>
          <li><a href="/about" class="<?= $activePage === 'about' ? 'active' : '' ?>">About Us</a></li>
          <li><a href="/contact" class="<?= $activePage === 'contact' ? 'active' : '' ?>">Contact Us</a></li>
        </ul>
        <button class="nav-toggle" id="navToggle" aria-label="Toggle menu" aria-expanded="false">
          <span></span><span></span><span></span>
        </button>
      </div>
    </nav>
  </div>
</header>
