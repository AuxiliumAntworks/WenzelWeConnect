ALTER TABLE tenders ADD COLUMN expected_revenue DECIMAL(15,2) NULL;
ALTER TABLE tenders ADD COLUMN expected_revenue_period VARCHAR(10) NOT NULL DEFAULT 'year';
ALTER TABLE tenders ADD COLUMN closing_probability INTEGER NULL;
