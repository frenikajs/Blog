<?php
/**
 * Live post preview.
 *
 * Renders the current editor form (posted, not saved) inside the public theme so
 * the author can see a post — including an unsaved brand-new one — before it ever
 * touches the database. Login-gated and noindex; nothing here writes to the DB.
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/seo.php';
require_login();

// Preview is driven by the editor form POST; a stray GET has nothing to show.
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf($_POST['csrf_token'] ?? '')) {
    http_response_code(400);
    $seo = ['title' => 'Preview unavailable', 'robots' => 'noindex'];
    require __DIR__ . '/../themes/default/header.php';
    echo '<div class="no-posts"><h2>Preview unavailable</h2>'
       . '<p>Open a preview from the post editor.</p></div>';
    require __DIR__ . '/../themes/default/footer.php';
    exit;
}

$title    = trim($_POST['title'] ?? '') ?: '(Untitled)';
$content  = $_POST['content'] ?? '';
$excerpt  = trim($_POST['excerpt'] ?? '');
$metaTitle = trim($_POST['meta_title'] ?? '');
$metaDesc  = trim($_POST['meta_description'] ?? '');
$slug     = trim($_POST['slug'] ?? '');
$publishRaw = trim($_POST['publish_at'] ?? '');
$publishTs  = $publishRaw !== '' ? strtotime($publishRaw) : false;
$publishedAt = $publishTs ? date('Y-m-d H:i:s', $publishTs) : date('Y-m-d H:i:s');

// Featured image: a freshly chosen upload wins (shown inline as a data URI so we
// never have to persist it); otherwise fall back to an imported absolute URL.
$featuredImage = '';
if (!empty($_FILES['featured_image']['tmp_name']) && is_uploaded_file($_FILES['featured_image']['tmp_name'])) {
    $info = @getimagesize($_FILES['featured_image']['tmp_name']);
    if ($info && !empty($info['mime'])) {
        $data = @file_get_contents($_FILES['featured_image']['tmp_name']);
        if ($data !== false) {
            $featuredImage = 'data:' . $info['mime'] . ';base64,' . base64_encode($data);
        }
    }
}
if ($featuredImage === '') {
    $imageUrl = trim($_POST['featured_image_url'] ?? '');
    if ($imageUrl !== '' && preg_match('#^https?://#i', $imageUrl)) {
        $featuredImage = $imageUrl;
    }
}

// Resolve category names: checked existing ones + any imported "new" names.
$categories = [];
$catIds = array_map('intval', $_POST['categories'] ?? []);
if ($catIds) {
    foreach (get_all_categories() as $cat) {
        if (in_array((int)$cat['id'], $catIds, true)) {
            $categories[] = ['name' => $cat['name'], 'slug' => $cat['slug']];
        }
    }
}
foreach (array_filter(array_map('trim', $_POST['new_categories'] ?? [])) as $cname) {
    $categories[] = ['name' => $cname, 'slug' => slugify($cname)];
}

// Tags: same comma-separated parsing the editor uses on save.
$tags = [];
$tagsRaw = trim($_POST['tags'] ?? '');
if ($tagsRaw !== '') {
    $cleanTag = fn($t) => trim($t, " \t\n\r\0\x0B\"'");
    foreach (array_unique(array_filter(array_map($cleanTag, explode(',', $tagsRaw)))) as $tagName) {
        $tags[] = ['name' => $tagName, 'slug' => slugify($tagName)];
    }
}

try {
    $authorName = (string)(db()->query('SELECT display_name FROM admin_user ORDER BY id LIMIT 1')->fetchColumn() ?: '');
} catch (PDOException $e) {
    $authorName = '';
}
if ($authorName === '') $authorName = SITE_NAME;

$seo = [
    'title'  => ($metaTitle ?: $title) . ' — Preview',
    'description' => $metaDesc ?: ($excerpt ?: excerpt($content, 35)),
    'robots' => 'noindex, nofollow',
];

require __DIR__ . '/../themes/default/header.php';
?>

<div class="content-area">
  <div class="main-content">

    <div style="margin-bottom:1.5rem;padding:.75rem 1rem;border:1px solid #ffd24d;background:#fff8e1;color:#7a5c00;border-radius:6px">
      👁 <strong>Preview</strong> — this is how the post will look. It has not been saved.
    </div>

    <nav class="breadcrumbs" aria-label="Breadcrumb">
      <a href="<?= SITE_URL ?>">Home</a>
      <?php foreach ($categories as $cat): ?>
        <span class="sep">/</span>
        <span><?= h($cat['name']) ?></span>
      <?php endforeach; ?>
      <span class="sep">/</span>
      <span><?= h($title) ?></span>
    </nav>

    <article class="post-full">
      <header class="post-full-header">
        <h1 class="post-full-title"><?= h($title) ?></h1>
        <div class="post-full-meta">
          <time datetime="<?= h($publishedAt) ?>"><?= format_date($publishedAt, 'F j, Y') ?></time>
          <?php if ($authorName): ?>
            <span>By <?= h($authorName) ?></span>
          <?php endif; ?>
          <?php foreach ($categories as $cat): ?>
            <span><?= h($cat['name']) ?></span>
          <?php endforeach; ?>
          <span><?= reading_time($content) ?> min read</span>
        </div>
      </header>

      <?php if ($featuredImage !== ''): ?>
      <div class="post-full-image">
        <img src="<?= h($featuredImage) ?>" alt="<?= h($title) ?>" width="1200" height="630">
      </div>
      <?php endif; ?>

      <div class="post-content">
        <?= $content ?>
      </div>

      <?php if ($tags): ?>
      <div class="post-tags">
        <strong>Tags:</strong>
        <?php foreach ($tags as $tag): ?>
          <span class="tag-badge"><?= h($tag['name']) ?></span>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>

      <p class="post-wordcount"><strong>Word Count:</strong> <?= number_format(word_count($content)) ?> words</p>
    </article>

  </div><!-- .main-content -->

  <?php include __DIR__ . '/../includes/sidebar.php'; ?>

</div><!-- .content-area -->

<?php require __DIR__ . '/../themes/default/footer.php'; ?>
