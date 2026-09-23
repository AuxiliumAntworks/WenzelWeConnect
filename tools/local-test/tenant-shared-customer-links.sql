-- Shared customers do not need a tenant-specific commercial profile.
-- Existing independent tenant FKs and tenant/offer bindings remain in force.
ALTER TABLE offers DROP FOREIGN KEY fk_offer_customer_relation, ADD CONSTRAINT fk_offer_shared_customer FOREIGN KEY(customer_id) REFERENCES customers(id) ON DELETE RESTRICT ON UPDATE RESTRICT;
ALTER TABLE leads DROP FOREIGN KEY fk_lead_customer_relation, ADD CONSTRAINT fk_lead_shared_customer FOREIGN KEY(customer_id) REFERENCES customers(id) ON DELETE RESTRICT ON UPDATE RESTRICT;
ALTER TABLE tenders DROP FOREIGN KEY fk_tender_customer_relation, ADD CONSTRAINT fk_tender_shared_customer FOREIGN KEY(customer_id) REFERENCES customers(id) ON DELETE RESTRICT ON UPDATE RESTRICT;
ALTER TABLE customer_documents DROP FOREIGN KEY fk_document_customer_relation, ADD CONSTRAINT fk_document_shared_customer FOREIGN KEY(customer_id) REFERENCES customers(id) ON DELETE RESTRICT ON UPDATE RESTRICT;
ALTER TABLE revenue_facts DROP FOREIGN KEY fk_revenue_customer_relation, ADD CONSTRAINT fk_revenue_shared_customer FOREIGN KEY(customer_id) REFERENCES customers(id) ON DELETE RESTRICT ON UPDATE RESTRICT;
