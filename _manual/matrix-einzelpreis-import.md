# Matriximport ohne Mengenangabe: eine Stückpreiszeile

Stand: 08.10.2026. Isoliert umgesetzt und lokal geprüft; im normalen Projektordner für den Nutzerupload bereitgestellt. Kein Upload und keine produktive Abnahme durch den Agenten.

## Bestätigtes Verhalten

Nutzerentscheidungen vom 08.10.2026: Die erste Titelzeile der Halbpalettenvorlage ist unwichtig und wird ignoriert. Die einzelne Preiszeile wird als Staffel **1 Lademittel** mit unveränderten Stückpreisen importiert. Der Titel bestimmt weder Land noch Lademittel, Maße oder Gewicht. Diese Angaben bleiben im vorhandenen Import-/Matrixkontext; im Angebotsimport gelten weiterhin die dort ausgewählten Lademittel- und Basisangaben.

Die gesamte Tabelle oder nur den Bereich ab `Zone 1` in das vorhandene Importfeld kopieren. Unterstützt sind Tabulatoren, Semikolon und Markdown-Tabellen, einschließlich geschützter Leerzeichen. Eine optionale einspaltige Titelzeile vor der Zonenüberschrift wird übergangen. Ein XLSX-Dateiupload wurde nicht ergänzt.

| Zone | PLZ-Bereiche | Stückpreis |
| --- | --- | --- |
| 1 | 80–85, 74–75 | 25,00 EUR |
| 2 | 23–28, 70–73, 86–89, 90–94 | 39,39 EUR |
| 3 | 10–15, 20–22, 30–37, 40, 43–46, 50–52, 95–98 | 46,40 EUR |
| 4 | 38–39, 41–42, 47, 53–57 | 53,58 EUR |
| 5 | 60–64, 48–49, 99 | 67,08 EUR |
| 6 | 65–69 | 74,77 EUR |

Ergebnis: eine Mengenstaffel, sechs Zonen und sechs unveränderte Stückpreise (FP). Keine Division oder Umrechnung auf Europaletten. Die zentrale Vorschau ergänzt das Land aus der gewählten Matrix, damit die Zonenmodell-Erkennung bereits dort denselben Kontext wie der anschließende Import verwendet. Ein bereits ausdrücklich gesetztes Land wird nicht überschrieben. Die Titelangabe „AT“ überschreibt beispielsweise keine ausgewählte DE-Matrix.

Die Vorlage benötigt eine PLZ-Zuordnung für jede Zone und genau eine abschließende Preiszeile. Fehlende/ungültige Preise, doppelte Zonen, unbezeichnete zusätzliche Werte, weitere Preiszeilen und unvollständige PLZ-Daten verhindern den Import. Bestehende Europaletten-, LDM-, VP- und Zonenblockformate bleiben erhalten.

## Prüfungen und Grenzen

- Alle sechs Preise und sämtliche bestätigten PLZ-Bereiche gegen unabhängige Erwartungswerte geprüft. Mit/ohne Titel sowie abweichender, bewusst bedeutungsloser Titel; TSV, Semikolon, Markdown, quotierte Zellen, BOM/CRLF, Windows-1252 und geschützte Leerzeichen. Titel erzeugt keine Länder-, Lademittel-, Maß- oder Gewichtsmetadaten.
- Null-/Negativpreise, Tausenderdarstellungen, erneutes Einlesen und fehlerhafte/unvollständige Vorlagen geprüft.
- Native netzwerklose lokale MariaDB mit temporären synthetischen Datenbanken: Vorschau-Land aus gewählter Matrix, Erhalt ausdrücklich gesetzten Landes, Speichern/Neuladen, Ersetzen, Aktualisieren, Wiederholungsimport mit/ohne Titel und Markdown, Zonenmodell-Wiederverwendung, gespeicherte PLZ sowie unveränderte Daten nach ungültigem Import. Testdatenbanken anschließend gelöscht.
- Europaletten- und Zonenblock-Speicherregressionen sowie Parser-, LDM-, Format-, Matrixservice- und Monolithauslagerungstests bestanden. Syntax der geänderten PHP-Dateien geprüft.
- Unveränderte tatsächliche Vorschau-View mit synthetischer Seitenhülle auf Desktop (1440 px) und Mobil (390 px) gerendert und angesehen. Pixelvergleich mit äquivalenter bisheriger FP-Zeile bestanden. Beim Vergleich mit/ohne Titel ausschließlich die abweichende physische Quellzeilennummer angeglichen. Zone 6 über den vorhandenen horizontalen Scrollbereich erreichbar.
- Produktivdateien vor Umsetzung und vor Bereitstellung ausschließlich lesend verglichen. Keine produktiven Importe, Angebotsänderungen oder Versandaktionen.

