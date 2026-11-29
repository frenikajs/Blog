<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/comments.php';
require_once __DIR__ . '/../includes/newsletter.php';
require_once __DIR__ . '/../includes/homepages.php';   // "Show on homepages" placements
require_login();

$postId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$post   = $postId ? get_post_by_id($postId) : null;
$errors = [];
$notice = '';

// Handle save
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Invalid request. Please refresh and try again.';
    } else {
        $title      = trim($_POST['title'] ?? '');
        $content    = $_POST['content'] ?? '';
        $excerpt    = trim($_POST['excerpt'] ?? '');
        $status     = in_array($_POST['status'] ?? '', ['draft', 'published', 'scheduled']) ? $_POST['status'] : 'draft';
        $featured   = !empty($_POST['featured']) ? 1 : 0;
        // "Show on homepages": the toggle, then which pages. Toggle off (or on
        // with nothing ticked) means the post is on no homepage.
        $homePages  = !empty($_POST['show_on_homepages'])
            ? array_values(array_intersect(array_keys(HOMEPAGE_TARGETS), (array)($_POST['homepages'] ?? [])))
            : [];
        $commentsOpen = !empty($_POST['comments_open']) ? 1 : 0;
        $metaTitle  = trim($_POST['meta_title'] ?? '');
        $metaDesc   = trim($_POST['meta_description'] ?? '');
        $nlEnabled  = !empty($_POST['newsletter_enabled']) ? 1 : 0;
        $nlGroupId  = trim($_POST['newsletter_group_id'] ?? '');
        $nlTitle    = trim($_POST['newsletter_title'] ?? '');
        $nlDesc     = trim($_POST['newsletter_description'] ?? '');
        // Only accept a group id that is actually configured in config.php.
        if ($nlGroupId !== '' && !mailerlite_is_valid_group($nlGroupId)) $nlGroupId = '';
        // The box is meaningless without a group; treat "on but no group" as off.
        if ($nlGroupId === '') $nlEnabled = 0;
        $catIds     = array_map('intval', $_POST['categories'] ?? []);
        $newCats    = array_filter(array_map('trim', $_POST['new_categories'] ?? []));
        $tagsRaw    = trim($_POST['tags'] ?? '');
        $customSlug = trim($_POST['slug'] ?? '');
        $publishRaw = trim($_POST['publish_at'] ?? '');
        $imageUrl   = trim($_POST['featured_image_url'] ?? '');
        $thumbUrl   = trim($_POST['thumbnail_image_url'] ?? '');
        $relatedIds = array_values(array_unique(array_filter(array_map('intval', $_POST['related_posts'] ?? []))));
        $projectRaw = trim($_POST['project_slug'] ?? '');
        $projectSlug = clean_project_slug($projectRaw);

        if (!$title) $errors[] = 'Title is required.';
        if ($projectRaw !== '' && $projectSlug === '') {
            $errors[] = 'Project must be the project’s slug: lowercase letters, numbers and hyphens (e.g. murder-at-the-manor).';
        }

        // Resolve the intended publish timestamp from the datetime-local field.
        $publishTs = $publishRaw !== '' ? strtotime($publishRaw) : null;
        if ($publishRaw !== '' && !$publishTs) {
            $errors[] = 'Publish date is not a valid date/time.';
            $publishTs = null;
        }
        // A future publish date implies scheduling.
        if ($status === 'published' && $publishTs && $publishTs > time()) {
            $status = 'scheduled';
        }
        if ($status === 'scheduled' && (!$publishTs || $publishTs <= time())) {
            $errors[] = 'Scheduled posts need a publish date in the future.';
        }

        if (empty($errors)) {
            $slug = $customSlug ?: unique_slug($title, $postId);
            $slug = unique_slug($slug, $postId);

            if ($status === 'scheduled') {
                $publishedAt = date('Y-m-d H:i:s', $publishTs);
            } elseif ($status === 'published') {
                $publishedAt = $publishTs ? date('Y-m-d H:i:s', $publishTs)
                             : ($post['published_at'] ?? date('Y-m-d H:i:s'));
            } else { // draft
                $publishedAt = $publishTs ? date('Y-m-d H:i:s', $publishTs)
                             : ($post['published_at'] ?? null);
            }

            // Handle featured image: an uploaded file wins; otherwise an
            // imported absolute URL is stored as-is (rendered via media_url()).
            $featuredImage = $post['featured_image'] ?? null;
            if (!empty($_FILES['featured_image']['name'])) {
                $uploaded = handle_image_upload('featured_image');
                if ($uploaded) $featuredImage = $uploaded;
            } elseif ($imageUrl !== '' && preg_match('#^https?://#i', $imageUrl)) {
                $featuredImage = $imageUrl;
            }

            // Thumbnail image (separate, smaller crop shown on listing cards) —
            // handled exactly like the featured image: an upload wins, else an
            // imported/absolute URL is stored as-is.
            $thumbnailImage = $post['thumbnail_image'] ?? null;
            if (!empty($_FILES['thumbnail_image']['name'])) {
                $uploadedThumb = handle_image_upload('thumbnail_image');
                if ($uploadedThumb) $thumbnailImage = $uploadedThumb;
            } elseif ($thumbUrl !== '' && preg_match('#^https?://#i', $thumbUrl)) {
                $thumbnailImage = $thumbUrl;
            }

            $db = db();

            if ($postId && $post) {
                $stmt = $db->prepare(
                    'UPDATE posts SET title=?, slug=?, content=?, excerpt=?, status=?, featured=?, meta_title=?,
                     meta_description=?, featured_image=?, published_at=?, updated_at=NOW()
                     WHERE id=?'
                );
                $stmt->execute([$title, $slug, $content, $excerpt, $status, $featured, $metaTitle,
                                $metaDesc, $featuredImage, $publishedAt, $postId]);
            } else {
                $stmt = $db->prepare(
                    'INSERT INTO posts (author_id, title, slug, content, excerpt, status, featured, meta_title,
                     meta_description, featured_image, published_at, created_at, updated_at)
                     VALUES (1, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())'
                );
                $stmt->execute([$title, $slug, $content, $excerpt, $status, $featured, $metaTitle,
                                $metaDesc, $featuredImage, $publishedAt]);
                $postId = (int)$db->lastInsertId();
            }

            // Thumbnail image (column added by migrate.php)
            if (post_supports_thumbnail()) {
                $db->prepare('UPDATE posts SET thumbnail_image = ? WHERE id = ?')
                   ->execute([$thumbnailImage, $postId]);
            }

            // Project Tracker link (column added by migrate.php)
            if (post_supports_project()) {
                $db->prepare('UPDATE posts SET project_slug = ? WHERE id = ?')
                   ->execute([$projectSlug !== '' ? $projectSlug : null, $postId]);
            }

            // Per-post comments toggle (column added by migrate.php)
            if (post_supports_comments_open()) {
                $db->prepare('UPDATE posts SET comments_open = ? WHERE id = ?')
                   ->execute([$commentsOpen, $postId]);
            }

            // Per-post MailerLite newsletter box (columns added by migrate.php)
            if (post_supports_newsletter()) {
                $db->prepare(
                    'UPDATE posts SET newsletter_enabled = ?, newsletter_group_id = ?,
                     newsletter_title = ?, newsletter_description = ? WHERE id = ?'
                )->execute([
                    $nlEnabled,
                    $nlGroupId !== '' ? $nlGroupId : null,
                    $nlTitle !== '' ? $nlTitle : null,
                    $nlDesc !== '' ? $nlDesc : null,
                    $postId,
                ]);
            }

            // Sync categories
            $db->prepare('DELETE FROM post_categories WHERE post_id = ?')->execute([$postId]);
            foreach ($catIds as $cid) {
                if ($cid > 0) {
                    $db->prepare('INSERT IGNORE INTO post_categories (post_id, category_id) VALUES (?, ?)')
                       ->execute([$postId, $cid]);
                }
            }

            // Create & assign any imported categories that don't exist yet
            foreach (array_unique($newCats) as $cname) {
                $cslug = slugify($cname);
                if ($cslug === '') continue;
                $db->prepare('INSERT IGNORE INTO categories (name, slug) VALUES (?, ?)')->execute([$cname, $cslug]);
                $catLookup = $db->prepare('SELECT id FROM categories WHERE slug = ? LIMIT 1');
                $catLookup->execute([$cslug]);
                $cid = (int)$catLookup->fetchColumn();
                if ($cid) {
                    $db->prepare('INSERT IGNORE INTO post_categories (post_id, category_id) VALUES (?, ?)')
                       ->execute([$postId, $cid]);
                }
            }

            // Sync tags
            $db->prepare('DELETE FROM post_tags WHERE post_id = ?')->execute([$postId]);
            if ($tagsRaw) {
                // Trim whitespace and any stray straight quotes from each tag.
                $cleanTag = fn($t) => trim($t, " \t\n\r\0\x0B\"'");
                foreach (array_unique(array_filter(array_map($cleanTag, explode(',', $tagsRaw)))) as $tagName) {
                    if (!$tagName) continue;
                    $tagSlug = slugify($tagName);
                    $db->prepare('INSERT IGNORE INTO tags (name, slug) VALUES (?, ?)')->execute([$tagName, $tagSlug]);
                    $tagLookup = $db->prepare('SELECT id FROM tags WHERE slug = ? LIMIT 1');
                    $tagLookup->execute([$tagSlug]);
                    $tagId = (int)$tagLookup->fetchColumn();
                    if ($tagId) {
                        $db->prepare('INSERT IGNORE INTO post_tags (post_id, tag_id) VALUES (?, ?)')->execute([$postId, $tagId]);
                    }
                }
            }

            // Sync related posts (admin-linked). Table added by migrate.php.
            if (post_related_table_exists()) {
                $db->prepare('DELETE FROM post_related WHERE post_id = ?')->execute([$postId]);
                foreach ($relatedIds as $rid) {
                    if ($rid > 0 && $rid !== $postId) {
                        $db->prepare('INSERT IGNORE INTO post_related (post_id, related_post_id) VALUES (?, ?)')
                           ->execute([$postId, $rid]);
                    }
                }
            }

            // Every size of the post's images (includes/image-sizes.php). Only
            // missing sizes are made, so re-saving costs nothing; a remote image
            // or a host without GD simply keeps using the original.
            foreach ([$featuredImage, $thumbnailImage] as $img) {
                if ($img) ensure_image_variants((string)$img);
            }
            // A post with its own (old-style) Thumbnail: that image becomes the
            // hand-made crop of the card sizes, so its cards look unchanged.
            image_adopt_thumbnail(['featured_image' => $featuredImage, 'thumbnail_image' => $thumbnailImage]);

            // Homepage placements (table added by migrate.php; a no-op until then).
            save_post_homepages($postId, $homePages);

            header('Location: ' . SITE_URL . '/admin/posts.php?saved=1');
            exit;
        }
    }
}

