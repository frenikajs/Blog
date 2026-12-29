# About: Frenika Devon Blog

**Live site:** <https://blog.frenikadevon.com>

**Last verified:** 2026-10-17. The integration contract (owns, inputs, outputs, dependencies, vocabulary, constraints, quirks) is in §10.

**What it is:** a self-contained, dependency-free blog CMS in plain PHP 8.0+ and MySQL,
purpose-built to run on shared hosting (IONOS/cPanel) with Apache + `mod_rewrite`. There is no
framework, no Composer, no npm, and no build step — every file except the TinyMCE editor
(loaded from a CDN) is first-party code you can read top to bottom.

**What it's for:** it's the publishing home for Frenika Devon — regular posts about the
**mystery party games**, **printable elimination puzzles**, and everything else the brand
offers, plus a weekly **Puzzle of the Week** in the homepage sidebar and MailerLite mailing-list
capture both site-wide and per post. It wears the shared **Frenika Devon brand system**, and it
feeds chosen posts as "From the blog" cards to the other Frenika Devon homepages. The technical objective is unchanged: give one person a
fast, low-maintenance way to publish SEO-optimised posts — including AI-drafted ones — without
a hosting stack heavier than "PHP + MySQL," and without depending on any other of the owner's
applications to function.

---

## 1. What it does (current features)

