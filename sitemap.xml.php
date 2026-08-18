<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/functions.php';

publish_due_posts();

header('Content-Type: application/xml; charset=utf-8');
header('X-Robots-Tag: noindex');

$posts = db()->query(
    'SELECT slug, updated_at, published_at, featured_image, title FROM posts WHERE status = "published" ORDER BY published_at DESC'
)->fetchAll();

$cats = db()->query(
    'SELECT c.slug, MAX(p.published_at) as last_post
     FROM categories c
     JOIN post_categories pc ON pc.category_id = c.id
     JOIN posts p ON p.id = pc.post_id AND p.status = "published"
     GROUP BY c.id'
)->fetchAll();

$tags = db()->query(
    'SELECT t.slug, MAX(p.published_at) as last_post
     FROM tags t
     JOIN post_tags pt ON pt.tag_id = t.id
     JOIN posts p ON p.id = pt.post_id AND p.status = "published"
     GROUP BY t.id'
)->fetchAll();

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"
        xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">
  <url>
    <loc><?= SITE_URL ?>/</loc>
    <changefreq>daily</changefreq>
    <priority>1.0</priority>
  </url>
  <?php foreach ($posts as $p): $mod = $p['updated_at'] ?? $p['published_at']; ?>
  <url>
    <loc><?= SITE_URL . '/' . h($p['slug']) ?></loc>
    <lastmod><?= date('Y-m-d', strtotime($mod)) ?></lastmod>
    <changefreq>monthly</changefreq>
    <priority>0.8</priority>
    <?php if (!empty($p['featured_image'])): ?>
    <image:image>
      <image:loc><?= h(media_url($p['featured_image'])) ?></image:loc>
      <image:title><?= h($p['title']) ?></image:title>
    </image:image>
    <?php endif; ?>
  </url>
  <?php endforeach; ?>
  <?php foreach ($cats as $c): ?>
  <url>
    <loc><?= SITE_URL . '/category/' . h($c['slug']) ?></loc>
    <lastmod><?= date('Y-m-d', strtotime($c['last_post'])) ?></lastmod>
    <changefreq>weekly</changefreq>
    <priority>0.6</priority>
  </url>
  <?php endforeach; ?>
  <?php foreach ($tags as $t): ?>
  <url>
    <loc><?= SITE_URL . '/tag/' . h($t['slug']) ?></loc>
    <lastmod><?= date('Y-m-d', strtotime($t['last_post'])) ?></lastmod>
    <changefreq>weekly</changefreq>
    <priority>0.4</priority>
  </url>
  <?php endforeach; ?>
</urlset>
