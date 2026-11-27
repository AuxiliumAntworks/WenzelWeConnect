-- 562_wenzel_customer_switch_rights.sql
-- Nutzerentscheidungen W1, W2, W6, W7 (26.11.2026, Wenzel-Umschaltung Kunden):
-- Zweck:
--   W1: Die Rollen des Bestandsmandanten (tenant_operation_primary) erhalten alle Mandantenrechte, deren Gegenstück
--       ihre Benutzer heute über globale Berechtigungen haben („niemand verliert etwas“). Ausdrücklich NICHT ergänzt:
--       action.customers.delete (Ansprechpartner/Adressen löschen bleibt im Mandantenweg Administratoren vorbehalten).
--       Datenstufen: Kunden „bearbeiten“ (3) für admin/sales_internal/sales_external/disponent, Umsätze „lesen“ (2)
--       für admin/sales_internal (W6). Bestehende Rechte werden nie verringert.
--   W2: Benutzer 19 erhält im Bestandsmandanten die Rolle „Administrator“ statt „Lesender Zugriff“.
--   W7: Adresskarten ohne Mandant (Altbestand, live 2 Karten, beide an einem Wenzel-Lead) gehören dem Bestandsmandanten.
-- Auswirkung auf Bestandsdaten: ergänzte bzw. auf erlaubt gesetzte Zeilen in tenant_role_action_permissions und
-- tenant_role_permissions des Bestandsmandanten, eine Rollenzuordnung von Benutzer 19, tenant_id der Altkarten.
-- Vorher gesichert (siehe Übergabe). Freigeschaltet wird nichts; die Bereiche „Kunden“ und „Umsätze“ gibt ein
-- Sysadmin danach auf der Seite „Mandantenfreigaben“ frei. Wiederholbar.

-- Voraussetzung (wie Grundausstattung, ausgeschaltet; die Freigabe schaltet ein): Bereichs- und Richtlinienzeilen
INSERT IGNORE INTO tenant_permission_scopes(tenant_id,scope_code,is_enabled)
SELECT p.tenant_id,x.scope_code,0 FROM tenant_operation_primary p JOIN (SELECT 'customers' scope_code UNION ALL SELECT 'offers' UNION ALL SELECT 'revenue') x WHERE p.id=1;
INSERT IGNORE INTO tenant_action_policies(tenant_id,scope_code,is_enabled)
SELECT p.tenant_id,x.scope_code,0 FROM tenant_operation_primary p JOIN (SELECT 'customers' scope_code UNION ALL SELECT 'offers') x WHERE p.id=1;

-- W1: Datenstufen (nur anheben)
INSERT INTO tenant_role_permissions(tenant_id,role_id,scope_code,access_level)
SELECT p.tenant_id,r.id,'customers',3 FROM tenant_operation_primary p JOIN tenant_roles r ON r.tenant_id=p.tenant_id
WHERE p.id=1 AND r.code IN ('admin','sales_internal','sales_external','disponent')
ON DUPLICATE KEY UPDATE access_level=GREATEST(access_level,VALUES(access_level));

INSERT INTO tenant_role_permissions(tenant_id,role_id,scope_code,access_level)
SELECT p.tenant_id,r.id,'revenue',2 FROM tenant_operation_primary p JOIN tenant_roles r ON r.tenant_id=p.tenant_id
WHERE p.id=1 AND r.code IN ('admin','sales_internal')
ON DUPLICATE KEY UPDATE access_level=GREATEST(access_level,VALUES(access_level));

