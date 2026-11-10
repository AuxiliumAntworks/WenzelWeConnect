-- Nutzerauftrag 10.11.2026: Zahlungsziele im Angebot übersteuern können.
-- Zweck: Je Angebot dürfen Netto-Zahlungsziel, Skontostufen und Fakturenlauf abweichend vom Unternehmensstandard
-- (Mandant-Kunde-Beziehung bzw. Mandanten-Vorbelegung) festgelegt werden (App\Services\OfferPaymentTermsService).
-- payment_override_mode: 'customer' = Unternehmensstandard übernehmen (bisheriges Verhalten), 'custom' = abweichend.
-- payment_override_tiers_json: Liste [{"days":int,"discount_percent":float}], höchstens 10 Stufen.
-- Auswirkung auf Bestandsdaten: keine. Alle Angebote erhalten 'customer' und leere Werte und geben ihre
-- Zahlungsbedingungen unverändert aus. Bereits erzeugte PDFs und erfasste PDF-Stände bleiben unverändert.
-- Wiederholbar: ADD COLUMN IF NOT EXISTS. Nur Spalten mit Standardwert, damit die Sperrzeit kurz bleibt (MariaDB INSTANT).

ALTER TABLE offers
    ADD COLUMN IF NOT EXISTS payment_override_mode VARCHAR(20) NOT NULL DEFAULT 'customer',
    ADD COLUMN IF NOT EXISTS payment_override_net_days SMALLINT UNSIGNED NULL DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS payment_override_invoice_cycle VARCHAR(120) NULL DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS payment_override_tiers_json TEXT NULL DEFAULT NULL;
