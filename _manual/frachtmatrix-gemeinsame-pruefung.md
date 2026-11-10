# Frachtmatrix-Import: Referenzen und gemeinsame Prüfung (Schritte 1 und 2)

Stand 09.11.2026 · Nutzerauftrag 09.11.2026 „Umsetzen“ · Konzept: `_docs/frachtmatrix-import-vereinheitlichung-konzept.md`.

## Was enthalten ist

**Schritt 1: Referenzen des bisherigen Imports**
- `tests/freight_matrix_import_reference_test.php` und `tests/support/freight_matrix_import_reference.php`. Jede Beispieltabelle in `tests/fixtures/freight_matrix_*` läuft mit jeder Preisbasis (ohne, FP, VP, PP, GW) durch `FreightMatrixImportSelection::validate()`. Die speicherrelevanten Felder sind in `tests/fixtures/freight_matrix_import_reference.json` festgehalten (135 Fälle, 70 importfähig).
- Zweck: Jede Verhaltensänderung des bestehenden Imports fällt auf. Die Referenz wird nur bewusst mit `--write` neu geschrieben.
- Befund: `freight_matrix_weight.tsv` (Gewichtsstaffeln) wird mit „Palettenpreise“ heute als Palettenmengen 50, 100 … gelesen. Das ist ein Beispiel für das Raten, das der neue Weg verhindert.

**Schritt 2: gemeinsame Prüfung (noch nicht eingebunden)**
- `app/Services/FreightMatrixRowRule.php`: gemeinsame Zeilenregel (N, bis N, ab N, Komplett, je weitere 100 kg; LDM als Lademittel; t/cbm/m/Währung sind keine Lademittel).
- `app/Services/FreightMatrixLayoutImport.php`: Aus Zellverweisen („R3C2“), Preisbasis und Zonenangabe (PLZ / Freitext / keine) entsteht ein Importergebnis im bestehenden Format.
  - Werte werden nur aus dem Raster gelesen.
  - Geprüft wird: Lage am Schnittpunkt von Zeile und Zone, keine Zelle doppelt verwendet, jede Zahl im Tabellenbereich zugeordnet oder ausdrücklich als nicht importiert gekennzeichnet, PLZ eindeutig und ohne Überschneidung, Reihenfolge der Staffeln.
  - Zonen ohne „Zone N“ sind möglich, z. B. PLZ direkt als Spaltenkopf. Die Nummerierung folgt der Quellreihenfolge.
  - Mehrere Abschnitte (E8): Der nicht importierte Abschnitt wird als nicht importiert gekennzeichnet. Die Preisbasis muss zum Abschnitt passen.
- `tests/freight_matrix_layout_import_test.php`: 15 Formate gegen die Referenz, dazu Fehlerfälle und ein synthetisches Beispiel nach dem Nutzer-Screenshot vom 09.11.2026 (`tests/fixtures/freight_matrix_sections_synthetic.tsv`, erfundene Werte). Der bisherige Import kann dieses Beispiel nicht lesen („Tabellenkopf nicht erkannt“).

## Bewusste Abweichungen vom bisherigen Import (nur im neuen Weg)

| Punkt | bisher | neu | Grundlage |
|---|---|---|---|
| Textzonen mit mehreren Zeilen (gewichtsabhängig) | „Steiermark Rest“, „Kärnten / Burgenland / Wien“ | „Steiermark, Rest“, „Kärnten, Burgenland, Wien“ | Nutzerentscheidung 09.11.2026: mit Komma verbunden |
| Zonenangabe PLZ mit unklarer Angabe | ganze Tabelle still als Freitext | Fehler mit Zelle | E4 |
| Paketpreise mit Zahlen ohne Einheit | Mengenmatrix | kg-Grenzen | Zeilenregel: Preisbasis entscheidet |
| Europaletten-Tarif | Schema `europallet_tariff` | `simple_country_zones`, gleiche Zeilen und Preise | Speicherung unterscheidet die beiden Schemata nicht (geprüft: kein Zweig auf `europallet_tariff` außerhalb des Parsers) |

## Noch nicht abgedeckt (laufen weiter über die bestehenden Wege)

Zielorte oder Länder als Zeilen (Ortsmatrix mit Zielen wie „CH-6030“ je Zeile und Mengen „1 IBC | 2 IBC …“ in den Spalten, Paket-Ländermatrix), Zonenblöcke, Bund-/Pakettarif „komplett Österreich“, Fracht/Maut. Dazu „bis/ab N LDM“: Die Zeilenregel erkennt es, die Übernahme wird aber abgewiesen, bis Speicherung und Angebotsberechnung dafür geprüft sind (Konzept O8).

## Prüfung (lokal, isolierte Arbeitskopie, danach erneut im Projektordner)

- `php tests/freight_matrix_import_reference_test.php` → OK, 135 Fälle.
- `php tests/freight_matrix_layout_import_test.php` → OK, 1646 Prüfungen.
- `composer check` → OK. Syntax beider Klassen OK.
- Bestehende Tests `freight_matrix_import_selection_test`, `freight_matrix_ai_test`, `freight_matrix_ai_flexible_test`, `freight_matrix_pallet_tiers_test`, `freight_matrix_parcel_import_test` → OK. Bestehende Dateien wurden nicht geändert.
- Alle Dateien, die die neuen Klassen verwenden, sind laut lesendem Hashabgleich am 09.11.2026 auf dem Server identisch mit dem lokalen Stand.

## Upload und Wirkung

- Laufzeitdateien: die zwei neuen Klassen. Testdateien werden auf dem Server nicht benötigt.
- Keine Migration. Keine Wirkung im Betrieb: Noch keine Route, kein Controller und kein Service ruft die Klassen auf. Die Einbindung folgt mit den Konzeptschritten 3, 4 und 6.
- Keine Sicherung nötig, es wird nichts überschrieben.
- Status: im Projektordner bereitgestellt. Wegen der beobachteten automatischen Synchronisierung können die Dateien bereits auf dem Server liegen. Das ist ohne Wirkung, weil sie nirgends aufgerufen werden.
