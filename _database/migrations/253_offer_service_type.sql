SET @db := DATABASE();
SET @service_type_missing := (
    SELECT COUNT(*) = 0
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=@db
      AND TABLE_NAME='offer_service_options'
      AND COLUMN_NAME='service_type'
);

SET @sql := IF(
    @service_type_missing,
    'ALTER TABLE offer_service_options ADD COLUMN service_type VARCHAR(32) NOT NULL DEFAULT ''additional_service'' AFTER transit_time',
    'SELECT 1'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

UPDATE offer_service_options
SET service_type = 'transit_time'
WHERE @service_type_missing = 1
  AND transit_time IS NOT NULL
  AND TRIM(transit_time) <> ''
  AND (price_value IS NULL OR price_value = 0);

UPDATE offer_service_options
SET service_type = 'additional_service'
WHERE service_type IS NULL
   OR service_type = ''
   OR service_type NOT IN ('transit_time', 'additional_service');
