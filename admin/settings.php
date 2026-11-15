<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/newsletter.php';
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

        // Site-wide (homepage sidebar) mailing-list box. The group must be one
        // of the ids configured in config.php — anything else is discarded, so a
        // stale form can't point signups at an arbitrary group.
        $siteGroup = trim($_POST['newsletter_site_group_id'] ?? '');
        if ($siteGroup === '' || mailerlite_is_valid_group($siteGroup)) {
            set_setting('newsletter_site_group_id', $siteGroup);
        } else {
            $errors[] = 'That mailing list group is not configured in config.php.';
        }
        set_setting('newsletter_site_title',       trim($_POST['newsletter_site_title'] ?? ''));
        set_setting('newsletter_site_description', trim($_POST['newsletter_site_description'] ?? ''));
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
          <label>Homepage Mailing List <small class="muted">(the signup box in the homepage sidebar, under the puzzle)</small></label>
          <?php $mlGroups = mailerlite_groups(); if (!mailerlite_enabled()): ?>
            <p class="muted">
              Set <code>MAILERLITE_API_KEY</code> and <code>MAILERLITE_GROUP_KEYS</code> (the groups come from the Project Tracker registry) in
              <code>config.php</code> to enable it. Until then the sidebar box stays hidden.
            </p>
          <?php else: $siteGroup = get_setting('newsletter_site_group_id'); ?>
            <select name="newsletter_site_group_id" class="form-control">
              <option value="">— Off (don't show the box) —</option>
              <?php foreach ($mlGroups as $gid => $glabel): ?>
                <option value="<?= h($gid) ?>"<?= $siteGroup === (string)$gid ? ' selected' : '' ?>><?= h($glabel) ?></option>
              <?php endforeach; ?>
            </select>
          <?php endif; ?>
        </div>
        <div class="form-group">
          <label>Mailing List Heading <small class="muted">(leave blank for "Never Miss a Puzzle")</small></label>
          <input type="text" name="newsletter_site_title" class="form-control" maxlength="200"
                 value="<?= h(get_setting('newsletter_site_title')) ?>">
        </div>
        <div class="form-group">
          <label>Mailing List Blurb <small class="muted">(the line under the heading)</small></label>
          <input type="text" name="newsletter_site_description" class="form-control" maxlength="500"
                 value="<?= h(get_setting('newsletter_site_description')) ?>">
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

    <!-- Password & login security -->
    <div class="meta-box" style="max-width:400px;margin-top:2rem">
      <h2 class="meta-box-title">Password &amp; Login</h2>
      <p>Change your password, see your last login and recent attempts, or sign out other sessions.</p>
      <p style="margin-top:.75rem"><a href="<?= SITE_URL ?>/admin/security.php" class="btn btn-primary">Open Security</a></p>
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
