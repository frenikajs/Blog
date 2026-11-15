<?php
// ── Project Tracker link ────────────────────────────────────────────────────
//
// A post can belong to a Project Tracker project, matched on the project's
// slug (posts.project_slug). Two ways that happens:
//
//   1. By hand, in the editor's Project box (admin/edit-post.php).
//   2. By the Tracker, through project-api.php: when a puzzle's Project Data
//      bundle is imported there, its `blogPost` (the same JSON the editor's
//      Import Post takes — docs/BLOG_IMPORT.md) is created here as a scheduled
//      post, one day after the Etsy release at 9:00. The Tracker then keeps
//      that one post in step: a slipped release date moves its publish time
//      (only while it is still scheduled), and a product-image upload becomes
//      its featured image.
//
// The Tracker remembers the post's id; every later call names that id AND the
// project slug, and is refused unless the stored slug matches — so the Tracker
// can only ever touch posts linked to the project it is talking about.
//
// Follows the graceful-degradation contract: the column is in install.php,
// added by admin/migrate.php (step 14), and an un-migrated database makes the
// API answer 409 "run the Database Upgrade" rather than half-work.

// Largest image the Tracker may send, after base64 decoding.
const PROJECT_IMAGE_MAX_BYTES = 12 * 1024 * 1024;

/** The post the Tracker created for $projectSlug, by id, or null. */
function project_post(int $postId, string $projectSlug): ?array {
    $stmt = db()->prepare('SELECT * FROM posts WHERE id = ? AND project_slug = ?');
    $stmt->execute([$postId, $projectSlug]);
    return $stmt->fetch() ?: null;
}

/** Shape returned to the Tracker for a post. */
function project_post_summary(array $p): array {
    return [
        'id'          => (int)$p['id'],
        'title'       => (string)$p['title'],
        'slug'        => (string)$p['slug'],
        'status'      => (string)$p['status'],
        'publishAt'   => $p['published_at'] ? date('Y-m-d H:i', strtotime((string)$p['published_at'])) : null,
        'url'         => post_url($p),
        'editUrl'     => SITE_URL . '/admin/edit-post.php?id=' . (int)$p['id'],
        'hasImage'    => trim((string)($p['featured_image'] ?? '')) !== '',
        'projectSlug' => (string)($p['project_slug'] ?? ''),
    ];
}

/** "YYYY-MM-DD HH:MM" (or ISO "T") → timestamp, or null. */
function project_parse_when(string $s): ?int {
    $s = trim(str_replace('T', ' ', $s));
    if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}(:\d{2})?$/', $s)) return null;
    $ts = strtotime($s);
    return $ts ?: null;
}

/**
 * Create the post from a blog-import JSON object, linked to $projectSlug.
 *
 * A post whose slug the JSON already names is NOT overwritten (a re-import
 * keeps any edits made on the blog): it is returned as-is, and linked to the
 * project if it had no project yet. A post linked to a DIFFERENT project with
 * that slug is a clash and is refused.
 *
 * $publishTs in the future → scheduled. Already past (the import came late)
 * → saved as a draft, so nothing goes live without a look.
 *
 * Returns [httpStatus, payload].
 */
