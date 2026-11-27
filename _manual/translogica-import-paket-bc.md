# Translogica-Import Paket B und C: Import-Dienst und Oberfläche (19.11.2026)

Nutzerauftrag 19.11.2026: „B und C bauen“. Gilt für alle Mandanten. Konzept: `_docs/translogica-import-konzept.md`.

## Entscheidungen (Nutzer 19.11.2026)

- **Stufen:** zuerst nur „Unstrittig“ und „Neu“, dazu die Aktionen je Datensatz. „Ändern“ und „VIES abweichend“ kommen als eigenes Paket (Adressumbau, Niederlassung ↔ Hauptadresse).
- **Ansprechpartner bei vorhandenen Unternehmen:** Fehlende Personen werden angelegt, vorhandene aufgefüllt (Telefon 2 / E-Mail 2 / Notiz wie im Testlauf angezeigt). Kontakte ohne Name und E-Mail werden nicht angelegt.
- **„Anzahl“:** Reihenfolge der Ergebnisliste (Name, dann TL-Nummer). Weitere TL-Nummern derselben UID gehören zum Unternehmen und laufen mit.
- **„Freigeben“:** erlaubt den Import nach Plan trotz Prüfgrund, im nächsten Lauf der passenden Stufe oder über „Sofort importieren“. Ohne vollständigen Plan (z. B. keine eindeutige Hauptadresse) bleiben nur „Zuordnen“ oder „Ausschließen“.
- **Zurücknehmen neuer Unternehmen:** Sie werden vollständig gelöscht, einschließlich der vom Import erzeugten Einträge im Mandanten-Änderungsprotokoll (`customer_tenant_audit`, per Fremdschlüssel an das Zahlungsziel gebunden). Wird ein Unternehmen inzwischen verwendet (Angebote, Ausschreibungen, Leads, Dokumente, Umsätze u. a.) oder wurde es nach dem Import ergänzt, bleibt es erhalten, und die Rücknahme meldet das. Anlage und Rücknahme stehen dauerhaft im Importprotokoll, im Audit-Log und im Stammdatenprotokoll.
- Bereits vorher festgelegt und umgesetzt: Hauptkundennummer aus der WeConnect-Serie, Kundenbetreuer leer, Kundenart aus TL (Firma, Intercompany, Privatperson), Name und Zahlungsziel/Skonto aus TL, Layout des Bereichs „Import“ und Position der Aktionen (Detailzeile oben, Badge in der Übersicht).

## Bedienung

**Einstellungen → Translogica-Abgleich → Bereich „Import“** (nur aktive Sysadmins):

1. Stufe, Mandant und optional die Anzahl wählen.
2. **Trockenlauf:** Er führt dieselben Schritte aus und rollt jede Transaktion zurück. Die Zahlen und das Ergebnis je Datensatz entsprechen dem echten Lauf. Gespeichert wird nichts, auch keine Kundennummer.
3. **Import starten:** nach Bestätigung. Der Lauf wartet auf den Hintergrund-Worker (minütlich), die Seite aktualisiert sich nach dem Ende.
4. **Letzte Import-Läufe:** Status, Zahlen, „Ergebnis“ (Liste je TL-Nummer mit Aktionen, Hinweisen und Fehlern) und „Zurücknehmen“ (nach Bestätigung).

**Detailzeile eines Eintrags**, oben:
- Freigeben
- Ausschließen
- Aufheben der Entscheidung
- Sofort importieren (nur wenn in dieser Ausbaustufe importierbar)
- Zuordnen zu Unternehmen (Livesuche)

Die Entscheidung gilt je Mandant und TL-Nummer, bis sie aufgehoben wird. In der Übersichtszeile steht sie als Badge neben der Kategorie. Die Hinweiszeile bei „Unstrittig“ lautet jetzt „Regel: ohne Prüfung (VIES-Schreibweise, Auffüllen, Name/Zahlung aus TL)“.

## Was der Import schreibt

