# Mehrkosten: gemeinsamer PDF-Zeilenabstand

09.10.2026 – lokal geprüft und im Projektordner zum Nutzerupload bereitgestellt. Upload und Zielsystemabnahme offen.

Der bestehende Treibstoff-Abstand (oben/unten je 0,7 mm) ist als globales Muster `pdf.table.rows.compact` in den Grafikregeln dokumentiert. Die vorhandene zentrale CSS-Regel bleibt unverändert. Mehrkosten werden über `OfferBlockEditorRegistry::hasCompactPdfRows()` daran angebunden; die bestehende Mehrkosten-Klassifikation berücksichtigt auch ältere Titel-/Gruppen-/Bereichszuordnungen. Beide PDF-Pfade, Tabelle und Staffel, nutzen dieselbe Auswahl. Keine Änderung an Inhalten, Tabellenkopf, Spalten, Schrift, Webformularen, Rücksprungnavigation oder gespeicherten PDFs. Keine Migration oder Asset-Aktivierung.

## Prüfung

- Isoliert unter `/private/tmp/weconnect-mehrkosten-spacing-a39vob21`; sechs benötigte Runtime-Dateien vor Umsetzung und vor Bereitstellung lesend mit dem Server abgeglichen, identisch zum lokalen Ausgangsstand.
- Syntax, neue Mehrkosten-Abstandsregression, bestehende SVS-Abstands- und Treibstoff-Hinweisregression bestanden. Neue Prüfung umfasst beide Editorarten und PDF-Pfade, alte Zuordnungen, Nullwerte, Sonderzeichen und unveränderten Umfang anderer Tabellen.
- Tatsächlich gerenderte Vorher-/Nachher- und Mandanten-PDF-Proben: normalisierter Text identisch. Gemessener Abstand einzeiliger Zeilen für Treibstoff und Mehrkosten jeweils 15,969 pt bei 10-pt-Probe. Mehrzeilige Texte und 60-Zeilen-Liste mit Seitenumbrüchen sowie 390-px-A4-Vorschau visuell geprüft.
- `offer_additional_costs_pdf_test.php` scheitert vor und nach der Änderung unverändert an Zeile 47 (veraltete feste Zwei-Seiten-Erwartung); die davorliegenden Inhalts-/Spaltenprüfungen bestehen. Kein neuer Fehler, keine beiläufige Testkorrektur.
- Grafikcheck: 468 bestehende Risikosignale außerhalb der Änderung. Keine Weboberfläche betroffen.

## Upload und Abschluss

Nur `app/Services/OfferBlockEditorRegistry.php` hochladen. Gemeinsame Styles und Renderer sind auf dem Server bereits vorhanden und wurden erneut geprüft. Tests/Proben nicht hochladen. Anschließend ein regulär neu erzeugtes PDF im Zielsystem prüfen; noch keine produktive Abnahme. Historische PDFs werden nicht verändert. Rückweg: gesicherte Ausgangsdatei unter `/private/tmp/weconnect-mehrkosten-spacing-a39vob21/baseline/app/Services/OfferBlockEditorRegistry.php` nach Abgleich zwischenzeitlicher Änderungen. Kein Datenbankrestore.
