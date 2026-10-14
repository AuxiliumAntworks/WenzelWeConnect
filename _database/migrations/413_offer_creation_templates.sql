-- Additive preparation only. Existing offers/templates are never reclassified.
-- Activate OFFER_CREATION_TEMPLATES only after both presets have been configured.
SET @offer_creation_lock_wait_timeout = @@SESSION.lock_wait_timeout;
SET SESSION lock_wait_timeout = 5;
ALTER TABLE offers
    ADD COLUMN IF NOT EXISTS creation_template_id INT UNSIGNED NULL,
    ALGORITHM=INSTANT;
ALTER TABLE offer_block_template_sets
    ADD COLUMN IF NOT EXISTS creation_kind VARCHAR(20) NULL,
    ADD UNIQUE INDEX IF NOT EXISTS uq_offer_template_creation_kind (creation_kind),
    ALGORITHM=INPLACE, LOCK=NONE;
INSERT INTO offer_block_template_sets
    (code,name,description,sort_order,is_active,service_groups_json,creation_kind,created_at,updated_at)
SELECT 'offer_creation_annual','Jahresofferte','Bausteinvorauswahl für neue Jahresofferten.',10,1,NULL,'annual',NOW(),NOW()
WHERE NOT EXISTS (SELECT 1 FROM offer_block_template_sets WHERE creation_kind='annual');
INSERT INTO offer_block_template_sets
    (code,name,description,sort_order,is_active,service_groups_json,creation_kind,created_at,updated_at)
SELECT 'offer_creation_daily','Tagespreisofferte','Bausteinvorauswahl für neue Tagespreisofferten.',20,1,NULL,'daily',NOW(),NOW()
WHERE NOT EXISTS (SELECT 1 FROM offer_block_template_sets WHERE creation_kind='daily');
SET SESSION lock_wait_timeout = @offer_creation_lock_wait_timeout;
