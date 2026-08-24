-- Relationale Herkunft von Newsletter-Systemempfängern dauerhaft erhalten.

ALTER TABLE newsletter_campaigns
    ADD COLUMN system_customer_id INT UNSIGNED NULL AFTER direct_recipients_json,
    ADD COLUMN system_customer_contact_id INT UNSIGNED NULL AFTER system_customer_id,
    ADD COLUMN system_lead_id BIGINT UNSIGNED NULL AFTER system_customer_contact_id,
    ADD KEY idx_newsletter_campaign_system_customer (system_customer_id),
    ADD KEY idx_newsletter_campaign_system_contact (system_customer_contact_id),
    ADD KEY idx_newsletter_campaign_system_lead (system_lead_id),
    ADD CONSTRAINT fk_newsletter_campaign_system_customer FOREIGN KEY (system_customer_id) REFERENCES customers(id) ON DELETE SET NULL,
    ADD CONSTRAINT fk_newsletter_campaign_system_contact FOREIGN KEY (system_customer_contact_id) REFERENCES customer_contacts(id) ON DELETE SET NULL,
    ADD CONSTRAINT fk_newsletter_campaign_system_lead FOREIGN KEY (system_lead_id) REFERENCES leads(id) ON DELETE SET NULL;

UPDATE newsletter_campaigns c
INNER JOIN (
    SELECT LOWER(TRIM(email)) email_key,MIN(id) contact_id
    FROM customer_contacts
    WHERE TRIM(COALESCE(email,''))<>''
    GROUP BY LOWER(TRIM(email))
    HAVING COUNT(*)=1
) matched_contact
    ON matched_contact.email_key=LOWER(TRIM(JSON_UNQUOTE(JSON_EXTRACT(c.direct_recipients_json,'$[0].email'))))
INNER JOIN customer_contacts cc ON cc.id=matched_contact.contact_id
SET c.system_customer_id=cc.customer_id,
    c.system_customer_contact_id=cc.id
WHERE c.recipient_mode='system'
  AND c.system_customer_contact_id IS NULL;

UPDATE newsletter_campaigns c
SET c.system_lead_id=(
    SELECT MAX(l.id)
    FROM leads l
    WHERE l.customer_id=c.system_customer_id
      AND l.customer_contact_id=c.system_customer_contact_id
      AND l.source='company_presentation'
      AND l.created_at<=c.created_at
)
WHERE c.recipient_mode='system'
  AND c.system_lead_id IS NULL
  AND c.system_customer_contact_id IS NOT NULL;
