# Bausteinauswahl: Sortierung und Beschriftung (02.11.2026)

Anlass: Angebot 866 – „Bausteine unsortiert, Überbaustein Logistik-Leistungen fehlt“ (Auswahl „Baustein wählen“).

## Befund (lesend im Produktivstand geprüft)

- `OFFER_SERVICE_GROUPS=1`: „Logistik-Leistungen“ wird bei aktiven Leistungsgruppen bewusst nicht in der Auswahl angeboten (`show.php`, seit 12.10.2026) und entsteht über „Leistungsgruppe hinzufügen“. **Nutzerentscheidung: so belassen.**
- 35 aktive Bausteine; die 80er-Anzeigegrenze der Auswahl greift nicht.
- Die Katalogabfrage las `offer_blocks.structure_area_key` nicht. Drei Bausteine standen deshalb außerhalb der Struktur-Reihenfolge: „Schriftliche Angebotsannahme“ (unter Allgemein statt Kontakt), „Rahmenvereinbarungen“ (am Ende statt unter Allgemein), „Ergänzende Offert- und Übernahmebedingungen für Seefracht“ (unter Seefracht statt Bedingungen).
- Die vorangestellten Standardnummern aus der Bibliothek passen nicht zur Struktur-Reihenfolge (0, 0, 2, 3, 2, …, 5, 18, 34, 32, 17 …) und ließen die Liste unsortiert wirken.

## Änderung (Nutzerentscheidungen 02.11.2026)

- `OfferShowDataService`: Katalogabfrage liest zusätzlich `b.structure_area_key` (über `DatabaseSchema::hasColumn` abgesichert). Die bestehende Sortierung berücksichtigt damit den in der Bibliothek gepflegten Bereich. Keine zusätzliche Abfrage.
- `show.php`: Auswahl zeigt die Standardnummer nicht mehr vor dem Namen; die Nummer bleibt über das Suchfeld auffindbar. Layout, Felder und Abläufe unverändert.
- **Mandantenweg (`TenantOfferBlockCatalog`) bewusst unverändert:** Die Strukturbereiche `contact_acceptance` und `framework_agreements` sind produktiv für keinen Mandanten freigegeben. Würde dort der Bibliotheksbereich gelesen, bräche die Mandanten-Auswahl mit „Strukturregel … nicht freigegeben“ ab. Offener Punkt: Freigaben ergänzen, danach Mandantenweg gleichziehen.

## Prüfungen

- Nachrechnung mit produktivem Katalog und produktiven Strukturregeln: `nachweise/bausteinauswahl-sortierung-20261102/reihenfolge-produktivdaten-vorher.txt` / `-nachher.txt` (nur die drei genannten Bausteine verschieben sich).
- `tests/offer_block_picker_structure_area_test.php` (neu): besteht; schlägt gegen den vorherigen Serverstand fehl.
- `tests/offer_block_picker_label_browser_test.js` (neu, 1440/390 px, kein Überlauf, Nummer suchbar): besteht. Screenshots im Nachweisordner.
- Bestanden: `offer_acceptance_picker_catalog_test.php`, `offer_block_ordering_service_test.php`, `offer_show_new_structure_test.php`, `offer_acceptance_insertion_browser_test.js`.
- Im Ausgangsstand identisch rot (nicht durch diese Änderung): `monolith_growth_guard_test.php` (PDF-`styles.php`), `offer_block_sector_presentation_test.php` (doppelte `page_back_action()`), `tenant_offer_service_group_recovery_browser_test.js` (Vorschau: `$hasHeaderLogo`). Im Recovery-Test wurde nur der Suchbegriff an die neue Beschriftung angepasst.

## Status

Lokal geprüft, vom Nutzer am 02.11.2026 um 15:32 hochgeladen (Server-Prüfsummen = Upload-Dateien) und produktiv abgenommen: Nutzer bestätigt die Ansicht der Auswahl in Angebot 866. Offen bleibt nur der Mandantenweg (fehlende Strukturfreigaben, siehe oben).
