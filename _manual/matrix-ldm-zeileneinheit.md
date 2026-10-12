# Matriximport: LDM-Einheit in den Staffelzeilen

Stand: 09.10.2026. Lokal geprüft und im Projektordner für den Nutzerupload bereitgestellt. Agent hat nicht hochgeladen; Zielsystemprüfung steht aus.

## Fehler und Korrektur

Die Nutzerquelle beginnt mit einer leeren Kopfzelle vor „Zone 1“ und enthält elf ausgerichtete PLZ-Zeilen. Erst in der Preisstaffel steht die Einheit, etwa `0,5 LDM`. Der Importauswahl-Service machte daraus bisher einen allgemeinen Stückzahlkopf; der exakte Fehler „Zeile 13: Nummer in der ersten Spalte „0,5 LDM“ konnte nicht gelesen werden.“ wurde vor der Änderung reproduziert.

Der Service erkennt LDM/Lademeter nun auch als Einheit der ersten Datenspalte unter einem leeren oder freien Kopftext und verwendet den vorhandenen LDM-Parser. Zahlenwert, Dezimalkomma, Staffelbeschriftung und Quellenzeile bleiben erhalten. Gemischte oder beschädigte Mengen-/Einheitenangaben in diesem Format werden abgewiesen. Bereits ausdrücklich bezeichnete LDM-/Gewichtsspalten und Palettentabellen behalten ihren bisherigen Weg.

Die Auswahl der Preisbasis bleibt maßgeblich:

- FP (bestehende Auswahl „Palettenpreise“): Quellbetrag unverändert.
- VP („Sendungspreise“): Quellbetrag durch den tatsächlichen LDM-Wert teilen, bestehende Cent-Rundung. Beispielsweise 46,01 / 0,5 = 92,02; 76,85 / 1,5 = 51,23. Keine Division durch die interne Zeilennummer.

Keine neue Preisbasis oder automatische Uminterpretation des ausgewählten Preistyps. Keine Änderung an Views, Formularen, Navigation, Berechtigungen oder Speicherformat. Die Korrektur betrifft den vorhandenen Import mit ausdrücklicher Preisbasis-Auswahl; der bisherige Vertrag alter Aufrufer ohne Auswahl bleibt unverändert. Land und Lademittel stammen weiterhin aus dem Importkontext.

## Prüfungen

- Originalquelle als `tests/fixtures/freight_matrix_inline_ldm.tsv`: sieben Staffeln (0,5; 1; 1,5; 2; 2,5; 3; 3,5 LDM), fünf Zonen, 35 Preise. Alle Quellbeträge und vollständigen PLZ-Bereiche unabhängig geprüft; erste Preiszeile 13 und letzte Preiszeile 19 erhalten.
- Tabulator/Semikolon, quotierte Zellen, gekürzte Leerzellen, freie Kopf-/Titeltexte, Dezimalpunkt/-komma, LDM/Lademeter, Groß-/Kleinschreibung, BOM/CRLF, geschützte Leerzeichen und Windows-1252 geprüft. Wiederholung ändert Preise nicht. Gemischte Einheiten, Null-/Negativmengen und beschädigte Zahlen scheitern.
- Native isolierte MariaDB ohne Netzwerk und mit temporären synthetischen Datenbanken: beide Preisbasen speichern/neuladen/ersetzen/aktualisieren/wiederholen, LDM-Beschriftungen und PLZ erhalten, Zonenmodell wiederverwenden, ungültige Eingaben ohne Datenänderung. Datenbanken anschließend gelöscht.
- Tatsächlicher Angebotsimport-Service: beide Preisarten, 35 Werte, Staffelbeschriftungen, erneuter Import, Angebots-Snapshots sowie unveränderte andere Angebote/Bausteine geprüft.
- Bestehende Preisbasis-, LDM-, Einzelpreis-, Euro-/Einwegpaletten-, Zonenblock-, Paketpreis-, Auslagerungs-, Matrixspeicher- und PDF-Renderer-Regressionen bestanden. Syntax des endgültigen Pakets geprüft.
- Echte unveränderte Import-/Vorschau-Views mit synthetischer Seitenhülle im Browser bei 1440 und 390 px geprüft und angesehen: beide Preisbasen, Vorschau/Bestätigung, Dateiimport, Fehlerzustand und letzte Zone über bestehenden Scrollbereich erreichbar. Keine Oberflächenänderung und kein CSS-/JS-Cachewechsel.
- 13 relevante Produktivdateien vor Umsetzung und unmittelbar vor Bereitstellung ausschließlich lesend abgeglichen; keine Abweichungen zum lokalen Ausgangsstand.

## Upload und Rückweg

Nur **`app/Services/FreightMatrixImportSelection.php`** sichern und hochladen, siehe `matrix-ldm-zeileneinheit-upload.json`. Bestehende Paketpreis-Erweiterung bleibt enthalten. Keine Migration oder Einstellung erforderlich. Diese Version ersetzt den Hash derselben Datei im vorherigen Paketpreis-Paket; die übrigen dortigen Dateien bleiben unverändert.

Rückweg: nur die gesicherte Service-Datei wiederherstellen. Bereits gespeicherte LDM-Matrizen bleiben im bestehenden Format erhalten; kein Datenbank-Restore.

## Offene Abnahme

Upload durch den Nutzer und anschließende Prüfung des tatsächlich geladenen Stands stehen aus. Abschlusskriterium: Originalquelle mit der gewünschten Preisbasis im bestehenden Vorschauweg ohne Nummernfehler, mit sieben Zeilen, fünf Zonen und 35 korrekten Preisen anzeigen. Produktive Schreibtests nur mit konkret autorisierter Testmatrix beziehungsweise Testangebot; keine operativen Datensätze zu Prüfzwecken verändert.

Die lokale Seitenhülle ist kein vollständig angemeldeter Produktivablauf. Bestehende Rollen-/Mandantenprüfungen und die mobile Scrolltabellen-Darstellung wurden nicht verändert oder umfassend neu abgenommen. Keine allgemeine Designkonformität behauptet.

Bestandsgrenze der Vorschau: Die vorhandenen allgemeinen FP/VP-Texte sprechen auch beim bisherigen LDM-Format von Paletten; die erste Vorschautabellenspalte zeigt interne Zeilennummern. Die tatsächlich gespeicherten Staffelbeschriftungen sind „0,5 LDM“ bis „3,5 LDM“ und wurden geprüft. Eine zusätzliche Änderung dieser Vorschautexte/-spalten wurde nicht vorgenommen.
