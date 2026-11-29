<?php
/**
 * puzzles.php — "Puzzle of the Week": a pair of images (the puzzle, and its
 * answer) shown in the homepage sidebar.
 *
 * Each puzzle carries a `publish_at` date. The homepage shows the newest puzzle
 * whose date has arrived — so puzzles can be queued weeks ahead and roll over on
 * their own, exactly like scheduled posts, with no cron involved. The answer
 * card underneath shows the answer image of the puzzle *before* the current one,
 * which is why an answer uploaded with this week's puzzle stays hidden until
 * next week's puzzle takes over.
 *
 * Like every other schema-dependent feature here, this degrades gracefully: an
 * install that hasn't run admin/migrate.php yet simply renders nothing.
 */

require_once __DIR__ . '/functions.php'; // pulls in db.php

/**
 * Whether the `puzzles` table exists (created by install.php / migrate.php).
 * Cached per-request; false on any error so un-migrated installs keep working.
 */
function puzzles_table_exists(): bool {
    static $exists = null;
    if ($exists === null) {
        try {
            $stmt = db()->query(
                "SELECT COUNT(*) FROM information_schema.TABLES
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'puzzles'"
            );
            $exists = (int)$stmt->fetchColumn() > 0;
        } catch (PDOException $e) {
            $exists = false;
        }
    }
    return $exists;
}

/** Every puzzle, newest first — the admin listing. */
function get_all_puzzles(): array {
    if (!puzzles_table_exists()) return [];
    try {
        return db()->query('SELECT * FROM puzzles ORDER BY publish_at DESC, id DESC')->fetchAll();
    } catch (PDOException $e) {
        return [];
    }
}

/** A single puzzle by id, or null. */
function get_puzzle(int $id): ?array {
    if (!puzzles_table_exists() || $id <= 0) return null;
    try {
        $stmt = db()->prepare('SELECT * FROM puzzles WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    } catch (PDOException $e) {
        return null;
    }
}

/**
 * What the sidebar should render this week:
 *   ['current' => array|null, 'previous' => array|null]
 *
 * `current` is the newest puzzle that is due. `previous` is the most recent due
 * puzzle before it that actually has an answer image — so a gap week (a puzzle
 * posted without an answer) doesn't blank the answer card, it just keeps showing
 * the last answer there was.
 */
function puzzle_of_the_week(): array {
    static $view = null;
    if ($view !== null) return $view;

    $view = ['current' => null, 'previous' => null];
    if (!puzzles_table_exists()) return $view;

    try {
        $db = db();

        $stmt = $db->query(
            'SELECT * FROM puzzles
             WHERE publish_at <= CURDATE()
             ORDER BY publish_at DESC, id DESC
             LIMIT 1'
        );
        $current = $stmt->fetch() ?: null;
        if (!$current) return $view;
        $view['current'] = $current;

        // The previous week's answer. Ordering by (publish_at, id) keeps this
        // correct even when two puzzles share a date.
        $stmt = $db->prepare(
            "SELECT * FROM puzzles
             WHERE answer_image IS NOT NULL AND answer_image <> ''
               AND (publish_at < ? OR (publish_at = ? AND id < ?))
             ORDER BY publish_at DESC, id DESC
             LIMIT 1"
        );
        $stmt->execute([$current['publish_at'], $current['publish_at'], (int)$current['id']]);
        $view['previous'] = $stmt->fetch() ?: null;
    } catch (PDOException $e) {
        // Leave whatever was resolved before the error; the sidebar handles null.
    }

    return $view;
}
