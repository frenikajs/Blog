<?php
/**
 * comments.php — Moderated, threaded post comments.
 *
 * Security model (defence in depth):
 *   1. All writes use PDO prepared statements (db.php) — SQL injection is
 *      structurally impossible regardless of input.
 *   2. All output is escaped with h() + nl2br() and stored as plain text, so
 *      stored XSS cannot execute even if something slips through.
 *   3. detect_comment_threat() additionally rejects input that *looks* like an
 *      HTML/JS or SQL injection attempt before it is ever saved, per spec:
 *      a flagged comment is never written to the database.
 *   4. Every comment lands as `pending` and only becomes visible once an admin
 *      approves it in /admin/comments.php.
 */

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/auth.php';

if (!defined('COMMENT_NAME_MAX')) define('COMMENT_NAME_MAX', 50);
if (!defined('COMMENT_BODY_MAX')) define('COMMENT_BODY_MAX', 250);

// ── Rate limiting ────────────────────────────────────────────────────────────
// Seconds one IP must wait between comments, and the ceiling per rolling hour.
if (!defined('COMMENT_MIN_INTERVAL')) define('COMMENT_MIN_INTERVAL', 30);
if (!defined('COMMENT_MAX_PER_HOUR')) define('COMMENT_MAX_PER_HOUR', 10);

/**
 * Whether the `comments` table has been created (via install.php or migrate.php).
 * Cached for the request so we can cheaply gate the whole feature and degrade
 * gracefully on an un-migrated database, matching the rest of the codebase.
 */
function comments_table_exists(): bool {
    static $exists = null;
    if ($exists === null) {
        try {
            $stmt = db()->query(
                "SELECT COUNT(*) FROM information_schema.TABLES
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'comments'"
            );
            $exists = (int)$stmt->fetchColumn() > 0;
        } catch (PDOException $e) {
            $exists = false;
        }
    }
    return $exists;
}

/**
 * Whether the per-post `comments_open` column exists yet (added by migrate.php).
 * Lets the editor and post page degrade gracefully on an un-migrated database.
 */
function post_supports_comments_open(): bool {
    static $ok = null;
    if ($ok === null) {
        try {
            $stmt = db()->query(
                "SELECT COUNT(*) FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'posts' AND COLUMN_NAME = 'comments_open'"
            );
            $ok = (int)$stmt->fetchColumn() > 0;
        } catch (PDOException $e) {
            $ok = false;
        }
    }
    return $ok;
}

// ── Threat detection ─────────────────────────────────────────────────────────

/**
 * Inspect a prospective comment for injection / XSS / SQLi signatures.
 * Returns a short reason string when a threat is found, or null when clean.
 * Run only after length limits have been enforced, so input is already bounded.
 */
function detect_comment_threat(string $name, string $body): ?string {
    $combined = $name . "\n" . $body;

    // 1. Control characters / null bytes (tab, newline, carriage-return allowed).
    if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $combined)) {
        return 'control characters';
    }

    // 2. HTML / JavaScript injection.
    $xss = [
        '/<\s*[a-z!\/?]/i',                 // any tag-like sequence: <a, </, <script, <!--
        '/<\s*script\b/i',
        '/\bon[a-z]+\s*=/i',               // event handlers: onerror=, onclick=
        '/javascript\s*:/i',
        '/vbscript\s*:/i',
        '/data\s*:\s*text\/html/i',
        '/&#x?[0-9a-f]+;?.*[<>]/i',         // entity-obfuscated markup
        '/(document|window)\s*\.\s*(cookie|location|write)/i',
    ];
    foreach ($xss as $re) {
        if (preg_match($re, $combined)) return 'markup/script content';
    }

    // 3. SQL injection signatures. (Writes are parameterised, so this is purely
    //    belt-and-braces + spam filtering; patterns are chosen to be extremely
    //    unlikely in ordinary prose to avoid false positives.)
    $sql = [
        '/\bunion\b\s+\bselect\b/i',
        '/\b(or|and)\b\s+[\'"]?\d+[\'"]?\s*=\s*[\'"]?\d+/i',  // or 1=1
        '/[\'"]\s*(or|and)\s+[\'"]?\d/i',                    // ' or 1
        '/;\s*(drop|delete|update|insert|select|create|alter|truncate)\b/i',
        '/\b(drop|truncate|alter)\s+(table|database)\b/i',
        '/\b(sleep|benchmark|pg_sleep)\s*\(/i',
        '/\bwaitfor\s+delay\b/i',
        '/\b(information_schema|load_file|into\s+outfile|into\s+dumpfile)\b/i',
        '/\/\*.*?\*\//s',                                    // inline SQL comment
    ];
    foreach ($sql as $re) {
        if (preg_match($re, $combined)) return 'sql-like content';
    }

    return null;
}

