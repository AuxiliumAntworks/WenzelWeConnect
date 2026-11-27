-- 553_tenant_mail_templates_reset_wenzel_texts.sql
-- Nutzerentscheidung 26.11.2026 (Konzept Grundmandant, nach GM-2): Eigene Mailtexte weiterer Mandanten, die „Wenzel“
-- enthalten (Kopien aus der früheren Startwerte-Übernahme S5), werden auf den neutralen Mail-Grundwert (tenant_id 0)
-- zurückgesetzt: das jeweilige Feld wird aus dem eigenen Satz entfernt, der Mandant erbt danach den Grundwert.
-- Betroffen (lesend 26.11.2026): Global Mind 9, WeCombi 7 Textfelder. Andere eigene Mailtexte, der Grundwert (tenant 0)
-- und der Bestandsmandant (tenant_operation_primary) bleiben unverändert. Keine Empfängeradressen betroffen.
-- Auswirkung auf Bestandsdaten: Entfernen der genannten Felder in tenant_mail_templates (vorher gesichert).
-- Wiederholbar: Bedingung je Feld auf „Wenzel“-Text; zweiter Lauf ändert nichts.
UPDATE tenant_mail_templates m
SET m.values_json = JSON_REMOVE(m.values_json, '$.lead_responsible_update_body'), m.revision = m.revision + 1
WHERE m.tenant_id <> 0
  AND m.tenant_id NOT IN (SELECT p.tenant_id FROM tenant_operation_primary p WHERE p.id = 1)
  AND LOWER(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(m.values_json, '$.lead_responsible_update_body')), '')) LIKE '%wenzel%';
UPDATE tenant_mail_templates m
SET m.values_json = JSON_REMOVE(m.values_json, '$.offer_approval_granted_body'), m.revision = m.revision + 1
WHERE m.tenant_id <> 0
  AND m.tenant_id NOT IN (SELECT p.tenant_id FROM tenant_operation_primary p WHERE p.id = 1)
  AND LOWER(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(m.values_json, '$.offer_approval_granted_body')), '')) LIKE '%wenzel%';
UPDATE tenant_mail_templates m
SET m.values_json = JSON_REMOVE(m.values_json, '$.offer_customer_reminder_body'), m.revision = m.revision + 1
WHERE m.tenant_id <> 0
  AND m.tenant_id NOT IN (SELECT p.tenant_id FROM tenant_operation_primary p WHERE p.id = 1)
  AND LOWER(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(m.values_json, '$.offer_customer_reminder_body')), '')) LIKE '%wenzel%';
UPDATE tenant_mail_templates m
SET m.values_json = JSON_REMOVE(m.values_json, '$.offer_sales_reminder_body'), m.revision = m.revision + 1
WHERE m.tenant_id <> 0
  AND m.tenant_id NOT IN (SELECT p.tenant_id FROM tenant_operation_primary p WHERE p.id = 1)
  AND LOWER(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(m.values_json, '$.offer_sales_reminder_body')), '')) LIKE '%wenzel%';
UPDATE tenant_mail_templates m
SET m.values_json = JSON_REMOVE(m.values_json, '$.public_request_customer_subject'), m.revision = m.revision + 1
WHERE m.tenant_id <> 0
  AND m.tenant_id NOT IN (SELECT p.tenant_id FROM tenant_operation_primary p WHERE p.id = 1)
  AND LOWER(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(m.values_json, '$.public_request_customer_subject')), '')) LIKE '%wenzel%';
UPDATE tenant_mail_templates m
SET m.values_json = JSON_REMOVE(m.values_json, '$.system_mail_template_eyebrow'), m.revision = m.revision + 1
WHERE m.tenant_id <> 0
  AND m.tenant_id NOT IN (SELECT p.tenant_id FROM tenant_operation_primary p WHERE p.id = 1)
  AND LOWER(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(m.values_json, '$.system_mail_template_eyebrow')), '')) LIKE '%wenzel%';
UPDATE tenant_mail_templates m
SET m.values_json = JSON_REMOVE(m.values_json, '$.user_invitation_mail_body'), m.revision = m.revision + 1
WHERE m.tenant_id <> 0
  AND m.tenant_id NOT IN (SELECT p.tenant_id FROM tenant_operation_primary p WHERE p.id = 1)
  AND LOWER(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(m.values_json, '$.user_invitation_mail_body')), '')) LIKE '%wenzel%';
UPDATE tenant_mail_templates m
SET m.values_json = JSON_REMOVE(m.values_json, '$.user_invitation_mail_eyebrow'), m.revision = m.revision + 1
WHERE m.tenant_id <> 0
  AND m.tenant_id NOT IN (SELECT p.tenant_id FROM tenant_operation_primary p WHERE p.id = 1)
  AND LOWER(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(m.values_json, '$.user_invitation_mail_eyebrow')), '')) LIKE '%wenzel%';
UPDATE tenant_mail_templates m
SET m.values_json = JSON_REMOVE(m.values_json, '$.user_invitation_mail_subject'), m.revision = m.revision + 1
WHERE m.tenant_id <> 0
  AND m.tenant_id NOT IN (SELECT p.tenant_id FROM tenant_operation_primary p WHERE p.id = 1)
  AND LOWER(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(m.values_json, '$.user_invitation_mail_subject')), '')) LIKE '%wenzel%';
