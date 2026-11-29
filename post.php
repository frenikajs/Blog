<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/seo.php';
require_once __DIR__ . '/includes/comments.php';
require_once __DIR__ . '/includes/newsletter.php';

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

// Newsletter (MailerLite): resolve whether/what to show, plus any post-submit
// flash from subscribe.php (scoped to this post so it only shows on the right one).
$newsletter = post_newsletter_view($post);
$newsletterFlash = null;
if ($newsletter) {
    if (!empty($_SESSION['newsletter_flash']) && (int)($_SESSION['newsletter_flash']['post'] ?? 0) === (int)$post['id']) {
        $newsletterFlash = $_SESSION['newsletter_flash'];
    }
    unset($_SESSION['newsletter_flash']);
}

// Per-post toggle: the form only shows when comments are open, but any
// already-approved comments stay visible even after comments are closed.
$postCommentsOpen = (int)($post['comments_open'] ?? 1) === 1;
$showCommentForm  = $commentsOn && $postCommentsOpen;
$showComments     = $commentsOn && ($postCommentsOpen || $commentCount > 0);

// Related posts (admin-linked). When present, they replace the Tags widget in the
// sidebar as mini cards; when empty, the sidebar shows Tags as usual.
$relatedPosts = get_related_posts((int)$post['id']);

// Previous / Next by publish time: "previous" is the post published right
// before this one, "next" the one published right after it.
$adjacent = get_adjacent_posts($post);

// Meta description: the hand-written one, else a whitespace-collapsed excerpt
// trimmed to ~160 characters (what search results actually show).
$metaDesc = trim(preg_replace('/\s+/u', ' ', $post['meta_description'] ?: excerpt($post['content'], 35)));
if (mb_strlen($metaDesc) > 160) {
    $metaDesc = rtrim(mb_substr($metaDesc, 0, 157), " ,.;:-—…") . '…';
}

$ogImage = !empty($post['featured_image'])
    ? media_url(image_variant($post['featured_image'], 'share'))   // exactly the 1200×630 scrapers want
    : get_setting('default_og_image', '');

$seo = [
    'title'          => $post['meta_title'] ?: $post['title'],
    'description'    => $metaDesc,
    'canonical'      => post_url($post),
    'og_type'        => 'article',
    'image'          => $ogImage,
    'image_alt'      => $post['title'],
    'published_time' => !empty($post['published_at']) ? date('c', strtotime($post['published_at'])) : '',
    'modified_time'  => !empty($post['updated_at']) ? date('c', strtotime($post['updated_at'])) : '',
    'author'         => $post['author_name'] ?: SITE_NAME,
    'section'        => $post['categories'][0]['name'] ?? '',
    'tags'           => array_map(fn($t) => $t['name'], $post['tags'] ?? []),
];

