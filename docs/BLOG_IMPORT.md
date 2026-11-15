# Blog Post Import — JSON Format Guide

This document tells an AI agent how to produce a **single blog post as JSON** that can be
imported into the Frenika Devon blog. In the admin panel, the editor has an **Import Post**
button (New Post → *Import Post*). The user pastes the JSON (or uploads a `.json` file),
clicks **Import**, reviews the pre-filled fields, and then clicks **Save Post**.

**Your job:** output one valid JSON object that follows the schema below. Output **only** the
JSON — no markdown fences, no commentary, no surrounding text.

---

## 1. Rules you must follow

1. Output **one JSON object** (not an array, not multiple objects). One file = one post.
2. The JSON must be **valid UTF-8 JSON**. Double-quote all keys and string values. No trailing
   commas. No comments.
3. `title` is the **only required field**. Everything else is optional but recommended.
4. `content` is **HTML** (see §3). Do **not** wrap the whole document in `<html>`/`<body>`.
5. Do **not** put an `<h1>` in `content` — the `title` is rendered as the page's H1.
   Section headings inside the content must start at `<h2>`.
6. Importing **never publishes anything**. It only fills the form. The human reviews and saves.

---

## 2. Field reference

| Field | Type | Required | Notes |
|-------|------|----------|-------|
| `title` | string | **Yes** | Plain text. The post's H1 and default SEO title. |
| `slug` | string | No | URL part: lowercase letters, numbers, hyphens only (e.g. `my-post-title`). If omitted, it is generated from the title. Must be unique; the system appends `-1`, `-2`, … if needed. |
| `content` | string (HTML) | Recommended | The post body as HTML. See §3 for allowed tags. |
| `excerpt` | string | No | Short summary (1–2 sentences, plain text) shown in listings and the RSS feed. If blank, it is auto-generated from `content`. |
| `status` | string | No | One of `draft`, `published`, `scheduled`. Default `draft`. See §4. |
| `publish_at` | string (datetime) | Only if `status` = `scheduled` | Local time `YYYY-MM-DD HH:MM` (24-hour), timezone **America/Chicago**. Must be in the **future** for scheduled posts. See §4. |
| `featured` | boolean | No | `true` highlights the post in the homepage **Featured** section. Default `false`. |
| `categories` | array of strings | No | Category names, e.g. `["Creativity", "Lifestyle"]`. Matched to existing categories by name (case-insensitive); any that don't exist are **created** on save. |
| `tags` | array of strings | No | Tag names, e.g. `["joy", "branding"]`. Created automatically if new. |
| `featured_image` | string (URL) | No | An **absolute, publicly reachable** image URL (`https://…`). Used as the post's hero image and the Open Graph / Twitter / structured-data image, and as the listing-card thumbnail when `thumbnail_image` is not set. |
| `thumbnail_image` | string (URL) | No | *Optional, rarely needed.* A different image for the listing cards. Every card size is now cut automatically from `featured_image` (and can be replaced one by one in the editor's **Image sizes** box), so only send this when the cards truly need a different picture; on save it becomes the hand-made crop of the list card, featured card and thumbnail sizes. |
| `meta_title` | string | No | SEO `<title>` override. Aim for ≤ 60 characters. Falls back to `title`. |
| `meta_description` | string | No | SEO meta description. Aim for ≤ 160 characters. Falls back to the excerpt. |
| `project_slug` | string | No | The **Project Tracker** project this post belongs to, by the project's slug (lowercase letters, numbers, hyphens — e.g. `murder-at-the-manor`). Fills the editor's **Project** box; shown beside the post (🧩) in other posts' Related Posts picker. |

Unknown fields are ignored, so extra keys are harmless — but prefer to emit only the fields above.

Note: importing only fills the editor form — it never sets categories/tags that don't already
exist until the human clicks **Save Post**, and it never touches the newsletter signup box,
comments toggle, or related-posts links. Those are reviewed and set manually after import.

---

### Posts created by the Project Tracker

The same JSON object is what the `/puzzle` skill puts in a Project Data bundle as `blogPost`. When
that bundle is imported into the **Project Tracker**, the tracker sends it to the blog's
`project-api.php`, which creates the post **directly** (no review step) — scheduled for 9:00 on the
project's `blog_tips_post` date (the day after the Etsy release), with `project_slug` set to the
project. A post that already exists at that `slug` is left untouched. `featured_image` is not needed:
the project's product image is sent as the featured image when it is uploaded in the tracker.

---

## 3. Writing the `content` HTML

`content` is inserted into a rich-text (TinyMCE) editor, so use clean semantic HTML:

- Paragraphs: `<p>…</p>`
- Subheadings: `<h2>…</h2>`, then `<h3>…</h3>` (never `<h1>`)
- Emphasis: `<strong>…</strong>`, `<em>…</em>`
- Lists: `<ul><li>…</li></ul>` or `<ol><li>…</li></ol>`
- Links: `<a href="https://…">…</a>`
- Quotes: `<blockquote>…</blockquote>`
- Images inside the body: `<img src="https://…" alt="describe the image">` (use absolute URLs)
- Code: `<pre><code>…</code></pre>`

Do **not** include `<script>`, `<style>`, `<iframe>`, inline event handlers (`onclick`, …),
or `<h1>`. Keep the markup to content only — no page layout, no `<head>`.

Because the value lives inside a JSON string, the HTML's double quotes must be escaped (`\"`)
or you may use single quotes for HTML attributes. Newlines inside the string should be `\n`.

---

## 4. Status & scheduling

- **`draft`** — saved but not visible on the site. Use when the human will publish manually later.
- **`published`** — live immediately once the human clicks Save Post (uses `publish_at` as the
  publish date if provided, otherwise "now").
- **`scheduled`** — stays hidden until `publish_at` arrives, then auto-publishes on the next
  visit to the site. **Requires a future `publish_at`.**

Convenience rule: if you set `status` to `published` **and** give a `publish_at` that is in the
future, the blog automatically treats the post as `scheduled`. So for a future post you can
either set `status: "scheduled"` explicitly or just provide a future `publish_at`.

`publish_at` format examples (timezone America/Chicago):
- `"2026-07-01 09:30"` (preferred)
- `"2026-07-01T09:30"` (ISO form, also accepted)

---

## 5. Complete example

```json
{
  "title": "Create Joy. Live Boldly. Shine Unapologetically.",
  "slug": "create-joy-live-boldly",
  "content": "<p>This brand is for the woman choosing herself again, the creator with too many ideas, and anyone who wants to <strong>decorate their life</strong>.</p><h2>Where it started</h2><p>It began with a tangle of half-finished projects…</p><ul><li>Art &amp; design</li><li>Games</li><li>Everyday joy</li></ul><blockquote>Make something today, even if it is small.</blockquote>",
  "excerpt": "A creative home for the woman choosing herself again — and everything she wants to make.",
  "status": "scheduled",
  "publish_at": "2026-07-01 09:30",
  "featured": true,
  "categories": ["Creativity", "Behind the Brand"],
  "tags": ["joy", "branding", "self-care"],
  "featured_image": "https://images.example.com/posts/create-joy.jpg",
  "meta_title": "Create Joy. Live Boldly. | Frenika Devon",
  "meta_description": "Frenika Devon is a creative home for bold ideas — art, games, and everyday joy. Choose yourself again."
}
```

## 6. Minimal example

```json
{
  "title": "Five Small Ways to Add Color to Your Day",
  "content": "<p>You don't need a big change to feel a little more joy. Here are five tiny rituals…</p><h2>1. Start with one bright object</h2><p>…</p>",
  "categories": ["Lifestyle"],
  "tags": ["joy"]
}
```

A post this minimal imports as a **draft** with an auto-generated slug and excerpt — the human
can set the image, categories, and publish status during review before saving.
