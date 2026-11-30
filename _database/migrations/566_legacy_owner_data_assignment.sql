-- 566_legacy_owner_data_assignment.sql
-- Nutzerentscheidungen GM-4 „Altdaten zuordnen“ (27./28.11.2026):
-- Zweck: Datensätze ohne Mandant (tenant_id NULL) werden dem Bestandsmandanten (tenant_operation_primary, live Wenzel)
--   zugeordnet: Preisanfragen, Newsletter (Kampagnen, Vorlagen, Empfängerlisten, globale Anhänge, Anhangkategorien,
--   Bilder), externe Kundennummern aus CAS (cas_address0) und Shipping.net, der alte Outlook-Lead-Eingang sowie die
--   Protokolle (Mail, KI, Freigaberegel-Audit).
-- Ausdrücklich nur Datenzuordnung: tenant_id bleibt NULL-fähig, der NULL-Rückfall im Code bleibt unverändert
--   (Pflichtbezug als eigener späterer Schritt). Der Code wertet NULL in diesen Tabellen bereits als Bestandsmandanten
--   (COALESCE) bzw. akzeptiert beide Werte; sichtbar ändert sich nichts.
-- Auswirkung auf Bestandsdaten: nur tenant_id NULL -> Bestandsmandant; Zeilen mit gesetztem Mandanten bleiben
--   unberührt. Live 28.11.2026: 1.452 Zeilen (IDs vorher gesichert, siehe Übergabe). Lesend geprüft: keine
--   Verknüpfung dieser Zeilen (Lead, Angebot, Ersteller, Benutzer) gehört einem anderen Mandanten; keine eindeutigen
--   Indizes mit Kollisionsgefahr, keine Trigger. Wiederholbar; ohne Bestandsmandant passiert nichts.

UPDATE spot_price_requests x JOIN tenant_operation_primary p ON p.id=1 SET x.tenant_id=p.tenant_id WHERE x.tenant_id IS NULL;

UPDATE newsletter_campaigns x JOIN tenant_operation_primary p ON p.id=1 SET x.tenant_id=p.tenant_id WHERE x.tenant_id IS NULL;
UPDATE newsletter_campaign_templates x JOIN tenant_operation_primary p ON p.id=1 SET x.tenant_id=p.tenant_id WHERE x.tenant_id IS NULL;
UPDATE newsletter_recipient_lists x JOIN tenant_operation_primary p ON p.id=1 SET x.tenant_id=p.tenant_id WHERE x.tenant_id IS NULL;
UPDATE newsletter_global_attachments x JOIN tenant_operation_primary p ON p.id=1 SET x.tenant_id=p.tenant_id WHERE x.tenant_id IS NULL;
UPDATE newsletter_attachment_categories x JOIN tenant_operation_primary p ON p.id=1 SET x.tenant_id=p.tenant_id WHERE x.tenant_id IS NULL;
UPDATE newsletter_images x JOIN tenant_operation_primary p ON p.id=1 SET x.tenant_id=p.tenant_id WHERE x.tenant_id IS NULL;

UPDATE customer_external_ids x JOIN tenant_operation_primary p ON p.id=1 SET x.tenant_id=p.tenant_id
WHERE x.tenant_id IS NULL AND x.source IN ('cas_address0','shippingnet');

UPDATE lead_outlook_inbox x JOIN tenant_operation_primary p ON p.id=1 SET x.tenant_id=p.tenant_id WHERE x.tenant_id IS NULL;

UPDATE mail_logs x JOIN tenant_operation_primary p ON p.id=1 SET x.tenant_id=p.tenant_id WHERE x.tenant_id IS NULL;
UPDATE ai_request_logs x JOIN tenant_operation_primary p ON p.id=1 SET x.tenant_id=p.tenant_id WHERE x.tenant_id IS NULL;
UPDATE workflow_approval_policy_audit x JOIN tenant_operation_primary p ON p.id=1 SET x.tenant_id=p.tenant_id WHERE x.tenant_id IS NULL;
