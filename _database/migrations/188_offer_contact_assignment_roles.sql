ALTER TABLE offer_contact_assignments
    MODIFY COLUMN assignment_role ENUM(
        'processor',
        'sales',
        'contact',
        'signature',
        'dispatcher',
        'area_lead',
        'mailbox'
    ) NOT NULL DEFAULT 'contact';

ALTER TABLE offer_contact_assignments
    ADD COLUMN IF NOT EXISTS sort_order INT NOT NULL DEFAULT 100 AFTER show_on_offer;

ALTER TABLE offer_contact_assignments
    ADD COLUMN IF NOT EXISTS show_on_pdf TINYINT(1) NOT NULL DEFAULT 1 AFTER sort_order;

UPDATE offer_contact_assignments
SET show_on_pdf = show_on_offer
WHERE show_on_offer IS NOT NULL;
