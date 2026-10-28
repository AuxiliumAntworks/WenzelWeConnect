# Frachtkosten: Werte fett – 27.10.2026

Vom Nutzer für Jahresofferte und Tagespreisofferte ausdrücklich beauftragt: Werte für Abgang/Ziel, Anzahl, Fahrzeug und Preis fett ausgeben.

## Upload

- `app/Views/OfferFreightSpotRenderer.php`
- Keine Migration, Einstellung oder Assetänderung nötig. Neue PDF-Erzeugung verwendet die Änderung; gespeicherte PDF-Dateien werden nicht umgeschrieben.
- Lokal geprüft und im normalen Projektordner bereitgestellt. Kein Online-Schreibzugriff, kein Upload und keine produktive Abnahme erfolgt.

## Umsetzung

Gemeinsamer Frachtkostenrenderer für beide Vorlagen; vorhandene Layoutauswahl `legacy` / `compact` bleibt erhalten. Schriftgewicht ausdrücklich `bold` gemäß Muster `pdf.text.bold`: die installierte mPDF-Version wertet numerische Gewichte in `Mpdf::setCSS()` nicht als Fettschrift aus. Bereits über `strong`/`bold` formatierte Gesamtpreise bleiben erhalten. Bei „Bis …“ wird die zusammengehörige Mengenangabe fett. Sonstige Lademitteltexte, Beschreibungen und Preisbasis-Hinweise bleiben erhalten.

Aufrufwege: `OfferBlockRenderer::structuredHtml()` und `TenantOfferPdfFreightSpot::render()` verwenden denselben Renderer; auch die Frachtkostenausgabe im Intermodal-Renderer nutzt ihn. Kein neuer Datenzugriff, keine Änderung an Preisen, Mengen, Auswahlregeln, Mandantengrenzen, Rechten oder Speicherwegen. Keine Änderung an Webformularen, Navigation oder Rücksprungaktionen; Desktop-/Mobil-Webansichten sind nicht betroffen.

## Prüfungen

Isolierte Rendererdatei außerhalb des Uploadordners vorbereitet. Übernahme erst nach Prüfung und Vergleich mit dem unveränderten Ausgangsstand.

- PHP-Syntax bestanden.
- Echte lokale mPDF-Ausgaben beider Layoutvarianten mit FTL, LTL, Mengenobergrenze, langen Adressen und Fahrzeugnamen erzeugt und gerastert visuell geprüft; keine abgeschnittenen Inhalte in den Beispielen.
- PDF-Textobjekte mit Poppler geprüft: gewünschte Werte tatsächlich fett.
- HTML-Vergleich beider Layoutvarianten: ausschließlich Schriftgewicht geändert. Klartext-/Fallbackausgabe vor/nach bytegleich; kein separater SimplePdf-End-to-End-Lauf.
- Acht bestehende Regressionstests bestanden: FTL-Positionen, Relationsköpfe, Colli-Layout, Tenant-PDF einschließlich null Live-Datenbankabfragen, gemischte Summen, Abmessungen, Relationssummen und Leistungsmerkmale. Vollständiges Protokoll im Nachweisordner.
- `offer_ltl_price_up_to_test.php` scheitert unverändert auch am Ausgangsstand mit „Textsumme ist falsch.“ (Zeile 33 erwartet `Stückgut / LTL`, Ausgabe verwendet `Stückgut / Teilladung`). Vorher/Nachher identische Fehlermeldung; dieser Bestandsfehler wurde nicht geändert. Nachfolgende Assertions dieses Tests wurden nicht erreicht.
- Grafikregelprüfung ausgeführt (Exit 0): 470 bestehende Risikosignale im Gesamtprojekt; keine darüber hinausgehende Designbereinigung beauftragt.

## Grenzen und Sicherheit

Lokale Baustein-PDFs und vorhandener Tenant-PDF-Integrationstest geprüft; tatsächlicher Serverstand, produktive Vorlagen und Anzeige im mobilen PDF-Viewer nicht geprüft. Produktive Sichtprüfung nach Nutzerupload offen. Kein Nachweis für den aktuellen Online-Stand und keine produktive Fertigmeldung.

NIS2-relevanter technischer Umfang: reine Formatierung bereits escaped ausgegebener Werte, keine neuen Abhängigkeiten, Datenbankabfragen, externen Aufrufe, Berechtigungs- oder Protokollierungsänderungen. Keine Aussage zur rechtlichen Betroffenheit oder NIS2-Konformität; organisatorische Pflichten bleiben unbewertet. Keine zusätzliche Laufzeitarbeit außer Auswahl des Schriftgewichts, keine Performanceverbesserung behauptet.

Nachweise: `nachweise/frachtkosten-fettschrift-20261027/` (synthetische PDF-Beispiele, Seitenbilder, Testprotokoll).

## Folgeauftrag: rechte Frachtartbezeichnung entfernen

27.10.2026: Die rechte dunkle Bezeichnung (z. B. „Komplettladung“ oder „Teilladung“) im Relationskopf entfernt, für beide zuvor bestätigten PDF-Vorlagen. Linke Frachtüberschrift, Relation, bisherige Fettschrift und Tabellenstruktur erhalten. Ausschließlich eine Ausgabezeile im selben Renderer entfernt; keine neuen Styles, Datenzugriffe oder geänderten Schutzprüfungen. Webnavigation/Rücksprung und Assets nicht betroffen.

Beide lokalen mPDF-Layoutvarianten mit synthetischen Daten erneut gerendert und vollständig visuell geprüft. HTML-Vergleich bestätigt ausschließlich die Badge-Entfernung; Klartext/Fallback bytegleich. Vier relevante bestehende Tests (Relationsköpfe, FTL-Positionen, Colli-Layout und Tenant-PDF mit null Live-Abfragen) sowie PHP-Syntax bestanden. Grafikcheck Exit 0, bestehende projektweite Signale protokolliert. Nachweise: `nachweise/frachtkosten-bezeichnung-20261027/`.

Upload weiterhin nur `app/Views/OfferFreightSpotRenderer.php`, keine Migration. Lokal bereitgestellt; kein Online-Schreiben, kein Upload oder produktive Abnahme. Mobile PDF-Viewer und produktiver Serverstand nicht geprüft. Die oben genannten Sicherheits-/NIS2-Prüfgrenzen gelten unverändert.
