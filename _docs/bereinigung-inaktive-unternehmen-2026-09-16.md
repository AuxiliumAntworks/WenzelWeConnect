# Bereinigung inaktiver Unternehmen – 16.09.2026

## Auftrag und Umfang

Inaktive Unternehmen auf Verknüpfungen prüfen und ausschließlich Datensätze ohne fachliche Nutzung entfernen. Der Auftraggeber hat ausdrücklich zusätzlich die Löschung ihrer UID-Prüfeinträge, Umsatzdaten und technischen Adressimport-Verknüpfungen einschließlich externer Systemnummern freigegeben.

Ausgangsbestand: 15.439 inaktive, 265 aktive und ein gesperrtes Unternehmen. Die erste Prüfung unter Schutz sämtlicher Import-/UID-Bezüge wurde entsprechend diesen Freigaben erweitert. Ergebnis: 15.019 gelöschte und 420 geschützte inaktive Unternehmen.

## Schutzregeln

Nur `customers.status = 'inactive'`. Unternehmen mit Mutter-/Tochterzuordnungen, Zusatzadressen, verantwortlichem Benutzer, Innen- oder Außendienst bleiben erhalten. Jede vorhandene fachliche Verknüpfung zählt unabhängig von ihrem Status oder Archivierung.

Geprüft werden sämtliche im produktiven Schema gefundenen Kunden-Fremdschlüssel und Kunden-ID-Spalten sowie die polymorphen Außendienst-Änderungsanträge. Geschützt bleiben insbesondere Leads, Angebote, Ausschreibungen, Ansprechpartner, Dokumente, Karten, Portale, Routen, Preisanfragen, Newsletterbezüge, Skontostaffeln, Preislisten, Tags, Datenvervollständigung und Kundenzugänge. Es werden keine Zusatzadressen, Ansprechpartner oder fachlichen Vorgänge kaskadierend gelöscht. Abweichende Kundenzuordnungen zwischen Umsatzdatensatz und externer Systemnummer führen zum Abbruch.

## Sicherung und Ausführung

Sicherung in derselben geschützten Datenbank `wenzel_db`, Tabellenpräfix `zz_cleanup_20260916_`. Die Sicherungen übernehmen die jeweilige Tabellenstruktur und enthalten ausschließlich die zu löschenden Datensätze bzw. die vorherigen betroffenen UID-Prüfläufe. Sie gehören nicht zum operativen Datenbestand. Keine Zugangsdaten oder Kundendatensätze werden in diesem Repository abgelegt.

Die Bereinigung läuft in einer serialisierbaren InnoDB-Transaktion mit aktivierten Fremdschlüsseln, kurzer Sperrwartezeit und Fehler-/Warnungsbehandlung mit Rollback. Vor der Löschung werden die Kandidaten erneut geprüft und vollständig gesichert. Abweichende Kandidatenzahlen, laufende Import-/UID-Jobs, nicht leere Sicherungstabellen, Mengenabweichungen oder verbleibende Referenzen brechen den Vorgang ab. Ein erster vollständiger Durchlauf wird ausdrücklich zurückgerollt. Erst anschließend erfolgt derselbe Ablauf mit Commit.

Das [archivierte SQL](bereinigung-inaktive-unternehmen-2026-09-16.sql) enthält den geprüften Ablauf mit Rollback-Voreinstellung (`@cleanup_apply=0`). Die einmalige Ausführung verwendet ausschließlich für diesen Parameter den Wert `1`. Das Skript ist keine allgemeine Migration und darf nicht ungeprüft wiederverwendet werden; nicht leere Sicherungstabellen sperren die Wiederholung.

Technische Tabellen: `address0_bmd_uid_import_rows`, `company_import_rows`, `customer_external_ids`, `customer_reconciliation_rows`, `customer_system_numbers`, `customer_vat_checks`, `monthly_vat_check_rows`, `mssql_address_completions`, `mssql_address_number_errors`, `revenue_facts`, `shippingnet_company_import_rows`, `shippingnet_orgunit_state`. Umsatzzeilen werden vor ihren externen Systemnummern gelöscht. Übergreifende Importdateien und Laufmetadaten sowie bestehende Auditprotokolle bleiben erhalten; ihre ursprünglichen Importmengen sind historische Angaben.

Betroffene UID-Prüfläufe werden gesichert und ihre Ergebniszähler aus den verbleibenden letzten Ergebnissen pro Kunde neu berechnet. Bei abgeschlossenen Läufen entspricht die Gesamtzahl den verbleibenden geprüften Kunden. Bei abgebrochenen Läufen wird die ursprüngliche Gesamtzahl um die entfernten geprüften Kunden reduziert, mindestens auf die verbleibende Ergebniszahl. Status, Versandstatus und Versandzeit werden nicht verändert; keine Berichte erneut versenden.

