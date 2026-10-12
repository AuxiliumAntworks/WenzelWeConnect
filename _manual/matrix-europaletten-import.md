# Matriximport: Palettentarif AT mit Preisen pro Europalette

Stand: 08.10.2026. Isoliert umgesetzt und lokal geprüft; im Projektordner für den Nutzerupload bereitgestellt. Kein Upload und keine produktive Abnahme durch den Agenten.

## Korrektur vom 08.10.2026: 1100-kg-Vorlage mit leerer PLZ-Kopfspalte

Die erneut übermittelte Vorlage hat Zonen und PLZ ab Spalte 2, Preise nach Anzahl und `Pal.` ab Spalte 3. Der bisherige kompakte Import erwartete PLZ ab Spalte 1. Dadurch entstanden reproduzierbar „Wert ohne Zonenüberschrift in Spalte 7“ und „PLZ-Zuordnung für Zone 1 fehlt“. Der Europalettenparser erkennt jetzt auch den leeren PLZ-Zeilenkopf und hält diese Zuordnung für den gesamten PLZ-Block bei. Die beiden bisherigen Anordnungen bleiben unterstützt.

Alle 36 neuen Stückpreise bleiben unverändert, beispielsweise 35,83 EUR bei zwei Paletten in Zone 1 und 73,09 EUR bei sechs Paletten in Zone 6. Die PLZ-Zuordnung entspricht der untenstehenden Tabelle. 1100 kg bleiben ein Quellenhinweis je Palette, keine Sendungsgewichtsstaffel.

Lokal geprüft: exakter Nutzertext als TSV-Testvorlage, Semikolon, Markdown, quotierte Zellen, gekürzte Leerzellen am Zeilenende, BOM/CRLF, geschützte Leerzeichen und Windows-1252; alle Preise und PLZ-Zuordnungen, Wiederholungsimport sowie ungültige Eingaben. Isolierte MariaDB: Speichern/Neuladen, Ersetzen/Aktualisieren, Wiederholung, Wiederverwendung des vorhandenen Zonenmodells und unveränderte Daten nach fehlerhaftem Import. Bisherige Europaletten-, Einzelpreis-, Zonenblock-, LDM-, Format-, Speicher-, Schema- und Auslagerungsregressionen bestanden. Bestehende Vorschau mit synthetischer Seitenhülle bei 1440 und 390 px visuell geprüft und mit äquivalenten FP-Preisen pixelgleich verglichen. Elf relevante Serverdateien vor Umsetzung und abschließend ausschließlich lesend per SFTP mit dem lokalen Ausgangsstand abgeglichen. Views, Assets und Bedienabläufe nicht geändert.

Für diese Korrektur ausschließlich `app/Services/FreightMatrixEuropalletParser.php` sichern und hochladen; Paketliste `matrix-europaletten-plz-korrektur-upload.json`. Keine Migration, Einstellung oder Aktivierung erforderlich. Der gemeinsame Parser und die übrigen Abhängigkeiten sind auf dem abgeglichenen Server bereits vorhanden. Rückweg: nur die gesicherte Europalettenparserdatei wiederherstellen, kein Datenbank-Restore. Tests und Dokumentation liegen ebenfalls im Projektordner; sie sind keine Laufzeitabhängigkeiten.

Status: lokal geprüft und zum Nutzerupload bereitgestellt. Upload und produktive Abnahme offen. Abschlusskriterium: Im Zielsystem die neue Vorlage im bestehenden Vorschauweg mit AT, sechs Staffeln, sechs Zonen und 36 unveränderten Stückpreisen prüfen. Keine produktiven Datensätze für Tests geändert.

## Import und bestätigte Zuordnung

Die gesamte Vorlage einschließlich Titel, Zonenüberschrift, PLZ-Zeilen und sechs Preiszeilen in das bestehende Excel-Importfeld kopieren. Tabulator- und Semikolontext sowie die vom Nutzer übermittelte Markdown-Tabelle werden erkannt. Beide übermittelten Anordnungen werden unterstützt: vollständig ausgerichtete Spalten sowie die kompakte Darstellung zusammengefasster Kopfzellen (Zonen ab Spalte 2, PLZ ab Spalte 1, Preise ab Spalte 3). Ein XLSX-Dateiupload wurde nicht ergänzt.

Nutzerbestätigung vom 08.10.2026:

| Zone | PLZ-Bereiche |
| --- | --- |
| 1 | 80–85, 74–75 |
| 2 | 23–28, 70–73, 86–89, 90–94 |
| 3 | 10–15, 20–22, 30–37, 40, 43–46, 50–52, 95–98 |
| 4 | 38–39, 41–42, 47, 53–57 |
| 5 | 60–64, 48–49, 99 |
| 6 | 65–69 |

Ergebnis: Land AT, sechs Palettenstaffeln (1–6), sechs Zonen, 36 unveränderte Preise je Europalette (FP). Beispielsweise bleiben 33,87 EUR bei zwei Paletten in Zone 1 und 69,07 EUR bei sechs Paletten in Zone 6 unverändert; keine Division durch die Palettenanzahl. Auch ein Wiederholungsimport ändert die Preisbasis nicht.