$extra_head = '';
ob_start();
render_article_jsonld($post);
// Mirror the visible breadcrumb trail (Home / first category / post).
$crumbs = [['name' => SITE_NAME, 'url' => SITE_URL]];
if (!empty($post['categories'][0])) {
    $crumbs[] = ['name' => $post['categories'][0]['name'], 'url' => category_url($post['categories'][0])];
}
$crumbs[] = ['name' => $post['title'], 'url' => post_url($post)];
render_breadcrumb_jsonld($crumbs);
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
        <img src="<?= h(media_url(image_variant($post['featured_image'], 'large'))) ?>"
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

      <p class="post-wordcount"><strong>Word Count:</strong> <?= number_format(word_count($post['content'])) ?> words</p>

      <?php
        $shareUrl   = post_url($post);
        $shareTitle = $post['title'];
        $eShareUrl  = rawurlencode($shareUrl);
        $eShareTtl  = rawurlencode($shareTitle);
        $eShareTxt  = rawurlencode($shareTitle . ' — ' . $shareUrl);
        $likeCount  = (int)($post['likes'] ?? 0);
        $hasLiked   = has_liked_post((int)$post['id']);
      ?>
      <div class="post-engagement">
        <p class="share-heading">Share this:</p>

        <div class="share-icons">
          <a class="share-circle sc-x" target="_blank" rel="noopener noreferrer"
             href="https://twitter.com/intent/tweet?url=<?= $eShareUrl ?>&text=<?= $eShareTtl ?>"
             aria-label="Share on X" title="Share on X">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-5.214-6.817L4.99 21.75H1.68l7.73-8.835L1.254 2.25H8.08l4.713 6.231zm-1.161 17.52h1.833L7.084 4.126H5.117z"/></svg>
          </a>
          <a class="share-circle sc-facebook" target="_blank" rel="noopener noreferrer"
             href="https://www.facebook.com/sharer/sharer.php?u=<?= $eShareUrl ?>"
             aria-label="Share on Facebook" title="Share on Facebook">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z"/></svg>
          </a>
          <a class="share-circle sc-whatsapp" target="_blank" rel="noopener noreferrer"
             href="https://api.whatsapp.com/send?text=<?= $eShareTxt ?>"
             aria-label="Share on WhatsApp" title="Share on WhatsApp">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.71.306 1.263.489 1.694.625.712.227 1.36.195 1.872.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z"/></svg>
          </a>
          <a class="share-circle sc-linkedin" target="_blank" rel="noopener noreferrer"
             href="https://www.linkedin.com/sharing/share-offsite/?url=<?= $eShareUrl ?>"
             aria-label="Share on LinkedIn" title="Share on LinkedIn">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M20.447 20.452h-3.554v-5.569c0-1.328-.027-3.037-1.852-3.037-1.853 0-2.136 1.445-2.136 2.939v5.667H9.351V9h3.414v1.561h.046c.477-.9 1.637-1.85 3.37-1.85 3.601 0 4.267 2.37 4.267 5.455v6.286zM5.337 7.433a2.062 2.062 0 01-2.063-2.065 2.064 2.064 0 112.063 2.065zm1.782 13.019H3.555V9h3.564v11.452zM22.225 0H1.771C.792 0 0 .774 0 1.729v20.542C0 23.227.792 24 1.771 24h20.451C23.2 24 24 23.227 24 22.271V1.729C24 .774 23.2 0 22.222 0h.003z"/></svg>
          </a>
          <a class="share-circle sc-sms"
             href="sms:?&body=<?= $eShareTxt ?>"
             aria-label="Share by text message" title="Share by text message">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M20 2H4c-1.1 0-2 .9-2 2v18l4-4h14c1.1 0 2-.9 2-2V4c0-1.1-.9-2-2-2zM9 11H7V9h2v2zm4 0h-2V9h2v2zm4 0h-2V9h2v2z"/></svg>
          </a>
          <a class="share-circle sc-email"
             href="mailto:?subject=<?= $eShareTtl ?>&body=<?= $eShareTxt ?>"
             aria-label="Share by email" title="Share by email">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M20 4H4c-1.1 0-2 .9-2 2v12c0 1.1.9 2 2 2h16c1.1 0 2-.9 2-2V6c0-1.1-.9-2-2-2zm0 4l-8 5-8-5V6l8 5 8-5v2z"/></svg>
          </a>
        </div>

        <div class="engagement-actions">
          <button type="button" class="pill-btn pill-copy" id="share-copy"
                  data-url="<?= h($shareUrl) ?>"
                  aria-label="Copy link" title="Copy link">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M3.9 12c0-1.71 1.39-3.1 3.1-3.1h4V7H7c-2.76 0-5 2.24-5 5s2.24 5 5 5h4v-1.9H7c-1.71 0-3.1-1.39-3.1-3.1zM8 13h8v-2H8v2zm9-6h-4v1.9h4c1.71 0 3.1 1.39 3.1 3.1s-1.39 3.1-3.1 3.1h-4V17h4c2.76 0 5-2.24 5-5s-2.24-5-5-5z"/></svg>
            <span class="pill-label">Copy link</span>
          </button>

          <button type="button"
                  class="pill-btn like-btn<?= $hasLiked ? ' liked' : '' ?>"
                  id="like-btn"
                  data-post-id="<?= (int)$post['id'] ?>"
                  aria-pressed="<?= $hasLiked ? 'true' : 'false' ?>"
                  title="Like this post">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M1 21h4V9H1v12zm22-11c0-1.1-.9-2-2-2h-6.31l.95-4.57.03-.32c0-.41-.17-.79-.44-1.06L14.17 1 7.59 7.59C7.22 7.95 7 8.45 7 9v10c0 1.1.9 2 2 2h9c.83 0 1.54-.5 1.84-1.22l3.02-7.05c.09-.23.14-.47.14-.73v-2z"/></svg>
            <span class="pill-label">Like</span>
            <span class="like-count" id="like-count"><?= format_views($likeCount) ?></span>
          </button>
        </div>
      </div>

    </article>

    <?php if ($adjacent['previous'] || $adjacent['next']): ?>
    <nav class="post-nav" aria-label="More posts">
      <?php if ($adjacent['previous']): ?>
        <a class="post-nav-link post-nav-prev" href="<?= h(post_url($adjacent['previous'])) ?>" rel="prev">
          <svg class="post-nav-icon" viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M15.41 7.41 14 6l-6 6 6 6 1.41-1.41L10.83 12z"/></svg>
          <span class="post-nav-text">
            <span class="post-nav-label">Previous</span>
            <span class="post-nav-title"><?= h($adjacent['previous']['title']) ?></span>
          </span>
        </a>
      <?php else: ?><span></span><?php endif; ?>
      <?php if ($adjacent['next']): ?>
        <a class="post-nav-link post-nav-next" href="<?= h(post_url($adjacent['next'])) ?>" rel="next">
          <span class="post-nav-text">
            <span class="post-nav-label">Next</span>
            <span class="post-nav-title"><?= h($adjacent['next']['title']) ?></span>
          </span>
          <svg class="post-nav-icon" viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M8.59 16.59 10 18l6-6-6-6-1.41 1.41L13.17 12z"/></svg>
        </a>
      <?php endif; ?>
    </nav>
    <?php endif; ?>

    <?php if ($newsletter): ?>
    <section class="newsletter-signup" id="newsletter">
      <h2 class="newsletter-title"><?= h($newsletter['title']) ?></h2>
      <?php if ($newsletter['description'] !== ''): ?>
        <p class="newsletter-desc"><?= h($newsletter['description']) ?></p>
      <?php endif; ?>

      <?php if ($newsletterFlash): ?>
        <div id="newsletter-flash" class="notice notice-<?= $newsletterFlash['type'] === 'success' ? 'success' : 'error' ?>">
          <?= h($newsletterFlash['message']) ?>
        </div>
      <?php endif; ?>

      <form class="newsletter-form" method="post" action="<?= SITE_URL ?>/subscribe.php">
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
        <input type="hidden" name="post_id" value="<?= (int)$post['id'] ?>">

        <!-- Honeypot: hidden from people, tempting to bots. Must stay empty. -->
        <div class="newsletter-hp" aria-hidden="true" style="position:absolute;left:-9999px;top:auto;width:1px;height:1px;overflow:hidden">
          <label>Website<input type="text" name="website" tabindex="-1" autocomplete="off"></label>
        </div>

        <div class="newsletter-fields">
          <label class="sr-only" for="newsletter-email">Email address</label>
          <input id="newsletter-email" type="email" name="email" required
                 placeholder="you@example.com" autocomplete="email">
          <button type="submit" class="btn btn-primary">Subscribe</button>
        </div>
      </form>
    </section>
    <?php endif; ?>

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

