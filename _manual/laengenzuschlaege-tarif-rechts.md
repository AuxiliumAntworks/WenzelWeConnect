# Längenzuschläge: Tarif im Angebots-PDF rechtsbündig

09.10.2026 – Nutzerauftrag: Tarif rechts ausrichten.

## Umfang und Muster

Tarifüberschrift und dritte Spalte von `surcharge.length` in beiden mPDF-Ausgabewegen und beiden bestehenden Editortypen (Tabelle/Staffel) rechtsbündig, einschließlich „auf Anfrage, Tagespreis“. Auswahl über den bestehenden stabilen Bausteincode. Gemeinsame Tabellenview mit zentralem Muster `pdf.table.numeric`, umgesetzt als `pdf-table-numeric` in `offers/pdf/styles.php`. Spaltenbreiten, Inhalte, Abstände und Kopflinie erhalten. Native Klartextausgabe unverändert.

Referenz: `_docs/grafik-und-designregeln.md`, „PDF-Elementnamen“ und „Tabellen und Seitenumbrüche“. Keine Webformular-/Navigationsänderung; Rücksprung-Check vor/nach Änderung nicht anwendbar. Keine Browser-CSS-/JavaScript-Assets und keine Cacheversion betroffen.

## Nachweise und Grenzen

- Geöffnete produktive Angebots-PDF #658 lesend aufgenommen: Längenzuschläge mit von/bis/Tarif. Keine operative Speicherung, Freigabe oder Versandaktion.
- Fünf Serverdateien vor Umsetzung und vor Bereitstellung lesend per SFTP mit strikter Hostschlüsselprüfung verglichen: identisch zum Ausgangsstand. Isolierte Arbeitskopie `/private/tmp/weconnect-length-right-0b642gyz`; synthetische Fixtures, keine Produktivdatenbank.
- Bei Übergabe parallel bereitgestellte Laufzeitpreis-Stile und linke Mehrkostenausrichtung in den gemeinsamen Dateien übernommen und erhalten. Alle vier einschlägigen Regressionen und PDF-Probe anschließend erneut im zusammengeführten Endstand geprüft. PDF-Text inklusive Layout identisch zur vorher geprüften Nachher-Probe.
- Syntax aller fünf PHP-Dateien und neue Regression `tests/offer_length_tariff_alignment_test.php` bestanden: beide Editortypen/Ausgabewege, umbenannte Titel/stabile Codes, Nullpreise, leere/lange Werte, Sonderzeichen, andere Spalten/Tabellen und native Klartextwerte.
- Bestehende Mandanten-Tabellen-, Staffel- und Treibstoffhinweisregressionen bestanden.
- Zehnseitige Vorher-/Nachher- und Mandantenprobe: gleicher Text, gleiche Seitenzahl und vertikale Textpositionen auf allen Seiten. Tarifkopf und drei Werte enden bei x = 548,508 pt. Erste Seite, lange Tariftexte auf letzter Seite und 390-Pixel-A4-Vorschau visuell geprüft. Kein responsives Webformular betroffen.
- Zwei vorbestehende Testfehler am unveränderten Ausgangsstand bestätigt: `offer_length_surcharge_pdf_test.php` erwartet zwei statt aktuell drei Dokumentseiten; `offer_pdf_compact_rows_test.php` erwartet den alten Mehrkosten-Zeilenabstand. Keine beiläufige Testkorrektur.
- Projektweiter Grafikcheck Exit 0, 468 vorbestehende Risikosignale. Produktive Design-Musterseite nicht erneut visuell geprüft.

## Übergabe und offene Abnahme

Fünf PHP-Dateien laut `laengenzuschlaege-tarif-rechts-upload.json` im normalen Projektordner bereitgestellt; Reihenfolge und Hashes im Manifest. Tests und Proben nicht hochladen. Keine Migration oder gesonderte Aktivierung. Nach Nutzerupload PDF regulär neu erzeugen; archivierte/versendete PDFs bleiben erhalten.

Rückweg: nur diesen abgegrenzten Diff zurücknehmen, parallele Änderungen erhalten. Ursprüngliche Serverdateien unter `/private/tmp/weconnect-length-right-0b642gyz/baseline/`; lokale Dateien unmittelbar vor Übernahme unter `handoff-baseline/` im selben Arbeitsordner. Kein Datenbankrestore.

Offen: tatsächlicher Nutzerupload und lesende Zielsystemabnahme. Abschlusskriterium: Tarifkopf, Geldbeträge und Texttarife bei Längenzuschlägen rechtsbündig, restliche Ausgabe erhalten. Lokal geprüft und bereitgestellt bedeutet nicht produktiv abgenommen.
