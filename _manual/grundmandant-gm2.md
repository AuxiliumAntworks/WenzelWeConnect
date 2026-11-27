# Grundmandant GM-2 – Startwerte aus dem Grundmandanten

Stand: 26.11.2026 · **Hochgeladen und Migration 552 ausgeführt – lesend bestätigt (Server-Hash, `tenant_base_values` 4 Bereiche ohne Wenzel-Text, Design-Grundwert 5 Felder leer, „wenzel-initial“ nicht angeboten, bestehende Kopien Global Mind/WeCombi den Grundwert-Quellen zugeordnet).** Sichtabnahme „Mandantenfreigaben“ (GlobalMind) am 26.11.2026 per Nutzer-Screenshot: 3/3, 6/6, 4/4, 1/1. Prüfliste zeigt 9 eigene Mailtexte von Global Mind mit „Wenzel“ (Kopien aus S5).
Konzept: `_docs/mandantenfaehigkeit/grundmandant-konzept-2026-11-25.md`, Abschnitt 8 (Feldliste, GM2-1..GM2-5). Mandantenumfang: alle Mandanten, gemeinsamer Code.

## Änderungen

- **Migration 552** (`_database/migrations/552_tenant_base_values.sql`):
  - neue Tabelle `tenant_base_values` (Grundmandant „Mandant 0“), einmalig befüllt aus dem heutigen Wenzel-Stand: `offer_templates` (Standardangebot, Jahresofferte, Tagespreisofferte; Deckblattzeilen `company_line_1/2` leer, GM2-2; ohne Briefpapier), `text_templates` (6), `warehouse_catalog` (Leistungen, Modularten, Einheiten, Lagerarten; Standorte leer), `cooperation_intro`;
  - Design-Grundwert (scope 0): `admin_footer_company_name`, `customer_document_sender_line`, `customer_portal_footer_label/_website_url/_imprint_url` geleert (GM2-1, wirkt sofort für Mandanten ohne eigenen Wert – GM2-3);
  - `tenant_setup_templates.is_offered`; „wenzel-initial“ wird nicht mehr angeboten (GM2-5).
- **`TenantStartValues`:** Quelle ist der Grundmandant (`TenantBaseValues`). Kopiert werden nur Angebotsvorlagen, Textvorlagen, Lagerlogistik und KV-Einleitung; Mailvorlagen und PDF-Design werden geerbt (GM2-4). Keine Freigaben der Wenzel-Jahres-/Tagespreisofferte und keine Briefpapier-Kopie mehr. Bestehende Kopien zählen weiter (gleiche Quellen-ID). Wenzel erhält keine Startwerte. Ohne Migration 552: Startwerte werden bei der Anlage übersprungen (Protokollhinweis), die Seite zeigt keinen Abschnitt.
- **`TenantSetupTemplates`:** listet nur angebotene Vorlagen; die Übernahme einer nicht angebotenen wird abgewiesen.
- **„Mandantenfreigaben“:** Überschrift „Startwerte vom Grundmandanten“, Bestätigungstext nennt die tatsächlich kopierten Bereiche (notwendige Textanpassung).

## Befunde (lesend 26.11.2026)

- Global Mind/WeCombi hatten für 4 der 5 Design-Felder keinen eigenen Wert und erbten Wenzel-Texte. Portal-Fuß wurde bereits ersetzt (V5); die Absenderzeile in Kundendokumenten erschien laut Code nur, wenn die anbietende Firma keine eigene Absenderadresse hat. Nach Migration 552 bleibt sie dann leer.
- Mail-Grundwert ist bereits neutral (Programmstandard) und bleibt unverändert.

## Prüfungen

- `tests/tenant_base_start_values_mariadb_test.php` (neu, Produktivschema der beteiligten Tabellen als Schema-Fixture `tests/support/grundmandant_gm2_schema.sql`): Migration wiederholbar, Grundwerte inkl. Neutralisierung, Design-Grundwert, Einrichtungsvorlage, Startwerte für neuen Mandanten aus dem Grundmandanten, Mail/Design nicht kopiert, keine Freigaben/Briefpapiere, idempotent, bestehende Kopien und Wenzel unverändert – grün.
- `tests/tenant_base_start_values_browser_test.cjs` (neu): Abschnitt auf „Mandantenfreigaben“, Desktop/Mobil – grün (synthetische Daten ohne Wenzel-Bestand: „0 von 0“; Bestätigungstext nur im Code geprüft).
- Bestehend grün (Arbeits- und Ausgangsstand): `tenant_setup_templates_mariadb_test`, `tenant_registry_mariadb_test`, `tenant_setup_templates_controller_test`. `tenant_area_releases_mariadb_test` scheitert auf beiden Ständen gleich (Ausgangsstand).
- `tools/migrate.php migrate --dry-run` gegen eine isolierte Kopie: 552 als offen erkannt.

## Upload, Migration, Rückweg

- Manifest `_manual/grundmandant-gm2-upload.json`: 4 Laufzeitdateien + Migration 552.
- Reihenfolge: Dateien hochladen, danach **Migration 552 einzeln ausführen** (Inhalt der Datei; nicht `tools/migrate.php migrate`, Register produktiv unvollständig). Nach Ausführung lesend prüfen: `SELECT area FROM tenant_base_values` (4 Bereiche), Design scope 0 Felder leer, `is_offered` von „wenzel-initial“ = 0.
- Code vor Migration ist verträglich (Startwerte bis zur Migration ausgesetzt; keine Fehlerseite).
- Sicherung `../WeConnect-Sicherungen/20261126-grundmandant-gm2/` inkl. der vorher gelesenen Datensätze (Design scope 0, Einrichtungsvorlagen) und Rücksicherungs-SQL.

## Offen

- Pflegeoberfläche für die Grundmandant-Vorlagen/-Werte (bisher nur per Migration befüllt).
- GM-3: Wenzel-Altwerte als eigene Mandantenwerte (offer_settings-Aufteilung, Schlüsselliste vorab zur Freigabe).

## Nachtrag 26.11.2026: Mailtexte mit „Wenzel“

- Nutzerentscheidung: die eigenen Mailtext-Felder mit „Wenzel“ bei weiteren Mandanten auf den neutralen Grundwert zurücksetzen – Migration 553 (`_manual/mailtexte-grundwert-upload.json`) ausgeführt und lesend bestätigt (26.11.2026): keine eigenen Mailfelder mit „Wenzel“ mehr bei weiteren Mandanten.

## Korrektur 26.11.2026 (Befund GM-3-Recherche, im Code geprüft)

- Die Aussage oben „die Absenderzeile in Kundendokumenten … bleibt nach Migration 552 leer“ ist **falsch**. Kundendokumente laufen ohne Designkontext (`TenantDesignParameterContext::within` nur für Backend-Layout, Kundenportal, WeMail, Lead-PDF; `TenantBackendDesign.php:27,35-38`). `CustomerDocumentService` liest `customer_document_sender_line` und das übrige Dokumentlayout daher für **alle** Mandanten aus `offer_settings` (Wenzel-Wert), sofern die anbietende Firma keine eigene Absenderadresse hat. Das Leeren der 5 Felder im Design-Grundwert wirkt nur dort, wo der Designkontext gesetzt ist (Portal-Fuß, Backend-Fußzeile); sichtbar hat sich dadurch für Global Mind/WeCombi nichts geändert. Die Absenderzeile wird mit GM-3 behoben.
