<?php
// ── homepage-feed.php — blog posts chosen for a Frenika Devon homepage ──────
//
//   GET /homepage-feed.php?page=frenikadevon&limit=3
//   200 { "ok": true, "page": "frenikadevon", "posts": [
//         { "title", "url", "excerpt", "image", "date", "dateLabel",
//           "categories": ["…"], "readingMinutes", "views" } ] }
//
//   GET /homepage-feed.php?project=diamonds-drama&limit=1
//   200 { "ok": true, "project": "…", "posts": [ …same shape, newest first… ] }
//   The posts linked to one Project Tracker project (posts.project_slug), for
//   the project's landing page on frenikadevon.com. No posts = an empty list.
//
// Read by frenikadevon.com, hello., experiences. and support. (their
// blog-cards.php), which draw each post as a card styled like this blog's
// featured cards. Posts are picked in the editor's "Show on homepages" box
// (includes/homepages.php). PUBLIC and read-only: it only ever lists posts that
// are already published on the blog itself, and only the fields a card needs.

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/homepages.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: public, max-age=300');
header('X-Robots-Tag: noindex');

publish_due_posts();   // a scheduled post that is now due counts as published

$page  = (string)($_GET['page'] ?? '');
$limit = max(1, min(6, (int)($_GET['limit'] ?? 3)));
$project = clean_project_slug((string)($_GET['project'] ?? ''));
if ($project === '' && !isset(HOMEPAGE_TARGETS[$page])) {
    http_response_code(404);
    echo json_encode(['ok' => false, 'error' => 'Unknown page. Use one of: ' . implode(', ', array_keys(HOMEPAGE_TARGETS))]);
    exit;
}

$out = [];
$posts = $project !== '' ? get_project_posts($project, $limit) : get_homepage_posts($page, $limit);
foreach ($posts as $p) {
    $img = card_image_path($p);
    $out[] = [
        'title'          => (string)$p['title'],
        'url'            => post_url($p),
        'excerpt'        => (string)($p['excerpt'] ?: excerpt((string)$p['content'], 24)),
        'image'          => $img !== '' ? media_url(image_variant($img, 'featured')) : '',   // 16:10, the cards' frame
        'date'           => (string)$p['published_at'],
        'dateLabel'      => format_date((string)$p['published_at']),
        'categories'     => array_map(fn($c) => (string)$c['name'], get_post_categories((int)$p['id'])),
        'readingMinutes' => reading_time((string)$p['content']),
    ];
}

echo json_encode(['ok' => true] + ($project !== '' ? ['project' => $project] : ['page' => $page]) + ['posts' => $out], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
