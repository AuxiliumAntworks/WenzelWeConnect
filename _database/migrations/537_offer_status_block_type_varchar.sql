-- Nutzerauftrag 23.11.2026 (Gesamtprüfung, Paket 2, alle Mandanten; Entscheidung „Freies Textfeld“):
-- offers.status und offer_blocks.block_type von ENUM auf VARCHAR umstellen.
-- Ursache (live geprüft 23.11.2026): Produktiver sql_mode ist nicht strikt; Werte außerhalb der ENUM-Liste werden
-- ohne Fehler als '' gespeichert. Der aktive Angebotsstatus „Nicht angeboten“ (not_offered) fehlt in offers.status;
-- die Bausteintypen 'content' und 'freight' (OfferBlockCategoryService::deriveType) fehlen in offer_blocks.block_type
-- (33 Bausteine mit block_type='').
-- Zweck: Spalten nehmen alle gepflegten Schlüssel auf (Länge wie offer_statuses.status_key bzw. ausreichend für Typen);
-- Zeichensatz/Sortierung wie bisher (utf8mb4_unicode_ci), NOT NULL und Standardwert unverändert, Index idx_offers_status bleibt.
-- Datenänderung: Die 33 leeren Bausteintypen erhalten den Typ, den die bestehende PHP-Ableitung für genau diesen Baustein
-- liefert (am Produktivbestand 23.11.2026 berechnet); nur wenn block_type noch '' ist und der Code übereinstimmt.
-- Auswirkung auf Bestandsdaten: Vorhandene Status- und Typwerte bleiben unverändert erhalten (ENUM → VARCHAR verlustfrei).
-- Sicherung der betroffenen Zeilen: ../WeConnect-Sicherungen/20261123-gesamtpruefung-paket2/.
-- Wiederholbar: MODIFY auf denselben Typ ist ohne Wirkung; die Updates greifen nur bei block_type=''.
-- Sperrzeit: Tabellenkopie bei kleinen Tabellen (offers ca. 1.000 Zeilen / 2 MB, offer_blocks ca. 54 Zeilen).
SET @p2_lock_wait = @@SESSION.lock_wait_timeout;
SET SESSION lock_wait_timeout = 5;
ALTER TABLE offers MODIFY COLUMN status VARCHAR(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft';
ALTER TABLE offer_blocks MODIFY COLUMN block_type VARCHAR(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'custom';
UPDATE offer_blocks SET block_type = 'content' WHERE id = 1 AND block_type = '' AND code = 'cover.customer';
UPDATE offer_blocks SET block_type = 'content' WHERE id = 2 AND block_type = '' AND code = 'intro.signature';
UPDATE offer_blocks SET block_type = 'freight' WHERE id = 3 AND block_type = '' AND code = 'freight.table';
UPDATE offer_blocks SET block_type = 'freight' WHERE id = 5 AND block_type = '' AND code = 'freight.tariff_matrix';
UPDATE offer_blocks SET block_type = 'content' WHERE id = 27 AND block_type = '' AND code = 'custom.text';
UPDATE offer_blocks SET block_type = 'content' WHERE id = 28 AND block_type = '' AND code = 'custom.scale';
UPDATE offer_blocks SET block_type = 'content' WHERE id = 29 AND block_type = '' AND code = 'custom.table';
UPDATE offer_blocks SET block_type = 'content' WHERE id = 30 AND block_type = '' AND code = 'custom.text.uebermasse';
UPDATE offer_blocks SET block_type = 'content' WHERE id = 31 AND block_type = '' AND code = 'custom.table.treibstoffzuschlaege';
UPDATE offer_blocks SET block_type = 'content' WHERE id = 32 AND block_type = '' AND code = 'custom.text.neuer_freitext';
UPDATE offer_blocks SET block_type = 'content' WHERE id = 33 AND block_type = '' AND code = 'custom.text.lade_entladebedingungen';
UPDATE offer_blocks SET block_type = 'content' WHERE id = 34 AND block_type = '' AND code = 'custom.text.mehrkosten';
UPDATE offer_blocks SET block_type = 'content' WHERE id = 35 AND block_type = '' AND code = 'custom.text.mehrkosten_aut';
UPDATE offer_blocks SET block_type = 'content' WHERE id = 36 AND block_type = '' AND code = 'custom.text.lvs_versicherung';
UPDATE offer_blocks SET block_type = 'content' WHERE id = 37 AND block_type = '' AND code = 'route.destinations';
UPDATE offer_blocks SET block_type = 'content' WHERE id = 38 AND block_type = '' AND code = 'custom.text.offert_uebernahmebedingungen_tagespreise';
UPDATE offer_blocks SET block_type = 'content' WHERE id = 43 AND block_type = '' AND code = 'customs.services';
UPDATE offer_blocks SET block_type = 'freight' WHERE id = 45 AND block_type = '' AND code = 'freight.spot';
UPDATE offer_blocks SET block_type = 'content' WHERE id = 48 AND block_type = '' AND code = 'custom.text.logistik_leistungen';
UPDATE offer_blocks SET block_type = 'content' WHERE id = 49 AND block_type = '' AND code = 'custom.text.kontakt_2';
UPDATE offer_blocks SET block_type = 'content' WHERE id = 51 AND block_type = '' AND code = 'custom.text.test';
UPDATE offer_blocks SET block_type = 'content' WHERE id = 53 AND block_type = '' AND code = 'custom.text.auftragskontakt';
UPDATE offer_blocks SET block_type = 'content' WHERE id = 55 AND block_type = '' AND code = 'intermodal.delivery';
UPDATE offer_blocks SET block_type = 'content' WHERE id = 56 AND block_type = '' AND code = 'custom.text.frachtkosten_ltl_ftl';
UPDATE offer_blocks SET block_type = 'freight' WHERE id = 57 AND block_type = '' AND code = 'freight.tl';
UPDATE offer_blocks SET block_type = 'content' WHERE id = 58 AND block_type = '' AND code = 'logistics.payment_terms';
UPDATE offer_blocks SET block_type = 'content' WHERE id = 60 AND block_type = '' AND code = 'custom.text.offert_und_uebernahmebedingungen_seefracht';
UPDATE offer_blocks SET block_type = 'freight' WHERE id = 61 AND block_type = '' AND code = 'freight.ftl_price_list';
UPDATE offer_blocks SET block_type = 'content' WHERE id = 62 AND block_type = '' AND code = 'custom.text.rahmenvereinbarungen';
UPDATE offer_blocks SET block_type = 'content' WHERE id = 63 AND block_type = '' AND code = 'custom.text.warenruecksendungen';
UPDATE offer_blocks SET block_type = 'content' WHERE id = 65 AND block_type = '' AND code = 'custom.acceptance_signature.annahme';
UPDATE offer_blocks SET block_type = 'content' WHERE id = 66 AND block_type = '' AND code = 'intermodal.cancellation_fees';
UPDATE offer_blocks SET block_type = 'content' WHERE id = 67 AND block_type = '' AND code = 'custom.interleaf.zwischenblatt';
SET SESSION lock_wait_timeout = @p2_lock_wait;
