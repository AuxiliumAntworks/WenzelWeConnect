# Frachtmatrix-Import mit Excel-Datei (.xlsx)

Stand 10.11.2026: lokal geprüft, im Projektordner bereitgestellt. Nicht durch den Agenten hochgeladen, produktiv nicht abgenommen.

## Nutzerentscheidungen 10.11.2026

| Punkt | Entscheidung |
|---|---|
| Ort | Nur im Angebot (`/system/offers/freight`, Bereich „Frachtdaten einfügen“). Der Einstellungsimport bleibt unverändert. |
| Importweg | Die Datei gilt für beide Knöpfe. „Matrix importieren“ nutzt die bestehenden Parser, „Mit KI erkennen“ die KI. Die Bedienung bleibt (E7). |
| Parameter | Frachtart, Preisbasis, Absender, Lademittel, Bestimmungsland und Zonenangaben kommen wie bisher aus dem Formular. Excel-Inhalte werden nur abgeglichen, nicht übernommen. |
| Tabellenblatt | Bei einem Blatt wird es direkt verwendet. Bei mehreren erscheint die Auswahl „Tabellenblatt“. |
| Format | Nur `.xlsx`. Kein altes `.xls`, keine neue Bibliothek. |
| Technik | Der Browser liest die Datei und füllt das vorhandene Tabellenfeld so, als wäre der Bereich aus Excel kopiert worden. Die Datei wird nicht hochgeladen und nicht gespeichert. |
| Gestaltung | Vorschlag A: das vorhandene Dateifeld mit der Beschriftung „Excel-Datei, CSV-Datei oder Screenshot (optional)“. Darunter steht nur bei mehreren Blättern „Tabellenblatt“. Ist das Feld schon befüllt, kommt vorher die Rückfrage „Vorhandenen Tabellentext ersetzen?“. |
| Vorgabe | „Es ist wichtig, dass die Erkennung der Tabelle gewährleistet ist.“ Nachweis siehe unten. |

## Verhalten

- Wählt man eine `.xlsx`, wird sie im Browser gelesen. Das Tabellenfeld enthält danach den tabulatorgetrennten Inhalt des ersten sichtbaren Blatts. Die Dateiauswahl wird geleert, die Datei wird also nicht gesendet. Das Tabellenfeld bleibt bearbeitbar.
- Gelesen werden die angezeigten Werte im deutschen Format: „72,00“, „1.234,50“, „€ 72,00“, „72,00 €“, PLZ mit führender Null (Format `00000`) und Texte aus Zahlenformaten wie „bis 100 kg“. Formeln liefern das in der Datei gespeicherte Ergebnis. Leere Randzeilen und -spalten entfallen, so als hätte man genau den Tabellenbereich markiert.
- Ausgeblendete Blätter werden nicht angeboten. Zeilen und Spalten, die nur ausgeblendet sind, werden gelesen, wie beim Kopieren in Excel.
- Der Blattwechsel liest neu ein. Hat man den Text inzwischen selbst geändert, kommt vorher die Rückfrage. „Abbrechen“ lässt Text und Blattauswahl unverändert.
- Fehler (keine gültige Datei, kennwortgeschützt oder altes `.xls`, über 5 MB, kein sichtbares Blatt, Inhalt über 1 MB) erscheinen als Meldung am Feld. Der vorhandene Text bleibt erhalten.
- CSV, Text und Screenshot verhalten sich wie bisher (nur für „Mit KI erkennen“).
- Ohne JavaScript oder in alten Browsern ohne `DecompressionStream` erscheint eine Meldung. Kopieren und Einfügen bleibt möglich.

## Nachweis der Erkennung

- `tests/freight_matrix_xlsx_reader_browser_test.cjs` (Chromium): Alle 27 Beispielmatrizen aus `tests/fixtures` werden mit `tests/support/freight_matrix_xlsx_fixture.py` zu `.xlsx` gemacht. Dabei gibt es Preise als Zahl mit eigenen und eingebauten Zahlenformaten (2, 4, 7, `[$€-407]`), PLZ mit führender Null, Formeln, Inline- und Rich-Text mit Lautschrift, ein Deckblatt, ein ausgeblendetes Blatt, vertauschte Blattdateien, Tabellen nicht ab A1 und eine unkomprimierte Komponente.
  - Ergebnis: Alle Zellen werden identisch zur Beispielmatrix gelesen.
  - Der gelesene Text liefert in `FreightMatrixImportSelection::validate()` für alle fünf Preisbasen dasselbe speicherrelevante Ergebnis wie der eingefügte Originaltext: **135 von 135 Fällen**, davon 70 importfähig, verglichen mit `freight_matrix_import_reference.json`.
  - Zusätzlich geprüft: Bei den 2 Markdown-Quellen werden die Fehlertexte ohne die Markdown-Trennzeile verglichen, weil sie nur die Zeilennummern betrifft. Außerdem eine Datei aus dem eigenen Export `FreightMatrixExportService`, 25 Zahlenformate und 6 Fehlerfälle.
