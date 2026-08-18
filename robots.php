<?php
require_once __DIR__ . '/config.php';
header('Content-Type: text/plain; charset=utf-8');
?>
User-agent: *
Allow: /

# Admin, setup, and non-content endpoints — no crawl value.
Disallow: /admin/
Disallow: /install.php
Disallow: /config.php
Disallow: /migrate.php
Disallow: /search
Disallow: /like.php
Disallow: /subscribe.php
Disallow: /comment-submit.php

# The RSS feed is fine to crawl.
Allow: /feed

Sitemap: <?= SITE_URL ?>/sitemap.xml
