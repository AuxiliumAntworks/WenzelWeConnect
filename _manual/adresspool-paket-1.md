# Adresspool Paket 1 – Systemadressen aus Translogica, Umsatzzuordnung, Rückbau des Überschreibens

Stand 21.11.2026. Konzept und Entscheidungen: `_docs/adresspool-konzept.md`. Alle Mandanten.

## Inhalt

- **Migration 530:** neue Tabellen `customer_source_addresses`, `customer_source_contacts`, `customer_source_pool_runs`. Keine Änderung bestehender Daten.
- **Pool-Lauf** (`CustomerSourcePool`, Quelle `TranslogicaPoolSource`): im bestehenden Translogica-Worker täglich ab 0:30 Uhr, erster Lauf sofort. Spiegelt TL-Adressen (verrechnete Kundennummern ab 2022 + alle Auftraggeber ab 2022) und aktive Ansprechpartner. Zuordnung: manuell → TL-Verknüpfung → UID (genau ein Unternehmen). Nie über TL-/SN-Nummern. Schreibt nur in die Pooltabellen.
- **Umsatz** (`TranslogicaRevenueSync`): ohne TL-Verknüpfung im Mandanten zählt die zugeordnete Systemadresse desselben Mandanten; „Umsätze einlesen“ liest auch die Systemadressen des Unternehmens.
- **Rückbau** (Entscheidungen 10, 18): `TranslogicaImportService` weist schreibende Läufe ab und führt eingereihte nicht mehr aus (Trockenlauf, Rücknahme bleiben); `TranslogicaFieldLock` ist abgeschaltet.

## Nicht enthalten

Oberflächen „Systemadressen“/„Systemansprechpartner“ (Paket 3, Designfreigabe), Neuanlage aus dem Pool inkl. VIES-Hauptadresse und Angebotssperre ohne UID (Paket 4), Shipping.net in den Pool und Rückbau SN Stufen 3/5/6 (Paket 2; SN-Serverstand weicht derzeit vom lokalen ab). Bis dahin den SN-Abgleich nicht starten.

## Prüfungen (lokal)

- `tests/customer_source_pool_mariadb_test.php`: Zuordnungsregeln (Verknüpfung vor UID, anderer Mandant, UID-Schreibweise, mehrdeutig, unbekannt, ohne UID, unbekannte Firma, Duplikate), Stamm unverändert (Prüfsumme über Unternehmen, Adressen, Ansprechpartner, Verknüpfungen, Mandantenbeziehungen), Änderungsprotokoll, Zeitplan, Quelländerung, entfernte Adresse, manuelle Zuordnung, Fehler/Wiederholung, Sperre, Umsatzzuordnung, Import-Abschaltung, Feldsperre.
- Angepasste Bestandstests und `composer check` grün; Migration 530 mit `tools/migrate.php` (dry-run, migrate, status) in einer Wegwerf-Datenbank; `monolith_growth_guard_test.php` im Ausgangsstand identisch rot.
- Der Test deckte einen Fehler im Zeitplan auf (Erstlauf vor 0:30 löste am selben Tag einen zweiten Lauf aus), behoben.
- Leistung: TL-Abfrage 5.773 Zeilen unter 2 s (Echtdaten, lesend); Schreiben in Blöcken zu 300 Zeilen; je Lauf eine Abfrage für Unternehmen und Verknüpfungen.

## Simulation mit Echtdaten (nur lesend, im Speicher)

5.773 Pooladressen: 3.900 Verknüpfung, 662 UID, 1.201 UID unbekannt, 10 ohne UID, 0 mehrdeutig. Von 74.416 nicht zugeordneten TL-Buchungen (70,8 Mio. €) werden 61.729 (47,9 Mio. €) zugeordnet; die übrigen 12.687 hängen an Adressen mit unbekannter UID (Paket 4).

## Upload

Siehe `adresspool-paket-1-upload.json`: erst Migration 530 einzeln, dann 7 Dateien. Sicherung `../WeConnect-Sicherungen/20261121-adresspool-paket-1/`.
