<?php
/**
 * security.php — Settings → Security: change the admin password, see the last
 * login and recent login attempts, and sign out other sessions. The password is
 * a bcrypt hash in `admin_auth` (includes/auth.php), never in config.php.
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_login();

$notice = '';
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Invalid request. Please try again.';
    } elseif (($_POST['action'] ?? '') === 'password') {
        $error = change_admin_password(
            $_POST['current_password'] ?? '',
            $_POST['new_password'] ?? '',
            $_POST['confirm_password'] ?? ''
        );
        if ($error === null) {
            $notice = 'Password changed. Any other signed-in browsers have been signed out.';
        } else {
            $errors[] = $error;
        }
    } elseif (($_POST['action'] ?? '') === 'signout_others') {
        admin_sign_out_other_sessions();
        $notice = 'All other sessions have been signed out.';
    }
}

$auth       = admin_auth_row();
$mustChange = admin_must_change_password();
$history    = admin_login_history(25);

function security_when(?string $dt): string {
    return $dt ? date('M j, Y g:i a', strtotime($dt)) : '—';
}

$pageTitle = 'Security';
require __DIR__ . '/partials/head.php';
?>

<div class="admin-wrap">
  <?php require __DIR__ . '/partials/sidebar.php'; ?>
  <main class="admin-main">
    <div class="admin-header"><h1>Security</h1></div>

    <?php if ($notice): ?><div class="notice notice-success"><?= h($notice) ?></div><?php endif; ?>
    <?php foreach ($errors as $e): ?><div class="notice notice-error"><?= h($e) ?></div><?php endforeach; ?>
    <?php if ($mustChange): ?>
      <div class="notice notice-error">You are signed in with the temporary password. Choose a new one below — the rest of the admin unlocks once it's changed.</div>
    <?php endif; ?>
    <?php if ($auth === null): ?>
      <div class="notice notice-error">The password store isn't available yet. Run <a href="<?= SITE_URL ?>/admin/migrate.php">Database Upgrade</a>.</div>
    <?php endif; ?>

    <div class="meta-box" style="max-width:480px">
      <h2 class="meta-box-title">Change Password</h2>
      <form method="post">
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
        <input type="hidden" name="action" value="password">
        <div class="form-group">
          <label for="current_password">Current Password</label>
          <input id="current_password" type="password" name="current_password" class="form-control" autocomplete="current-password" required>
        </div>
        <div class="form-group">
          <label for="new_password">New Password <small class="muted">(at least <?= ADMIN_PASSWORD_MIN_LENGTH ?> characters)</small></label>
          <input id="new_password" type="password" name="new_password" class="form-control" autocomplete="new-password" minlength="<?= ADMIN_PASSWORD_MIN_LENGTH ?>" required>
        </div>
        <div class="form-group">
          <label for="confirm_password">Confirm New Password</label>
          <input id="confirm_password" type="password" name="confirm_password" class="form-control" autocomplete="new-password" minlength="<?= ADMIN_PASSWORD_MIN_LENGTH ?>" required>
        </div>
        <button type="submit" class="btn btn-primary">Change Password</button>
      </form>
    </div>

    <?php if ($auth): ?>
    <div class="meta-box" style="max-width:480px;margin-top:2rem">
      <h2 class="meta-box-title">Account</h2>
      <ul style="list-style:none;line-height:2">
        <li><strong>Last login:</strong> <?= h(security_when($auth['last_login_at'])) ?><?php if ($auth['last_login_ip']): ?> from <?= h($auth['last_login_ip']) ?><?php endif; ?></li>
        <li><strong>Password last changed:</strong> <?= h($auth['password_changed_at'] ? security_when($auth['password_changed_at']) : 'never (temporary password)') ?></li>
        <li><strong>Failed attempts since last login:</strong> <?= (int)$auth['failed_attempts'] ?></li>
        <?php if (login_account_lockout_remaining() > 0): ?>
          <li><strong>Login locked until:</strong> <?= h(security_when($auth['locked_until'])) ?></li>
        <?php endif; ?>
      </ul>
      <p class="muted" style="margin:.5rem 0 1rem">
        Lockouts: <?= LOGIN_MAX_ATTEMPTS ?> wrong passwords from one address locks it out for <?= LOGIN_LOCKOUT_SECONDS / 60 ?> minutes;
        <?= LOGIN_ACCOUNT_MAX_ATTEMPTS ?> in a row from anywhere locks the login for <?= LOGIN_ACCOUNT_LOCKOUT_SECONDS / 60 ?> minutes.
      </p>
      <form method="post">
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
        <input type="hidden" name="action" value="signout_others">
        <button type="submit" class="btn">Sign out all other sessions</button>
      </form>
    </div>

    <div class="meta-box" style="max-width:720px;margin-top:2rem">
      <h2 class="meta-box-title">Recent Login Attempts</h2>
      <?php if (!$history): ?>
        <p class="muted">No login attempts recorded yet.</p>
      <?php else: ?>
        <div style="overflow-x:auto">
        <table class="admin-table">
          <thead><tr><th>When</th><th>Result</th><th>IP address</th><th>Browser</th></tr></thead>
          <tbody>
          <?php foreach ($history as $a): ?>
            <tr>
              <td><?= h(security_when($a['attempted_at'])) ?></td>
              <td style="color:<?= $a['success'] ? '#1e7d34' : '#c0392b' ?>"><?= $a['success'] ? 'Success' : 'Failed' ?></td>
              <td><?= h($a['ip_address']) ?></td>
              <td><small><?= h(mb_strimwidth((string)$a['user_agent'], 0, 70, '…')) ?></small></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
        </div>
      <?php endif; ?>
    </div>
    <?php endif; ?>
  </main>
</div>
<?php require __DIR__ . '/partials/foot.php'; ?>
