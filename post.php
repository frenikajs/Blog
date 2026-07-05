<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/seo.php';
require_once __DIR__ . '/includes/comments.php';

publish_due_posts();

$slug = $_GET['slug'] ?? '';
if (!$slug) { header('Location: ' . SITE_URL, true, 302); exit; }

$post = get_post_by_slug($slug);
if (!$post) {
    http_response_code(404);
    $seo = ['title' => '404 Not Found', 'robots' => 'noindex'];
    require __DIR__ . '/themes/default/header.php';
    echo '<div class="no-posts"><h2>404 — Page Not Found</h2><p><a href="' . SITE_URL . '">Return home</a></p></div>';
    require __DIR__ . '/themes/default/footer.php';
    exit;
}

// Start the public 'blog_session' up front so the view counter, the CSRF token
// in the comment form, and the post-submit flash all share one named session.
// (Otherwise the view counter would open a default-named session first and the
// CSRF token/flash would land in a different session than comment-submit.php.)
start_session();

// Count this view (deduped per session)
increment_post_views((int)$post['id']);

// Comments: pull any post-submit flash for this post, then load the approved thread.
// Gated on the table existing so an un-migrated database degrades gracefully.
$commentsOn = comments_table_exists();
$commentFlash = null;
$commentTree = [];
$commentCount = 0;
$commentOld = [];
$commentReplyTo = 0;
if ($commentsOn) {
    if (!empty($_SESSION['comment_flash']) && (int)($_SESSION['comment_flash']['post'] ?? 0) === (int)$post['id']) {
        $commentFlash = $_SESSION['comment_flash'];
    }
    unset($_SESSION['comment_flash']);

    $commentTree    = get_post_comments_tree((int)$post['id']);
    $commentCount   = count_post_comments((int)$post['id']);
    $commentOld     = $commentFlash['old'] ?? [];
    $commentReplyTo = (int)($commentOld['parent_id'] ?? 0);
}

// Per-post toggle: the form only shows when comments are open, but any
// already-approved comments stay visible even after comments are closed.
$postCommentsOpen = (int)($post['comments_open'] ?? 1) === 1;
$showCommentForm  = $commentsOn && $postCommentsOpen;
$showComments     = $commentsOn && ($postCommentsOpen || $commentCount > 0);

$ogImage = !empty($post['featured_image'])
    ? media_url($post['featured_image'])
    : get_setting('default_og_image', '');

$seo = [
    'title'       => $post['meta_title'] ?: $post['title'],
    'description' => $post['meta_description'] ?: excerpt($post['content'], 35),
    'canonical'   => post_url($post),
    'og_type'     => 'article',
    'image'       => $ogImage,
];

$extra_head = '';
ob_start();
render_article_jsonld($post);
render_breadcrumb_jsonld([
    ['name' => SITE_NAME, 'url' => SITE_URL],
    ['name' => $post['title'], 'url' => post_url($post)],
]);
$extra_head = ob_get_clean();

require __DIR__ . '/themes/default/header.php';
?>

