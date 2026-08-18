<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_login();

$db     = db();
$notice = '';
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf($_POST['csrf_token'] ?? '')) {
    $action = $_POST['action'] ?? '';

    if ($action === 'add_category') {
        $name = trim($_POST['cat_name'] ?? '');
        $desc = trim($_POST['cat_description'] ?? '');
        if (!$name) { $errors[] = 'Category name required.'; }
        else {
            $slug = unique_slug($name);
            $db->prepare('INSERT IGNORE INTO categories (name, slug, description) VALUES (?, ?, ?)')
               ->execute([$name, $slug, $desc]);
            $notice = 'Category added.';
        }
    }

    if ($action === 'toggle_nav') {
        $id   = (int)($_POST['cat_id'] ?? 0);
        $show = !empty($_POST['show']) ? 1 : 0;
        if ($id) {
            try {
                $db->prepare('UPDATE categories SET show_in_nav = ? WHERE id = ?')->execute([$show, $id]);
                $notice = $show ? 'Category added to the navigation menu.' : 'Category hidden from the navigation menu.';
            } catch (PDOException $e) {
                $errors[] = 'Run the Database Upgrade (migrate) first to enable navigation control.';
            }
        }
    }

    if ($action === 'update_category') {
        $id   = (int)($_POST['cat_id'] ?? 0);
        $name = trim($_POST['cat_name'] ?? '');
        $desc = trim($_POST['cat_description'] ?? '');
        if (!$id)        { $errors[] = 'Category not found.'; }
        elseif (!$name)  { $errors[] = 'Category name required.'; }
        else {
            $db->prepare('UPDATE categories SET name = ?, description = ? WHERE id = ?')
               ->execute([$name, $desc, $id]);
            $notice = 'Category updated.';
        }
    }

    if ($action === 'delete_category') {
        $id = (int)($_POST['cat_id'] ?? 0);
        if ($id) {
            $db->prepare('DELETE FROM post_categories WHERE category_id = ?')->execute([$id]);
            $db->prepare('DELETE FROM categories WHERE id = ?')->execute([$id]);
            $notice = 'Category deleted.';
        }
    }

    if ($action === 'add_tag') {
        $name = trim($_POST['tag_name'] ?? '');
        if (!$name) { $errors[] = 'Tag name required.'; }
        else {
            $slug = slugify($name);
            $db->prepare('INSERT IGNORE INTO tags (name, slug) VALUES (?, ?)')->execute([$name, $slug]);
            $notice = 'Tag added.';
        }
    }

    if ($action === 'update_tag') {
        $id   = (int)($_POST['tag_id'] ?? 0);
        $name = trim($_POST['tag_name'] ?? '');
        if (!$id)       { $errors[] = 'Tag not found.'; }
        elseif (!$name) { $errors[] = 'Tag name required.'; }
        else {
            $db->prepare('UPDATE tags SET name = ? WHERE id = ?')->execute([$name, $id]);
            $notice = 'Tag updated.';
        }
    }

    if ($action === 'delete_tag') {
        $id = (int)($_POST['tag_id'] ?? 0);
        if ($id) {
            $db->prepare('DELETE FROM post_tags WHERE tag_id = ?')->execute([$id]);
            $db->prepare('DELETE FROM tags WHERE id = ?')->execute([$id]);
            $notice = 'Tag deleted.';
        }
    }
}

$categories = get_all_categories();
$tags       = get_all_tags();
$pageTitle  = 'Categories & Tags';
require __DIR__ . '/partials/head.php';
?>

