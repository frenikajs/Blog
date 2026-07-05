<?php
require_once __DIR__ . '/config.php';
header('Content-Type: text/plain; charset=utf-8');
?>
User-agent: *
Allow: /

Disallow: /admin/
Disallow: /install.php
Disallow: /config.php
Disallow: /search

Sitemap: <?= SITE_URL ?>/sitemap.xml
