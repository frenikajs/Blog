<?php
/**
 * newsletter.php — MailerLite integration for the per-post signup box.
 *
 * Configuration lives in config.php: MAILERLITE_API_KEY plus MAILERLITE_GROUP_KEYS
 * (which of the registry's groups posts may offer). Each group's id and name come
 * from the Project Tracker registry; the name only labels the admin dropdown.
 *
 * Like the rest of the newer features, this degrades gracefully: if the posts
 * table hasn't been migrated with the newsletter_* columns yet, or no API key /
 * groups are configured, the signup box simply never renders.
 */

require_once __DIR__ . '/functions.php'; // pulls in db.php

/**
 * The offered groups ('group_id' => 'label'): MAILERLITE_GROUP_KEYS resolved
 * through the Project Tracker registry (includes/registry.php), or [] when none.
 * An older config that still defines MAILERLITE_GROUPS (id => label) is honoured.
 */
function mailerlite_groups(): array {
    static $out = null;
    if ($out !== null) return $out;
    $out = [];
    if (defined('MAILERLITE_GROUP_KEYS')) {
        require_once __DIR__ . '/registry.php';
        $reg = blog_registry_mailerlite_groups();
        foreach ((array) MAILERLITE_GROUP_KEYS as $key) {
            $g = $reg[(string) $key] ?? null;
            if ($g && $g['id'] !== '') $out[$g['id']] = $g['name'] !== '' ? $g['name'] : (string) $key;
        }
        return $out;
    }
    foreach ((defined('MAILERLITE_GROUPS') && is_array(MAILERLITE_GROUPS)) ? MAILERLITE_GROUPS : [] as $id => $label) {
        $id = trim((string) $id);
        if ($id !== '') $out[$id] = (string) $label;
    }
    return $out;
}

/** True when MailerLite is usable at all: an API key and at least one group. */
function mailerlite_enabled(): bool {
    return defined('MAILERLITE_API_KEY')
        && trim((string)MAILERLITE_API_KEY) !== ''
        && mailerlite_groups() !== [];
}

/** A configured group id is valid only if it exists in the config map. */
function mailerlite_is_valid_group(string $groupId): bool {
    return array_key_exists($groupId, mailerlite_groups());
}

/**
 * Whether the posts table has the newsletter_* columns (added by migrate.php).
 * Cached per-request; degrades to false on any error so un-migrated installs
 * keep working.
 */
function post_supports_newsletter(): bool {
    static $ok = null;
    if ($ok === null) {
        try {
            $stmt = db()->query(
                "SELECT COUNT(*) FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'posts'
                   AND COLUMN_NAME = 'newsletter_enabled'"
            );
            $ok = (int)$stmt->fetchColumn() > 0;
        } catch (PDOException $e) {
            $ok = false;
        }
    }
    return $ok;
}

/**
 * Decide whether a given post should show the signup box, and resolve the copy.
 * Returns null when it shouldn't render, otherwise
 * ['group_id' => …, 'title' => …, 'description' => …].
 */
function post_newsletter_view(array $post): ?array {
    if (!mailerlite_enabled() || !post_supports_newsletter()) return null;
    if ((int)($post['newsletter_enabled'] ?? 0) !== 1) return null;

    $groupId = trim((string)($post['newsletter_group_id'] ?? ''));
    if ($groupId === '' || !mailerlite_is_valid_group($groupId)) return null;

    $title = trim((string)($post['newsletter_title'] ?? ''));
    $desc  = trim((string)($post['newsletter_description'] ?? ''));

    return [
        'group_id'    => $groupId,
        'title'       => $title !== '' ? $title : 'Join the mailing list',
        'description' => $desc !== '' ? $desc
                        : 'Subscribe to get updates related to this post straight to your inbox.',
    ];
}

/**
 * The site-wide signup box (homepage sidebar), as opposed to the per-post one.
 * It has no post to hang off, so its group and copy live in the `settings`
 * store and are edited under Settings → Newsletter.
 *
 * Returns null — and the sidebar renders nothing — until MailerLite has an API
 * key and a group has actually been chosen.
 */
function site_newsletter_view(): ?array {
    if (!mailerlite_enabled()) return null;

    $groupId = trim((string)get_setting('newsletter_site_group_id', ''));
    if ($groupId === '' || !mailerlite_is_valid_group($groupId)) return null;

    $title = trim((string)get_setting('newsletter_site_title', ''));
    $desc  = trim((string)get_setting('newsletter_site_description', ''));

    return [
        'group_id'    => $groupId,
        'title'       => $title !== '' ? $title : 'Never Miss a Puzzle',
        'description' => $desc !== '' ? $desc
                        : 'Get the new puzzle and the latest posts straight to your inbox.',
    ];
}

/**
 * Add (or upsert) a subscriber into a MailerLite group.
 * Returns [bool $ok, string $message]. Never throws.
 */
function mailerlite_subscribe(string $email, string $groupId): array {
    if (!mailerlite_enabled()) {
        return [false, 'The mailing list is not available right now.'];
    }
    if (!mailerlite_is_valid_group($groupId)) {
        return [false, 'That mailing list is no longer available.'];
    }

    $payload = json_encode([
        'email'  => $email,
        'groups' => [$groupId],
    ]);

    if (!function_exists('curl_init')) {
        return [false, 'The mailing list could not be reached. Please try again later.'];
    }

    $ch = curl_init('https://connect.mailerlite.com/api/subscribers');
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'Accept: application/json',
            'Authorization: Bearer ' . trim((string)MAILERLITE_API_KEY),
        ],
    ]);
    $body   = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err    = curl_error($ch);
    curl_close($ch);

    if ($body === false || $err !== '') {
        return [false, 'The mailing list could not be reached. Please try again later.'];
    }

    // MailerLite's new API returns 200/201 on a successful create/upsert.
    if ($status === 200 || $status === 201) {
        return [true, 'Thanks! You have been added to the mailing list.'];
    }

    // 422 usually means a validation problem (e.g. malformed email).
    if ($status === 422) {
        return [false, 'That email address could not be subscribed. Please check it and try again.'];
    }

    return [false, 'We could not add you to the mailing list right now. Please try again later.'];
}
