# Zusatzleistungen: einzelne Leistungen als Accordion

Stand 07.10.2026: isoliert umgesetzt, lokal geprüft und im Projektordner zum Nutzerupload bereitgestellt. Noch nicht hochgeladen oder im Zielsystem abgenommen.

## Umfang

Im Angebotsbaustein Zusatzleistungen erhält jede bearbeitbare Leistung das gemeinsame `wc-accordion` gemäß `_docs/grafik-und-designregeln.md`, Abschnitt „Akkordeons“. Bestehende und neue Leistungen starten wie die Lagerlogistikmodule geschlossen und lassen sich unabhängig mit Maus, Enter oder Leertaste öffnen. Titel und Aufpreis einschließlich Berechnungsart und relevantem Mindestwert bleiben im Kopf sichtbar und folgen Eingabeänderungen. Leere Titel erhalten die laufende Leistungsnummer, leere Preise „kein Aufpreis“, Nullpreise bleiben Nullpreise. Bei „auf Anfrage“ wird kein Betrag gezeigt. Ungültige Felder öffnen ihren Bereich.

Der Auftrag betrifft nur die Accordion-Hülle der Zusatzleistungen. Bestehendes Feldraster, Textareas, Feldnamen, Werte, Filter, Katalogübernahme, Entfernen/Hinzufügen, Berechtigungen, Speicherverarbeitung und PDF-Ausgabe bleiben erhalten. Andere Bearbeitungskontexte erhalten keine Accordions. Keine neue Route, Migration, Einstellung oder Aktivierung. Keine operativen Angebote verändert oder gespeichert.

## Upload und Rückweg

Die vier Laufzeitdateien aus `zusatzleistungen-akkordeons-upload.json` gehören zusammen. Empfohlene Reihenfolge:

1. `public/assets/admin/offer-service-options.js`
2. `app/Views/OfferServiceOptionsRenderer.php`
3. `app/Views/offers/service-options/row.php`
4. `app/Views/offers/service-options/edit-form.php`

Die Form-View versioniert JavaScript per Inhalts-Hash; normales Neuladen reicht aus. Vor Upload die vorhandenen vier Serverdateien sichern und zwischenzeitliche Änderungen abgleichen. Rückweg: diese vier Dateien gemeinsam zurücknehmen, keine Datenbankrücknahme. Tests und synthetische Vorschauseite nicht hochladen. Den Upload führt der Nutzer aus.

## Prüfungen

- Produktives Formular Angebot 658/Baustein 9023 lesend aufgenommen. Betroffene vier Serverdateien und globales Accordion-CSS vor Umsetzung sowie vor Übernahme in den Projektordner mit dem lokalen Ausgangsstand identisch.
- PHP- und JavaScript-Syntax sowie `offer_service_options_renderer_test.php`, `offer_service_options_service_test.php` und `tenant_offer_pdf_service_scales_test.php` bestanden. Rendererregression deckt geschlossenes unabhängiges Startverhalten, neue Zeilen, Escaping, Preis-/Mindestwertanzeige, Null-/Leerpreise, identische neun Formularfelder und Hash-Asset ab. Laufzeiten/Katalogansichten bleiben unverändert.
- Isolierte Browserprüfung mit synthetischen Daten auf Desktop 1440 px und Mobil 390 px: geschlossene/geöffnete Leistungen, gesamte erste Formularfläche, lange Titel, leere neue Leistung, Nullpreis und Anfragepreis, Enter/Leertaste, unabhängige Zustände, Titel-/Aufpreis-/Preisartänderung, Hinzufügen/Entfernen. Feldpaare auf Desktop fluchten (Eingabehöhe 44 px); mobil einspaltig, kein horizontaler Seitenüberlauf. Bisherige Feldanordnung separat verglichen.
- Synthetisches Speichern über die bestehende `optionsFromPost`-Normalisierung und erneutes Laden aus lokaler Testsession geprüft; Titel, Preise, Mindestwert, Laufzeit, Beschreibung, Staffel- und Länderwerte erhalten. Dies ist kein produktiver Datenbank-Speichertest. Normales Neuladen startet geschlossen und lädt das Hash-Asset mit vollständig initialisiertem Formular; keine Browserwarnungen/-fehler.
- Grafikrichtlinienprüfung ausgeführt: 468 repositoryweite Risikosignale, keine Fundstelle in den geänderten Laufzeitdateien. Keine projektweite Konformitätsbehauptung.

## Offene Punkte und Nachweisgrenzen

- **Zielsystemabnahme offen:** Nach Nutzerupload das tatsächlich ausgelieferte Formular und Hash-Asset bei normalem Neuladen auf Desktop/Mobil prüfen. Abschlusskriterium: alle Leistungen initial geschlossen, Auf-/Zuklappen und Zusammenfassungen korrekt, bestehende Felder erreichbar. Kein Upload oder produktive Abnahme durch diese Bereitstellung behauptet.
- **Unabhängiger Bestandsbefund:** `tenant_offer_pdf_service_references_test.php` scheitert im unveränderten Projektstand und im isolierten Paket identisch mit „Foreign catalog accepted“ (Zeile 14). Die hier geänderten Dateien betreffen die Formulardarstellung; PDF-/Katalogberechtigungen wurden nicht geändert. Abschlusskriterium dieses separaten Befunds: Testannahme gegen den aktuellen globalen Katalogauftrag prüfen und Test oder Verhalten im zugehörigen Arbeitspaket berichtigen. Keine pauschal bestandene PDF-Gesamtabnahme.
- Vorhandene Textareas und ISO-Ländereingabe wurden in diesem reinen Accordion-Auftrag nicht überarbeitet. Keine neue Editorwahl oder Länderkomponente eingeführt; bestehende Rechte und fachliche Abläufe erhalten.
