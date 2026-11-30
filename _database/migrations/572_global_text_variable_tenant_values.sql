-- 572_global_text_variable_tenant_values.sql
-- Nutzerentscheidungen GM-5 (29./30.11.2026, globale Textvariablen): Die Werte der eigenen Textvariablen (Einstellungen →
--   Textvariablen) gelten je Mandant: eigener Wert vor Grundwert (scope 0). Definitionen (Schlüssel, Bezeichnung,
--   Beschreibung, Sortierung, aktiv) bleiben gemeinsam (GM-1).
-- Zweck: Tabelle global_text_variable_values (variable_id, scope_id; scope 0 = Grundwert, sonst Mandanten-ID).
-- Startwerte: Grundwert leer (keine Zeilen). Der Bestandsmandant übernimmt die heutigen Werte als eigene Werte. Alle übrigen
--   Mandanten erhalten {company.name} = Firmenname ihrer Mandantenzentrale und {system.name} = „WeConnect“; {company.website}
--   bleibt leer.
-- Auswirkung auf Bestandsdaten: keine Änderung bestehender Zeilen; global_text_variables.variable_value bleibt unverändert.
--   Nur fehlende Zeilen werden angelegt (INSERT IGNORE). Wiederholbar.

CREATE TABLE IF NOT EXISTS global_text_variable_values (
  variable_id INT UNSIGNED NOT NULL,
  scope_id INT UNSIGNED NOT NULL,
  variable_value TEXT NULL,
  updated_by INT UNSIGNED NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (variable_id, scope_id),
  KEY idx_global_text_variable_values_scope (scope_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO global_text_variable_values (variable_id, scope_id, variable_value)
SELECT v.id, p.tenant_id, v.variable_value
FROM global_text_variables v
JOIN tenant_operation_primary p ON p.id=1
WHERE COALESCE(v.variable_value,'')<>'';

INSERT IGNORE INTO global_text_variable_values (variable_id, scope_id, variable_value)
SELECT v.id, t.id, JSON_UNQUOTE(JSON_EXTRACT(c.central_json,'$.company_name'))
FROM global_text_variables v
JOIN tenant_operation_primary p ON p.id=1
JOIN app_tenants t ON t.id<>p.tenant_id
JOIN tenant_company_contacts c ON c.tenant_id=t.id
WHERE v.variable_key='company.name' AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(c.central_json,'$.company_name')),'')<>'';

INSERT IGNORE INTO global_text_variable_values (variable_id, scope_id, variable_value)
SELECT v.id, t.id, 'WeConnect'
FROM global_text_variables v
JOIN tenant_operation_primary p ON p.id=1
JOIN app_tenants t ON t.id<>p.tenant_id
WHERE v.variable_key='system.name';
