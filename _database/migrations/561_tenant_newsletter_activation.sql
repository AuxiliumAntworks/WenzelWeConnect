-- 561_tenant_newsletter_activation.sql
-- Nutzerentscheidungen N1–N3 (26.11.2026, Paket Newsletter-Mandantenmodus): Der mandantenfähige Newsletter wird über
-- diese Migration aktiviert statt über tools/tenant-newsletter-rollout.php.
-- Zweck:
--   1. Den live fehlenden ALTER-Teil von 384 nachziehen (Mandanten-/Versandspalten, mandantenbezogene Namensindizes).
--   2. Bindung an den Bestandsmandanten (tenant_operation_primary) anlegen; keine fest codierten Mandanten-Codes.
--   3. Versandarten setzen, nur wo noch keine bestehen (N2): Bestandsmandant alle vier, alle weiteren bestehenden
--      Mandanten nur Firmenvorstellung. Später angelegte Mandanten erhalten keine; ein Sysadmin pflegt sie.
--   4. Modus einschalten (Einbahnstraße), nur wenn keine Kampagne oder Vorlage einem Lead bzw. einer Lead-Zuordnung
--      eines anderen Mandanten widerspricht; sonst bleibt der Modus aus und die Migration kann nach Klärung erneut laufen.
-- Auswirkung auf Bestandsdaten: neue NULL-fähige Spalten, Indizes und Datensätze in den Mandanten-Newsletter-Tabellen.
-- Bestehende Kampagnen, Vorlagen, Listen, Bilder, Anhänge und Versanddaten werden nicht verändert; ohne
-- Mandanten-ID gehören sie weiterhin dem Bestandsmandanten. Die bisherigen globalen Eindeutigkeitsindizes für
-- Vorlagen- und Kategorienamen werden durch mandantenbezogene ersetzt. Live 26.11.2026: 37 Kampagnen (keine offen),
-- keine Zuordnungskonflikte. Wiederholbar. Ausführen, während keine Newsletter-Warteschlange läuft.

-- 1. Fehlender 384-Teil (inhaltsgleich, wiederholbar)
ALTER TABLE tenant_newsletter_binding ADD COLUMN IF NOT EXISTS activated_by INT UNSIGNED NULL, ADD COLUMN IF NOT EXISTS activated_at DATETIME NULL;
ALTER TABLE newsletter_campaigns ADD COLUMN IF NOT EXISTS tenant_id INT UNSIGNED NULL, ADD INDEX IF NOT EXISTS idx_newsletter_tenant (tenant_id,id);
ALTER TABLE newsletter_campaign_templates ADD COLUMN IF NOT EXISTS tenant_id INT UNSIGNED NULL, ADD INDEX IF NOT EXISTS idx_newsletter_tenant (tenant_id,id);
ALTER TABLE newsletter_recipient_lists ADD COLUMN IF NOT EXISTS tenant_id INT UNSIGNED NULL, ADD INDEX IF NOT EXISTS idx_newsletter_tenant (tenant_id,id);
ALTER TABLE newsletter_images ADD COLUMN IF NOT EXISTS tenant_id INT UNSIGNED NULL, ADD INDEX IF NOT EXISTS idx_newsletter_tenant (tenant_id,id);
ALTER TABLE newsletter_global_attachments ADD COLUMN IF NOT EXISTS tenant_id INT UNSIGNED NULL, ADD INDEX IF NOT EXISTS idx_newsletter_tenant (tenant_id,id);
ALTER TABLE newsletter_attachment_categories ADD COLUMN IF NOT EXISTS tenant_id INT UNSIGNED NULL, ADD INDEX IF NOT EXISTS idx_newsletter_tenant (tenant_id,id);
ALTER TABLE newsletter_campaigns ADD COLUMN IF NOT EXISTS dispatch_kind VARCHAR(32) NULL, ADD COLUMN IF NOT EXISTS dispatch_actor_id INT UNSIGNED NULL, ADD COLUMN IF NOT EXISTS dispatch_restricted_view TINYINT(1) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS dispatch_view_role_id INT UNSIGNED NULL;
ALTER TABLE newsletter_campaign_templates ADD COLUMN IF NOT EXISTS tenant_owner INT UNSIGNED GENERATED ALWAYS AS (COALESCE(tenant_id,0)) VIRTUAL, ADD UNIQUE INDEX IF NOT EXISTS uq_tenant_name (tenant_owner,name);
ALTER TABLE newsletter_campaign_templates DROP INDEX IF EXISTS uq_newsletter_campaign_template_name;
ALTER TABLE newsletter_attachment_categories ADD COLUMN IF NOT EXISTS tenant_owner INT UNSIGNED GENERATED ALWAYS AS (COALESCE(tenant_id,0)) VIRTUAL, ADD UNIQUE INDEX IF NOT EXISTS uq_tenant_name (tenant_owner,name);
ALTER TABLE newsletter_attachment_categories DROP INDEX IF EXISTS uq_newsletter_attachment_category_name;

-- 2. Bindung an den Bestandsmandanten (eine bestehende Bindung wird nie geändert)
INSERT IGNORE INTO tenant_newsletter_binding(id,legacy_tenant_id,is_active)
SELECT 1,p.tenant_id,0 FROM tenant_operation_primary p WHERE p.id=1;

-- 3. Versandarten (N2), nur für Mandanten ohne bestehende Richtlinie
INSERT IGNORE INTO tenant_newsletter_policies(tenant_id,allowed_types_json,revision)
SELECT t.id,
       CASE WHEN t.id=b.legacy_tenant_id THEN '["presentation","newsletter_classic","newsletter_compact","info_mail"]' ELSE '["presentation"]' END,
       1
FROM app_tenants t JOIN tenant_newsletter_binding b ON b.id=1;

-- 4. Einschalten, nur ohne widersprüchliche Lead-Zuordnungen (Prüfungen wie TenantNewsletterSchema::activate)
UPDATE tenant_newsletter_binding b
SET b.is_active=1, b.activated_at=NOW()
WHERE b.id=1 AND b.is_active=0
  AND EXISTS(SELECT 1 FROM tenant_newsletter_policies p WHERE p.tenant_id=b.legacy_tenant_id)
  AND NOT EXISTS(SELECT 1 FROM newsletter_campaigns c JOIN leads l ON l.id=c.system_lead_id
                 WHERE COALESCE(c.tenant_id,b.legacy_tenant_id)<>COALESCE(l.tenant_id,b.legacy_tenant_id))
  AND NOT EXISTS(SELECT 1 FROM newsletter_campaigns c JOIN tenant_lead_newsletter_campaigns m ON m.campaign_id=c.id
                 WHERE COALESCE(c.tenant_id,b.legacy_tenant_id)<>m.tenant_id
                    OR (c.dispatch_actor_id IS NOT NULL AND m.queued_by IS NOT NULL AND c.dispatch_actor_id<>m.queued_by))
  AND NOT EXISTS(SELECT 1 FROM newsletter_campaign_templates c JOIN tenant_lead_newsletter_templates m ON m.template_id=c.id
                 WHERE COALESCE(c.tenant_id,b.legacy_tenant_id)<>m.tenant_id);
