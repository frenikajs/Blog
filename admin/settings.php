<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_login();

$db     = db();
$notice = '';
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf($_POST['csrf_token'] ?? '')) {
    $action = $_POST['action'] ?? 'general';

    if ($action === 'general') {
        $notifyEmail = trim($_POST['comment_notify_email'] ?? '');
        if ($notifyEmail !== '' && !filter_var($notifyEmail, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Comment notification email is not a valid email address.';
        }

        // Validate any social/profile URLs that were provided.
        $socialFields = [
            'social_facebook'  => 'Facebook',
            'social_instagram' => 'Instagram',
            'social_linkedin'  => 'LinkedIn',
            'social_youtube'   => 'YouTube',
        ];
        foreach ($socialFields as $key => $label) {
            $val = trim($_POST[$key] ?? '');
            if ($val !== '' && !filter_var($val, FILTER_VALIDATE_URL)) {
                $errors[] = "$label URL is not a valid web address (include https://).";
            }
        }

        set_setting('site_name',        trim($_POST['site_name'] ?? ''));
        set_setting('site_description', trim($_POST['site_description'] ?? ''));
        set_setting('tagline',          trim($_POST['tagline'] ?? ''));
        set_setting('site_author',      trim($_POST['site_author'] ?? ''));
        set_setting('twitter_handle',   trim($_POST['twitter_handle'] ?? ''));
        set_setting('google_analytics', trim($_POST['google_analytics'] ?? ''));
        if (empty($errors)) {
            set_setting('comment_notify_email', $notifyEmail);
            foreach (array_keys($socialFields) as $key) {
                set_setting($key, trim($_POST[$key] ?? ''));
            }
        }

        // OG image upload
        if (!empty($_FILES['og_image']['name'])) {
            $uploaded = handle_image_upload('og_image');
            if ($uploaded) set_setting('default_og_image', SITE_URL . '/' . $uploaded);
        }

        // Publisher logo upload (used in Organization / Article schema)
        if (!empty($_FILES['site_logo']['name'])) {
            $uploadedLogo = handle_image_upload('site_logo');
            if ($uploadedLogo) set_setting('site_logo', SITE_URL . '/' . $uploadedLogo);
        }

        // Display name
        $dname = trim($_POST['display_name'] ?? '');
        if ($dname) {
            $db->prepare('UPDATE admin_user SET display_name = ? WHERE id = 1')->execute([$dname]);
        }

        if (empty($errors)) $notice = 'Settings saved.';
    }

    if ($action === 'password') {
        $currentPass = $_POST['current_password'] ?? '';
        $newPass     = $_POST['new_password'] ?? '';
        $confirmPass = $_POST['confirm_password'] ?? '';

        // Proving knowledge of the current password means a borrowed session —
        // an unattended logged-in browser, a stolen cookie — can't be used to
        // take the account over permanently.
        $row = $db->query('SELECT password_hash FROM settings WHERE name = "admin_password" LIMIT 1')->fetch();
        if (!$row || !password_verify($currentPass, (string)$row['password_hash'])) {
            $errors[] = 'Your current password is not correct.';
        } elseif (strlen($newPass) < 8) {
            $errors[] = 'Password must be at least 8 characters.';
        } elseif ($newPass !== $confirmPass) {
            $errors[] = 'Passwords do not match.';
        } else {
            $hash = password_hash($newPass, PASSWORD_BCRYPT, ['cost' => 12]);
            $db->prepare('UPDATE settings SET password_hash = ? WHERE name = "admin_password"')->execute([$hash]);
            // Re-issue the session id so any parallel session on the old
            // password can't ride along.
            session_regenerate_id(true);
            $notice = 'Password changed successfully.';
        }
    }
}

$adminUser = $db->query('SELECT * FROM admin_user WHERE id = 1')->fetch();
$pageTitle = 'Settings';
require __DIR__ . '/partials/head.php';
?>

<div class="admin-wrap">
  <?php require __DIR__ . '/partials/sidebar.php'; ?>
  <main class="admin-main">
    <div class="admin-header"><h1>Settings</h1></div>

    <?php if ($notice): ?><div class="notice notice-success"><?= h($notice) ?></div><?php endif; ?>
    <?php foreach ($errors as $e): ?><div class="notice notice-error"><?= h($e) ?></div><?php endforeach; ?>

    <!-- General settings -->
    <div class="meta-box" style="max-width:640px">
      <h2 class="meta-box-title">General</h2>
      <form method="post" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
        <input type="hidden" name="action" value="general">

        <div class="form-group">
          <label>Site Name</label>
          <input type="text" name="site_name" class="form-control" value="<?= h(get_setting('site_name', SITE_NAME)) ?>">
        </div>
        <div class="form-group">
          <label>Tagline</label>
          <input type="text" name="tagline" class="form-control" value="<?= h(get_setting('tagline')) ?>" placeholder="A short site description shown in header">
        </div>
        <div class="form-group">
          <label>Site Description <small class="muted">(used in RSS, footer, default meta)</small></label>
          <textarea name="site_description" class="form-control" rows="3"><?= h(get_setting('site_description', SITE_DESCRIPTION)) ?></textarea>
        </div>
        <div class="form-group">
          <label>Your Display Name</label>
          <input type="text" name="display_name" class="form-control" value="<?= h($adminUser['display_name'] ?? '') ?>">
        </div>
        <div class="form-group">
          <label>Author / Publisher Name <small class="muted">(used in article schema &amp; author meta — defaults to site name)</small></label>
          <input type="text" name="site_author" class="form-control" value="<?= h(get_setting('site_author')) ?>" placeholder="<?= h(SITE_NAME) ?>">
        </div>
        <div class="form-group">
          <label>Twitter/X Handle <small class="muted">(e.g. @handle)</small></label>
          <input type="text" name="twitter_handle" class="form-control" value="<?= h(get_setting('twitter_handle')) ?>">
        </div>

        <h3 class="meta-box-title" style="margin-top:1.5rem;font-size:1rem">Social Profiles <small class="muted" style="font-weight:normal">(power the Organization schema search engines use for your knowledge panel)</small></h3>
        <div class="form-group">
          <label>Facebook URL</label>
          <input type="url" name="social_facebook" class="form-control" value="<?= h(get_setting('social_facebook')) ?>" placeholder="https://facebook.com/yourpage">
        </div>
        <div class="form-group">
          <label>Instagram URL</label>
          <input type="url" name="social_instagram" class="form-control" value="<?= h(get_setting('social_instagram')) ?>" placeholder="https://instagram.com/yourhandle">
        </div>
        <div class="form-group">
          <label>LinkedIn URL</label>
          <input type="url" name="social_linkedin" class="form-control" value="<?= h(get_setting('social_linkedin')) ?>" placeholder="https://linkedin.com/in/you">
        </div>
        <div class="form-group">
          <label>YouTube URL</label>
          <input type="url" name="social_youtube" class="form-control" value="<?= h(get_setting('social_youtube')) ?>" placeholder="https://youtube.com/@yourchannel">
        </div>

        <div class="form-group">
          <label>Publisher Logo <small class="muted">(square, used in article rich-result &amp; Organization schema)</small></label>
          <?php $logoImg = get_setting('site_logo'); if ($logoImg): ?>
            <img src="<?= h($logoImg) ?>" alt="" style="max-width:120px;margin-bottom:.5rem;display:block;border-radius:4px">
          <?php endif; ?>
          <input type="file" name="site_logo" accept="image/*" class="form-control">
        </div>
        <div class="form-group">
          <label>Google Analytics ID <small class="muted">(e.g. G-XXXXXXXXXX)</small></label>
          <input type="text" name="google_analytics" class="form-control" value="<?= h(get_setting('google_analytics')) ?>">
        </div>
        <div class="form-group">
          <label>Comment Notification Email <small class="muted">(get an email when a comment needs approval — leave blank to disable)</small></label>
          <input type="email" name="comment_notify_email" class="form-control" value="<?= h(get_setting('comment_notify_email')) ?>" placeholder="you@example.com">
        </div>
        <div class="form-group">
          <label>Default OG Image <small class="muted">(used when post has no featured image)</small></label>
          <?php $ogImg = get_setting('default_og_image'); if ($ogImg): ?>
            <img src="<?= h($ogImg) ?>" alt="" style="max-width:200px;margin-bottom:.5rem;display:block;border-radius:4px">
          <?php endif; ?>
          <input type="file" name="og_image" accept="image/*" class="form-control">
        </div>

        <button type="submit" class="btn btn-primary">Save Settings</button>
      </form>
    </div>

    <!-- Change password -->
    <div class="meta-box" style="max-width:400px;margin-top:2rem">
      <h2 class="meta-box-title">Change Password</h2>
      <form method="post">
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
        <input type="hidden" name="action" value="password">
        <div class="form-group">
          <label>Current Password</label>
          <input type="password" name="current_password" class="form-control" autocomplete="current-password" required>
        </div>
        <div class="form-group">
          <label>New Password</label>
          <input type="password" name="new_password" class="form-control" autocomplete="new-password" required>
        </div>
        <div class="form-group">
          <label>Confirm New Password</label>
          <input type="password" name="confirm_password" class="form-control" autocomplete="new-password" required>
        </div>
        <button type="submit" class="btn btn-primary">Change Password</button>
      </form>
    </div>

    <!-- Site tools -->
    <div class="meta-box" style="max-width:400px;margin-top:2rem">
      <h2 class="meta-box-title">Site Tools</h2>
      <ul style="list-style:none;line-height:2">
        <li><a href="<?= SITE_URL ?>/sitemap.xml" target="_blank">View Sitemap</a></li>
        <li><a href="<?= SITE_URL ?>/feed" target="_blank">View RSS Feed</a></li>
        <li><a href="<?= SITE_URL ?>/robots.txt" target="_blank">View robots.txt</a></li>
        <li><a href="https://search.google.com/search-console" target="_blank" rel="noopener">Google Search Console</a></li>
        <li><a href="https://www.bing.com/webmasters" target="_blank" rel="noopener">Bing Webmaster Tools</a></li>
      </ul>
    </div>

  </main>
</div>

<?php require __DIR__ . '/partials/foot.php'; ?>