/**
 * Rate-limit check for a prospective comment, keyed on the client IP.
 *
 * Everything else in the pipeline (CSRF, honeypot, threat screen, moderation
 * queue) stops a flood from being *published*, but nothing stopped it from
 * filling the table and the moderator's inbox. Two limits: a minimum gap
 * between submissions, and a ceiling per rolling hour.
 *
 * Counts the `comments` table itself rather than adding a store, so there is no
 * new schema to migrate. Returns a visitor-facing message, or null to proceed.
 * Fails open on any database error, matching the graceful-degradation pattern —
 * a rate limiter must never be the reason a comment can't be left.
 */
function comment_rate_limit_message(?string $ip): ?string {
    // Deliberately REMOTE_ADDR only (see the caller): a forwarded header is
    // attacker-controlled and would make the limit trivially bypassable.
    $ip = trim((string)$ip);
    if ($ip === '') return null;

    try {
        $stmt = db()->prepare(
            'SELECT COUNT(*) AS recent,
                    TIMESTAMPDIFF(SECOND, MAX(created_at), NOW()) AS since_last
             FROM comments
             WHERE ip_address = ? AND created_at > (NOW() - INTERVAL 1 HOUR)'
        );
        $stmt->execute([$ip]);
        $row = $stmt->fetch();
    } catch (PDOException $e) {
        return null; // fail open
    }
    if (!$row) return null;

    $sinceLast = $row['since_last'];
    if ($sinceLast !== null && (int)$sinceLast < COMMENT_MIN_INTERVAL) {
        $wait = COMMENT_MIN_INTERVAL - (int)$sinceLast;
        return 'You’re commenting a little quickly — please wait ' . $wait . ' more second'
             . ($wait === 1 ? '' : 's') . ' and try again.';
    }
    if ((int)$row['recent'] >= COMMENT_MAX_PER_HOUR) {
        return 'You’ve left several comments in the last hour. Please try again later.';
    }
    return null;
}

// ── Writing ──────────────────────────────────────────────────────────────────

/**
 * Insert a comment as `pending`. Caller must have validated length, threat and
 * (for replies) parent before calling. Returns the new comment id.
 */
function insert_comment(int $postId, ?int $parentId, string $name, string $body, ?string $ip): int {
    $stmt = db()->prepare(
        'INSERT INTO comments (post_id, parent_id, author_name, content, status, ip_address)
         VALUES (?, ?, ?, ?, "pending", ?)'
    );
    $stmt->execute([
        $postId,
        $parentId,
        $name === '' ? null : $name,
        $body,
        $ip,
    ]);
    return (int)db()->lastInsertId();
}

/**
 * Email the configured moderator that a comment/reply is awaiting approval.
 * No-op (and never throws) when no notification address is set or mail fails,
 * so it can't disrupt the visitor's submission flow.
 */
function send_comment_notification(array $post, ?int $parentId, string $name, string $body): void {
    $to = trim(get_setting('comment_notify_email', ''));
    if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return;
    }

    $author = comment_author_text($name);
    $kind   = $parentId ? 'reply' : 'comment';
    $host   = parse_url(SITE_URL, PHP_URL_HOST) ?: 'localhost';

    $subject = 'New ' . $kind . ' awaiting approval on "' . $post['title'] . '"';

    $message = implode("\r\n", [
        'A new ' . $kind . ' has been submitted to your blog and is waiting for approval.',
        '',
        'Post:   ' . $post['title'],
        'Author: ' . $author,
        '',
        'Comment:',
        $body,
        '',
        '---',
        'Approve or delete it in the moderation panel:',
        SITE_URL . '/admin/comments.php?status=pending',
        '',
        'View the post:',
        post_url($post),
    ]);

    $headers = implode("\r\n", [
        'From: ' . mb_encode_mimeheader(SITE_NAME) . ' <no-reply@' . $host . '>',
        'Content-Type: text/plain; charset=UTF-8',
        'MIME-Version: 1.0',
    ]);

    try {
        @mail($to, mb_encode_mimeheader($subject), $message, $headers);
    } catch (\Throwable $e) {
        // Mail transport unavailable — ignore so the comment still saves cleanly.
    }
}

/**
 * Validate that a parent comment exists, is approved, and belongs to $postId.
 * Returns the parent row or null. Used so replies can only attach to a visible
 * comment on the same post.
 */
