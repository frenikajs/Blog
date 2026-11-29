<?php
/**
 * subscribe.php — Receives an email from a mailing-list box and adds the
 * subscriber to the configured MailerLite group. Serves both the per-post box
 * (post_id > 0, uses that post's group) and the site-wide box in the homepage
 * sidebar (post_id 0, uses the group chosen in Settings). Uses Post/Redirect/Get
 * so a refresh never re-submits; the result is flashed back via the session,
 * scoped to the originating box.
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

// Two callers share this endpoint: the per-post box (post_id > 0) and the
// site-wide box in the homepage sidebar (post_id 0). They differ only in which
// group they subscribe to and where they redirect back to; the validation,
// honeypot and CSRF handling below are identical.
if ($postId > 0) {
    // Resolve the post first so we always know where to redirect back to.
    $post = get_post_by_id($postId);
    if (!$post || $post['status'] !== 'published') {
        header('Location: ' . SITE_URL, true, 302);
        exit;
    }
    $view    = post_newsletter_view($post);
    $homeUrl = post_url($post);
    $backUrl = $homeUrl . '#newsletter-flash';
} else {
    $view    = site_newsletter_view();
    $homeUrl = SITE_URL . '/';
    $backUrl = SITE_URL . '/#newsletter-flash';
}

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

// The box must actually be enabled and point at a configured group.
if (!$view) {
    header('Location: ' . $homeUrl, true, 302);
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
