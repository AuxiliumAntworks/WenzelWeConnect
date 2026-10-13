# Sperrigkeit PDF – Prüfung 12.10.2026

Synthetische Daten in isolierter Arbeitskopie, Produktionsdateien vor/nach der Prüfung nur lesend abgeglichen. Keine produktiven Angebote gespeichert oder versendet.

- PHP-Syntax Renderer und neuer Layouttest bestanden.
- `offer_freight_bulkiness_layout_test.php`: beide PDF-Wege, erste Wertzeile auf Höhe des Labels (PDF-Koordinaten), kein Text unterhalb des Seitenrandes, jede Angabe genau einmal, Folgetext vollständig. Leer, eine/zwei/100 Zeilen, Seitenende mit gemeinsamem Umbruch von Label und Werten. Beinhaltet tatsächliche native Closure mit 21-zeiliger Matrix aus `offer_freight_bulkiness_pdf_test.php`.
- Derselbe Geometrietest schlägt mit unverändertem Produktivrenderer erwartungsgemäß fehl: „label separated from first value“.
- `offer_freight_bulkiness_test.php` und `tenant_offer_pdf_bulkiness_test.php` bestanden: Formatierung, leere Altstände, unzulässige Werte, isolierte gespeicherte PDF-Daten.
- Sämtliche 18 gerenderten Nachher-Seiten visuell geprüft, einschließlich normaler PDF-Größe und auf 390 px verkleinerter Vorschau. PDF hat festes Seitenformat; keine responsive Webformularänderung. Bestandsrenderer unterstützt keine Fettschrift in SimplePdf, Schriftfunktion unverändert.
- Bekannte PHP-8.5-Deprecation von `SimplePdf::text()` unverändert; Tests mit `error_reporting=22527`.
- Zielsystem nach Nutzerupload noch nicht geprüft. Abschluss: neu erzeugtes Live-PDF mit 200 kg je cbm / 1.750 kg je ldm visuell kontrollieren. Archivierte PDFs nicht neu erzeugen.
