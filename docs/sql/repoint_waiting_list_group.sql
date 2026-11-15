-- Blog — remove the "Maker Profit Calculator - Waiting List" group (2026-10-18,
-- Project Tracker Registry_Spec.md §9.5). Run on the LIVE blog database BEFORE
-- uploading the new config.php, after a backup.

-- 1. Which posts still send their newsletter to the waiting-list group?
SELECT id, title, newsletter_enabled, newsletter_group_id
  FROM posts WHERE newsletter_group_id = '192246846847976489';

-- 2. Re-point them to the Makers Profit Calculator group.
UPDATE posts SET newsletter_group_id = '192207411593873257'
 WHERE newsletter_group_id = '192246846847976489';

-- 3. The site-wide signup group (Settings > Newsletter) must not be it either.
SELECT name, value FROM settings WHERE name = 'newsletter_site_group_id';
-- If that shows 192246846847976489, pick another group on the Settings page.

-- Note: 192207411593873257 (Makers Profit Calculator) is not in the post
-- editor's dropdown. A re-pointed post keeps it, but pick one of the listed
-- groups if you edit that post again.