$allCategories = get_all_categories();
$postCatIds    = $post ? array_column($post['categories'] ?? [], 'id') : [];

$thumbnailSupported = post_supports_thumbnail();

// Related-posts picker: every other post to choose from, plus the ids already linked.
$relatedSupported = post_related_table_exists();
$projectSupported = post_supports_project();
$linkablePosts    = $relatedSupported
    ? db()->query('SELECT id, title, status' . ($projectSupported ? ', project_slug' : '') . ' FROM posts ORDER BY created_at DESC')->fetchAll()
    : [];
// Every project slug already used on a post, offered as suggestions in the Project box.
$knownProjects = [];
if ($projectSupported) {
    try {
        $knownProjects = db()->query("SELECT DISTINCT project_slug FROM posts WHERE project_slug IS NOT NULL AND project_slug <> '' ORDER BY project_slug")
                             ->fetchAll(PDO::FETCH_COLUMN);
    } catch (PDOException $e) {
        $knownProjects = [];
    }
}
// After a failed save, redraw what was submitted rather than what is stored.
$projectValue = $_SERVER['REQUEST_METHOD'] === 'POST' ? ($projectRaw ?? '') : (string)($post['project_slug'] ?? '');
$postRelatedIds   = ($relatedSupported && $postId) ? get_related_post_ids($postId) : [];
$postTagsStr   = $post ? implode(', ', array_column($post['tags'] ?? [], 'name')) : '';
$postStatus    = $post['status'] ?? 'draft';
$publishValue  = !empty($post['published_at']) ? date('Y-m-d\TH:i', strtotime($post['published_at'])) : '';

