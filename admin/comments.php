<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/comments.php';
require_login();

// If the comments table hasn't been created yet, point the admin to the upgrade.
if (!comments_table_exists()) {
    $pageTitle = 'Comments';
    require __DIR__ . '/partials/head.php';
    ?>
    <div class="admin-wrap">
      <?php require __DIR__ . '/partials/sidebar.php'; ?>
      <main class="admin-main">
        <div class="admin-header"><h1>Comments</h1></div>
        <div class="notice notice-info">
          The comments feature needs a one-time database upgrade.
          <a href="<?= SITE_URL ?>/admin/migrate.php">Run the database upgrade</a> to enable it.
        </div>
      </main>
    </div>
    <?php
    require __DIR__ . '/partials/foot.php';
    exit;
}

// ── Actions (approve / unapprove / spam / delete) ────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf($_POST['csrf_token'] ?? '')) {
    $action = $_POST['action'] ?? '';
    $id     = (int)($_POST['comment_id'] ?? 0);
    $return = $_POST['return'] ?? 'pending';

    if ($id) {
        switch ($action) {
            case 'approve':   set_comment_status($id, 'approved'); $done = 'approved';   break;
            case 'unapprove': set_comment_status($id, 'pending');  $done = 'unapproved'; break;
            case 'spam':      set_comment_status($id, 'spam');     $done = 'spam';        break;
            case 'delete':    delete_comment($id);                 $done = 'deleted';     break;
        }
    }
    header('Location: ' . SITE_URL . '/admin/comments.php?status=' . urlencode($return)
        . (isset($done) ? '&done=' . $done : ''));
    exit;
}

$status  = $_GET['status'] ?? 'pending';
if (!in_array($status, ['pending', 'approved', 'spam', 'all'], true)) $status = 'pending';

$page    = max(1, (int)($_GET['page'] ?? 1));
$perPage = 25;
$offset  = ($page - 1) * $perPage;

$total    = admin_count_comments($status);
$comments = admin_get_comments($status, $perPage, $offset);

$counts = [
    'pending'  => admin_count_comments('pending'),
    'approved' => admin_count_comments('approved'),
    'spam'     => admin_count_comments('spam'),
    'all'      => admin_count_comments('all'),
];

$doneLabels = [
    'approved'   => 'Comment approved — it is now visible on the post.',
    'unapproved' => 'Comment unapproved — it is hidden from the post again.',
    'spam'       => 'Comment marked as spam.',
    'deleted'    => 'Comment deleted.',
];

$pageTitle = 'Comments';
require __DIR__ . '/partials/head.php';
?>

<div class="admin-wrap">
  <?php require __DIR__ . '/partials/sidebar.php'; ?>
  <main class="admin-main admin-main-wide">
    <div class="admin-header"><h1>Comments</h1></div>

    <?php if (isset($_GET['done']) && isset($doneLabels[$_GET['done']])): ?>
      <div class="notice notice-success"><?= h($doneLabels[$_GET['done']]) ?></div>
    <?php endif; ?>

    <div class="filter-bar">
      <?php
      $tabs = ['pending' => 'Pending', 'approved' => 'Approved', 'spam' => 'Spam', 'all' => 'All'];
      foreach ($tabs as $key => $label):
      ?>
        <a href="?status=<?= $key ?>" class="<?= $status === $key ? 'active' : '' ?>">
          <?= $label ?> (<?= $counts[$key] ?>)
        </a>
      <?php endforeach; ?>
    </div>

    <table class="admin-table">
      <thead>
        <tr>
          <th>Author</th>
          <th>Comment</th>
          <th>In response to</th>
          <th>Status</th>
          <th>Date</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($comments as $c): ?>
        <tr>
          <td>
            <?php if (trim((string)$c['author_name']) === ''): ?>
              <em class="muted">Anonymous</em>
            <?php else: ?>
              <strong><?= h($c['author_name']) ?></strong>
            <?php endif; ?>
            <?php if (!empty($c['ip_address'])): ?>
              <br><small class="muted"><?= h($c['ip_address']) ?></small>
            <?php endif; ?>
          </td>
          <td>
            <?php if (!empty($c['parent_id'])): ?>
              <small class="muted">↳ in reply to
                <?= trim((string)$c['parent_author']) === '' ? '<em>Anonymous</em>' : h($c['parent_author']) ?>
              </small><br>
            <?php endif; ?>
            <?= nl2br(h($c['content'])) ?>
          </td>
          <td>
            <a href="<?= SITE_URL . '/' . h($c['post_slug']) ?>#comment-<?= (int)$c['id'] ?>" target="_blank">
              <?= h($c['post_title']) ?>
            </a>
          </td>
          <td><span class="badge badge-<?= $c['status'] === 'approved' ? 'published' : ($c['status'] === 'spam' ? 'draft' : 'scheduled') ?>"><?= ucfirst($c['status']) ?></span></td>
          <td><?= format_date($c['created_at'], 'M j, Y') ?><br><small class="muted"><?= format_date($c['created_at'], 'g:i a') ?></small></td>
          <td class="actions">
            <?php if ($c['status'] !== 'approved'): ?>
              <?= comment_action_button($c['id'], 'approve', 'Approve', $status) ?>
            <?php else: ?>
              <?= comment_action_button($c['id'], 'unapprove', 'Unapprove', $status) ?>
            <?php endif; ?>
            &middot;
            <?php if ($c['status'] !== 'spam'): ?>
              <?= comment_action_button($c['id'], 'spam', 'Spam', $status) ?>
              &middot;
            <?php endif; ?>
            <?= comment_action_button($c['id'], 'delete', 'Delete', $status, true) ?>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php if (empty($comments)): ?>
          <tr><td colspan="6" style="text-align:center;padding:2rem;color:#999">No <?= $status === 'all' ? '' : h($status) . ' ' ?>comments.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>

    <?= pagination_links($page, $total, $perPage, SITE_URL . '/admin/comments.php?status=' . $status) ?>

  </main>
</div>

<?php
/** Render one inline action button as a small CSRF-protected POST form. */
function comment_action_button(int $id, string $action, string $label, string $return, bool $danger = false): string {
    $confirm = $danger ? " onsubmit=\"return confirm('Delete this comment and any replies to it?')\"" : '';
    $class   = $danger ? 'btn-link danger' : 'btn-link';
    ob_start(); ?>
    <form method="post" style="display:inline"<?= $confirm ?>>
      <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
      <input type="hidden" name="action" value="<?= h($action) ?>">
      <input type="hidden" name="comment_id" value="<?= $id ?>">
      <input type="hidden" name="return" value="<?= h($return) ?>">
      <button type="submit" class="<?= $class ?>"><?= h($label) ?></button>
    </form>
    <?php
    return ob_get_clean();
}
?>

<?php require __DIR__ . '/partials/foot.php'; ?>
