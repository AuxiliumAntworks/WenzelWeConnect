-- v153: Leistungen koennen als "auf Anfrage moeglich" ohne Preisinfo markiert werden.
-- Idempotent: kann gefahrlos mehrfach ausgefuehrt werden.

ALTER TABLE offer_service_options
    MODIFY price_mode ENUM('absolute','percent','on_request') NOT NULL DEFAULT 'absolute';

UPDATE offer_service_options
SET price_value = NULL, updated_at = NOW()
WHERE price_mode = 'on_request';
