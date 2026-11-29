<?php
// ============================================================
// config.sample.php  —  Template for config.php
// ------------------------------------------------------------
// Copy this file to config.php and fill in your real values:
//     cp config.sample.php config.php
// config.php is gitignored and must NEVER be committed — it
// holds live database credentials and secrets.
// ============================================================

define('DB_HOST',     'localhost');
define('DB_NAME',     'your_database_name');
define('DB_USER',     'your_database_user');
define('DB_PASS',     'your_database_password');
define('DB_CHARSET',  'utf8mb4');

// Full URL of your site — no trailing slash
define('SITE_URL',    'https://example.com');

// Shown in the browser title and header
define('SITE_NAME',   'My Blog');

// Used for the RSS feed
define('SITE_DESCRIPTION', 'A short description of the site');

// Timezone — see https://www.php.net/manual/en/timezones.php
define('SITE_TIMEZONE', 'America/Chicago');

// Admin session secret — set this to a long random string, e.g. generate one with:
//     php -r "echo bin2hex(random_bytes(24));"
define('SECRET_KEY',  'change-me-to-a-long-random-string');

// Posts per page on the front-end
define('POSTS_PER_PAGE', 10);

// ============================================================
// MailerLite newsletter integration
// ============================================================
// Your MailerLite API token. In the MailerLite dashboard: Integrations → API →
// "Generate new token". This uses the current MailerLite API
// (connect.mailerlite.com), not the older "Classic" API.
// Leave blank to disable the per-post newsletter signup feature entirely.
define('MAILERLITE_API_KEY', '');

// MailerLite groups a post's newsletter can go to, by the registry's
// landing_group_key. The group ids and names come from the Project Tracker
// registry (includes/registry.php, aliases mailerlite_group_id /
// mailerlite_group_name); they are not typed here. A key the registry has no
// group for is left out of the dropdown.
define('MAILERLITE_GROUP_KEYS', ['newsletter', 'vip_mystery', 'art_club']);

// Project Tracker registry feed (includes/registry.php). Token = the 'blog' entry
// of REGISTRY_FEED_TOKENS in the tracker's config/integrations.php.
define('REGISTRY_FEED_URL', 'https://projects.frenikadevon.com/api/registry-feed.php');
define('REGISTRY_FEED_TOKEN', 'CHANGE_ME');

// ============================================================
// Project Tracker link (project-api.php)
// ============================================================
// Shared secret the Project Tracker sends (X-Api-Token) to create a puzzle's
// blog post, move its date and set its featured image. Must equal
// BLOG_API_TOKEN in the Tracker's config/integrations.php. Leave blank to
// turn the API off. Generate with:
//     php -r "echo bin2hex(random_bytes(32));"
define('PROJECT_API_TOKEN', '');

// Absolute path to uploads directory
define('UPLOADS_DIR', __DIR__ . '/uploads');
define('UPLOADS_URL', SITE_URL . '/uploads');

// ---- Do not edit below this line ----
date_default_timezone_set(SITE_TIMEZONE);
define('BASE_PATH', __DIR__);
