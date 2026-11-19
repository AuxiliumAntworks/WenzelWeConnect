-- 513_backfill_missing_migration_effects.sql
-- Nutzerauftrag 18.11.2026: Bei der Ist-Prüfung (_manual/migrationsstatus-produktion.md) festgestellte, nicht
-- angewendete Teile älterer Migrationen nachziehen, soweit sie keine neuen Funktionen auslösen. Alle Mandanten.
-- Bewusst NICHT enthalten (würden Funktionen aktivieren): 064, 085, 289, 303, 384. Ebenfalls nicht: 071, 204/205,
-- 257 (Nutzerentscheidung 18.11.2026: entfällt; Mailvorlagen pflegen die Mandanten selbst).
-- Auswirkung auf Bestandsdaten (Produktivstand 18.11.2026 lesend geprüft):
--   * 046: Beschreibungstext der Einstellung offer_number_year (1 Zeile), Wert unverändert.
--   * 201: country_code 'A' -> 'AT' bei 1 Kunden (id 5690); Adressen: 0 Treffer.
--   * 057: Entfernt die von keinem Code gelesenen Altschlüssel has_ramp/has_forklift/needs_tail_lift aus 40
--     Instanzen von route.destinations. updated_at bleibt bewusst unverändert (keine scheinbare Bearbeitung).
--   * 283: Löschregel fk_newsletter_delivery_recipient CASCADE -> SET NULL (Versandnachweise bleiben beim
--     Neuimport einer Excel-Liste erhalten), fk_newsletter_campaign_list RESTRICT -> SET NULL. Spalten sind NULL-fähig.
--   * 241: Fremdschlüssel der Antworten auf Verbesserungsvorschläge (0 verwaiste Zeilen geprüft).
--   * Struktur ohne Datenänderung: Indizes aus 094, 135, 141, 240, 259; Spalte aus 032 (Standard 32 px; ohne
--     Wirkung, da alle Kontakte signature_height_mm NOT NULL > 0 haben und px nur als Rückfall dient).
-- Wiederholbar: IF [NOT] EXISTS bzw. Bedingungen auf den Vorher-Zustand. Kleine Tabellen, kurze Sperrzeit.
-- Sicherung der betroffenen Datensätze und Tabellendefinitionen: ../WeConnect-Sicherungen/20261118-migrationsnachholung/

SET SESSION lock_wait_timeout = 10;

-- Indizes (094, 135, 141, 240, 259)
ALTER TABLE wenzel_contacts
    ADD INDEX IF NOT EXISTS idx_wenzel_contacts_area (area_id),
    ADD INDEX IF NOT EXISTS idx_wenzel_contacts_role (role_id),
    ADD INDEX IF NOT EXISTS idx_wenzel_contacts_deleted_at (deleted_at);
ALTER TABLE offer_intermodal_geocode_cache ADD INDEX IF NOT EXISTS idx_intermodal_geocode_updated (updated_at);
ALTER TABLE leads ADD INDEX IF NOT EXISTS idx_leads_deleted_at (deleted_at);
ALTER TABLE tender_notes ADD INDEX IF NOT EXISTS idx_tender_notes_updater (updated_by);

-- Spalte aus 032 (Definition unverändert übernommen)
ALTER TABLE wenzel_contacts
    ADD COLUMN IF NOT EXISTS signature_height_px INT UNSIGNED NOT NULL DEFAULT 32 AFTER signature_svg_path;

-- Fremdschlüssel aus 241
ALTER TABLE improvement_suggestion_replies
    ADD CONSTRAINT fk_improvement_suggestion_replies_suggestion
        FOREIGN KEY IF NOT EXISTS (suggestion_id) REFERENCES improvement_suggestions(id) ON DELETE CASCADE;
ALTER TABLE improvement_suggestion_replies
    ADD CONSTRAINT fk_improvement_suggestion_replies_sender
        FOREIGN KEY IF NOT EXISTS (sender_user_id) REFERENCES users(id) ON DELETE SET NULL;

-- Löschregeln aus 283 (getrennte Anweisungen; DROP+ADD desselben Namens in einem ALTER scheitert mit errno 121)
ALTER TABLE newsletter_deliveries DROP FOREIGN KEY IF EXISTS fk_newsletter_delivery_recipient;
ALTER TABLE newsletter_deliveries
    ADD CONSTRAINT fk_newsletter_delivery_recipient
        FOREIGN KEY (recipient_id) REFERENCES newsletter_recipients(id) ON DELETE SET NULL;
ALTER TABLE newsletter_campaigns DROP FOREIGN KEY IF EXISTS fk_newsletter_campaign_list;
ALTER TABLE newsletter_campaigns
    ADD CONSTRAINT fk_newsletter_campaign_list
        FOREIGN KEY (list_id) REFERENCES newsletter_recipient_lists(id) ON DELETE SET NULL;

-- Daten aus 046 (nur wenn noch der Ausgangstext aus 006 steht)
UPDATE offer_settings
SET description='Veraltete Kompatibilitäts-Einstellung. Die Jahreslogik wird ab KAL-018 über offer_number_format gesteuert.',
    updated_at=NOW()
WHERE setting_key='offer_number_year'
  AND description='Jahr als Bestandteil der Angebotsnummer verwenden';

-- Daten aus 201 (Bedingung unverändert)
UPDATE customers
SET country_code='AT', updated_at=NOW()
WHERE UPPER(TRIM(country_code)) IN ('Ö', 'O', 'OE', 'A');
UPDATE customer_addresses
SET country_code='AT', updated_at=NOW()
WHERE UPPER(TRIM(country_code)) IN ('Ö', 'O', 'OE', 'A');

-- Daten aus 057 (nur Instanzen, die die Altschlüssel noch enthalten)
UPDATE offer_block_instances obi
JOIN offer_blocks ob ON ob.id = obi.block_id
SET obi.data_json = JSON_REMOVE(
        obi.data_json,
        '$.destinations.pickup.has_ramp',
        '$.destinations.pickup.has_forklift',
        '$.destinations.pickup.needs_tail_lift',
        '$.destinations.delivery.has_ramp',
        '$.destinations.delivery.has_forklift',
        '$.destinations.delivery.needs_tail_lift'
    ),
    obi.updated_at = obi.updated_at
WHERE ob.code = 'route.destinations'
  AND obi.data_json IS NOT NULL
  AND JSON_VALID(obi.data_json)
  AND JSON_CONTAINS_PATH(obi.data_json, 'one',
        '$.destinations.pickup.has_ramp', '$.destinations.pickup.has_forklift', '$.destinations.pickup.needs_tail_lift',
        '$.destinations.delivery.has_ramp', '$.destinations.delivery.has_forklift', '$.destinations.delivery.needs_tail_lift');
