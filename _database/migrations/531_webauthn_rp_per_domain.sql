-- Migration 531: Geräte-Registrierung (WebAuthn) je Mandantendomain
-- Nutzerauftrag 23.11.2026 (alle Mandanten, Entscheidung „Gerät je Domain“): Auf weconnect.wecombi-intermodal.com
-- schlug die Geräte-Registrierung fehl, weil die RP-ID fest weconnect.wenzel-logistics.com war. Künftig gilt die
-- aufgerufene, als Einstiegs- oder Zusatzdomain eingetragene Mandantendomain als RP-ID; jedes Gerät merkt sich seine.
-- Zweck: Spalte rp_id an Geräten und offenen Geräteanträgen.
-- Auswirkung auf Bestandsdaten: keine Datenänderung. Bestehende Geräte und Anträge behalten rp_id = NULL; NULL
-- bedeutet weiterhin die bisherige RP-ID weconnect.wenzel-logistics.com, sie gelten also unverändert dort.
-- Wiederholbar (IF NOT EXISTS), rein additiv; ohne angewendete Migration arbeitet der Code wie bisher.

ALTER TABLE user_webauthn_credentials
    ADD COLUMN IF NOT EXISTS rp_id VARCHAR(253) NULL AFTER registered_ip;

ALTER TABLE device_registration_requests
    ADD COLUMN IF NOT EXISTS rp_id VARCHAR(253) NULL AFTER requested_ip;
