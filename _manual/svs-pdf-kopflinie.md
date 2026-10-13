# SVS-PDF: Linie unter Warenwert / Tarif

Stand 12.10.2026: lokal geprüft und im Projektordner zum Nutzerupload bereitgestellt. Kein Upload; produktive Abnahme offen.

## Umfang und Betrieb

Nur SVS-Staffel `surcharge.svs`: Linie unmittelbar unter der Kopfzeile, mit vorhandener gemeinsamer `pdf-row-divider-cell` / `pdf-row-divider`-Struktur wie in der Lagerlogistik. Linie innerhalb des Tabellenkopfes statt separater Kopftabelle: natürliche Spaltenbreiten, wiederholte Überschriften und kompakter Zeilenabstand bleiben erhalten. Beide HTML-PDF-Wege angebunden. Keine Daten-, Preis-, Berechtigungs-, Formular-, Navigations- oder Assetänderung. Rücksprungprüfung nicht betroffen (reine PDF-View). Keine Migration. Archivierte PDFs bleiben erhalten; sichtbar bei neuer PDF-Erzeugung.

Die vier Laufzeitdateien in `svs-pdf-kopflinie-upload.json` in angegebener Reihenfolge hochladen. Vorherigen Serverstand sichern; Rückweg durch Wiederherstellung dieser vier Dateien, ohne Datenbankrücksicherung. Vor Änderung und Bereitstellung alle vier Dateien lesend vom Server abgerufen: identisch zum jeweiligen lokalen Ausgangsstand. Entwicklung und Tests außerhalb des Uploadordners.

## Nachweise und Grenzen

- PHP-Syntax aller vier Laufzeitdateien bestanden; bestehende HTML-Escapes und Tabellenvalidierung unverändert.
- `offer_svs_pdf_header_test.php`, `offer_svs_pdf_spacing_test.php`, `offer_svs_prohibited_customer_test.php`, `tenant_offer_pdf_service_scales_test.php` bestanden: beide Ausgabewege, zwei/drei Spalten, Tarif-Rechtsausrichtung einschließlich Texttarif, Werte, umbenannte Bausteine, leere Staffel, Fremdbausteinabgrenzung und unveränderte Klartextwerte.
- Vorher/Nachher-PDF mit mPDF simpleTables: kurze Tabelle und 90 lange Tarifzeilen; Seitenanzahl unverändert (1 bzw. 3). Alle vier Ergebnis-Seiten gerendert und visuell geprüft; kurze Ausgabe zusätzlich bei 390 Pixel Breite kontrolliert. Kein responsives Webformular betroffen.
- Grafikcheck: keine Treffer in den vier betroffenen Laufzeitdateien; unabhängige bestehende Warnungen außerhalb dieses Auftrags.
- `offer_pdf_compact_rows_test.php` scheitert bereits im unveränderten Ausgangsstand an der Erwartung für `surcharge.additional_costs`. SVS-Trennzelle bei dessen Datenwertvergleich ausgeschlossen; unveränderter Mehrkosten-Testbefund separat offen.
- Kein vollständiges operatives Angebot erzeugt, keine produktive Schreibaktion. Native SimplePdf-Darstellung und PDF-Musterseite im Zielsystem nicht visuell abgenommen; unveränderten Klartextfallback auf Werterhalt geprüft.
- Offener Abschluss: nach Nutzerupload eine neu erzeugte SVS-PDF im Zielsystem lesend prüfen (Linie direkt unter Warenwert/Tarif, vollständige Werte, unveränderte Ausrichtung und lesbare Umbrüche).

## NIS2 im betroffenen Umfang

Reine Ausgabekorrektur, keine Änderung an Authentifizierung, Mandantentrennung, Secrets, Kryptografie, Protokollierung, Versand oder Abhängigkeiten. Risiken betreffen Darstellungsregression und Auslieferung; durch isolierte synthetische Tests, lesenden Serververgleich, abgegrenzten Upload und dateibasierten Rückweg berücksichtigt. Bestehende Zuständigkeiten und Meldeprozesse aus `07-sicherheit-und-notfall.md` gelten weiter. Keine Konformitätsbehauptung; rechtliche Betroffenheit bleibt betreiberbezogen zu klären und wird für diese Darstellungsänderung nicht neu entschieden.

Offizielle Quellen am 12.10.2026 geprüft: [NIS2, Art. 21](https://eur-lex.europa.eu/legal-content/EN/TXT/?qid=1685461642597&uri=CELEX%3A32022L2555), [österreichisches NISG 2026, Inkrafttreten und Übergang § 51](https://ris.bka.gv.at/Dokumente/Bundesnormen/NOR40273912/NOR40273912.html), [behördliche Einordnung](https://www.bundesamt-cybersicherheit.gv.at/faq/gesetzgebung.html). Anwendungsbereich, organisatorische Pflichten und einzelne Übergangsvoraussetzungen hängen vom Betreiber ab; durch die PDF-Linie nicht erfüllt oder verändert.
