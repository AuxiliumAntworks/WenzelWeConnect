# SVS-Versicherung: kompaktere PDF-Zeilen

Stand 08.10.2026: lokal geprüft, zum Nutzerupload bereitgestellt; nicht hochgeladen und nicht produktiv abgenommen.

## Änderung

Nur der SVS-Staffelbaustein `surcharge.svs`: vertikaler Innenabstand der Datenzellen von jeweils 2 mm auf 0,7 mm reduziert. Bei 10 pt ergeben sich rund 32 % weniger Zeilenhöhe (23,339 auf 15,968 pt). Gemeinsame Tabellen-View und zentraler PDF-Stylesheet; beide HTML-PDF-Ausgabewege übergeben dieselbe explizite Darstellungsoption. Schrift, Überschriften, Spalten, Inhalte, Preise und gespeicherte Daten bleiben erhalten. Andere Staffeln einschließlich LVS unverändert. Kein Webformular und keine Navigation bearbeitet; Kopf-Rücksprung ist hier nicht betroffen. Keine Migration, keine neuen Assets und kein Cache-Schritt. Archivierte PDFs bleiben unverändert; wirksam bei neuer PDF-Erzeugung.

## Prüfung

- Screenshot als Darstellungsreferenz; alle fünf betroffenen Serverdateien vor Änderung und vor Bereitstellung lesend abgeglichen: identisch zum Ausgangsstand.
- Grafik-Richtliniencheck ausgeführt: keine Treffer in den betroffenen Dateien; bestehende projektweite Risikosignale außerhalb des Umfangs.
- PHP-Syntax aller Laufzeitdateien bestanden. SVS-Abgrenzung, beide HTML-Wege, unveränderte Werte/Tabellenstruktur, Klartext-Fallback und leere Staffel geprüft (`tests/offer_svs_pdf_spacing_test.php`).
- Bestehende Staffel-, Tabellen- und Versicherungsimport-/Speicherregressionen bestanden.
- mPDF mit Produktions-Tabellenmodus: Vorher/Nachher mit 14 Zeilen, zwei und drei Spalten, Nullwert/Leerzelle und 90 Zeilen mit langen Texten. Alle sechs Test-PDF-Seiten gerendert und visuell geprüft. Zusätzlich auf 390 Pixel Breite gerendert; fixe PDF-Seitenbreite, kein responsives Weblayout.
- Prüfgrenzen: kein vollständiges operatives Angebot erzeugt, kein Produktions-POST, keine PDF-Musterseite im Zielsystem und kein nativer SimplePdf-Render visuell geprüft. Fallback-Tabellenwerte über unveränderte Klartextausgabe abgesichert; dessen bisheriger Abstand bleibt erhalten.
- Bestehender unabhängiger Testbefund: `offer_additional_costs_pdf_test.php` und `offer_length_surcharge_pdf_test.php` scheitern an „Divider introduced an additional page.“. Beide Fehler am unveränderten Ausgangsstand reproduziert. Keine Korrektur anderer Zuschlagstabellen im Auftrag.

## Upload und Rückweg

Nur die fünf Laufzeitdateien aus `svs-pdf-zeilenabstand-upload.json` in der angegebenen Reihenfolge übertragen. Vorherigen Serverstand dieser Dateien sichern. Gemeinsame View, Styles und Tabellenadapter zuerst, beide aufrufenden Renderer danach. Alle alten Aufrufe bleiben kompatibel. Für den Rückweg diese fünf Dateien aus der Sicherung zurücknehmen, keine Datenbankrücksicherung.

## Offene Abnahme

Status offen: Nutzerupload und anschließend Prüfung einer neu erzeugten SVS-PDF im Zielsystem. Abschlusskriterium: engerer Zeilenabstand bei unveränderten Beträgen, Spalten und Schrift; keine abgeschnittenen Inhalte. Bestehende archivierte PDFs sind kein Nachweis für die neue Darstellung.
