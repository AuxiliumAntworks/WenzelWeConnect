-- v512: Aufpreisart percent_freight und Mindestwert für Leistungen
-- Idempotent. Runtime-Schema-Ensure ist zusätzlich im Code vorhanden.

ALTER TABLE offer_service_options
    MODIFY price_mode ENUM('absolute','percent','percent_freight','on_request') NOT NULL DEFAULT 'absolute';

ALTER TABLE offer_service_options
    ADD COLUMN IF NOT EXISTS minimum_value DECIMAL(12,2) NULL AFTER price_value;
