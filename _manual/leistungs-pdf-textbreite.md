# Breitere Leistungstexte im PDF

Stand 21.10.2026: lokal geprüft und zum Nutzerupload bereitgestellt; kein Upload oder produktive Abnahme.

## Umfang

Nutzerwunsch anhand des Screenshots „Zuschläge“, ausdrücklich auf Zusatzleistungen erweitert. Bestätigung am 21.10.2026: **Jahresofferte und Tagespreisofferte**.

Die gemeinsame Tabelle erhält für Leistungsname/Beschreibung **75 % statt 50 %**, für Aufpreis/Hinweis **25 % statt 50 %**. Kopf und Datenzeilen verwenden identische Breiten. Weitere Laufzeiten bleiben bei 50:50. Preise, Preisparameter, Mindestbeträge, Beschreibungen, Reihenfolge, Schriften und sonstige Gestaltung unverändert. Lange Preishinweise dürfen weiterhin innerhalb der rechten Spalte umbrechen. Die rechte Spalte behält das gemeinsame Muster `pdf.table.numeric` einschließlich Überschrift. Keine Änderungen an Webformularen oder Navigation.

## Nachweise

- Vor Eingriff und unmittelbar vor Bereitstellung die betroffene View, ihren Renderer und PDF-Styles ausschließlich lesend vom Server verglichen: identisch mit lokaler Ausgangsbasis. Umsetzung außerhalb des Uploadordners in `/private/tmp/weconnect-service-width-20261021`.
- Synthetische mPDF-Ausgabe vor/nachher mit den langen Leistungsnamen und Mauthinweisen des Screenshots sowie Zusatzleistungen, großen Beträgen, enthaltenen Leistungen und „auf Anfrage“. Zollformalitäten-Titel passt anschließend in eine Zeile. Beide Vorlagenarten, fünfseitige Langtextprobe mit 35 Positionen und wiederholten Tabellenköpfen visuell geprüft; keine abgeschnittenen Inhalte oder Überlagerungen. Ohne produktive Kundendaten, Versand oder Änderungen an Angeboten.
- HTML vor/nachher ist nach Neutralisierung genau der beiden Spaltenbreiten identisch. Nativer SimplePdf-Text unverändert; Fallback gerendert und geprüft (dort bereits volle Textbreite statt dieser Tabelle).
- `tests/offer_service_pdf_width_test.php`: Kopf-/Zellenbreiten, beide betroffenen Gruppen, unveränderte weitere Laufzeiten und gemeinsamer erfasster Mandantenpfad. Weitere bestandene Regressionen: `offer_service_options_renderer_test.php`, `offer_service_surcharges_pdf_test.php`, `offer_service_sections_pdf_test.php`, `offer_service_pdf_order_test.php`, `offer_pdf_price_alignment_test.php`.
- Vorbestehende Testabweichung: `offer_service_pdf_minimum_test.php` scheitert sowohl vor als auch nach der Änderung an „Saved minimum lost in PDF output“. Der Test erwartet den zusammengesetzten Preistext als durchgängige HTML-Zeichenfolge; Betrag und Mindestbetrag stehen schon vorher in getrennten HTML-Blöcken. Beide Bestandteile vorhanden, Plaintext exakt erhalten. Kein Befund eines verlorenen Mindestbetrags durch diese Änderung; Test außerhalb des Layoutauftrags unverändert. Bestehende PHP-8.5-Deprecation in SimplePdf ebenfalls unverändert.
- PHP-Syntax bestanden; Design-System-Audit erfolgreich. Grafikprüfung in der isolierten Kopie Exit 0 mit 462 bestehenden Hinweisen. Prüfung anhand `_docs/grafik-und-designregeln.md`, Abschnitte PDF-Elementnamen, Tabellen/Seitenumbrüche und Implementierungsregeln. Keine HTML-Weboberfläche geändert, daher keine neue Desktop-/Mobil-Formularabnahme oder Rücksprungänderung erforderlich.
- Reine Breitenkorrektur: keine zusätzlichen Datenbank-, Schema-, Datei- oder externen Zugriffe im Rendering. Keine Änderung an Berechtigungen, Mandantentrennung, Protokollierung oder gespeicherten Daten; kein Sicherheits-/NIS2-Konformitätsversprechen.

## Upload und Rückweg

Genau **eine Laufzeitdatei**: `app/Views/offers/service-options/pdf.php`, Prüfsumme in `leistungs-pdf-textbreite-upload.json`. Datei im normalen Projektordner bereitgestellt, parallele Änderungen erhalten. Keine Migration, Konfiguration, neue Abhängigkeit oder Web-Asset-Version erforderlich.

Vor Upload aktuelle Datei sichern. Bei Bedarf nur diese gesicherte Datei zurücknehmen, keine Datenbank zurückspielen. Gespeicherte/versendete PDF-Dateien und Archive werden nicht nachträglich neu erzeugt. Die neue Breite gilt bei nachfolgender PDF-Erzeugung.

Offen: Nutzerupload und Sichtprüfung der danach im Zielsystem erzeugten Jahres- und Tagespreisofferte. Keine fertige produktive Abnahme behauptet. Nachweise: `_manual/nachweise/leistungs-pdf-textbreite-20261021/`. Tests und Nachweise benötigen keinen Runtime-Upload.
