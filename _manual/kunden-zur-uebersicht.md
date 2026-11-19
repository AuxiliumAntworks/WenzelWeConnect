# Kundenformular: „Zur Übersicht“ (12.11.2026)

- Nutzerauftrag 12.11.2026: Tippfehler im Rücksprung des Kundenformulars „Zum Übersicht“ → „Zur Übersicht“.
- Geändert: nur die Beschriftung in `app/Views/customers/form.php` (über `page_back_action()`, Position im Seitenkopf, Linkziel und Verhalten unverändert) sowie die Erwartung in `tests/customer_form_sections_browser_test.js`.
- Mandantenumfang: gemeinsame View ohne Mandantenzweig, wirkt für alle Mandanten.
- Prüfung lokal: `php -l`, `node tests/customer_form_sections_browser_test.js` (4 Breiten, 5 Zustände) bestanden.
- Ausgangsstand: Server = lokal = HEAD (Hashabgleich 12.11.2026). Sicherung: `../WeConnect-Sicherungen/20261112-kunden-zur-uebersicht/`.
- Keine Migration. Upload: Dateien laut `kunden-zur-uebersicht-upload.json`.
