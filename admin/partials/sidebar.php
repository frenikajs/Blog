<?php
require_once __DIR__ . '/../../includes/comments.php';
$pendingComments = count_pending_comments();
?>
<button class="admin-nav-toggle" type="button" aria-label="Toggle menu" aria-controls="admin-sidebar" aria-expanded="false" data-sidebar-toggle>&#9776; Menu</button>
<div class="admin-sidebar-overlay" data-sidebar-overlay hidden></div>
<nav class="admin-sidebar" id="admin-sidebar">
  <div class="admin-logo">
    <a href="<?= SITE_URL ?>/admin/"><?= h(SITE_NAME) ?></a>
    <small>Admin</small>
  </div>
  <ul class="admin-nav">
    <li class="<?= basename($_SERVER['PHP_SELF']) === 'index.php' && dirname($_SERVER['PHP_SELF']) !== '/admin/edit-post.php' ? 'active' : '' ?>">
      <a href="<?= SITE_URL ?>/admin/">Dashboard</a>
    </li>
    <li class="nav-section">Content</li>
    <li class="<?= in_array(basename($_SERVER['PHP_SELF']), ['posts.php']) ? 'active' : '' ?>">
      <a href="<?= SITE_URL ?>/admin/posts.php">Posts</a>
    </li>
    <li class="<?= basename($_SERVER['PHP_SELF']) === 'edit-post.php' ? 'active' : '' ?>">
      <a href="<?= SITE_URL ?>/admin/edit-post.php">New Post</a>
    </li>
    <li class="<?= basename($_SERVER['PHP_SELF']) === 'categories.php' ? 'active' : '' ?>">
      <a href="<?= SITE_URL ?>/admin/categories.php">Categories &amp; Tags</a>
    </li>
    <li class="<?= basename($_SERVER['PHP_SELF']) === 'comments.php' ? 'active' : '' ?>">
      <a href="<?= SITE_URL ?>/admin/comments.php">Comments<?php if ($pendingComments > 0): ?> <span class="nav-badge"><?= $pendingComments ?></span><?php endif; ?></a>
    </li>
    <li class="<?= basename($_SERVER['PHP_SELF']) === 'puzzles.php' ? 'active' : '' ?>">
      <a href="<?= SITE_URL ?>/admin/puzzles.php">Puzzles</a>
    </li>
    <li class="nav-section">Media</li>
    <li class="<?= basename($_SERVER['PHP_SELF']) === 'media.php' ? 'active' : '' ?>">
      <a href="<?= SITE_URL ?>/admin/media.php">Media Library</a>
    </li>
    <li class="<?= basename($_SERVER['PHP_SELF']) === 'image-sizes.php' ? 'active' : '' ?>">
      <a href="<?= SITE_URL ?>/admin/image-sizes.php">Image Sizes</a>
    </li>
    <li class="nav-section">Settings</li>
    <li class="<?= basename($_SERVER['PHP_SELF']) === 'settings.php' ? 'active' : '' ?>">
      <a href="<?= SITE_URL ?>/admin/settings.php">Settings</a>
    </li>
    <li class="<?= basename($_SERVER['PHP_SELF']) === 'security.php' ? 'active' : '' ?>">
      <a href="<?= SITE_URL ?>/admin/security.php">Security</a>
    </li>
  </ul>
  <div class="admin-footer-links">
    <a href="<?= SITE_URL ?>" target="_blank">View Blog</a>
    <a href="<?= SITE_URL ?>/admin/logout.php">Log Out</a>
  </div>
</nav>
