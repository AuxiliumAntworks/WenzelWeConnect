# Paketpreisimport mit einer Spalte „Zone“

Stand: 09.10.2026. Lokal geprüft und im Projektordner zum Nutzerupload bereitgestellt. Kein Upload durch den Agenten; produktive Abnahme offen.

## Vorlage und Verhalten

Die vom Nutzer ausdrücklich für **Paketversand** gelieferte Tabelle enthält ausschließlich „Zone“ als Preisüberschrift und sieben Zeilen „bis … kg“. Im bestehenden Import **Paketpreise** auswählen und die gesamte Tabelle einfügen. Markdown, Excel-Tabulatortext und Semikolontext werden unterstützt.

Die einzige Preisspalte wird intern als Zone 1 geführt. Ohne PLZ-Block werden keine Postleitzahlen oder geografischen Bereiche erfunden und kein neues geografisches Zonenmodell erzeugt. Land, Lademittel sowie eine bereits vorhandene Matrix-/Zonenmodellzuordnung bleiben im bestehenden Importkontext. Die bisherige Vorschau weist auf die fehlende PLZ-Struktur hin; das verhindert den Import dieser Vorlage nicht.

| Gewichtsobergrenze | Preis je Paket |
| --- | ---: |
| 3 kg | 10,64 € |
| 5 kg | 12,45 € |
| 10 kg | 14,25 € |
| 15 kg | 16,29 € |
| 20 kg | 20,06 € |
| 25 kg | 23,21 € |
| 31,5 kg | 26,64 € |

Je Zeile ein Paket mit gespeicherter Gewichtsobergrenze und unverändertem Preis. Keine Division durch Gewicht oder Staffelnummer und keine erfundenen unteren Gewichtsgrenzen. Die Ausnahme für den fehlenden PLZ-Block gilt nur für die einzelne unnummerierte Spalte „Zone“; bestehende nummerierte Paket-Zonentabellen behalten ihre PLZ-Prüfung. Zusätzliche Preis-/Zonenspalten neben einer unnummerierten „Zone“, ungültige Preise und doppelte oder absteigende Gewichtsgrenzen werden abgewiesen.

## Prüfung

- Original-Markdown vor Änderung als nicht erkannter Kopf reproduziert. Danach alle sieben Werte und Gewichtsgrenzen geprüft; TSV, Semikolon, quotierte Zellen, BOM/CRLF, geschützte Leerzeichen, Windows-1252 und Wiederholung eingeschlossen. Keine PLZ-Daten oder Länderangaben aus der Quelle erfunden.
- Isolierte lokale MariaDB ohne Netzwerk: Speichern/Neuladen, Ersetzen/Aktualisieren, Wiederholung und unveränderte Daten bei ungültigem Import. Keine Zonenmodelle/PLZ-Bereiche ohne Quelldaten erzeugt. Temporäre Testdatenbanken wieder entfernt.
- Tatsächlicher Angebots-Speicherservice mit synthetischen Requests: sieben Preise, Gewichtsbeschriftungen, Angebots-Snapshots, Wiederholung und unveränderte andere Angebote/Bausteine geprüft.
- Bestehende fünfzonige Paketvorlage, Inline-LDM-/LDM-, Preisbasis-, Euro-/Einwegpaletten-, Einzelpreis-, Zonenblock-, Auslagerungs-, Matrixspeicher- und PDF-Renderer-Regressionen bestanden. PHP-Syntax geprüft.
- Bestehende echte Import-/Vorschau-Views in synthetischer Browserhülle bei 1440/390 px geprüft und angesehen: Auswahl PP, sieben Zeilen/eine Zone, Vorschau/Bestätigung, Dateiimport, Fehlermeldungen und horizontale Erreichbarkeit der Preisspalte. Keine View, Navigation, Beschriftung, CSS-/JS-Datei oder Berechtigung geändert.
- 14 relevante Serverdateien vor Umsetzung und vor Bereitstellung ausschließlich lesend per SFTP mit dem Ausgangsstand abgeglichen; ohne Abweichung.

## Upload und Rückweg

Nur **`app/Services/FreightMatrixParcelParser.php`** sichern und hochladen; Paketliste `matrix-paketpreise-einzelzone-upload.json`. Die zuvor bereitgestellten Paketpreis- und LDM-Erweiterungen bleiben erhalten. Keine Migration, Einstellung oder Asset-Aktualisierung erforderlich. Der Nutzer führt den Upload aus. Diese Version ersetzt den Hash der Parserdatei im früheren Paketpreis-Paket.

Rückweg: diese eine Parserdatei aus der Sicherung wiederherstellen. Bereits gespeicherte Matrizen verwenden das bestehende Datenformat; kein Datenbank-Restore.

## Offene Abnahme

**Lokal geprüft und bereitgestellt; Upload und Zielsystemprüfung offen.** Abschlusskriterium: Nach Nutzerupload die Originalvorlage im bestehenden Vorschauweg mit Auswahl „Paketpreise“, einer Zone, sieben Gewichtsgrenzen und sieben unveränderten Preisen auf Desktop/Mobil prüfen. Produktiver Schreibtest nur mit konkret autorisierter Testmatrix/Testangebot. Keine operativen Datensätze verändert.

Die lokalen Seitenhüllen ersetzen keinen vollständig angemeldeten Produktivablauf. Bestehende mobile Scrolltabelle und allgemeine Bestandsdarstellung bleiben unverändert; keine allgemeine Richtlinienkonformität oder neue Rollen-/Mandantenabnahme behauptet.
