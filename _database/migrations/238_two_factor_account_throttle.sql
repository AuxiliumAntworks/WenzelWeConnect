-- Kontogebundener 2FA-Throttle, der neue Passwort-Login-Sitzungen überdauert.

ALTER TABLE users
    ADD COLUMN two_factor_failed_count INT UNSIGNED NOT NULL DEFAULT 0 AFTER two_factor_confirmed_at,
    ADD COLUMN two_factor_locked_until DATETIME NULL AFTER two_factor_failed_count;
