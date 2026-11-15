<?php
/**
 * sidebar.php — shared front-end sidebar.
 *
 * On the homepage ($isHome, set by index.php) the last slot holds the Puzzle of
 * the Week plus the site-wide mailing-list box. Everywhere else it holds the
 * curated Related Posts (on a post that has them) or the Tags cloud — keeping
 * the signup box off post pages, which have their own per-post one.
 */
require_once __DIR__ . '/auth.php';        // start_session / csrf_token
require_once __DIR__ . '/puzzles.php';
require_once __DIR__ . '/newsletter.php';

$sidebarIsHome = !empty($isHome);
$puzzleWeek    = $sidebarIsHome ? puzzle_of_the_week() : ['current' => null, 'previous' => null];
$siteNewsletter = $sidebarIsHome ? site_newsletter_view() : null;

// Result of a sidebar signup, flashed back by subscribe.php (post id 0).
$sidebarFlash = null;
if ($siteNewsletter) {
    start_session();
    if (!empty($_SESSION['newsletter_flash']) && (int)($_SESSION['newsletter_flash']['post'] ?? -1) === 0) {
        $sidebarFlash = $_SESSION['newsletter_flash'];
        unset($_SESSION['newsletter_flash']);
    }
}
?>
<aside class="sidebar">

  <div class="widget">
    <h3>Search</h3>
    <form class="search-form" action="<?= SITE_URL ?>/search" method="get" role="search">
      <input class="search-input" type="search" name="q" placeholder="Search posts…"
             aria-label="Search posts" value="<?= h($_GET['q'] ?? '') ?>">
      <button class="btn btn-primary" type="submit">Go</button>
    </form>
  </div>

  <?php if ($sidebarIsHome): /* Homepage: Puzzle of the Week + mailing list, in place of the Tags cloud. */ ?>

    <?php if ($puzzleWeek['current']):
      $pz     = $puzzleWeek['current'];
      $pzImg  = media_url($pz['puzzle_image']);
      $prev   = $puzzleWeek['previous'];
      $ansImg = $prev ? media_url($prev['answer_image']) : ''; ?>
    <div class="widget widget-puzzle">
      <h3>🧩 Puzzle of the Week</h3>
      <p class="puzzle-title"><?= h($pz['title']) ?></p>
      <?php if ($pzImg !== ''): ?>
        <img class="puzzle-image" src="<?= h($pzImg) ?>" alt="<?= h($pz['title']) ?>" loading="lazy">
      <?php endif; ?>
      <?php if (!empty($pz['caption'])): ?>
        <p class="puzzle-caption"><?= h($pz['caption']) ?></p>
      <?php endif; ?>

      <?php if ($ansImg !== ''): ?>
        <div class="puzzle-answer">
          <h4>Last Week's Answer</h4>
          <p class="puzzle-answer-title"><?= h($prev['title']) ?></p>
          <img class="puzzle-image" src="<?= h($ansImg) ?>" alt="Answer to <?= h($prev['title']) ?>" loading="lazy">
        </div>
      <?php endif; ?>
    </div>
    <?php endif; ?>

    <?php if ($siteNewsletter): ?>
    <div class="widget widget-newsletter" id="newsletter-flash">
      <h3><?= h($siteNewsletter['title']) ?></h3>
      <?php if ($siteNewsletter['description'] !== ''): ?>
        <p class="sidebar-newsletter-desc"><?= h($siteNewsletter['description']) ?></p>
      <?php endif; ?>

      <?php if ($sidebarFlash): ?>
        <div class="notice notice-<?= $sidebarFlash['type'] === 'success' ? 'success' : 'error' ?>">
          <?= h($sidebarFlash['message']) ?>
        </div>
      <?php endif; ?>

      <form class="sidebar-newsletter-form" method="post" action="<?= SITE_URL ?>/subscribe.php">
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
        <input type="hidden" name="post_id" value="0">

        <!-- Honeypot: hidden from people, tempting to bots. Must stay empty. -->
        <div aria-hidden="true" style="position:absolute;left:-9999px;top:auto;width:1px;height:1px;overflow:hidden">
          <label>Website<input type="text" name="website" tabindex="-1" autocomplete="off"></label>
        </div>

        <label class="sr-only" for="sidebar-newsletter-email">Email address</label>
        <input id="sidebar-newsletter-email" type="email" name="email" required
               placeholder="you@example.com" autocomplete="email">
        <button type="submit" class="btn btn-primary">Subscribe</button>
      </form>
    </div>
    <?php endif; ?>

  <?php endif; ?>

  <?php $cats = get_all_categories(); $hasCats = array_filter($cats, fn($c) => $c['post_count'] > 0); ?>
  <?php if ($hasCats): ?>
  <div class="widget">
    <h3>Categories</h3>
    <ul>
      <?php foreach ($cats as $cat): if ($cat['post_count'] > 0): ?>
        <li>
          <a href="<?= category_url($cat) ?>"><?= h($cat['name']) ?></a>
          <span style="float:right;color:#999;font-size:.8rem">(<?= $cat['post_count'] ?>)</span>
        </li>
      <?php endif; endforeach; ?>
    </ul>
  </div>
  <?php endif; ?>

  <div class="widget">
    <h3>Recent Posts</h3>
    <ul>
      <?php foreach (get_recent_posts(7) as $rp): ?>
        <li>
          <a href="<?= post_url($rp) ?>"><?= h($rp['title']) ?></a>
          <br><small style="color:#999"><?= format_date($rp['published_at'], 'M j, Y') ?></small>
        </li>
      <?php endforeach; ?>
    </ul>
  </div>

  <?php if ($sidebarIsHome): /* Puzzle + mailing list already rendered above; no Tags cloud on the homepage. */ ?>
  <?php elseif (!empty($relatedPosts)): /* On a post with admin-linked related posts, show mini cards here instead of the Tags widget. */ ?>
  <div class="widget widget-related">
    <h3>Related Posts</h3>
    <div class="related-cards">
      <?php foreach ($relatedPosts as $rp):
        $rImg = media_url(image_variant(card_image_path($rp), 'thumb')); ?>
        <a class="related-card" href="<?= post_url($rp) ?>">
          <?php if ($rImg !== ''): ?>
            <span class="related-card-thumb">
              <img src="<?= h($rImg) ?>" alt="<?= h($rp['title']) ?>" loading="lazy">
            </span>
          <?php endif; ?>
          <span class="related-card-title"><?= h($rp['title']) ?></span>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
  <?php else: ?>
  <?php $tags = get_all_tags(); $hasTags = array_filter($tags, fn($t) => $t['post_count'] > 0); ?>
  <?php if ($hasTags): ?>
  <div class="widget">
    <h3>Tags</h3>
    <div style="display:flex;flex-wrap:wrap;gap:.4rem">
      <?php foreach ($tags as $tag): if ($tag['post_count'] > 0): ?>
        <a href="<?= tag_url($tag) ?>" class="tag-badge"><?= h($tag['name']) ?></a>
      <?php endif; endforeach; ?>
    </div>
  </div>
  <?php endif; ?>
  <?php endif; ?>

</aside>