<div class="content-area">
  <div class="main-content">

    <nav class="breadcrumbs" aria-label="Breadcrumb">
      <a href="<?= SITE_URL ?>">Home</a>
      <?php foreach ($post['categories'] as $cat): ?>
        <span class="sep">/</span>
        <a href="<?= category_url($cat) ?>"><?= h($cat['name']) ?></a>
      <?php endforeach; ?>
      <span class="sep">/</span>
      <span><?= h($post['title']) ?></span>
    </nav>

    <article class="post-full" itemscope itemtype="https://schema.org/BlogPosting">
      <header class="post-full-header">
        <h1 class="post-full-title" itemprop="headline"><?= h($post['title']) ?></h1>
        <div class="post-full-meta">
          <time datetime="<?= h($post['published_at']) ?>" itemprop="datePublished">
            <?= format_date($post['published_at'], 'F j, Y') ?>
          </time>
          <?php if ($post['author_name']): ?>
            <span>By <span itemprop="author"><?= h($post['author_name']) ?></span></span>
          <?php endif; ?>
          <?php foreach ($post['categories'] as $cat): ?>
            <a href="<?= category_url($cat) ?>"><?= h($cat['name']) ?></a>
          <?php endforeach; ?>
          <span><?= reading_time($post['content']) ?> min read</span>
          <span class="post-views" title="<?= (int)($post['views'] ?? 0) ?> views">👁 <?= format_views((int)($post['views'] ?? 0)) ?> views</span>
        </div>
      </header>

      <?php if (!empty($post['featured_image'])): ?>
      <div class="post-full-image">
        <img src="<?= h(media_url($post['featured_image'])) ?>"
             alt="<?= h($post['title']) ?>" itemprop="image"
             width="1200" height="630">
      </div>
      <?php endif; ?>

      <div class="post-content" itemprop="articleBody">
        <?= $post['content'] ?>
      </div>

      <?php if (!empty($post['tags'])): ?>
      <div class="post-tags">
        <strong>Tags:</strong>
        <?php foreach ($post['tags'] as $tag): ?>
          <a href="<?= tag_url($tag) ?>" class="tag-badge"><?= h($tag['name']) ?></a>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>

    </article>

    <?php if ($showComments): ?>
    <section class="comments-section" id="comments">
      <h2 class="comments-title">
        <?= $commentCount ?> <?= $commentCount === 1 ? 'Comment' : 'Comments' ?>
      </h2>

      <?php if ($commentTree): ?>
        <ol class="comment-list">
          <?php foreach ($commentTree as $node) render_comment_node($node, $showCommentForm); ?>
        </ol>
      <?php elseif ($showCommentForm): ?>
        <p class="no-comments">Be the first to comment.</p>
      <?php endif; ?>

      <?php if (!$showCommentForm): ?>
        <p class="comments-closed">Comments are closed for this post.</p>
      <?php else: ?>
      <div class="comment-respond" id="respond">
        <h3 class="comment-respond-title">
          Leave a Comment
          <small class="comment-reply-to" hidden>
            Replying to <span class="comment-reply-to-name"></span>
            <button type="button" class="comment-cancel-reply">Cancel</button>
          </small>
        </h3>

        <?php if ($commentFlash): ?>
          <div id="comment-flash" class="notice notice-<?= $commentFlash['type'] === 'success' ? 'success' : 'error' ?>">
            <?= h($commentFlash['message']) ?>
          </div>
        <?php endif; ?>

        <form class="comment-form" method="post" action="<?= SITE_URL ?>/comment-submit.php">
          <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
          <input type="hidden" name="post_id" value="<?= (int)$post['id'] ?>">
          <input type="hidden" name="parent_id" id="comment-parent-id" value="<?= $commentReplyTo ?>">

          <div class="comment-field">
            <label for="comment-author">Name <small>(optional — leave blank to post as Anonymous)</small></label>
            <input type="text" id="comment-author" name="author_name"
                   maxlength="<?= COMMENT_NAME_MAX ?>" autocomplete="name"
                   value="<?= h($commentOld['author_name'] ?? '') ?>">
            <span class="char-counter" data-for="comment-author" data-max="<?= COMMENT_NAME_MAX ?>"></span>
          </div>

          <div class="comment-field">
            <label for="comment-body">Comment <span class="required">*</span></label>
            <textarea id="comment-body" name="comment" rows="4" required
                      maxlength="<?= COMMENT_BODY_MAX ?>"><?= h($commentOld['comment'] ?? '') ?></textarea>
            <span class="char-counter" data-for="comment-body" data-max="<?= COMMENT_BODY_MAX ?>"></span>
          </div>

          <!-- Honeypot: hidden from people, tempting to bots. Must stay empty.
               Inline style keeps it hidden even if the external CSS fails to load. -->
          <div class="comment-hp" aria-hidden="true" style="position:absolute;left:-9999px;top:auto;width:1px;height:1px;overflow:hidden">
            <label>Website<input type="text" name="website" tabindex="-1" autocomplete="off"></label>
          </div>

          <button type="submit" class="btn btn-primary">Post Comment</button>
        </form>
      </div>
      <?php endif; ?>
    </section>
    <?php endif; ?>

  </div><!-- .main-content -->

  <?php include __DIR__ . '/includes/sidebar.php'; ?>

</div><!-- .content-area -->

<script>
(function () {
  var respond  = document.getElementById('respond');
  if (!respond) return;
  var parentIn = document.getElementById('comment-parent-id');
  var replyTo  = respond.querySelector('.comment-reply-to');
  var replyToN = respond.querySelector('.comment-reply-to-name');
  var cancel   = respond.querySelector('.comment-cancel-reply');

  // Remember where the form lives so "Cancel" can put it back.
  var home = document.createElement('span');
  home.style.display = 'none';
  respond.parentNode.insertBefore(home, respond);

  function moveToReply(commentId, author) {
    var li = document.getElementById('comment-' + commentId);
    if (!li) return;
    li.appendChild(respond);
    parentIn.value = commentId;
    replyToN.textContent = author || 'this comment';
    replyTo.hidden = false;
    var field = document.getElementById('comment-body');
    if (field) field.focus();
  }

  function resetReply() {
    home.parentNode.insertBefore(respond, home.nextSibling);
    parentIn.value = '0';
    replyTo.hidden = true;
  }

  document.querySelectorAll('.comment-reply-link').forEach(function (btn) {
    btn.addEventListener('click', function () {
      moveToReply(this.getAttribute('data-comment-id'), this.getAttribute('data-author'));
    });
  });
  if (cancel) cancel.addEventListener('click', resetReply);

  // If a submission bounced back as a reply (validation error), reopen it there.
  var initial = parseInt(parentIn.value, 10);
  if (initial > 0) {
    var src = document.querySelector('.comment-reply-link[data-comment-id="' + initial + '"]');
    moveToReply(initial, src ? src.getAttribute('data-author') : '');
  }

  // Live character counters.
  document.querySelectorAll('.char-counter').forEach(function (counter) {
    var input = document.getElementById(counter.getAttribute('data-for'));
    var max   = parseInt(counter.getAttribute('data-max'), 10);
    if (!input) return;
    function update() { counter.textContent = (max - input.value.length) + ' characters left'; }
    input.addEventListener('input', update);
    update();
  });
})();
</script>

<?php require __DIR__ . '/themes/default/footer.php'; ?>
