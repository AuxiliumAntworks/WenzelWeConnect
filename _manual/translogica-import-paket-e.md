# Translogica-Import Paket E: Stufen „Ändern“ und „VIES abweichend“ (20.11.2026)

Nutzerauftrag 20.11.2026: „Die weiteren Importarten umsetzen“. Gilt für alle Mandanten (gemeinsamer Code, Lauf je Mandant). Grundlage: `_docs/translogica-datenmodell.md` Nr. 21–27, 32, 34 und `_docs/translogica-import-konzept.md`.

## Entscheidungen (Nutzer 20.11.2026)

- **Niederlassungen mit abweichenden Daten:** Translogica überschreibt Name, Name 2, Straße, PLZ, Ort, Land und Matchcode.
- **Abweichende UID bei einem bestehenden Unternehmen** (auch wenn TL keine UID hat): Der Fall kommt in die Prüfliste, also Prüffall mit dem Grund „UID in WeConnect (…) weicht ab“. Der Import ändert die UID nie.
- **Ladedaten wandern mit der Adresse:** Das betrifft Lademittel-Vorgabe, Ladezeiten, Ladezeitplan und Ladehinweis.
  - Bisherige Hauptadresse wird Niederlassung: Ihre Ladedaten gehen an diese Niederlassung.
  - Niederlassung an der VIES-Adresse wird Hauptadresse (Nr. 32): Ihre Ladedaten, Ansprechpartner, TL-/SN-/CAS-Verknüpfungen und Notiz gehen an das Unternehmen, ihre Notiz an die interne Notiz.
  - Angebote, Leads und Umsätze, die auf diese Niederlassung zeigen, zeigen danach auf die Hauptadresse; die Anschrift ist dieselbe. Der Niederlassungsdatensatz entfällt.

## Was die Stufen schreiben

- **Ändern** (bestehendes Unternehmen, ohne Prüfgrund):
  - Name, Name 2 und Matchcode aus TL; Zahlungsziel und Skonto des Mandanten aus TL.
  - Hauptadresse nach Plan:
    - TL am selben Ort: TL-Anschrift wird Hauptadresse.
    - TL an anderem Ort (Nr. 21): Der Sitz bleibt, die TL-Hauptadresse wird Niederlassung + Rechnungsadresse, und die TL-Nummer des Mandanten hängt an dieser Niederlassung (Nr. 22).
  - Neue TL-Niederlassungen werden angelegt, abweichende überschrieben, erkannte mit der TL-Adresse verknüpft.
  - Fehlende Ansprechpartner werden angelegt, vorhandene aufgefüllt.
- **VIES abweichend:**
  - **Bestehendes Unternehmen:** Die VIES-Anschrift wird Hauptadresse, die bisherige Hauptadresse Niederlassung; doppelte Niederlassungen werden zusammengeführt (Nr. 32). Eine vorhandene Niederlassung an der VIES-Adresse wird Hauptadresse. Die TL-Hauptadresse wird, wenn sie von VIES abweicht, Niederlassung + Rechnungsadresse mit TL-Nummer.
  - **Neues Unternehmen:** Name aus TL, Anschrift aus VIES; die TL-Hauptadresse wird Niederlassung + Rechnungsadresse (bei FiBu-Freigabe) mit der TL-Nummer. Weitere TL-Nummern derselben UID im selben Lauf werden Niederlassungen desselben Unternehmens, jeweils mit ihrer Nummer.
- **Schutz wie bei Paket B:**
  - frischer Vergleich je Lauf
  - Felder, die seit dem Vergleich geändert wurden, bleiben und erscheinen als Hinweis
  - eine Transaktion je Unternehmen, Sysadmin-Prüfung live
  - Trockenlauf mit Rollback
  - jede Zeile mit Vor- und Nachwerten im Importprotokoll
- **Zurücknehmen:** Gelöschte Niederlassungen werden mit derselben ID wiederhergestellt. Umgehängte Verweise (Kontakte, TL-/SN-Nummern, Leads, Angebote) zeigen wieder auf sie. Adresse, Ladedaten und Notiz kehren zurück, neu angelegte Unternehmen und Niederlassungen werden entfernt. Was seitdem geändert oder verwendet wurde, bleibt; der Lauf meldet es.

## Bedienung

