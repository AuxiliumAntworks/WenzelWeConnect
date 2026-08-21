-- Ansprechpartner werden angebotsweit in offer_contact_assignments gepflegt.
-- Der Ansprechpartner-Baustein speichert nur noch seine Ausgabeauswahl.

ALTER TABLE wenzel_contact_departments
    ADD COLUMN IF NOT EXISTS order_mail_contact_id INT UNSIGNED NULL AFTER sort_order;

-- Vorhandene als Auftragsmail klassifizierte Kontakte werden, soweit eindeutig
-- über department_id zuordenbar, als Abteilungsstandard übernommen.
UPDATE wenzel_contact_departments d
JOIN (
    SELECT wc.department_id, MIN(wc.id) AS contact_id
    FROM wenzel_contacts wc
    JOIN wenzel_contact_roles cr ON cr.id=wc.role_id
    WHERE wc.is_active=1
      AND wc.department_id IS NOT NULL
      AND cr.code IN ('mailbox','booking_mailbox')
      AND TRIM(COALESCE(wc.email,''))<>''
    GROUP BY wc.department_id
) legacy_mail ON legacy_mail.department_id=d.id
SET d.order_mail_contact_id=legacy_mail.contact_id,
    d.updated_at=NOW()
WHERE d.order_mail_contact_id IS NULL;

-- Bestehende Bausteine übernehmen die bisherigen rollenweisen PDF-Schalter.
-- Fehlt für eine Rolle noch eine Zuordnung, bleibt deren Ausgabe standardmäßig an.
UPDATE offer_block_instances obi
SET obi.data_json=JSON_SET(
    CASE WHEN JSON_VALID(obi.data_json) THEN obi.data_json ELSE JSON_OBJECT() END,
    '$.contact_output_roles',
    JSON_OBJECT(
        'processor', IFNULL((SELECT MAX(COALESCE(oca.show_on_pdf,oca.show_on_offer,1)) FROM offer_contact_assignments oca WHERE oca.offer_id=obi.offer_id AND oca.assignment_role='processor'),1),
        'sales', IFNULL((SELECT MAX(COALESCE(oca.show_on_pdf,oca.show_on_offer,1)) FROM offer_contact_assignments oca WHERE oca.offer_id=obi.offer_id AND oca.assignment_role='sales'),1),
        'dispatcher', IFNULL((SELECT MAX(COALESCE(oca.show_on_pdf,oca.show_on_offer,1)) FROM offer_contact_assignments oca WHERE oca.offer_id=obi.offer_id AND oca.assignment_role='dispatcher'),1),
        'area_lead', IFNULL((SELECT MAX(COALESCE(oca.show_on_pdf,oca.show_on_offer,1)) FROM offer_contact_assignments oca WHERE oca.offer_id=obi.offer_id AND oca.assignment_role='area_lead'),1)
    )
)
WHERE obi.block_code='wenzel.contact_persons_placeholder'
  AND (
      NOT JSON_VALID(obi.data_json)
      OR JSON_EXTRACT(obi.data_json,'$.contact_output_roles') IS NULL
  );

-- Fehlende automatisch ableitbare Bereichsleitungen für Altangebote ergänzen.
INSERT INTO offer_contact_assignments
    (offer_id, contact_id, assignment_role, show_on_offer, sort_order, show_on_pdf, created_at)
SELECT DISTINCT
    dispatcher.offer_id,
    area_lead.contact_id,
    'area_lead',
    1,
    100,
    1,
    NOW()
FROM offer_contact_assignments dispatcher
JOIN wenzel_contact_area_roles dispatcher_area
  ON dispatcher_area.contact_id=dispatcher.contact_id
 AND dispatcher_area.role_code='dispatcher'
 AND dispatcher_area.is_active=1
JOIN wenzel_contact_area_roles area_lead
  ON area_lead.area_id=dispatcher_area.area_id
 AND area_lead.role_code='area_lead'
 AND area_lead.is_active=1
WHERE dispatcher.assignment_role='dispatcher'
  AND NOT EXISTS (
      SELECT 1
      FROM offer_contact_assignments existing
      WHERE existing.offer_id=dispatcher.offer_id
        AND existing.contact_id=area_lead.contact_id
        AND existing.assignment_role='area_lead'
  );
