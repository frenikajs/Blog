<?php
/**
 * includes/registry.php — the Project Tracker registry, read-only (Registry_Spec.md §9.5).
 *
 * The registry is the one place the MailerLite group names and ids are kept, so the
 * blog reads them from the tracker's feed (REGISTRY_FEED_URL / REGISTRY_FEED_TOKEN in
 * config.php; token = the 'blog' entry of REGISTRY_FEED_TOKENS in the tracker's
 * config/integrations.php) instead of typing them into config.php.
 *
 * 3-second timeout, cached an hour in the temp dir; the last good copy is used when
 * the feed can't be reached, and it is then asked again at most once a minute.
 * [] when it has never been read.
 */

const BLOG_REGISTRY_TTL = 3600;
// After a read is started or fails, the feed is not asked again for this many
// seconds. Without it every page view during a tracker outage held a PHP process
// on both sides for 3 seconds, on the hosting package they share (2026-12-29).
const BLOG_REGISTRY_RETRY = 60;

/** The whole registry (resource=all), cached; [] when unavailable. */
function blog_registry_all(): array {
    static $mem = null;
    if ($mem !== null) return $mem;
    if (!defined('REGISTRY_FEED_URL') || !defined('REGISTRY_FEED_TOKEN')
        || REGISTRY_FEED_URL === '' || REGISTRY_FEED_TOKEN === '' || stripos(REGISTRY_FEED_TOKEN, 'CHANGE') === 0) {
        return $mem = [];
    }
    $file  = sys_get_temp_dir() . '/blog-registry-' . sha1(__DIR__) . '.json';
    $cache = json_decode((string) @file_get_contents($file), true);
    if (is_array($cache) && time() - (int) ($cache['at'] ?? 0) < BLOG_REGISTRY_TTL && is_array($cache['data'] ?? null)) {
        return $mem = $cache['data'];
    }
    $good  = is_array($cache) && is_array($cache['data'] ?? null) ? $cache['data'] : null;
    $retry = $file . '.retry';
    if (time() - (int) @filemtime($retry) < BLOG_REGISTRY_RETRY) return $mem = $good ?? [];
    // With a copy to fall back on, one visitor asks and the rest use the copy
    // meanwhile. With none, everyone asks until a read fails.
    if ($good !== null) @touch($retry);
    $url = REGISTRY_FEED_URL . (strpos(REGISTRY_FEED_URL, '?') !== false ? '&' : '?') . 'resource=all&app=blog';
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_TIMEOUT        => 3,
        CURLOPT_HTTPHEADER     => ['X-Api-Token: ' . REGISTRY_FEED_TOKEN, 'Accept: application/json'],
    ]);
    $body   = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    $data = $status === 200 ? json_decode((string) $body, true) : null;
    if (is_array($data) && !empty($data['ok'])) {
        @file_put_contents($file, json_encode(['at' => time(), 'data' => $data]), LOCK_EX);
        return $mem = $data;
    }
    @touch($retry);
    error_log('Blog registry: feed answered HTTP ' . $status . '; using the last good copy');
    return $mem = $good ?? [];
}

/** Every MailerLite group the registry knows, keyed by landing_group_key: ['id', 'name']. */
function blog_registry_mailerlite_groups(): array {
    $reg = blog_registry_all();
    $owners = isset($reg['umbrella']) ? [$reg['umbrella']] : [];
    foreach (['brands', 'channels'] as $k) foreach ((array) ($reg[$k] ?? []) as $e) $owners[] = $e;
    $first = function ($v) { return trim((string) (is_array($v) ? ($v[0] ?? '') : $v)); };
    $out = [];
    foreach ($owners as $e) {
        $a   = (array) ($e['aliases'] ?? []);
        $key = $first($a['landing_group_key'] ?? '');
        $id  = $first($a['mailerlite_group_id'] ?? '');
        if ($key === '' || $id === '' || isset($out[$key])) continue;
        $out[$key] = ['id' => $id, 'name' => $first($a['mailerlite_group_name'] ?? '')];
    }
    return $out;
}
