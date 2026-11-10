-- Entscheidung E1 (09.11.2026): anbietendes Unternehmen "WeCombi GmbH" (offer_companies.id=2) dem WeCombi-Mandanten zuordnen.
-- Erst NACH dem Upload der Dateien aus _manual/wecombi-tarife-firma-upload.json ausführen.
-- Ändert genau eine Zeile; Rücknahme: ../WeConnect-Sicherungen/20261109-wecombi-tarife-firma/ruecknahme-zuordnung.sql
UPDATE tenant_offer_resources
   SET owner_tenant_id=(SELECT id FROM app_tenants WHERE code='wecombi')
 WHERE resource_kind='company' AND resource_id=2 AND owner_tenant_id=1
   AND (SELECT name FROM offer_companies WHERE id=2)='WeCombi GmbH';
-- Kontrolle: erwartet company 1 -> 1, 2 -> 3, 3 -> 1
SELECT resource_kind,resource_id,owner_tenant_id FROM tenant_offer_resources WHERE resource_kind='company' ORDER BY resource_id;