// MailerLite newsletter box state
$nlGroups      = mailerlite_groups();
$nlSupported   = post_supports_newsletter();
$nlPostEnabled = (int)($post['newsletter_enabled'] ?? 0) === 1;
$nlPostGroup   = (string)($post['newsletter_group_id'] ?? '');
$nlPostTitle   = (string)($post['newsletter_title'] ?? '');
$nlPostDesc    = (string)($post['newsletter_description'] ?? '');

$pageTitle = $postId ? 'Edit Post' : 'New Post';

$adminExtraHead = '
<link href="https://cdn.jsdelivr.net/npm/tinymce@6/skins/ui/oxide/skin.min.css" rel="stylesheet">
';

$uploadUrl = SITE_URL . '/admin/upload-image.php';
$csrfTok   = csrf_token();

$adminFootScripts = '
<script src="https://cdn.jsdelivr.net/npm/tinymce@6/tinymce.min.js" referrerpolicy="origin"></script>
<script>
tinymce.init({
  selector: "#content",
  height: 500,
  menubar: true,
  plugins: "advlist autolink lists link image charmap preview anchor searchreplace visualblocks code fullscreen insertdatetime media table paste wordcount",
  toolbar: "undo redo | blocks | bold italic underline strikethrough | link image media | alignleft aligncenter alignright alignjustify | bullist numlist outdent indent | removeformat | code fullscreen",
  image_advtab: true,
  // Upload pasted/dragged images automatically and give the image dialog an
  // Upload tab + a browse-from-computer button. Without this, pasted images
  // become temporary blob: URLs that break once the page is saved.
  automatic_uploads: true,
  paste_data_images: true,
  images_upload_handler: function (blobInfo, progress) {
    return new Promise(function (resolve, reject) {
      var xhr = new XMLHttpRequest();
      xhr.withCredentials = true;
      xhr.open("POST", "' . $uploadUrl . '");
      xhr.setRequestHeader("X-CSRF-Token", "' . $csrfTok . '");
      xhr.upload.onprogress = function (e) { if (e.lengthComputable) progress(e.loaded / e.total * 100); };
      xhr.onload = function () {
        var json = null;
        try { json = JSON.parse(xhr.responseText); } catch (err) {}
        if (xhr.status < 200 || xhr.status >= 300) {
          reject({ message: (json && json.error && json.error.message) || ("Upload failed (HTTP " + xhr.status + ")"), remove: true });
          return;
        }
        if (!json || typeof json.location !== "string") {
          reject({ message: "Invalid response from the upload endpoint.", remove: true });
          return;
        }
        resolve(json.location);
      };
      xhr.onerror = function () { reject({ message: "Image upload failed due to a network error.", remove: true }); };
      var fd = new FormData();
      fd.append("file", blobInfo.blob(), blobInfo.filename());
      xhr.send(fd);
    });
  },
  file_picker_types: "image",
  file_picker_callback: function (cb, value, meta) {
    var input = document.createElement("input");
    input.setAttribute("type", "file");
    input.setAttribute("accept", "image/*");
    input.addEventListener("change", function (e) {
      var file = e.target.files[0];
      if (!file) return;
      var reader = new FileReader();
      reader.addEventListener("load", function () {
        var id = "blobid" + (new Date()).getTime();
        var blobCache = tinymce.activeEditor.editorUpload.blobCache;
        var base64 = reader.result.split(",")[1];
        var blobInfo = blobCache.create(id, file, base64);
        blobCache.add(blobInfo);
        cb(blobInfo.blobUri(), { title: file.name });
      });
      reader.readAsDataURL(file);
    });
    input.click();
  },
  relative_urls: false,
  remove_script_host: false,
  convert_urls: false,
  content_style: "body { font-family: system-ui, sans-serif; font-size: 16px; line-height: 1.7; max-width: 700px; margin: 1rem auto; padding: 0 1rem; }",
  branding: false,
  promotion: false,
});

// Auto-generate slug from title
document.getElementById("title").addEventListener("blur", function() {
  var slugField = document.getElementById("slug");
  if (!slugField.value) {
    var slug = this.value.toLowerCase()
      .replace(/[^\w\s-]/g, "")
      .replace(/[\s_]+/g, "-")
      .replace(/^-+|-+$/g, "");
    slugField.value = slug;
  }
});

// Character counters
function updateCounter(inputId, counterId, max) {
  var el = document.getElementById(inputId);
  var counter = document.getElementById(counterId);
  if (!el || !counter) return;
  function update() {
    var len = el.value.length;
    counter.textContent = len + "/" + max;
    counter.style.color = len > max ? "#c0392b" : len > max * 0.9 ? "#e67e22" : "#666";
  }
  el.addEventListener("input", update);
  update();
}
updateCounter("meta_title", "meta-title-count", 60);
updateCounter("meta_description", "meta-desc-count", 160);

// Show/hide the newsletter fields with the enable toggle
(function(){
  var toggle = document.getElementById("newsletter_enabled");
  var fields = document.getElementById("newsletter-fields");
  if (!toggle || !fields) return;
  function sync(){ fields.style.display = toggle.checked ? "" : "none"; }
  toggle.addEventListener("change", sync);
  sync();
})();

