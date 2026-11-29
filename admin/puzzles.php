<?php
/**
 * puzzles.php — manage the "Puzzle of the Week" cards shown in the homepage
 * sidebar. Each puzzle holds a puzzle image, an optional answer image, and the
 * date it goes live. The newest due puzzle is the current one; the answer shown
 * underneath it belongs to the puzzle before it. See includes/puzzles.php.
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/puzzles.php';
require_login();

$db     = db();
$notice = '';
$errors = [];

/**
 * Remove a puzzle image from disk. Guarded to the uploads/ tree so a bad value
 * in the column can never point unlink() at something else, and skipped for
 * absolute URLs (an image that was pasted in rather than uploaded).
 */
function puzzle_delete_image(?string $path): void {
    $path = trim((string)$path);
    if ($path === '' || !str_starts_with($path, 'uploads/') || str_contains($path, '..')) return;
    $abs = BASE_PATH . '/' . $path;
    if (is_file($abs)) unlink($abs);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf($_POST['csrf_token'] ?? '')) {
    $action = $_POST['action'] ?? '';

    if (!puzzles_table_exists()) {
        $errors[] = 'Run the Database Upgrade (migrate) first to enable puzzles.';
    } elseif ($action === 'add_puzzle') {
        $title     = trim($_POST['title'] ?? '');
        $caption   = trim($_POST['caption'] ?? '');
        $publishAt = trim($_POST['publish_at'] ?? '');

        if ($title === '')                                   { $errors[] = 'Puzzle title required.'; }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $publishAt)) { $errors[] = 'Pick a valid publish date.'; }
        if (empty($_FILES['puzzle_image']['name']))           { $errors[] = 'A puzzle image is required.'; }

        if (empty($errors)) {
            $puzzleImg = handle_image_upload('puzzle_image');
            if (!$puzzleImg) {
                $errors[] = 'The puzzle image could not be uploaded (JPEG, PNG, GIF or WebP only).';
            } else {
                $answerImg = !empty($_FILES['answer_image']['name']) ? handle_image_upload('answer_image') : null;
                if (!empty($_FILES['answer_image']['name']) && !$answerImg) {
                    $errors[] = 'The answer image could not be uploaded — the puzzle was saved without it.';
                }
                $db->prepare(
                    'INSERT INTO puzzles (title, caption, puzzle_image, answer_image, publish_at) VALUES (?, ?, ?, ?, ?)'
                )->execute([$title, $caption !== '' ? $caption : null, $puzzleImg, $answerImg, $publishAt]);
                if (empty($errors)) $notice = 'Puzzle added.';
            }
        }
    } elseif ($action === 'update_puzzle') {
        $id        = (int)($_POST['puzzle_id'] ?? 0);
        $puzzle    = get_puzzle($id);
        $title     = trim($_POST['title'] ?? '');
        $caption   = trim($_POST['caption'] ?? '');
        $publishAt = trim($_POST['publish_at'] ?? '');

        if (!$puzzle)                                             { $errors[] = 'Puzzle not found.'; }
        elseif ($title === '')                                    { $errors[] = 'Puzzle title required.'; }
        elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $publishAt))  { $errors[] = 'Pick a valid publish date.'; }
        else {
            $puzzleImg = $puzzle['puzzle_image'];
            $answerImg = $puzzle['answer_image'];

            // A new upload replaces the old file rather than orphaning it.
            if (!empty($_FILES['puzzle_image']['name'])) {
                $newImg = handle_image_upload('puzzle_image');
                if ($newImg) { puzzle_delete_image($puzzleImg); $puzzleImg = $newImg; }
                else         { $errors[] = 'The new puzzle image could not be uploaded — the old one was kept.'; }
            }
            if (!empty($_FILES['answer_image']['name'])) {
                $newAns = handle_image_upload('answer_image');
                if ($newAns) { puzzle_delete_image($answerImg); $answerImg = $newAns; }
                else         { $errors[] = 'The new answer image could not be uploaded — the old one was kept.'; }
            } elseif (!empty($_POST['remove_answer'])) {
                puzzle_delete_image($answerImg);
                $answerImg = null;
            }

            $db->prepare(
                'UPDATE puzzles SET title = ?, caption = ?, puzzle_image = ?, answer_image = ?, publish_at = ? WHERE id = ?'
            )->execute([$title, $caption !== '' ? $caption : null, $puzzleImg, $answerImg, $publishAt, $id]);
            if (empty($errors)) $notice = 'Puzzle updated.';
        }
    } elseif ($action === 'delete_puzzle') {
        $id     = (int)($_POST['puzzle_id'] ?? 0);
        $puzzle = get_puzzle($id);
        if ($puzzle) {
            puzzle_delete_image($puzzle['puzzle_image']);
            puzzle_delete_image($puzzle['answer_image']);
            $db->prepare('DELETE FROM puzzles WHERE id = ?')->execute([$id]);
            $notice = 'Puzzle deleted.';
        }
    }
}