function project_create_post(string $projectSlug, array $data, ?int $publishTs): array {
    $title = trim((string)($data['title'] ?? ''));
    if ($title === '') return [422, ['ok' => false, 'error' => 'The blog post JSON needs a "title".']];

    $db       = db();
    $wantSlug = slugify((string)($data['slug'] ?? '') !== '' ? (string)$data['slug'] : $title);
    if ($wantSlug === '') return [422, ['ok' => false, 'error' => 'Could not make a URL slug from that title.']];

    $stmt = $db->prepare('SELECT * FROM posts WHERE slug = ?');
    $stmt->execute([$wantSlug]);
    if ($existing = $stmt->fetch()) {
        $linked = (string)($existing['project_slug'] ?? '');
        if ($linked !== '' && $linked !== $projectSlug) {
            return [409, ['ok' => false, 'error' => "The blog already has a post at /$wantSlug linked to the project \"$linked\". Change the post's slug in the JSON and import again."]];
        }
        if ($linked === '') {
            $db->prepare('UPDATE posts SET project_slug = ? WHERE id = ?')->execute([$projectSlug, (int)$existing['id']]);
            $existing['project_slug'] = $projectSlug;
        }
        return [200, ['ok' => true, 'existing' => true, 'post' => project_post_summary($existing)]];
    }

    if ($publishTs !== null && $publishTs > time()) {
        $status = 'scheduled';
    } else {
        $status = 'draft';
    }
    $publishedAt = $publishTs !== null ? date('Y-m-d H:i:s', $publishTs) : null;

    $content  = (string)($data['content'] ?? '');
    $excerpt  = trim((string)($data['excerpt'] ?? ''));
    $featured = !empty($data['featured']) && $data['featured'] !== 'false' ? 1 : 0;
    $image    = trim((string)($data['featured_image'] ?? ''));
    $image    = preg_match('#^https?://#i', $image) ? $image : null;

    $db->prepare(
        'INSERT INTO posts (author_id, title, slug, content, excerpt, status, featured, meta_title,
         meta_description, featured_image, published_at, project_slug, created_at, updated_at)
         VALUES (1, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())'
    )->execute([
        mb_substr($title, 0, 500), unique_slug($wantSlug), $content, $excerpt, $status, $featured,
        mb_substr(trim((string)($data['meta_title'] ?? '')), 0, 200),
        mb_substr(trim((string)($data['meta_description'] ?? '')), 0, 500),
        $image, $publishedAt, $projectSlug,
    ]);
    $postId = (int)$db->lastInsertId();

    // Categories by name (created when new), as the editor's import does on save.
    $cats = $data['categories'] ?? [];
    foreach (array_unique(array_filter(array_map(fn($c) => is_scalar($c) ? trim((string)$c) : '', (array)$cats), 'strlen')) as $name) {
        $cslug = slugify($name);
        if ($cslug === '') continue;
        $db->prepare('INSERT IGNORE INTO categories (name, slug) VALUES (?, ?)')->execute([mb_substr($name, 0, 100), $cslug]);
        $q = $db->prepare('SELECT id FROM categories WHERE slug = ? LIMIT 1');
        $q->execute([$cslug]);
        if ($cid = (int)$q->fetchColumn()) {
            $db->prepare('INSERT IGNORE INTO post_categories (post_id, category_id) VALUES (?, ?)')->execute([$postId, $cid]);
        }
    }

    // Tags: an array, or a comma-separated string.
    $tags = $data['tags'] ?? [];
    if (is_string($tags)) $tags = explode(',', $tags);
    $cleanTag = fn($t) => is_scalar($t) ? trim((string)$t, " \t\n\r\0\x0B\"'[]") : '';
    foreach (array_unique(array_filter(array_map($cleanTag, (array)$tags), 'strlen')) as $name) {
        $tslug = slugify($name);
        if ($tslug === '') continue;
        $db->prepare('INSERT IGNORE INTO tags (name, slug) VALUES (?, ?)')->execute([mb_substr($name, 0, 100), $tslug]);
        $q = $db->prepare('SELECT id FROM tags WHERE slug = ? LIMIT 1');
        $q->execute([$tslug]);
        if ($tid = (int)$q->fetchColumn()) {
            $db->prepare('INSERT IGNORE INTO post_tags (post_id, tag_id) VALUES (?, ?)')->execute([$postId, $tid]);
        }
    }

    if ($image) ensure_image_variants($image);

    $stmt = $db->prepare('SELECT * FROM posts WHERE id = ?');
    $stmt->execute([$postId]);
    return [201, ['ok' => true, 'existing' => false, 'post' => project_post_summary($stmt->fetch())]];
}

/**
 * Move a linked post's publish time. Only a post that is still SCHEDULED
 * moves: once it is live (or was turned back into a draft on the blog) its
 * date belongs to the blog. A time that has already passed is kept as given —
 * the next page view then publishes it, which is what "follow the release
 * date" means when the date moved earlier.
 */
function project_move_post(array $post, int $publishTs): array {
    if ($post['status'] !== 'scheduled') {
        return ['moved' => false, 'reason' => 'The post is ' . $post['status'] . ', so its date is left alone.'];
    }
    $to = date('Y-m-d H:i:s', $publishTs);
    if ((string)$post['published_at'] === $to) return ['moved' => false, 'reason' => 'Already at that time.'];
    db()->prepare('UPDATE posts SET published_at = ?, updated_at = NOW() WHERE id = ?')->execute([$to, (int)$post['id']]);
    return ['moved' => true, 'from' => $post['published_at'], 'to' => $to];
}

/**
 * Store a base64 image as the post's featured image, cut to every blog size
 * (includes/image-sizes.php). The file name is random and the extension comes
 * from the sniffed type — never from anything the caller sent — like every
 * other upload here. Returns '' on success or an error message.
 */
function project_set_post_image(array $post, string $base64): string {
    $bytes = base64_decode($base64, true);
    if ($bytes === false || $bytes === '') return 'The image was not valid base64.';
    if (strlen($bytes) > PROJECT_IMAGE_MAX_BYTES) return 'The image is larger than ' . (PROJECT_IMAGE_MAX_BYTES / 1024 / 1024) . ' MB.';

    $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
    $ext  = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? null;
    if ($ext === null || !@getimagesizefromstring($bytes)) return 'That is not a JPG, PNG or WEBP image.';

    $rel = 'uploads/' . date('Y/m');
    $dir = BASE_PATH . '/' . $rel;
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) return 'Could not create the uploads folder.';
    $name = bin2hex(random_bytes(8)) . '.' . $ext;
    if (@file_put_contents($dir . '/' . $name, $bytes) === false) return 'Could not write the image (check uploads/ permissions).';
    $path = $rel . '/' . $name;

    // Listed in Media like any upload; the media table is optional history.
    try {
        db()->prepare('INSERT INTO media (filename, original_name, mime_type, file_size, path) VALUES (?, ?, ?, ?, ?)')
            ->execute([$name, 'Project Tracker: ' . $post['project_slug'], $mime, strlen($bytes), $path]);
    } catch (PDOException $e) { /* no media table — the image still works */ }

    db()->prepare('UPDATE posts SET featured_image = ?, updated_at = NOW() WHERE id = ?')->execute([$path, (int)$post['id']]);
    ensure_image_variants($path);
    return '';
}