- **Neu:**
  - Unternehmen mit Name, Name 2, Adresse (VIES-Schreibweise, sonst TL), UID, Kundenart, Matchcode und Rechnungsadresse (bei FiBu-Freigabe). Quelle ist `import`, Audit-Log `customer.created` mit Quelle „Translogica-Import“.
  - TL-Nummer des Mandanten an der Hauptadresse.
  - TL-Niederlassungen als Niederlassung, verknüpft über die TL-Adress-ID ohne Nummer, weil eine TL-Nummer je Mandant nur an einer Adresse aktiv sein darf.
  - Ansprechpartner sowie Zahlungsziel und Skonto des Mandanten. Der Bestandsmandant erhält die gespiegelte Beziehungszeile wie beim Anlegen im Formular.
  - Weitere TL-Nummern derselben UID werden Niederlassungen des Unternehmens, mit ihrer TL-Nummer an dieser Niederlassung (Entscheidung Nr. 22).
- **Unstrittig:**
  - Name, Matchcode sowie Zahlungsziel und Skonto aus TL.
  - Adress-Schreibweise nach VIES.
  - Leere Felder (Name 2, UID, TL-Nummer, Rechnungsadresse) werden aufgefüllt.
  - Matchcode der Niederlassungen, Verknüpfung erkannter Niederlassungen.
  - Ansprechpartner anlegen bzw. auffüllen.
- **Gleiche UID in einem weiteren Mandanten:** Es entsteht kein zweites Unternehmen. Mit VIES-Adresse ist der Datensatz „Unstrittig“. Ohne VIES-Adresse ergänzt die Stufe „Neu“ TL-Nummer, Zahlungsziel und Ansprechpartner, sofern ein früherer Import das Unternehmen angelegt hat und sonst nur Schreibweise oder Auffüllen abweicht.
- **Schutz:**
  - Jeder Lauf liest Translogica und WeConnect frisch und vergleicht neu.
  - Felder, die seit dem Vergleich in WeConnect geändert wurden, bleiben unverändert; der Lauf meldet sie als Hinweis.
  - Je Unternehmen gibt es eine Transaktion. Die Sysadmin-Prüfung läuft live, auch innerhalb der Transaktion.
  - Es läuft höchstens ein Import-Lauf gleichzeitig (eigene Sperre).
  - Wiederholte Läufe legen nichts doppelt an (TL-Nummer, UID).

## Fehlerbehebung im selben Paket

`TranslogicaSyncWeConnectData::load()` (aus Paket A, seit 19.11.2026 auf dem Server) überschrieb in einer Schleife die Unternehmensdaten (`$customers`). Seitdem vergleicht der Testlauf mit falschen WeConnect-Daten.

Produktiv lesend belegt:
- Läufe #13 und #14: 0 „Unstrittig“, 3 „Ändern“, 581 Prüffälle (Wenzel).
- Lauf #12 davor: 118 / 192 / 376.

Kundendaten waren nicht betroffen, weil der Testlauf nur Ergebniszeilen schreibt. Korrigiert durch eine eigene Schleifenvariable. Nach dem Upload einen neuen Testlauf starten.

## Technik

- `app/Services/TranslogicaImportService.php`: Läufe (Warteschlange, Status, Liste), Entscheidungen, Auswahl je Stufe (`classify()`, `select()`), Worker `processNext()`.
- `app/Services/TranslogicaImportWriter.php`: Schreiben je Unternehmen mit Zeilenprotokoll (`translogica_import_log`: Tabelle, ID, Vor- und Nachwerte), Trockenlauf und Rücknahme. Es nutzt die bestehenden Dienste:
  - `CustomerNumberService`
  - `CustomerExternalMappingService` (Eindeutigkeit)
  - `TenantCustomerPaymentTerms` (Zahlungsziel je Mandant mit Rechteprüfung und Protokoll)
  - `TenantLegacyCustomerMirror`, `CustomerMasterAudit`, `TranslogicaContactFill`
