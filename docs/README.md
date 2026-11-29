# Blog CMS

A lightweight, SEO-optimised blog CMS built with PHP + MySQL. No framework, no Composer, no
npm, no build step. Works on any shared hosting (IONOS, cPanel, etc.) with PHP 8.0+ and
MySQL 5.7+ / MariaDB 10.3+.

> Looking for the full picture — features, JSON formats, automation, and how this app relates
> to your other applications? See [`ABOUT_FrenikaDevonBlog.md`](ABOUT_FrenikaDevonBlog.md).

## Features

- Clean blog with categories (with a nav-menu show/hide toggle), tags, pagination
- **Full-text search** (MySQL `FULLTEXT` with relevance ranking, `LIKE` fallback)
- Rich WYSIWYG editor (TinyMCE, loaded from a CDN) in admin
- **Live preview** — see an unsaved post rendered in the real theme before saving
- **Featured posts** highlighted on the homepage
- **View counter** and **like button** on every post (both deduped per session)
- **Moderated, threaded comments** — honeypot + injection/XSS/SQLi pattern screening,
  everything lands `pending` until approved in `/admin/comments.php`, optional email
  notification to the site owner on new submissions
- **Newsletter signup boxes** — a per-post one (group and copy set in the editor) and a
  site-wide one in the homepage sidebar (group and copy set in Settings). Both integrate with
  MailerLite (see `MAILERLITE_*` in `config.php`) and degrade to "not shown" if unconfigured
  or the DB isn't migrated
- **Puzzle of the Week** — a puzzle image in the homepage sidebar with last week's answer
  underneath it, queued by date in `/admin/puzzles.php` and rolling over on its own (no cron)
- **Scheduled publishing** — set a future date and the post auto-publishes (no cron needed)
- **Import Post** — fill the editor from a JSON file or pasted JSON (see `BLOG_IMPORT.md`)
- **Related posts** — manually link posts from the editor; shown in the sidebar
- Separate **thumbnail image** for listing cards vs. the post's featured/hero image
- Per-post SEO: meta title, meta description, canonical URL
- Open Graph + Twitter Card meta tags
- Schema.org JSON-LD: `BlogPosting`, `WebSite` (with `SearchAction`), `Organization`
  (with social `sameAs` links), `BreadcrumbList`
- Auto XML sitemap at `/sitemap.xml` (posts, categories, tags, image metadata)
- RSS feed at `/feed` (also `/feed.xml`)
- Dynamic `/robots.txt` that always reflects the configured `SITE_URL`
- Google Analytics support (gtag.js, enabled by setting a `G-XXXX` measurement ID)
- Image uploads (featured image, thumbnail, media library) and remote image URLs via import
- Clean URLs via `.htaccess` (`/my-post-slug`, `/category/name`, `/tag/name`)
- CSRF protection, bcrypt password hashing, secure session cookies, HTTPS enforced via
  `.htaccess`, standard security headers (`X-Frame-Options`, `X-Content-Type-Options`, etc.)
- Per-IP throttling on admin logins and on comment submissions; generated (never
  caller-supplied) upload filenames with PHP disabled in `uploads/`
- Brand theme matching frenikadevon.com
- Mobile-responsive front-end and admin panel

## Deployment

### 1. Upload files
Upload all files to your IONOS public_html (or subdirectory).

### 2. Create database
In IONOS control panel, go to MySQL and create a new database. Note the host, name, user, and password.

### 3. Create config.php
Copy the template and fill in your values — this file is gitignored and must never be committed:

```bash
cp config.sample.php config.php
```

```php
define('DB_HOST',  'localhost');
define('DB_NAME',  'your_db');
define('DB_USER',  'your_user');
define('DB_PASS',  'your_password');
define('SITE_URL', 'https://yourdomain.com');
define('SITE_NAME', 'My Blog');
define('SECRET_KEY', 'some-long-random-string');

// Optional — leave MAILERLITE_API_KEY blank to disable the newsletter feature entirely.
define('MAILERLITE_API_KEY', '');
// Which of the Project Tracker registry's MailerLite groups posts may offer
// (landing_group_key values); ids and names come from the registry feed.
define('MAILERLITE_GROUP_KEYS', ['newsletter']);
define('REGISTRY_FEED_URL', 'https://projects.frenikadevon.com/api/registry-feed.php');
define('REGISTRY_FEED_TOKEN', '');   // = REGISTRY_FEED_TOKENS['blog'] in the tracker
```

### 4. Run installer
Visit `https://yourdomain.com/install.php` and fill in the form.
**Delete or restrict install.php after setup** (`.htaccess` already limits it to localhost).

### 5. Log in
Go to `https://yourdomain.com/admin/` and log in with the password you set.

### 6. Submit sitemap to search engines
- Google Search Console: submit `https://yourdomain.com/sitemap.xml`
- Bing Webmaster Tools: same sitemap URL

## Upgrading an existing install

If you already ran `install.php` on an **older** version, upload the new files and then visit
`https://yourdomain.com/admin/migrate.php` (while logged in). It's idempotent — safe to run
every time you deploy — and adds each newer feature's schema piece if missing: `featured`,
`views`, `likes`, the `FULLTEXT` search index, the `scheduled` post status, the `comments`
table, the per-post `comments_open` toggle, `show_in_nav` on categories, the newsletter
columns, `thumbnail_image`, the `post_related` table, the `puzzles` table, and the
`idx_ip_created` index behind comment rate limiting. Fresh installs created by
`install.php` already include everything, so this step is only for upgrades. Any feature whose
schema piece hasn't been migrated in yet simply doesn't render, rather than erroring.

## Importing posts

Open the editor (**New Post**), click **Import Post**, then upload a `.json` file or paste JSON
and click **Import**. The form is filled in for you to review; nothing is saved until you click
**Save Post**. The exact JSON format is documented in [`BLOG_IMPORT.md`](BLOG_IMPORT.md) — give
that file to your AI agent so it produces importable posts.

## URL Structure

| URL | Description |
|-----|-------------|
| `/` | Homepage (post list, featured posts) |
| `/my-post-slug` | Single post |
| `/category/general` | Category archive |
| `/tag/php` | Tag archive |
| `/search?q=term` | Search results |
| `/feed`, `/feed.xml` | RSS feed |
| `/sitemap.xml` | XML sitemap |
| `/robots.txt` | Dynamic robots file |
| `/admin/` | Admin dashboard |

## Requirements

- PHP 8.0+ with PDO, pdo_mysql, fileinfo, mbstring, cURL (cURL only needed if the MailerLite
  newsletter integration is enabled)
- MySQL 5.7+ or MariaDB 10.3+
- Apache with mod_rewrite enabled (standard on IONOS shared hosting)
