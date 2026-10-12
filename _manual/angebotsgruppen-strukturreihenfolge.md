# Zentrale Bausteinreihenfolge innerhalb von Leistungsgruppen

Stand: 09.10.2026. Nutzerauftrag: Auch innerhalb einer Gruppe gilt die zentrale Angebotsstruktur.

## Umfang

`OfferServiceGroupLayout` sortiert die Kinder jeder Leistungsgruppe mit dem bestehenden `OfferStructureLayout::sortBlocks()`. Bei Bestandsgruppen werden ursprüngliche Kinder und ausdrücklich zugeordnete Bausteine gemeinsam sortiert. Die Reihenfolge der Gruppen selbst bleibt erhalten. Die bestehende zentrale Reihenfolge innerhalb eines Strukturbereichs (einschließlich vorhandener manueller Ränge) gilt weiter; es werden keine Sonderregeln für einzelne Bausteincodes eingeführt.

Die PDF-Kinderauswahl und Abschnittsbildung verwenden dieselben Struktur-Units wie Übersicht und Nummerierung. Leere Gruppen und Gruppen mit ausschließlich separat ausgegebenen Bedingungen liefern keine Inline-Kinder. Bedingungen bleiben am Angebotsende. Keine neue SQL-Abfrage, Migration, Schreiboperation, Berechtigungsänderung, CSS-/JS- oder Viewänderung.

## Bereitstellung

Laufzeitumfang ausschließlich:

- `app/Services/OfferServiceGroupLayout.php`
- `app/Services/OfferLogisticsContextService.php`

Beide Dateien vor Bereitstellung per SFTP GET mit aktivierter Hostschlüsselprüfung gegen den lokalen Ausgangsstand verglichen. Sicherung im isolierten Arbeitsordner `/private/tmp/weconnect-group-order-6wzsg4vu/baseline/`. Geprüftes Paket im normalen Projektordner; Upload durch den Nutzer. Keine Migration oder zusätzliche Aktivierung. Nach Upload gilt die Reihenfolge bei der nächsten Darstellung bzw. neuen PDF-Erzeugung. Bestehende PDF-Dateien und Archive werden nicht verändert. Keine Produktivdaten oder Statuswechsel zur Prüfung ausgelöst.

Rückweg: die beiden gesicherten Ausgangsdateien gemeinsam wiederherstellen; zuvor parallele Änderungen abgleichen. Keine Datenbankrücksicherung.

## Nachweise

- Neuer Regressionstest scheitert am Ausgangscode mit der falschen Kinderreihenfolge und besteht mit der Korrektur.
- 13 passende PHP-Regressionen bestanden: zentrale Gruppensortierung, Blockreihenfolge, verschachtelte Struktur, Katalogreihenfolge, Gruppenkennzeichen, Mandanten-PDF-Struktur, Gruppen-PDF, Logistikkontext, PDF-Kinderauswahl, PDF-Renderer, zusätzliche Laufzeiten in Gruppen sowie beide Struktur-Nummerierungsprüfungen. Syntax der beiden Laufzeitdateien geprüft.
- Synthetische Fälle: Tauschgebühren nach LVS hinzugefügt, mehrere getrennte Gruppen, gemischte Bestandszuordnung, geänderte explizit übergebene Strukturregeln, wiederholte Bausteine, leere/bedingungenreine Gruppen, wiederholte Vorbereitung ohne Veränderung der fachlichen Ausgangsdaten.
- Bestehende Angebotsbausteintabelle und gemeinsamer Seitenkopf bei 1440 × 1000 und 390 × 844 vor/nach Änderung visuell verglichen. Kopf-Rücksprung über `page_back_action()` erhalten; Auf-/Zuklappen geprüft. Auf Mobil bleibt die bereits vorhandene horizontale Tabellen-Scrollfläche erhalten; keine allgemeine mobile Neugestaltung.
- Zwei zweiseitige synthetische mPDF-Dateien vor/nach Änderung vollständig gerendert und visuell verglichen. Tauschgebühren vor LVS, Inhalte jeweils genau einmal, Bedingungen weiterhin separat, unveränderte PDF-Komponenten. Keine Änderungen am Archiv-/Versandweg.
- Keine neue Formularverarbeitung. Produktives Speichern, Freigeben, Versenden, Kopieren oder Archivieren nicht als Test ausgeführt. Eine lokale MariaDB-Verbindung war in dieser Sitzung nicht verfügbar; für diesen reinen Sortierpatch wurden die genannten isolierten PHP-/SQLite-/mPDF-Prüfungen verwendet.

## Offene Abnahme

| Punkt | Status | Abschlusskriterium |
|---|---|---|
| Nutzerupload | Offen | Beide Laufzeitdateien aus dem Paket übertragen |
| Zielsystem | Offen | Nach normalem Neuladen Tauschgebühren vor LVS innerhalb Lagerlogistik; Nummerierung und neu erzeugtes PDF stimmen überein; Desktop/Mobil erhalten |

Lokal geprüft und bereitgestellt ist keine produktive Abnahme. Paketnachweis: `angebotsgruppen-strukturreihenfolge-upload.json`.
