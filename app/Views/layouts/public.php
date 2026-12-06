<?php
/**
 * @var string $content
 * @var string $pageTitle
 * @var string $activePage
 */
$pageTitle = $pageTitle ?? 'Ambasa Liner';
$activePage = $activePage ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= e($pageTitle) ?></title>
<link rel="icon" href="/assets/img/logo-ambasa-liner.png">
<link rel="stylesheet" href="/assets/css/public.css?v=<?= asset_version('css/public.css') ?>">
</head>
<body>

<?= component('public/shared/loader') ?>
<?= component('public/shared/nav', ['activePage' => $activePage]) ?>

<?= $content ?>

<?= component('public/shared/footer') ?>

<script src="/assets/js/shared/nav.js?v=<?= asset_version('js/shared/nav.js') ?>"></script>
<script src="/assets/js/shared/loader.js?v=<?= asset_version('js/shared/loader.js') ?>"></script>
<?php if ($activePage === 'destinations'): ?>
<script src="/assets/js/public/destinations.js?v=<?= asset_version('js/public/destinations.js') ?>"></script>
<?php endif; ?>
</body>
</html>
