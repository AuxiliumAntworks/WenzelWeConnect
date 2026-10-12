# Matriximport: Paketpreise nach Gewicht

Stand: 09.10.2026. Isoliert umgesetzt und lokal geprüft; nach abschließendem Serverabgleich im Projektordner zum Nutzerupload bereitgestellt. Kein Upload und keine produktive Abnahme durch den Agenten.

## Bedienung und bestätigte Zuordnung

In der vorhandenen **Preisbasis der Importdaten** in Matrixverwaltung und Angebotsimport gibt es zusätzlich **Paketpreise**. Die Preise bleiben je Paket unverändert; es wird weder durch das Gewicht noch durch die Staffelnummer geteilt. Palettenpreise und Sendungspreise behalten ihren bisherigen Ablauf. Die Vorschau benennt Paketpreise ausdrücklich; die Auswahl bleibt beim anschließenden Import sowie im Fehlerentwurf des Angebots erhalten.

Die vollständige Tabelle mit Zonenüberschrift, PLZ-Block und Gewichtspreisen über das bestehende Einfügefeld oder als Tabulator-/Semikolondatei importieren. Auch die übermittelte Markdown-Tabelle wird erkannt. Kein neuer XLSX-Upload. Land und Lademittel kommen weiterhin aus den vorhandenen Importangaben. Dort ein passendes Paket-Lademittel auswählen; die Preisbasis überschreibt das gewählte Lademittel nicht.

Nutzerbestätigung vom 09.10.2026: Der PLZ-Block der Quelle ist um eine Spalte nach links gegenüber den Zonenüberschriften versetzt. Eine vollständig ausgerichtete Tabelle wird ebenfalls unterstützt. Die Ausrichtung bleibt für den ganzen PLZ-Block gleich.

| Zone | PLZ-Bereiche |
| --- | --- |
| 1 | 80xx–81xx |
| 2 | 82xx–85xx, 74xx–75xx |
| 3 | 10xx–19xx, 22xx–32xx, 34xx, 40xx, 43xx–46xx, 48xx–49xx, 53xx, 55xx–56xx, 70xx–73xx, 86xx–89xx, 90xx–95xx |
| 4 | 20xx–21xx, 33xx, 35xx–39xx, 41xx–42xx, 47xx, 50xx–52xx, 54xx, 57xx, 62xx–63xx, 96xx–98xx |
| 5 | 60xx–61xx, 64xx–69xx, 99xx |

`80xx–81xx` wird mit dem bestehenden PLZ-Service zu 8000–8199. Zusammenhängende Bereiche derselben Zone werden wie bisher vereinigt.

Sieben Staffeln mit jeweils fünf identischen Zonenpreisen:

| Bis kg | Preis je Paket |
| --- | ---: |
| 3 | 10,64 € |
| 5 | 12,45 € |
| 10 | 14,25 € |
| 15 | 16,29 € |
| 20 | 20,06 € |
| 25 | 23,21 € |
| 31,5 | 26,64 € |

Jede Preiszeile enthält technisch ein Lademittel und die tatsächliche Gewichtsobergrenze. Es werden keine unteren Gewichtsgrenzen erfunden. Die bestehende Beschriftung ist „bis … kg“. Die zentrale Matrix speichert die Gewichtsgrenzen numerisch; die bestehende Angebotskopie bewahrt die Staffelbeschriftung und die Preise. Das bestehende Paketversand-Kennzeichen am Zonenmodell wird verwendet.

Beim neuen Format führt eine ausdrücklich abweichend gewählte Paletten-/Sendungspreisbasis zu einem Hinweis, „Paketpreise“ auszuwählen. Bereits offene alte Formulare ohne Preisbasisfeld bleiben kompatibel und erkennen das neue Format automatisch. Bestehende Tabellen mit technischen Gewicht-von/bis-Spalten unterstützen ebenfalls die zusätzliche Preisbasis. Doppelte/absteigende Gewichtsgrenzen, fehlende Preise, ungültige PLZ und zusätzliche unbezeichnete Werte verhindern den Import.

## Prüfungen

