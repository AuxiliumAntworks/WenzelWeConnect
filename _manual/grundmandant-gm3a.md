# Grundmandant GM-3a – keine Wenzel-Werte mehr bei weiteren Mandanten

Stand: 26.11.2026 · **Im Projektordner bereitgestellt, nicht hochgeladen, im Zielsystem nicht geprüft.**
Konzept: `_docs/mandantenfaehigkeit/grundmandant-konzept-2026-11-25.md`, Abschnitt 9, Entscheidung GM3-1. Mandantenumfang: alle weiteren Mandanten, gemeinsamer Code; Wenzel unverändert.

## Änderungen

- **Kundendokumente (Kundenschreiben):** Für weitere Mandanten kommt das Dokumentlayout inkl. Absenderzeile aus ihren Designwerten (eigener Wert vor Grundwert; `TenantDesignParameters::effectiveValues`, `CustomerDocumentService::layoutForDocument`). Briefpapier nur von der anbietenden Firma (`document_letterhead_path`, `document_following_letterhead_path`); ohne Firmenbriefpapier wird ohne Briefpapier gerendert – kein Rückfall auf das Wenzel-Briefpapier. Die Absenderadresse der anbietenden Firma behält Vorrang wie bisher.
- **Lagerarten im Angebotsformular:** `warehouse_logistics_storage_types_text` kommt aus dem Lagerkatalog des Mandanten (`TenantWarehouseCatalogReader`). Wenzel: Katalogwert = bisheriger Wert (live geprüft), keine Änderung.
- **Newsletter-Signatur:** Für weitere Mandanten Firma/Website aus ihren Firmenkontakten (`TenantCompanyContacts`), Logo leer – nicht mehr die Wenzel-Signaturstandards.
- **Lead-Mail (extern), Mailbreite:** für weitere Mandanten aus ihren Newsletter-Einstellungen (Standard 640) statt aus `offer_settings` (Wenzel-Wert ist ebenfalls 640, daher heute ohne sichtbaren Unterschied).

## Befunde (lesend 26.11.2026)

- Die anbietenden Firmen von Global Mind und WeCombi haben keine Absenderadresse und kein Briefpapier; Kundenschreiben dieser Mandanten hätten bisher Wenzel-Absenderzeile und Wenzel-Briefpapier gezeigt. Live gibt es bisher nur Wenzel-Kundenschreiben (8) – das Leck ist nicht eingetreten.
- Angebotsmails: Signatur-Firma/Website/Logo werden bereits durch `TenantCompanyContacts::signatureValues` ersetzt – dort kein Leck (Annahme der Recherche korrigiert).
- Signatur-Tool (eigene Wenzel-Domain) und Monats-UID-Prüfbericht lesen bewusst Wenzel- bzw. Systemwerte (GM3-2/GM3-3, keine Änderung).

## Wirkung / Pflege

- Global Mind und WeCombi zeigen in Kundenschreiben künftig **keine Absenderzeile und kein Briefpapier**, bis sie gepflegt sind: Absenderzeile im Mandantendesign (`customer_document_sender_line`) oder Absenderadresse der anbietenden Firma; Briefpapier an der anbietenden Firma.

## Prüfungen

- `tests/tenant_gm3a_leaks_mariadb_test.php` (neu): Layout/Absender je Mandant, kein Briefpapier-Rückfall, Lagerarten, Newsletter-Signatur; Wenzel unverändert – grün.
- Regression 70 PHP-Tests: keine neuen Fehler (angepasst: `warehouse_catalog_runtime_test`).
- 27 bestehende MariaDB-Tests: Arbeitsstand = Ausgangsstand; 23 davon sind auf der eigenen Testinstanz nicht einrichtbar (nicht aussagekräftig).
- Nicht geprüft: tatsächliche PDF-Darstellung eines Kundenschreibens ohne Briefpapier (Renderer-Durchlauf); die erste Erzeugung bei Global Mind/WeCombi bitte ansehen.

## Upload und Rückweg

- Manifest `_manual/grundmandant-gm3a-upload.json` (5 Laufzeitdateien), keine Migration.
- Sicherung `../WeConnect-Sicherungen/20261126-grundmandant-gm3a/`.
