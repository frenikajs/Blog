# About: Frenika Devon Blog

**What it is:** a self-contained, dependency-free blog CMS in plain PHP 8.0+ and MySQL,
purpose-built to run on shared hosting (IONOS/cPanel) with Apache + `mod_rewrite`. It powers
the blog at `blog.frenikadevon.com`. There is no framework, no Composer, no npm, and no build
step — every file except the TinyMCE editor (loaded from a CDN) is first-party code you can
read top to bottom.

**Objective:** give one person (the site owner) a fast, low-maintenance way to publish
SEO-optimised blog posts — including AI-drafted ones — without needing a hosting stack heavier
than "PHP + MySQL," and without depending on any other of the owner's applications to function.

---

## 1. What it does (current features)

### Content & publishing
- Posts with categories, tags, drafts, and scheduled publishing (a post with a future
  `publish_at` auto-flips from `scheduled` to `published` the next time any public page loads —
  see [§3 Automation](#3-automation--things-that-run-without-you)).
- Featured posts highlighted on the homepage.
- A **separate thumbnail image** for listing/archive cards vs. the post's hero/featured image.
- **Live preview**: the editor can render the current, unsaved form inside the real public
  theme (`admin/preview.php`) so the author sees exactly how a post will look before saving.
- **Related posts**: the admin manually links posts to each other; linked posts render as mini
  cards in the sidebar of the post they're linked from.
- Category visibility toggle (`show_in_nav`) — choose which categories appear in the top nav
  without hiding them from search/archives.

### Reader engagement
- **View counter** — increments once per browser session per post.
- **Like button** — AJAX toggle (`like.php`), once per session, un-likable by clicking again.
- **Threaded, moderated comments** — nested replies, a hidden honeypot field, a pattern-based
  threat screen (`detect_comment_threat()`) that rejects anything that looks like HTML/JS/SQL
  injection *before* it's written to the database, and a `pending → approved/spam` moderation
  queue in `/admin/comments.php`. Optional email alert to the site owner on new submissions.
- **Per-post newsletter signup box** — see [§4 External API calls](#4-external-api-calls--ai-connectors).

### SEO & discovery
- Per-post meta title/description, canonical URL, Open Graph + Twitter Card tags.
- Schema.org JSON-LD: `BlogPosting` (per post), `WebSite` with a `SearchAction` (site-wide
  search box eligibility), `Organization` with `sameAs` social links, `BreadcrumbList`.
- Auto-generated `/sitemap.xml` (posts + categories + tags + image metadata) and `/feed`
  (RSS 2.0, full content via `content:encoded`).
- Dynamic `/robots.txt` — always reflects the configured `SITE_URL`, so it's correct in every
  environment without manual editing.
- Full-text search (MySQL `FULLTEXT` boolean-mode with relevance ranking; falls back to `LIKE`
  automatically on an un-migrated database).

### Admin
- Dashboard with post/draft/category/tag/view counts and a pending-comments badge.
- Posts, Categories, Tags, Media library, Comments moderation, Settings (site info, social
  profile URLs, Google Analytics ID, comment-notification email, OG image, publisher logo,
  password change).
- **Import Post** — paste or upload a JSON file to pre-fill the new-post form (see
  [§2 JSON specifications](#2-json-specifications)). Nothing is ever saved by the importer
  itself; a human still reviews and clicks **Save Post**.
- One-click, idempotent database migration (`admin/migrate.php`) so upgrading between versions
  never requires manual SQL.

### Security posture
- All data access goes through PDO prepared statements with emulation off — SQL injection is
  structurally prevented, not just filtered.
- All dynamic output is HTML-escaped (`h()`); the one deliberate exception is a post's own body
  content, which is trusted admin-authored HTML from the editor.
- CSRF tokens on every state-changing form/endpoint; a single named session cookie
  (`blog_session`, HttpOnly, SameSite=Lax, Secure when served over HTTPS).
- bcrypt password hashing (cost 12) for the single admin account.
- `.htaccess` forces HTTPS, sends standard hardening headers (`X-Frame-Options`,
  `X-Content-Type-Options`, `Referrer-Policy`, `Permissions-Policy`), blocks directory listing,
  and denies direct HTTP access to `config.php`/`install.php` (the latter is further restricted
  to localhost only).
- `config.php` (live DB credentials, `SECRET_KEY`) is gitignored; `config.sample.php` is the
  checked-in template new environments copy from.

### Graceful degradation
Every feature added after the original launch (`featured`, `views`, `likes`, `comments`,
`comments_open`, `scheduled` status, the `FULLTEXT` index, newsletter columns,
`thumbnail_image`, `post_related`) is wrapped in existence checks or try/catch around the
schema it depends on. An un-migrated database doesn't error — the feature just doesn't render
until `/admin/migrate.php` is run. This is the app's core design principle; see `CLAUDE.md` for
the three-part contract new schema-dependent features must follow.

---

## 2. JSON specifications

### 2.1 Post Import JSON (the primary one — see [`BLOG_IMPORT.md`](BLOG_IMPORT.md) for the full spec)
A single JSON object pasted or uploaded into the admin editor's **Import Post** modal
(`admin/edit-post.php`, pure client-side JS — no server round-trip, nothing is persisted until
the human clicks Save). Fields:

```json
{
  "title": "string, required",
  "slug": "string, optional — auto-generated from title if omitted",
  "content": "string (HTML), the post body — no <h1>, no <script>/<style>/<iframe>",
  "excerpt": "string, optional — auto-generated from content if omitted",
  "status": "draft | published | scheduled",
  "publish_at": "YYYY-MM-DD HH:MM, America/Chicago — required if status=scheduled",
  "featured": "boolean",
  "categories": ["string", "…"],
  "tags": ["string", "…"],
  "featured_image": "absolute https:// URL",
  "thumbnail_image": "absolute https:// URL, optional — falls back to featured_image",
  "meta_title": "string, ≤60 chars recommended",
  "meta_description": "string, ≤160 chars recommended"
}
```
This is the spec an AI content-generation workflow (this project's own or an external one)
should target if it wants to hand a finished draft to this blog. See
[§4](#4-external-api-calls--ai-connectors) for how that hand-off actually works.

### 2.2 `like.php` — Like toggle response
`POST like.php` with `post_id` + `csrf_token` (form-encoded) returns:
```json
{ "ok": true, "liked": true, "likes": 42 }
```
`ok: false` with an `"error"` string on validation failure, missing CSRF, or an un-migrated
`likes` column.

### 2.3 `site.webmanifest` — PWA manifest
Standard [Web App Manifest](https://developer.mozilla.org/en-US/docs/Web/Manifest) served at
`/site.webmanifest`, declaring the site name, theme color, and the SVG favicon as an
any-size, any-purpose icon. Used by mobile browsers for "Add to Home Screen."

### 2.4 Structured data (JSON-LD, emitted in `<head>`, not an input format)
`includes/seo.php` renders four schema.org JSON-LD blocks depending on the page:
`BlogPosting` (single posts), `WebSite` + `SearchAction` and `Organization` (homepage only),
and `BreadcrumbList` (wherever breadcrumbs are shown). These are *output only* — consumed by
search engines, never read back by the app.

---

## 3. Automation — things that run without you

Nothing in this app runs on a cron job or a background worker; every "automated" behavior is
triggered lazily by the next matching HTTP request:

| Automation | Trigger | Where |
|---|---|---|
| Scheduled post publishing | Any public page load (once per request) | `publish_due_posts()` in `includes/functions.php`, called at the top of `index.php`, `post.php`, `search.php`, `feed.php`, `sitemap.xml.php` |
| View counter | A visitor opens a post (once per session) | `increment_post_views()` |
| Like counter | A visitor clicks Like (once per session, toggleable) | `toggle_post_like()` via `like.php` |
| Comment moderation email | A visitor submits a comment/reply that passes validation | `send_comment_notification()` in `includes/comments.php`, uses PHP's built-in `mail()` — no-op silently if no notification address is configured or mail fails |
| Newsletter subscription | A visitor submits the per-post signup box | `mailerlite_subscribe()` in `includes/newsletter.php` — see §4 |
| Cache-busting for CSS/JS | Every page load | `asset_url()` appends `?v=<filemtime>` so browser caching (`.htaccess`, 1 month–1 year) never serves stale assets after a deploy |
| Database schema upgrade | Admin visits `/admin/migrate.php` | Manual trigger, but idempotent — safe to click on every deploy |

There is no queueing, retry logic, or scheduled task runner anywhere in the codebase. If a
MailerLite call or a `mail()` call fails, it fails silently from the visitor's perspective (a
friendly error message is shown) and is not retried automatically.

---

## 4. External API calls & AI connectors

This is a deliberately small surface — the app makes **one** outbound third-party API call and
loads **two** third-party scripts:

| Integration | Direction | When | Purpose |
|---|---|---|---|
| **MailerLite API** (`connect.mailerlite.com/api/subscribers`) | Outbound, server-side (cURL, `includes/newsletter.php`) | A visitor submits a post's newsletter box | Adds/upserts the email into a configured MailerLite group. Requires `MAILERLITE_API_KEY` + `MAILERLITE_GROUPS` in `config.php`; the whole feature is invisible/disabled if unset. |
| **Google Analytics (gtag.js)** | Outbound, client-side script tag (`themes/default/footer.php`) | Every public page load, only if a `G-XXXXXXXXXX` ID is set in Settings | Standard GA4 pageview/event tracking. |
| **TinyMCE** (`cdn.jsdelivr.net`) | Outbound, client-side script/CSS (`admin/edit-post.php`) | Admin editor only | Rich-text editing widget. Not a data API — no content is sent to jsdelivr beyond the standard CDN file request. |

**There is no AI/LLM API integration built into the application itself** — no OpenAI,
Anthropic, or other LLM API calls exist anywhere in this codebase. The one AI-adjacent
capability is the **Import Post** feature described in §2.1: [`BLOG_IMPORT.md`](BLOG_IMPORT.md)
is a prompt/spec document meant to be handed to an AI agent (Claude, ChatGPT, or any other) in
a *separate* conversation. That agent produces a JSON object; a human copies or downloads it,
pastes/uploads it into the Import Post modal, and reviews the pre-filled form before saving.
The import itself is 100% client-side JavaScript running in the browser — it never calls out to
any AI service, and nothing is written to the database until the human clicks **Save Post**.

---

## 5. Relationship to your other applications

**This blog does not read or write any other application's data, and no other application
reads or writes its data.** It has its own dedicated MySQL database (on the IONOS account
configured in `config.php`), reachable only by this codebase, and no shared filesystem,
webhook, or API bridge to your other tools exists today.

Concretely, for the other systems referenced in your Simply Creative Parties skills
(the Priorities app, the Content Generator app, the Project Tracker app, the landing-page
admin):
- None of them currently push content into this blog, and this blog doesn't push anything into
  them.
- The only conceptual link is the **Import Post JSON format** (§2.1): any workflow that can
  produce a JSON object matching that schema — including content drafted for one of your other
  apps — could in principle be *manually* pasted into this blog's importer. That's a
  copy/paste hand-off a human does, not an automated integration.
- If you want a tighter connection later (e.g., a mystery-game or puzzle launch automatically
  drafting a companion blog post), that would be new work — nothing here currently watches or
  syncs with those other apps' data.

---

## 6. Data model (reference)

| Table | Purpose |
|---|---|
| `posts` | The core content table — title, slug, content, excerpt, status (`draft`/`published`/`scheduled`), `featured`, `views`, `likes`, `comments_open`, newsletter fields, `featured_image`/`thumbnail_image`, SEO `meta_*`, timestamps. `FULLTEXT` index on title/content/excerpt. |
| `categories` | Name, slug, description, `show_in_nav`. |
| `tags` | Name, slug. |
| `post_categories`, `post_tags` | Many-to-many join tables. |
| `post_related` | Admin-curated post → related-post links. |
| `comments` | Self-referential via `parent_id` for threading; `status` = `pending`/`approved`/`spam`. |
| `media` | Upload library metadata. |
| `settings` | Generic key/value store (site name, description, social URLs, GA ID, OG image, etc.) plus the single `admin_password` bcrypt hash. |
| `admin_user` | Display name for the single admin account (no multi-user support). |

---

## 7. Deployment & environment

- **Runtime:** PHP 8.0+, MySQL 5.7+/MariaDB 10.3+, Apache + `mod_rewrite`. Hosted on IONOS.
- **Local dev:** `php -S 127.0.0.1:8765` (note: the built-in server doesn't read `.htaccess`,
  so clean URLs need either a router script or hitting controllers directly, e.g.
  `/post.php?slug=…`).
- **Config:** `config.php` (gitignored) holds DB credentials, `SITE_URL`, `SECRET_KEY`,
  MailerLite credentials, and timezone. `config.sample.php` is the checked-in template.
- **Provisioning:** `/install.php` (localhost-restricted via `.htaccess`) creates the schema;
  `/admin/migrate.php` upgrades an existing install.

---

## 8. Open items (as of this writing)

- `SECRET_KEY` is defined in `config.php` but not referenced anywhere in the codebase — CSRF
  and sessions derive their own entropy via `random_bytes()`. Either wire it into something or
  drop it to avoid implying a protection that doesn't exist.
- `install.php` must stay deleted or IP-restricted on the live host once setup is done
  (`.htaccess` already restricts it to localhost, but that's a safety net, not a substitute for
  removing it in production if not needed).
- The app supports exactly one admin account (`admin_user` row `id = 1`) — there's no
  multi-user or role system.
