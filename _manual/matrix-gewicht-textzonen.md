# Gewichtsimport mit Regionsnamen und separater Lademittelspalte

Stand 13.10.2026: Import lokal geprüft und im normalen Projektordner für Nutzerupload bereitgestellt. Kein Agenten-Upload, keine produktive Abnahme. Offener PDF-Punkt siehe unten.

## Nutzerentscheidungen und Bedienung

Bestätigte Zuordnung: Zone 1 = Graz, Zone 2 = Steiermark Rest, Zone 3 = Kärnten / Burgenland / Wien, Zone 4 = NÖ / OÖ / SBG, Zone 5 = Tirol / Vorarlberg. Die vorangestellte Bezeichnung `1/2 Pal.` wird ausdrücklich verworfen. Das Lademittel kommt ausschließlich aus dem System bzw. den bestehenden Importangaben.

Im vorhandenen Import **Gewichtsabhängige Frachtmatrix** wählen. Den gesamten Excel-Bereich einschließlich Zonen- und Regionszeilen einfügen; alternativ tabulator- oder semikolongetrennte Datei verwenden. Die Tabellenstruktur der Chatnachricht war zerfallen; die bestätigte Rekonstruktion liegt in `tests/fixtures/freight_matrix_weight_regions.tsv`. Die unstrukturierten, einzelnen Leerzellentabellen aus dem Chat sind keine Importdatei.

| Gewicht | Graz | Steiermark Rest | Kärnten / Burgenland / Wien | NÖ / OÖ / SBG | Tirol / Vorarlberg |
| --- | ---: | ---: | ---: | ---: | ---: |
| bis 100 kg | 10,36 | 13,09 | 20,91 | 24,14 | 26,98 |
| bis 200 kg | 19,77 | 20,30 | 33,34 | 40,69 | 43,68 |

Keine Halbpalettenumrechnung, keine Division oder Multiplikation. Gewichte bleiben Obergrenzen im bestehenden GW-Speichervertrag. Regionszeilen werden spaltengetreu zusammengeführt; `Rest` schließt an die vorangehende Regionsbezeichnung an. Aus Textzonen werden keine Postleitzahlen abgeleitet. Eine automatische PLZ-Zuordnung lässt sich aus diesem Muster daher nicht bestimmen. Bestehende Textzonenmodelle werden anhand von Land, Absendeort und vollständiger Zonenstruktur wiederverwendet.

Unterstützt werden die separate ignorierte erste Spalte und die verkürzte Tabelle ohne diese Spalte. Bestehende PLZ-Gewichtsmatrizen und die letzte Zusatzzeile `je weitere 100 kg` bleiben unterstützt. Die parallel bereitgestellte Unterstützung für `PLZ`-Präfixe und reine Gewichtsnummern wurde erhalten und gemeinsam geprüft. Gemischte PLZ-/Regionsköpfe, fehlende/zu lange/ungültige Regionen, nicht aufsteigende Gewichte, unvollständige Preise, doppelte Zonen und zusätzliche belegte Preisspalten werden abgewiesen.

## Upload und Rückweg

Nur die fünf Laufzeitdateien aus `matrix-gewicht-textzonen-upload.json` zusammenhängend hochladen, vorher die aktuellen Serverfassungen sichern. Reihenfolge: `ZoneModelService.php`, `FreightMatrixImportService.php`, `OfferFreightSaveService.php`, `tariff-matrix-preview.php`, zuletzt `FreightMatrixWeightParser.php`. Der Parser bietet das neue Format somit erst an, wenn die Speicherwege bereitstehen.

Keine Migration, neue Einstellung, Abhängigkeit oder CSS-/JS-Datei. Keine Asset-Versionierung erforderlich. Nach vollständigem Upload normal neu laden. Alte Formulare behalten ihren Vertrag. Die fünf Dateien enthalten bereits vorhandene parallele Auftragserweiterungen; diese bleiben erhalten. Ein allgemeiner Projektupload würde weitere, unabhängige Pakete umfassen und wird durch die Paketliste nicht automatisch eingeschränkt.

Rückweg: die fünf gesicherten Serverdateien zusammenhängend wiederherstellen. Keine Datenbank zurückspielen. Bereits importierte Daten verwenden das bestehende Matrixformat und bleiben lesbar; die neue Vorlage wird nach Rücknahme nicht erneut erkannt. Andere parallel bereitgestellte Korrekturen beim Rückweg erhalten.

## Umsetzung und Prüfnachweise

