<?php
/**
 * @var string $content
 * @var string $pageTitle
 * @var string $activePage
 */
$pageTitle = $pageTitle ?? 'Ambasa Liner';
$activePage = $activePage ?? '';
$motionPage = in_array($activePage, ['home', 'about', 'contact', 'pricing', 'services', 'blog'], true);
$metaDescription = $metaDescription ?? 'Ambasa Liner runs daily long-distance coach services on the Nairobi–Isiolo–Marsabit–Moyale corridor. Book a seat online, send a parcel, or check routes and prices.';
$canonicalPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$canonicalUrl = 'https://ambasaliners.com' . rtrim($canonicalPath, '/');
if ($canonicalUrl === 'https://ambasaliners.com') {
    $canonicalUrl .= '/';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= e($pageTitle) ?></title>
<meta name="description" content="<?= e($metaDescription) ?>">
<link rel="canonical" href="<?= e($canonicalUrl) ?>">
<meta property="og:type" content="website">
<meta property="og:site_name" content="Ambasa Liner">
<meta property="og:title" content="<?= e($pageTitle) ?>">
<meta property="og:description" content="<?= e($metaDescription) ?>">
<meta property="og:url" content="<?= e($canonicalUrl) ?>">
<meta property="og:image" content="https://ambasaliners.com/assets/img/icons/icon-512.png">
<meta name="twitter:card" content="summary">
<meta name="twitter:title" content="<?= e($pageTitle) ?>">
<meta name="twitter:description" content="<?= e($metaDescription) ?>">
<meta name="twitter:image" content="https://ambasaliners.com/assets/img/icons/icon-512.png">
<meta name="theme-color" content="#0c1e36">
<?php $gsc = setting('google_site_verification', ''); ?>
<?php if ($gsc !== ''): ?>
<meta name="google-site-verification" content="<?= e($gsc) ?>">
<?php endif; ?>
<link rel="icon" type="image/png" sizes="192x192" href="/assets/img/icons/icon-192.png">
<link rel="icon" type="image/png" sizes="512x512" href="/assets/img/icons/icon-512.png">
<link rel="apple-touch-icon" href="/assets/img/icons/icon-180.png">
<link rel="stylesheet" href="/assets/css/public.css?v=<?= asset_version('css/public.css') ?>">
<link rel="stylesheet" href="/assets/css/seatbus.css?v=<?= asset_version('css/seatbus.css') ?>">
<?php if ($activePage === 'home'): ?>
<link rel="preload" href="<?= e($hero['image_path'] ?? \App\Services\Website::HERO) ?>" as="image" fetchpriority="high">
<?php endif; ?>
<script defer src="/assets/js/shared/form-loading.js?v=<?= asset_version('js/shared/form-loading.js') ?>"></script>
<script defer src="/assets/js/app.js?v=<?= asset_version('js/app.js') ?>"></script>
<script defer src="/assets/js/shared/nav.js?v=<?= asset_version('js/shared/nav.js') ?>"></script>
<script defer src="/assets/js/shared/reveal.js?v=<?= asset_version('js/shared/reveal.js') ?>"></script>
<?php if ($motionPage): ?>
<script defer src="/assets/js/vendor/gsap/gsap.min.js?v=<?= asset_version('js/vendor/gsap/gsap.min.js') ?>"></script>
<script defer src="/assets/js/vendor/gsap/ScrollTrigger.min.js?v=<?= asset_version('js/vendor/gsap/ScrollTrigger.min.js') ?>"></script>
<script defer src="/assets/js/public/motion.js?v=<?= asset_version('js/public/motion.js') ?>"></script>
<?php endif; ?>
</head>
<body<?= $motionPage ? ' class="motion-page"' : '' ?>>

<?= component('public/shared/nav', ['activePage' => $activePage]) ?>

<?= $content ?>

<?= component('public/shared/footer') ?>

<?php if ($activePage === 'destinations'): ?>
<script src="/assets/js/public/destinations.js?v=<?= asset_version('js/public/destinations.js') ?>"></script>
<?php endif; ?>
</body>
</html>
