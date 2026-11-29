<?php
// ── Homepage placements ─────────────────────────────────────────────────────
//
// A post can be shown as a card on one or more of the Frenika Devon sites'
// homepages. The editor (admin/edit-post.php) has a "Show on homepages" toggle
// and, when it is on, a checklist of the pages below; the choices are stored in
// `post_homepages` (one row per post + page).
//
// The sites read them from homepage-feed.php (public, published posts only)
// and draw them as cards styled like this blog's own featured cards, in the
// shared brand look. Nothing is pushed: each site asks, keeps a short cache,
// and falls back to showing nothing if the blog can't be reached.
//
// Follows the graceful-degradation contract (CLAUDE.md): the table is in
// install.php, added idempotently by admin/migrate.php, and every query here
// is guarded so an un-migrated database simply has no placements.

// key => label shown in the editor. The KEY is what each site asks the feed
// for (?page=key) — changing one means changing that site's request too.
const HOMEPAGE_TARGETS = [
    'frenikadevon' => 'Frenika Devon homepage — frenikadevon.com',
    'hello'        => 'Links page — hello.frenikadevon.com',
    'experiences'  => 'Simply Creative Experiences — experiences.frenikadevon.com',
    'support'      => 'Simply Business Support — support.frenikadevon.com',
];

function homepages_table_exists(): bool {
    static $exists = null;
    if ($exists === null) {
        try {
            $stmt = db()->query(
                "SELECT COUNT(*) FROM information_schema.TABLES
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'post_homepages'"
            );
            $exists = (int)$stmt->fetchColumn() > 0;
        } catch (PDOException $e) {
            $exists = false;
        }
    }
    return $exists;
}

/** The page keys a post is placed on. */
function get_post_homepages(int $postId): array {
    if (!$postId || !homepages_table_exists()) return [];
    try {
        $stmt = db()->prepare('SELECT page FROM post_homepages WHERE post_id = ?');
        $stmt->execute([$postId]);
        return array_values(array_intersect(array_keys(HOMEPAGE_TARGETS), $stmt->fetchAll(PDO::FETCH_COLUMN)));
    } catch (PDOException $e) {
        return [];
    }
}

/** Replace a post's placements. Unknown keys are ignored. */
function save_post_homepages(int $postId, array $pages): void {
    if (!$postId || !homepages_table_exists()) return;
    $pages = array_values(array_intersect(array_keys(HOMEPAGE_TARGETS), $pages));
    $db = db();
    $db->prepare('DELETE FROM post_homepages WHERE post_id = ?')->execute([$postId]);
    $ins = $db->prepare('INSERT IGNORE INTO post_homepages (post_id, page) VALUES (?, ?)');
    foreach ($pages as $p) $ins->execute([$postId, $p]);
}

/** Published posts placed on one page, newest first. */
function get_homepage_posts(string $page, int $limit = 3): array {
    if (!isset(HOMEPAGE_TARGETS[$page]) || !homepages_table_exists()) return [];
    try {
        $stmt = db()->prepare(
            'SELECT p.*
               FROM posts p
               JOIN post_homepages h ON h.post_id = p.id AND h.page = ?
              WHERE p.status = "published" AND p.published_at <= NOW()
              ORDER BY p.published_at DESC
              LIMIT ?'
        );
        $stmt->execute([$page, $limit]);
        return $stmt->fetchAll();
    } catch (PDOException $e) {
        return [];
    }
}
