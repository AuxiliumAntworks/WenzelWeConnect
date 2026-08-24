ALTER TABLE offer_companies
    ADD COLUMN signature_phone VARCHAR(100) NULL AFTER signature_extra,
    ADD COLUMN signature_uid VARCHAR(100) NULL AFTER signature_phone,
    ADD COLUMN signature_company_register VARCHAR(190) NULL AFTER signature_uid,
    ADD COLUMN signature_court VARCHAR(190) NULL AFTER signature_company_register,
    ADD COLUMN signature_legal_notes TEXT NULL AFTER signature_court,
    ADD COLUMN signature_certifications TEXT NULL AFTER signature_legal_notes;

