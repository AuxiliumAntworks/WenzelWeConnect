-- 0 means the shared company main address. Preserve that public contract.
-- Stored generated references enforce real address IDs without changing 0/NULL.
-- Invalid historical IDs abort this ALTER; never silently repair customer access data.
ALTER TABLE customer_request_access_tokens
 ADD pickup_address_reference_id INT UNSIGNED GENERATED ALWAYS AS (NULLIF(pickup_address_id,0)) PERSISTENT,
 ADD delivery_address_reference_id INT UNSIGNED GENERATED ALWAYS AS (NULLIF(delivery_address_id,0)) PERSISTENT,
 ADD CONSTRAINT fk_request_access_pickup_address FOREIGN KEY(pickup_address_reference_id) REFERENCES customer_addresses(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
 ADD CONSTRAINT fk_request_access_delivery_address FOREIGN KEY(delivery_address_reference_id) REFERENCES customer_addresses(id) ON DELETE RESTRICT ON UPDATE RESTRICT;