- Exakte Nutzerquelle als TSV-Fixture, zusätzlich ausgerichtete Spalten, Markdown, Semikolon, quotierte Zellen, BOM/CRLF, geschützte Leerzeichen, Windows-1252 und abgeschnittene Leerzellen am Zeilenende. Alle 35 Preise, sieben Grenzen und vollständigen PLZ-Bereiche gegen unabhängige Erwartungen geprüft.
- Isolierte lokale MariaDB ohne Netzwerk und ausschließlich synthetische Daten: Vorschau, Speichern/Neuladen, Ersetzen/Aktualisieren, wiederholter Import, Zonenmodell-Wiederverwendung und Paketkennzeichen. Ungültige Importe lassen gespeicherte Daten unverändert. Testdatenbanken anschließend entfernt.
- Tatsächlicher Angebots-Speicherservice mit synthetischen Requestdaten: 35 Preise, Gewichtsbeschriftungen, erneuter Import, Angebots-Snapshots, unveränderte andere Angebote/Bausteine und beibehaltene PP-Auswahl im Fehlerentwurf. Kein produktiver Schreibtest.
- Bestehende Paletten-/Sendungspreis-, Euro-/Einwegpaletten-, Einzelpreis-, Zonenblock-, LDM-, Format-, Matrixspeicher-, Schema-, PDF-Renderer- und Auslagerungsregressionen bestanden. Syntax des endgültigen PHP-Pakets geprüft.
- Echte betroffene Views mit synthetischer Seitenhülle bei 1440 und 390 px im Browser geprüft und angesehen: leere/befüllte Felder, lange Standortnamen, alle Preisbasis-Optionen, Auswahlwechsel, Pflichtfeld, Vorschau, Dateiimport und Fehlerzustand. Feldkanten und Höhen gemessen; Desktop zweispaltig, Mobil einspaltig. Rücksprünge stehen vorher/nachher einmal über `page_back_action()` im gemeinsamen Kopf; Ziele unverändert. Der bestehende horizontale Scrollbereich macht die letzte Zone erreichbar.
- Gemeinsames Muster `wc-form-grid`/`wc-field` mit vorhandenem `uk-select`; keine neuen Styles, Assets, Routen oder Berechtigungsänderungen. Nur Option, Hilfetext und Paketpreis-Beschriftungen ergänzt. CSS-/JS-Versionierung daher nicht betroffen.
- Relevante Produktivdateien vor Umsetzung und vor Bereitstellung lesend per SFTP abgeglichen. Datenbankschema zusätzlich ausschließlich lesend geprüft: Gewichtsspalten, nicht eindeutige Mengen-/Gewichtsindizes und Paketkennzeichen sind vorhanden.

## Upload und Rückweg

Sechs Laufzeitdateien gemäß `matrix-paketpreise-import-upload.json` als zusammengehöriges Paket hochladen. Zuerst die neue Parserklasse, dann Parser/Preisbasis-Service, dann die drei Views. Vorhandene Dateien zuvor sichern. Der Nutzer startet den Upload selbst; die Paketliste begrenzt einen allgemeinen Projekt-/Git-Upload nicht automatisch.

Keine neue Migration, kein Aktivierungsschalter und keine Assetänderung erforderlich. Voraussetzung ist der vorhandene Gewichtsstaffel-Schemastand aus Migration 220; auf dem lesend geprüften Zielsystem vorhanden. Keine erneute Ausführung dieser alten Migration nötig.

Rückweg: die fünf ersetzten Dateien gemeinsam auf den gesicherten Stand zurücksetzen. Die dann unbenutzte neue Parserklasse darf liegen bleiben. Keine Datenbank zurückspielen; bereits importierte Paketmatrizen verwenden das bestehende Speicherformat. Während der kurzen Paketbereitstellung neu geöffnete PP-Formulare erst verwenden, wenn alle Dateien hochgeladen sind; bestehende FP/VP-Formulare bleiben kompatibel.

## Offene Abnahme

**Lokal geprüft / im Projektordner bereitgestellt; Upload und produktive Abnahme offen.** Abschlusskriterium: nach Nutzerupload bei normalem Neuladen beide Preisbasis-Auswahlen kontrollieren und die neue Vorlage im bestehenden Vorschauweg mit fünf Zonen, sieben Staffeln, 35 unveränderten Preisen und PP-Beschriftung auf Desktop/Mobil prüfen. Ein produktiver Schreibtest benötigt eine konkret autorisierte Testmatrix beziehungsweise ein Testangebot; operative Daten wurden nicht zu Prüfzwecken verändert.

Die lokalen Seitenhüllen ersetzen keinen vollständig angemeldeten Produktivablauf. Rollen-/Mandantenprüfungen wurden unverändert übernommen und nicht neu produktiv abgenommen. Die unveränderte breite Vorschautabelle bleibt eine Bestandsabweichung von `_docs/grafik-und-designregeln.md`, Abschnitt „Tabellen und Listen“/„Responsive Regeln“; kein pauschaler Tabellenumbau beauftragt. Vorhandene Import-Textareas wurden nicht bearbeitet. Keine uneingeschränkte Richtlinienkonformität behauptet.