- `tests/freight_matrix_xlsx_import_browser_test.cjs` (Chromium, 1280 px und 390 px) prüft auf der Frachtseite:
  - Einlesen, Blattauswahl, Rückfrage mit Abbrechen und mit OK
  - defekte Datei ohne Textverlust
  - unveränderten CSV-Weg
  - „Matrix importieren“ sendet den Tabellentext ohne Datei und ohne KI-Aktion
  - keinen waagrechten Überlauf und keine JavaScript-Fehler
- Unverändert grün: `freight_matrix_ai_ui_test.js`, `freight_matrix_import_reference_test.php`, `freight_matrix_import_selection_test.php`, `offer_freight_import_validation_test.php`, `offer_freight_import_feedback_test.php`, `freight_matrix_ai_controller_test.php`. `monolith_growth_guard_test.php` ist schon im Ausgangsstand rot (`app/Views/offers/pdf/styles.php`, nicht Teil dieses Pakets).
- Sichtprüfung von Desktop und Mobil: `_manual/nachweise/frachtmatrix-excel-datei-20261110/`. Gemeinsames Muster: vorhandenes Dateifeld und `uk-select` wie die übrigen Auswahlfelder, Rücksprung im Seitenkopf unverändert. Im Fokus zeigt die Auswahl keinen Pfeil. Das gilt für alle `uk-select` dieser Seite und ist Bestand.

**Grenzen:**
- Keine von Microsoft Excel selbst gespeicherte Datei geprüft. Die Excel-Steuerung per AppleScript wurde von macOS verweigert (Automatisierungsberechtigung).
- Keine echte Frachtführer-Datei geprüft (siehe O2 im Konzept).
- Kein Safari- oder Firefox-Test.
- Seltene Zahlenformate (Brüche, Formate mit Bedingungen außerhalb einfacher Vergleiche, gebietsabhängige Datumsformate anderer Sprachen) werden angenähert.

## Dateien, Betrieb, Sicherheit

- Laufzeit:
  - `public/assets/admin/freight-matrix-xlsx.js` (neu)
  - `public/assets/admin/freight-matrix-ai-import.js`
  - `app/Views/offers/freight.php` (Beschriftung, `accept`, Hinweistext, Blattauswahl, Einbindung per Inhalts-Hash)
- Keine Migration, keine Route, keine Einstellung, keine Abhängigkeit, kein neuer Server-Uploadweg. Der Server prüft wie bisher den gesendeten Tabellentext (1 MB).
- Sicherheit (NIS2 im betroffenen Umfang):
  - Die Datei verlässt den Browser nicht.
  - Begrenzt werden Datei (5 MB), entpackte Bestandteile (40/80 MB), Zeilen und Spalten (5.000 × 200) und der Text (1 MB).
  - Makros werden nicht ausgeführt.
  - Verschlüsselte ZIP-Einträge, ZIP64 und unbekannte Komprimierung werden abgewiesen.
  - Das XML wird mit `DOMParser` gelesen, ohne Netzwerkzugriff und ohne Einfügen als HTML. Die Zelltexte gehen nur als Text in das Feld.
- Performance: Gelesen wird nur auf Klick bzw. Auswahl, einmal je Datei. Gemessen wurde nicht.
- Sicherung: `../WeConnect-Sicherungen/20261110-frachtmatrix-excel-datei/` (SHA256SUMS, LIESMICH).
- Rückweg: die drei Laufzeitdateien aus der Sicherung bereitstellen (die neue JS-Datei ist ohne Einbindung wirkungslos). Keine Datenbankrücksicherung.

## Nach dem Upload prüfen

1. Frachtseite eines Angebots normal neu laden. Prüfen, ob `freight-matrix-xlsx.js?v=…` und `freight-matrix-ai-import.js?v=…` mit neuer Version geladen werden.
2. Eine `.xlsx` mit mehreren Blättern wählen: Tabellenfeld befüllt, Blattauswahl sichtbar, Wechsel funktioniert.
3. Ohne Speichern abbrechen. Kein operatives Angebot testweise überschreiben.
