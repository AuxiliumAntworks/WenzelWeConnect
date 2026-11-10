# Lagerlogistik-Modul duplizieren (09.11.2026)

**Auftrag:** Funktion „Duplizieren“ für Module im Lagerlogistik-Baustein (Angebotsbaustein bearbeiten).

## Verhalten

- Jedes Modul hat im Modulkopf links neben „Entfernen“ den Button „Duplizieren“ (Icon `copy`, gleiche Buttonart wie „Entfernen“; Muster wie „Relation duplizieren“ im Intermodal-Baustein).
- Klick legt direkt unter dem Modul eine Kopie mit allen **aktuellen** Eingaben an (Modulart, Bezeichnung, Einheit, Preis, Menge, Lademittel, Art der Lagerung, Lagerbereich, Beschreibung), auch ungespeicherte Änderungen. Eine eigene Bezeichnung bleibt beim späteren Modulartwechsel geschützt wie im Original.
- Alle anderen Module werden zugeklappt, die Kopie ist geöffnet (wie bei „Modul hinzufügen“); Nummerierung und Kopfzeile werden aktualisiert.
- Gespeichert wird erst mit dem bestehenden Speichern des Bausteins. Keine Serveränderung, keine Migration, keine neue Route, keine Rechteänderung.
- Mobil/Tablet (≤ 960 px) stehen die beiden Buttons unter „Modul N“ (Verhalten der gemeinsamen `wc-actions`).

## Prüfung (lokal)

- `node tests/offer_warehouse_duplicate_browser_test.js` (Playwright, 1440/390 px; echte Modulkarten und Assets, alle Anfragen abgefangen): Kopie direkt darunter, Werte inkl. ungespeicherter Änderung übernommen, nur Kopie offen, Nummerierung, Kopfzeile, Unabhängigkeit vom Original, Kopie der Kopie, Entfernen, kein horizontaler Überlauf, übertragene Formularwerte beim Speichern.
- `php tests/offer_warehouse_renderer_test.php` (neue Prüfung: Duplizieren links neben Entfernen in jeder Karte), `offer_warehouse_reorder_test.php`, `offer_warehouse_multiple_test.php`, `offer_warehouse_fields_save_test.php`, `node tests/offer_warehouse_add_module_test.js`, `composer check`: grün.
- `tests/monolith_growth_guard_test.php` ist rot wegen `app/Views/offers/pdf/styles.php` – identisch im unveränderten Stand, nicht durch diese Änderung.
- Screenshots: `nachweise/lager-modul-duplizieren-20261109/`. Die Testseite enthält nur den Baustein ohne vollständiges Admin-Layout.

## Stand

Lokal geprüft, im Projektordner bereitgestellt, **nicht hochgeladen**, nicht produktiv abgenommen. Uploadliste: `lager-modul-duplizieren-upload.json`. Sicherung: `../WeConnect-Sicherungen/20261109-lager-modul-duplizieren/`.
