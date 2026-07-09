CREATE TABLE IF NOT EXISTS european_holidays (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    holiday_year SMALLINT UNSIGNED NOT NULL,
    holiday_date DATE NOT NULL,
    country_code CHAR(2) NOT NULL,
    country_name VARCHAR(120) NOT NULL,
    holiday_name VARCHAR(180) NOT NULL,
    holiday_type VARCHAR(40) NOT NULL DEFAULT 'national',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY uq_european_holiday (holiday_date, country_code, holiday_name),
    KEY idx_european_holiday_date (holiday_date, is_active),
    KEY idx_european_holiday_country_year (country_code, holiday_year, is_active),
    KEY idx_european_holiday_year_date (holiday_year, holiday_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