$hasTable  = puzzles_table_exists();
$puzzles   = get_all_puzzles();
$week      = puzzle_of_the_week();
$currentId = (int)($week['current']['id']  ?? 0);
$prevId    = (int)($week['previous']['id'] ?? 0);
$today     = date('Y-m-d');

$pageTitle = 'Puzzles';
require __DIR__ . '/partials/head.php';
?>

<div class="admin-wrap">
  <?php require __DIR__ . '/partials/sidebar.php'; ?>
  <main class="admin-main">
    <div class="admin-header"><h1>Puzzle of the Week</h1></div>

    <?php if ($notice): ?><div class="notice notice-success"><?= h($notice) ?></div><?php endif; ?>
    <?php foreach ($errors as $e): ?><div class="notice notice-error"><?= h($e) ?></div><?php endforeach; ?>

    <?php if (!$hasTable): ?>
      <div class="notice notice-error">
        The <code>puzzles</code> table doesn't exist yet.
        <a href="<?= SITE_URL ?>/admin/migrate.php">Run the database upgrade</a> to enable this section.
      </div>
    <?php endif; ?>

    <p class="muted" style="max-width:640px">
      The homepage sidebar shows the newest puzzle whose publish date has arrived, and
      underneath it the <strong>answer image of the puzzle before it</strong>. So upload this
      week's answer now — visitors won't see it until next week's puzzle goes live.
    </p>

    <div class="meta-box" style="max-width:640px;margin-top:1.25rem">
      <h2 class="meta-box-title">Add a puzzle</h2>
      <form method="post" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
        <input type="hidden" name="action" value="add_puzzle">
        <div class="form-group">
          <label>Title</label>
          <input type="text" name="title" class="form-control" maxlength="200" required
                 placeholder="e.g. Week 12 — Spot the Difference">
        </div>
        <div class="form-group">
          <label>Caption <small class="muted">(optional — a line of hint or flavour under the image)</small></label>
          <input type="text" name="caption" class="form-control" maxlength="500">
        </div>
        <div class="form-group">
          <label>Goes live on</label>
          <input type="date" name="publish_at" class="form-control" value="<?= h($today) ?>" required>
        </div>
        <div class="form-group">
          <label>Puzzle image</label>
          <input type="file" name="puzzle_image" class="form-control" accept="image/*" required>
          <small class="muted">JPEG, PNG, GIF or WebP.</small>
        </div>
        <div class="form-group">
          <label>Answer image <small class="muted">(optional — shown once the next puzzle goes live)</small></label>
          <input type="file" name="answer_image" class="form-control" accept="image/*">
        </div>
        <button type="submit" class="btn btn-primary"<?= $hasTable ? '' : ' disabled' ?>>Add Puzzle</button>
      </form>
    </div>

    <h2 style="margin-top:2rem">All puzzles</h2>
    <table class="admin-table">
      <thead><tr><th>Puzzle</th><th>Title</th><th>Goes live</th><th>Answer</th><th>Status</th><th></th></tr></thead>
      <tbody>
        <?php foreach ($puzzles as $p):
          $pImg = media_url($p['puzzle_image']);
          $aImg = !empty($p['answer_image']) ? media_url($p['answer_image']) : '';
        ?>
        <tr class="inline-row" data-edit-row>
          <td data-label="Puzzle">
            <span class="inline-view">
              <?php if ($pImg !== ''): ?>
                <img src="<?= h($pImg) ?>" alt="" class="puzzle-admin-thumb">
              <?php endif; ?>
            </span>
          </td>
          <td data-label="Title">
            <span class="inline-view"><strong><?= h($p['title']) ?></strong></span>
            <?php if (!empty($p['caption'])): ?>
              <small class="muted inline-view" style="display:block"><?= h($p['caption']) ?></small>
            <?php endif; ?>
          </td>
          <td data-label="Goes live"><span class="inline-view"><?= h(format_date($p['publish_at'], 'M j, Y')) ?></span></td>
          <td data-label="Answer">
            <span class="inline-view">
              <?php if ($aImg !== ''): ?>
                <img src="<?= h($aImg) ?>" alt="" class="puzzle-admin-thumb">
              <?php else: ?>
                <span class="muted">—</span>
              <?php endif; ?>
            </span>
          </td>
          <td data-label="Status">
            <span class="inline-view">
              <?php if ((int)$p['id'] === $currentId): ?>
                <strong style="color:#1e7d34">★ This week</strong>
              <?php elseif ((int)$p['id'] === $prevId): ?>
                <span style="color:#7b2ff7">Answer showing</span>
              <?php elseif ($p['publish_at'] > $today): ?>
                <span class="muted">Scheduled</span>
              <?php else: ?>
                <span class="muted">Archived</span>
              <?php endif; ?>
            </span>
          </td>
          <td data-label="Actions" class="inline-actions">
            <span class="inline-view">
              <button type="button" class="btn-link" data-edit-toggle>Edit</button>
              <form method="post" style="display:inline" onsubmit="return confirm('Delete this puzzle and its images?')">
                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                <input type="hidden" name="action" value="delete_puzzle">
                <input type="hidden" name="puzzle_id" value="<?= (int)$p['id'] ?>">
                <button type="submit" class="btn-link danger">Delete</button>
              </form>
            </span>
          </td>
        </tr>
        <tr class="inline-edit-row" data-edit-form hidden>
          <td colspan="6">
            <form method="post" class="inline-edit" enctype="multipart/form-data">
              <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
              <input type="hidden" name="action" value="update_puzzle">
              <input type="hidden" name="puzzle_id" value="<?= (int)$p['id'] ?>">
              <div class="inline-edit-fields">
                <label>Title
                  <input type="text" name="title" class="form-control" value="<?= h($p['title']) ?>" maxlength="200" required>
                </label>
                <label>Caption
                  <input type="text" name="caption" class="form-control" value="<?= h($p['caption'] ?? '') ?>" maxlength="500">
                </label>
                <label>Goes live on
                  <input type="date" name="publish_at" class="form-control" value="<?= h($p['publish_at']) ?>" required>
                </label>
                <label>Replace puzzle image <small class="muted">(leave empty to keep)</small>
                  <input type="file" name="puzzle_image" class="form-control" accept="image/*">
                </label>
                <label>Replace answer image <small class="muted">(leave empty to keep)</small>
                  <input type="file" name="answer_image" class="form-control" accept="image/*">
                </label>
                <?php if ($aImg !== ''): ?>
                <label style="display:flex;align-items:center;gap:.5rem">
                  <input type="checkbox" name="remove_answer" value="1"> Remove the current answer image
                </label>
                <?php endif; ?>
              </div>
              <div class="inline-edit-actions">
                <button type="submit" class="btn btn-primary">Save</button>
                <button type="button" class="btn btn-secondary" data-edit-cancel>Cancel</button>
              </div>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php if (empty($puzzles)): ?>
          <tr><td colspan="6" class="muted" style="padding:1.5rem">No puzzles yet — add the first one above.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>

  </main>
</div>

<script>
(function () {
  // Same inline-edit pairing as Categories & Tags: each display row is followed
  // by its hidden edit row.
  document.querySelectorAll('[data-edit-toggle]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var row  = btn.closest('[data-edit-row]');
      var form = row && row.nextElementSibling;
      if (form && form.hasAttribute('data-edit-form')) {
        form.hidden = false;
        row.style.display = 'none';
        var input = form.querySelector('input[type=text]');
        if (input) { input.focus(); input.select(); }
      }
    });
  });
  document.querySelectorAll('[data-edit-cancel]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var form = btn.closest('[data-edit-form]');
      var row  = form && form.previousElementSibling;
      if (form) form.hidden = true;
      if (row) row.style.display = '';
    });
  });
})();
</script>

<?php require __DIR__ . '/partials/foot.php'; ?>
