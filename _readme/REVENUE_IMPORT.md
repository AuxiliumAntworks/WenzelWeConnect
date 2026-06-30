# Umsätze & Deckungsbeiträge – Import und Auswertung (v1368)

## Zweck

Das Modul importiert Umsatzdaten aus Shipping.net und Translogica in ein gemeinsames, quellenneutrales Datenmodell. Umsatz, Kosten und Deckungsbeitrag werden je Quelle getrennt und kumuliert dargestellt.

## Installation

1. Migration ausführen:

   `_database/migrations/164_revenue_import_and_reporting.sql`

2. Schreibrechte für das Importverzeichnis sicherstellen:

   `import/import_sn`

   Unterordner werden automatisch angelegt:

   - `processing`
   - `archive/YYYY/MM`
   - `error`

3. Optional in `.env` ein abweichendes Verzeichnis setzen:

   `REVENUE_IMPORT_DIR=/absoluter/pfad/import/import_sn`

4. Unter **Umsätze → Importläufe** einen Cron-Schlüssel mit mindestens 24 Zeichen speichern.

5. Cronjob einrichten, empfohlen alle 15 Minuten:

   `GET /cron/revenue-import?key=<CRON-SCHLUESSEL>`

## Sicherheits- und Betriebslogik

- Dateien werden erst verarbeitet, wenn sie mindestens 60 Sekunden alt sind. Anpassbar über `REVENUE_IMPORT_MIN_AGE_SECONDS`.
- Eine Dateisperre verhindert parallele Importläufe.
- Die SHA-256-Prüfsumme verhindert den doppelten Import derselben Datei.
- `source + external_revenue_id` verhindert doppelte Buchungen und ermöglicht Upserts.
- Erfolgreiche Dateien werden archiviert; fehlgeschlagene oder unbekannte Strukturen landen im Fehlerordner.
- Unbekannte Dateistrukturen werden niemals ungeprüft importiert.
- Standardmäßig wird eine Datei abgebrochen, wenn mehr als 5 % der Datenzeilen fehlerhaft sind. Je Profil kann `max_error_ratio` in den Erkennungsregeln abweichend gesetzt werden.

## Importprofile

Unter **Umsätze → Importprofile** können beliebig viele Versionen für Shipping.net und Translogica verwaltet werden.

Unterstützte Parser:

- Kopfzeilen-Mapping
- letzte N stabile Fachspalten

Je Profil werden Dateimuster, Quelle, Trennzeichen, Encoding, Spaltenmapping, Pflichtfelder und Erkennungsregeln definiert. Ein Testlauf zeigt bis zu zehn normalisierte Datensätze, ohne Daten zu speichern.

Das mitgelieferte Standardprofil verarbeitet die analysierte Datei `S_UMSATZ*.csv`, obwohl technische Binärfelder am Zeilenanfang zu einer variablen Spaltenanzahl führen. Verwendet werden die stabilen 14 Fachspalten am Zeilenende.

## Zuordnung zu Kunden und Adressen

Die Zuordnung erfolgt ausschließlich über externe Adressnummern:

- Shipping.net: Shipping.net-Adressnummer
- Translogica: Translogica-Adressnummer

Ein Unternehmen kann mehrere Nummern je Quelle besitzen. Jede Nummer kann einer konkreten Kundenadresse oder der Hauptadresse zugeordnet werden.

Nicht zuordenbare Buchungen werden vollständig importiert und unter **Umsätze → Zuordnungen** gruppiert. Nach einer manuellen Zuordnung werden alle historischen Buchungen derselben externen Nummer aktualisiert.

Externe Shipping.net-/Translogica-Nummern können außerdem in der Kundenakte unter **Umsätze → Externe Nummern** vorab angelegt, einer konkreten Adresse zugeordnet und wieder deaktiviert werden. Doppelte Zuordnungen zu verschiedenen Unternehmen werden blockiert.

## Auswertungen

Verfügbare Ebenen:

- gesamter Datenbestand
- Unternehmen
- Kundenadresse/externe Adressnummer
- Konzern über die bestehende Unternehmenshierarchie
- Team
- Disponent
- einzelne Buchung

Kennzahlen:

- Umsatz
- Kosten
- Deckungsbeitrag absolut
- Deckungsbeitrag in Prozent

Der kumulierte DB-Prozentsatz wird immer berechnet als:

`Summe Deckungsbeitrag / Summe Umsatz × 100`

Einzelprozentsätze werden nicht gemittelt.

## Zeiträume

- Monat
- Quartal
- Halbjahr
- Jahr
- benutzerdefinierter Zeitraum
- Woche, sobald ein Importprofil `service_date` oder `calendar_week` liefert

Die analysierte Ausgangsdatei enthält Monatswerte. Deshalb liefert sie keine belastbaren Wochenumsätze.

## Datenqualität

Warnungen werden unter anderem erzeugt bei:

- importierter DB weicht von `Umsatz - Kosten` ab
- importierter DB-Prozentsatz weicht von der Berechnung ab
- zukünftige Periode
- negativer Umsatz
- negativer Deckungsbeitrag

Jede Buchung enthält die vollständigen Rohdaten sowie die Zuordnung zur Importdatei, zum Importlauf und zur verwendeten Profilversion.


## SQL-Kompatibilität v1367

Das Fehlerprotokoll verwendet die Spalte `source_row_number`. Der frühere Name `row_number` kollidiert in MySQL/MariaDB mit der Fensterfunktion `ROW_NUMBER` und darf nicht verwendet werden. Wenn Migration 164 bereits bis zu diesem Fehler ausgeführt wurde, kann die korrigierte Migration vollständig erneut gestartet werden; die zuvor erzeugten Tabellen verwenden `CREATE TABLE IF NOT EXISTS`.


## Laufzeit- und Diagnosekorrektur v1368

- CSV-Steuerzeichen aus Importprofilen werden auf exakt ein Byte normalisiert.
- Der Umsatzimport hebt das normale Web-Laufzeitlimit fuer die Dauer des Imports auf.
- Aktive Shipping.net-/Translogica-Zuordnungen werden einmalig vorgeladen statt pro externer Nummer einzeln abgefragt.
- Bis zu 500 konkrete Zeilenfehler bleiben auch bei einem abgebrochenen Import sichtbar.
- Die erste technische Fehlerursache wird gemeinsam mit der REV-Referenz angezeigt.
- Fuer einen Ersttest wird eine kleine Datei mit etwa 100 Buchungen empfohlen; danach kann die Gesamtdatenmenge importiert werden.
