# Weitere Laufzeiten: PDF-Tabelle ohne linke Einrückung

09.10.2026 – Nutzerauftrag: In der Tabelle „Weitere Laufzeiten“ unter Zusatzleistungen keine Einrückung von links.

## Umfang und Muster

Die gemeinsame PDF-View `app/Views/offers/service-options/pdf.php` setzt ausschließlich am linken Tabellenrand der Laufzeitgruppe den Zellabstand auf null: Spaltenüberschrift „Leistung“, durchgehende Kopflinie, Leistungszellen und umspannende Staffelzellen. Das vorhandene kompakte 50:50-Muster bleibt bestehen. Preis-Spalte, zusätzliche Leistungen, unabhängiger Standardlaufzeitenbaustein, Texte, Werte, Sortierung und Umbruchoption bleiben erhalten. Gilt für bisherigen und Mandanten-mPDF-Pfad; nativer Textfallback unverändert.

Designreferenz: `_docs/grafik-und-designregeln.md`, „PDF-Elementnamen“, „Tabellen und Seitenumbrüche“ sowie „Fracht, Destinationen und Laufzeiten“. Die Änderung entfernt den vorhandenen linken Abstand innerhalb der bestehenden gemeinsamen View. Keine neue Webseite, keine Formular-/Navigationsänderung; Rücksprung-Check vor/nach Änderung daher nicht anwendbar. Keine Assetänderung oder Cacheversion erforderlich.

## Nachweise

- Produktive Angebots-PDF #658, Seite 3, im geöffneten Browser lesend aufgenommen: Einrückung zwischen Überschrift und Tabellenkopf/Leistungsnamen sichtbar.
- Betroffene Serverdatei vor Umsetzung und unmittelbar vor Bereitstellung ausschließlich lesend per SFTP mit strikter Hostschlüsselprüfung verglichen. Lokaler Ausgangsstand identisch; isolierte Arbeitskopie und synthetische SQLite-Fixtures verwendet.
- PHP-Syntax sowie fünf Regressionen bestanden: Service-Options-Renderer, zusätzliche Laufzeiten im Gruppen-PDF, zusätzliche Laufzeiten-PDF, Leistungsreihenfolge (beide HTML-Pfade und nativer Fallback), Mandanten-PDF-Leistungen.
- Neunseitige synthetische Vorher-/Nachher-PDF mit beiden Renderpfaden, langen Inhalten, Staffeln und wiederholten Tabellenköpfen geprüft; PDF-Text und Seitenzahl identisch. Links bündige Koordinaten von Überschrift, erstem Tabellenkopf und Leistungsnamen nachgewiesen; Preis-Spalte und Zusatzleistungstabelle behalten ihre Koordinaten. Alle Seiten visuell geprüft, zusätzlich 390-Pixel-A4-Vorschau. Keine responsive Webansicht betroffen.
- Grafikrichtliniencheck Exit 0; 459 vorbestehende Risikosignale außerhalb dieser PDF-Korrektur. Bestehende PHP-8.5-Deprecation in `SimplePdf::text()` unverändert.
- Keine operative Speicherung, Freigabe, Nachricht oder Statusänderung ausgelöst. Produktive PDF-Musterseite nicht erneut geprüft.

## Bereitstellung, Rückweg und offene Abnahme

Eine Laufzeitdatei laut `laufzeiten-pdf-linker-rand-upload.json` im normalen Projektordner zum Nutzerupload bereitgestellt. Keine Migration oder Aktivierung nötig. Nach Upload PDF regulär neu erzeugen; gespeicherte/versendete PDFs bleiben erhalten. Testdateien und synthetische PDFs nicht hochladen.

Rückweg: Nur diesen abgegrenzten View-Diff nach Abgleich paralleler Änderungen zurücknehmen; gesicherte Ausgangsdatei in `/private/var/folders/32/mptqxzfs0zx69b9jl27r9vzh0000gn/T/weconnect-transit-flush-idzc0cz4/baseline/app/Views/offers/service-options/pdf.php`. Keine Datenbankrücksicherung.

Offen: Nutzerupload und lesende Abnahme des neu erzeugten PDFs im Zielsystem. Abschlusskriterium: „Weitere Laufzeiten“, Kopf, Inhalte und Staffelzeilen links bündig, auch bei Folgeseiten; übrige Inhalte und Preis-Spalte erhalten. Lokal geprüft und bereitgestellt bedeutet nicht produktiv abgenommen.
