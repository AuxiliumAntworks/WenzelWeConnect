# Translogica-Abgleich: „Alle“ ohne „Unverändert“ (21.11.2026)

Nutzerauftrag 21.11.2026: „Die unveränderten rausnehmen aus der Übersicht. Die sind importiert und stimmen ja.“ Gilt für alle Mandanten.

## Entscheidung (Nutzer 21.11.2026)

- Die Ergebnisliste unter „Alle“ zeigt keine unveränderten Einträge mehr, und der Zähler an „Alle“ enthält sie nicht.
- Der Button „Unverändert N“ bleibt; dort sind sie weiter abrufbar und durchsuchbar.
- Die Suche unter „Alle“ findet unveränderte Einträge nicht.
- Unverändert bleiben die Zählertabelle je Mandant, der Wochenreport und die Testlauf-Daten.

## Technik

- `TranslogicaSyncRunService::page()`: Ohne Kategorie wird `category <> 'same'` gefiltert. Neuer Rückgabewert `all` (Zähler für „Alle“).
- `translogica-sync.php` zeigt diesen Zähler.
- Keine Migration, keine neue Route.

## Prüfung

- `tests/translogica_sync_run_mariadb_test.php` erweitert: „Alle“ ohne Unveränderte (Liste und Zähler), Kategorie „Unverändert“ abrufbar, Suche. Gegenprobe: Mit dem alten Stand schlägt der Test fehl.
- `translogica_vies_queue_mariadb_test` ist grün.
- Die Kategorie-Leiste wurde gerendert und geprüft.
- Nicht geprüft: Zielsystem.

## Upload

Zwei Dateien laut `translogica-alle-ohne-unveraendert-upload.json`, unabhängig vom Paket `translogica-kontakt-abweichungen`. Sicherung: `../WeConnect-Sicherungen/20261121-translogica-alle-ohne-unveraendert/`.
