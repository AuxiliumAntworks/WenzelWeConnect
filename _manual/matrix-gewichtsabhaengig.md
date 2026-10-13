# Gewichtsabhängige Frachtmatrix importieren

Stand: 12.10.2026. Lokal geprüft und zum Nutzerupload im Projektordner bereitgestellt. Kein Upload, keine produktive Schreibaktion und keine produktive Abnahme durch den Agenten.

## Bestätigtes Verhalten

Neue Option **Gewichtsabhängige Frachtmatrix** unter **Preisbasis der Importdaten**, sowohl im Angebot als auch in der zentralen Matrixverwaltung. Nutzerbestätigung: 50 kg in Zone 1 kosten insgesamt **34,85 EUR**. Die Tabellenwerte sind Gesamtpreise je Sendung und Gewichtsstaffel. Keine Multiplikation mit kg, keine Division durch Gewicht oder Staffelnummer. Die Vorlage enthält 21 Obergrenzen (50, 100, 200 bis 2000 kg), fünf Zonen und 105 Preise; letzter Wert: 2000 kg / Zone 5 = 367,84 EUR.

Die Gewichtsspalte erlaubt `50 kg` und `bis 50 kg`. Gespeichert werden die tatsächliche Gewichtsobergrenze und die bestehende Beschriftung `bis … kg`; keine erfundenen unteren Grenzen. Die technische Menge 1 erhält die unveränderten Gesamtpreise im vorhandenen Speicherformat. Kein Paketversand-Kennzeichen. Land, Lademittel und sonstige Stammdaten stammen wie bisher aus dem gewählten Importkontext.

PLZ-Spalten bleiben exakt zugeordnet, einschließlich leerer Zellen: Zone 1: 80–85; Zone 2: 86–89 und 74–75; Zone 3: 90–95; Zone 4: 96–98; Zone 5: 99. Es werden die vorhandenen zweistelligen PLZ-Präfixe gespeichert, keine zusätzliche Landesannahme getroffen.

Excel-Zellen mit Tabulatoren, Semikolondateien und Markdown-Tabellen werden unterstützt. Freie Titel vor der Zonenüberschrift werden ignoriert. Fehlerhafte/fehlende Preise, unbeschriftete Zusatzspalten, doppelte Zonen, fehlende oder absteigende PLZ-Bereiche und nicht aufsteigende/ungültige Gewichtsgrenzen verhindern den Import. Vorhandene FP-, VP- und PP-Wege einschließlich alter Formulare ohne Auswahlparameter behalten ihren bisherigen Vertrag. Neue Gewichtsmatrizen ausdrücklich mit der neuen Option importieren.

## Upload und Rückweg

Genau fünf Laufzeitdateien, in der Reihenfolge aus `matrix-gewichtsabhaengig-upload.json`:

1. `app/Services/FreightMatrixWeightParser.php` (neu)
2. `app/Services/FreightMatrixImportSelection.php`
3. `app/Views/settings/tariff-matrix-preview.php`
4. `app/Views/settings/tariff-matrix-import-options.php`
5. `app/Views/offers/freight.php`

Vorhandene vier Dateien sichern und das Paket zusammenhängend hochladen. Der Nutzer führt den Upload selbst aus. Keine neue Migration, Runtime-Abhängigkeit, Einstellung oder gesonderte Aktivierung erforderlich. Vorhandenes Gewichtsstaffel-Schema und bestehende Importdienste bleiben Voraussetzung. Keine CSS-/JavaScript-Änderung, daher keine Asset-Versionierung erforderlich. Erst nach vollständigem Upload normal neu geladene Formulare mit der neuen Option verwenden; bereits geöffnete alte Formulare bleiben kompatibel. Die Paketliste begrenzt einen allgemeinen Projektupload nicht automatisch. Tests und Dokumentation sind keine Server-Laufzeitdateien.

Rückweg: die vier gesicherten Bestandsdateien zusammen wiederherstellen. Die anschließend unbenutzte Parserklasse darf liegen bleiben. Keine Datenbank zurückspielen; bereits importierte Werte bleiben im bestehenden Gewichtsstaffelformat erhalten.

## Prüfungen und Bestandsschutz

