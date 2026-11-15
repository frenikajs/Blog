<!DOCTYPE html>
<html lang="<?= h(str_replace('_', '-', get_setting('site_locale', 'en_US'))) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php render_seo_head($seo ?? []); ?>
<meta name="theme-color" content="#fdf7ef">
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
<?php
// The Frenika Devon brand system: the same fonts and the same stylesheet every
// brand site loads. brand.css is a COPY written by frenikadevon's
// `php tools/sync-brand.php` — never edit it here. style.css lays the blog out
// on its tokens and loads after it.
$brandArch = static fn(int $size): string =>
      '<svg class="arch" viewBox="0 0 100 100" width="' . $size . '" height="' . $size . '" aria-hidden="true" fill="none" stroke-width="7">'
    . '<path d="M10 94V50a40 40 0 0 1 80 0v44" stroke="#ff4fb8"/>'
    . '<path d="M22 94V50a28 28 0 0 1 56 0v44" stroke="#2ec4b6"/>'
    . '<path d="M34 94V50a16 16 0 0 1 32 0v44" stroke="#ff9f1c"/>'
    . '<path d="M46 94V52a4 4 0 0 1 8 0v42" stroke="#ffe45e"/></svg>';
?>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Caveat:wght@500;700&family=Fraunces:ital,opsz,wght,SOFT@0,9..144,400..700,0..100;1,9..144,400..700,0..100&family=Mulish:ital,wght@0,400..800;1,400..600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= asset_url('themes/default/brand.css') ?>">
<link rel="stylesheet" href="<?= asset_url('themes/default/style.css') ?>">
<?php if (!empty($extra_head)) echo $extra_head; ?>
</head>
<body class="<?= $bodyClass ?? '' ?>">

<!-- The brand header (no announcement bar on the blog, by the owner's choice): the rainbow arch + name
     (with "Blog" on this site), the nav, and the Join the List button. -->
<header class="site-header">
  <nav class="nav" aria-label="Main navigation">
    <a class="brand-mark" href="<?= SITE_URL ?>"><?= $brandArch(40) ?><span class="name"><?= h(SITE_NAME) ?> <span class="name-sub">Blog</span></span></a>
    <div class="nav-links" id="nav-links">
      <a href="<?= SITE_URL ?>">Home</a>
      <?php foreach (get_nav_categories() as $cat): ?>
        <a href="<?= category_url($cat) ?>"><?= h($cat['name']) ?></a>
      <?php endforeach; ?>
      <a href="<?= SITE_URL ?>/search">Search</a>
      <a href="https://www.frenikadevon.com/subscribe.php" class="btn btn-sm nav-links-cta">Join the List</a>
    </div>
    <!-- Outside .nav-links so it stays in the bar when the links fold into ☰.
         On phones it moves into the ☰ menu instead (.nav-links-cta above). -->
    <div class="nav-cta"><a href="https://www.frenikadevon.com/subscribe.php" class="btn btn-sm">Join the List</a></div>
    <button class="nav-toggle" aria-label="Menu" aria-expanded="false" aria-controls="nav-links">&#9776;</button>
  </nav>
</header>

<main class="site-main">
  <div class="container">
