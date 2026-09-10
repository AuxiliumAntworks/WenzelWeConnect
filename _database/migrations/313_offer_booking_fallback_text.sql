-- Per-offer plain text when no department booking mail is available.
SET @booking_fallback_ddl = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='offers' AND COLUMN_NAME='booking_fallback_text')=0,
 'ALTER TABLE offers ADD COLUMN booking_fallback_text TEXT NULL', 'SELECT 1');
PREPARE booking_fallback_stmt FROM @booking_fallback_ddl;
EXECUTE booking_fallback_stmt;
DEALLOCATE PREPARE booking_fallback_stmt;
