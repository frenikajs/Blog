<?php
// ── project-api.php — the Project Tracker's way in ──────────────────────────
//
// Server-to-server only. Every request carries the shared secret in an
// X-Api-Token header, which must equal PROJECT_API_TOKEN in config.php (and
// BLOG_API_TOKEN in the Tracker's config/integrations.php — two copies of one
// secret; rotate both together). No token configured = the API is off.
//
//   GET  ?post_id=12&project_slug=x          the linked post's state
//   POST {"action":"create", "project_slug":"x", "publish_at":"YYYY-MM-DD HH:MM",
//         "post":{ …the Import Post JSON, docs/BLOG_IMPORT.md… }}
//        → 201 created (scheduled, or draft if the time has passed)
//        → 200 {"existing":true} when a post with that slug already exists
//          (left untouched; linked to the project if it had none)
//   POST {"action":"update", "project_slug":"x", "post_id":12,
//         "publish_at":"YYYY-MM-DD HH:MM",      optional — moves it if still scheduled
//         "image":{"data":"<base64 jpg/png/webp>"}}  optional — becomes the featured image
//
// Every reply is {"ok":true, "post":{id,title,slug,status,publishAt,url,editUrl,hasImage}}
// or {"ok":false, "error":"…"}; a post that no longer exists (or is no longer
// linked to that project) answers 404 with "gone":true so the Tracker can
// forget it. The logic lives in includes/project-link.php.

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/project-link.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');

function project_api_reply(int $status, array $body): void {
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

$token = defined('PROJECT_API_TOKEN') ? (string)PROJECT_API_TOKEN : '';
if (strlen($token) < 32) {
    project_api_reply(503, ['ok' => false, 'error' => 'The blog’s Project Tracker API is off: set PROJECT_API_TOKEN (32+ characters) in config.php.']);
}
if (!hash_equals($token, (string)($_SERVER['HTTP_X_API_TOKEN'] ?? ''))) {
    project_api_reply(401, ['ok' => false, 'error' => 'Wrong or missing API token.']);
}
if (!post_supports_project()) {
    project_api_reply(409, ['ok' => false, 'error' => 'The blog database is missing posts.project_slug — run Admin → Database Upgrade (admin/migrate.php).']);
}

publish_due_posts();   // so a status read back is current

$method = $_SERVER['REQUEST_METHOD'];
$in     = $method === 'POST' ? json_decode((string)file_get_contents('php://input'), true) : $_GET;
if (!is_array($in)) project_api_reply(400, ['ok' => false, 'error' => 'The request body must be a JSON object.']);

$projectSlug = clean_project_slug((string)($in['project_slug'] ?? ''));
if ($projectSlug === '') project_api_reply(422, ['ok' => false, 'error' => 'project_slug is required (lowercase letters, numbers and hyphens).']);

$publishTs = null;
if (isset($in['publish_at']) && $in['publish_at'] !== null && $in['publish_at'] !== '') {
    $publishTs = project_parse_when((string)$in['publish_at']);
    if ($publishTs === null) project_api_reply(422, ['ok' => false, 'error' => 'publish_at must be "YYYY-MM-DD HH:MM" (America/Chicago).']);
}

try {
    // ── create ──
    if ($method === 'POST' && ($in['action'] ?? '') === 'create') {
        if (!is_array($in['post'] ?? null)) project_api_reply(422, ['ok' => false, 'error' => '"post" must be the blog post JSON object.']);
        [$status, $body] = project_create_post($projectSlug, $in['post'], $publishTs);
        project_api_reply($status, $body);
    }

    // ── status / update: both name an existing linked post ──
    $postId = (int)($in['post_id'] ?? 0);
    if ($postId <= 0) project_api_reply(422, ['ok' => false, 'error' => 'post_id is required.']);
    $post = project_post($postId, $projectSlug);
    if (!$post) {
        project_api_reply(404, ['ok' => false, 'gone' => true, 'error' => "Blog post #$postId is gone or no longer linked to $projectSlug."]);
    }

    if ($method === 'GET') project_api_reply(200, ['ok' => true, 'post' => project_post_summary($post)]);

    if ($method === 'POST' && ($in['action'] ?? '') === 'update') {
        $out = ['ok' => true];
        if ($publishTs !== null) $out['date'] = project_move_post($post, $publishTs);
        if (isset($in['image'])) {
            $data = is_array($in['image']) ? (string)($in['image']['data'] ?? '') : '';
            $err  = project_set_post_image($post, $data);
            if ($err !== '') project_api_reply(422, ['ok' => false, 'error' => $err]);
            $out['image'] = true;
        }
        $out['post'] = project_post_summary(project_post($postId, $projectSlug) ?? $post);
        project_api_reply(200, $out);
    }

    project_api_reply(405, ['ok' => false, 'error' => 'Use GET, or POST with action "create" or "update".']);
} catch (PDOException $e) {
    error_log('project-api: ' . $e->getMessage());
    project_api_reply(500, ['ok' => false, 'error' => 'Blog database error — see the blog’s error log.']);
}
