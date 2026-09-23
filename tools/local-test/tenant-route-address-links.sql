-- Preserve shared route endpoints. Missing/invalid historical IDs abort migration.
ALTER TABLE customer_routes
 ADD CONSTRAINT fk_customer_routes_sender_address FOREIGN KEY(sender_customer_address_id) REFERENCES customer_addresses(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
 ADD CONSTRAINT fk_customer_routes_recipient_address FOREIGN KEY(recipient_customer_address_id) REFERENCES customer_addresses(id) ON DELETE RESTRICT ON UPDATE RESTRICT;
