<?php
/**
 * migrate.php — One-click database upgrade for existing installs.
 *
 * Safe to run multiple times: each step checks whether it is already applied
 * before touching the schema. Adds the `featured` and `views` columns plus a
 * FULLTEXT search index that newer features rely on.
 *
 * Visit /admin/migrate.php while logged in.
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_login();

$db  = db();
$log = [];

function column_exists(PDO $db, string $table, string $column): bool {
    $stmt = $db->prepare(
        'SELECT COUNT(*) FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?'
    );
    $stmt->execute([$table, $column]);
    return (int)$stmt->fetchColumn() > 0;
}

function index_exists(PDO $db, string $table, string $index): bool {
    $stmt = $db->prepare(
        'SELECT COUNT(*) FROM information_schema.STATISTICS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?'
    );
    $stmt->execute([$table, $index]);
    return (int)$stmt->fetchColumn() > 0;
}

function column_type(PDO $db, string $table, string $column): string {
    $stmt = $db->prepare(
        'SELECT COLUMN_TYPE FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?'
    );
    $stmt->execute([$table, $column]);
    return (string)$stmt->fetchColumn();
}

function table_exists(PDO $db, string $table): bool {
    $stmt = $db->prepare(
        'SELECT COUNT(*) FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?'
    );
    $stmt->execute([$table]);
    return (int)$stmt->fetchColumn() > 0;
}

try {
    // 1. featured column
    if (column_exists($db, 'posts', 'featured')) {
        $log[] = ['ok', 'Column `featured` already present — skipped.'];
    } else {
        $db->exec("ALTER TABLE posts ADD COLUMN featured TINYINT(1) NOT NULL DEFAULT 0 AFTER status");
        $log[] = ['done', 'Added column `featured`.'];
    }

    // 2. views column
    if (column_exists($db, 'posts', 'views')) {
        $log[] = ['ok', 'Column `views` already present — skipped.'];
    } else {
        $db->exec("ALTER TABLE posts ADD COLUMN views INT UNSIGNED NOT NULL DEFAULT 0 AFTER featured");
        $log[] = ['done', 'Added column `views`.'];
    }

    // 3. featured index (helps the homepage featured query)
    if (index_exists($db, 'posts', 'idx_featured')) {
        $log[] = ['ok', 'Index `idx_featured` already present — skipped.'];
    } else {
        $db->exec("ALTER TABLE posts ADD INDEX idx_featured (featured, published_at)");
        $log[] = ['done', 'Added index `idx_featured`.'];
    }

    // 4. FULLTEXT search index
    if (index_exists($db, 'posts', 'ft_search')) {
        $log[] = ['ok', 'FULLTEXT index `ft_search` already present — skipped.'];
    } else {
        $db->exec("ALTER TABLE posts ADD FULLTEXT KEY ft_search (title, content, excerpt)");
        $log[] = ['done', 'Added FULLTEXT index `ft_search` (full-text search enabled).'];
    }

    // 5. 'scheduled' status (for scheduled publishing)
    if (str_contains(strtolower(column_type($db, 'posts', 'status')), "'scheduled'")) {
        $log[] = ['ok', "Status value 'scheduled' already present — skipped."];
    } else {
        $db->exec("ALTER TABLE posts MODIFY COLUMN status ENUM('draft','published','scheduled') NOT NULL DEFAULT 'draft'");
        $log[] = ['done', "Added 'scheduled' status (scheduled publishing enabled)."];
    }

    // 6. comments table (moderated post comments + replies)
    if (table_exists($db, 'comments')) {
        $log[] = ['ok', 'Table `comments` already present — skipped.'];
    } else {
        $db->exec("
            CREATE TABLE comments (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                post_id INT UNSIGNED NOT NULL,
                parent_id INT UNSIGNED NULL DEFAULT NULL,
                author_name VARCHAR(50) NULL DEFAULT NULL,
                content VARCHAR(250) NOT NULL,
                status ENUM('pending','approved','spam') NOT NULL DEFAULT 'pending',
                ip_address VARCHAR(45) NULL DEFAULT NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_post_status (post_id, status, created_at),
                INDEX idx_status (status),
                INDEX idx_parent (parent_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $log[] = ['done', 'Created table `comments` (post comments enabled).'];
    }

    // 7. comments_open column on posts (per-post comments toggle)
    if (column_exists($db, 'posts', 'comments_open')) {
        $log[] = ['ok', 'Column `comments_open` already present — skipped.'];
    } else {
        $db->exec("ALTER TABLE posts ADD COLUMN comments_open TINYINT(1) NOT NULL DEFAULT 1 AFTER featured");
        $log[] = ['done', 'Added column `comments_open` (per-post comments toggle enabled).'];
    }

    // 8. show_in_nav column on categories (choose which show in the top nav)
    if (column_exists($db, 'categories', 'show_in_nav')) {
        $log[] = ['ok', 'Column `show_in_nav` already present — skipped.'];
    } else {
        $db->exec("ALTER TABLE categories ADD COLUMN show_in_nav TINYINT(1) NOT NULL DEFAULT 1 AFTER description");
        $log[] = ['done', 'Added column `show_in_nav` (navigation menu control enabled).'];
    }

    // 9. newsletter columns on posts (per-post MailerLite signup box)
    $newsletterCols = [
        'newsletter_enabled'     => "ADD COLUMN newsletter_enabled TINYINT(1) NOT NULL DEFAULT 0 AFTER views",
        'newsletter_group_id'    => "ADD COLUMN newsletter_group_id VARCHAR(64) NULL DEFAULT NULL AFTER newsletter_enabled",
        'newsletter_title'       => "ADD COLUMN newsletter_title VARCHAR(200) NULL DEFAULT NULL AFTER newsletter_group_id",
        'newsletter_description' => "ADD COLUMN newsletter_description VARCHAR(500) NULL DEFAULT NULL AFTER newsletter_title",
    ];
    foreach ($newsletterCols as $col => $ddl) {
        if (column_exists($db, 'posts', $col)) {
            $log[] = ['ok', "Column `$col` already present — skipped."];
        } else {
            $db->exec("ALTER TABLE posts $ddl");
            $log[] = ['done', "Added column `$col`."];
        }
    }

    // 10. likes column on posts (post like button)
    if (column_exists($db, 'posts', 'likes')) {
        $log[] = ['ok', 'Column `likes` already present — skipped.'];
    } else {
        $db->exec("ALTER TABLE posts ADD COLUMN likes INT UNSIGNED NOT NULL DEFAULT 0 AFTER views");
        $log[] = ['done', 'Added column `likes` (post likes enabled).'];
    }

    // 11. thumbnail_image column on posts (separate homepage/card image)
    if (column_exists($db, 'posts', 'thumbnail_image')) {
        $log[] = ['ok', 'Column `thumbnail_image` already present — skipped.'];
    } else {
        $db->exec("ALTER TABLE posts ADD COLUMN thumbnail_image VARCHAR(500) NULL DEFAULT NULL AFTER featured_image");
        $log[] = ['done', 'Added column `thumbnail_image` (separate homepage thumbnail enabled).'];
    }

    // 12. post_related table (admin-linked related posts)
    if (table_exists($db, 'post_related')) {
        $log[] = ['ok', 'Table `post_related` already present — skipped.'];
    } else {
        $db->exec("
            CREATE TABLE post_related (
                post_id INT UNSIGNED NOT NULL,
                related_post_id INT UNSIGNED NOT NULL,
                PRIMARY KEY (post_id, related_post_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $log[] = ['done', 'Created table `post_related` (related posts enabled).'];
    }

    // 12b. post_homepages table (show a post as a card on the family homepages)
    if (table_exists($db, 'post_homepages')) {
        $log[] = ['ok', 'Table `post_homepages` already present — skipped.'];
    } else {
        $db->exec("
            CREATE TABLE post_homepages (
                post_id INT UNSIGNED NOT NULL,
                page VARCHAR(40) NOT NULL,
                PRIMARY KEY (post_id, page),
                INDEX idx_page (page)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $log[] = ['done', 'Created table `post_homepages` (Show on homepages enabled).'];
    }

    // 13. puzzles table (Puzzle of the Week sidebar card)
    if (table_exists($db, 'puzzles')) {
        $log[] = ['ok', 'Table `puzzles` already present — skipped.'];
    } else {
        $db->exec("
            CREATE TABLE puzzles (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                title VARCHAR(200) NOT NULL,
                caption VARCHAR(500) NULL DEFAULT NULL,
                puzzle_image VARCHAR(500) NOT NULL,
                answer_image VARCHAR(500) NULL DEFAULT NULL,
                publish_at DATE NOT NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_publish_at (publish_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $log[] = ['done', 'Created table `puzzles` (Puzzle of the Week enabled).'];
    }

    // 14. project_slug column (links a post to a Project Tracker project)
    if (column_exists($db, 'posts', 'project_slug')) {
        $log[] = ['ok', 'Column `project_slug` already present — skipped.'];
    } else {
        $db->exec("ALTER TABLE posts ADD COLUMN project_slug VARCHAR(100) NULL DEFAULT NULL AFTER meta_description");
        $log[] = ['done', 'Added column `project_slug` (Project Tracker link enabled).'];
    }
    if (index_exists($db, 'posts', 'idx_project_slug')) {
        $log[] = ['ok', 'Index `idx_project_slug` already present — skipped.'];
    } else {
        $db->exec("ALTER TABLE posts ADD INDEX idx_project_slug (project_slug)");
        $log[] = ['done', 'Added index `idx_project_slug`.'];
    }

    // 15. Admin credential store — DB-held password hash, last login, lockouts,
    // login history (includes/auth.php). Normally already created by the first
    // login after deploy; a new table is seeded with the temporary password.
    $hadAuth = table_exists($db, 'admin_auth');
    if (admin_auth_ensure()) {
        $log[] = $hadAuth
            ? ['ok', 'Tables `admin_auth` / `admin_login_log` already present — skipped.']
            : ['done', 'Created tables `admin_auth` / `admin_login_log` (password set to the temporary default — change it under Security).'];
    } else {
        $log[] = ['error', 'Could not create `admin_auth` — the database user may lack CREATE permission.'];
    }

    // N. Index backing the per-IP comment rate limit.
    if (!table_exists($db, 'comments')) {
        $log[] = ['ok', 'Table `comments` not present — skipped rate-limit index.'];
    } elseif (index_exists($db, 'comments', 'idx_ip_created')) {
        $log[] = ['ok', 'Index `idx_ip_created` already present — skipped.'];
    } else {
        $db->exec("ALTER TABLE comments ADD INDEX idx_ip_created (ip_address, created_at)");
        $log[] = ['done', 'Added index `idx_ip_created` (comment rate limiting).'];
    }

    $log[] = ['done', 'Migration complete. Your database is up to date.'];
} catch (PDOException $e) {
    $log[] = ['error', 'Database error: ' . $e->getMessage()];
}

$pageTitle = 'Database Upgrade';
require __DIR__ . '/partials/head.php';
?>
<div class="admin-wrap">
  <?php require __DIR__ . '/partials/sidebar.php'; ?>
  <main class="admin-main">
    <div class="admin-header"><h1>Database Upgrade</h1></div>

    <div class="meta-box" style="max-width:640px">
      <h2 class="meta-box-title">Migration results</h2>
      <ul style="list-style:none;line-height:2.1">
        <?php foreach ($log as [$state, $msg]):
          $color = $state === 'error' ? '#c0392b' : ($state === 'done' ? '#1e7d34' : '#888');
          $icon  = $state === 'error' ? '✕' : ($state === 'done' ? '✓' : '•');
        ?>
          <li style="color:<?= $color ?>"><strong><?= $icon ?></strong> <?= h($msg) ?></li>
        <?php endforeach; ?>
      </ul>
      <p style="margin-top:1rem"><a href="<?= SITE_URL ?>/admin/" class="btn btn-primary">Back to dashboard</a></p>
    </div>
  </main>
</div>
<?php require __DIR__ . '/partials/foot.php'; ?>