Im Bereich „Import“ hat die Auswahl „Stufe“ jetzt vier Einträge: Unstrittig, Neu, Ändern, VIES abweichend. „Freigeben“ macht auch Prüffälle dieser Stufen importierbar, nach ihrem Plan. „Sofort importieren“ gibt es für alle Kategorien außer „Unverändert“, für freigegebene Prüffälle und nicht für ausgeschlossene Einträge. In der Ergebnisseite steht die neue Aktion „Niederlassung wird Hauptadresse“.

## Auswertung Testlauf #18 (produktiv, lesend, 20.11.2026)

- **Ändern:** 186 Einträge.
  - Ort/Straße/PLZ aus TL 67/41/3, Name 39, Matchcode 165, Zahlungsziel 174
  - Niederlassung geändert 95, neu 48
  - TL-Hauptadresse als Niederlassung 8
  - UID 3: diese sind jetzt Prüffälle
- **VIES abweichend:** 246 Einträge, davon 183 neue Unternehmen.
  - bisherige Hauptadresse wird Niederlassung: 45
  - Niederlassung wird Hauptadresse: 6 (Plan) bzw. 10 betroffene Datensätze
  - Diese Niederlassungen haben nur die technische CAS-Notiz, keine Ladedaten, keine Angebote, Leads oder Umsätze, 2 Kontakte.

## Technik

- `TranslogicaImportService`:
  - Stufen `change` und `vies`; Einstufung: `change` bzw. `new_vies`.
  - Neue Unternehmen mit VIES-Hauptadresse und gleicher UID bilden eine Gruppe.
  - Die frühere Sonderregel „Ergänzen eines importierten Unternehmens in Stufe Neu“ entfällt; solche Einträge laufen jetzt unter „Ändern“.
- `TranslogicaImportWriter`:
  - `createNewVies()`, `applyChange()`, `promote()`, `numberAtAddress()`, `fillLoading()`.
  - Protokoll und Rücknahme auch für gelöschte Zeilen (`delete` → Wiederherstellung mit Vorwerten) und für Verweise in weiteren Tabellen (Leads, Angebote, Umsätze; ohne Stammdatenprotokoll).
- `TranslogicaSyncComparison`: Abweichende UID ist auch dann Prüffall, wenn TL keine UID hat. Das ändert die Testlauf-Zahlen (3 Fälle von „Ändern“ nach „Prüffall“).
- Keine Migration, keine neue Route.

## Prüfung

- `tests/translogica_import_change_mariadb_test.php` (neu), isolierte MariaDB mit produktiver Tabellenstruktur:
  - Einstufung
  - Trockenlauf ohne Speicherung
  - VIES mit übernommener Niederlassung (Adresse, Ladedaten, Notiz, Kontakt, TL-/SN-Nummer, Lead)
  - neue Unternehmen mit VIES-Hauptadresse und zweiter TL-Nummer
  - „Ändern“ ohne VIES (Name/Adresse, Niederlassung überschrieben und neu, Kontakt an der neuen Niederlassung)
  - TL-Hauptadresse an anderem Ort mit umgehängter TL-Nummer
  - UID unverändert
  - Rücknahme beider Läufe mit vollständiger Wiederherstellung
  - Gegenprobe: Ohne das Löschen der übernommenen Niederlassung schlägt der Test fehl.
- `tests/translogica_import_mariadb_test.php` angepasst und grün, ebenso alle Translogica-Tests und `composer check`.
- Stufenauswahl im Browser auf Desktop und Mobil geprüft.
- **Nicht geprüft:** das Zielsystem und ein Lauf gegen echte Daten. Vor dem ersten echten Lauf je Mandant einen Trockenlauf „Ändern“ und „VIES abweichend“ durchsehen.

## Upload

Gemeinsam mit dem Paket `translogica-import-ergebnisseite` hochladen (gemeinsame Dateien `TranslogicaImportService.php` und `translogica-import-run.php`). Das Manifest `translogica-import-paket-e-upload.json` enthält beide. Keine Migration. Danach einen neuen Testlauf starten (UID-Regel), dann Trockenläufe.

## Sicherung

`../WeConnect-Sicherungen/20261120-translogica-import-paket-e/` (Projektstand vorher; Serverstand der Paket-B/C-Dateien siehe `20261119-translogica-import-bc`).
