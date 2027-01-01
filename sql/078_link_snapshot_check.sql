-- The capture time cannot identify two checks of the same URL in one second.
-- Preserve old data. Only a new capture can establish the exact check that produced it.
ALTER TABLE seo_page_link_snapshots ADD COLUMN check_id BIGINT UNSIGNED NULL;