-- W1: Aktionen (ergänzen bzw. erlauben, nie entziehen)
INSERT INTO tenant_role_action_permissions(tenant_id,role_id,scope_code,action_code,is_allowed)
SELECT p.tenant_id,r.id,x.scope_code,x.action_code,1
FROM tenant_operation_primary p
JOIN tenant_roles r ON r.tenant_id=p.tenant_id
JOIN (
    SELECT 'admin' role_code,'customers' scope_code,'action.address_map.use' action_code UNION ALL
    SELECT 'admin','customers','action.address_map.save' UNION ALL
    SELECT 'admin','customers','action.address_map.delete' UNION ALL
    SELECT 'admin','customers','action.address_map.pdf' UNION ALL
    SELECT 'sales_internal','customers','action.address_map.use' UNION ALL
    SELECT 'sales_internal','customers','action.address_map.save' UNION ALL
    SELECT 'sales_internal','customers','action.address_map.delete' UNION ALL
    SELECT 'sales_internal','customers','action.address_map.pdf' UNION ALL
    SELECT 'sales_internal','offers','action.offers.analytics.export' UNION ALL
    SELECT 'sales_internal','offers','action.offers.cooperation.delete' UNION ALL
    SELECT 'sales_internal','offers','action.offers.price_requests.respond' UNION ALL
    SELECT 'sales_internal','offers','action.offers.sales_defaults.apply' UNION ALL
    SELECT 'sales_internal','offers','action.offers.sent_edit.unlock' UNION ALL
    SELECT 'sales_internal','offers','action.offers.trash.restore' UNION ALL
    SELECT 'sales_external','customers','action.address_map.use' UNION ALL
    SELECT 'sales_external','customers','action.address_map.save' UNION ALL
    SELECT 'sales_external','customers','action.address_map.delete' UNION ALL
    SELECT 'sales_external','customers','action.address_map.pdf' UNION ALL
    SELECT 'sales_external','offers','action.offers.cooperation.create' UNION ALL
    SELECT 'sales_external','offers','action.offers.cooperation.delete' UNION ALL
    SELECT 'sales_external','offers','action.offers.documents.remove' UNION ALL
    SELECT 'sales_external','offers','action.offers.price_requests.respond' UNION ALL
    SELECT 'sales_external','offers','action.offers.sales_defaults.apply' UNION ALL
    SELECT 'sales_external','offers','action.offers.sent_edit.unlock' UNION ALL
    SELECT 'sales_external','offers','action.offers.trash.move' UNION ALL
    SELECT 'sales_external','offers','action.offers.trash.restore' UNION ALL
    SELECT 'sales_external','offers','action.offers.trash.view' UNION ALL
    SELECT 'disponent','customers','action.address_map.use' UNION ALL
    SELECT 'disponent','customers','action.address_map.save' UNION ALL
    SELECT 'disponent','customers','action.address_map.delete' UNION ALL
    SELECT 'disponent','customers','action.address_map.pdf' UNION ALL
    SELECT 'disponent','customers','action.customers.addresses.edit' UNION ALL
    SELECT 'disponent','customers','action.customers.contacts.edit' UNION ALL
    SELECT 'disponent','customers','action.customers.create' UNION ALL
    SELECT 'disponent','customers','action.customers.edit' UNION ALL
    SELECT 'disponent','customers','action.customers.master.edit' UNION ALL
    SELECT 'disponent','offers','action.offers.approval.approve' UNION ALL
    SELECT 'disponent','offers','action.offers.approval.reject' UNION ALL
    SELECT 'disponent','offers','action.offers.approval.request' UNION ALL
    SELECT 'disponent','offers','action.offers.approval.view' UNION ALL
    SELECT 'disponent','offers','action.offers.archives.download' UNION ALL
    SELECT 'disponent','offers','action.offers.archives.view' UNION ALL
    SELECT 'disponent','offers','action.offers.cooperation.create' UNION ALL
    SELECT 'disponent','offers','action.offers.cooperation.delete' UNION ALL
    SELECT 'disponent','offers','action.offers.cooperation.open' UNION ALL
    SELECT 'disponent','offers','action.offers.create' UNION ALL
    SELECT 'disponent','offers','action.offers.customer_link.open' UNION ALL
    SELECT 'disponent','offers','action.offers.customer_note.view' UNION ALL
    SELECT 'disponent','offers','action.offers.documents.remove' UNION ALL
    SELECT 'disponent','offers','action.offers.download_log.view' UNION ALL
    SELECT 'disponent','offers','action.offers.duplicate' UNION ALL
    SELECT 'disponent','offers','action.offers.link.send' UNION ALL
    SELECT 'disponent','offers','action.offers.logistics.reuse' UNION ALL
    SELECT 'disponent','offers','action.offers.notes.create' UNION ALL
    SELECT 'disponent','offers','action.offers.operational_data.edit' UNION ALL
    SELECT 'disponent','offers','action.offers.pdf.download' UNION ALL
    SELECT 'disponent','offers','action.offers.pdf.send' UNION ALL
    SELECT 'disponent','offers','action.offers.price_requests.create' UNION ALL
    SELECT 'disponent','offers','action.offers.sales_defaults.apply' UNION ALL
    SELECT 'disponent','offers','action.offers.sent_edit.unlock' UNION ALL
    SELECT 'disponent','offers','action.offers.source_mail.attach' UNION ALL
    SELECT 'disponent','offers','action.offers.status.change' UNION ALL
    SELECT 'disponent','offers','action.offers.version.create'
) x ON x.role_code=r.code
WHERE p.id=1
ON DUPLICATE KEY UPDATE is_allowed=1;

-- W2: Benutzer 19 – Administrator statt Lesender Zugriff (nur bei bestehender Mitgliedschaft)
INSERT IGNORE INTO tenant_user_roles(user_id,tenant_id,role_id)
SELECT m.user_id,m.tenant_id,r.id FROM tenant_operation_primary p
JOIN user_tenant_memberships m ON m.tenant_id=p.tenant_id AND m.user_id=19
JOIN tenant_roles r ON r.tenant_id=p.tenant_id AND r.code='admin'
WHERE p.id=1;

DELETE t FROM tenant_user_roles t
JOIN tenant_operation_primary p ON p.id=1 AND t.tenant_id=p.tenant_id
JOIN tenant_roles r ON r.id=t.role_id AND r.tenant_id=p.tenant_id AND r.code='viewer'
WHERE t.user_id=19
  AND EXISTS(SELECT 1 FROM (SELECT x.user_id FROM tenant_user_roles x JOIN tenant_roles xr ON xr.id=x.role_id AND xr.code='admin' JOIN tenant_operation_primary xp ON xp.id=1 AND x.tenant_id=xp.tenant_id WHERE x.user_id=19) a);

-- W7: Altkarten dem Bestandsmandanten zuordnen
UPDATE customer_address_maps m JOIN tenant_operation_primary p ON p.id=1
SET m.tenant_id=p.tenant_id
WHERE m.tenant_id IS NULL;