Verwendetes Muster: bestehende `tariff-matrix-preview.php` mit vorhandener FP-Darstellung, Metadaten- und Hinweisbereichen. Keine View-/CSS-/JavaScript- oder Navigationsänderungen. Die bekannten Bestandsabweichungen (breite Scrolltabelle und lokaler Zurück-Button statt `page_back_action()`) aus `matrix-europaletten-import.md` bleiben außerhalb dieser Parsererweiterung. Die allgemeine FP-Beschriftung der bestehenden Vorschau lautet weiterhin „Fixpreis pro Palette“; die fachliche Lademittelwahl erfolgt im bestehenden Importkontext. Keine allgemeine Designkonformität behauptet.

## Upload, Rückweg und offene Abnahme

Drei Laufzeitdateien gemäß `matrix-einzelpreis-import-upload.json` in dieser Reihenfolge:

1. `app/Services/FreightMatrixSinglePriceParser.php` (neu)
2. `app/Services/FreightMatrixImportService.php`
3. `app/Services/FreightMatrixParser.php`

Bestehende Dateien vor Upload sichern. Die vorhandenen Europaletten-/Zonenblockparser bleiben unveränderte Voraussetzungen des gemeinsamen Parsers. Keine Migration, neue Einstellung, Asset-Version oder Aktivierung nötig. Nur dieses geprüfte Paket bereitgestellt; vorhandene parallele Änderungen erhalten. Eine Paketliste filtert einen Git-basierten Gesamtupload nicht automatisch. Der Nutzer startet den Upload selbst.

Rückweg: Importservice und Parser auf ihre gesicherten Ausgangsstände zurücksetzen; die unbenutzte neue Parserklasse kann liegen bleiben. Kein Datenbank-Restore, da importierte Matrizen im bestehenden Format gespeichert werden.

Offen: Nutzerupload und Prüfung im tatsächlich ausgelieferten Zielsystem. Abschlusskriterium: zentrale Vorschau mit/ohne Titel ergibt eine Zeile, sechs Zonen, sechs identische Preise, richtiges Land aus der gewählten Matrix und dieselbe PLZ-Struktur; Desktop/Mobil prüfen. Der vollständige angemeldete Produktivablauf und alle Rollen wurden nicht erneut geprüft. Ein produktiver Schreibtest benötigt eine konkret autorisierte Testmatrix; operative Matrizen wurden nicht für Tests verändert.

## Fehlerkorrektur: zusätzliche Mengenspalte aus Excel (08.10.2026)

Der gemeldete Fehler wurde am geöffneten produktiven Formular ausschließlich lesend untersucht. Die dortige Eingabe enthält gegenüber der zuvor übermittelten Vorlage eine zusätzliche erste Spalte: im Zonen-/PLZ-Kopf leer, in der Preiszeile `1 HP`. Mit diesem exakten Text war „Tabellenkopf nicht erkannt“ lokal reproduzierbar. Alle betroffenen Serverdateien entsprachen dem bereitgestellten Stand; kein Upload-/Cacheproblem nachgewiesen.

Die Erkennung unterstützt jetzt auch diese eine führende Mengenspalte. `1 HP` wird als die bereits bestätigte Staffel 1 Lademittel mit unveränderten Preisen behandelt; Lademittel, Gewicht und Maße kommen weiterhin aus dem Formular, nicht aus dem Titel oder Mengensuffix. Die Darstellung ohne Mengenspalte bleibt unterstützt. Eine leere oder abweichende Menge (z. B. `2 HP` oder `1,5 HP`) wird in diesem Einpreisformat abgewiesen und nicht stillschweigend in 1 geändert.

Prüfung: Originalstruktur aus dem Formular als zusätzliche Fixture; Parser vor der Korrektur mit identischer Fehlermeldung, danach sechs erwartete Preise und alle PLZ-Zuordnungen. TSV, Semikolon, Markdown, ohne Titel sowie ungültige Mengen/Preis-/PLZ-Zellen geprüft. Native synthetische MariaDB: Speichern/Neuladen, Ersetzen/Aktualisieren, Wiederholungsimport und unveränderte Daten bei Fehlern. Bestehende Importregressionen bestanden. Desktop/Mobilvorschau (1440/390 px) mit und ohne Mengenspalte pixelgleich; keine UI-Dateien geändert.

Nur zwei Laufzeitdateien erneut hochladen, zuerst `app/Services/FreightMatrixSinglePriceParser.php`, danach `app/Services/FreightMatrixParser.php`. Siehe `matrix-einzelpreis-mengenspalte-upload.json`; die ursprüngliche Gesamtpaketliste wurde ebenfalls auf die neuen Prüfsummen aktualisiert. Importservice bereits unverändert auf dem Server vorhanden. Vorher beide Dateien sichern; Rückweg über diese Sicherungen, kein Datenbank-Restore. Keine Migration und keine Änderung am geöffneten Formular oder operativen Angebot durch den Agenten.

Status: lokal geprüft und im Projektordner bereitgestellt. Nutzerupload und produktive Abnahme dieser Korrektur offen. Nach Upload dieselbe Vorlage prüfen; ein produktiver Speicher-/Importtest wurde nicht ausgelöst. Die bestehenden Design- und Nachweisgrenzen oben gelten weiter.