- Änderungen ausschließlich in einer isolierten Arbeitskopie vorbereitet. Elf betroffene Serverdateien vor Eingriff und vor Übergabe ausschließlich lesend per SFTP abgeglichen. Der Server blieb gegenüber dem Ausgangsstand unverändert. Eine zwischenzeitliche lokale Parsererweiterung wurde gezielt übernommen; andere lokale Änderungen bleiben erhalten.
- Parser: fünf Zonen, zwei Obergrenzen und alle zehn Preise unabhängig abgeglichen; TSV, Semikolon, Markdown/Fettschrift, Anführungszeichen, BOM/CRLF, Windows-1252, geschützte Leerzeichen, gekürzte Leerzellen, verworfene Lademitteltexte und Tabelle ohne Zusatzspalte. Nullpreise, Tausenderdarstellungen, Wiederholung, Zusatzzeile und ungültige Eingaben geprüft.
- Native isolierte MariaDB, Netzwerk und Event-Scheduler abgeschaltet: echte Angebots-Speicherung und Snapshots, alle Preise/Gewichte/Regionen, abweichendes im System gewähltes Lademittel IBC und Land DE, erneuter Import, zentrale Aktualisierung/Ersetzung, unveränderte Nachbarangebote/-bausteine, Fehlerentwurf. Simulierter Fehler beim Snapshot-Schreiben nimmt das gesamte neue Importpaket zurück. Temporäre Datenbanken anschließend entfernt.
- Bestehende Gewichts-/Zusatzzeilen-, Textzonen-/EWP-, Importauswahl-, Palettenstaffel-, Europaletten-, Einwegpaletten-, Paket-, Schema-, Format- und Monolithauslagerungsregressionen bestanden. Parallel bereitgestellter PLZ-/Zahlenimport einschließlich echter Speicherung separat gegen den zusammengeführten Parser geprüft.
- Bestehende Import-/Vorschau-Views in synthetischer Browserhülle bei 1440 und 390 px geprüft: zehn Preise/fünf Regionen, fluchtende Eingabefelder, langer Absendeort, Auswahl, Fehlerzustand, Dateiimport, Bestätigungsübergabe und horizontaler Tabellenlauf bis Zone 5. Leeres Bestandsformular im Vorher/Nachher-Vergleich pixelgleich. Rücksprung genau einmal im gemeinsamen Seitenkopf; eigenständiges Abbrechen bleibt erhalten. Muster: vorhandene Matrixtabelle, `wc-form-grid` und `page_back_action()`. Kein Designumbau. Die bestehende breite Scrolltabelle und ältere Formulargestaltung bleiben unverändert; keine allgemeine Richtlinienkonformität behauptet.
- PHP-Syntax bestanden. Grafikscanner: 468 bestehende Signale, kein Treffer in `tariff-matrix-preview.php`. Vorab Richtlinie `_docs/grafik-und-designregeln.md`, Abschnitte Seitenstruktur, Tabellen und Formulare, gelesen.
- HTML/mPDF und tatsächlicher nativer OfferPdfService-Matrixpfad mit synthetischen Daten erzeugt und mit Poppler geprüft. Reguläre HTML/mPDF-Ausgabe zeigt beide Zeilen, unveränderte Preise und rechtsbündige Preisspalten korrekt. Native Ausgabe enthält alle Preise, zeigt jedoch den unten dokumentierten offenen Darstellungsfehler.
- Tests: `freight_matrix_weight_regions_test.php`, `offer_freight_weight_regions_test.php`, `freight_matrix_weight_regions_browser_test.js`, `freight_matrix_weight_regions_pdf_test.php`. Nachweise unter `_docs/pruefnachweise/matrix-gewicht-textzonen/`. Browserhüllen und synthetische PDF-Loader ersetzen keine angemeldete Zielsystemabnahme.

## Sicherheit / NIS2

Im Umfang relevant: Preis- und Datenintegrität, sichere Eingabeprüfung, atomare Speicherung einschließlich Angebotssnapshot, Wirksamkeitsprüfungen und rücknehmbare Bereitstellung. Vorhandene parametrisierte SQL-Abfragen und Ausgabe-Escapes bleiben erhalten. Keine neuen Endpunkte, Secrets, externen Runtime-URLs oder Abhängigkeiten. Authentifizierung/Geräteprüfung, CSRF, aktive Sysadmin- und Mandantenprüfungen bleiben an den bestehenden Aufrufgrenzen; keine zusätzlichen Rollenrechte. Kein neuer vollständiger Zugriffsaudit behauptet. Bestehende Betriebszuständigkeiten, Vorfall- und Wiederherstellungsprozesse gemäß `_manual/07-sicherheit-und-notfall.md` bleiben maßgeblich.

Offizielle Grundlage: [NIS2-Richtlinie (EU) 2022/2555, Art. 20/21/23](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de); der erneute EUR-Lex-Abruf wurde durch dessen JavaScript-Prüfung begrenzt. [RIS: NISG 2026](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065), Fassung 13.10.2026, insbesondere §§ 24–28, 31–35 und 51 geprüft. § 51 regelt das Inkrafttreten nach neun Monaten ab Kundmachung zum folgenden Monatsersten und gesonderte Übergänge. Unternehmensbezogene Betroffenheit und organisatorische Pflichten werden durch diesen Import nicht geändert oder als erfüllt behauptet; keine NIS2-Konformitätsaussage.

## Offene Arbeitsliste und Abnahme

1. **Nutzerentscheidung offen:** Im nativen PDF-Ersatzrenderer überlappt die lange Regionsüberschrift „Kärnten / Burgenland / Wien“ mit Zone 4. Ursache: dieser bestehende Tabellenzweig bricht normale Textköpfe nicht um. Vorgeschlagene Korrektur: vorhandenen Umbruch für den Matrixkopf nutzen, Zeilenhöhe bei langen Namen vergrößern, Spalten und Preise erhalten. Wegen des globalen Design-Bestandsschutzes vor Umsetzung konkret zur Freigabe gestellt. Reguläre HTML/mPDF-Ausgabe ist davon nicht betroffen. Abschluss: ausdrückliche Entscheidung und gegebenenfalls korrigierte, erneut visuell geprüfte native Ausgabe.
2. **Nutzerupload offen:** Dateien liegen nach Übergabe im normalen Projektordner; kein Upload durch den Agenten.
3. **Produktive Abnahme offen:** Nach Upload normal neu laden, Vorschau mit zwei Gewichten/fünf Regionen/zehn Preisen sowie Systemlademittel kontrollieren. Gespeicherte Matrix, Angebot und PDF lesend im Zielsystem prüfen. Produktive Schreibtests nur mit konkret autorisierter Testmatrix. Freigabe, Versand und Kundenlinks nicht ausgelöst; ihre unveränderten Abläufe wurden nicht erneut produktiv getestet.
