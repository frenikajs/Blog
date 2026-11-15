<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/db.php';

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

// ── Admin credential store ─────────────────────────────────────────────────
// The admin password lives in the database (`admin_auth`, one row, bcrypt
// hash) — never in config.php — so copying a config file between machines can't
// change or break it. The same row records the last login and the account-wide
// failure count; `admin_login_log` keeps every attempt for the per-IP throttle
// and the history shown under Settings → Security.
//
// The table creates itself on first use (seeded with ADMIN_DEFAULT_PASSWORD and
// flagged "must change"), because migrate.php sits behind the very login this
// table backs. Until it exists the legacy `settings.admin_password` hash is used.

if (!defined('LOGIN_MAX_ATTEMPTS'))            define('LOGIN_MAX_ATTEMPTS', 5);       // per IP
if (!defined('LOGIN_LOCKOUT_SECONDS'))         define('LOGIN_LOCKOUT_SECONDS', 900);  // 15 min
if (!defined('LOGIN_ACCOUNT_MAX_ATTEMPTS'))    define('LOGIN_ACCOUNT_MAX_ATTEMPTS', 20); // all IPs, in a row
if (!defined('LOGIN_ACCOUNT_LOCKOUT_SECONDS')) define('LOGIN_ACCOUNT_LOCKOUT_SECONDS', 1800); // 30 min
if (!defined('LOGIN_LOG_KEEP_DAYS'))           define('LOGIN_LOG_KEEP_DAYS', 90);
if (!defined('ADMIN_PASSWORD_MIN_LENGTH'))     define('ADMIN_PASSWORD_MIN_LENGTH', 10);
// Temporary first password. The account is flagged so the admin is sent
// straight to Security to replace it, and it can never be chosen again.
const ADMIN_DEFAULT_PASSWORD = 'abc123';

function admin_password_hash(string $password): string {
    return password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
}

