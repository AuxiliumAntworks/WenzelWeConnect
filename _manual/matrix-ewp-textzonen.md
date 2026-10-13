# EWP-Matrix mit Textzonen und Höchstgewichten

Stand: 12.10.2026. Isoliert umgesetzt und lokal geprüft. Nach erneutem lesendem Serververgleich im normalen Projektordner zum Nutzerupload bereitgestellt. Kein Agenten-Upload, keine produktive Import-/Speicheraktion; Zielsystemabnahme offen.

## Bestätigte Vorlage und Bedienung

Nutzerentscheidung 12.10.2026: neues Zonenmodell mit Regionsnamen statt PLZ. EWP bedeutet Einwegpalette; 100 und 150 kg sind Höchstgewichte je Palette. Alle zwölf Beträge sind Preise je Palette, ohne Division durch Gewicht oder Staffelnummer.

| Staffel | Zone 1 | Zone 2 | Zone 3 | Zone 4 | Zone 5 | Zone 6 |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| EWP – 100 kg | 24,78 € | 33,10 € | 34,74 € | 42,62 € | 45,92 € | 53,83 € |
| EWP – 150 kg | 27,98 € | 37,38 € | 39,21 € | 48,11 € | 51,82 € | 60,79 € |

1. Graz
2. Stmk., südl.Bgld.
3. Wien, nördl.Bgld. Ktn.
4. Sbg., NÖ, OÖ
5. Tirol, Osttirol
6. Vorarlberg

Die spaltengetreue [Importvorlage](matrix-ewp-textzonen-vorlage.txt) enthält Tabulatoren. Den gesamten Inhalt in das bestehende Excel-/CSV-Importfeld kopieren. Alternativ eine Tabulator- oder Semikolondatei verwenden; auch vollständige Markdown-Tabellen werden erkannt. Die zahlreichen leeren Einzeltabellen aus der Chatübertragung sind keine Spaltenstruktur und werden nicht heuristisch rekonstruiert. Kein neuer XLSX-Upload.

Im bestehenden Import **Palettenpreise** auswählen. Land Österreich und Lademittel Einwegpalette im vorhandenen Matrix-/Angebotskontext wählen; der Parser überschreibt diese Stammdaten nicht aus einer Überschrift. Absendeort angeben und beim ersten Import die bestehende Option **fehlende Zonen und Zonenmodell zentral anlegen/synchronisieren** aktivieren. Danach Vorschau prüfen und regulär importieren. Bereits geöffnete ältere Formulare ohne Preisbasisfeld erkennen das Format ebenfalls.

Die zentrale Matrix speichert je Staffel eine Palette, die numerische Gewichtsobergrenze und die Beschriftung „bis 100 kg“ bzw. „bis 150 kg“. Keine erfundenen Untergrenzen. Die Angebotskopie/Snapshots behalten Preise, Gewichtsbezeichnungen und Regionsnamen. Textzonen besitzen keine automatische PLZ-Zuordnung; Grenzen werden nicht aus Bundeslandnamen abgeleitet.

## Umsetzung und Bestandsschutz

- Neue Parserklasse unter `app/Services/`, angebunden an beide vorhandenen Import-Parserwege. Keine neuen HTTP-Pfade, Monolith-/Übergangshandlererweiterung oder fachliche Änderung bestehender Formate.
- Neues zentrales Modell über den vorhandenen Speicherweg. Textmodelle vergleichen Zonennummern und vollständige Regionsnamen. Ein gleich nummeriertes PLZ-Modell oder abweichende Regionsnamen sind kein Treffer. Wiederholter Import verwendet das passende Modell; Namenskollisionen verändern kein anderes Modell.
- Regionsnamen werden in den vorhandenen Zonenfeldern gespeichert, niemals als fingierte PLZ. Landesweite Zonenstammdaten werden durch diesen Textimport nicht umbenannt. Bei Import in eine bestehende Matrix werden frühere PLZ-Zuordnungen ausschließlich an den betroffenen Matrixzonen entfernt; das alte zentrale PLZ-Modell bleibt unverändert.
- Textimport innerhalb einer bestehenden Transaktion, andernfalls eigene Transaktion. Fehlendes Modell/Absendeort, ungültige Daten und spätere Datenbankfehler hinterlassen keine Teiländerungen. Keine Laufzeitmigration im neuen Parserpfad.
- Vorschau zeigt Regionsnamen unter den Zonennummern und benennt die Textzonen-Struktur. Bestehende Klassen `w-matrix-table`, `w-small`, `w-muted`, Warn-/Hinweisflächen und `page_back_action()` bleiben erhalten. Keine neuen Styles, Assets, Editor- oder Navigationsänderungen.

