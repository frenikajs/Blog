<?php
/**
 * comment-submit.php — Receives a comment/reply from a post page, validates it,
 * and stores it as `pending` for admin approval. Uses Post/Redirect/Get so a
 * refresh never re-submits; the result is flashed back via the session.
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/comments.php'; // pulls in functions.php + auth.php

start_session();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . SITE_URL, true, 302);
    exit;
}

$postId   = (int)($_POST['post_id'] ?? 0);
$parentId = (int)($_POST['parent_id'] ?? 0) ?: null;
$name     = trim((string)($_POST['author_name'] ?? ''));
$body     = trim((string)($_POST['comment'] ?? ''));
$honeypot = trim((string)($_POST['website'] ?? '')); // hidden anti-bot field

// Resolve the post first so we always know where to redirect back to.
$post = get_post_by_id($postId);
if (!$post || $post['status'] !== 'published' || !comments_table_exists()) {
    header('Location: ' . SITE_URL, true, 302);
    exit;
}
$backUrl = post_url($post) . '#comment-flash';

// Respect the per-post toggle: refuse submissions when comments are closed.
if ((int)($post['comments_open'] ?? 1) !== 1) {
    $_SESSION['comment_flash'] = [
        'post'    => $postId,
        'type'    => 'error',
        'message' => 'Comments are closed for this post.',
        'old'     => [],
    ];
    header('Location: ' . $backUrl, true, 302);
    exit;
}

/** Flash a message + (on error) the user's input, scoped to this post, then redirect. */
function comment_redirect(string $type, string $message, int $postId, string $backUrl, array $old = []): void {
    $_SESSION['comment_flash'] = [
        'post'    => $postId,
        'type'    => $type,
        'message' => $message,
        'old'     => $old,
    ];
    header('Location: ' . $backUrl, true, 302);
    exit;
}

$old = ['author_name' => $name, 'comment' => $body, 'parent_id' => (int)($parentId ?? 0)];

// 1. CSRF.
if (!verify_csrf($_POST['csrf_token'] ?? '')) {
    comment_redirect('error', 'Your session expired. Please try submitting again.', $postId, $backUrl, $old);
}

// 2. Honeypot — bots fill hidden fields. Silently accept without saving so we
//    don't reveal the trap; a real visitor never sees this field.
if ($honeypot !== '') {
    comment_redirect('success', 'Thanks! Your comment has been submitted and is awaiting approval.', $postId, $backUrl);
}

// 3. Required content.
if ($body === '') {
    comment_redirect('error', 'Please enter a comment before submitting.', $postId, $backUrl, $old);
}

// 4. Length limits (server-side enforcement of the textbox maxlengths).
if (mb_strlen($name) > COMMENT_NAME_MAX) {
    comment_redirect('error', 'Your name must be ' . COMMENT_NAME_MAX . ' characters or fewer.', $postId, $backUrl, $old);
}
if (mb_strlen($body) > COMMENT_BODY_MAX) {
    comment_redirect('error', 'Your comment must be ' . COMMENT_BODY_MAX . ' characters or fewer.', $postId, $backUrl, $old);
}

// 5. Reply target must be an approved comment on this same post.
if ($parentId !== null && !get_approved_parent($parentId, $postId)) {
    comment_redirect('error', 'The comment you’re replying to is no longer available.', $postId, $backUrl, $old);
}

// 6. Threat / injection screen — reject before it ever reaches the database.
if (detect_comment_threat($name, $body) !== null) {
    comment_redirect('error', 'Your comment looks like it contains code or unsafe content, so it was not submitted. Please remove any HTML, scripts or special markup and try again.', $postId, $backUrl, $old);
}

// 7. Rate limit, keyed on the client IP. Checked last so that a visitor fixing
//    a validation error and resubmitting isn't punished for it — only comments
//    that actually reach the table count towards the limit. X-Forwarded-For is
//    ignored on purpose: it is attacker-controlled and would void the limit.
$ip = $_SERVER['REMOTE_ADDR'] ?? null;
$rateMessage = comment_rate_limit_message($ip);
if ($rateMessage !== null) {
    comment_redirect('error', $rateMessage, $postId, $backUrl, $old);
}

// All checks passed — store as pending and notify the moderator.
insert_comment($postId, $parentId, $name, $body, $ip);
send_comment_notification($post, $parentId, $name, $body);

comment_redirect('success', 'Thanks! Your comment has been submitted successfully and will appear once it has been approved.', $postId, $backUrl);