function admin_auth_schema_sql(): array {
    return [
        "CREATE TABLE IF NOT EXISTS admin_auth (
            id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
            password_hash VARCHAR(255) NOT NULL,
            must_change_password TINYINT(1) NOT NULL DEFAULT 0,
            password_changed_at DATETIME NULL DEFAULT NULL,
            last_login_at DATETIME NULL DEFAULT NULL,
            last_login_ip VARCHAR(45) NULL DEFAULT NULL,
            last_login_agent VARCHAR(255) NULL DEFAULT NULL,
            failed_attempts INT UNSIGNED NOT NULL DEFAULT 0,
            last_failed_at DATETIME NULL DEFAULT NULL,
            locked_until DATETIME NULL DEFAULT NULL,
            session_version INT UNSIGNED NOT NULL DEFAULT 1,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS admin_login_log (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            attempted_at DATETIME NOT NULL,
            ip_address VARCHAR(45) NOT NULL,
            user_agent VARCHAR(255) NULL DEFAULT NULL,
            success TINYINT(1) NOT NULL DEFAULT 0,
            INDEX idx_ip_time (ip_address, attempted_at),
            INDEX idx_time (attempted_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    ];
}

/**
 * Create the credential tables if missing and seed the single admin row.
 * Idempotent. $initialPassword null = the temporary ADMIN_DEFAULT_PASSWORD
 * (flagged must-change); install.php passes the password typed at setup.
 * Returns true when the store is usable.
 */
function admin_auth_ensure(?string $initialPassword = null, ?PDO $pdo = null): bool {
    static $ready = null;
    if ($ready === true && $pdo === null) return true;
    $shared = $pdo === null;
    $pdo = $pdo ?? db();
    try {
        // Cheap path for every request after the first ever.
        if ($shared && $pdo->query('SELECT COUNT(*) FROM admin_auth WHERE id = 1')->fetchColumn()) {
            return $ready = true;
        }
    } catch (PDOException $e) {
        // Table missing — create it below.
    }
    try {
        foreach (admin_auth_schema_sql() as $sql) $pdo->exec($sql);
        $mustChange = $initialPassword === null ? 1 : 0;
        $pdo->prepare('INSERT IGNORE INTO admin_auth (id, password_hash, must_change_password, password_changed_at)
                       VALUES (1, ?, ?, ?)')
            ->execute([admin_password_hash($initialPassword ?? ADMIN_DEFAULT_PASSWORD), $mustChange,
                       $mustChange ? null : date('Y-m-d H:i:s')]);
        return $shared ? $ready = true : true;
    } catch (PDOException $e) {
        if (!$shared) throw $e;
        // No CREATE privilege or similar — fall back to the legacy settings hash.
        return $ready = false;
    }
}

/** The admin_auth row, or null when the store is unavailable. */
function admin_auth_row(): ?array {
    if (!admin_auth_ensure()) return null;
    try {
        $row = db()->query('SELECT * FROM admin_auth WHERE id = 1')->fetch();
        return $row ?: null;
    } catch (PDOException $e) {
        return null;
    }
}

function login_client_ip(): string {
    // Deliberately only REMOTE_ADDR: X-Forwarded-For is attacker-controlled and
    // would let anyone reset their own counter by varying the header.
    return substr((string)($_SERVER['REMOTE_ADDR'] ?? 'unknown'), 0, 45);
}

function login_user_agent(): string {
    return mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
}

function auth_now(): string { return date('Y-m-d H:i:s'); }

function is_logged_in(): bool {
    start_session();
    if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) return false;
    // A password change (or "sign out other sessions") bumps session_version,
    // which ends every session started before it.
    $row = admin_auth_row();
    if ($row && (int)($_SESSION['auth_version'] ?? 0) !== (int)$row['session_version']) {
        $_SESSION = [];
        return false;
    }
    return true;
}

/** True while the admin is still on the temporary password. */
function admin_must_change_password(): bool {
    $row = admin_auth_row();
    return $row !== null && (int)$row['must_change_password'] === 1;
}

function require_login(): void {
    if (!is_logged_in()) {
        header('Location: ' . SITE_URL . '/admin/login.php');
        exit;
    }
    // Nothing else in the admin opens until the temporary password is replaced.
    if (admin_must_change_password() && basename($_SERVER['PHP_SELF'] ?? '') !== 'security.php') {
        header('Location: ' . SITE_URL . '/admin/security.php');
        exit;
    }
}

// ── Login throttling ───────────────────────────────────────────────────────
// Two independent locks. Per IP: LOGIN_MAX_ATTEMPTS failures inside
// LOGIN_LOCKOUT_SECONDS lock that address out. Account-wide: every
// LOGIN_ACCOUNT_MAX_ATTEMPTS failures in a row (from anywhere) lock the account
// for LOGIN_ACCOUNT_LOCKOUT_SECONDS, which stops a brute force spread across
// many addresses. A successful login resets both.

/** Seconds left on this IP's lockout (log table), or null if the log is unavailable. */
function login_ip_lockout_remaining(): ?int {
    if (!admin_auth_ensure()) return null;
    try {
        $ip = login_client_ip();
        $stmt = db()->prepare(
            'SELECT COUNT(*) AS n, MAX(attempted_at) AS latest FROM admin_login_log
             WHERE ip_address = ? AND success = 0 AND attempted_at > ?
               AND attempted_at > COALESCE((SELECT MAX(attempted_at) FROM admin_login_log l2
                                            WHERE l2.ip_address = ? AND l2.success = 1), "1970-01-01")'
        );
        $stmt->execute([$ip, date('Y-m-d H:i:s', time() - LOGIN_LOCKOUT_SECONDS), $ip]);
        $r = $stmt->fetch();
        if ((int)$r['n'] < LOGIN_MAX_ATTEMPTS) return 0;
        return max(0, strtotime($r['latest']) + LOGIN_LOCKOUT_SECONDS - time());
    } catch (PDOException $e) {
        return null;
    }
}

function login_account_lockout_remaining(): int {
    $row = admin_auth_row();
    if (!$row || empty($row['locked_until'])) return 0;
    return max(0, strtotime($row['locked_until']) - time());
}

/** Seconds remaining before this client may try again, or 0. */
function login_lockout_remaining(): int {
    $ip = login_ip_lockout_remaining();
    if ($ip === null) $ip = legacy_login_lockout_remaining();
    return max($ip, login_account_lockout_remaining());
}

function login_log_attempt(bool $success): void {
    try {
        db()->prepare('INSERT INTO admin_login_log (attempted_at, ip_address, user_agent, success) VALUES (?, ?, ?, ?)')
            ->execute([auth_now(), login_client_ip(), login_user_agent(), $success ? 1 : 0]);
    } catch (PDOException $e) {
        // Logging must never be why a login fails.
    }
}

function login_record_failure(): void {
    if (!admin_auth_ensure()) { legacy_login_record_failure(); return; }
    login_log_attempt(false);
    try {
        $row = admin_auth_row();
        $failed = (int)($row['failed_attempts'] ?? 0) + 1;
        $lockUntil = $failed % LOGIN_ACCOUNT_MAX_ATTEMPTS === 0
            ? date('Y-m-d H:i:s', time() + LOGIN_ACCOUNT_LOCKOUT_SECONDS)
            : ($row['locked_until'] ?? null);
        db()->prepare('UPDATE admin_auth SET failed_attempts = ?, last_failed_at = ?, locked_until = ? WHERE id = 1')
            ->execute([$failed, auth_now(), $lockUntil]);
    } catch (PDOException $e) {
        // Throttle store unavailable — the login itself already failed.
    }
}

function login(string $password): bool {
    start_session();

    if (login_lockout_remaining() > 0) {
        return false;
    }

    $row = admin_auth_row();
    if ($row === null) return legacy_login($password);

    if (!password_verify($password, (string)$row['password_hash'])) {
        login_record_failure();
        return false;
    }

    // Keep the hash current if PHP's bcrypt defaults ever move on.
    if (password_needs_rehash($row['password_hash'], PASSWORD_BCRYPT, ['cost' => 12])) {
        db()->prepare('UPDATE admin_auth SET password_hash = ? WHERE id = 1')->execute([admin_password_hash($password)]);
    }

    login_log_attempt(true);
    db()->prepare('UPDATE admin_auth SET last_login_at = ?, last_login_ip = ?, last_login_agent = ?,
                          failed_attempts = 0, locked_until = NULL WHERE id = 1')
        ->execute([auth_now(), login_client_ip(), login_user_agent()]);
    try {
        db()->prepare('DELETE FROM admin_login_log WHERE attempted_at < ?')
            ->execute([date('Y-m-d H:i:s', time() - LOGIN_LOG_KEEP_DAYS * 86400)]);
    } catch (PDOException $e) {}

    session_regenerate_id(true);
    $_SESSION['admin_logged_in'] = true;
    $_SESSION['auth_version']    = (int)$row['session_version'];
    // Shown once on the dashboard so an unexpected earlier login stands out.
    $_SESSION['login_flash'] = [
        'previous_at'    => $row['last_login_at'],
        'previous_ip'    => $row['last_login_ip'],
        'failed_between' => (int)$row['failed_attempts'],
    ];
    return true;
}

/**
 * Change the admin password. Returns an error message, or null on success.
 * Requires the current password, so a borrowed session can't be turned into a
 * permanent takeover; ends every other session.
 */
function change_admin_password(string $current, string $new, string $confirm): ?string {
    $row = admin_auth_row();
    if ($row === null) return 'The password store is unavailable — run Database Upgrade first.';
    if (!password_verify($current, (string)$row['password_hash'])) return 'Your current password is not correct.';
    if (mb_strlen($new) < ADMIN_PASSWORD_MIN_LENGTH) return 'The new password must be at least ' . ADMIN_PASSWORD_MIN_LENGTH . ' characters.';
    if ($new !== $confirm) return 'The new passwords do not match.';
    if ($new === ADMIN_DEFAULT_PASSWORD || $new === $current) return 'Choose a password different from the current one.';

    $version = (int)$row['session_version'] + 1;
    db()->prepare('UPDATE admin_auth SET password_hash = ?, must_change_password = 0, password_changed_at = ?,
                          session_version = ? WHERE id = 1')
        ->execute([admin_password_hash($new), auth_now(), $version]);
    session_regenerate_id(true);
    $_SESSION['auth_version'] = $version;
    return null;
}

/** End every admin session except this one. */
function admin_sign_out_other_sessions(): void {
    $row = admin_auth_row();
    if ($row === null) return;
    $version = (int)$row['session_version'] + 1;
    db()->prepare('UPDATE admin_auth SET session_version = ? WHERE id = 1')->execute([$version]);
    session_regenerate_id(true);
    $_SESSION['auth_version'] = $version;
}

/** Most recent login attempts, newest first. */
function admin_login_history(int $limit = 20): array {
    if (!admin_auth_ensure()) return [];
    try {
        $stmt = db()->prepare('SELECT * FROM admin_login_log ORDER BY attempted_at DESC, id DESC LIMIT ?');
        $stmt->bindValue(1, $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    } catch (PDOException $e) {
        return [];
    }
}

// ── Legacy fallback (settings.admin_password) ──────────────────────────────
// Only used if admin_auth can't be created (e.g. the DB user lacks CREATE).

function login_throttle_key(): string {
    return 'login_attempts_' . substr(hash('sha256', login_client_ip()), 0, 32);
}

function legacy_login_throttle_state(): array {
    require_once __DIR__ . '/functions.php';
    try {
        $raw = get_setting(login_throttle_key(), '');
    } catch (PDOException $e) {
        return ['count' => 0, 'until' => 0];
    }
    $data = $raw !== '' ? json_decode($raw, true) : null;
    if (!is_array($data)) return ['count' => 0, 'until' => 0];
    return ['count' => (int)($data['count'] ?? 0), 'until' => (int)($data['until'] ?? 0)];
}

function legacy_login_lockout_remaining(): int {
    $state = legacy_login_throttle_state();
    if ($state['count'] < LOGIN_MAX_ATTEMPTS) return 0;
    return max(0, $state['until'] - time());
}

function legacy_login_record_failure(): void {
    require_once __DIR__ . '/functions.php';
    $state   = legacy_login_throttle_state();
    $expired = $state['until'] > 0 && $state['until'] <= time();
    try {
        set_setting(login_throttle_key(), json_encode([
            'count' => $expired ? 1 : $state['count'] + 1,
            'until' => time() + LOGIN_LOCKOUT_SECONDS,
        ]));
    } catch (PDOException $e) {}
}

function legacy_login(string $password): bool {
    try {
        $row = db()->query('SELECT password_hash FROM settings WHERE name = "admin_password" LIMIT 1')->fetch();
    } catch (PDOException $e) {
        $row = null;
    }
    if ($row && password_verify($password, (string)$row['password_hash'])) {
        try { db()->prepare('DELETE FROM settings WHERE name = ?')->execute([login_throttle_key()]); } catch (PDOException $e) {}
        session_regenerate_id(true);
        $_SESSION['admin_logged_in'] = true;
        return true;
    }
    legacy_login_record_failure();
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
