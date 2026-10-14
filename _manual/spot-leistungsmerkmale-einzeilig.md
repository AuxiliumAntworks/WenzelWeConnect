# Tagespreis-PDF: Leistungsmerkmale in einer Zeile

Stand 13.10.2026: lokal geprüft und im Projektordner zum Nutzerupload bereitgestellt. Die vorherige Fassung wurde auf dem Server lesend nachgewiesen; die hier beschriebene Anordnung unter den Lademitteln mit Trennlinie und 10-pt-Schrift wurde nicht hochgeladen und ist noch nicht produktiv abgenommen.

Nutzerauftrag: ADR, B2C, Aviso, Ladebordwand und Palettentausch im PDF einzeilig darstellen. Referenz lesend aufgenommen: Angebot 532, Baustein 9680, produktives PDF WEL26-00520 sowie Design-Musterseite `system/settings/design-patterns#bereich-pdf`. Der produktive PDF-Bestand zeigte die Merkmale untereinander in einer eigenen Spalte. Bestehende Quelldateien vor Entwicklung und unmittelbar vor Bereitstellung lesend per SFTP verglichen, jeweils identisch zum lokalen Ausgangsstand. Vor Bereitstellung der Relationskorrektur erneut alle drei Laufzeitdateien einschließlich der neuen View abgeglichen.

## Darstellung und Bestandsschutz

Die Leistungsmerkmale stehen im Tagespreis-PDF bei Stückgut/LTL und FTL in einer durchgehenden Zeile einmal pro gespeicherter Relation, unterhalb aller ihrer Lademittel-/Fahrzeugpositionen samt Beschreibungen und vor einem gegebenenfalls sichtbaren Relationsgesamtpreis, durch Mittelpunkte getrennt. Darüber steht eine neutrale Trennlinie. Schriftgröße 10 pt gemäß `pdf.text.standard`; die Beschriftung „Leistungsmerkmale“ steht separat über den fünf einzeiligen Angaben, damit die vollständigen Ja-/Nein-Texte bei normaler Schriftgröße in den A4-Satzspiegel passen. Maßgeblich ist wie im Relationseditor der Relationskopf. Mehrere Positionen wiederholen die Zeile nicht. Getrennte gespeicherte Relationen behalten ihre eigenen Merkmale, auch bei identischer Strecke und unterdrücktem wiederholtem Adresskopf. Vorhandene positive und negative Texte, Reihenfolge und die bisherige FTL-Ausnahme ohne Ladebordwand bleiben erhalten. Die frühere Merkmalspalte entfällt; deren Breite erhält Gewicht/Höhe beziehungsweise Beladungsart. Preis-/Tarifspalten bleiben rechtsbündig. Überschrift „Leistungsmerkmale“ wird als Beschriftung der neuen Zeile erhalten.

Gemeinsames Muster: `pdf.text.standard` (10 pt) und neutrale Tabellentrennlinie, bestehende umbrechbare PDF-Tabelle und zentraler PDF-Stylesheet, abgegrenzte View `offers/spot/feature-line`. Keine Änderung am Webformular, an Daten, Berechnungen, Freigaben, Versand, historischen PDF-Dateien oder Rechten. „Sonstige“ bleibt im bisherigen Aufbau. Der SimplePdf-Textpfad gibt die Merkmale ebenfalls einmal nach den Positionen der Relation aus; Positionsbeschreibungen und Summen bleiben erhalten. Alte FTL-Zeilen ohne Relations-ID werden wie im HTML-PDF getrennt behandelt.

## Upload und Rückweg

Das vollständige Paket umfasst vier Laufzeitdateien in dieser Reihenfolge; vollständige Liste und Prüfsummen in `spot-leistungsmerkmale-einzeilig-upload.json`:

1. `app/Views/offers/spot/feature-line.php` (neu)
2. `app/Views/offers/pdf/styles.php`
3. `app/Views/OfferFreightSpotRenderer.php`
4. `app/Services/OfferFreightSpotService.php`

Letzte Textkorrektur: „Kein Palettentausch“ → „kein Palettentausch“. Wenn das bisherige Layout bereits hochgeladen ist, dafür ausschließlich Datei 4 hochladen. Die gemeinsame Beschriftung gilt für HTML-PDF, Textfallback und künftig erzeugte Optionsbeschreibungen; keine Bestandsdatenmigration. Ausgangsdatei erneut lesend servergleich bestätigt; isolierte Syntax-/Palettentausch-/Relationsprüfungen und gerenderter PDF-Vergleich bestanden. Rückweg dieser Textkorrektur: zuvor gesicherte Service-Datei wiederherstellen. Korrektur noch nicht hochgeladen oder produktiv abgenommen.

