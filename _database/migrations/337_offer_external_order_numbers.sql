-- NULL keeps the existing Shipping.net value readable until the first list edit.
ALTER TABLE offers ADD COLUMN external_order_numbers_json LONGTEXT NULL;
