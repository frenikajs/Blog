<?php
/**
 * newsletter.php — MailerLite integration for the per-post signup box.
 *
 * Configuration lives in config.php: MAILERLITE_API_KEY plus MAILERLITE_GROUPS
 * (a 'group_id' => 'Friendly label' map). The label is only for identifying the
 * group in the admin dropdown; the id is what MailerLite actually uses.
 *
 * Like the rest of the newer features, this degrades gracefully: if the posts
 * table hasn't been migrated with the newsletter_* columns yet, or no API key /
 * groups are configured, the signup box simply never renders.
 */

require_once __DIR__ . '/functions.php'; // pulls in db.php

/** The configured group map ('group_id' => 'label'), or [] if none/misconfigured. */
function mailerlite_groups(): array {
    $groups = defined('MAILERLITE_GROUPS') ? MAILERLITE_GROUPS : [];
    if (!is_array($groups)) return [];
    // Normalise keys to strings so lookups against form input match.
    $out = [];
    foreach ($groups as $id => $label) {
        $id = trim((string)$id);
        if ($id === '') continue;
        $out[$id] = (string)$label;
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
