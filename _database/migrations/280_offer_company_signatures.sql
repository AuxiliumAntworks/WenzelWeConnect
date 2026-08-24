ALTER TABLE offer_companies
    ADD COLUMN signature_website_url VARCHAR(500) NULL AFTER sender_address,
    ADD COLUMN signature_logo_url VARCHAR(500) NULL AFTER signature_website_url,
    ADD COLUMN signature_address VARCHAR(500) NULL AFTER signature_logo_url,
    ADD COLUMN signature_extra TEXT NULL AFTER signature_address;

