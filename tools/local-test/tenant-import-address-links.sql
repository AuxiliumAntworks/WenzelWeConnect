-- Historical source data stays intact; only valid local address references are accepted.
ALTER TABLE shippingnet_company_import_rows
 ADD CONSTRAINT fk_sn_import_rows_customer_address FOREIGN KEY(customer_address_id) REFERENCES customer_addresses(id) ON DELETE RESTRICT ON UPDATE RESTRICT;
