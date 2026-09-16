ALTER TABLE monthly_vat_check_runs
    ADD COLUMN plan_key VARCHAR(64) NULL,
    ADD COLUMN plan_name VARCHAR(160) NULL,
    ADD COLUMN countries_json TEXT NULL,
    ADD COLUMN report_user_ids_json TEXT NULL,
    ADD COLUMN report_extra_emails TEXT NULL,
    ADD INDEX idx_monthly_vat_plan_month (plan_key, run_month, status);
