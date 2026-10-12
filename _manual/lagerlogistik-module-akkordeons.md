# Lagerlogistik: aufklappbare Module

Stand 07.10.2026: isoliert umgesetzt und lokal geprüft; im Projektordner für den Nutzerupload bereitgestellt. Nutzerupload und Abnahme der ausgelieferten Angebotsbearbeitung stehen aus.

Jedes Modul verwendet das gemeinsame `wc-accordion` aus dem Designsystem. Der Kopf zeigt Bezeichnung, Preis in EUR und Berechnungseinheit; ein leerer Preis erscheint entsprechend der bestehenden PDF-Semantik als „auf Anfrage“, null bleibt „EUR 0“. Die Zusammenfassung folgt Änderungen an Bezeichnung, Modulart, Einheit und Preis. Beim Laden starten bestehende Module zugeklappt. Beim Hinzufügen schließen sich alle bisherigen Module und das neue öffnet sich ohne vorausgewählte Modulart. Eine Auswahl ist im Formular verpflichtend. Die Module lassen sich unabhängig per Maus/Enter/Leertaste schließen und wieder öffnen. Der Zustand wird nicht dauerhaft gespeichert. Ungültige Formularfelder öffnen ihr Modul.

Feldnamen, Feldreihenfolge, Werte, Entfernen/Hinzufügen, Kataloge, Rechte, Speicherung und PDF-Erzeugung bleiben unverändert. Keine neue Route, Migration, Einstellung oder Aktivierung. Die bestehenden Textfelder und das interne Formularraster werden in diesem eng begrenzten Auftrag nicht neu gestaltet.

## Upload und Rückweg

Genau drei Laufzeitdateien gehören zum Paket (Prüfsummen in `lagerlogistik-module-akkordeons-upload.json`):

1. `public/assets/admin/offer-warehouse.js`
2. `app/Views/offers/warehouse/module-card.php`
3. `app/Views/offers/warehouse/form.php`

Die drei Dateien zusammen bereitstellen, JavaScript zuerst und die Form-View zuletzt. Die Form-View versioniert das JavaScript über den Inhalts-Hash. Vor Upload Serverdateien sichern und zwischenzeitliche Änderungen abgleichen. Ein Rückweg besteht aus der gemeinsamen Rücknahme dieser drei Dateien; keine Datenbankrücknahme. Tests und synthetische Vorschauseite sind keine Uploaddateien.

## Nachweise und offene Abnahme

- Betroffene Serverdateien vor Umsetzung lesend aufgenommen und mit dem lokalen Bestand verglichen; auch Renderer und gemeinsames Accordion-CSS waren identisch. Erneuter Vergleich der drei Laufzeitdateien vor Übernahme in den Projektordner.
- PHP-Syntax, JavaScript-Syntax sowie `offer_warehouse_renderer_test.php`, `offer_warehouse_service_test.php` und `tenant_offer_pdf_warehouse_test.php` bestanden. Rendererregression deckt unabhängigen zugeklappten Startzustand, sämtliche Formularfelder, HTML-Escaping, Nullpreis, Einheit, leeren Preis und den Asset-Hash ab.
- Isolierte synthetische Vorschau auf Desktop (1440 px) und Mobil (390 px), gesamte betroffene Formularfläche sowie geöffnet/geschlossen mit dem ausgelesenen Serverstand verglichen. Maus, Enter, Leertaste, lange Bezeichnung, Null-/Leerpreis, Änderungen an Titel/Preis/Einheit, Modulartwechsel mit automatischem Titel und Hinzufügen/Entfernen geprüft. Inhalte bleiben beim Zuklappen erhalten, andere Module behalten ihren Zustand. Normales Neuladen lädt die Hash-URL und initialisiert alle Module; keine Browserfehler.
- `php tools/graphics-guidelines-check.php` ausgeführt: 468 repositoryweite Risikosignale, keine Fundstelle in den drei geänderten Laufzeitdateien. Kein Beleg für projektweite Designkonformität.
- Bestandsabweichung außerhalb dieses Auftrags: Der bestehende Button „Modul hinzufügen“ bricht bei 390 px innerhalb des Wortes um. Im Vorher-/Nachhervergleich bestätigt, unverändert gelassen. Eine Anpassung benötigt einen gesonderten Auftrag.
- Offen: Nach Nutzerupload tatsächlich ausgeliefertes Formular bei normalem Neuladen inklusive Hash-Asset und Auf-/Zuklappen auf Desktop/Mobil prüfen. Keine produktiven Angebote bearbeitet oder gespeichert, keine Freigaben/Versände ausgelöst. Kein produktiver Speicher-/Reload-Test und keine vollständige Angebotsworkflowabnahme Bestandteil dieses lokalen Darstellungsnachweises.

