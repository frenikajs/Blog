<?php
// ── admin/image-sizes.php — make the automatic sizes for existing posts ─────
//
// New uploads get their sizes on Save (admin/edit-post.php →
// ensure_image_variants()). This page does the same for every post saved
// before that existed: it walks each post's featured and thumbnail image and
// creates whatever sizes are missing. Safe to run any time — existing sizes are
// skipped unless "Remake all sizes" is ticked. Remote images (hosted elsewhere)
// are left alone and keep showing the original.

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_login();

@set_time_limit(300);
$ran = false; $made = 0; $images = 0; $skipped = 0; $errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Invalid request. Please refresh and try again.';
    } elseif (($why = image_variants_unavailable()) !== '') {
        $errors[] = $why;
    } else {
        $ran   = true;
        $force = !empty($_POST['force']);
        $cols  = 'featured_image' . (post_supports_thumbnail() ? ', thumbnail_image' : '');
        $seen  = [];
        $adopted = 0;
        foreach (db()->query("SELECT $cols FROM posts")->fetchAll() as $row) {
            if (!empty($row['thumbnail_image'])) {
                ensure_image_variants((string)$row['featured_image']);
                $adopted += count(image_adopt_thumbnail($row));
            }
            foreach ($row as $img) {
                $img = trim((string)$img);
                if ($img === '' || isset($seen[$img])) continue;
                $seen[$img] = true;
                if (image_local_path($img) === '') { $skipped++; continue; }   // hosted elsewhere
                $images++;
                $made += count(ensure_image_variants($img, $force));
            }
        }
    }
}

// What's there now, for the summary.
$total = 0; $complete = 0;
try {
    $cols = 'featured_image' . (post_supports_thumbnail() ? ', thumbnail_image' : '');
    $all = [];
    foreach (db()->query("SELECT $cols FROM posts")->fetchAll() as $row) {
        foreach ($row as $img) { $img = trim((string)$img); if ($img !== '' && image_local_path($img) !== '') $all[$img] = true; }
    }
    foreach (array_keys($all) as $img) {
        $total++;
        $has = true;
        foreach (array_keys(IMAGE_VARIANTS) as $k) { if (!is_file(BASE_PATH . '/' . image_variant_path($img, $k))) { $has = false; break; } }
        if ($has) $complete++;
    }
} catch (PDOException $e) { /* table missing: nothing to show */ }

$pageTitle = 'Image Sizes';
require __DIR__ . '/partials/head.php';
?>
<div class="admin-wrap">
  <?php require __DIR__ . '/partials/sidebar.php'; ?>
  <main class="admin-main">
    <div class="admin-header"><h1>Image Sizes</h1></div>

    <?php foreach ($errors as $e): ?><div class="notice notice-error"><?= h($e) ?></div><?php endforeach; ?>
    <?php if ($ran): ?>
      <div class="notice notice-success">Done — <?= $made ?> size<?= $made === 1 ? '' : 's' ?> created across <?= $images ?> image<?= $images === 1 ? '' : 's' ?><?= $skipped ? ', ' . $skipped . ' hosted elsewhere left as they are' : '' ?><?= !empty($adopted) ? '; ' . $adopted . ' card size' . ($adopted === 1 ? '' : 's') . ' now use the post\'s old Thumbnail as their crop' : '' ?>.</div>
    <?php endif; ?>

    <div class="meta-box" style="max-width:720px">
      <h2 class="meta-box-title">Automatic sizes</h2>
      <p>Every post image you upload is saved in these sizes, so each spot on the blog and on the family homepages gets an image made for its frame:</p>
      <ul style="line-height:1.9">
        <?php foreach (IMAGE_VARIANTS as $key => $v): ?>
          <li><strong><?= h($v['label']) ?></strong> — <?= $v['w'] ?><?= $v['h'] ? '×' . $v['h'] : 'px wide' ?> · <span class="muted"><?= h($v['usedOn']) ?></span></li>
        <?php endforeach; ?>
      </ul>
      <p><strong><?= $complete ?> of <?= $total ?></strong> post images have every size.</p>
      <?php if (($why = image_variants_unavailable()) !== ''): ?>
        <p style="color:#c0392b"><?= h($why) ?></p>
      <?php else: ?>
      <form method="post">
        <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
        <label class="checkbox-item" style="margin:.5rem 0 1rem"><input type="checkbox" name="force" value="1"> Remake all sizes (only needed after the sizes themselves change — crops you replaced by hand in the post editor are kept)</label>
        <button type="submit" class="btn btn-primary">Create Missing Sizes</button>
      </form>
      <?php endif; ?>
    </div>
  </main>
</div>
<?php require __DIR__ . '/partials/foot.php'; ?>
