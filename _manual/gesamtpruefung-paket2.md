# Gesamtprüfung 23.11.2026 – Paket 2: Angebotsstatus und Bausteintyp als Textfeld

**Status:** bereitgestellt im Projektordner, lokal geprüft. Nicht hochgeladen, Migration 537 nicht ausgeführt, nicht produktiv geprüft.
**Mandantenumfang:** alle Mandanten (gemeinsame Tabellen). **Entscheidung:** „Freies Textfeld“ (Nutzer, 23.11.2026).

## Befund (live geprüft 23.11.2026)
- Produktiver `sql_mode` ist nicht strikt: Werte außerhalb einer ENUM-Liste werden ohne Fehler als `''` gespeichert.
- `offer_blocks.block_type`: 33 Bausteine mit `''` (28 × `content`, 5 × `freight` laut `OfferBlockCategoryService::deriveType`).
- `offers.status`: Der aktive Status „Nicht angeboten“ (`not_offered`) fehlt in der Liste; ein Statuswechsel darauf würde den Status leeren (bisher 0 Angebote betroffen). Neu angelegte Status hätten dasselbe Problem.

## Änderung
- Migration 537: `offers.status` → `VARCHAR(80)` (wie `offer_statuses.status_key`), `offer_blocks.block_type` → `VARCHAR(40)`; Zeichensatz, NOT NULL, Standardwert und Statusindex unverändert. Die 33 Bausteine erhalten den Typ, den die bestehende PHP-Ableitung am Produktivbestand ergibt (je ID und Code abgesichert).
- `OfferFormSaveService`: Der Status aus dem Angebotsformular wird nur übernommen, wenn er in `offer_statuses` gepflegt ist oder dem bisherigen Status entspricht; sonst bleibt der bisherige Status (neu: Entwurf). Bisher fing nur die ENUM-Liste ungültige Werte – still als leer.
- Laufzeitcode, der `offers.status` als ENUM erweitert (`OfferApprovalSchemaService::ensureStatuses`), greift bei VARCHAR nicht mehr; kein Code wertet die Spaltendefinition aus (geprüft).

## Prüfungen (lokal)
- `tests/offer_status_block_type_varchar_mariadb_test.php` (neu): Ausgangsfehler reproduziert, Migration zweimal, Spaltentypen/Default/Index, 33 Bausteine, Schutzfall abweichender Code, gültige Bestandswerte unverändert, `not_offered`/`content` speicherbar, Formularprüfung 6 Fälle.
- Regressionsvergleich alt/neu über 111 Tests (Formular, Status, Bausteintypen): identisch (41 im Ausgangsstand rote Tests unverändert).

## Upload
1. Migration 537 einzeln ausführen. 2. `app/Services/OfferFormSaveService.php` hochladen (Reihenfolge unkritisch).

## Sicherung
`../WeConnect-Sicherungen/20261123-gesamtpruefung-paket2/` (Vorstand der Datei, alle Angebotsstatus, alle Bausteintypen, ENUM-Definitionen, Rückweg im README).

## Offen (Paket 3)
- Baustein 52 (`wenzel.booking_contact_placeholder`) wechselt laufend zwischen `contact` und `custom` (68 Änderungen in 30 Tagen): `OfferContactCatalogService::ensureBookingPlaceholder` überschreibt den Baustein bei Aufrufen, `syncDerivedTypes` korrigiert zurück.
- `offer_documents.offer_status_snapshot` ist `VARCHAR(40)`; Statusschlüssel über 40 Zeichen würden im Dokumentstand gekürzt (derzeit keiner).
