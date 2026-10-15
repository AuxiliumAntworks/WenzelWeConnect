# Frachtbaustein: Preise unter dem zugehörigen Frachtbereich

Stand 15.10.2026: Folgekorrektur lokal geprüft und im Projektordner zum Nutzerupload bereitgestellt. Noch nicht hochgeladen oder im Zielsystem abgenommen. Dieses Paket ersetzt die vorherige reine Korrektur der gemeinsamen Summenübersicht.

## Verbindliches Verhalten

Der Nutzer hat die Korrektur für alle PDF-Vorlagen mit diesem Frachtbaustein bestätigt, einschließlich Jahres- und Tagespreisofferte. Die bestehenden Checkboxen definieren weiterhin unabhängig voneinander:

- Einzelpreise Stückgut/Teilladung: Einzel-/Pauschalpreis bei der jeweiligen Lademittelposition.
- Einzelpreise Komplettladung: erfasster Positionspreis bei der jeweiligen Komplettladung.
- Gesamtpreis Stückgut/Teilladung: Summe aller betreffenden Positionen genau einmal unter dem letzten zugehörigen Frachtbereich, vor dem nächsten fremden Bereich und vor einem für diesen Bereich eingestellten Seitenumbruch danach.
- Gesamtpreis Komplettladung: Summe aus Anzahl × Einzelpreis genau einmal unter dem letzten Komplettladungsbereich.
- Gesamtpreis je Relation für Stückgut/Teilladung: weiterhin unabhängig davon direkt unter jeder Relation. Pauschalpreise zählen gemäß bestehender Berechnung einmal.

Tourpreise bleiben unter ihrer jeweiligen Tour, nach Beschreibung und Abrechnungsangaben. Ohne vollständigen Zeitraum bleibt es beim Tarif; kein erfundener Gesamtpreis. Preisberechnung, Mengen-/Gewichtsangaben, Reihenfolge der Relationen, Leistungsgruppenpakete und vorhandene Sichtbarkeitsoptionen bleiben erhalten. Die Textausgabe des PDF-Fallbacks ordnet die Transportart-Summen ebenfalls dem letzten zugehörigen Bereich zu.

Komplettladungs- und Toursumme verwenden jetzt dieselbe bewährte Gestaltung wie die Teilladung: kleine rechtsbündige Überschrift „Gesamtpreis“, darunter der Betrag in 12,4 pt fett (`strong`). Das bestehende Muster `pdf.table.numeric` und die vorhandenen PDF-Farben/Schriftstile bleiben maßgeblich. Die vorhandene Währungswahl wird beibehalten. Keine Webformular-, Navigations-, Berechtigungs-, Datenbank- oder Versandänderung; keine Neuberechnung historischer PDFs.

## Ausgangsstand und Isolation

Nutzerscreenshots von PDF und Preischeckboxen sind die fachliche Referenz. Angebot 702 / Baustein 9921 wurde ausschließlich lesend geprüft: 200 für Teilladung, 500 für Komplettladung; beide Gesamtsummen eingeschaltet, Einzelpreise und Relationssummen ausgeschaltet. Daten wurden nicht geschrieben. Preisabfragen erfolgten per `SELECT` in `READ ONLY`-Transaktionen mit Rollback.

Isolierte Arbeitskopie: `/private/tmp/weconnect-freight-area-prices-20261015`. Beide geänderten Laufzeitdateien und vier unmittelbare Abhängigkeiten vor Eingriff und vor Bereitstellung lesend serverseitig verglichen. Eine parallele, anfangs nur lokale Formularvalidierung im Service wurde erhalten; PDF-Prüfungen bestanden auch mit dem anfänglichen Server-Service. Beim letzten Abgleich waren alle sechs Dateien servergleich zur lokalen Ausgangsbasis. Keine Agenten-Uploads und keine produktiven Teständerungen.

## Prüfnachweise

