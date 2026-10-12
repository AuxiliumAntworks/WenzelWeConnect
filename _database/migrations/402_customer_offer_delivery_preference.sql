-- Gemeinsame Unternehmensstammdaten; NULL erhält die bisherige freie Auswahl.
-- Additiv und wiederholbar, keine Änderung historischer Angebote oder Versanddaten.
SET @customer_offer_delivery_lock_wait_timeout = @@SESSION.lock_wait_timeout;
SET SESSION lock_wait_timeout = 5;
ALTER TABLE customers
    ADD COLUMN IF NOT EXISTS preferred_offer_delivery ENUM('link','pdf') NULL DEFAULT NULL,
    ALGORITHM=INSTANT;
SET SESSION lock_wait_timeout = @customer_offer_delivery_lock_wait_timeout;
