<!DOCTYPE html>
<html lang="<?= h(str_replace('_', '-', get_setting('site_locale', 'en_US'))) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php render_seo_head($seo ?? []); ?>
<meta name="theme-color" content="#ff4fb8">
<?php
// Favicons / touch icons — emitted only for files that actually exist, so we
// never advertise a 404. Drop more variants into the images/ folder to enable.
$icons = [
    ['images/favicon.svg',        'icon',             'image/svg+xml'],
    ['images/favicon.ico',        'icon',             'image/x-icon'],
    ['images/favicon-32x32.png',  'icon',             'image/png'],
    ['images/apple-touch-icon.png','apple-touch-icon', 'image/png'],
];
foreach ($icons as [$file, $rel, $mime]) {
    if (@file_exists(BASE_PATH . '/' . $file)) {
        echo '<link rel="' . $rel . '" type="' . $mime . '" href="' . asset_url($file) . '">' . "\n";
    }
}
if (@file_exists(BASE_PATH . '/site.webmanifest')) {
    echo '<link rel="manifest" href="' . SITE_URL . '/site.webmanifest">' . "\n";
}
?>
<link rel="alternate" type="application/rss+xml" title="<?= h(SITE_NAME) ?> Feed" href="<?= SITE_URL ?>/feed">
<link rel="stylesheet" href="<?= asset_url('themes/default/style.css') ?>">
<?php if (!empty($extra_head)) echo $extra_head; ?>
</head>
<body class="<?= $bodyClass ?? '' ?>">

<header class="site-header">
  <div class="container">
    <div class="site-branding">
      <a href="<?= SITE_URL ?>" class="site-brand-link">
        <?php if (@file_exists(BASE_PATH . '/images/logo.png')): ?>
          <img class="site-logo" src="<?= asset_url('images/logo.png') ?>" alt="<?= h(SITE_NAME) ?>">
        <?php else: ?>
          <span class="site-title"><?= h(SITE_NAME) ?></span>
        <?php endif; ?>
      </a>
      <?php $tagline = get_setting('tagline', ''); if ($tagline): ?>
        <p class="site-tagline"><?= h($tagline) ?></p>
      <?php endif; ?>
    </div>
    <nav class="site-nav" aria-label="Main navigation">
      <button class="nav-toggle" aria-expanded="false" aria-controls="nav-menu">&#9776;</button>
      <ul id="nav-menu">
        <li><a href="<?= SITE_URL ?>">Home</a></li>
        <?php foreach (get_nav_categories() as $cat): ?>
          <li><a href="<?= category_url($cat) ?>"><?= h($cat['name']) ?></a></li>
        <?php endforeach; ?>
        <li><a href="<?= SITE_URL ?>/search">Search</a></li>
      </ul>
    </nav>
  </div>
</header>

<main class="site-main">
  <div class="container">
