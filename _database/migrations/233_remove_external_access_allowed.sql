-- Entfernt den wirkungslosen, durch die Geräteauthentifizierung abgelösten
-- Sicherheitsschalter aus bestehenden Installationen.
SET @db := DATABASE();
SET @sql := IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA=@db AND TABLE_NAME='users' AND COLUMN_NAME='external_access_allowed') > 0,
    'ALTER TABLE users DROP COLUMN external_access_allowed',
    'SELECT 1'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
