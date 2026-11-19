# Frachtkosten erfassen: Lademittel-Auswahl alphabetisch mit Filterfeld (12.11.2026)

Nutzerauftrag 12.11.2026 (Screenshot Angebot 826 / Baustein 11484, „Gewicht, Lademittel und Matrixdaten“): „Lademittel: Definition war alphabetische Reihenfolge, Auswahlfilterfeld fehlt.“

Diese Mehrfachauswahl (`app/Views/offers/freight-loading-units.php`) war im Paket [Lademittel-Auswahlen alphabetisch](lademittel-alphabetisch.md) als offener Punkt ausgenommen (bisher: ausgewählte Lademittel zuerst, dann Einstellungsreihenfolge).

## Umsetzung

- Reihenfolge: alle Lademittel alphabetisch nach der sichtbaren Bezeichnung („Name (Kürzel)“) über `App\Services\LoadUnitOptionOrder::sortRows()`; ausgewählte Lademittel stehen nicht mehr vorne. Gilt auch für das verborgene Kompatibilitäts-Select. Gespeicherte Auswahl, Codes, Maße-Vorbelegung und Geltungsbereich unverändert.
- Filterfeld „Lademittel suchen“ im aufgeklappten Panel zwischen Kopf („Lademittel auswählen / Auswahl löschen“) und Liste. Sucht in Bezeichnung, Name, Kürzel und Code; Groß-/Kleinschreibung und Akzente egal, mehrere Wörter müssen alle vorkommen. Ohne Treffer: „Keine Lademittel gefunden.“
- Filtern ändert keine Auswahl und wird nicht mitgesendet (kein `name`); Enter im Filter sendet nicht ab. Beim Schließen wird der Filter geleert. Auf Desktop erhält das Filterfeld beim Öffnen den Fokus, auf Touchgeräten nicht (keine automatisch eingeblendete Tastatur).
- Gestaltung: neue optionale Teile der globalen Komponente `wc-tag-picker` in `wc-design-system.css` (`wc-tag-picker__search`, `wc-tag-picker__empty`) mit vorhandenen Tokens und `uk-input`. Andere Tag-Picker (z. B. Tags-Filter in der Kundenliste) sind unverändert.

## Prüfung (lokal)

- Neu: `tests/offer_freight_loading_units_filter_browser_test.js` (1440 px und 390 px): alphabetische Reihenfolge, Treffer über Name und Code, Leerhinweis, Enter sendet nicht, keine Wertänderung durch Filtern, Auswahl aus gefilterter Liste, Zurücksetzen beim Schließen, kein horizontaler Überlauf. 3 Läufe grün.
- Grün: `load_unit_option_order_test` (um diese View ergänzt), `offer_freight_loading_units_test`, `offer_freight_loading_units_native_test`, `offer_freight_basis_browser_test`, `design_tag_picker_test`.
- Rot wie im Ausgangsstand: `monolith_growth_guard_test` (matrix-pdf.php, unabhängig).
- Screenshots: `_manual/nachweise/lademittel-picker-filter-20261112/`.
- Nicht durchgeführt: Prüfung im Zielsystem nach Upload (mit den 31 produktiven Lademitteln).

## Upload

`lademittel-picker-filter-upload.json` (3 Dateien, keine Migration). Sicherung: `../WeConnect-Sicherungen/20261112-lademittel-picker-filter/`.