// ---- Import Post ----
(function(){
  var modal     = document.getElementById("import-modal");
  var openBtn   = document.getElementById("import-open");
  var closeBtn  = document.getElementById("import-cancel");
  var cancelBtn = document.getElementById("import-cancel-2");
  var runBtn    = document.getElementById("import-run");
  var fileInput = document.getElementById("import-file");
  var textArea  = document.getElementById("import-text");
  var errBox    = document.getElementById("import-error");
  if (!modal || !openBtn) return;

  function openModal(){ modal.hidden = false; errBox.style.display = "none"; }
  function closeModal(){ modal.hidden = true; }
  function showErr(msg){ errBox.textContent = msg; errBox.style.display = "block"; }

  openBtn.addEventListener("click", openModal);
  closeBtn.addEventListener("click", closeModal);
  cancelBtn.addEventListener("click", closeModal);
  modal.addEventListener("click", function(e){ if (e.target === modal) closeModal(); });

  fileInput.addEventListener("change", function(){
    var f = fileInput.files && fileInput.files[0];
    if (!f) return;
    var reader = new FileReader();
    reader.onload = function(){ textArea.value = reader.result; };
    reader.readAsText(f);
  });

  function pad(n){ return String(n).padStart(2, "0"); }
  function toLocalInput(s){
    if (!s) return "";
    var str = String(s).trim().replace(" ", "T");
    var m = str.match(/^(\d{4}-\d{2}-\d{2}T\d{2}:\d{2})/);
    if (m) return m[1];
    var d = new Date(s);
    if (!isNaN(d.getTime())) {
      return d.getFullYear() + "-" + pad(d.getMonth()+1) + "-" + pad(d.getDate()) + "T" + pad(d.getHours()) + ":" + pad(d.getMinutes());
    }
    return "";
  }
  function setVal(id, v){ var el = document.getElementById(id); if (el && v != null) el.value = v; }
  function escapeHtml(s){
    return String(s).replace(/&/g,"&amp;").replace(/</g,"&lt;").replace(/>/g,"&gt;").replace(/\"/g,"&quot;");
  }

  function applyData(data){
    setVal("title", data.title || "");
    setVal("slug", data.slug || "");
    setVal("excerpt", data.excerpt || "");
    setVal("meta_title", data.meta_title || "");
    setVal("meta_description", data.meta_description || "");
    // Project Tracker link; only overwrites the box when the JSON names one.
    var proj = data.project_slug || data.project || "";
    if (proj) setVal("project_slug", String(proj).trim().toLowerCase());

    var content = data.content || "";
    var ed = (window.tinymce && tinymce.get("content"));
    if (ed) { ed.setContent(content); } else { setVal("content", content); }

    var allowed = { draft:1, published:1, scheduled:1 };
    if (data.status && allowed[data.status]) setVal("status", data.status);

    var when = toLocalInput(data.publish_at || data.published_at || "");
    if (when) setVal("publish_at", when);

    var feat = document.getElementById("featured");
    if (feat) feat.checked = (data.featured === true || data.featured === 1 || data.featured === "true");

    // Normalise tags into a clean comma-separated list, stripping any stray
    // quote characters or brackets that came along in the JSON.
    function cleanTag(t){ return String(t).replace(/^[\s"\'\[\]]+|[\s"\'\[\]]+$/g, ""); }
    var tags = data.tags;
    if (Array.isArray(tags)) {
      tags = tags.map(cleanTag).filter(Boolean).join(", ");
    } else if (typeof tags === "string") {
      tags = tags.replace(/[\[\]"]/g, "").split(",").map(cleanTag).filter(Boolean).join(", ");
    } else {
      tags = "";
    }
    setVal("tags", tags);

    if (data.featured_image) {
      var url = String(data.featured_image).trim();
      setVal("featured_image_url", url);
      var prev = document.getElementById("featured-preview");
      if (prev) { prev.src = url; prev.style.display = ""; }
    }

    if (data.thumbnail_image) {
      var turl = String(data.thumbnail_image).trim();
      setVal("thumbnail_image_url", turl);
      var tprev = document.getElementById("thumbnail-preview");
      if (tprev) { tprev.src = turl; tprev.style.display = ""; }
    }

    var cats = data.categories || [];
    if (!Array.isArray(cats)) cats = [cats];
    var list = document.getElementById("category-list");
    if (list) {
      list.querySelectorAll("[data-imported]").forEach(function(n){ n.remove(); });
      var boxes = list.querySelectorAll("input[type=checkbox][data-name]");
      cats.forEach(function(name){
        if (!name) return;
        var key = String(name).trim().toLowerCase();
        var found = null;
        boxes.forEach(function(b){ if (b.getAttribute("data-name") === key) found = b; });
        if (found) { found.checked = true; }
        else {
          var lbl = document.createElement("label");
          lbl.className = "checkbox-item";
          lbl.setAttribute("data-imported", "1");
          lbl.innerHTML = "<input type=\"checkbox\" name=\"new_categories[]\" checked> " + escapeHtml(String(name).trim()) + " <small class=\"muted\">(new)</small>";
          lbl.querySelector("input").value = String(name).trim();
          list.appendChild(lbl);
        }
      });
    }

    ["meta_title","meta_description"].forEach(function(id){
      var el = document.getElementById(id);
      if (el) el.dispatchEvent(new Event("input"));
    });
  }

  runBtn.addEventListener("click", function(){
    var raw = (textArea.value || "").trim();
    if (!raw) { showErr("Paste JSON or choose a file first."); return; }
    var data;
    try { data = JSON.parse(raw); }
    catch (e) { showErr("Invalid JSON: " + e.message); return; }
    if (typeof data !== "object" || data === null || Array.isArray(data)) {
      showErr("JSON must be a single post object.");
      return;
    }
    if (!data.title) { showErr("The JSON needs a \"title\" field."); return; }
    applyData(data);
    closeModal();
  });
})();

// ---- Preview (opens the current form, unsaved, in the public theme) ----
(function(){
  var btn  = document.getElementById("preview-open");
  var form = document.querySelector(".post-edit-form");
  if (!btn || !form) return;
  btn.addEventListener("click", function(){
    if (window.tinymce) tinymce.triggerSave();
    var oldAction = form.getAttribute("action");
    var oldTarget = form.getAttribute("target");
    form.setAttribute("action", "' . SITE_URL . '/admin/preview.php");
    form.setAttribute("target", "_blank");
    form.submit();
    if (oldAction === null) form.removeAttribute("action"); else form.setAttribute("action", oldAction);
    if (oldTarget === null) form.removeAttribute("target"); else form.setAttribute("target", oldTarget);
  });
})();

// ---- Copy URL ----
(function(){
  var btn = document.getElementById("copy-url");
  if (!btn) return;
  var original = btn.innerHTML;
  btn.addEventListener("click", function(){
    var url = btn.getAttribute("data-url");
    function done(){
      btn.innerHTML = "✓ Copied!";
      setTimeout(function(){ btn.innerHTML = original; }, 1800);
    }
    function fallback(){
      var t = document.createElement("textarea");
      t.value = url; t.style.position = "fixed"; t.style.opacity = "0";
      document.body.appendChild(t); t.select();
      try { document.execCommand("copy"); done(); } catch (e) {}
      document.body.removeChild(t);
    }
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(url).then(done).catch(fallback);
    } else { fallback(); }
  });
})();
</script>
';

require __DIR__ . '/partials/head.php';
?>

<div class="admin-wrap">
  <?php require __DIR__ . '/partials/sidebar.php'; ?>
  <main class="admin-main admin-main-wide">

    <div class="admin-header">
      <h1><?= $pageTitle ?></h1>
      <div class="admin-header-actions">
        <button type="button" class="btn btn-secondary" id="import-open">⬇ Import Post</button>
        <button type="button" class="btn btn-secondary" id="preview-open">👁 Preview</button>
        <?php if ($postId && !empty($post['slug'])): ?>
          <button type="button" class="btn btn-secondary" id="copy-url"
                  data-url="<?= h(SITE_URL . '/' . $post['slug']) ?>">🔗 Copy URL</button>
        <?php endif; ?>
        <?php if ($postId && ($post['status'] ?? '') === 'published'): ?>
          <a href="<?= SITE_URL . '/' . h($post['slug']) ?>" target="_blank" class="btn btn-secondary">View Post</a>
        <?php endif; ?>
      </div>
    </div>

    <?php foreach ($errors as $e): ?>
      <div class="notice notice-error"><?= h($e) ?></div>
    <?php endforeach; ?>

    <form method="post" enctype="multipart/form-data" class="post-edit-form">
      <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">

      <div class="post-edit-layout">

        <!-- Main column -->
        <div class="post-edit-main">

          <div class="form-group">
            <label for="title">Title <span class="required">*</span></label>
            <input id="title" type="text" name="title" class="form-control form-control-lg"
                   value="<?= h($post['title'] ?? '') ?>" required placeholder="Post title">
          </div>

          <div class="form-group">
            <label for="content">Content</label>
            <textarea id="content" name="content"><?= h($post['content'] ?? '') ?></textarea>
          </div>

          <div class="form-group">
            <label for="excerpt">Excerpt <small class="muted">(leave blank to auto-generate)</small></label>
            <textarea id="excerpt" name="excerpt" class="form-control" rows="3" placeholder="Brief summary shown in post listings…"><?= h($post['excerpt'] ?? '') ?></textarea>
          </div>

          <!-- SEO box -->
          <div class="meta-box">
            <h3 class="meta-box-title">SEO Settings</h3>
            <div class="form-group">
              <label for="meta_title">
                Meta Title
                <small class="muted">Ideal: 50–60 chars</small>
                <span id="meta-title-count" class="char-count">0/60</span>
              </label>
              <input id="meta_title" type="text" name="meta_title" class="form-control"
                     value="<?= h($post['meta_title'] ?? '') ?>"
                     placeholder="Leave blank to use post title">
            </div>
            <div class="form-group">
              <label for="meta_description">
                Meta Description
                <small class="muted">Ideal: 120–160 chars</small>
                <span id="meta-desc-count" class="char-count">0/160</span>
              </label>
              <textarea id="meta_description" name="meta_description" class="form-control" rows="3"
                        placeholder="Shown in search engine results…"><?= h($post['meta_description'] ?? '') ?></textarea>
            </div>
          </div>

        </div><!-- .post-edit-main -->

        <!-- Sidebar column -->
        <div class="post-edit-sidebar">

          <!-- Publish box -->
          <div class="meta-box">
            <h3 class="meta-box-title">Publish</h3>
            <div class="form-group">
              <label for="status">Status</label>
              <select id="status" name="status" class="form-control">
                <option value="draft"     <?= $postStatus === 'draft'     ? 'selected' : '' ?>>Draft</option>
                <option value="published" <?= $postStatus === 'published' ? 'selected' : '' ?>>Published</option>
                <option value="scheduled" <?= $postStatus === 'scheduled' ? 'selected' : '' ?>>Scheduled</option>
              </select>
            </div>
            <div class="form-group">
              <label for="publish_at">Publish date &amp; time
                <small class="muted">(blank = now)</small>
              </label>
              <input id="publish_at" type="datetime-local" name="publish_at" class="form-control"
                     value="<?= h($publishValue) ?>">
              <small class="muted">Set a future time and the post auto-schedules.</small>
            </div>
            <div class="form-group">
              <label class="checkbox-item">
                <input type="checkbox" name="featured" value="1" <?= !empty($post['featured']) ? 'checked' : '' ?>>
                ★ Feature on homepage
              </label>
            </div>
            <?php if (homepages_table_exists()):
              // After a failed save, redraw what was submitted rather than what is stored.
              $onPages = $_SERVER['REQUEST_METHOD'] === 'POST' ? ($homePages ?? []) : get_post_homepages((int)($post['id'] ?? 0));
            ?>
            <div class="form-group homepages-box">
              <label class="checkbox-item">
                <input type="checkbox" name="show_on_homepages" value="1" id="show_on_homepages" <?= $onPages ? 'checked' : '' ?>>
                🏠 Show on homepages
              </label>
              <div id="homepages_list" style="margin: .5rem 0 0 1.6rem;<?= $onPages ? '' : ' display:none;' ?>">
                <small class="muted" style="display:block;margin-bottom:.35rem;">Shown as a card on each page you tick, once the post is published.</small>
                <?php foreach (HOMEPAGE_TARGETS as $key => $label): ?>
                  <label class="checkbox-item" style="font-weight:400;">
                    <input type="checkbox" name="homepages[]" value="<?= h($key) ?>" <?= in_array($key, $onPages, true) ? 'checked' : '' ?>>
                    <?= h($label) ?>
                  </label>
                <?php endforeach; ?>
              </div>
            </div>
            <script>
              (function () {
                var t = document.getElementById('show_on_homepages'), l = document.getElementById('homepages_list');
                if (t && l) t.addEventListener('change', function () { l.style.display = t.checked ? '' : 'none'; });
              })();
            </script>
            <?php endif; ?>
            <?php if (post_supports_comments_open()): ?>
            <div class="form-group">
              <label class="checkbox-item">
                <input type="checkbox" name="comments_open" value="1" <?= (int)($post['comments_open'] ?? 1) === 1 ? 'checked' : '' ?>>
                💬 Allow comments on this post
              </label>
            </div>
            <?php endif; ?>
            <div class="form-group">
              <label for="slug">URL Slug</label>
              <div class="slug-preview">
                <span class="slug-base"><?= SITE_URL ?>/</span>
                <input id="slug" type="text" name="slug" class="form-control"
                       value="<?= h($post['slug'] ?? '') ?>"
                       placeholder="auto-generated-from-title">
              </div>
            </div>
            <button type="submit" class="btn btn-primary btn-block">Save Post</button>
          </div>

          <!-- Featured image -->
          <div class="meta-box">
            <h3 class="meta-box-title">Featured Image</h3>
            <small class="muted" style="display:block;margin-bottom:.5rem;">Upload one large image (1600px+ wide is ideal). It is saved automatically in every size the blog needs &mdash; see <strong>Image sizes</strong> below after saving. Keep key details away from the very edges; wide sizes keep the top of the image.</small>
            <img src="<?= h(media_url($post['featured_image'] ?? '')) ?>" alt="" class="featured-preview"
                 id="featured-preview" style="<?= empty($post['featured_image']) ? 'display:none' : '' ?>">
            <input type="hidden" name="featured_image_url" id="featured_image_url"
                   value="<?= h(($post['featured_image'] ?? '') && preg_match('#^https?://#i', $post['featured_image']) ? $post['featured_image'] : '') ?>">
            <input type="file" name="featured_image" accept="image/*" class="form-control">
            <small class="muted"><strong>Recommended: 1600 px wide or more</strong> (landscape). Shown at the top of the post and in link previews.</small>
            <small class="muted">Upload a file, or import sets an image URL automatically.</small>
          </div>

          <!-- The separate Thumbnail box was retired: every size is now shown,
               and can be replaced on its own, in "Image sizes" below. This hidden
               field keeps imported posts' thumbnail_image working (it becomes the
               cards' hand-made crop on save — image_adopt_thumbnail()). -->
          <?php if ($thumbnailSupported): ?>
          <input type="hidden" name="thumbnail_image_url" id="thumbnail_image_url"
                 value="<?= h(($post['thumbnail_image'] ?? '') && preg_match('#^https?://#i', $post['thumbnail_image'] ?? '') ? $post['thumbnail_image'] : '') ?>">
          <?php endif; ?>

          <!-- Image sizes: every automatic cut, where it's used, and a per-size
               "Replace this crop" (admin/image-variant.php, uploads on pick). -->
          <?php
            $sizeRows = [];
            if (!empty($post['id']) && image_variants_unavailable() === '') {
                foreach (IMAGE_VARIANTS as $vk => $vs) {
                    $vsrc = image_variant_source($post, $vk);
                    if ($vsrc === '') continue;
                    $vpath = image_variant_path($vsrc, $vk);
                    $vhas  = $vpath !== '' && is_file(BASE_PATH . '/' . $vpath);
                    $sizeRows[$vk] = $vs + [
                        'local'     => $vpath !== '',
                        'url'       => $vhas ? media_url($vpath) . '?v=' . filemtime(BASE_PATH . '/' . $vpath) : media_url($vsrc),
                        'custom'    => image_variant_is_custom($vsrc, $vk),
                        'fromThumb' => ($vs['from'] === 'listing') && empty($post['featured_image']) && !empty($post['thumbnail_image']),
                    ];
                }
            }
          ?>
          <?php if ($sizeRows): ?>
          <div class="meta-box">
            <h3 class="meta-box-title">Image sizes</h3>
            <small class="muted" style="display:block;margin-bottom:.6rem;">Each size is cut automatically. If one crops something important, replace just that size with an image made for it &mdash; it uploads right away.</small>
            <div class="size-grid">
              <?php foreach ($sizeRows as $vk => $r): ?>
              <div class="size-cell" data-key="<?= h($vk) ?>">
                <div class="size-frame" style="aspect-ratio: <?= $r['h'] ? $r['w'] . ' / ' . $r['h'] : 'auto' ?>;">
                  <img src="<?= h($r['url']) ?>" alt="<?= h($r['label']) ?>" loading="lazy">
                </div>
                <div class="size-meta">
                  <strong><?= h($r['label']) ?></strong>
                  <span class="muted"><?= $r['w'] ?><?= $r['h'] ? '×' . $r['h'] : ' wide' ?> · from the <?= $r['fromThumb'] ? 'Thumbnail' : 'Featured Image' ?></span>
                  <span><?= h($r['usedOn']) ?></span>
                  <span class="size-badge"<?= $r['custom'] ? '' : ' hidden' ?>>&#9998; Your crop</span>
                </div>
                <?php if ($r['local']): ?>
                <div class="size-actions">
                  <label class="size-replace">Replace this crop<input type="file" accept="image/jpeg,image/png,image/gif,image/webp" hidden></label>
                  <button type="button" class="size-reset link-button"<?= $r['custom'] ? '' : ' hidden' ?>>Reset to automatic</button>
                </div>
                <?php else: ?>
                <small class="muted">Hosted on another site &mdash; upload it to the blog to manage its sizes.</small>
                <?php endif; ?>
                <small class="size-status" role="status" aria-live="polite"></small>
              </div>
              <?php endforeach; ?>
            </div>
          </div>
          <style>
            .size-grid { display: grid; gap: 14px; }
            .size-cell { border: 1px solid #e5e5e5; border-radius: 10px; padding: 10px; }
            .size-frame { background: #f4f4f4; border-radius: 6px; overflow: hidden; }
            .size-frame img { display: block; width: 100%; height: 100%; object-fit: cover; }
            .size-meta { display: flex; flex-direction: column; gap: 2px; margin-top: 8px; font-size: .85rem; line-height: 1.35; }
            .size-badge { align-self: flex-start; margin-top: 4px; font-size: .75rem; font-weight: 700; background: #fde7f1; color: #b0186c; padding: 2px 8px; border-radius: 99px; }
            .size-badge[hidden], .size-reset[hidden] { display: none; }
            .size-actions { display: flex; flex-wrap: wrap; gap: 12px; margin-top: 8px; font-size: .85rem; }
            .size-replace { cursor: pointer; text-decoration: underline; font-weight: 600; }
            .link-button { background: none; border: 0; padding: 0; color: inherit; text-decoration: underline; cursor: pointer; font: inherit; }
            .size-status { display: block; margin-top: 4px; font-size: .8rem; }
          </style>
          <script>
            (function () {
              var postId = <?= (int)$post['id'] ?>, token = <?= json_encode(csrf_token()) ?>;
              function send(cell, action, file) {
                var status = cell.querySelector('.size-status');
                var fd = new FormData();
                fd.append('csrf_token', token); fd.append('post_id', postId);
                fd.append('key', cell.dataset.key); fd.append('action', action);
                if (file) fd.append('file', file);
                status.textContent = action === 'reset' ? 'Re-cutting…' : 'Uploading…';
                fetch(<?= json_encode(SITE_URL . '/admin/image-variant.php') ?>, { method: 'POST', body: fd, credentials: 'same-origin' })
                  .then(function (r) { return r.json().catch(function () { return { ok: false, error: 'Unexpected reply (HTTP ' + r.status + ').' }; }); })
                  .then(function (d) {
                    if (!d.ok) { status.textContent = d.error || 'Something went wrong.'; return; }
                    cell.querySelector('.size-frame img').src = d.url;
                    cell.querySelector('.size-badge').hidden = !d.custom;
                    cell.querySelector('.size-reset').hidden = !d.custom;
                    status.textContent = action === 'reset' ? 'Back to the automatic crop.' : 'Replaced — live on the site now.';
                  })
                  .catch(function () { status.textContent = 'Could not reach the server.'; });
              }
              document.querySelectorAll('.size-cell').forEach(function (cell) {
                var input = cell.querySelector('.size-replace input'), reset = cell.querySelector('.size-reset');
                if (input) input.addEventListener('change', function () { if (input.files[0]) send(cell, 'replace', input.files[0]); input.value = ''; });
                if (reset) reset.addEventListener('click', function () { send(cell, 'reset'); });
              });
            })();
          </script>
          <?php endif; ?>

          <!-- Mailing List (MailerLite) -->
          <?php if ($nlSupported): ?>
          <div class="meta-box">
            <h3 class="meta-box-title">Mailing List</h3>
            <?php if (!$nlGroups): ?>
              <p class="muted" style="margin:0">
                No MailerLite groups are configured. Add your API key and group IDs to
                <code>config.php</code> to enable the per-post signup box.
              </p>
            <?php else: ?>
            <div class="form-group">
              <label class="checkbox-item">
                <input type="checkbox" name="newsletter_enabled" id="newsletter_enabled" value="1"
                       <?= $nlPostEnabled ? 'checked' : '' ?>>
                ✉ Show a "Join the mailing list" section on this post
              </label>
            </div>
            <div id="newsletter-fields" style="<?= $nlPostEnabled ? '' : 'display:none' ?>">
              <div class="form-group">
                <label for="newsletter_group_id">Group <span class="required">*</span></label>
                <select id="newsletter_group_id" name="newsletter_group_id" class="form-control">
                  <option value="">— Select a group —</option>
                  <?php foreach ($nlGroups as $gid => $label): ?>
                  <option value="<?= h($gid) ?>" <?= $nlPostGroup === (string)$gid ? 'selected' : '' ?>>
                    <?= h($label) ?>
                  </option>
                  <?php endforeach; ?>
                </select>
                <small class="muted">Subscribers from this post are added to the selected group.</small>
              </div>
              <div class="form-group">
                <label for="newsletter_title">Section title</label>
                <input id="newsletter_title" type="text" name="newsletter_title" class="form-control"
                       value="<?= h($nlPostTitle) ?>" maxlength="200"
                       placeholder="Join the mailing list">
              </div>
              <div class="form-group">
                <label for="newsletter_description">Section description</label>
                <textarea id="newsletter_description" name="newsletter_description" class="form-control"
                          rows="3" maxlength="500"
                          placeholder="Subscribe to get updates related to this post…"><?= h($nlPostDesc) ?></textarea>
              </div>
            </div>
            <?php endif; ?>
          </div>
          <?php endif; ?>

          <!-- Categories -->
          <div class="meta-box">
            <h3 class="meta-box-title">Categories</h3>
            <div class="checkbox-list" id="category-list">
              <?php foreach ($allCategories as $cat): ?>
              <label class="checkbox-item">
                <input type="checkbox" name="categories[]" value="<?= $cat['id'] ?>"
                       data-name="<?= h(mb_strtolower($cat['name'])) ?>"
                       <?= in_array($cat['id'], $postCatIds) ? 'checked' : '' ?>>
                <?= h($cat['name']) ?>
              </label>
              <?php endforeach; ?>
            </div>
            <a href="<?= SITE_URL ?>/admin/categories.php" class="text-small">+ Add new category</a>
          </div>

          <!-- Tags -->
          <div class="meta-box">
            <h3 class="meta-box-title">Tags</h3>
            <input id="tags" type="text" name="tags" class="form-control"
                   value="<?= h($postTagsStr) ?>"
                   placeholder="tag1, tag2, tag3">
            <small class="muted">Comma-separated</small>
          </div>

          <!-- Project (Project Tracker link, matched on the project's slug) -->
          <?php if ($projectSupported): ?>
          <div class="meta-box">
            <h3 class="meta-box-title">Project</h3>
            <input id="project_slug" type="text" name="project_slug" class="form-control"
                   value="<?= h($projectValue) ?>" maxlength="100" list="known-projects"
                   placeholder="e.g. murder-at-the-manor" autocomplete="off" spellcheck="false">
            <?php if ($knownProjects): ?>
            <datalist id="known-projects">
              <?php foreach ($knownProjects as $kp): ?><option value="<?= h($kp) ?>"><?php endforeach; ?>
            </datalist>
            <?php endif; ?>
            <small class="muted">The Project Tracker project's slug. Shown beside this post in other posts' Related Posts picker; leave blank for no project.</small>
          </div>
          <?php endif; ?>

          <!-- Related Posts -->
          <?php if ($relatedSupported): ?>
          <div class="meta-box">
            <h3 class="meta-box-title">Related Posts</h3>
            <?php
              $otherPosts = array_filter($linkablePosts, fn($lp) => (int)$lp['id'] !== $postId);
            ?>
            <?php if (!$otherPosts): ?>
              <p class="muted" style="margin:0">No other posts to link yet.</p>
            <?php else: ?>
              <select name="related_posts[]" id="related_posts" class="form-control related-select" multiple size="8">
                <?php foreach ($otherPosts as $lp): ?>
                  <option value="<?= (int)$lp['id'] ?>" <?= in_array((int)$lp['id'], $postRelatedIds, true) ? 'selected' : '' ?>>
                    <?= h($lp['title']) ?><?= $lp['status'] !== 'published' ? ' — ' . h($lp['status']) : '' ?><?= !empty($lp['project_slug']) ? ' · 🧩 ' . h($lp['project_slug']) : '' ?>
                  </option>
                <?php endforeach; ?>
              </select>
              <div class="related-actions">
                <span id="related-count" class="muted"></span>
                <button type="button" class="link-button" id="related-clear">Clear</button>
              </div>
              <small class="muted">Ctrl / ⌘-click to select several. 🧩 is the post's project. Linked posts show as cards beside the post; Clear (then Save) removes them all.</small>
              <style>
                .related-actions { display: flex; justify-content: space-between; align-items: center; margin: .4rem 0 .2rem; font-size: .85rem; }
                .related-actions .link-button { background: none; border: 0; padding: 0; color: inherit; text-decoration: underline; cursor: pointer; font: inherit; font-weight: 600; }
                .related-actions .link-button:disabled { opacity: .4; cursor: default; text-decoration: none; }
              </style>
              <script>
                (function () {
                  var sel = document.getElementById('related_posts'),
                      btn = document.getElementById('related-clear'),
                      out = document.getElementById('related-count');
                  if (!sel || !btn) return;
                  function count() {
                    var n = sel.selectedOptions.length;
                    out.textContent = n ? n + ' selected' : 'None selected';
                    btn.disabled = n === 0;
                  }
                  btn.addEventListener('click', function () {
                    Array.prototype.forEach.call(sel.options, function (o) { o.selected = false; });
                    count();
                  });
                  sel.addEventListener('change', count);
                  count();
                })();
              </script>
            <?php endif; ?>
          </div>
          <?php endif; ?>

        </div><!-- .post-edit-sidebar -->
      </div><!-- .post-edit-layout -->
    </form>

    <!-- Import modal -->
    <div class="modal-overlay" id="import-modal" hidden>
      <div class="modal" role="dialog" aria-modal="true" aria-labelledby="import-title">
        <div class="modal-header">
          <h3 id="import-title">Import Post</h3>
          <button type="button" class="modal-close" id="import-cancel" aria-label="Close">&times;</button>
        </div>
        <div class="modal-body">
          <p class="muted">Upload a <code>.json</code> file or paste JSON below, then click <strong>Import</strong> to fill in the form. Nothing is saved until you click <strong>Save Post</strong>.</p>
          <div class="form-group">
            <label for="import-file">Upload JSON file</label>
            <input type="file" id="import-file" accept=".json,application/json" class="form-control">
          </div>
          <div class="form-group">
            <label for="import-text">…or paste JSON</label>
            <textarea id="import-text" class="form-control" rows="10" placeholder='{&#10;  "title": "My Post Title",&#10;  "content": "&lt;p&gt;HTML content…&lt;/p&gt;"&#10;}'></textarea>
          </div>
          <div class="notice notice-error" id="import-error" style="display:none"></div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" id="import-cancel-2">Cancel</button>
          <button type="button" class="btn btn-primary" id="import-run">Import</button>
        </div>
      </div>
    </div>

  </main>
</div>

<?php require __DIR__ . '/partials/foot.php'; ?>
