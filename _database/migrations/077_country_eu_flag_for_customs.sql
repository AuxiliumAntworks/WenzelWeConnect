-- v309: EU-Flag in Tariflaendern fuer Zollpflicht-Pruefung
-- Der Zollbaustein wird kuenftig nicht mehr ueber eine hart codierte EU-Laenderliste,
-- sondern ueber freight_countries.is_eu gesteuert.

ALTER TABLE freight_countries
    ADD COLUMN IF NOT EXISTS is_eu TINYINT(1) NOT NULL DEFAULT 0 AFTER description;

UPDATE freight_countries
SET is_eu = CASE WHEN country_code IN (
    'AT','BE','BG','HR','CY','CZ','DK','EE','FI','FR','DE','GR','HU','IE','IT','LV','LT','LU','MT','NL','PL','PT','RO','SK','SI','ES','SE'
) THEN 1 ELSE 0 END,
updated_at = NOW()
WHERE country_code IS NOT NULL;

-- Bestehende AT-only Installationen bleiben korrekt markiert.
UPDATE freight_countries SET is_eu=1, updated_at=NOW() WHERE country_code='AT';