function get_approved_parent(int $parentId, int $postId): ?array {
    $stmt = db()->prepare(
        'SELECT * FROM comments WHERE id = ? AND post_id = ? AND status = "approved" LIMIT 1'
    );
    $stmt->execute([$parentId, $postId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

// ── Reading (public) ─────────────────────────────────────────────────────────

/** Count approved comments (incl. replies) on a post. */
function count_post_comments(int $postId): int {
    $stmt = db()->prepare('SELECT COUNT(*) FROM comments WHERE post_id = ? AND status = "approved"');
    $stmt->execute([$postId]);
    return (int)$stmt->fetchColumn();
}

/** Fetch approved comments for a post as a nested tree (oldest first). */
function get_post_comments_tree(int $postId): array {
    $stmt = db()->prepare(
        'SELECT id, post_id, parent_id, author_name, content, created_at
         FROM comments
         WHERE post_id = ? AND status = "approved"
         ORDER BY created_at ASC, id ASC'
    );
    $stmt->execute([$postId]);
    return build_comment_tree($stmt->fetchAll());
}

/** Turn a flat ordered list into a parent→children tree. */
function build_comment_tree(array $rows): array {
    $byId = [];
    foreach ($rows as $r) {
        $r['children'] = [];
        $byId[(int)$r['id']] = $r;
    }
    $tree = [];
    foreach ($byId as $id => $unused) {
        $pid = (int)($byId[$id]['parent_id'] ?? 0);
        if ($pid && isset($byId[$pid])) {
            $byId[$pid]['children'][] = &$byId[$id];
        } else {
            $tree[] = &$byId[$id];
        }
    }
    unset($unused);
    return $tree;
}

// ── Rendering helpers ────────────────────────────────────────────────────────

/** Safe HTML for an author label: escaped name, or italic "Anonymous". */
function comment_author_display(?string $name): string {
    $name = trim((string)$name);
    return $name === '' ? '<em>Anonymous</em>' : h($name);
}

/** Plain-text author label (for data-attributes / "Replying to…"). */
function comment_author_text(?string $name): string {
    $name = trim((string)$name);
    return $name === '' ? 'Anonymous' : $name;
}

/**
 * Recursively echo a comment <li> and its replies, WordPress-style.
 * Replies deeper than $maxDepth still render but get no further Reply link,
 * which keeps indentation sane.
 */
function render_comment_node(array $node, bool $allowReply = true, int $depth = 1, int $maxDepth = 4): void {
    $id = (int)$node['id'];
    echo '<li class="comment" id="comment-' . $id . '">';
    echo '<article class="comment-body">';
    echo '<header class="comment-meta">';
    echo '<span class="comment-author">' . comment_author_display($node['author_name']) . '</span>';
    echo '<time class="comment-date" datetime="' . h(date('c', strtotime($node['created_at']))) . '">'
        . h(format_date($node['created_at'], 'M j, Y \a\t g:i a')) . '</time>';
    echo '</header>';
    echo '<div class="comment-content">' . nl2br(h($node['content'])) . '</div>';
    if ($allowReply && $depth < $maxDepth) {
        echo '<button type="button" class="comment-reply-link"'
            . ' data-comment-id="' . $id . '"'
            . ' data-author="' . h(comment_author_text($node['author_name'])) . '">Reply</button>';
    }
    echo '</article>';

    if (!empty($node['children'])) {
        echo '<ol class="children">';
        foreach ($node['children'] as $child) {
            render_comment_node($child, $allowReply, $depth + 1, $maxDepth);
        }
        echo '</ol>';
    }
    echo '</li>';
}

// ── Admin / moderation ───────────────────────────────────────────────────────

const COMMENT_STATUSES = ['pending', 'approved', 'spam'];

/** Count comments awaiting moderation (for the admin badge). 0 if un-migrated. */
function count_pending_comments(): int {
    try {
        return (int)db()->query('SELECT COUNT(*) FROM comments WHERE status = "pending"')->fetchColumn();
    } catch (PDOException $e) {
        return 0; // comments table not created yet
    }
}

/** Count comments by status ('all' = every status). */
function admin_count_comments(string $status = 'pending'): int {
    if ($status === 'all') {
        return (int)db()->query('SELECT COUNT(*) FROM comments')->fetchColumn();
    }
    $stmt = db()->prepare('SELECT COUNT(*) FROM comments WHERE status = ?');
    $stmt->execute([$status]);
    return (int)$stmt->fetchColumn();
}

/** List comments for the moderation table, newest first, with post + parent context. */
function admin_get_comments(string $status, int $limit, int $offset): array {
    $where  = '';
    $params = [];
    if ($status !== 'all') {
        $where = 'WHERE c.status = ?';
        $params[] = $status;
    }
    $params[] = $limit;
    $params[] = $offset;

    $sql = "SELECT c.*, p.title AS post_title, p.slug AS post_slug,
                   pc.author_name AS parent_author
            FROM comments c
            JOIN posts p ON p.id = c.post_id
            LEFT JOIN comments pc ON pc.id = c.parent_id
            $where
            ORDER BY c.created_at DESC
            LIMIT ? OFFSET ?";
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

/** Change a comment's moderation status. No-op on an unknown status. */
function set_comment_status(int $id, string $status): void {
    if (!in_array($status, COMMENT_STATUSES, true)) return;
    db()->prepare('UPDATE comments SET status = ? WHERE id = ?')->execute([$status, $id]);
}

/** Delete a comment and all of its descendant replies. */
function delete_comment(int $id): void {
    $ids   = [$id];
    $queue = [$id];
    while ($queue) {
        $pid  = array_shift($queue);
        $stmt = db()->prepare('SELECT id FROM comments WHERE parent_id = ?');
        $stmt->execute([$pid]);
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $cid) {
            $ids[]   = (int)$cid;
            $queue[] = (int)$cid;
        }
    }
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    db()->prepare("DELETE FROM comments WHERE id IN ($placeholders)")->execute($ids);
}