- Neuer Test reproduzierte am Ausgangsrenderer die falsche Platzierung nach einem fremden Frachtbereich.
- 192 Kombinationen: alle 32 Checkboxzustände, kompakte/bisherige Vorlage und drei Reihenfolgen mit mehreren Stückgut-/Teilladungs- sowie Komplettladungsrelationen. Kategorie- und Relationssummen, unveränderte Beträge, eindeutige Positionierung, HTML und Textfallback geprüft. Zusätzlich erzwungene Seitenumbrüche, zwei getrennte Touren und Tarif ohne Dauer.
- Insgesamt 15 Testprogramme bestanden, einschließlich vorheriger 64 Preisvarianten, Colliaufstellung, Relationssummen, Leistungsmerkmale, Maße/Relationsköpfe, Preisberechnung, Palettentausch, Mandanten-PDF ohne Live-Datenbankzugriff, Preisausrichtung, Seitenumbrüche sowie Tourberechnung, -Views und sichere Beschreibungen.
- Synthetischer mPDF-Vergleich: acht Vorher-Seiten und neun Nachher-Seiten; sieben Frachtfälle einschließlich Gesamtgewicht, „bis“-Preis und 35 Positionen über zwei Seiten, zusätzlich zwei Touren. Alle Nachher-Seiten gerastert und visuell geprüft. Koordinaten bestätigen den Teilladungspreis vor dem folgenden Komplettladungskopf und den Komplettladungspreis danach. Preisenden fluchten; tatsächliche PDF-Schriftattribute belegen identische fette Betragsschrift für Teilladung, Komplettladung und Tour.
- PHP-Syntax und endgültiger Paketabgleich bestanden. Grafikcheck: 459 vorhandene Risikosignale im geprüften Bestand, kein Treffer in den beiden geänderten Dateien.

Nachweise: `_docs/pruefnachweise/fracht-preiszuordnung/bereichspreise/`. Bestehende Nachweise des Vorgängerpakets bleiben als Historie erhalten. Kein authentifizierter Browserzugang verfügbar; Desktop-/Mobil-PDF-Viewer, produktive Musterseite und neu ausgelieferter Stand noch nicht visuell geprüft. Die A4-Rasterprüfung ist keine produktive Abnahme. Keine Webseite bearbeitet, daher keine Änderung von Kopf-Rücksprung, Formularlayout oder CSS-/JS-Assets.

## Upload und Rückweg

Gezielt diese zwei Dateien hochladen, mit den Prüfsummen aus `fracht-preiszuordnung-upload.json`:

1. `app/Views/offers/spot/tour-output.php`
2. `app/Views/OfferFreightSpotRenderer.php`

Beide Dateien sind unabhängig kompatibel; gemeinsam bilden sie die vollständige Korrektur. Nicht den gesamten geänderten Projektordner übertragen. Test und Dokumentation gehören zur lokalen Übergabe. Keine Migration oder Einstellung nötig; Wirkung bei der nächsten regulären PDF-Erzeugung. Keine neue CSS-/JS-Assetversion erforderlich.

Vor Upload die Serverdateien sichern und zwischenzeitliche Änderungen abgleichen. Rückweg ausschließlich über die beiden gesicherten Dateien unter Erhalt späterer Änderungen, kein Datenbank-Restore. Bestehende und versendete PDF-Dateien nicht überschreiben.

Offen / Abschlusskriterium: Nutzerupload, anschließend neu erzeugtes PDF im Zielsystem lesend auf Zuordnung und Typografie prüfen, einschließlich Desktop/Mobil und normalem Neuladen. Vorhandene passende Angebote oder autorisierte synthetische Vorschau verwenden; keine operativen Daten zur Probe ändern. Bereitgestellt, hochgeladen und produktiv abgenommen bleiben getrennte Zustände.

## Sicherheits- und NIS2-Bezug

Der Umfang betrifft Integrität und Zuordnung der Preisausgabe. Bestehende Berechnung, HTML-Escaping, Mandantentrennung und Zugriffswege werden nicht geändert. Keine neue Abhängigkeit, externe Runtime-URL, Authentifizierung, Kryptografie oder Secret-Verarbeitung. Synthetische Regressionen und PDF-Messungen belegen Werteerhalt und Zuordnung; Sicherung und gezielter Dateirückweg sichern die Wiederherstellbarkeit.

Die im gleichen Arbeitspaket am 15.10.2026 geprüfte offizielle Grundlage bleibt das [NISG 2026 im RIS, insbesondere §§ 24–28, 31–35 und 51](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065). Anwendungsbereich hängt von Sektor, Größe und Einstufung ab; § 51 regelt gestuftes Inkrafttreten und Übergänge. § 48 benennt die Umsetzung der [Richtlinie (EU) 2022/2555](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de); deren Seite war beim direkten Abruf durch eine Browserprüfung nicht auslesbar. Keine neue rechtliche Einstufung oder Konformitätsbehauptung. Betriebliche Zuständigkeiten, Sicherung, Vorfall- und Meldeprozesse bleiben gemäß `07-sicherheit-und-notfall.md` bestehen.
