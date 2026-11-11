# Mandanten-PDF: eingestellte Seitenränder gelten (10.11.2026)

Status: lokal geprüft, im Projektordner bereitgestellt. Nicht hochgeladen, nicht produktiv abgenommen.
Uploadliste: `_manual/pdf-raender-mandant-upload.json`. Nachweise: `_manual/nachweise/pdf-raender-mandant-20261110/`.

## Meldung und Ursache

Meldung: Im PDF von Angebot 917 (WeCombi, Mandant 3) ist der Intermodalbaustein breiter als definiert. Die Fußzeile ist auf Seite 1 und Seite 2 zu breit.

Ursache, belegt durch Code, Serverhash und Produktivdaten (nur lesend geprüft):
- `TenantOfferPdfLayout::build()` setzte für alle Mandanten außer Wenzel fest die Ränder 15/15/20/20 mm.
- Die Randwerte aus Einstellungen → Design (`pdf_margin_left/right/top/bottom_mm`) wurden im Mandanten-PDF nie gelesen. Produktiv stehen sie im Grundwert und bei allen Mandanten auf 20/20/35/25 mm.
- Satzspiegel und Fußzeile waren deshalb 180 mm statt 170 mm breit.
- Der Intermodalbaustein selbst hält den Satzspiegel exakt ein: Seine Tabellen haben 100 % Breite. Gemessen im lokalen mPDF-Nachbau, siehe Nachweis.

## Entscheidungen (Nutzer, 10.11.2026)

- Alle vier eingestellten Ränder gelten (links, rechts, oben, unten).
- Gilt für alle Mandanten außer Wenzel, für alle PDF-Vorlagen. Wenzel behält die Ränder aus den Angebotseinstellungen.
- Es gelten die in den Einstellungen definierten Ränder. Da jeder PDF-Abruf den Stand neu erfasst, wirken sie für jedes neu erzeugte PDF. Bereits archivierte PDF-Dateien bleiben unverändert.

## Umsetzung

- `TenantPdfFooterTemplateReader::profile()` liest das wirksame Designprofil (Grundwert + eigene Werte) in einer Abfrage. Die Abfrage ist dieselbe, die bisher nur für den Fußtext lief, es kommt also keine zusätzliche Abfrage hinzu.
- `margins()` liefert die Randwerte. Fehlende Werte erhalten den Katalogstandard 15/15/20/20 mm. Validiert wird der Bereich 0–100 mm.
- `TenantOfferPdfSettings::capture()` erfasst `pdf_settings.margins` für Mandanten außer Wenzel.
- `TenantOfferPdfLayout::build()` verwendet die erfassten Ränder. Stände ohne Randwert behalten 15/15/20/20 mm. Manipulierte Werte werden abgelehnt.
- Das Deckblatt positioniert weiterhin absolut, Logo, Nummer und Parteienspalten bleiben an ihrer Stelle. Nur die rechte Begrenzung folgt dem rechten Rand.
- Folgeseiten: Inhalt ab 35 mm oben, Fuß ab 25 mm unten.
- Der Schalter `TENANT_DESIGN_PARAMETERS` ist produktiv auf 1. Bei 0 bleibt alles wie bisher.
- Auswirkung bei 20/20/35/25 mm: 10 mm weniger Breite und 20 mm weniger Höhe je Seite. Die PDFs können dadurch mehr Seiten bekommen. Betroffen sind GlobalMind und WeCombi.

## Abhängigkeit

`app/Tenancy/TenantOfferPdfSettings.php` enthält auch die Änderung des parallel bereitgestellten Pakets „bedingungen-schrift“ (Bedingungstypografie). Beide Pakete nur gemeinsam hochladen.

## Prüfungen

- Neuer Test `tests/tenant_offer_pdf_margins_test.php` deckt ab:
  - Grundwert und eigene Werte, Standardwerte, Validierung, abgeschalteter Schalter
  - Erfassung für Mandant und Wenzel
  - Altstände, keine Live-Abfragen, echtes PDF
- Gemessen im echten PDF: Text und Fuß liegen bei 20,0–189,7 mm, vorher 15,0–194,7 mm. Inhalt der Folgeseite beginnt bei 35,3 mm.
- Deckblatt mit WeCombi-Anordnung vorher/nachher visuell verglichen.
- 19 bestehende PDF-Tests: gleiche Ergebnisse wie die Baseline.
  - 7 Tests sind schon in der Baseline ohne diese Änderung rot („Page/font settings differ from existing path“ bzw. fehlendes Ausgabeverzeichnis).
- `composer check` grün.
- Nicht geprüft:
  - das echte PDF von Angebot 917 (nur angemeldet abrufbar)
  - das WeCombi-Briefpapier in Verbindung mit 35 mm oben

## Upload und Abnahme

1. Gemeinsam mit „bedingungen-schrift“ die Dateien laut Uploadliste hochladen. Keine Migration.
2. PDF von Angebot 917 neu öffnen und prüfen:
   - Fußzeile und Inhalt links/rechts bei 20 mm
   - Inhalt beginnt oben unterhalb des Briefpapierkopfs
   - Intermodalbaustein bündig mit dem Fließtext
3. Rückweg: Sicherung `../WeConnect-Sicherungen/20261110-pdf-raender-mandant/` (Server-Stand = HEAD, Hashabgleich).