### Content & publishing
- Posts with categories, tags, drafts, and scheduled publishing (a post with a future
  `publish_at` auto-flips from `scheduled` to `published` the next time any public page loads —
  see [§4 Automation](#4-automation--things-that-run-without-you)).
- Featured posts highlighted on the homepage.
- **One cover image, every size cut automatically.** On Save, the post's Featured image is saved
  in each size the pages draw (`includes/image-sizes.php`, `IMAGE_VARIANTS`) as files beside the
  original (`…/abc-card.jpg`):

  | Size | Dimensions | Used for | Cut from |
  |---|---|---|---|
  | `card` | 1200×675 (16:9) | Post list on the blog homepage | listing image |
  | `featured` | 1200×750 (16:10) | Featured cards + "From the blog" cards on the family homepages | listing image |
  | `share` | 1200×630 (1.91:1) | `og:image` / Twitter Card link previews | Featured image |
  | `thumb` | 300×300 | Related-post thumbnails | listing image |
  | `large` | 1600 wide, uncropped | The image at the top of the post | Featured image |

  Crops are centred side to side and 25% down (`IMAGE_VARIANT_FOCUS_Y`) so poster titles
  survive. **No database change:** `image_variant($path, $key)` returns the size if its file
  exists and the original otherwise, so old posts, remote (imported) images and a host without
  GD keep working.
- **Per-size control in the editor.** The **Image sizes** box lists every cut, what it's used
  for and which image it comes from. **Replace this crop** uploads a hand-made version (marked
  by a `…-<size>.custom` sidecar so "Remake all sizes" leaves it alone); **Reset to automatic**
  deletes the mark and re-cuts. Both post to `admin/image-variant.php`, which resolves the
  source image from the *saved* post server-side — never from the browser.
- **Media → Image Sizes** (`admin/image-sizes.php`) backfills the sizes for existing posts;
  deleting an image in the Media library deletes its sizes too.
- **The separate Thumbnail box is retired** (2026-09-25). Listing cards now use the Featured
  image (a stored `thumbnail_image` only when a post has no featured image). An old post's local
  thumbnail is adopted as the hand-made crop of the three listing sizes on Save or by Media →
  Image Sizes, so its cards look unchanged. Imports that send `thumbnail_image` still work.
- **Show on homepages** — a toggle + checklist in the editor chooses which Frenika Devon
  homepages (`frenikadevon.com`, `hello.`, `experiences.`, `support.`) show the post as a
  "From the blog" card, served by `/homepage-feed.php` (see §2.1 and §6).
- **Live preview**: the editor can render the current, unsaved form inside the real public
  theme (`admin/preview.php`) so the author sees exactly how a post will look before saving.
- **Related posts**: the admin manually links posts to each other; linked posts render as mini
  cards in the sidebar of the post they're linked from.
- Category visibility toggle (`show_in_nav`) — choose which categories appear in the top nav
  without hiding them from search/archives.

### Puzzle of the Week (homepage sidebar)
- A rotating pair of images in the homepage sidebar: **this week's puzzle**, and underneath it
  **last week's answer**.
- Each puzzle row (`puzzles` table) holds a title, an optional caption, a puzzle image, an
  optional answer image, and a `publish_at` **date**. Managed at `/admin/puzzles.php`
  (add / inline-edit / delete, with images uploaded through the same hardened upload path as
  everything else — replacing an image deletes the old file rather than orphaning it).
- **Rollover is automatic and needs no cron**, exactly like scheduled posts:
  `puzzle_of_the_week()` returns the newest puzzle whose date has arrived as `current`, and the
  most recent *earlier* puzzle that actually has an answer image as `previous`. So you can
  upload this week's puzzle **and** its answer together — the answer stays hidden until next
  week's puzzle takes over, and a gap week (a puzzle posted with no answer) doesn't blank the
  answer card, it keeps showing the last answer there was.
- The admin table labels each row **★ This week / Answer showing / Scheduled / Archived** so
  the queue is readable at a glance.

### Look & feel
- The front end is on the **Frenika Devon brand system** (2026-09-25).
  `themes/default/brand.css` is a copy written by the `frenikadevon` repo's
  `php tools/sync-brand.php` — never edit it here. `style.css` lays the blog out on the brand
  tokens (`--paper`, `--ink`, `--berry`, `--marigold`, …); fonts are Fraunces / Mulish / Caveat.
- Brand header (rainbow-arch mark + "Frenika Devon *Blog*", nav with a **Join the List** button,
  ☰ menu under 980px; no topbar announcement bar) and the plum brand footer with a Privacy
  Policy link.
- Every page renders at 375px with no sideways scroll; links open in the same tab.

### Reader engagement
- **View counter** — increments once per browser session per post.
- **Like button** — AJAX toggle (`like.php`), once per session, un-likable by clicking again.
- **Threaded, moderated comments** — nested replies, a hidden honeypot field, a pattern-based
  threat screen (`detect_comment_threat()`) that rejects anything that looks like HTML/JS/SQL
  injection *before* it's written to the database, a **per-IP rate limit**, and a
  `pending → approved/spam` moderation queue in `/admin/comments.php`. Optional email alert to
  the site owner on new submissions.
- **Two mailing-list signup boxes**, both powered by MailerLite (see
  [§5 External API calls](#5-external-api-calls--ai-connectors)):
  - a **per-post box**, enabled and worded per post in the editor, pointing at whichever
    configured group suits that post (e.g. Mystery Game Updates);
  - a **site-wide box in the homepage sidebar**, sitting under the Puzzle of the Week, whose
    group, heading and blurb are set in **Settings** (`newsletter_site_group_id`,
    `newsletter_site_title`, `newsletter_site_description`). It defaults to the copy
    *"Never Miss a Puzzle."* It is deliberately kept **off** post pages, which have their own.
  - Both post to the same `subscribe.php` endpoint, which branches on `post_id`
    (`0` = the site-wide box).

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
- Posts, Categories, Tags, **Puzzles**, Media library (+ **Image Sizes** backfill), Comments moderation, Settings (site
  info, social profile URLs, Google Analytics ID, comment-notification email, homepage
  mailing-list group + copy, OG image, publisher logo, password change).
- **Import Post** — paste or upload a JSON file to pre-fill the new-post form (see
  [§3 JSON specifications](#3-json-specifications--templates)). Nothing is ever saved by the
  importer itself; a human still reviews and clicks **Save Post**.
- One-click, idempotent database migration (`admin/migrate.php`) so upgrading between versions
  never requires manual SQL.

### Security posture
- All data access goes through PDO prepared statements with emulation off — SQL injection is
  structurally prevented, not just filtered.
- All dynamic output is HTML-escaped (`h()`); the one deliberate exception is a post's own body
  content, which is trusted admin-authored HTML from the editor.
- CSRF tokens on every state-changing form/endpoint; a single named session cookie
  (`blog_session`, HttpOnly, SameSite=Lax, `Secure` derived from `is_https()` so it's still set
  correctly behind a TLS-terminating proxy).
- bcrypt password hashing (cost 12) for the single admin account. **Changing the password
  requires the current password** and regenerates the session id, so a borrowed session can't
  be turned into permanent account takeover.
- **Admin login is throttled per IP** — `LOGIN_MAX_ATTEMPTS` (5) failures lock that IP out for
  `LOGIN_LOCKOUT_SECONDS` (900s). State lives in the existing `settings` store keyed by a hash
  of `REMOTE_ADDR`; `X-Forwarded-For` is deliberately ignored because it is attacker-controlled.
- **Comment submission is rate-limited per IP** — `COMMENT_MIN_INTERVAL` (30s) between comments
  and `COMMENT_MAX_PER_HOUR` (10) per rolling hour, counted from the `comments` table itself
  (index `idx_ip_created`). Checked *last*, after validation, so fixing a typo doesn't cost an
  attempt — and it **fails open** on any database error: a rate limiter must never be the reason
  a comment can't be left.
- **Uploaded filenames are generated, never echoed** — the extension comes from the *sniffed*
  MIME type and the basename from `random_bytes()`, so a polyglot image/PHP file can't land in
  the web-served tree as `.php`. `uploads/.htaccess` is the second line of defence: PHP engine
  off, script handlers stripped, SVGs sandboxed.
- **Canonical URLs are never built from the `Host` header** — `current_url()` composes
  canonical/`og:url` from `SITE_URL` plus the request path, so a poisoned `Host` can't put an
  attacker's domain into canonical tags or share metadata.
- `install.php` refuses to run once an `admin_password` exists, on top of its `.htaccess`
  localhost restriction.
- `.htaccess` forces HTTPS, sends HSTS and standard hardening headers (`X-Frame-Options`,
  `X-Content-Type-Options`, `Referrer-Policy`, `Permissions-Policy`,
  `Cross-Origin-Opener-Policy`), blocks directory listing, and denies direct HTTP access to
  `config.php`, `install.php`, dotfiles, `*.md`, `*.sql` and `*.log`.
- `config.php` (live DB credentials, `SECRET_KEY`, MailerLite key) is gitignored;
  `config.sample.php` is the checked-in template.

### Graceful degradation
Every feature added after the original launch (`featured`, `views`, `likes`, `comments`,
`comments_open`, `scheduled` status, the `FULLTEXT` index, newsletter columns,
`thumbnail_image`, `post_related`, the `puzzles` table, `idx_ip_created`, the `post_homepages`
table) is wrapped in
existence checks or try/catch around the schema it depends on. An un-migrated database doesn't
error — the feature just doesn't render until `/admin/migrate.php` is run. This is the app's
core design principle; see `CLAUDE.md` for the three-part contract new schema-dependent
features must follow.

---

## 2. HTTP endpoints & API reference

The blog exposes **no authenticated REST API** — there is no token-based API surface and no way
to create content over HTTP without logging into the admin. What it does expose is a small set
of public routes: read-only feeds/documents, and three form endpoints (one of which answers in
JSON). Everything below is served from `https://blog.frenikadevon.com`.

### 2.1 Public read routes

| Route | Method | Returns | Notes |
|---|---|---|---|
| `/` | GET | HTML | Post list. `?page=N` paginates (`POSTS_PER_PAGE`, default 10). The homepage sidebar carries the Puzzle of the Week + site-wide mailing-list box. |
| `/{slug}` | GET | HTML | A single published post. |
| `/category/{slug}` , `/tag/{slug}` | GET | HTML | Archives, paginated the same way. |
| `/search?q=…` | GET | HTML | Full-text search (`FULLTEXT` boolean mode, `LIKE` fallback). |
| `/feed` , `/feed.xml` | GET | `application/rss+xml` | RSS 2.0, full post bodies via `content:encoded`. |
| `/sitemap.xml` | GET | `application/xml` | Posts + categories + tags, with image metadata. |
| `/robots.txt` | GET | `text/plain` | Generated from `SITE_URL`. |
| `/site.webmanifest` | GET | `application/manifest+json` | PWA manifest (see §3.5). |
| `/homepage-feed.php?page=…&limit=…` | GET | `application/json` | Published posts chosen for one Frenika Devon homepage (see below). `noindex`, cached 5 min. |

**`homepage-feed.php`** — `page` must be one of `frenikadevon`, `hello`, `experiences`,
`support` (anything else → `404` with `{"ok":false,"error":"Unknown page. …"}`); `limit` is
clamped to 1–6 (default 3). Only *published* posts are listed, and only the fields a card needs:

```json
{ "ok": true, "page": "frenikadevon", "posts": [
  { "title": "…", "url": "https://blog.frenikadevon.com/slug", "excerpt": "…",
    "image": "https://…/abc-featured.jpg", "date": "2026-09-20 09:00:00",
    "dateLabel": "…", "categories": ["Mystery Games"], "readingMinutes": 4 } ] }
```

`?project=<slug>` instead of `page` lists the published posts linked to that Project Tracker project
(`posts.project_slug`), newest first, with `"project"` in place of `"page"`; none = an empty list.
frenikadevon.com's landing pages use it to show a project's latest post.

`image` is the 16:10 `featured` size. The page keys are what the sites ask for — renaming one
means changing both sides.

All of these publish only what is already public, and none accept parameters that reach SQL
un-prepared.

### 2.2 `POST /like.php` — like toggle (the one JSON endpoint)

Toggles the current session's like on a published post. One visitor counts once; clicking again
un-likes.

**Request** (form-encoded, same-origin — the CSRF token comes from the rendered page):

```
POST /like.php
Content-Type: application/x-www-form-urlencoded

post_id=123&csrf_token=<token from the page>
```

**Success — `200`:**

```json
{ "ok": true, "liked": true, "likes": 42 }
```

**Failure** — the HTTP status carries the reason and the body mirrors it:

```json
{ "ok": false, "error": "Invalid token" }
```

| Status | `error` | Cause |
|---|---|---|
| `405` | `Method not allowed` | Not a POST. |
| `403` | `Invalid token` | Missing or expired CSRF token. |
| `400` | `Missing post` | `post_id` absent or ≤ 0. |
| `404` | `Post not found` | No such post, or it isn't `published`. |
| `200` | *(varies)* | `ok:false` also covers an un-migrated `likes` column. |

### 2.3 `POST /subscribe.php` — mailing-list signup

Serves **both** signup boxes. Post/Redirect/Get: it always answers `302` back to the page the
form came from, with the outcome flashed through the session and rendered at the
`#newsletter-flash` anchor. It never returns JSON.

**Request fields:**

| Field | Required | Notes |
|---|---|---|
| `csrf_token` | yes | From the rendered form. |
| `post_id` | yes | The post's id for a per-post box; **`0`** for the site-wide homepage box. |
| `email` | yes | Validated server-side. |
| `website` | — | **Honeypot.** Must stay empty; a bot that fills it gets a success message and nothing is sent. |

Behaviour: `post_id > 0` resolves the post and uses *that post's* configured group, redirecting
to `post_url() . '#newsletter-flash'`; `post_id = 0` uses the group chosen in Settings and
redirects to `/#newsletter-flash`. If the box isn't enabled, or the group isn't one of the ids
configured in `config.php`, the request is silently redirected without contacting MailerLite.

### 2.4 `POST /comment-submit.php` — comment / reply

Also Post/Redirect/Get, flashing back to `#comment-flash` on the post; on error it flashes the
visitor's input back too, so nothing has to be retyped. Everything lands `pending`.

**Request fields:**

| Field | Required | Notes |
|---|---|---|
| `csrf_token` | yes | From the rendered form. |
| `post_id` | yes | Must be a published post with `comments_open = 1`. |
| `parent_id` | no | For a threaded reply — must be an **approved** comment on the same post. |
| `author_name` | no | ≤ `COMMENT_NAME_MAX` (50) characters. |
| `comment` | yes | ≤ `COMMENT_BODY_MAX` (250) characters. |
| `website` | — | **Honeypot**, must stay empty. |

Validation order (each step redirects with a message): CSRF → honeypot → non-empty body →
length limits → valid reply target → threat screen (`detect_comment_threat()` rejects HTML/JS/
SQL signatures before insert) → **per-IP rate limit**, checked last so a corrected resubmission
isn't charged for the retry.

### 2.5 Admin routes

`/admin/*` all require a login (`require_login()`), are `noindex`, and are CSRF-protected:
`index.php` (dashboard), `posts.php` / `edit-post.php` / `preview.php`, `categories.php`,
`tags.php`, **`puzzles.php`**, `media.php`, `image-sizes.php` (backfill), `image-variant.php`
(JSON replace/reset of one crop, called by the editor), `comments.php`, `settings.php`, `migrate.php`,
`login.php` / `logout.php`. None of them expose a machine API.

### 2.6 `/project-api.php` — the Project Tracker's way in (server-to-server)

Requires `X-Api-Token` = `PROJECT_API_TOKEN` (config.php; 32+ chars, blank = API off). Every
request names a `project_slug`; calls about an existing post also name its `post_id`, and are
refused unless that post is linked to that project.

| Call | Does |
|---|---|
| `POST {"action":"create","project_slug","publish_at":"YYYY-MM-DD HH:MM","post":{…§3.1…}}` | Creates the post, linked to the project — **scheduled** (or **draft** if the time has already passed). If a post already exists at the JSON's slug it is left untouched (`"existing":true`) and only linked if it had no project. |
| `POST {"action":"update","project_slug","post_id","publish_at"?,"image":{"data":"<base64>"}?}` | Moves the publish time **only while the post is still scheduled**; stores the image (JPG/PNG/WEBP, ≤ 12 MB, random filename, sniffed type) as the featured image and cuts every size. |
| `GET ?project_slug=&post_id=` | The post's state. |

Replies are `{"ok":true,"post":{id,title,slug,status,publishAt,url,editUrl,hasImage}}`; a post that
was deleted or unlinked answers 404 with `"gone":true`.

---

## 3. JSON specifications & templates

### 3.1 Post Import JSON — the primary integration format

The one supported way to hand a finished post to this blog from outside. A single JSON object
pasted or uploaded into the admin editor's **Import Post** modal (`admin/edit-post.php` → *New
Post* → *Import Post*). It is pure client-side JavaScript: no server round-trip, nothing is
persisted until the human reviews the pre-filled form and clicks **Save Post**. The full spec,
including the HTML rules for `content`, is in [`BLOG_IMPORT.md`](BLOG_IMPORT.md) — that file is
the document to hand to an AI agent that's drafting a post.

**Template — every supported field:**

```json
{
  "title": "string, required",
  "slug": "string, optional — lowercase-hyphenated; auto-generated from title if omitted",
  "content": "string (HTML) — post body; no <h1>, no <script>/<style>/<iframe>",
  "excerpt": "string, optional — auto-generated from content if omitted",
  "status": "draft | published | scheduled",
  "publish_at": "YYYY-MM-DD HH:MM, America/Chicago — required if status=scheduled",
  "featured": false,
  "categories": ["string", "…"],
  "tags": ["string", "…"],
  "featured_image": "absolute https:// URL",
  "thumbnail_image": "absolute https:// URL, optional, legacy — cards now use featured_image",
  "meta_title": "string, ≤60 chars recommended",
  "meta_description": "string, ≤160 chars recommended"
}
```

**Worked example — a mystery-game launch post:**

```json
{
  "title": "Inside the Case: How Our Newest Murder Mystery Came Together",
  "slug": "inside-the-case-newest-murder-mystery",
  "content": "<p>Every mystery starts with one question: who had the most to lose?</p><h2>Building the suspects</h2><p>Six characters, six motives, and exactly one liar…</p><ul><li>Printable character cards</li><li>Host handbook</li><li>Evidence props</li></ul><blockquote>The best clue is the one nobody notices until the reveal.</blockquote>",
  "excerpt": "A behind-the-scenes look at how a Frenika Devon murder mystery is built, from suspects to the final reveal.",
  "status": "scheduled",
  "publish_at": "2026-10-05 09:00",
  "featured": true,
  "categories": ["Mystery Games", "Behind the Brand"],
  "tags": ["murder mystery", "party games", "printable"],
  "featured_image": "https://blog.frenikadevon.com/uploads/mystery-hero.jpg",
  "thumbnail_image": "https://blog.frenikadevon.com/uploads/mystery-card.jpg",
  "meta_title": "Inside the Case: Building a Murder Mystery | Frenika Devon",
  "meta_description": "How a Frenika Devon murder mystery party game is built — suspects, motives, props, and the reveal."
}
```

**Minimal example** — imports as a draft with an auto slug and excerpt:

```json
{
  "title": "Five Puzzle Warm-Ups Before Your Mystery Night",
  "content": "<p>Get everyone's deduction muscles working before the first clue drops…</p><h2>1. Two truths and a lie</h2><p>…</p>",
  "categories": ["Puzzles"],
  "tags": ["party tips"]
}
```

**Instructions for whoever — or whatever — generates the JSON:**

1. Output **one** JSON object: not an array, not several. One file = one post.
2. Valid UTF-8 JSON — double-quoted keys and strings, no trailing commas, no comments, and no
   markdown fences or commentary around it.
3. `title` is the **only** required field; everything else is optional but recommended.
4. `content` is HTML fragments only. Start headings at `<h2>` (the `title` is the page's H1),
   use absolute `https://` URLs for images and links, escape the HTML's double quotes as `\"`
   inside the JSON string, and never include `<script>`, `<style>`, `<iframe>` or inline event
   handlers.
5. Categories and tags are matched by name (case-insensitive) and **created if new** — but only
   at Save time, never at import time.
6. A future `publish_at` on a `published` post is auto-converted to `scheduled`, so either form
   works for a future post.
7. The importer never touches the newsletter box, the comments toggle, or related-post links —
   set those by hand during review.

### 3.2 `like.php` response

See [§2.2](#22-post-likephp--like-toggle-the-one-json-endpoint):

```json
{ "ok": true, "liked": true, "likes": 42 }
```

### 3.3 Settings keys (key/value store, not a file format)

These live in the `settings` table and are edited under **Settings**. Listed here because they
are what an operator most often needs to look up:

| Key | Purpose |
|---|---|
| `site_name`, `site_description`, `site_author` | Header, RSS, and SEO defaults. |
| `twitter_handle`, plus the social profile URL keys | `Organization` `sameAs` links and Twitter Card attribution. |
| `google_analytics` | GA4 measurement id — GA is injected only when this matches `G-XXXXXXXXXX`. |
| `comment_notify_email` | Where new-comment alerts go. Blank disables the mail entirely. |
| `newsletter_site_group_id` | MailerLite group for the **homepage sidebar** box. Blank = box hidden. Only ids of the groups in `MAILERLITE_GROUP_KEYS` (resolved through the registry) are accepted. |
| `newsletter_site_title` | Heading for that box. Blank → *"Never Miss a Puzzle"*. |
| `newsletter_site_description` | Blurb under the heading. Blank → *"Get the new puzzle and the latest posts straight to your inbox."* |
| `default_og_image`, publisher logo | Social/share fallbacks and `Organization.logo`. |
| `admin_password` | The bcrypt hash, stored in the row's dedicated `password_hash` column. |
| *(login throttle keys)* | Per-IP failure counters keyed by a hash of `REMOTE_ADDR`. Written and cleared automatically. |

### 3.4 Structured data (JSON-LD — output only, never read back)

`includes/seo.php` renders four schema.org blocks depending on the page: `BlogPosting` (single
posts), `WebSite` + `SearchAction` and `Organization` (homepage only), and `BreadcrumbList`
(wherever breadcrumbs are shown). These are consumed by search engines; the app never parses
them back.

### 3.5 `site.webmanifest` — PWA manifest

Standard [Web App Manifest](https://developer.mozilla.org/en-US/docs/Web/Manifest) served at
`/site.webmanifest`, declaring the site name, theme color, and the SVG favicon as an any-size,
any-purpose icon. Used by mobile browsers for "Add to Home Screen."

---

## 4. Automation — things that run without you

Nothing in this app runs on a cron job or a background worker; every "automated" behavior is
triggered lazily by the next matching HTTP request:

| Automation | Trigger | Where |
|---|---|---|
| Scheduled post publishing | Any public page load (once per request) | `publish_due_posts()` in `includes/functions.php`, called at the top of `index.php`, `post.php`, `search.php`, `feed.php`, `sitemap.xml.php` |
| **Puzzle of the Week rollover** | Any homepage load | `puzzle_of_the_week()` in `includes/puzzles.php` — the newest due puzzle becomes current, and the previous puzzle's answer image surfaces underneath it. No cron, no publish step. |
| View counter | A visitor opens a post (once per session) | `increment_post_views()` |
| Like counter | A visitor clicks Like (once per session, toggleable) | `toggle_post_like()` via `like.php` |
| Comment moderation email | A visitor submits a comment/reply that passes validation | `send_comment_notification()` in `includes/comments.php`, uses PHP's built-in `mail()` — no-ops silently if no notification address is configured or mail fails |
| Comment rate limiting | Every comment submission | `comment_rate_limit_message()` — 30s minimum gap, 10 per rolling hour, per `REMOTE_ADDR`; fails open on a DB error |
| Login throttling | Every failed admin login | `includes/auth.php` — 5 failures lock the IP for 15 minutes; a successful login clears the counter |
| Newsletter subscription | A visitor submits either signup box | `mailerlite_subscribe()` in `includes/newsletter.php` — see §5 |
| Image sizes | Admin saves a post (or runs Media → Image Sizes) | `ensure_image_variants()` / `image_adopt_thumbnail()` in `includes/image-sizes.php`; skips hand-replaced (`.custom`) sizes |
| Homepage "From the blog" cards | A Frenika Devon site renders its homepage | Each site's `blog-cards.php` fetches `/homepage-feed.php` and caches it 10 minutes |
| Cache-busting for CSS/JS | Every page load | `asset_url()` appends `?v=<filemtime>` so browser caching (`.htaccess`, 1 month–1 year) never serves stale assets after a deploy |
| Database schema upgrade | Admin visits `/admin/migrate.php` | Manual trigger, but idempotent — safe to click on every deploy |

There is no queueing, retry logic, or scheduled task runner anywhere in the codebase. If a
MailerLite call or a `mail()` call fails, it fails silently from the visitor's perspective (a
friendly error message is shown) and is not retried automatically.

---

## 5. External API calls & AI connectors

This is a deliberately small surface — the app makes **one** outbound third-party API call and
loads **two** third-party scripts:

| Integration | Direction | When | Purpose |
|---|---|---|---|
| **MailerLite API** (`POST https://connect.mailerlite.com/api/subscribers`) | Outbound, server-side (cURL, `includes/newsletter.php`) | A visitor submits either signup box | Adds/upserts the email into a configured MailerLite group. |
| **Google Analytics (gtag.js)** | Outbound, client-side script tag (`themes/default/footer.php`) | Every public page load, only if a `G-XXXXXXXXXX` ID is set in Settings | Standard GA4 pageview/event tracking. |
| **TinyMCE** (`cdn.jsdelivr.net`) | Outbound, client-side script/CSS (`admin/edit-post.php`) | Admin editor only | Rich-text editing widget. Not a data API — no content is sent beyond the standard CDN file request. |

### MailerLite call shape

Sent with `Authorization: Bearer <MAILERLITE_API_KEY>`, `Content-Type: application/json`, and a
15-second timeout:

```json
{
  "email": "reader@example.com",
  "groups": ["123456789"]
}
```

Response handling — `mailerlite_subscribe()` returns `[bool $ok, string $message]` and never
throws: `200`/`201` → success; `422` → "that email could not be subscribed"; anything else,
including a cURL/transport failure or a missing `curl` extension → a generic "try again later".
The whole feature is invisible unless `MAILERLITE_API_KEY` is set **and** at least one key in
`MAILERLITE_GROUP_KEYS` resolves to a group in the Project Tracker registry, and a group id
submitted by a form is honoured only if it is one of those groups — a stale form can never point
signups at an arbitrary group.

### AI

**There is no AI/LLM API integration built into the application itself** — no OpenAI, Anthropic,
or other LLM API calls exist anywhere in this codebase. The one AI-adjacent capability is the
**Import Post** feature (§3.1): [`BLOG_IMPORT.md`](BLOG_IMPORT.md) is a prompt/spec document
meant to be handed to an AI agent (Claude, ChatGPT, or any other) in a *separate* conversation.
That agent produces a JSON object; a human copies or downloads it, pastes or uploads it into the
Import Post modal, and reviews the pre-filled form before saving. The import itself is 100%
client-side JavaScript running in the browser — it never calls out to any AI service, and
nothing is written to the database until the human clicks **Save Post**.

---

## 6. Relationship to your other applications

**This blog does not read or write any other application's data.** It has its own dedicated MySQL
database (on the IONOS account configured in `config.php`), reachable only by this codebase. Three
links exist:
- **Project Tracker (inbound, token API):** importing a puzzle's Project Data bundle into the Project
  Tracker creates that puzzle's "best times to do an elimination puzzle" post here through
  `/project-api.php` (§2.6) — scheduled at 9:00 the day after the Etsy release, with
  `project_slug` set. The Tracker then moves it if the release date slips (while still scheduled)
  and sends the product image's 1600×1000 "Blog featured" size as its featured image when one is
  uploaded. Posts can also be linked to a project by hand in the editor's **Project** box.
- **Homepage feed (outbound, read-only):** frenikadevon.com and its `hello.`, `experiences.` and
  `support.` sites read `/homepage-feed.php` (their `blog-cards.php`, cached 10 min) and draw the
  posts ticked under **Show on homepages** as cards. They can only read already-published posts.
- **Brand CSS (inbound, at dev time):** `themes/default/brand.css` is copied in from the
  `frenikadevon` repo by its `tools/sync-brand.php`. Nothing syncs at runtime.

Concretely, for the other systems referenced in your Simply Creative Experiences skills (the
Priorities app, the Content Generator app, the Project Tracker app, the landing-page admin):
- Only the Project Tracker pushes into this blog (above); this blog doesn't push anything into
  any of them.
- The only conceptual link is the **Import Post JSON format** (§3.1): any workflow that can
  produce a JSON object matching that schema — including copy drafted for a mystery-game or
  puzzle launch in one of your other apps — can be *manually* pasted into this blog's importer.
  That's a copy/paste hand-off a human does, not an automated integration.
- The Puzzle of the Week is likewise fed by hand: puzzle and answer images are uploaded in
  `/admin/puzzles.php` with a go-live date. Nothing syncs them from the puzzle folders.
- Queueing a Puzzle of the Week automatically, or companion posts for mystery games, would be new
  work; only the puzzle skill's `blogPost` is wired up today.

---

## 7. Data model (reference)

| Table | Purpose |
|---|---|
| `posts` | The core content table — title, slug, content, excerpt, status (`draft`/`published`/`scheduled`), `featured`, `views`, `likes`, `comments_open`, `newsletter_*` (enabled / group / title / description), `featured_image`/`thumbnail_image` (thumbnail now legacy), SEO `meta_*`, timestamps. `FULLTEXT` index on title/content/excerpt. |
| `categories` | Name, slug, description, `show_in_nav`. |
| `tags` | Name, slug. |
| `post_categories`, `post_tags` | Many-to-many join tables. |
| `post_related` | Admin-curated post → related-post links. |
| `post_homepages` | `(post_id, page)` — which Frenika Devon homepages show the post. Primary key on both, `idx_page`. |
| `puzzles` | Puzzle of the Week: `title`, `caption`, `puzzle_image`, `answer_image`, `publish_at` (DATE, indexed `idx_publish_at`), timestamps. Standalone — no join tables, ordered by `publish_at`. |
| `comments` | Self-referential via `parent_id` for threading; `status` = `pending`/`approved`/`spam`; `ip_address` with `idx_ip_created` backing the rate limit. |
| `media` | Upload library metadata. (Image sizes are files beside the original, not rows.) |
| `settings` | Generic key/value store (see §3.3) plus the single `admin_password` bcrypt hash in a dedicated `password_hash` column. |
| `admin_user` | Display name for the single admin account (no multi-user support). |

---

## 8. Deployment & environment

- **Runtime:** PHP 8.0+ (with the `curl` extension for MailerLite and GD for image sizes —
  without GD the originals are used), MySQL 5.7+/MariaDB 10.3+,
  Apache + `mod_rewrite`. Hosted on IONOS, served at <https://blog.frenikadevon.com>.
- **Local dev:** `php -S 127.0.0.1:8765` (note: the built-in server doesn't read `.htaccess`,
  so clean URLs need either a router script or hitting controllers directly, e.g.
  `/post.php?slug=…`).
- **Config** — `config.php`, gitignored; copy `config.sample.php` and fill it in:

| Constant | Purpose |
|---|---|
| `DB_HOST` / `DB_NAME` / `DB_USER` / `DB_PASS` / `DB_CHARSET` | PDO connection. |
| `SITE_URL` | Canonical origin, no trailing slash. Every URL the app emits is built from this, never from the `Host` header. |
| `SITE_NAME`, `SITE_DESCRIPTION`, `SITE_TIMEZONE` | Branding and RSS; the timezone (`America/Chicago`) drives how `publish_at` is interpreted. |
| `POSTS_PER_PAGE` | Front-end pagination size. |
| `SECRET_KEY` | Currently unused — see §9. |
| `MAILERLITE_API_KEY` | Bearer token for `connect.mailerlite.com`. Blank disables both signup boxes. |
| `MAILERLITE_GROUP_KEYS` | The registry `landing_group_key`s posts may offer (`newsletter`, `vip_mystery`, `art_club`). Their ids and names come from the registry; only those ids can be subscribed to, and only those appear in the editor/Settings dropdowns. |
| `REGISTRY_FEED_URL` / `REGISTRY_FEED_TOKEN` | The Project Tracker registry feed and this blog's token (`REGISTRY_FEED_TOKENS['blog']` in the tracker). |
| `UPLOADS_DIR` / `UPLOADS_URL` | Upload path and its public URL. |

- **Provisioning:** `/install.php` (localhost-restricted via `.htaccess`, and self-disabling
  once an admin password exists) creates the full schema; `/admin/migrate.php` upgrades an
  existing install idempotently — run it after every deploy that adds a feature.

---

## 9. Open items (as of this writing)

- `SECRET_KEY` is defined in `config.php` but not referenced anywhere in the codebase — CSRF
  and sessions derive their own entropy via `random_bytes()`. Either wire it into something or
  drop it, so it doesn't imply a protection that doesn't exist.
- **Rotate the DB password and `SECRET_KEY`.** `config.php` was committed once with live
  values; the history has since been rewritten and the blob is gone from this clone, but those
  credentials must still be treated as disclosed.
- `install.php` must stay deleted or IP-restricted on the live host once setup is done
  (`.htaccess` already restricts it to localhost, but that's a safety net, not a substitute for
  removing it in production).
- The app supports exactly one admin account (`admin_user` row `id = 1`) — there's no
  multi-user or role system.
- Comment notifications use PHP's bare `mail()`; on shared hosting that can be filtered as
  spam, and there's no queue or retry if it fails.

---

## 10. Integration contract

The short version for any other app, skill or person. The sections above give the detail.

### Owns / does not own

| Owns (source of truth) | Does not own |
|---|---|
| **Blog posts** on blog.frenikadevon.com: content, categories, tags, schedule, featured images and every image size, likes, views, comments. | **Products.** A post links to a Project Tracker product only by `project_slug`. |
| The **Puzzle of the Week** (uploaded by hand in `/admin/puzzles.php`). | **Subscribers.** MailerLite owns them; this app only adds an email to a group. |
| Which posts appear as "From the blog" cards on each homepage (`homepage-feed.php` page keys). | The other sites' homepages (they read the feed). Brand CSS (copied from `frenikadevon`). |

### Inputs

| Input | Where | Required | Optional fields and allowed values |
|---|---|---|---|
| **Post Import JSON** (§3.1, [`BLOG_IMPORT.md`](BLOG_IMPORT.md)) | Admin editor → **Import Post** (client-side only; nothing is saved until **Save Post**) | `title` | `slug` (lowercase-hyphenated), `content` (HTML; no `<h1>`, `<script>`, `<style>`, `<iframe>`), `excerpt`, `status` (`draft` \| `published` \| `scheduled`), `publish_at` (`YYYY-MM-DD HH:MM`, Chicago; required if scheduled), `featured`, `categories[]`, `tags[]` (matched by name, created if new at Save time), `featured_image` / `thumbnail_image` (absolute https URLs), `meta_title` (≤60 recommended), `meta_description` (≤160 recommended). |
| **Project Tracker create / update** | `POST /project-api.php` (`X-Api-Token` = `PROJECT_API_TOKEN`) | `action`, `project_slug`; for create also `publish_at` and `post` (a §3.1 object); for update also `post_id` | `image.data` (base64 JPG/PNG/WEBP, ≤12 MB) on update. |
| Newsletter signup | `POST /subscribe.php` (site-wide box or per post) | email | Group from `newsletter_site_group_id` or the post's chosen group (only IDs in `MAILERLITE_GROUPS`). |

**Working example** (Post Import, minimal):

```json
{ "title": "Five Puzzle Warm-Ups Before Your Mystery Night",
  "content": "<p>Get everyone's deduction muscles working…</p><h2>1. Two truths and a lie</h2><p>…</p>",
  "categories": ["Puzzles"], "tags": ["party tips"] }
```

### Outputs and API

| Endpoint | Auth | Returns |
|---|---|---|
| Public pages, `/feed`, `/sitemap.xml` | None | HTML / RSS / XML of published posts. |
| `GET /homepage-feed.php?page=&limit=` | None (published posts only) | JSON `{ ok, page, posts: [ { title, url, excerpt, image, date, dateLabel, categories, readingMinutes } ] }`. `page` ∈ `frenikadevon`, `hello`, `experiences`, `support`; `limit` 1–6. |
| `/project-api.php` | `X-Api-Token` = `PROJECT_API_TOKEN` (blank = off) | `{ ok, post: { id, title, slug, status, publishAt, url, editUrl, hasImage } }`; 404 with `gone: true` for a deleted/unlinked post. |
| `POST /like.php`, `/comment-submit.php`, `/subscribe.php` | Visitor session + CSRF | JSON / redirect. |

### Reads from and writes to other apps

| App | Reads | Writes |
|---|---|---|
| **Project Tracker** | — | Nothing; the tracker creates and reschedules its puzzle post here through `project-api.php`. The tracker also has a registry feed token reserved for this app (`blog` in its `REGISTRY_FEED_TOKENS`, for `api/registry-feed.php`), but nothing here calls the feed yet. |
| **frenikadevon.com, hello, experiences, support** | — | Nothing; they read `homepage-feed.php` (cached 10 minutes on their side). |
| **MailerLite** | — | Adds/upserts a subscriber into a configured group. |
| TinyMCE CDN, Google Fonts | Loaded by the browser. | — |

### Vocabulary it depends on

- **Homepage page keys** (exact, `HOMEPAGE_TARGETS` in `includes/homepages.php`): `frenikadevon`, `hello`, `experiences` (Simply Creative Experiences), `support` (Simply Business Support). Renaming one means changing the requesting site too.
- **MailerLite groups** offered on posts: `MAILERLITE_GROUP_KEYS` in `config.php` (`newsletter`, `vip_mystery`, `art_club`), resolved to ids and names through the Project Tracker registry (Frenika Devon, Mystery Fans, Simply Art Club today).
- Post `status`: `draft`, `published`, `scheduled`.
- Categories and tags are free text, created on save.

### Constraints

- **Timezone `America/Chicago`** (`SITE_TIMEZONE`). `publish_at` is read in it.
- Images ≤ 12 MB (JPG/PNG/WEBP). `limit` on the homepage feed 1–6.
- **Fails silently:** scheduled posts publish only when a public page is loaded (no cron); a failed MailerLite or `mail()` call shows the visitor a friendly message and is not retried; the project API moves a post's date only while it is still scheduled; a category name with different spelling creates a new category.

### Known quirks

- `SECRET_KEY` in `config.php` is unused.
- Only one admin account.
- Comment notifications use bare `mail()`, which shared hosting can drop.

**MailerLite labels (2026-10-18, Registry_Spec.md §9.5).** `MAILERLITE_GROUPS` in `config.php` now uses the names in `Mailing_List.md`: Frenika Devon (192293723684472178), Mystery Fans (194257382873761427), Simply Art Club (174628163004925394). "Maker Profit Calculator - Waiting List" (192246846847976489) was removed: run `docs/sql/repoint_waiting_list_group.sql` on the live database **before** uploading the new config, so no post still points at it (it re-points them to Makers Profit Calculator). The Project Tracker registry is the source of these names; a list read from its feed is v2.

**MailerLite groups from the registry (2026-10-19).** `MAILERLITE_GROUPS` (id → label) is gone from `config.php`. It now lists `MAILERLITE_GROUP_KEYS` (`newsletter`, `vip_mystery`, `art_club`: the registry's `landing_group_key` aliases), and `mailerlite_groups()` in `includes/newsletter.php` resolves each key to its group id and name through `includes/registry.php` (the tracker's feed, `REGISTRY_FEED_URL` / `REGISTRY_FEED_TOKEN` in `config.php`, token = the tracker's `REGISTRY_FEED_TOKENS['blog']`, issued 2026-10-19; 3s timeout, cached an hour, last good copy on failure). The ids are the same three as before, so posts keep their group. **Deploy order:** upload the tracker's `config/integrations.php` (with the new `blog` token) before the blog's files, or the feed answers 401 and the signup boxes hide until it does. A config that still defines the old `MAILERLITE_GROUPS` is honoured.

**Last verified:** 2026-10-18, against the code in this repository.
