ALTER TABLE offers ADD COLUMN expected_revenue DECIMAL(15,2) NULL;
ALTER TABLE offers ADD COLUMN expected_revenue_period VARCHAR(10) NOT NULL DEFAULT 'year';
ALTER TABLE offers ADD COLUMN closing_probability INTEGER NULL;
