<?php
require_once __DIR__ . '/../config.php';

// Whether this request reached us over TLS. $_SERVER['HTTPS'] is set to the
// literal string "off" by some SAPIs (so isset() alone is not an answer), and is
// absent entirely behind a TLS-terminating proxy — hence the forwarded header
// and the SITE_URL scheme as the final authority.
function is_https(): bool {
    if (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') return true;
    if (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https') return true;
    if (!empty($_SERVER['HTTP_X_FORWARDED_SSL']) && strtolower((string)$_SERVER['HTTP_X_FORWARDED_SSL']) === 'on') return true;
    if ((int)($_SERVER['SERVER_PORT'] ?? 0) === 443) return true;
    return defined('SITE_URL') && stripos(SITE_URL, 'https://') === 0;
}

function start_session(): void {
    if (session_status() === PHP_SESSION_NONE) {
        session_name('blog_session');
        session_set_cookie_params([
            'lifetime' => 86400 * 30,
            'path'     => '/',
            'secure'   => is_https(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }
}

function is_logged_in(): bool {
    start_session();
    return isset($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true;
}

function require_login(): void {
    if (!is_logged_in()) {
        header('Location: ' . SITE_URL . '/admin/login.php');
        exit;
    }
}

// ── Login throttling ───────────────────────────────────────────────────────
// There is exactly one password on this site and no second factor, so an
// unthrottled login form is a standing offer to brute-force it. Failures are
// counted per client IP in the existing `settings` key/value store (no schema
// change, so an un-migrated database still works) and the form locks that IP out
// for a spell once the limit is hit.

if (!defined('LOGIN_MAX_ATTEMPTS')) define('LOGIN_MAX_ATTEMPTS', 5);
if (!defined('LOGIN_LOCKOUT_SECONDS')) define('LOGIN_LOCKOUT_SECONDS', 900); // 15 min

function login_client_ip(): string {
    // Deliberately only REMOTE_ADDR: X-Forwarded-For is attacker-controlled and
    // would let anyone reset their own counter by varying the header.
    return (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
}

function login_throttle_key(): string {
    return 'login_attempts_' . substr(hash('sha256', login_client_ip()), 0, 32);
}

/** Current throttle state for this IP: ['count' => int, 'until' => int]. */
function login_throttle_state(): array {
    require_once __DIR__ . '/functions.php';
    try {
        $raw = get_setting(login_throttle_key(), '');
    } catch (PDOException $e) {
        return ['count' => 0, 'until' => 0];
    }
    $data = $raw !== '' ? json_decode($raw, true) : null;
    if (!is_array($data)) return ['count' => 0, 'until' => 0];
    return [
        'count' => (int)($data['count'] ?? 0),
        'until' => (int)($data['until'] ?? 0),
    ];
}

/**
 * Seconds remaining on this IP's lockout, or 0 when it may try again.
 * Locked out only once the failure count has reached the limit inside the
 * window; below that the stored `until` is just the window's expiry.
 */
function login_lockout_remaining(): int {
    $state = login_throttle_state();
    if ($state['count'] < LOGIN_MAX_ATTEMPTS) return 0;
    $left = $state['until'] - time();
    return $left > 0 ? $left : 0;
}

function login_record_failure(): void {
    require_once __DIR__ . '/functions.php';
    $state = login_throttle_state();
    // A lapsed window starts the count over rather than accumulating forever.
    $expired = $state['until'] > 0 && $state['until'] <= time();
    $count   = $expired ? 1 : $state['count'] + 1;
    try {
        set_setting(login_throttle_key(), json_encode([
            'count' => $count,
            'until' => time() + LOGIN_LOCKOUT_SECONDS,
        ]));
    } catch (PDOException $e) {
        // Throttle store unavailable — the login itself already failed.
    }
}

function login_clear_failures(): void {
    require_once __DIR__ . '/functions.php';
    try {
        db()->prepare('DELETE FROM settings WHERE name = ?')->execute([login_throttle_key()]);
    } catch (PDOException $e) {
        // Nothing to clean up that matters.
    }
}

function login(string $password): bool {
    require_once __DIR__ . '/db.php';
    start_session();

    if (login_lockout_remaining() > 0) {
        return false;
    }

    $stmt = db()->prepare('SELECT password_hash FROM settings WHERE name = "admin_password" LIMIT 1');
    $stmt->execute();
    $row = $stmt->fetch();
    if ($row && password_verify($password, $row['password_hash'])) {
        login_clear_failures();
        session_regenerate_id(true);
        $_SESSION['admin_logged_in'] = true;
        return true;
    }
    login_record_failure();
    return false;
}

function logout(): void {
    start_session();
    $_SESSION = [];
    session_destroy();
}

function csrf_token(): string {
    start_session();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verify_csrf(string $token): bool {
    start_session();
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}
