# Angebotsprüfung: Bausteinnummer vor dem Titel

Nutzerauftrag 12.11.2026: „Die Bausteinnummer in der Prüfung einblenden.“

## Entscheidungen (12.11.2026)

- Mandantenumfang: alle Mandanten. Gemeinsamer Code ohne Schalter, gilt im Wenzel- und im Mandantenpfad.
- Position: fett vor dem Titel, getrennt durch „ · “, z. B. „3 · Reguläre Frachtkosten falsch eingeordnet“. Layout, Farben und Buttons bleiben unverändert.
- Umfang: alle Prüfpunkte mit Bausteinbezug, also die 10 Meldungen mit Link „Baustein bearbeiten“ bzw. „… ergänzen/vervollständigen“: Tagespreis falsch eingeordnet, Tourangebot unvollständig, Tagespreis ohne Position, Teilladung-/Komplettladung-/weitere Tagespreisposition unvollständig, reguläre Frachtkosten falsch eingeordnet, Pflichtbaustein übersprungen, Pflichtbaustein nicht abgeschlossen, Baustein ohne verwertbaren Inhalt.

## Umsetzung

- `OfferValidationService`: Diese Prüfpunkte tragen zusätzlich `block_id` (Instanz-ID). Prüflogik, Texte und Status sind unverändert.
- `OfferBlockNumberingService::overviewNumbers()` ermittelt die Nummer wie die Spalte „Nr.“ in `offers/show.php`: `display_number`, Logistik- bzw. Kontakt-Unterbausteine als „N.M“. Unnummerierte Bausteine (Deckblatt, Zwischenblatt) bekommen keine Nummer.
- `validation-panel.php` stellt die Nummer vor den Titel. Prüfpunkte ohne Bausteinbezug bleiben unverändert.
- Leistung: keine zusätzliche Datenbankabfrage. Die Nummer wird einmal je Seitenaufruf aus den bereits geladenen Bausteinen berechnet.

## Prüfungen (lokal)

- `php tests/offer_validation_block_number_test.php`: alle Bausteinlinks mit `block_id`, gleiche Nummer wie die Übersicht, Darstellung im Panel.
- `node tests/offer_validation_panel_browser_test.js` (Playwright 1.61.1 außerhalb des Projekts): neuer Fall „block-numbers“ auf Desktop 1280 px und Mobil 390 px, ohne Überbreite, abgeschnittene Texte oder umbrechende Buttons. Die bestehenden Fälle sind grün. Screenshots liegen in `_manual/nachweise/pruefung-bausteinnummer-20261112/`.
- Grün: `offer_validation_service_callback_test.php`, `offer_block_ordering_service_test.php`, `offer_logistics_services_repeatable_test.php`, `offer_show_new_structure_test.php`.
- Rot, aber nicht durch diese Änderung verursacht: `tenant_offer_validation_snapshot_mariadb_test.php` bricht beim Setup ab (`Database::currentPdo()` fehlt, Aufruf in `OfferStatusService`). `monolith_growth_guard_test.php` meldet „Status-/Sperrdienste …“. Beide betreffen parallel geänderte Dateien, die nicht zu diesem Paket gehören.

## Upload

3 Dateien laut `pruefung-bausteinnummer-upload.json`. Keine Migration, keine `.env`-Änderung. Vor der Übergabe stimmte der Serverstand per Hashabgleich mit dem Ausgangsstand überein. Sicherung: `../WeConnect-Sicherungen/20261112-pruefung-bausteinnummer/`.

Offen: produktive Sichtprüfung nach dem Upload an einem Angebot mit Bausteinmeldung.