Keine Migration, kein Schalter und keine CSS-/JS-Assetversion erforderlich: PDF-Styles werden serverseitig eingebettet. Nutzer führt den Upload durch. Vorher aktuellen Serverstand sichern; bei parallelen Änderungen erneut abgleichen. Rückweg: gesicherten Renderer zurückspielen; danach bei Bedarf die beiden anderen Dateien zurücknehmen. Keine Datenbankwiederherstellung. Archivierte/versendete PDFs werden nicht neu geschrieben.

## Prüfungen und Grenzen

Isolierte Arbeitskopie unter `/private/tmp/weconnect-spot-options-line-20261013`, synthetische Daten und lokale SQLite-Testkataloge, keine produktiven Schreib-/Versandtests.

- Neuer Regressionstest `tests/offer_freight_spot_feature_line_test.php`: 192 Kombinationen aus 32 Checkboxzuständen, drei Transportarten und Einzelpreisanzeige ein/aus. Je Kombination zwei Positionen derselben Relation; genau eine Merkmalszeile in HTML und Fallback. Zusätzlich getrennte Relationen derselben Strecke und alte FTL-Relationen geprüft. Vollständige Merkmale, Spaltenbezüge, Beschreibungen, Escaping, Preiswerte sowie leere Daten und „Sonstige“ geprüft.
- Bestehende Tests bestanden: `offer_freight_spot_pallet_exchange_test.php`, `offer_freight_spot_pdf_dimensions_position_test.php`, `offer_freight_spot_pdf_relation_header_test.php`, `offer_freight_spot_relation_total_test.php`, `offer_freight_spot_service_test.php`, `tenant_offer_pdf_freight_spot_test.php` (inklusive null Live-Datenbankzugriffen).
- Sechs mPDF-Seiten gerendert und visuell geprüft; alle zwölf Merkmalszeilen laut PDF-Koordinaten einzeilig und innerhalb des Satzspiegels. Fallback auf einmalige relationsbezogene Angaben geprüft. 50 Positionen einer Relation über mehrere Seiten einschließlich langer Beschreibungen vollständig; genau eine vollständige Merkmalszeile unter der letzten Position. PDF-Koordinaten belegen dieselbe Texthöhe wie im normalen Gewichtstext; die Merkmalswerte bleiben vollständig in einer Zeile.
- Syntax aller drei PHP-Dateien bestanden. Grafikcheck ausgeführt: 98 vorhandene Risikosignale außerhalb dieses Pakets; keine neue Warnung für die geänderten Dateien.
- Nachweise unter `_docs/pruefnachweise/spot-leistungsmerkmale-einzeilig/`. Die A4-Ausgabe wurde gerastert visuell geprüft; Chrome-PDF-Vorschau der ersten Fassung geprüft; die korrigierte Fassung auf sechs gerenderten Seiten visuell geprüft. Die angeforderte 390×844-Viewportüberschreibung wird vom nativen Chrome-PDF-Viewer nicht übernommen; daher kein belastbarer separater Mobilbrowservergleich. Keine HTML-Seite bearbeitet, daher keine Änderung von Kopf-Rücksprung oder Formularlayout.
- Im mehrseitigen Belastungstest bricht die bestehende Überschrift „Anzahl“ teilweise um. Am unveränderten Ausgangsrenderer reproduziert und nicht nebenläufig korrigiert; eigener Designauftrag erforderlich, wenn gewünscht.
- Offen: tatsächlicher Nutzerupload, danach erneut aufgerufenes PDF im Zielsystem visuell abnehmen. Lokale Prüfung ersetzt diese Abnahme nicht. Produktive Angebote wurden nicht gespeichert oder versendet.

## Sicherheits- und NIS2-Bezug

Eng begrenzte Präsentationsänderung; HTML-Escaping und gespeicherte fachliche Werte bleiben erhalten. Kein neuer Zugriffspfad, keine Berechtigungs-, Mandanten-, Authentifizierungs-, Secret-, Netzwerk- oder Abhängigkeitsänderung. Synthetische Regressionen prüfen Werteerhalt und Escaping, der bestehende Mandanten-PDF-Test prüft die vom Live-Datenbestand getrennte Ausgabe. Gesicherter Dateirückweg schützt den laufenden Betrieb.

Offizielle Grundlagen am 13.10.2026 geprüft: [NIS2-Richtlinie](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de), [österreichisches NISG 2026, insbesondere §§ 24–28 und 51](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065). Anwendungsbereich ist abhängig von Sektor, Größe und Einstufung; § 51 regelt gestuftes Inkrafttreten und Übergänge. Betriebliche/rechtliche Einordnung bleibt beim Betreiber; diese reine Layoutänderung trifft dazu keine Entscheidung und behauptet keine NIS2-Konformität. Zuständigkeiten und Vorfall-/Meldeprozesse bleiben gemäß `07-sicherheit-und-notfall.md` bestehen.
