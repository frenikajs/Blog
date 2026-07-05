<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/comments.php';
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
        $commentsOpen = !empty($_POST['comments_open']) ? 1 : 0;
        $metaTitle  = trim($_POST['meta_title'] ?? '');
        $metaDesc   = trim($_POST['meta_description'] ?? '');
        $catIds     = array_map('intval', $_POST['categories'] ?? []);
        $newCats    = array_filter(array_map('trim', $_POST['new_categories'] ?? []));
        $tagsRaw    = trim($_POST['tags'] ?? '');
        $customSlug = trim($_POST['slug'] ?? '');
        $publishRaw = trim($_POST['publish_at'] ?? '');
        $imageUrl   = trim($_POST['featured_image_url'] ?? '');

        if (!$title) $errors[] = 'Title is required.';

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

            // Per-post comments toggle (column added by migrate.php)
            if (post_supports_comments_open()) {
                $db->prepare('UPDATE posts SET comments_open = ? WHERE id = ?')
                   ->execute([$commentsOpen, $postId]);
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

            header('Location: ' . SITE_URL . '/admin/posts.php?saved=1');
            exit;
        }
    }
}

$allCategories = get_all_categories();
$postCatIds    = $post ? array_column($post['categories'] ?? [], 'id') : [];
$postTagsStr   = $post ? implode(', ', array_column($post['tags'] ?? [], 'name')) : '';
$postStatus    = $post['status'] ?? 'draft';
$publishValue  = !empty($post['published_at']) ? date('Y-m-d\TH:i', strtotime($post['published_at'])) : '';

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
            <img src="<?= h(media_url($post['featured_image'] ?? '')) ?>" alt="" class="featured-preview"
                 id="featured-preview" style="<?= empty($post['featured_image']) ? 'display:none' : '' ?>">
            <input type="hidden" name="featured_image_url" id="featured_image_url"
                   value="<?= h(($post['featured_image'] ?? '') && preg_match('#^https?://#i', $post['featured_image']) ? $post['featured_image'] : '') ?>">
            <input type="file" name="featured_image" accept="image/*" class="form-control">
            <small class="muted">Upload a file, or import sets an image URL automatically.</small>
          </div>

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