Die Titelangaben 120 × 80 × 200 cm und 600 kg gelten je Palette. Die zentrale Vorschau verwendet die bestehenden Metadaten-/Hinweisbereiche für diese Quellenangaben; keine Gesamtgewichts-Preisstaffel wird daraus erzeugt. Die tatsächliche Lademittelzuordnung, Maße und Gewichtsgrenzen werden weiterhin in den vorhandenen Matrix-/Angebotsangaben gepflegt. Keine automatische Änderung bestehender Lademittel oder historischer Angebote.

Die Erweiterung liegt ausschließlich in einer neuen Parserklasse und der Formaterkennung des bestehenden Parsers. Controller, Speicherwege, Berechtigungen, Views, Navigation und Assets bleiben unverändert. Fehlende Preise, falsche Einheiten, doppelte Staffeln/Zonen, fehlende oder ungültige PLZ-Zuordnungen und unbezeichnete Zusatzwerte verhindern den Import dieses Formats.

## Lokale Prüfung

- Alle 36 Quellpreise und sämtliche PLZ-Bereiche beider übermittelter Anordnungen mit unabhängigen Erwartungswerten verglichen; TSV, Semikolon, Markdown, quotierte Zellen, Windows-1252, BOM/CRLF, Leerzeilen und geschützte Leerzeichen geprüft.
- Null-/Negativpreise, Tausenderdarstellung und ungültige/unvollständige Eingaben geprüft. Rohtext bleibt für Vorschau und erneuten Import erhalten.
- Native lokale MariaDB ohne Netzwerk, ausschließlich temporäre synthetische Datenbank: Speichern/Neuladen, Ersetzen, Aktualisieren, wiederholter Import aller Anordnungen, Wiederverwendung des Zonenmodells, jede gespeicherte PLZ-Zuordnung sowie unveränderte Daten nach ungültigem Import. Testdatenbanken anschließend gelöscht.
- Bisherige Zonenblock-Speicherprüfung sowie LDM-, VP/Zonenblock-, Format-, Matrixspeicher-, Schema-, PDF-Renderer- und Monolithauslagerungsregressionen bestanden; PHP-Syntax geprüft.
- Bestehende tatsächliche Vorschau-View mit synthetischer Seitenhülle bei 1440 und 390 px gerendert und angesehen. Preise/Tabellenrendering mit äquivalentem Bestands-FP-Import pixelgleich; bei der Markdown-Variante nur die durch die Trennzeile abweichenden Quellzeilennummern für den Bildvergleich angeglichen. Letzte Zone per horizontalem Scrollen erreichbar.
- Sechs relevante Serverdateien vor Umsetzung und vor Bereitstellung lesend per SFTP verglichen; jeweils identisch mit dem lokalen Ausgangsstand. Keine produktiven Datenänderungen, Testimporte oder Versandaktionen.

## Upload und Rückweg

Zwei Laufzeitdateien in dieser Reihenfolge gemäß `matrix-europaletten-import-upload.json`:

1. `app/Services/FreightMatrixEuropalletParser.php` (neu)
2. `app/Services/FreightMatrixParser.php` (bestehende Datei sichern, danach ersetzen)

Keine SQL-Migration, Einstellung, Asset-Version oder Aktivierung erforderlich. Der Nutzer führt den Upload aus. Die Paketliste begrenzt einen Git-basierten Gesamtupload nicht automatisch. Die bestehende Zonenblock-Erweiterung im gemeinsamen Parser bleibt erhalten; ihre bereits vorhandenen Abhängigkeiten bleiben erforderlich.

Rückweg: bisherigen `FreightMatrixParser.php` wiederherstellen; die danach unbenutzte neue Parserdatei kann liegen bleiben. Kein Datenbank-Restore. Bereits importierte Matrizen verwenden das unveränderte gespeicherte Matrixformat.

## Offene Abnahme und Bestandsabweichungen

Upload und Zielsystemprüfung offen. Abschlusskriterium: Nach Upload im tatsächlich ausgelieferten System die Vorlage über den vorhandenen Vorschauweg prüfen: AT, sechs Zeilen, sechs Zonen, 36 Stückpreise und richtige PLZ-Zuordnung; Desktop/Mobil kontrollieren. Ein produktiver Schreibtest erfordert eine konkret autorisierte Testmatrix. Die lokalen Prüfungen umfassen nicht den vollständig angemeldeten Produktivablauf oder eine neue Prüfung aller Rollen.

Die unveränderte Vorschau verwendet weiterhin eine breite horizontale Scrolltabelle und einen lokalen Zurück-Button in der Aktionsleiste statt `page_back_action()`. Dies entspricht nicht vollständig den aktuellen Vorgaben in `_docs/grafik-und-designregeln.md` (Tabellen/Responsive) bzw. dem globalen Rücksprung-Check. Keine Seite wurde bearbeitet; eine zusätzliche Oberflächenkorrektur ist nicht Teil dieser Parsererweiterung. Keine allgemeine Richtlinienkonformität behauptet.