## Lokale Prüfnachweise

- `freight_matrix_ewp_text_zones_test.php`: alle zwölf unabhängig erwarteten Preise, zwei Höchstgewichte, sechs Regionsnamen; TSV, Semikolon, Markdown/fette Zellen, optionale leere führende Regionszelle, quotierte Zellen, BOM/CRLF, Windows-1252, geschützte Leerzeichen, Gedankenstrich und Wiederholung. Ungültige/fehlende Preise, überlange/HTML-Regionsnamen, zusätzliche Spalten, doppelte Zonen, falsche Preisbasis, fehlende Regionen und doppelte/absteigende/null Gewichte werden abgewiesen.
- `freight_matrix_ewp_text_zones_storage_test.php`: echte lokale MariaDB über Unix-Socket, Netzwerk abgeschaltet, Event-Scheduler aus, zufällig benannte synthetische Testdatenbank danach entfernt. Speichern/Neuladen, Ersetzen/Aktualisieren/Wiederholung, Regionsnamen nach normaler Zonensynchronisation, Text-/PLZ-Modelltrennung, Namenskollisionen, unveränderte andere Matrix/alte PLZ-Modelle und vollständiger Rollback bei künstlichem spätem Datenbankfehler.
- `offer_freight_ewp_text_zones_import_test.php`: echter Angebots-Speicherservice mit synthetischen Requests. Alle zwölf Angebots- und Snapshotpreise, beide Gewichtsbezeichnungen, alle Regionsnamen, Lademittel, erneuter Import und unveränderte andere Angebote/Bausteine. Enthält die bisherigen FP/VP/PP-Requestregressionen. Keine produktiven Angebote verändert.
- 17 PHP-Testprogramme zu Parsern, LDM, Formaten, Zonenimport, Schema, Angebotsmatrix, Snapshot-Isolation, PDF-Renderer und Monolithauslagerung bestanden; zusätzlich sieben bisherige MariaDB-Speichertests. Der LDM-Test mit manuellen `require_once`-Einträgen lädt jetzt auch die neue Parserklasse. Sämtliche geänderten/neuen PHP-Dateien und Klassenimporte geprüft.
- `freight_matrix_ewp_text_zones_browser_test.js`: tatsächliche Views mit synthetischer Seitenhülle bei 1440 und 390 px. Leeres Formular pixelgleich zum lesend aufgenommenen Bestand, befülltes Formular/langer Standortname, Preisbasiswechsel, Feldkanten/-höhen, Vorschau mit zwölf Preisen/sechs Regionsnamen, letzter Zonenspalte, Fehlerzustände, versteckter Preisbasiswert und Dateiimport geprüft. Browser-POST prüft den Formularvertrag; echte Datenpersistenz separat durch obige MariaDB-Tests. Bestehender Einzelzonen-Paketbrowser-Test ebenfalls bestanden.
- Gesamte Desktop-/Mobilvorschau und Fehleransicht visuell angesehen. Rücksprung vorher/nachher einmal im gemeinsamen Kopf, gleiche Ziele; Abbrechen bleibt eigene Aktion. Screenshots unter `_docs/pruefnachweise/matrix-ewp-textzonen/`.
- Bekannte Bestandsabweichungen: horizontal scrollende Vorschautabelle gegenüber `_docs/grafik-und-designregeln.md`, „Tabellen und Listen“/„Responsive Regeln“; alle Zonen bleiben erreichbar. Technischer Designcheck meldet vorher und nachher dieselbe eine Inline-Style-Stelle am unveränderten versteckten Textarea. Keine pauschale Designkonformität behauptet, kein zusätzlicher Tabellen-/Editorumbau.
- Zehn relevante Serverdateien vor Umsetzung und unmittelbar vor Bereitstellung ausschließlich lesend per SFTP gegen die lokale Ausgangsbasis abgeglichen. Authentifizierung, Rechte, Sysadmin-Regel, CSRF und vorhandene Importprotokollierung bleiben unverändert; keine neue produktive Rollen-/Mandantenabnahme.

## Upload, Voraussetzungen und Rückweg

Die sechs Laufzeitdateien in der Reihenfolge der [Uploadliste mit SHA-256](matrix-ewp-textzonen-upload.json) hochladen:

1. `app/Services/FreightMatrixPalletWeightParser.php` (neu)
2. `app/Services/ZoneModelService.php`
3. `app/Services/FreightMatrixImportService.php`
4. `app/Views/settings/tariff-matrix-preview.php`
5. `app/Services/FreightMatrixParser.php`
6. `app/Services/FreightMatrixImportSelection.php`

