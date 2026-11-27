# Translogica-Import: Skonto trotz Frist ≥ Netto-Zahlungsziel, interne Notiz (20.11.2026)

Nutzerauftrag 20.11.2026: „Skonto trotzdem importieren, Notiz zur Firma eintragen“. Anlass: 6 Firmen aus Testlauf #19 wurden nicht importiert („Skonto: Jede Skontofrist muss vor dem Netto-Zahlungsziel liegen.“), Liste in `../WeConnect-Auswertungen/translogica-skontofehler-20261120.xlsx`.

## Entscheidungen (Nutzer 20.11.2026)

- Gilt für alle Mandanten.
- Die Prüfregel „Skontofrist vor dem Netto-Zahlungsziel“ entfällt überall: Unternehmensformular (Zahlungsziel je Mandant), Zahlungsziel je Angebot und Import. Die übrigen Skonto-Prüfungen bleiben (Tage 0–3650, Prozentsatz > 0 und ≤ 100, aufsteigende Fristen, sinkende Prozentsätze, höchstens 10 Stufen).
- Der Import übernimmt solche Werte und trägt in die „Interne Notiz“ des Unternehmens (gilt je Unternehmen, in allen Mandanten sichtbar) ein: „Translogica-Import 20.11.2026 (Wenzel): Skonto 14 Tage 3 % liegt nicht vor dem Netto-Zahlungsziel 14 Tage – bitte in Translogica und WeConnect prüfen.“

## Verhalten

- Die Notiz wird an eine vorhandene interne Notiz angehängt, nicht doppelt bei Wiederholung. Sie steht im Importprotokoll; „Zurücknehmen“ entfernt sie mit dem Zahlungsziel. Das Lauf-Ergebnis zeigt „Interne Notiz: …“ und den Hinweis „… als interne Notiz vermerkt“.
- Bereits gespeicherte Zahlungsziele, Angebote und PDFs bleiben unverändert. Die Anzeige lautet z. B. „3 % Skonto in 14 Tagen, netto 14 Tage“.

## Technik

- `CustomerPaymentTermsService::tiersFromInput()`: Prüfung `Skontofrist >= Netto` entfernt.
- `TranslogicaImportWriter::noteLateDiscount()` nach dem Speichern des Zahlungsziels; `translogica-import-run.php`: Feldbezeichnung „Interne Notiz“.
- Keine Migration, keine neue Route.

## Prüfung

- Lokal grün: `translogica_import_mariadb_test.php` mit neuem Fall Skonto 14 Tage = Netto 14 Tage (Zahlungsziel, Notiztext, Ergebnis-Hinweis, Protokoll). Gegenprobe: Mit der alten Regel schlägt der Test fehl.
- Ebenfalls grün: `translogica_import_change_mariadb_test.php`, `customer_payment_terms_service_test.php` (frühere Fehlerfälle 30/30, 31/30, 0/0 jetzt zulässig), `offer_payment_terms_override_test.php`, `tenant_customer_payment_form_test.php`, `offer_payment_terms_field_browser_test.js`, übrige Zahlungsziel- und Translogica-Tests sowie `composer check`.
- Testfälle, die die alte Regel als Fehlerauslöser nutzten, verwenden jetzt Prozentsatz 0.
- Rot schon im Ausgangsstand, aus Umgebungsgründen: `annual_intro_payment_settings_mariadb_test`, `tenant_customer_payment_mariadb_test`, `tenant_offer_pdf_payment_terms_test`.
- **Nicht ausgeführt:**
  - `customer_payment_tenancy_browser_test.js` (braucht einen vorbereiteten lokalen Webserver)
  - Zielsystem
  - Lauf gegen echte Daten

## Upload

Siehe `translogica-skonto-notiz-upload.json`: 3 Dateien, keine Migration. Danach je Mandant (Wenzel, GlobalMind) einen Trockenlauf „Neu“ starten, dann den Import.

## Sicherung

`../WeConnect-Sicherungen/20261120-translogica-skonto-notiz/`: Projektstand vorher, Serverstand der 3 Uploaddateien per Hash gleich.
