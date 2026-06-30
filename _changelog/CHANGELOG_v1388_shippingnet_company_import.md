# v1388 – Automatischer Shipping.net-Firmenimport

## Neu

- Automatische Erkennung und priorisierte Verarbeitung von `OrgUnits.csv` vor `Shipments.csv`.
- Importiert werden ausschließlich Datensätze mit:
  - vorhandener UID (`VATID` nicht `NULL`/leer),
  - `IsCustomer = 1`,
  - `Active = 1`.
- Unternehmen ohne UID werden protokolliert, aber niemals automatisch angelegt.
- Die normalisierte UID ist der Firmenschlüssel. Mehrere OrgUnits derselben UID werden zu einem Unternehmen konsolidiert.
- Bestehende manuell gepflegte Unternehmen werden bei gleicher UID verwendet, aber nicht mit Shipping.net-Stammdaten überschrieben.
- `BusinessPartnerNumber` wird als eindeutige Shipping.net-Kundennummer und Umsatzschlüssel gespeichert.
- `ID` wird als ergänzende OrgUnit-/Adressreferenz gespeichert.
- Die erste SN-Kundennummer kann der Hauptadresse zugeordnet werden. Weitere noch nicht zugeordnete SN-Nummern erzeugen automatisch Projektadressen.
- Automatische Projektadressen übernehmen die Daten der Hauptadresse und heißen:
  - `{Stammkundenname} - {SN-Nummer}`
- Automatisch angelegte Projektadressen werden bei späteren Importen nur dann synchronisiert, wenn sie weiterhin als automatisch erzeugt gekennzeichnet sind. Manuelle Projektadressen werden nicht überschrieben.

## UID-Prüfung und Importbericht

- Formale UID-Prüfung je Länderkennzeichen.
- EU-/VIES-Prüfung mit Prüfcache und technischer Fehlerbehandlung.
- Nicht durch VIES unterstützte Länder werden formal geprüft und als Hinweis ausgewiesen.
- Ungültige UID-Datensätze werden nicht importiert.
- Technische VIES-Ausfälle führen zu einem fehlgeschlagenen Importlauf und ermöglichen eine idempotente Wiederholung.
- Vollständiger Zeilenbericht je OrgUnit mit:
  - Filter-/Ausschlussgrund,
  - UID-Eingabe und normalisierter UID,
  - VIES-Status,
  - SN-Kundennummer,
  - OrgUnit-ID,
  - Zielunternehmen und Projektadresse,
  - Aktion und Fehlermeldung.

## Automatischer Mailbericht

- Neue Einstellung unter `Einstellungen → Shipping.net-Firmenimport`.
- Interne Empfänger werden über aktive Benutzer ausgewählt.
- Zusätzliche E-Mail-Adressen können separat gepflegt werden.
- Wartbare Betreffvorlage mit Platzhaltern.
- Automatischer HTML-Bericht mit vollständigem CSV-Zeilenprotokoll als Anhang.
- Mailfehler rollen den Firmenimport nicht zurück.
- Versandstatus, Empfänger, Versandzeitpunkt und Fehler werden am Importlauf gespeichert.
- Importberichte können in der Detailansicht manuell erneut versendet werden.

## Shipments.csv

- Das Shipping.net-Umsatzprofil ordnet Umsätze primär über `BusinessPartnerNumber` zu.
- `CustomerID` bleibt eine informative OrgUnit-/Adressreferenz und wird zur Plausibilitätsprüfung verwendet.
- Identische, bereits erfolgreich verarbeitete OrgUnits-Dateien werden anhand der SHA-256-Prüfsumme übersprungen.

## Datenbank

Neue Migration:

`_database/migrations/172_shippingnet_company_import_automation.sql`

Die bestehende Migration 171 bleibt aus Kompatibilitätsgründen unverändert.
