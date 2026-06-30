# Installation v1388 – Shipping.net-Firmenimport

## 1. Dateien aktualisieren

Das vollständige Paket auf den Server übertragen. Bestehende Konfigurationsdateien und Upload-/Importverzeichnisse entsprechend dem üblichen Deployment-Prozess beibehalten.

## 2. Datenbankmigration ausführen

```sql
_database/migrations/172_shippingnet_company_import_automation.sql
```

Die Migration legt die finalen Importprotokolltabellen an, erweitert die UID-Prüfhistorie, aktualisiert das Shipping.net-Umsatzprofil und ergänzt die Einstellungen für den automatischen Mailbericht.

Die ältere Migration `171_shippingnet_company_import.sql` wird nicht ersetzt, da sie in einzelnen Installationen bereits ausgeführt worden sein kann.

## 3. Importverzeichnis

Standardverzeichnis:

```text
/import/import_sn/
```

Erforderliche Unterverzeichnisse:

```text
/import/import_sn/processing/
/import/import_sn/archive/
/import/import_sn/error/
```

Der PHP-/Webserver-Benutzer benötigt Lese-, Schreib- und Verschieberechte.

## 4. Berichtsempfänger konfigurieren

Im Adminbereich öffnen:

```text
Einstellungen → Shipping.net-Firmenimport
```

Dort:

1. automatische Berichte aktivieren,
2. interne Benutzer auswählen,
3. optionale zusätzliche Empfänger eintragen,
4. Betreffvorlage speichern.

Der eigentliche Versandweg wird weiterhin unter `Einstellungen → Mail` konfiguriert.

## 5. Importablauf

`OrgUnits.csv` und `Shipments.csv` in das Importverzeichnis legen. Der Import kann manuell im Umsatzmodul oder über den bestehenden Revenue-Cron gestartet werden.

Das System verarbeitet `OrgUnits.csv` zuerst, damit die SN-Kundennummern bereits vorhanden sind, bevor `Shipments.csv` zugeordnet wird.

## 6. Verbindliche Importregeln

Ein Unternehmen wird nur automatisch importiert, wenn gleichzeitig gilt:

```text
VATID ist nicht NULL/leer
IsCustomer = 1
Active = 1
```

Weitere Regeln:

- Unternehmen ohne UID werden nur im Bericht aufgeführt und niemals automatisch angelegt.
- Eine UID entspricht genau einem WeConnect-Unternehmen.
- Vorhandene manuelle Unternehmen werden bei passender UID verwendet und nicht überschrieben.
- Nicht zugeordnete zusätzliche SN-Kundennummern erzeugen Projektadressen.
- Projektadressname: `{Stammkundenname} - {SN-Nummer}`.
- Projektadressen kopieren Straße, PLZ, Ort und Land der Hauptadresse.

## 7. Prüfung mit den bereitgestellten Beispieldaten

Analyse von `OrgUnits.csv`:

- 736 Gesamtzeilen
- 489 importfähige Zeilen
- 441 eindeutige UIDs
- 22 UID-Gruppen mit mehreren OrgUnits
- 48 zusätzliche SN-Kundennummern über die Anzahl eindeutiger UIDs hinaus
- 71 Zeilen ohne UID
- 2 Zeilen mit formal ungültiger Platzhalter-UID `ATU000000000`

Bei einem vollständig leeren Kunden-/Zuordnungsbestand und gültigen VIES-Ergebnissen sind daher maximal 441 neue Unternehmen und 48 zusätzliche Projektadressen zu erwarten.

Analyse von `Shipments.csv`:

- 1.000 Umsatzzeilen
- 935 Zeilen: `BusinessPartnerNumber` und `CustomerID` verweisen auf dieselbe OrgUnit
- 3 Zeilen: abweichende informative `CustomerID` bei vorhandener `BusinessPartnerNumber`
- 62 Zeilen: BusinessPartnerNumber ist in der vorliegenden OrgUnits-Datei nicht enthalten

Daher bleibt `BusinessPartnerNumber` der verbindliche Umsatzschlüssel. Abweichende oder fehlende `CustomerID`-Zuordnungen werden als Datenqualitätshinweis behandelt.

## 8. Kontrolle nach dem ersten Lauf

Öffnen:

```text
Umsätze → Firmenimporte
```

Prüfen:

- Anzahl importfähiger Zeilen und eindeutiger UIDs,
- neu angelegte Unternehmen,
- neu angelegte Projektadressen,
- UID-/VIES-Fehler,
- Zuordnungskonflikte,
- Mailstatus und Berichtsempfänger.

Vor dem ersten Produktivlauf wird ein Datenbank-Backup empfohlen.
