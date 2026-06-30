-- v78: Treibstoffzuschläge (surcharge.fuel) als Staffelwerte behandeln
UPDATE offer_blocks
SET
    config_json = JSON_SET(COALESCE(NULLIF(config_json, ''), JSON_OBJECT()), '$.editor', 'scale'),
    default_data_json = JSON_SET(COALESCE(NULLIF(default_data_json, ''), JSON_OBJECT()), '$.scale_rows', COALESCE(JSON_EXTRACT(default_data_json, '$.scale_rows'), JSON_ARRAY())),
    updated_at = NOW()
WHERE code = 'surcharge.fuel';

-- Bestehende Angebots-Instanzen werden nicht überschrieben. Falls dort noch keine Staffelwerte gespeichert sind,
-- verwendet die Ausgabe automatisch die zentrale Treibstoffzuschlagstabelle als Fallback.