Vorher die fünf bestehenden Serverdateien sichern, zwischenzeitliche Änderungen abgleichen. Der Nutzer startet den Upload. Tests, Nachweisbilder, Vorlage und Dokumentation nicht als Laufzeitdateien hochladen; ein allgemeiner Projektupload würde auch parallele fremde Änderungen erfassen.

Keine neue Migration, Runtime-Abhängigkeit, Einstellung oder Aktivierung erforderlich. Benötigt wird das bestehende Zonenmodell-/Gewichtsstaffelschema (unter anderem Migration 220); keine erneute Ausführung alter Migrationen. Keine Assets geändert, daher keine neue Asset-Version nötig. Neue Vorlage erst nach vollständigem Paketupload verwenden. Bestehende Importformulare und übrige Formate behalten ihren Ablauf.

Rückweg: die fünf ersetzten Dateien gemeinsam auf die unmittelbar vorher gesicherten Stände zurücknehmen; neue ungenutzte Parserklasse kann liegen bleiben. Kein Datenbank-Restore. Bereits gespeicherte Textzonen und Gewichtspreise bleiben im vorhandenen Speicherformat erhalten; die neue Quelle ist mit dem alten Parser anschließend nicht erneut importierbar. Nicht durch erneuten Altimport historische Angebotskopien rekonstruieren.

## NIS2 im betroffenen Umfang

Offizielle Grundlagen am 12.10.2026 geprüft: [Richtlinie (EU) 2022/2555, Art. 20/21/23](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de), [NISG 2026 § 24 – Anwendungsbereich](https://www.ris.bka.gv.at/Dokumente/Bundesnormen/NOR40273885/NOR40273885.html), [§ 25 – Unternehmensgröße](https://www.ris.bka.gv.at/eli/bgbl/i/2025/94/P25/NOR40273886), [§ 51 – Inkrafttreten/Übergang](https://ris.bka.gv.at/Dokumente/Bundesnormen/NOR40273912/NOR40273912.html) und [amtliche FAQ](https://www.bundesamt-cybersicherheit.gv.at/faq/gesetzgebung.html). Laut FAQ gilt das NISG 2026 vollständig seit 01.10.2026; erforderliche Maßnahmen gelten ab diesem Zeitpunkt. Sektor, Unternehmensgröße und behördliche Einstufung sind betreiberbezogen zu prüfen. Die bestehende offene rechtliche Betroffenheit wird hier nicht als geklärt ausgegeben und erfordert keine abweichende Entscheidung über diesen eng begrenzten Import.

Relevante technische Risiken: falsche Preis-/Zonenzuordnung, Verwechslung zentraler Modelle, Teilimporte, HTML aus Quelltext sowie unkontrollierte Bereitstellung. Maßnahmen/Nachweise: strenge Spalten-/Preis-/Gewichtsvalidierung, begrenzte und escaped Regionsnamen, vorbereitete SQL-Parameter, getrennte Text-/PLZ-Signaturen, Kollisionsschutz, Transaktion mit geprüftem Rollback, isolierte synthetische Daten, lesender Serverabgleich und abgegrenzte Uploadliste. Keine neuen externen Runtime-URLs/Abhängigkeiten oder Secrets; Rechte, MFA/Geräteprüfung, Mandantenkontext und bestehende Import-Auditpfade bleiben erhalten. Die lokale Playwright-Installation gehört ausschließlich zur temporären Testumgebung.

Betriebsverantwortliche sichern vor Upload die betroffenen Dateien und überwachen reguläre Importfehler/Protokolle. Fehlerhafte Importe nicht durch Datenbank-Restore korrigieren. Bei tatsächlichem Integritäts-/Sicherheitsvorfall gelten Bewertung, Verantwortlichkeiten und Meldeprozesse aus `07-sicherheit-und-notfall.md`; organisatorische Pflichten bleiben beim Betreiber. Keine NIS2-Konformitätsbehauptung.

## Offene Abnahme

**Bereitgestellt, nicht hochgeladen oder produktiv abgenommen.** Abschlusskriterium nach Nutzerupload: bei normalem Neuladen erkennt die echte Vorschau zwei Staffeln, sechs Regionsnamen und zwölf unveränderte Preise; Desktop und Mobil einschließlich letzter Zone prüfen. Ein produktiver Schreibtest braucht eine konkret autorisierte Testmatrix/ein Testangebot. Es wurden weder ein operatives Zonenmodell angelegt noch produktive Angebote, PDFs, Freigaben, Kundenlinks oder Versandvorgänge verändert. Authentifizierter Zielsystemablauf und produktive Gesamt-PDF-/Versandprüfung sind nicht durch die synthetischen Tests ersetzt.