- `app/Services/TranslogicaImportSkip.php`: fachlicher Überspring-Grund.
- `TranslogicaSyncComparison`: Entscheidungen fließen in den Vergleich ein; „Zuordnen“ hat Vorrang vor TL-Nummer und UID. Die Ergebniszeile enthält zusätzlich `base_category` (Kategorie ohne Prüfgründe), `decision`, die Zieladresse und die TL-Kundenart (`allocation`). Kategorien des Testlaufs bleiben unverändert.
- `TranslogicaSyncWeConnectData`: Sie lädt die Entscheidungen; dazu kommt die Fehlerbehebung oben.
- `SystemCronService::translogicaSyncWorker()`: Wartet kein Testlauf, verarbeitet derselbe Worker einen Import-Lauf. Status `translogica_import_worker` im Cron-Status.
- Controller-Aktionen `import_start`, `import_single`, `import_undo`, `decision`, `decision_clear`. Neue Route `GET /system/settings/translogica-sync/import-status` (Sysadmin).
- Ansichten: `translogica-sync-import.php` (Bereich „Import“) und `translogica-sync-actions.php` (Aktionsleiste). JS und CSS erweitert: Bestätigung, Livesuche über `company-picker.js` und `/system/customers/search`, Pflichtfehler am Suchfeld.
- Keine Migration; die Tabellen kommen aus Migration 527, die auf dem Server vorhanden ist.

## Prüfung

- `tests/translogica_import_mariadb_test.php` auf der isolierten MariaDB mit produktiver Tabellenstruktur (nur Struktur, `tests/fixtures_translogica_import_schema.php`; Fremdschlüssel, Zahlungsziel je Mandant aktiv). Geprüft werden:
  - Trockenlauf ohne Speicherung und ohne Nummernverbrauch
  - Doppelstart gesperrt, inaktiver Sysadmin abgewiesen
  - Neu mit Anzahl, weiterer TL-Nummer derselben UID, Niederlassungen, Kontakten und Zahlungsziel
  - Idempotenz, Privatperson
  - Prüffall erst nach Freigeben, Ausschließen
  - Unstrittig (Schreibweise, Matchcode, Zahlungsziel, Kontakte)
  - zweiter Mandant ohne zweites Unternehmen
  - Rücknahme mit geändertem Kontakt, verwendetes Unternehmen bleibt, vollständige Rücknahme, doppelte Rücknahme gesperrt
  - Zuordnen
- Bestehende Translogica-Tests grün, `composer check` grün. `router_declarative_permissions_test` und `monolith_growth_guard_test` sind im unveränderten Ausgangsstand schon rot, mit denselben Meldungen.
- Sichtprüfung mit synthetischen Daten auf Desktop (1440 px) und Mobil (390 px): Bereich „Import“, Laufliste, Ergebnis, Aktionsleiste.
  - Kein horizontaler Überlauf, keine JS-Fehler.
  - Bestätigung erscheint; nach Abbruch wird nichts gesendet.
  - Livesuche eingebunden; Pflichtfehler rot markiert und fokussiert.
  - Klickflächen 44 px; „Zuordnen“ fluchtet mit dem Suchfeld.
- **Nicht geprüft:** das Zielsystem, ein Lauf gegen echte Translogica-Daten (Paket D: Probelauf mit Echtdatenkopie, dann der erste echte Lauf „Unstrittig“ nach Freigabe).

## Upload

Siehe `translogica-import-paket-bc-upload.json`. Keine Migration. Danach einen neuen Testlauf starten, dann einen Trockenlauf „Unstrittig“ für Wenzel. Ein echter Import erst nach Durchsicht des Trockenlaufs.

## Sicherung

`../WeConnect-Sicherungen/20261119-translogica-import-bc/` enthält die 8 überschriebenen Dateien (Serverstand = lokaler Stand, per Hash geprüft), dazu `SHA256SUMS.txt` und `LIESMICH.md`.
