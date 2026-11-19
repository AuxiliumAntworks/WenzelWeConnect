# Lademittel-Auswahlen alphabetisch (11.11.2026)

Nutzerauftrag 11.11.2026: zuerst die Auswahl „Lademittel“ unter „Frachtkosten erfassen“, dann global: „Jedes Dropdown mit Lademittellisten in alphabetischer Reihenfolge“.

## Umsetzung

- Gemeinsame Sortierung `App\Services\LoadUnitOptionOrder` (`sortMap`, `sortRows`, `compare`): sortiert nach der sichtbaren Bezeichnung mit deutschen Sortierregeln (`Collator de_AT`: Umlaute wie Grundbuchstabe, Groß-/Kleinschreibung egal), Zahlen numerisch („7,45 …“ vor „13,6 …“, „20 ft …“ vor „40 ft …“). Ohne `intl`: `strnatcasecmp`.
- Gleiche Bezeichnungen stehen stabil nach Code. Platzhalter („Bitte wählen“, „Alle“, „Lademittel wählen“, „Sondermaß / manuelle Eingabe“) bleiben oben. Ein gespeicherter, inaktiver Wert („(gespeichert)“) bleibt an seiner bisherigen Position.
- Nur die Anzeigereihenfolge ändert sich. Unverändert bleiben Codes, Bezeichnungen, gespeicherte Werte, Layout, die gepflegte „Sortierung“ in den Einstellungen (Lademittel-Tabelle) und **alle automatischen Vorbelegungen** (die richten sich weiter nach der Einstellungsreihenfolge).

| Auswahl | Stelle |
| --- | --- |
| Frachtkosten erfassen: Lademittel (Excel-Import), „Alle Lademittel“, Zielmatrix | `app/Views/offers/freight.php` |
| Leere Matrix herunterladen | `app/Views/offers/freight-template.php` |
| Tagespreis Teilladungs-Positionen, Ladeliste-Import, Spot-Preisanfrage | über `LoadEquipmentCatalogService::labels()` |
| Externes Anfrageformular (Auftrag, Anfrage, weitere Ladungszeilen) | `PublicRequestService` |
| Interne Transportanfrage | `InternalTransportRequestService::packages()` |
| Seefracht-Relation | `SeaFreightRenderer` |
| Intermodal-Relation | `app/Views/intermodal/relation.php` |
| Trailer-Beladung | `app/Views/tools/trailer-loading-item.php` |
| Einstellungen: Tarifmatrix, Matrixverwaltung (Klonen), Matrixübersicht-Filter; System: Tarife | jeweilige View |

`labels()` wird auch für reine Bezeichnungs-Nachschlagen und KI-Kataloge verwendet; dort ist die Reihenfolge ohne Wirkung. Die Kundenformular-Checkboxen „Lademittel“ erhalten dadurch die Katalogeinträge alphabetisch, die Zusatzeinträge Kiste/Bund/Sonderformat bleiben am Ende (offene Entscheidung).

## Offen (Nutzerentscheidung)

- ~~Basis-Lademittel der Frachtmatrix (`freight-loading-units.php`)~~ – erledigt 12.11.2026: alphabetisch mit Filterfeld, siehe [lademittel-picker-filter.md](lademittel-picker-filter.md).
- Tauschgebühren-Vorschlagsliste (`swap-fees/form.php`, `OfferSwapFeeService::catalog()`): Dateien gehören zum noch offenen Paket „Tauschgebühren als Zeilen“.
- Kundenformular-Checkboxen (kein Dropdown).
- Automatische Vorbelegung mit dem ersten Eintrag (Excel-Import, Zielmatrix, leere Matrix, neue Seefracht-Relation).

## Prüfung

- `tests/load_unit_option_order_test.php` (neu): Sortierregeln, `labels()` gegen SQLite, Verwendung an allen Stellen.
- Grün: Fracht-Ansichten, Intermodal, Seefracht, externes Anfrageformular, interne Transportanfrage, Spot-Preisanfrage, Trailer-Beladung, Tarif-/Lademitteltests.
- Rot, aber auch im Ausgangsstand ohne diese Änderung rot (isolierte Kopie): `customer_order_access`, `internal_transport_request_controller`, `monolith_growth_guard` (matrix-pdf.php), `public_request_recipient_settings`, `sea_freight_text_fields`, `offer_freight_scope_view`.
- Sortierung mit den 31 aktiven Produktiv-Lademitteln nachvollzogen (nur lesend).
- Nicht durchgeführt: visuelle Browserprüfung der einzelnen Auswahlen.

## Upload

Siehe `lademittel-alphabetisch-upload.json` (13 Dateien, keine Migration). Sicherung: `../WeConnect-Sicherungen/20261111-lademittel-alphabetisch/`.
