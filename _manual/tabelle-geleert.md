# Tabellenbaustein: bewusst geleerte Tabelle bleibt leer (10.11.2026)

## Anlass
Angebot 855, Baustein 12989 „Zoll“: Die Tabelle war im Bausteineditor leer gespeichert (`table_rows: []`), im PDF erschienen trotzdem
„Exportzollabfertigung inkl. 3 HS-Codes“, „Importzollabfertigung inkl. 3 HS-Codes“ und „Verrechnung von Auslagen“.

## Ursache (belegt)
- Die Bausteinvorlage `customs.services` (ID 43) enthält diese drei Zeilen als Standardtabelle (`default_data_json.table_rows`, produktiv gelesen).
- Eingabemaske: liest die gespeicherten Instanzdaten (`OfferBlockDataService::instanceData`) – Tabelle leer.
- PDF/Vorschau: `OfferBlockDataService::effectiveInstanceData` (Wenzel-Pfad) bzw. `TenantOfferPdfTable::render` (Mandanten-Pfad) ersetzen eine leere Zeilenliste durch die Vorlagenzeilen. Ein Merker für „bewusst geleert“ fehlte (bei Staffeln gibt es `scale_rows_touched`).

## Änderung (Nutzerentscheidung 10.11.2026: Option 1)
- `OfferBlockEditSaveService`: Wird das Feld „Tabellen-Zeilen“ gespeichert, wird `table_rows_touched=true` in `data_json` gesetzt (bleibt bei späteren Speichervorgängen ohne Tabellenfeld erhalten).
- `OfferBlockDataService`: Merker wird beim Laden erhalten; bei gesetztem Merker keine Vorlagenzeilen mehr (Kopfzeile weiterhin wie bisher).
- `TenantOfferPdfTable`: gleiche Regel im Mandanten-PDF.
- Bestandsbausteine ohne Merker verhalten sich unverändert. Neue Bausteine übernehmen die Vorlagenzeilen weiterhin beim Anlegen.
- Keine Migration, keine Oberflächenänderung.

## Bestand (produktiv gelesen 10.11.2026)
Tabellenbausteine mit leerer Zeilenliste: nur 1 (Zoll, Baustein 12989) von 11 Zoll- und 6 Treibstoff-Tabellen-Instanzen.
Dieser Baustein muss nach dem Upload **einmal gespeichert** werden, damit der Merker gesetzt wird.

## Prüfungen (lokal, isolierte Arbeitskopie)
- Neu: `tests/offer_table_rows_cleared_test.php` (echter Speicherweg auf SQLite: geleert → Wenzel- und Mandanten-PDF leer; erneutes Speichern ohne Tabellenfeld erhält den Merker; eigene Zeilen; unbearbeitete und Bestandsdaten behalten den Vorlagen-Rückgriff). Gegenprobe mit altem Code schlägt fehl.
- Grün: `offer_block_data_service_test`, `tenant_offer_pdf_table_test`, `offer_block_text_roundtrip_test`, `offer_block_previous_save_test`, `offer_framework_agreements_save_test`, `offer_freight_spot_custom_name_save_test`, `offer_svs_prohibited_customer_test`, `offer_mini_table_test`, `offer_customs_service_group_test`, `composer check`.
- Rot, unverändert gegenüber Baseline: `monolith_growth_guard_test` (styles.php), `tenant_offer_pdf_mini_table_parity_test` (Page/font settings).
- Nicht durchgeführt: visuelle PDF-Prüfung im Zielsystem; produktive Abnahme.

## Offen
- Darstellung eines leeren Tabellenbausteins im PDF (bisheriges Verhalten: leere Kopfzeile wird ausgegeben, bei Kopfzeile `[""]` praktisch nur Leerraum) – Nutzerentscheidung ausstehend.

## Sicherung / Rückweg
`../WeConnect-Sicherungen/20261110-tabelle-geleert/` (3 Dateien im Vorzustand, SHA256SUMS, LIESMICH). Alter Code ignoriert gesetzte Merker.
