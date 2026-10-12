# Mehrkosten-PDF ohne linke Einrückung

09.10.2026 – lokal geprüft und im Projektordner zum Nutzerupload bereitgestellt. Nutzerupload und Zielsystemabnahme offen.

## Änderung und Muster

„Art“ und die erste Datenspalte beginnen bündig zur Mehrkostenüberschrift. Die gemeinsame Tabellen-View markiert die erste Zelle mit `data-cell-flush-left`; zentrale PDF-Styles setzen deren linken Innenabstand auf null. Bestehende Mehrkosten-Klassifikation in beiden PDF-Wegen für Tabelle/Staffel und ältere Titel-/Gruppen-/Bereichszuordnungen. Übrige Spalten, Inhalte, Schrift, Kopfunterlinie und kompaktes Zeilenmuster bleiben erhalten; Klartext-/SimplePdf-Code unverändert.

Referenz: `_docs/grafik-und-designregeln.md`, „PDF-Elementnamen“ und „Tabellen und Seitenumbrüche“. Keine Webformular-/Navigations- oder Assetänderung; Desktop-/Mobil-Rücksprungcheck vor/nach Änderung daher nicht anwendbar. Produktive PDF-Musterseite nicht erneut aufgerufen.

## Prüfungen

- Geöffnetes produktives Angebots-PDF #658, Seite 4, lesend visuell geprüft: Einrückung bei „Art“, Teil-/Komplettladungen bestätigt.
- Sechs relevante Runtime-Dateien vor Umsetzung und vor Bereitstellung lesend per SFTP mit strikter Hostschlüsselprüfung verglichen; identisch zum Ausgangsstand. Isolierte Arbeitskopie: `/private/tmp/weconnect-mehrkosten-flush-0ckfpjld`. Nur synthetische Tests, keine operativen Änderungen.
- Syntax aller fünf PHP-Dateien sowie Mehrkosten-Abstandsregression, SVS-Abstandsregression, Treibstoff-Hinweisregression und Mandanten-PDF-Dokumenttest bestanden. Mehrkostenprüfung umfasst beide Editorarten und PDF-Wege, ältere Zuordnungen, unveränderte andere Tabellen/Spalten, Nullwerte und Sonderzeichen.
- Fünfseitige Vorher-/Nachher-Proben und Mandantenprobe: normalisierter Text und Seitenzahl identisch. Überschrift, „Art“ und erste Datenspalte liegen bei 42,520 pt statt bisher 46,772 pt für Tabellenzellen. Ladezeit/Tarif behalten 216,852/386,932 pt. Lange Texte, Seitenumbrüche und 390-px-A4-Vorschau visuell geprüft.
- Vorbestehende Abweichung: `offer_additional_costs_pdf_test.php:47` erwartet fest zwei Seiten; Inhalts-/Spaltenprüfungen davor bestehen. Bereits im vorherigen Abstandspaket als Baselinefehler dokumentiert; nicht beiläufig geändert.
- Grafikcheck Exit 0, 468 bestehende Risikosignale außerhalb des Umfangs.
- Bei Übergabe parallel hinzugekommene Laufzeiten-Preisstyles erkannt und erhalten; kombinierte Styles isoliert erneut mit Syntax, Mehrkostenregression und identischem PDF-Text geprüft. Der eigene Style-Diff besteht nur aus der Regel für `data-cell-flush-left`.

## Upload, Rückweg und offener Abschluss

Fünf Runtime-Dateien laut `mehrkosten-pdf-linker-rand-upload.json` gemeinsam hochladen: zuerst zentrale Styles, dann gemeinsame Tabellen-View und Renderer. Keine Migration, Einstellung oder Assetversion erforderlich. Tests/Proben nicht hochladen. Neu erzeugte PDFs verwenden die Änderung; gespeicherte/versendete PDFs bleiben unverändert.

Rückweg: nur den abgegrenzten Diff nach Abgleich paralleler Änderungen zurücknehmen; Ausgangsdateien unter `/private/tmp/weconnect-mehrkosten-flush-0ckfpjld/baseline/`, zwischenzeitlicher lokaler Styles-Stand zusätzlich in `handoff-styles-baseline.php`. Kein Datenbankrestore.

Offen: Nutzerupload und lesende Prüfung eines regulär neu erzeugten Zielsystem-PDFs. Abschlusskriterium: Mehrkostenkopf und erste Datenspalte links bündig, andere Spalten/Inhalte erhalten. Lokal geprüft/bereitgestellt bedeutet nicht produktiv abgenommen.
