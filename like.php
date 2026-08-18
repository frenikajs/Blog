<?php
/**
 * like.php — AJAX endpoint for the post "Like" button.
 *
 * Accepts a POST with a valid CSRF token and a post_id, toggles the like for
 * the current session (deduped so one visitor counts once), and returns JSON:
 *   { "ok": true, "liked": true, "likes": 42 }
 * Degrades gracefully if the `likes` column has not been migrated in yet.
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

start_session();

if (!verify_csrf($_POST['csrf_token'] ?? '')) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Invalid token']);
    exit;
}

$postId = (int)($_POST['post_id'] ?? 0);
if ($postId <= 0) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Missing post']);
    exit;
}

// Only allow liking a real, published post.
$post = get_post_by_id($postId);
if (!$post || ($post['status'] ?? '') !== 'published') {
    http_response_code(404);
    echo json_encode(['ok' => false, 'error' => 'Post not found']);
    exit;
}

echo json_encode(toggle_post_like($postId));
