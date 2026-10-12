# Matrix-Import mit waagerechten Palettenstaffeln

Stand: 07.10.2026. Lokal geprüft und zum Nutzerupload vorgesehen; kein Upload und keine produktive Abnahme durch den Agenten.

## Bedienung

Die neue Vorlage wird über den bestehenden Excel-Einfüge-/CSV-Import erkannt. In Excel den vollständigen Bereich **A1:AK31** kopieren und in das vorhandene Importfeld einfügen; alternativ eine mit Tabulator oder Semikolon getrennte CSV verwenden. Ein direkter XLSX-Dateiupload ist weiterhin nicht Bestandteil dieses Importwegs. Originaldatei unverändert lassen.

Ein Block besteht aus `Zone N:`, PLZ-Liste, `Palettenanzahl …` und `Frachtpreis:`. Leerzeilen und die leeren Spalten vor den Preisen sind zulässig. Die Vorschau und die gespeicherte Matrix verwenden weiterhin die bestehenden Komponenten: Palettenstaffeln untereinander, Zonen nebeneinander. Keine Änderung an Views, CSS, JavaScript, Navigation oder Berechtigungen.

Bestätigte Nutzerentscheidungen vom 07.10.2026:

- Die Werte sind Gesamtpreise je Sendung. Der Import teilt durch die jeweilige Palettenanzahl und rundet wie der bestehende VP-Import auf zwei Nachkommastellen. Beispiel: 96 EUR für zwei Paletten ergibt 48 EUR je Palette. Erneuter Import teilt nicht nochmals durch die Palettenanzahl.
- Der achte Block mit PLZ 67–69 wird als Zone 8 übernommen. Die doppelte Bezeichnung „Zone 7“ wird nur bei der bestätigten Achtblockfolge 1,2,3,4,5,6,7,7 mit den letzten PLZ-Bereichen 60–66 und 67–69 korrigiert und in der Vorschau erklärt. Andere doppelte Zonennummern werden abgewiesen.

Land und Absendeort kommen wie bisher aus dem Importkontext; eine optionale Metazeile `Land` hat Vorrang. In der zentralen Vorschau wird bei fehlendem Land das Land der gewählten Matrix verwendet. Die Gewichtsangabe 680 kg pro Palette wird als Quellenhinweis angezeigt, nicht als Gesamtgewichts-Preisstaffel gespeichert. Lademittel, Gewichtsgrenzen und Abmessungen weiterhin in den bestehenden Zuordnungen erfassen.

Alle Quellpreise bleiben fachlich erhalten, einschließlich des auffälligen Sendungspreises von 1.249 EUR bei 32 Paletten im letzten Block. Keine eigenmächtige Preiskorrektur. Die bestehende Rundung auf Preise je Palette kann beim späteren Zurückmultiplizieren Centdifferenzen verursachen.

## Prüfung

- Original-XLSX ausschließlich lesend extrahiert: 33 Palettenstaffeln, acht Zonen, 264 Preise und sämtliche PLZ-Listen gegen die Importergebnisse verglichen.
- Regressionen für Tabulator-/Semikolon-Import, Leerzeilen/Leerspalten, optionale Landangabe, Dezimal-/Tausenderdarstellung, Nullpreise, unvollständige Blöcke, ungültige Preise und doppelte Paletten-/Zonennummern.
- Native, netzwerklose lokale MariaDB mit ausschließlich synthetischer Datenbank: Vorschau, Speichern/Neuladen, Ersetzen, Aktualisieren, Wiederholung, Wiederverwendung des Zonenmodells, PLZ-Zuordnung und unveränderte Daten nach ungültigem Import geprüft. Testdatenbank anschließend entfernt.
- Bestehende LDM-, VP-, Format-, Matrixspeicher-, Schema-, PDF-Renderer- und Monolithauslagerungsprüfungen bestanden; Syntax aller vier Laufzeitdateien geprüft.
- Bestehende Import-Vorschau bei 1440 und 390 px mit synthetischen Daten visuell geprüft; zu äquivalenten bestehenden VP-Preisen pixelgleich. Zone 8 bleibt über den bestehenden horizontalen Scrollbereich erreichbar. Die vorhandene breite Scrolltabelle wurde gemäß Bestandsschutz nicht umgestaltet.
- Sechs relevante Produktivdateien vor Entwicklung und vor Bereitstellung ausschließlich lesend per SFTP mit dem Ausgangsstand verglichen.

## Upload, Rückweg und offene Abnahme

Vier Laufzeitdateien gemäß `matrix-zonenblock-import-upload.json`: zuerst `FreightMatrixZoneBlockParser.php` und `FreightMatrixImportService.php`, anschließend `FreightMatrixParser.php`, zuletzt `OfferSettingsController.php`. Die bereits vorhandenen drei Dateien vor dem Nutzerupload sichern. Der gemeinsam bearbeitete Controller enthält zusätzlich die parallel bereitgestellte Zeilenbeschriftungsänderung: deren `app/Services/OfferFreightRowLabelService.php` muss bereits vorhanden sein oder vorher mit hochgeladen werden. Diese Änderung wurde bei der Übernahme erhalten. Keine SQL-Migration, keine Einstellung und kein Aktivierungsschalter erforderlich. Der Nutzer startet den Upload selbst; eine Paketliste filtert nicht den bestehenden Git-basierten Gesamt-Upload.

Rückweg: Controller, Parser und Importservice gemeinsam auf den gesicherten Stand zurücksetzen. Die dann unbenutzte neue Parserklasse kann liegen bleiben. Kein Datenbank-Restore; bereits importierte Matrizen verwenden das unveränderte Bestandsformat.

Offen: Upload durch den Nutzer und anschließende Prüfung des tatsächlich ausgelieferten Stands. Abschlusskriterium: Im Zielsystem eine Vorschau der Vorlage mit 33 Zeilen, acht Zonen und 264 Preisen anzeigen und Desktop/Mobil kontrollieren. Ein produktiver Schreibtest benötigt eine konkret autorisierte Testmatrix; operative Matrizen wurden nicht zu Testzwecken verändert. Die lokale Vorschau verwendet die echte unveränderte View mit synthetischer Seitenhülle, keinen vollständig angemeldeten Produktivablauf.
