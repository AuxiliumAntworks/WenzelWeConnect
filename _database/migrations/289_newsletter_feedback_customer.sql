-- Aus einer Kampagnen-Rueckmeldung angelegte Unternehmen verknuepfen.

ALTER TABLE newsletter_deliveries
    ADD COLUMN customer_id INT UNSIGNED NULL AFTER feedback_updated_by,
    ADD COLUMN customer_linked_at DATETIME NULL AFTER customer_id,
    ADD COLUMN customer_linked_by INT UNSIGNED NULL AFTER customer_linked_at,
    ADD KEY idx_newsletter_delivery_customer (customer_id,campaign_id),
    ADD CONSTRAINT fk_newsletter_delivery_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL;