<script>
(function () {
  // ── Like button (AJAX toggle) ──────────────────────────────
  var likeBtn = document.getElementById('like-btn');
  if (likeBtn) {
    likeBtn.addEventListener('click', function () {
      if (likeBtn.disabled) return;
      likeBtn.disabled = true;
      var body = 'post_id=' + encodeURIComponent(likeBtn.getAttribute('data-post-id')) +
                 '&csrf_token=' + encodeURIComponent('<?= csrf_token() ?>');
      fetch('<?= SITE_URL ?>/like.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: body,
        credentials: 'same-origin'
      })
      .then(function (r) { return r.json(); })
      .then(function (data) {
        if (data && data.ok) {
          likeBtn.classList.toggle('liked', data.liked);
          likeBtn.setAttribute('aria-pressed', data.liked ? 'true' : 'false');
          var c = document.getElementById('like-count');
          if (c) c.textContent = formatCount(data.likes);
        }
      })
      .catch(function () {})
      .finally(function () { likeBtn.disabled = false; });
    });
  }

  function formatCount(n) {
    if (n >= 1000000) return (Math.round(n / 100000) / 10) + 'M';
    if (n >= 1000)    return (Math.round(n / 100) / 10) + 'k';
    return String(n);
  }

  // ── Copy link ──────────────────────────────────────────────
  var copyBtn = document.getElementById('share-copy');
  if (copyBtn) {
    copyBtn.addEventListener('click', function () {
      var url = copyBtn.getAttribute('data-url');
      var label = copyBtn.querySelector('.pill-label');
      var done = function () {
        var original = label ? label.textContent : '';
        if (label) label.textContent = 'Copied!';
        copyBtn.classList.add('copied');
        setTimeout(function () {
          if (label) label.textContent = original;
          copyBtn.classList.remove('copied');
        }, 1800);
      };
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(url).then(done).catch(fallback);
      } else { fallback(); }
      function fallback() {
        var t = document.createElement('textarea');
        t.value = url; t.style.position = 'fixed'; t.style.opacity = '0';
        document.body.appendChild(t); t.select();
        try { document.execCommand('copy'); done(); } catch (e) {}
        document.body.removeChild(t);
      }
    });
  }
})();
</script>

<?php require __DIR__ . '/themes/default/footer.php'; ?>
