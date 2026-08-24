ALTER TABLE newsletter_recipients
    ADD COLUMN custom_fields_json LONGTEXT NULL AFTER department;

ALTER TABLE newsletter_deliveries
    ADD COLUMN custom_fields_json LONGTEXT NULL AFTER company_name;

