# v1366 – Umsätze & Deckungsbeiträge

## Neu

- Eigenständiger Hauptbereich **Umsätze**.
- Quellenneutrale Importarchitektur für Shipping.net und Translogica.
- Automatischer CSV-Import aus `import/import_sn` bzw. `REVENUE_IMPORT_DIR`.
- Administrierbare und versionierte Importprofile für unterschiedliche Dateistrukturen.
- Robuster Tail-Parser für die bereitgestellte Mischdatei mit variabler Spaltenanzahl.
- Idempotenter Upsert über Quelle und externe Umsatz-ID.
- Dateiprüfsumme, Importsperre, Sicherheitswartezeit, Archiv- und Fehlerordner.
- Zuordnung externer SN-/TL-Adressnummern zu Unternehmen und konkreten Kundenadressen.
- Direkte Verwaltung mehrerer externer Nummern je Unternehmen und Adresse in der Kundenakte.
- Manuelle Zuordnung nicht erkannter Nummern mit rückwirkender Aktualisierung.
- Auswertungen nach Quelle, Unternehmen, Adresse, Konzern, Team und Disponent.
- Shipping.net und Translogica separat sowie kumuliert.
- Gleichwertige Darstellung von Umsatz, Kosten, Deckungsbeitrag und DB-Prozent.
- Einzelbuchungsliste und Detailansicht bis zur Quelldatei und Profilversion.
- Datenqualitätswarnungen und vollständige Rohdaten je Buchung.
- Umsatzregister in der Kundenakte.
- Rechte `revenue.view`, `revenue.manage` und `revenue.import`.
- Cron-Endpunkt `/cron/revenue-import` mit administrierbarem Schlüssel.

## Datenbank

Migration erforderlich:

`_database/migrations/164_revenue_import_and_reporting.sql`

## Hinweis

Die bereitgestellte Datei enthält Monatswerte. Wochenansichten werden nur befüllt, wenn ein zukünftiges Importprofil ein Leistungsdatum oder eine Kalenderwoche liefert.
