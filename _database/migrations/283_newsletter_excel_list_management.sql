-- Excel-Empfängerlisten bearbeitbar/löschbar machen, ohne Versandhistorie oder Queue zu verlieren.

ALTER TABLE newsletter_recipient_lists
    ADD COLUMN archived_at DATETIME NULL AFTER updated_at,
    ADD KEY idx_newsletter_lists_archived (archived_at);

ALTER TABLE newsletter_deliveries
    ADD COLUMN country_code VARCHAR(8) NULL AFTER company_name,
    ADD COLUMN language_code VARCHAR(8) NULL AFTER country_code,
    ADD COLUMN department VARCHAR(150) NULL AFTER language_code;

UPDATE newsletter_deliveries d
INNER JOIN newsletter_recipients r ON r.id=d.recipient_id
SET d.country_code=r.country_code,
    d.language_code=r.language_code,
    d.department=r.department,
    d.custom_fields_json=COALESCE(d.custom_fields_json,r.custom_fields_json)
WHERE d.recipient_id IS NOT NULL;

ALTER TABLE newsletter_deliveries
    DROP FOREIGN KEY fk_newsletter_delivery_recipient,
    ADD CONSTRAINT fk_newsletter_delivery_recipient
        FOREIGN KEY (recipient_id) REFERENCES newsletter_recipients(id) ON DELETE SET NULL;

ALTER TABLE newsletter_campaigns
    DROP FOREIGN KEY fk_newsletter_campaign_list,
    ADD CONSTRAINT fk_newsletter_campaign_list
        FOREIGN KEY (list_id) REFERENCES newsletter_recipient_lists(id) ON DELETE SET NULL;