- Vor Eingriff und vor Bereitstellung die vier geänderten Bestandsdateien sowie Parser, Import-/Angebotsspeicherdienst und Matrixformular ausschließlich lesend per SFTP verglichen. Die betroffenen Bestandsdateien entsprechen dem lokalen Ausgangsstand. Entwicklung außerhalb des Uploadordners; vorhandene/parallele Änderungen erhalten.
- Parser: alle 105 Preise gegen unabhängige Erwartungen, alle 21 Gewichtsgrenzen und fünf PLZ-Zuordnungen; TSV/Semikolon/Markdown, quotierte Zellen, BOM/CRLF, geschützte Leerzeichen, freie Titel, leere Endzellen, Wiederholung und Fehlerfälle.
- Isolierte lokale MariaDB ohne Netzwerk/Events, ausschließlich temporäre synthetische Datenbanken: echter Angebots-Speicherdienst, 105 gespeicherte Preise und Gewichte, Angebots-Snapshots und Beschriftungen, Wiederholung/Zonenmodell-Wiederverwendung, unveränderte Nachbarangebote/-bausteine, Fehlerentwurf mit GW-Auswahl. Zentraler Import mit Aktualisieren/Ersetzen, keine vervielfachten Staffeln, kein Schreiben bei Validierungsfehlern. Testdatenbank nach Abschluss gelöscht.
- Neun Parser-/Bestandsregressionen (einschließlich FP/VP, Paket, EWP-Textzonen, Länder-Paketmatrix, LDM, Einzelpreis und Zonenblock), PHP-Syntax und Grafikrichtlinien-Scanner bestanden. Scanner ohne Treffer in den drei geänderten Views; dies ersetzt keine umfassende Designabnahme.
- Echte Angebots-/Matrix-/Vorschau-Views mit synthetischer Browserhülle und gemeinsamen Styles bei 1440 und 390 px geprüft und visuell angesehen. Leere/befüllte Auswahl, alle Preisbasiswerte, langer Standortname, Pflichtfeld, Feldkanten/-höhen, erhaltene Formularwerte/Aktionen, Fehlerdarstellung, Vorschau/Bestätigung und Direktimport per Datei. Alle 105 Vorschaupreise kontrolliert; letzte Zone im vorhandenen horizontalen Scrollbereich erreichbar.
- Gemeinsames `wc-form-grid`/`wc-field` mit bestehendem `uk-select`, gemäß `_docs/grafik-und-designregeln.md`, Abschnitt Formulare. Rücksprünge vor/nachher genau einmal über `page_back_action()` im gemeinsamen Kopf, Ziele erhalten. Nur beauftragte Option und ihre Erläuterungen ergänzt; Layout, Textareas, Navigation und Fachaktionen erhalten.

Testdateien: `tests/freight_matrix_weight_import_test.php`, `tests/offer_freight_weight_import_test.php`, `tests/freight_matrix_weight_browser_test.js`, erweitertes `tests/offer_freight_import_price_basis_browser_test.js`, Fixture `tests/fixtures/freight_matrix_weight.tsv`.

## Sicherheitsbezug / NIS2

Anforderungen im Umfang: Integrität importierter Frachtpreise, sichere Eingabeverarbeitung, Wirksamkeitsnachweise, nachvollziehbare Bereitstellung und Rückweg. Neue Parserklasse ohne SQL, Netzwerk oder Secrets; strikte Zahlen-/Spaltenvalidierung, bestehende Ausgabe-Escapes, keine neuen Abhängigkeiten oder externen Runtime-URLs. Bestehende Authentifizierung, Geräteprüfung, CSRF, Sysadmin-/Mandantenrechte und Speichertransaktionen unverändert. Ungültige Importe und unveränderte Nachbardaten mit synthetischen Speichertests belegt. Kein neuer produktiver Rollen-/Mandantentest und keine vollständige Sicherheitsprüfung behauptet.

Offizielle Grundlagen am 12.10.2026 geprüft: [NIS2, Artikel 20/21/23](https://eur-lex.europa.eu/legal-content/EN-DE/TXT/?from=EN&uri=CELEX%3A32022L2555), [österreichisches NISG 2026](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&FassungVom=2026-10-10&Gesetzesnummer=20013065), [amtliche Hinweise zu Inkrafttreten/Übergang](https://www.bundesamt-cybersicherheit.gv.at/faq/gesetzgebung.html). NISG 2026 gilt seit 01.10.2026. Konkrete rechtliche Betroffenheit, organisatorische Zuständigkeiten und Meldeprozesse bleiben gemäß `_manual/07-sicherheit-und-notfall.md` und bestehender NIS2-Prüfung organisatorisch zu klären; keine Konformitätszusage durch diesen Importausbau. Keine neue rechtliche Einordnung oder Änderung betrieblicher Meldepflichten erforderlich für dieses technische Arbeitspaket.

## Offene Zielsystemabnahme

**Lokal geprüft und bereitgestellt; Nutzerupload und produktive Abnahme offen.** Nach Upload normal neu laden und beide Auswahllisten sowie die Vorschau mit fünf Zonen, 21 Staffeln und 105 unveränderten Preisen auf Desktop/Mobil lesend prüfen. Neue Klasse muss vor der Auswahl verfügbar sein. Ein produktiver Schreibtest benötigt einen konkret autorisierten Testfall; keine operativen Angebote oder Matrizen zu Testzwecken überschreiben.

Browserhüllen ersetzen keine vollständig angemeldete Zielsystemsitzung. Bestehende breite Vorschautabelle, ältere Accordion-/Hero-Darstellung und ursprüngliche Tabellen-Textareas blieben außerhalb dieses Auftrags. Keine allgemeine Richtlinienkonformität sämtlicher Bestandsflächen behauptet. PDF, Versand, Freigabe und Kundenlink wurden nicht geändert und in diesem abgegrenzten Importpaket nicht neu visuell/produktiv abgenommen.