<div class="admin-wrap">
  <?php require __DIR__ . '/partials/sidebar.php'; ?>
  <main class="admin-main">
    <div class="admin-header"><h1>Categories &amp; Tags</h1></div>

    <?php if ($notice): ?><div class="notice notice-success"><?= h($notice) ?></div><?php endif; ?>
    <?php foreach ($errors as $e): ?><div class="notice notice-error"><?= h($e) ?></div><?php endforeach; ?>

    <div class="two-col-layout">
      <!-- Categories -->
      <div>
        <h2>Categories</h2>
        <form method="post" class="add-form">
          <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
          <input type="hidden" name="action" value="add_category">
          <div class="form-group">
            <label>Name</label>
            <input type="text" name="cat_name" class="form-control" required>
          </div>
          <div class="form-group">
            <label>Description <small class="muted">(optional)</small></label>
            <input type="text" name="cat_description" class="form-control">
          </div>
          <button type="submit" class="btn btn-primary">Add Category</button>
        </form>

        <p class="muted" style="margin-top:1.25rem">Use <strong>In nav</strong> to choose which categories appear in the site's top navigation menu.</p>
        <table class="admin-table" style="margin-top:.5rem">
          <thead><tr><th>Name</th><th>Slug</th><th>Posts</th><th>In nav</th><th></th></tr></thead>
          <tbody>
            <?php foreach ($categories as $cat): $inNav = (int)($cat['show_in_nav'] ?? 1) === 1; ?>
            <tr class="inline-row" data-edit-row>
              <td data-label="Name">
                <span class="inline-view"><?= h($cat['name']) ?></span>
                <?php if (!empty($cat['description'])): ?>
                  <small class="muted inline-view" style="display:block"><?= h($cat['description']) ?></small>
                <?php endif; ?>
              </td>
              <td data-label="Slug"><code class="inline-view"><?= h($cat['slug']) ?></code></td>
              <td data-label="Posts"><span class="inline-view"><?= $cat['post_count'] ?></span></td>
              <td data-label="In nav" class="inline-view">
                <form method="post" style="display:inline">
                  <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                  <input type="hidden" name="action" value="toggle_nav">
                  <input type="hidden" name="cat_id" value="<?= $cat['id'] ?>">
                  <input type="hidden" name="show" value="<?= $inNav ? '0' : '1' ?>">
                  <button type="submit" class="btn-link" title="<?= $inNav ? 'Click to hide from the menu' : 'Click to show in the menu' ?>">
                    <?= $inNav ? '✓ Shown' : '— Hidden' ?>
                  </button>
                </form>
              </td>
              <td data-label="Actions" class="inline-actions">
                <span class="inline-view">
                  <button type="button" class="btn-link" data-edit-toggle>Edit</button>
                  <form method="post" style="display:inline" onsubmit="return confirm('Delete category?')">
                    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                    <input type="hidden" name="action" value="delete_category">
                    <input type="hidden" name="cat_id" value="<?= $cat['id'] ?>">
                    <button type="submit" class="btn-link danger">Delete</button>
                  </form>
                </span>
              </td>
            </tr>
            <tr class="inline-edit-row" data-edit-form hidden>
              <td colspan="5">
                <form method="post" class="inline-edit">
                  <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                  <input type="hidden" name="action" value="update_category">
                  <input type="hidden" name="cat_id" value="<?= $cat['id'] ?>">
                  <div class="inline-edit-fields">
                    <label>Name
                      <input type="text" name="cat_name" class="form-control" value="<?= h($cat['name']) ?>" required>
                    </label>
                    <label>Description <small class="muted">(optional)</small>
                      <input type="text" name="cat_description" class="form-control" value="<?= h($cat['description'] ?? '') ?>">
                    </label>
                  </div>
                  <div class="inline-edit-actions">
                    <button type="submit" class="btn btn-primary">Save</button>
                    <button type="button" class="btn btn-secondary" data-edit-cancel>Cancel</button>
                  </div>
                </form>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <!-- Tags -->
      <div>
        <h2>Tags</h2>
        <form method="post" class="add-form">
          <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
          <input type="hidden" name="action" value="add_tag">
          <div class="form-group">
            <label>Name</label>
            <input type="text" name="tag_name" class="form-control" required>
          </div>
          <button type="submit" class="btn btn-primary">Add Tag</button>
        </form>

        <table class="admin-table" style="margin-top:1.5rem">
          <thead><tr><th>Name</th><th>Slug</th><th>Posts</th><th></th></tr></thead>
          <tbody>
            <?php foreach ($tags as $tag): ?>
            <tr class="inline-row" data-edit-row>
              <td data-label="Name"><span class="inline-view"><?= h($tag['name']) ?></span></td>
              <td data-label="Slug"><code class="inline-view"><?= h($tag['slug']) ?></code></td>
              <td data-label="Posts"><span class="inline-view"><?= $tag['post_count'] ?></span></td>
              <td data-label="Actions" class="inline-actions">
                <span class="inline-view">
                  <button type="button" class="btn-link" data-edit-toggle>Edit</button>
                  <form method="post" style="display:inline" onsubmit="return confirm('Delete tag?')">
                    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                    <input type="hidden" name="action" value="delete_tag">
                    <input type="hidden" name="tag_id" value="<?= $tag['id'] ?>">
                    <button type="submit" class="btn-link danger">Delete</button>
                  </form>
                </span>
              </td>
            </tr>
            <tr class="inline-edit-row" data-edit-form hidden>
              <td colspan="4">
                <form method="post" class="inline-edit">
                  <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                  <input type="hidden" name="action" value="update_tag">
                  <input type="hidden" name="tag_id" value="<?= $tag['id'] ?>">
                  <div class="inline-edit-fields">
                    <label>Name
                      <input type="text" name="tag_name" class="form-control" value="<?= h($tag['name']) ?>" required>
                    </label>
                  </div>
                  <div class="inline-edit-actions">
                    <button type="submit" class="btn btn-primary">Save</button>
                    <button type="button" class="btn btn-secondary" data-edit-cancel>Cancel</button>
                  </div>
                </form>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>

  </main>
</div>

<script>
(function () {
  // Inline editing: each display row (data-edit-row) is paired with the next
  // sibling edit row (data-edit-form). "Edit" reveals it, "Cancel" hides it.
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
