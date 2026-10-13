# Angebots-PDF: vier Tabellen ohne linken Einzug

Stand 12.10.2026: lokal geprüft, im Projektordner bereitgestellt. Nutzerupload und produktive Abnahme offen.

## Umfang und Bereitstellung

Treibstoffzuschläge, Längenzuschläge, SVS-Versicherung und Lade- & Entladebedingungen: Tabellenkopf und Daten der ersten Spalte bündig mit dem Inhaltsrand. Treibstoff-Fortsetzungszeile eingeschlossen. Gemeinsames vorhandenes Muster `data-cell-flush-left` aus `offers/pdf/styles.php`, zentral über `OfferBlockEditorRegistry::hasFlushLeftPdfRows()` ausgewählt. Beide HTML-PDF-Ausgabewege und bestehende Tabellen-/Staffelkonfigurationen erhalten; Mehrkosten bleiben bündig. Keine Umstellung anderer Staffeln, Preise, gespeicherter Daten oder archivierter PDFs.

Die fünf PHP-Dateien aus `pdf-tabellen-linker-rand-upload.json` in angegebener Reihenfolge hochladen (Registry zuerst). Keine Migration, keine Aktivierungseinstellung und keine neue CSS-/JS-Datei. Änderung erscheint bei neuer PDF-Erzeugung; bestehende Archive unverändert. Vor Upload Serverdateien sichern; Rückweg über diese fünf Dateien, ohne Datenbankrücksicherung. Entwicklung und Prüfung außerhalb des Uploadordners. Alle fünf Serverdateien vor Änderung und unmittelbar vor Bereitstellung ausschließlich lesend verglichen; identisch mit dem jeweiligen lokalen Ausgangsstand. Parallele lokale Änderungen erhalten.

## Nachweise

- Syntax aller fünf Laufzeitdateien bestanden.
- `offer_pdf_surcharge_flush_left_test.php`: beide Ausgabewege, vier Codes, Tabellen-/Staffelvarianten, umbenannte Bausteine, Code-Fallback, unveränderte andere Spalten/Staffeln, Werte und Klartextfallback. Leere Staffeln bleiben leer.
- `offer_svs_pdf_header_test.php`, `offer_svs_pdf_spacing_test.php`, `offer_fuel_note_pdf_test.php`, `tenant_offer_pdf_service_scales_test.php`, `offer_svs_prohibited_customer_test.php`, `offer_pdf_price_alignment_test.php` bestanden. Zwei bestehende Markup-Erwartungen auf den beauftragten linken Rand angepasst.
- mPDF-Vorher-/Nachherprobe: alle vier Tabellen plus 90 lange SVS-Zeilen; vollständiger Wortvergleich und Seitenzahl identisch (vier Seiten). Koordinaten von Kopf-/Datenzellen und Treibstoffhinweis am linken Inhaltsrand gemessen. Alle vier Ergebnis-Seiten visuell geprüft; Übersicht zusätzlich als schmale 390-Pixel-Ansicht. Rechtsbündige Tarife und bestehende Linien erhalten.
- Grafikcheck ohne Treffer in betroffenen Dateien. Kein Webformular, Rücksprung oder Navigation geändert; Desktop-/Mobil-Rücksprungprüfung daher nicht betroffen.
- `offer_length_surcharge_pdf_test.php` scheitert bei der vorhandenen Seitenzahl-Erwartung auch mit vollständig wiederhergestelltem Ausgangsstand: „Divider introduced an additional page.“ Kein durch diesen Auftrag neu verursachter Befund; unabhängig offen. Die neue PDF-Probe und die Tabellenprüfungen sichern die beauftragte Korrektur ab.

## Offene Abnahme

Nach Nutzerupload ein neu erzeugtes Angebots-PDF im Zielsystem lesend prüfen: vier Tabellen links bündig, Werte vollständig, Tarife rechts, Seitenumbrüche lesbar. Kein produktiver Schreib-/Versandtest durchgeführt. Native SimplePdf-Ausgabe nicht separat visuell geprüft; unveränderte Klartextwerte abgesichert. Produktive PDF-Musterseite nicht erneut visuell geprüft. Lokale Nachweise liegen in `/private/tmp/weconnect-pdf-flush-four-20261012/visual`.

## NIS2 im betroffenen Umfang

Reine Darstellungskorrektur ohne neue Abhängigkeiten, URLs, Datenbankzugriffe oder Änderung an Berechtigungen, Mandantentrennung, Kryptografie, Secrets und Auditierung. Darstellungs- und Auslieferungsrisiko durch isolierte synthetische Prüfungen, lesenden Serververgleich und begrenzten dateibasierten Rückweg berücksichtigt. Betriebszuständigkeiten und Meldeprozesse aus `07-sicherheit-und-notfall.md` gelten weiter. Keine Konformitätsbehauptung und keine neue Entscheidung zur betreiberbezogenen rechtlichen Betroffenheit.

Offizielle Einordnung am 12.10.2026 geprüft: [Behördliche NISG-FAQ](https://www.bundesamt-cybersicherheit.gv.at/faq/gesetzgebung.html) und [NISG 2026 § 51: Inkrafttreten/Übergangsbestimmungen](https://ris.bka.gv.at/Dokumente/Bundesnormen/NOR40273912/NOR40273912.html). NISG 2026 seit 01.10.2026 vollständig in Kraft; einzelne Übergangsbestimmungen ersetzen keine allgemeine Erfüllungsfrist. Grundlage bleibt die [NIS2-Richtlinie](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de); deren Direktabruf war durch eine Browserprüfung eingeschränkt. Organisatorische Pflichten werden durch diese PDF-Korrektur nicht erfüllt.
