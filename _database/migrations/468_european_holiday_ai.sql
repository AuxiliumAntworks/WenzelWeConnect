CREATE TABLE IF NOT EXISTS european_holiday_ai_state (
    country_code CHAR(2) NOT NULL,
    holiday_year SMALLINT UNSIGNED NOT NULL,
    checked_at DATETIME NULL,
    next_attempt_at DATETIME NOT NULL,
    status VARCHAR(20) NOT NULL,
    PRIMARY KEY (country_code, holiday_year)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS european_holiday_ai_sources (
    holiday_id INT UNSIGNED NOT NULL PRIMARY KEY,
    source_url VARCHAR(2000) NOT NULL,
    checked_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS european_holiday_ai_runs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    country_code CHAR(2) NOT NULL,
    holiday_year SMALLINT UNSIGNED NOT NULL,
    checked_at DATETIME NOT NULL,
    inserted_count SMALLINT UNSIGNED NOT NULL,
    evidence_json MEDIUMTEXT NOT NULL,
    KEY idx_holiday_ai_run (country_code, holiday_year, checked_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
