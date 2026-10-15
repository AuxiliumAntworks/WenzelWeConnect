-- Run through the normal migration connection (business timezone Europe/Vienna).
-- Additive: no changes to offers, agreements, customer counters or existing counter stores.
CREATE TABLE IF NOT EXISTS number_range_years (
    scope_key VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    kind ENUM('offers','cooperations') NOT NULL,
    number_year SMALLINT UNSIGNED NOT NULL,
    initial_value BIGINT UNSIGNED NOT NULL CHECK(initial_value > 0),
    next_value BIGINT UNSIGNED NOT NULL CHECK(next_value > 0),
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY(scope_key,kind,number_year)
) ENGINE=InnoDB;

-- Seed once per store/kind, even if the first allocation is only in a later year.
-- Re-running in a later year must NOT copy an old flat counter into the new year.
INSERT INTO number_range_years(scope_key,kind,number_year,initial_value,next_value)
SELECT 'legacy', CASE s.setting_key WHEN 'offer_number_next' THEN 'offers' ELSE 'cooperations' END,
       YEAR(CURRENT_DATE()), GREATEST(1,CAST(s.setting_value AS UNSIGNED)), GREATEST(1,CAST(s.setting_value AS UNSIGNED))
FROM offer_settings s
WHERE s.setting_key IN ('offer_number_next','cooperation_number_next')
  AND NOT EXISTS (SELECT 1 FROM number_range_years y WHERE y.scope_key='legacy'
      AND y.kind=CASE s.setting_key WHEN 'offer_number_next' THEN 'offers' ELSE 'cooperations' END)
ON DUPLICATE KEY UPDATE next_value=number_range_years.next_value;

INSERT INTO number_range_years(scope_key,kind,number_year,initial_value,next_value)
SELECT CONCAT('tenant:',r.tenant_id),r.kind,YEAR(CURRENT_DATE()),r.next_value,r.next_value
FROM tenant_number_ranges r
WHERE r.kind IN ('offers','cooperations')
  AND NOT EXISTS (SELECT 1 FROM number_range_years y WHERE y.scope_key=CONCAT('tenant:',r.tenant_id) AND y.kind=r.kind)
ON DUPLICATE KEY UPDATE next_value=number_range_years.next_value;