## Historischer Zwischenstand: Standard zugeklappt

Nutzerentscheidung 07.10.2026: Zunächst starteten alle Module beim Laden und beim Hinzufügen geschlossen; für das Hinzufügen gilt jetzt die unten dokumentierte Folgeentscheidung. Das manuelle Auf-/Zuklappen bleibt möglich, Validierungsfehler dürfen das betroffene Modul weiterhin öffnen. PHP-/JavaScript-Syntax und Rendererregression erneut bestanden; Desktop/Mobil, neu hinzugefügtes geschlossenes Modul, Öffnen per Enter und wieder geschlossener Zustand nach normalem Neuladen lokal geprüft. Asset-Hash aktualisiert. Keine Änderung an Formularfeldern oder Accordion-Gestaltung. Zielsystemabnahme nach Nutzerupload offen.

## Folgeentscheidung: Neues Modul auswählen und öffnen

Nutzerentscheidung 07.10.2026: Bei „Modul hinzufügen“ werden alle vorhandenen Module geschlossen und das neue geöffnet. Das neue Modul zeigt „Bitte wählen“ als leere Pflichtauswahl für die Modulart, zunächst keine Bezeichnung und noch keine vorgewählte Berechnungseinheit. Erst nach Auswahl werden der automatische Titel und die passenden Einheiten wie bisher geladen. Eigene Bezeichnungen bleiben erhalten. Ein weiteres Hinzufügen erhält alle bisherigen Eingaben. Manuelles Öffnen mehrerer Module bleibt weiterhin möglich; die gegenseitige Schließung gilt nur beim Hinzufügen. Dies ist die ausdrücklich beauftragte Ausnahme vom bisherigen Startzustand. Gemeinsames Accordion und Feldraster unverändert.

Prüfung: `node tests/offer_warehouse_add_module_test.js`, JavaScript-Syntax und PHP-Rendererregression bestanden. Der neue Ereignistest prüft den tatsächlichen Hinzufügen-Handler einschließlich kundenspezifischem Katalog, fehlender Vorauswahl, Pflichtauswahl und Öffnungszuständen. Lokale Desktop-/Mobilprüfung (1440/390 px): Anfangszustand, Hinzufügen, Wahl „Auslagern“ mit passenden Einheiten, zweite Einfügung mit Erhalt eigener Bezeichnung. Absenden ohne Modulart blockiert die native Browservalidierung, öffnet auch ein zuvor geschlossenes fehlerhaftes Modul und fokussiert die Auswahl. Keine Änderung an serverseitiger Bestandsnormalisierung oder Speicherwegen. Grafikcheck ohne neue Fundstellen in der geänderten JavaScript-Datei.

Delta gegenüber dem bereits hochgeladenen vorigen Accordion-Paket: nur `public/assets/admin/offer-warehouse.js`. Die bereits bereitgestellte `form.php` mit Inhalts-Hash ist Voraussetzung; bei unklarem Vorpaket alle drei Dateien der aktualisierten Uploadliste verwenden. Keine Migration. Nutzerupload und Zielsystemprüfung weiter offen.
