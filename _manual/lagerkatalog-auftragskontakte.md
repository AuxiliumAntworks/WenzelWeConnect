# Lagerkatalog für Auftragskontakte – Angebots-PDF im Mandantenpfad (09.11.2026)

## Anlass

`/system/offers/pdf?id=917` (Mandant WeCombi) brach mit „Erfasster Lagerkatalog für Auftragskontakte fehlt.“ ab.

## Festgestellte Ursache (lesend geprüft)

- Beim Speichern legt `OfferBlockDataService` in jedem Baustein einen leeren `warehouse`-Teil an. Das betrifft auch die Bausteine „Intermodale Zustellung“ (12653) und „Zuschläge“ (12654) von Angebot 917, gespeichert am 09.11.2026 um 13:48.
- `OfferContactDataService::warehouseBookingContacts()` hat jeden Baustein mit `warehouse` in den Daten als Lagerquelle behandelt. Im strikten Mandantenpfad verlangt die Funktion dafür den erfassten Lagerkatalog.
- `TenantOfferPdfWarehouseCatalog::capture()` erfasst den Katalog nur, wenn das Angebot einen Lagerlogistik-Baustein hat. Angebot 917 hat keinen, also gibt es keinen Katalog, und der Abruf bricht ab.
- 917 ist das erste Mandantenangebot mit Bausteinen (Paket „Neue Mandantenangebote erhalten die Grundbausteine“). Deshalb trat der Fehler vorher nicht auf.

## Änderung

- Nur im strikten Pfad (mit Kontaktprüfung, also Mandanten-PDF und Auftragsmail) gelten ausschließlich Bausteine vom Typ Lagerlogistik als Quelle. Der Typ wird wie in der PDF-Struktur über `OfferBlockEditorRegistry::kind()` bestimmt: Bausteincode, ersatzweise Bibliothekscode, und die Editor-Konfiguration der Bibliothek.
- Ein Lagerlogistik-Baustein ohne erfassten Katalog führt weiterhin zum Abbruch.
- Der nicht strikte Wenzel-Pfad ist unverändert (gleiche Abfrage, gleiches Ergebnis).
- Performance: im strikten Pfad ein zusätzlicher `LEFT JOIN offer_blocks` in derselben einen Abfrage, keine weiteren Abfragen.

## Prüfung

Siehe `lagerkatalog-auftragskontakte-upload.json` (`local_checks`, `open`). Regressionstest: `tests/offer_warehouse_booking_strict_source_test.php`.

## Status

Lokal geprüft und im Projektordner bereitgestellt, nicht hochgeladen, produktive Abnahme offen. Sicherung: `../WeConnect-Sicherungen/20261109-lagerkatalog-auftragskontakte/`.
