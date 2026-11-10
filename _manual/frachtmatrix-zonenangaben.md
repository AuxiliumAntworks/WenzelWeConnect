# Frachtmatrix-Import: Feld „Zonenangaben“ im Angebot (Schritt 4)

Stand 09.11.2026 · Freigaben: Variante B, Sichtbarkeit und Texte bestätigt (Nutzer 09.11.2026) · Konzept: `_docs/frachtmatrix-import-vereinheitlichung-konzept.md` (E4, E10, E11).

## Änderung

- **Formular:** Im Importformular unter `/system/offers/freight` steht in der Zeile „Stapelbar | Bestimmungsland“ das dritte Feld **Zonenangaben**. Die drei Felder stehen ab 800 px als Drittel nebeneinander (`wc-form-grid__third`), darunter untereinander.
- **Optionen:** „Bitte auswählen“, „PLZ“, „Freitext (Regionen, Orte)“, „Keine Zonenangaben“.
- **Hilfetext:** „Was unter den Zonenköpfen steht. Bei PLZ werden unklare Angaben als Fehler gemeldet.“
- **Sichtbarkeit:** nur bei eingeschaltetem Schalter „Neuen Importablauf verwenden“ in den KI-Einstellungen. Er gilt für alle Benutzer (E11). Zusätzlich müssen die KI-Erkennung aktiv und ein API-Zugang hinterlegt sein (`FreightMatrixAiService::layoutImportEnabled()`, eine Abfrage der KI-Einstellungen beim Anzeigen des Formulars). Bei ausgeschaltetem Schalter rendert das Formular unverändert; geprüft per Ausgabevergleich vorher/nachher.
- **Pflicht:** nur für „Mit KI erkennen“, im Browser (`offer-freight-import-validation.js`) und auf dem Server (`OfferFreightImportValidation`). „Matrix importieren“ verlangt das Feld nicht (O5 offen). Der Wert bleibt nach Fehlern im Entwurf erhalten.
- **Noch nicht wirksam:** Der Wert geht noch nicht an die KI. Das kommt mit Schritt 6.

## Prüfung (lokal)

- `tests/offer_freight_import_validation_test.php` ist um diese Fälle erweitert: Feld fehlt (alter Formularstand), direkter Import ohne Feld, ungültige/fehlende Auswahl bei „Mit KI erkennen“, gültige Werte, Entwurf. Ergebnis: OK.
- Weitere Tests OK: `offer_freight_import_feedback`, `freight_matrix_ai_layout`, `freight_matrix_ai`, `freight_matrix_ai_controller`, `freight_matrix_ai_settings`, `freight_matrix_layout_import`, `freight_matrix_import_reference`. `composer check` OK.
- **Schon vor der Änderung rot, ohne Bezug zum Paket:**
  - `offer_freight_import_price_basis_test`: Test-Datenbankinstanz fehlt.
  - `monolith_growth_guard_test`: PDF-Vorlagen `styles.php` und `cover.php`, fehlende Datei `app/Views/intermodal/pdf-map-diagnostics.php` aus paralleler Arbeit. Die Prüfungen danach ließen sich deshalb nicht vollständig ausführen.
- **Browser (Playwright, 1440 und 390 px, leer und befüllt):**
  - Beschriftungen und Auswahlfelder der drei Spalten fluchten, mobil stehen sie untereinander, nichts läuft über.
  - Fehlerfall: roter Rand, `aria-invalid`, Meldung „Bitte die Zonenangaben wählen.“, Fokus im Feld. Nach der Korrektur verschwinden Markierung und Meldung.
  - Keine Skriptfehler.
  - Nachweise: `_manual/nachweise/frachtmatrix-zonenangaben-20261109/`.
- **Nicht geprüft:** Darstellung im Zielsystem.

## Upload

- Vier Laufzeitdateien laut Uploadliste, keine Migration. Voraussetzung ist das Paket `frachtmatrix-lageerkennung`.
- `FreightMatrixAiService.php` enthält dessen Stand. Laden beide Pakete hoch, gilt die neuere Fassung aus diesem Paket.
- Sicherung: `../WeConnect-Sicherungen/20261109-frachtmatrix-zonenangaben/`. `server-stand/` enthält den aktuellen Serverstand von `FreightMatrixAiService.php`.
