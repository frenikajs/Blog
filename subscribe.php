<?php
/**
 * subscribe.php — Receives an email from a post's mailing-list box and adds the
 * subscriber to that post's configured MailerLite group. Uses Post/Redirect/Get
 * so a refresh never re-submits; the result is flashed back via the session,
 * scoped to the originating post.
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';       // start_session / CSRF helpers
require_once __DIR__ . '/includes/newsletter.php';

start_session();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . SITE_URL, true, 302);
    exit;
}

$postId   = (int)($_POST['post_id'] ?? 0);
$email    = trim((string)($_POST['email'] ?? ''));
$honeypot = trim((string)($_POST['website'] ?? '')); // hidden anti-bot field

// Resolve the post first so we always know where to redirect back to.
$post = $postId ? get_post_by_id($postId) : null;
if (!$post || $post['status'] !== 'published') {
    header('Location: ' . SITE_URL, true, 302);
    exit;
}
$backUrl = post_url($post) . '#newsletter-flash';

/** Flash a message scoped to this post, then redirect back. */
function newsletter_redirect(string $type, string $message, int $postId, string $backUrl): void {
    $_SESSION['newsletter_flash'] = [
        'post'    => $postId,
        'type'    => $type,
        'message' => $message,
    ];
    header('Location: ' . $backUrl, true, 302);
    exit;
}

// The box must actually be enabled for this post and point at a configured group.
$view = post_newsletter_view($post);
if (!$view) {
    header('Location: ' . post_url($post), true, 302);
    exit;
}

// CSRF.
if (!verify_csrf($_POST['csrf_token'] ?? '')) {
    newsletter_redirect('error', 'Your session expired. Please try subscribing again.', $postId, $backUrl);
}

// Honeypot — bots fill hidden fields. Silently accept without subscribing so we
// don't reveal the trap; a real visitor never sees this field.
if ($honeypot !== '') {
    newsletter_redirect('success', 'Thanks! You have been added to the mailing list.', $postId, $backUrl);
}

// Validate the email.
if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    newsletter_redirect('error', 'Please enter a valid email address.', $postId, $backUrl);
}

[$ok, $message] = mailerlite_subscribe($email, $view['group_id']);
newsletter_redirect($ok ? 'success' : 'error', $message, $postId, $backUrl);
