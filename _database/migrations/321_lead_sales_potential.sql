ALTER TABLE leads ADD COLUMN expected_revenue DECIMAL(15,2) NULL;
ALTER TABLE leads ADD COLUMN expected_revenue_period VARCHAR(10) NOT NULL DEFAULT 'year';
ALTER TABLE leads ADD COLUMN offer_types_json TEXT NULL;
