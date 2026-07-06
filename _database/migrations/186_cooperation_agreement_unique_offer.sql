SET @duplicate_offer_count = (
    SELECT COUNT(*)
    FROM (
        SELECT offer_id
        FROM cooperation_agreements
        GROUP BY offer_id
        HAVING COUNT(*) > 1
    ) duplicate_offers
);

SET @unique_offer_index_exists = (
    SELECT COUNT(*)
    FROM information_schema.statistics
    WHERE table_schema = DATABASE()
      AND table_name = 'cooperation_agreements'
      AND index_name = 'uq_cooperation_offer'
);

SET @sql = IF(
    @duplicate_offer_count = 0 AND @unique_offer_index_exists = 0,
    'ALTER TABLE cooperation_agreements ADD UNIQUE KEY uq_cooperation_offer (offer_id)',
    'SELECT 1'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
