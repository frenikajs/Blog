  </div><!-- .container -->
</main>

<!-- The brand's plum footer (same shape as frenikadevon.com's), with the
     blog's own categories and recent posts in the middle columns. -->
<footer class="site-footer">
  <div class="wrap">
    <div class="footer-grid">
      <div>
        <div class="footer-title display"><?= h(SITE_NAME) ?></div>
        <p><?= h(get_setting('site_description', SITE_DESCRIPTION)) ?></p>
        <ul class="footer-links">
          <li><a href="https://www.frenikadevon.com">frenikadevon.com</a></li>
          <li><a href="https://hello.frenikadevon.com">Quick Links</a></li>
          <li><a href="https://www.frenikadevon.com/subscribe.php">Newsletter</a></li>
        </ul>
      </div>
      <div>
        <div class="footer-title display">Categories</div>
        <ul class="footer-links">
          <?php foreach (get_all_categories() as $cat): if ($cat['post_count'] > 0): ?>
            <li><a href="<?= category_url($cat) ?>"><?= h($cat['name']) ?> (<?= $cat['post_count'] ?>)</a></li>
          <?php endif; endforeach; ?>
        </ul>
      </div>
      <div>
        <div class="footer-title display">Recent Posts</div>
        <ul class="footer-links">
          <?php foreach (get_recent_posts(5) as $rp): ?>
            <li><a href="<?= post_url($rp) ?>"><?= h($rp['title']) ?></a></li>
          <?php endforeach; ?>
        </ul>
      </div>
    </div>
    <div class="footer-bottom">
      <span>&copy; <?= date('Y') ?> <?= h(SITE_NAME) ?>. All rights reserved.</span>
      <span><a href="<?= SITE_URL ?>/feed">RSS Feed</a> &middot; <a href="<?= SITE_URL ?>/sitemap.xml">Sitemap</a> &middot; <a href="https://www.frenikadevon.com/privacy.php">Privacy Policy</a></span>
    </div>
  </div>
</footer>

<script>
(function () {
  var t = document.querySelector('.nav-toggle'), l = document.getElementById('nav-links');
  if (!t || !l) return;
  t.addEventListener('click', function () { var o = l.classList.toggle('open'); t.setAttribute('aria-expanded', o ? 'true' : 'false'); });
  // Fold into ☰ whenever the links don't fit on one row (brand.css only folds below 980px).
  var hd = document.querySelector('.site-header'), nav = hd && hd.querySelector('.nav');
  if (!nav) return;
  function fit() {
    hd.classList.remove('nav-collapsed');
    if (getComputedStyle(l).display === 'none') return; // brand.css has already folded it
    if (nav.scrollWidth > nav.clientWidth + 1) hd.classList.add('nav-collapsed');
  }
  fit();
  window.addEventListener('resize', fit);
  if (document.fonts && document.fonts.ready) document.fonts.ready.then(fit);
})();
</script>

<?php
$gaId = get_setting('google_analytics', '');
if ($gaId && preg_match('/^G-[A-Z0-9]+$/', $gaId)):
?>
<script async src="https://www.googletagmanager.com/gtag/js?id=<?= h($gaId) ?>"></script>
<script>
window.dataLayer = window.dataLayer || [];
function gtag(){dataLayer.push(arguments);}
gtag('js', new Date());
gtag('config', '<?= h($gaId) ?>');
</script>
<?php endif; ?>
</body>
</html>
