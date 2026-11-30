-- 570_legacy_owner_document_letterhead_to_company.sql
-- Nutzerentscheidung GM-5 (29.11.2026, Kundendokumente Paket 2): Briefe eines Mandanten nehmen ihr Briefpapier nur noch
--   vom Unternehmen. Das bisher in den Einstellungen konfigurierte Brief-Briefpapier (customer_document_letterhead_path,
--   customer_document_following_letterhead_path) des Bestandsmandanten wird an dessen Identitätsunternehmen
--   (tenant_company_identity_assignments) als Dokument-Briefpapier übernommen.
-- Auswirkung auf Bestandsdaten: Nur leere Felder document_letterhead_path / document_following_letterhead_path dieses
--   Unternehmens werden gefüllt (live 29.11.2026: Unternehmen 1, beide leer); vorher gesichert. Die Einstellungen bleiben
--   unverändert gespeichert. Ohne Bestandsmandant, Zuordnung oder Einstellung passiert nichts. Wiederholbar.

UPDATE offer_companies c
JOIN tenant_operation_primary p ON p.id=1
JOIN tenant_company_identity_assignments a ON a.tenant_id=p.tenant_id AND a.company_id=c.id
JOIN offer_settings s ON s.setting_key='customer_document_letterhead_path' AND s.is_active=1 AND COALESCE(s.setting_value,'')<>''
SET c.document_letterhead_path=s.setting_value
WHERE COALESCE(c.document_letterhead_path,'')='';

UPDATE offer_companies c
JOIN tenant_operation_primary p ON p.id=1
JOIN tenant_company_identity_assignments a ON a.tenant_id=p.tenant_id AND a.company_id=c.id
JOIN offer_settings s ON s.setting_key='customer_document_following_letterhead_path' AND s.is_active=1 AND COALESCE(s.setting_value,'')<>''
SET c.document_following_letterhead_path=s.setting_value
WHERE COALESCE(c.document_following_letterhead_path,'')='';