Die aktuelle Shipping.net-Datei-Queue wurde lesend kontrolliert: fünf abgeschlossene Aufträge, kein wartender oder laufender Auftrag. Die alte Tabelle `shippingnet_company_import_files` enthält einen historischen `processing`-Eintrag; die aktuelle Anwendung verwendet diese Tabelle nicht mehr für die Verarbeitung. Die Bereinigung ändert diesen historischen Laufstatus nicht.

## Rücknahme

Sicherungstabellen nicht automatisch entfernen. Vor einer Rücknahme aktuelle Zuordnungen und zwischenzeitlich neu angelegte Datensätze prüfen. Zuerst fehlende Unternehmen mit ihren ursprünglichen IDs wiederherstellen, dann externe Systemnummern und übrige gesicherte Kindzeilen, Umsatzzeilen erst nach den externen Systemnummern. Keine bestehenden Zeilen mit `REPLACE` überschreiben und keine Fremdschlüssel deaktivieren. UID-Zähler anschließend aus den tatsächlichen Ergebnissen berechnen; historische Lauf-Sicherungen dienen als Referenz und dürfen neuere Ergebnisse nicht überschreiben.

Neue Importe können aus weiterhin vorhandenen Quelldateien oder externen Systemen erneut Unternehmen anlegen. Diese einmalige Bereinigung ist keine dauerhafte Importsperre.

## Ergebnis

Vollständiger Transaktionstest erfolgreich: `DRY RUN - ROLLED BACK`, Laufzeit laut Datenbank 53,96 Sekunden. Anschließend derselbe Ablauf mit Commit: `APPLIED`, 38,22 Sekunden. Sämtliche Schutz- und Mengenprüfungen bestanden. Auditereignis `customer.inactive_cleanup`, Datenbankzeit `2026-09-16 15:49:36`.

| Gelöschter Datenbestand | Zeilen |
|---|---:|
| Inaktive Unternehmen | 15.019 |
| UID-Einzelprüfungen (`customer_vat_checks`) | 52.901 |
| UID-Laufergebnisse (`monthly_vat_check_rows`) | 48.801 |
| Umsatzdatensätze | 2.817 |
| BMD-UID-Importzeilen | 11.542 |
| Externe Kundenzuordnungen | 8.211 |
| Systemnummern | 2 |
| MSSQL-Adressvervollständigungen | 3.819 |
| MSSQL-Nummernfehler | 15 |
| Alte Shipping.net-Importzeilen | 34 |

In den übrigen freigegebenen technischen Tabellen gab es keine betroffenen Zeilen. Sämtliche entfernten Zeilen sind in den jeweiligen Sicherungstabellen vorhanden. Zusätzlich wurden acht betroffene UID-Prüfläufe vor der Zählerkorrektur gesichert.

Unabhängige lesende Nachkontrolle nach Commit:

- Bestand: **265 aktiv, 420 inaktiv, 1 gesperrt**, insgesamt **686 Unternehmen**.
- Alle 36 geprüften Kunden-ID-Verweise enthalten **keinen Verweis auf die gelöschten Kunden**.
- **Kein weiterer ungeschützter inaktiver Kunde** erfüllt die Löschbedingungen.
- Ergebniszähler der acht betroffenen UID-Läufe stimmen mit den verbliebenen Ergebnissen überein; **keine abweichenden Laufstati**.
- Zeilenzahlen sämtlicher 23 geschützter Fachtabellen sowie die aktiven und gesperrten Kundenbestände wurden innerhalb der Transaktion unverändert bestätigt.
- Vollständige Sicherungsmengen und Auditereignis nach Commit erneut geprüft. Kein Anwendungsdeployment, keine neue Migration und keine Benachrichtigung durch diesen Eingriff.

Schutzgründe der verbliebenen 420 inaktiven Unternehmen (Mehrfachnennungen möglich, daher nicht addieren):

| Verknüpfung | Unternehmen |
|---|---:|
| Außendienst-Zuordnung | 199 |
| Zusatzadressen | 194 |
| Tags | 35 |
| Gehört zu einem Mutterunternehmen | 18 |
| Hat Tochterunternehmen | 8 |
| Ausschreibung | 1 |
| Ansprechpartner | 1 |
| Angebot | 1 |
| Lead | 1 |
