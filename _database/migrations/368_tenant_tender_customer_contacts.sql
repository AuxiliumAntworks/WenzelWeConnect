-- Additive only. Existing primary contacts stay in tenders.customer_contact_id.
-- They are included on read and copied into this ordered association on explicit save.
CREATE TABLE IF NOT EXISTS tenant_tender_customer_contacts (
    tenant_id BIGINT UNSIGNED NOT NULL,
    tender_id BIGINT UNSIGNED NOT NULL,
    contact_id BIGINT UNSIGNED NOT NULL,
    position SMALLINT UNSIGNED NOT NULL,
    PRIMARY KEY(tenant_id,tender_id,contact_id),
    KEY idx_tender_customer_contact_order(tenant_id,tender_id,position)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
