SET @wenzel_public_request_aviso_type_missing := (
  SELECT COUNT(*) = 0
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'public_lead_requests'
    AND COLUMN_NAME = 'delivery_aviso_type'
);

SET @wenzel_public_request_aviso_type_sql := IF(
  @wenzel_public_request_aviso_type_missing,
  'ALTER TABLE public_lead_requests ADD COLUMN delivery_aviso_type VARCHAR(20) NOT NULL DEFAULT ''none'' AFTER delivery_aviso_requested',
  'SELECT 1'
);

PREPARE wenzel_public_request_aviso_type_stmt FROM @wenzel_public_request_aviso_type_sql;
EXECUTE wenzel_public_request_aviso_type_stmt;
DEALLOCATE PREPARE wenzel_public_request_aviso_type_stmt;

UPDATE public_lead_requests
SET delivery_aviso_type = 'driver'
WHERE delivery_aviso_requested = 1
  AND (delivery_aviso_type IS NULL OR delivery_aviso_type = '' OR delivery_aviso_type = 'none');
