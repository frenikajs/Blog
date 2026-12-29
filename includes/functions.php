<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/image-sizes.php';   // every upload saved in each size the pages draw

// ── Slugs ──────────────────────────────────────────────────────────────────

function slugify(string $text): string {
    $text = mb_strtolower($text, 'UTF-8');
    $text = preg_replace('/[^\w\s-]/u', '', $text);
    $text = preg_replace('/[\s_-]+/', '-', $text);
    return trim($text, '-');
}

function unique_slug(string $base, int $excludeId = 0): string {
    $slug = slugify($base);
    $original = $slug;
    $i = 1;
    while (true) {
        $stmt = db()->prepare('SELECT id FROM posts WHERE slug = ? AND id != ?');
        $stmt->execute([$slug, $excludeId]);
        if (!$stmt->fetch()) break;
        $slug = $original . '-' . $i++;
    }
    return $slug;
}

// ── Posts ──────────────────────────────────────────────────────────────────

function get_posts(int $page = 1, int $perPage = POSTS_PER_PAGE, string $status = 'published', ?int $categoryId = null, ?string $tag = null): array {
    $offset = ($page - 1) * $perPage;
    $params = [$status];
    $join = '';
    $where = 'p.status = ?';

    if ($categoryId !== null) {
        $join .= ' JOIN post_categories pc ON pc.post_id = p.id';
        $where .= ' AND pc.category_id = ?';
        $params[] = $categoryId;
    }
    if ($tag !== null) {
        $join .= ' JOIN post_tags pt ON pt.post_id = p.id JOIN tags t ON t.id = pt.tag_id';
        $where .= ' AND t.slug = ?';
        $params[] = $tag;
    }

    $params[] = $perPage;
    $params[] = $offset;

    $sql = "SELECT p.*, u.display_name as author_name
            FROM posts p
            LEFT JOIN admin_user u ON u.id = p.author_id
            $join
            WHERE $where
            ORDER BY p.published_at DESC
            LIMIT ? OFFSET ?";
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function count_posts(string $status = 'published', ?int $categoryId = null, ?string $tag = null): int {
    $params = [$status];
    $join = '';
    $where = 'p.status = ?';

    if ($categoryId !== null) {
        $join .= ' JOIN post_categories pc ON pc.post_id = p.id';
        $where .= ' AND pc.category_id = ?';
        $params[] = $categoryId;
    }
    if ($tag !== null) {
        $join .= ' JOIN post_tags pt ON pt.post_id = p.id JOIN tags t ON t.id = pt.tag_id';
        $where .= ' AND t.slug = ?';
        $params[] = $tag;
    }

    $stmt = db()->prepare("SELECT COUNT(DISTINCT p.id) FROM posts p $join WHERE $where");
    $stmt->execute($params);
    return (int)$stmt->fetchColumn();
}

function get_post_by_slug(string $slug): ?array {
    $stmt = db()->prepare(
        'SELECT p.*, u.display_name as author_name
         FROM posts p
         LEFT JOIN admin_user u ON u.id = p.author_id
         WHERE p.slug = ? AND p.status = "published" LIMIT 1'
    );
    $stmt->execute([$slug]);
    $post = $stmt->fetch();
    if (!$post) return null;
    $post['categories'] = get_post_categories($post['id']);
    $post['tags']       = get_post_tags($post['id']);
    return $post;
}

function get_post_by_id(int $id): ?array {
    $stmt = db()->prepare(
        'SELECT p.*, u.display_name as author_name
         FROM posts p
         LEFT JOIN admin_user u ON u.id = p.author_id
         WHERE p.id = ? LIMIT 1'
    );
    $stmt->execute([$id]);
    $post = $stmt->fetch();
    if (!$post) return null;
    $post['categories'] = get_post_categories($id);
    $post['tags']       = get_post_tags($id);
    return $post;
}

// ── Categories & Tags ──────────────────────────────────────────────────────

function get_all_categories(): array {
    // Count only *published* posts (COUNT(p.id), not COUNT(pc.post_id)) so a
    // category attached solely to draft/scheduled posts reports post_count 0 and
    // stays hidden from the nav and sidebar until one of its posts goes live.
    return db()->query('SELECT c.*, COUNT(p.id) as post_count
                        FROM categories c
                        LEFT JOIN post_categories pc ON pc.category_id = c.id
                        LEFT JOIN posts p ON p.id = pc.post_id AND p.status = "published"
                        GROUP BY c.id ORDER BY c.name ASC')->fetchAll();
}

// Categories to show in the top navigation: those flagged show_in_nav that have
// at least one post. Reuses get_all_categories() so the post counts match the
// rest of the site; if the show_in_nav column hasn't been migrated yet, the key
// is simply absent and every category with posts is shown (old behaviour).
function get_nav_categories(): array {
    $out = [];
    foreach (get_all_categories() as $cat) {
        if ($cat['post_count'] <= 0) continue;
        if (array_key_exists('show_in_nav', $cat) && (int)$cat['show_in_nav'] !== 1) continue;
        $out[] = $cat;
    }
    return $out;
}

function get_post_categories(int $postId): array {
    $stmt = db()->prepare(
        'SELECT c.* FROM categories c
         JOIN post_categories pc ON pc.category_id = c.id
         WHERE pc.post_id = ?'
    );
    $stmt->execute([$postId]);
    return $stmt->fetchAll();
}

function get_post_tags(int $postId): array {
    $stmt = db()->prepare(
        'SELECT t.* FROM tags t
         JOIN post_tags pt ON pt.tag_id = t.id
         WHERE pt.post_id = ?'
    );
    $stmt->execute([$postId]);
    return $stmt->fetchAll();
}

function get_all_tags(): array {
    return db()->query('SELECT t.*, COUNT(pt.post_id) as post_count
                        FROM tags t
                        LEFT JOIN post_tags pt ON pt.tag_id = t.id
                        LEFT JOIN posts p ON p.id = pt.post_id AND p.status = "published"
                        GROUP BY t.id ORDER BY t.name ASC')->fetchAll();
}

// ── Settings ───────────────────────────────────────────────────────────────

function get_setting(string $name, string $default = ''): string {
    static $cache = [];
    if (!isset($cache[$name])) {
        $stmt = db()->prepare('SELECT value FROM settings WHERE name = ? LIMIT 1');
        $stmt->execute([$name]);
        $row = $stmt->fetch();
        $cache[$name] = $row ? $row['value'] : $default;
    }
    return $cache[$name];
}

function set_setting(string $name, string $value): void {
    $stmt = db()->prepare('INSERT INTO settings (name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = ?');
    $stmt->execute([$name, $value, $value]);
}

// ── Search ─────────────────────────────────────────────────────────────────

// Turn a user query into a safe BOOLEAN-MODE expression with prefix matching.
function fulltext_boolean(string $q): string {
    $q = preg_replace('/[+\-><()~*"@]+/u', ' ', $q); // strip operators
    $words = preg_split('/\s+/u', trim($q), -1, PREG_SPLIT_NO_EMPTY);
    if (!$words) return '';
    return implode(' ', array_map(fn($w) => $w . '*', $words));
}

function search_posts(string $q, int $page = 1): array {
    $offset  = ($page - 1) * POSTS_PER_PAGE;
    $boolean = fulltext_boolean($q);

    if ($boolean !== '') {
        try {
            $stmt = db()->prepare(
                'SELECT p.*, u.display_name as author_name,
                        MATCH(p.title, p.content, p.excerpt) AGAINST (? IN BOOLEAN MODE) AS relevance
                 FROM posts p
                 LEFT JOIN admin_user u ON u.id = p.author_id
                 WHERE p.status = "published"
                   AND MATCH(p.title, p.content, p.excerpt) AGAINST (? IN BOOLEAN MODE)
                 ORDER BY relevance DESC, p.published_at DESC
                 LIMIT ? OFFSET ?'
            );
            $stmt->execute([$boolean, $boolean, POSTS_PER_PAGE, $offset]);
            return $stmt->fetchAll();
        } catch (PDOException $e) {
            // FULLTEXT index missing (un-migrated DB) — fall through to LIKE.
        }
    }

    $like = '%' . $q . '%';
    $stmt = db()->prepare(
        'SELECT p.*, u.display_name as author_name
         FROM posts p
         LEFT JOIN admin_user u ON u.id = p.author_id
         WHERE p.status = "published" AND (p.title LIKE ? OR p.content LIKE ? OR p.excerpt LIKE ?)
         ORDER BY p.published_at DESC
         LIMIT ? OFFSET ?'
    );
    $stmt->execute([$like, $like, $like, POSTS_PER_PAGE, $offset]);
    return $stmt->fetchAll();
}

function count_search_posts(string $q): int {
    $boolean = fulltext_boolean($q);

    if ($boolean !== '') {
        try {
            $stmt = db()->prepare(
                'SELECT COUNT(*) FROM posts
                 WHERE status = "published"
                   AND MATCH(title, content, excerpt) AGAINST (? IN BOOLEAN MODE)'
            );
            $stmt->execute([$boolean]);
            return (int)$stmt->fetchColumn();
        } catch (PDOException $e) {
            // fall through to LIKE
        }
    }

    $like = '%' . $q . '%';
    $stmt = db()->prepare(
        'SELECT COUNT(*) FROM posts
         WHERE status = "published" AND (title LIKE ? OR content LIKE ? OR excerpt LIKE ?)'
    );
    $stmt->execute([$like, $like, $like]);
    return (int)$stmt->fetchColumn();
}

// ── Recent & Related ───────────────────────────────────────────────────────

function get_recent_posts(int $limit = 5): array {
    $stmt = db()->prepare(
        'SELECT id, title, slug, published_at, featured_image
         FROM posts WHERE status = "published"
         ORDER BY published_at DESC LIMIT ?'
    );
    $stmt->execute([$limit]);
    return $stmt->fetchAll();
}

// Whether the posts table has the thumbnail_image column (added by migrate.php).
// Thumbnails are the smaller, differently-cropped image shown on listing cards.
function post_supports_thumbnail(): bool {
    static $ok = null;
    if ($ok === null) {
        try {
            $stmt = db()->query(
                "SELECT COUNT(*) FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'posts' AND COLUMN_NAME = 'thumbnail_image'"
            );
            $ok = (int)$stmt->fetchColumn() > 0;
        } catch (PDOException $e) {
            $ok = false;
        }
    }
    return $ok;
}

// Whether the posts table has the project_slug column (added by migrate.php).
// project_slug links a post to a Project Tracker project by the project's slug
// — set in the editor's Project box, or by project-api.php when the Tracker
// creates a post from an imported Project Data bundle.
function post_supports_project(): bool {
    static $ok = null;
    if ($ok === null) {
        try {
            $stmt = db()->query(
                "SELECT COUNT(*) FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'posts' AND COLUMN_NAME = 'project_slug'"
            );
            $ok = (int)$stmt->fetchColumn() > 0;
        } catch (PDOException $e) {
            $ok = false;
        }
    }
    return $ok;
}

// A project's published posts, newest first (homepage-feed.php?project=…).
function get_project_posts(string $projectSlug, int $limit = 1): array {
    if ($projectSlug === '' || !post_supports_project()) return [];
    try {
        $stmt = db()->prepare(
            'SELECT * FROM posts
              WHERE project_slug = ? AND status = "published" AND published_at <= NOW()
              ORDER BY published_at DESC, id DESC
              LIMIT ?'
        );
        $stmt->execute([$projectSlug, $limit]);
        return $stmt->fetchAll();
    } catch (PDOException $e) {
        return [];
    }
}

// A project slug as stored: lowercase letters, digits and hyphens, or '' when
// the input can't be one. Same shape the Project Tracker requires of its slugs.
function clean_project_slug(string $s): string {
    $s = strtolower(trim($s));
    return preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $s) && strlen($s) <= 100 ? $s : '';
}

// The image listing cards are cut from: the Featured image. (The editor's
// separate Thumbnail box was retired once every size could be previewed and
// replaced on its own — see includes/image-sizes.php. A stored thumbnail_image
// is only used for a post that has no featured image; for posts that have
// both, image_adopt_thumbnail() turned the thumbnail into hand-made crops.)
// Returns the raw stored reference — pass through media_url() to render.
function card_image_path(array $post): string {
    $featured = trim((string)($post['featured_image'] ?? ''));
    if ($featured !== '') return $featured;
    return trim((string)($post['thumbnail_image'] ?? ''));
}

// Whether the post_related link table exists (added by migrate.php).
function post_related_table_exists(): bool {
    static $exists = null;
    if ($exists === null) {
        try {
            $stmt = db()->query(
                "SELECT COUNT(*) FROM information_schema.TABLES
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'post_related'"
            );
            $exists = (int)$stmt->fetchColumn() > 0;
        } catch (PDOException $e) {
            $exists = false;
        }
    }
    return $exists;
}

// IDs of the posts an admin has linked as "related" to $postId (any status),
// used to pre-select the editor's Related Posts picker.
function get_related_post_ids(int $postId): array {
    if (!post_related_table_exists()) return [];
    try {
        $stmt = db()->prepare('SELECT related_post_id FROM post_related WHERE post_id = ? ORDER BY related_post_id ASC');
        $stmt->execute([$postId]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    } catch (PDOException $e) {
        return [];
    }
}

// Published posts an admin linked as "related" to $postId, for the mini cards
// beside a post. Returns empty (so the section hides) when nothing is linked or
// the feature isn't migrated yet.
function get_related_posts(int $postId, int $limit = 6): array {
    if (!post_related_table_exists()) return [];
    $cols = 'p.id, p.title, p.slug, p.featured_image' . (post_supports_thumbnail() ? ', p.thumbnail_image' : '');
    try {
        $stmt = db()->prepare(
            "SELECT $cols
             FROM post_related pr
             JOIN posts p ON p.id = pr.related_post_id
             WHERE pr.post_id = ? AND p.status = 'published'
             ORDER BY p.published_at DESC
             LIMIT ?"
        );
        $stmt->execute([$postId, $limit]);
        return $stmt->fetchAll();
    } catch (PDOException $e) {
        return [];
    }
}

// ── Featured posts ─────────────────────────────────────────────────────────

function get_featured_posts(int $limit = 3): array {
    try {
        $stmt = db()->prepare(
            'SELECT p.*, u.display_name as author_name
             FROM posts p
             LEFT JOIN admin_user u ON u.id = p.author_id
             WHERE p.status = "published" AND p.featured = 1
             ORDER BY p.published_at DESC LIMIT ?'
        );
        $stmt->execute([$limit]);
        return $stmt->fetchAll();
    } catch (PDOException $e) {
        // `featured` column missing (un-migrated DB) — no featured posts.
        return [];
    }
}

// ── Scheduled publishing ───────────────────────────────────────────────────

// Promote any scheduled posts whose time has arrived to "published".
// Called at the top of public pages so no cron job is required.
function publish_due_posts(): void {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        db()->query('UPDATE posts SET status = "published"
                     WHERE status = "scheduled" AND published_at IS NOT NULL AND published_at <= NOW()');
    } catch (PDOException $e) {
        // 'scheduled' status not present yet (un-migrated DB) — ignore.
    }
}

// ── View counter ───────────────────────────────────────────────────────────

function increment_post_views(int $postId): void {
    // Count a view at most once per session to avoid refresh inflation. Use the
    // named 'blog_session' (via start_session) when available so we don't open a
    // second, default-named session that would split CSRF tokens / flash data.
    if (session_status() === PHP_SESSION_NONE) {
        if (function_exists('start_session')) {
            start_session();
        } else {
            @session_start();
        }
    }
    $seen = $_SESSION['viewed_posts'] ?? [];
    if (in_array($postId, $seen, true)) return;
    $seen[] = $postId;
    $_SESSION['viewed_posts'] = $seen;

    try {
        db()->prepare('UPDATE posts SET views = views + 1 WHERE id = ?')->execute([$postId]);
    } catch (PDOException $e) {
        // `views` column missing (un-migrated DB) — skip counting.
    }
}

// ── Like counter ───────────────────────────────────────────────────────────

// Whether the current session has already liked a post. Uses the named
// 'blog_session' so it shares state with the view counter / CSRF token.
function has_liked_post(int $postId): bool {
    if (session_status() === PHP_SESSION_NONE) {
        if (function_exists('start_session')) start_session(); else @session_start();
    }
    $liked = $_SESSION['liked_posts'] ?? [];
    return in_array($postId, $liked, true);
}

// Register a like for a post, deduped once per session. Returns the resulting
// state: ['ok' => bool, 'liked' => bool, 'likes' => int]. Toggles: a second
// click from the same session removes the like.
function toggle_post_like(int $postId): array {
    if (session_status() === PHP_SESSION_NONE) {
        if (function_exists('start_session')) start_session(); else @session_start();
    }
    $liked = $_SESSION['liked_posts'] ?? [];
    $already = in_array($postId, $liked, true);

    try {
        if ($already) {
            db()->prepare('UPDATE posts SET likes = GREATEST(likes - 1, 0) WHERE id = ?')->execute([$postId]);
            $liked = array_values(array_diff($liked, [$postId]));
        } else {
            db()->prepare('UPDATE posts SET likes = likes + 1 WHERE id = ?')->execute([$postId]);
            $liked[] = $postId;
        }
        $_SESSION['liked_posts'] = $liked;
        $stmt = db()->prepare('SELECT likes FROM posts WHERE id = ?');
        $stmt->execute([$postId]);
        return ['ok' => true, 'liked' => !$already, 'likes' => (int)$stmt->fetchColumn()];
    } catch (PDOException $e) {
        // `likes` column missing (un-migrated DB) — report failure gracefully.
        return ['ok' => false, 'liked' => $already, 'likes' => 0];
    }
}

function format_views(int $n): string {
    if ($n >= 1000000) return round($n / 1000000, 1) . 'M';
    if ($n >= 1000)    return round($n / 1000, 1) . 'k';
    return (string)$n;
}

// ── Pagination helper ──────────────────────────────────────────────────────

function pagination_links(int $current, int $total, int $perPage, string $baseUrl): string {
    $pages = (int)ceil($total / $perPage);
    if ($pages <= 1) return '';
    $sep = str_contains($baseUrl, '?') ? '&' : '?';
    $html = '<nav class="pagination" aria-label="Posts navigation"><ul>';
    if ($current > 1)
        $html .= '<li><a href="' . $baseUrl . $sep . 'page=' . ($current - 1) . '">&laquo; Previous</a></li>';
    for ($i = max(1, $current - 2); $i <= min($pages, $current + 2); $i++) {
        if ($i === $current)
            $html .= '<li class="active"><span>' . $i . '</span></li>';
        else
            $html .= '<li><a href="' . $baseUrl . $sep . 'page=' . $i . '">' . $i . '</a></li>';
    }
    if ($current < $pages)
        $html .= '<li><a href="' . $baseUrl . $sep . 'page=' . ($current + 1) . '">Next &raquo;</a></li>';
    $html .= '</ul></nav>';
    return $html;
}

// ── Utilities ──────────────────────────────────────────────────────────────

function h(string $s): string {
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function excerpt(string $html, int $words = 55): string {
    $text = wp_strip_all_tags($html);
    $arr = explode(' ', $text);
    if (count($arr) <= $words) return $text;
    return implode(' ', array_slice($arr, 0, $words)) . '…';
}

function wp_strip_all_tags(string $html): string {
    $text = preg_replace('#<(script|style)[^>]*>.*?</\1>#si', '', $html);
    return trim(strip_tags($text));
}

function format_date(string $dateStr, string $format = 'F j, Y'): string {
    return date($format, strtotime($dateStr));
}

function post_url(array $post): string {
    return SITE_URL . '/' . $post['slug'];
}

// Resolve a stored image reference to a usable URL. Accepts both relative
// upload paths (uploads/2026/06/x.jpg) and absolute URLs (https://…/x.jpg),
// the latter being used by imported posts that reference remote images.
function media_url(?string $path): string {
    $path = trim((string)$path);
    if ($path === '') return '';
    if (preg_match('#^https?://#i', $path)) return $path;
    return SITE_URL . '/' . ltrim($path, '/');
}

function category_url(array $cat): string {
    return SITE_URL . '/category/' . $cat['slug'];
}

// Cache-busting asset URL: appends the file's modification time so browsers
// pick up CSS/JS changes immediately despite the long Expires headers in
// .htaccess. Pass a path relative to the site root, e.g. 'themes/default/style.css'.
function asset_url(string $relPath): string {
    $rel  = ltrim($relPath, '/');
    $ver  = @filemtime(BASE_PATH . '/' . $rel) ?: 1;
    return SITE_URL . '/' . $rel . '?v=' . $ver;
}

function tag_url(array $tag): string {
    return SITE_URL . '/tag/' . $tag['slug'];
}

// ── Image upload ───────────────────────────────────────────────────────────

function handle_image_upload(string $inputName): ?string {
    if (empty($_FILES[$inputName]['name'])) return null;
    $file = $_FILES[$inputName];
    $allowed = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    if (!in_array($mime, $allowed)) return null;
    $ext = match($mime) {
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/gif'  => 'gif',
        'image/webp' => 'webp',
        default      => 'jpg',
    };
    $dir = UPLOADS_DIR . '/' . date('Y/m');
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    $filename = bin2hex(random_bytes(8)) . '.' . $ext;
    $dest = $dir . '/' . $filename;
    if (!move_uploaded_file($file['tmp_name'], $dest)) return null;
    return 'uploads/' . date('Y/m') . '/' . $filename;
}

// ── Reading time ───────────────────────────────────────────────────────────

function reading_time(string $html): int {
    $words = str_word_count(wp_strip_all_tags($html));
    return max(1, (int)ceil($words / 200));
}

// Number of words in a post body (tags stripped). Shown at the foot of a post.
function word_count(string $html): int {
    return str_word_count(wp_strip_all_tags($html));
}

// The published posts immediately before and after $post by publish time, for
// the Previous / Next links at the foot of an article. Ties on published_at are
// broken by id so two posts published in the same second still form a chain.
function get_adjacent_posts(array $post): array {
    $out = ['previous' => null, 'next' => null];
    if (empty($post['published_at'])) return $out;
    $at = $post['published_at'];
    $id = (int)$post['id'];
    try {
        $prev = db()->prepare(
            'SELECT id, title, slug, published_at FROM posts
             WHERE status = "published" AND id <> ?
               AND (published_at < ? OR (published_at = ? AND id < ?))
             ORDER BY published_at DESC, id DESC LIMIT 1'
        );
        $prev->execute([$id, $at, $at, $id]);
        $out['previous'] = $prev->fetch() ?: null;

        $next = db()->prepare(
            'SELECT id, title, slug, published_at FROM posts
             WHERE status = "published" AND id <> ?
               AND (published_at > ? OR (published_at = ? AND id > ?))
             ORDER BY published_at ASC, id ASC LIMIT 1'
        );
        $next->execute([$id, $at, $at, $id]);
        $out['next'] = $next->fetch() ?: null;
    } catch (PDOException $e) {
        // Navigation is a nicety — never let it break the article.
    }
    return $out;
}
