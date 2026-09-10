-- Run after 314 and 315. Preserve existing review decisions and all offer snapshots.
SET @intermodal_status_ddl = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='offer_intermodal_rail_segments' AND COLUMN_NAME='status')=0,
 'ALTER TABLE offer_intermodal_rail_segments ADD COLUMN status VARCHAR(20) NULL AFTER source_note', 'SELECT 1');
PREPARE intermodal_status_stmt FROM @intermodal_status_ddl;
EXECUTE intermodal_status_stmt;
DEALLOCATE PREPARE intermodal_status_stmt;
UPDATE offer_intermodal_rail_segments
SET status = CASE WHEN is_verified = 1 THEN 'verified' ELSE 'unreviewed' END
WHERE status IS NULL;
ALTER TABLE offer_intermodal_rail_segments MODIFY COLUMN status VARCHAR(20) NOT NULL DEFAULT 'unreviewed';
