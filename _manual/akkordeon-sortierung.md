# Akkordeons sortieren: Zusatzleistungen und Lagerlogistik

Stand 07.10.2026: lokal geprüft und im normalen Projektordner für den Nutzerupload bereitgestellt. Nicht hochgeladen; Zielsystemabnahme und Prüfung auf realem Touchgerät offen.

## Bedienung und Umfang

Auf ausdrücklichen Nutzerauftrag lassen sich die Zusatzleistungen und Lagerlogistikmodule innerhalb ihrer jeweiligen Angebotsliste über das führende fachliche Icon verschieben. Der gemeinsame Griff `wc-accordion__handle` hat 44 × 44 px Klickfläche, Tooltip und zugänglichen Namen. Titel und Chevron öffnen/schließen weiterhin den Inhalt. Verschieben erhält die Öffnungszustände und sämtliche zusammengehörigen Werte; die bestehende Speicherleiste übernimmt die neue Reihenfolge. Es gibt keinen sofortigen Server-Schreibvorgang beim Ziehen.

Tastatur: Griff fokussieren und Pfeil auf/ab verwenden; Home/End verschiebt an Anfang/Ende. Enter oder Leertaste startet einen bestätigbaren Verschiebemodus; Enter/Leertaste bestätigt, Escape stellt dessen Ausgangsposition wieder her. Beim Verlassen des Griffs bzw. Absenden wird eine begonnene Tastaturverschiebung übernommen. Ein verbleibender Eintrag hat einen deaktivierten Sortiergriff. Neu hinzugefügte Einträge verwenden dieselbe Technik.

Die gemeinsame JavaScript-Komponente `accordion-sort.js` verwendet Pointer-Ereignisse, lokale DOM-Verschiebung ohne Klonen der Formularfelder, Eingabeabbruch und Scrollunterstützung. Der Griff ist bis zur Initialisierung deaktiviert. Andere Akkordeons sind nicht automatisch sortierbar. Das vorhandene fachliche Icon bleibt sichtbar; nur seine bisher dekorative Hülle wird zur ausdrücklich beauftragten Sortieraktion. Diese Ausnahme ist in AGENTS, Designregeln und Katalog dokumentiert.

Zusatzleistungen nummerieren beim Umsortieren, Hinzufügen und Entfernen die Feldindizes in sichtbarer Reihenfolge neu und aktualisieren den nächsten freien Index. Dadurch bleiben Titel, Preis, Mindestwert, Beschreibung, Staffel, Laufzeit, Länder und Kategorien zusammen. Die Anpassung gilt nur für den bearbeitbaren Zusatzleistungs-Kontext. Lagerlogistik nutzt die vorhandenen `warehouse_module_*[]`-Arrays und den bestehenden `sort_order`-Speicherweg. Backend, Berechtigungen, CSRF, Rollen, PDF-Layout und fachliche Filter bleiben unverändert.

## Upload und Rückweg

Die neun Laufzeitdateien stehen in `akkordeon-sortierung-upload.json`. Reihenfolge:

1. Neue `public/assets/admin/accordion-sort.js`, dann gemeinsames `public/assets/design-system/wc-design-system.css`.
2. `public/assets/admin/offer-service-options.js` und `public/assets/admin/offer-warehouse.js`.
3. `app/Views/offers/service-options/row.php`, `app/Views/offers/service-options/edit-form.php`, `app/Views/offers/warehouse/module-card.php`, `app/Views/offers/warehouse/form.php`.
4. `app/Views/settings/design-system.php` (Katalogdokumentation).

Alle bestehenden Serverdateien vor Upload sichern und inzwischen erfolgte Änderungen abgleichen. CSS enthält auch den im Vorgängerauftrag freigegebenen globalen Kompaktstandard. Die Formular-Views versionieren beide Fachskripte und das gemeinsame Sortierskript per Inhalts-Hash; das gemeinsame Layout versioniert das CSS. Normales Neuladen reicht aus. Keine Migration und keine gesonderte Aktivierung.

Rückweg: gesicherte acht vorhandene Laufzeitdateien gemeinsam wiederherstellen; die neue unreferenzierte Sortierdatei kann entfernt werden. Gespeicherte Reihenfolgen sind normale bestehende Bausteindaten und bleiben lesbar. Keine Datenbankrücknahme. Der Nutzer lädt hoch; Tests und Vorschau nicht hochladen.

## Prüfungen

- Bestehende Dateien vor Umsetzung lesend mit dem Server verglichen. Anfängliche CSS-Abweichung entspricht dem bereits beauftragten globalen Kompaktstandard; vor Bereitstellung erneut abgeglichen. Beim Schlussabgleich ist dieser Kompaktstandard bereits auf dem Server vorhanden; die übrigen betroffenen Dateien sind gegenüber dem aufgenommenen Bestand unverändert. Keine produktiven Angebote geändert oder gespeichert.
- Lokaler Browser bei 1440 und 390 px mit synthetischen Daten: Ziehen am Icon, Reihenfolge in beide Richtungen, unabhängiges Aufklappen, offene/geschlossene Einträge, lange Titel, 44-px-Griffe, Null-/Anfragepreise, Tastatur/Home/End, bestätigter Modus und Escape-Rücknahme, neue Zeilen/Module, Entfernen nach Sortieren und deaktivierter Griff bei nur einem Modul. Kein horizontaler Seitenüberlauf, keine Browserwarnungen/-fehler. Vollständige geöffnete Lagerlogistikfläche auf Desktop/Mobil visuell geprüft; Zusatzleistungs-Felder über den unveränderten Rasterbestand und Browserzustände geprüft.
- Beide Listen über ihre bestehenden PHP-Normalisierer in einer separaten lokalen Testsession gespeichert und neu geladen; Reihenfolge und zugehörige Werte erhalten. Keine produktive Datenbank-Speicherprüfung.
- Neue Regressionen `offer_service_options_reorder_test.php` und `offer_warehouse_reorder_test.php`: tatsächliche Formularfelder serialisieren, verschiedene Reihenfolgen und Entfernen, komplette Wertzuordnung, vorhandene Normalisierung, synthetischer SQLite-Speicher-/Lesezyklus sowie PDF-Reihenfolge. Keine neuen produktiven Speicherpfade.
- Bestehende Renderer-/Serviceprüfungen beider Module sowie Rücksprungregression bestanden. PHP-/JS-Syntax und Design-System-Audit bestanden. Grafikprüfung unverändert 468 bestehende repositoryweite Risikosignale, keine neue Fundstelle in der Erweiterung.
- Bestehender gemeinsamer Rücksprung bleibt unverändert; `offer_block_header_back_test.php` besteht. Formularraster, Textareas und Ländereingaben wurden nicht umgebaut. Bereits dokumentierter mobiler Umbruch des separaten Buttons „Modul hinzufügen“ bleibt ein unabhängiger Bestandsbefund (siehe `akkordeon-global-kompakt.md`).

## Offene Abnahme

Nach Nutzerupload die tatsächlich geladenen Hash-Assets, beide Listen und die gemeinsame Seitenkopf-Rücksprungaktion auf Desktop/Mobil bei normalem Neuladen prüfen. Reihenfolge über autorisierte synthetische Testfälle speichern, erneut laden und PDF-Reihenfolge kontrollieren. Die lokale Mobilprüfung verwendet einen schmalen Browser mit Maus-/Tastatursteuerung; Finger-/Stiftgesten, Pointer-Abbruch und langes Ziehen mit Randscrollen wurden nicht auf realen Touchgeräten abgenommen. Die vorhandene Implementierung ersetzt diesen noch offenen Nachweis nicht.
