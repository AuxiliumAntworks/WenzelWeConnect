# Frachtmatrix-Import: Einbindung des neuen KI-Ablaufs (Schritt 6)

Stand 09.11.2026 · Konzept: `_docs/frachtmatrix-import-vereinheitlichung-konzept.md` (E6, E7, E10, E11).

## Verhalten

- **Schalter aus (Standard):** Alles bleibt wie bisher. Geprüft per Test und per Byte-Vergleich der Vorschauseite für drei bisherige Fälle.
- **Schalter an (KI-Einstellungen → Frachtmatrizenimport → Weitere Einstellungen, für alle Benutzer):**
  1. „Mit KI erkennen“ verlangt die Zonenangaben. Die KI bestimmt nur die Lage der Werte (`extractLayout`, bei Screenshots `extractLayoutImage`). WeConnect prüft das Ergebnis mit `FreightMatrixLayoutImport`.
  2. Die Vorschau zeigt das geprüfte Ergebnis in der bisherigen Darstellung: Zonen mit PLZ bzw. Freitext, Staffeln, Preise. Die Umschaltung Sendungs-/Palettenpreise gibt es nur bei reinen Mengen- und Lademeterzeilen und nur für die Anzeige.
  3. „Geprüfte Matrix importieren“: Innerhalb der Schreibtransaktion wird die Lage erneut geprüft und mit der Vorschau verglichen (`FreightMatrixAiDraft::assertForWrite`, Vertragsversion 3). Gespeichert wird das geprüfte Ergebnis direkt (`FreightMatrixImportService::import(..., $prevalidated)`), ohne die Tabelle als Text ein zweites Mal einzulesen.
  4. Das Importprotokoll `freight.matrix.ai.imported` enthält `flow: layout` und die Zonenangabe.
- **„Matrix importieren“ (ohne KI):** unverändert, bisherige Parser (E7).
- **Fracht-/Mautmatrix:** wird weiter ohne KI erkannt und über den bisherigen Weg gespeichert.
- **Rückweg ohne Upload:** Schalter ausschalten.

## Prüfung (lokal)

- **Neu `tests/freight_matrix_ai_layout_storage_test.php`** gegen die isolierte MariaDB (Socket-Instanz `-matrixdest`, synthetische Daten). Geprüft:
  - Paket- und Palettenabschnitt derselben Tabelle werden gespeichert, die Preise unverändert.
  - PLZ-Bereiche landen in den richtigen Zonen, auch ohne „Zone N“ im Kopf.
  - Zeilenbeschriftungen, Angebots-Snapshot und Protokoll sind korrekt; andere Bausteine bleiben unverändert.
  - Manipulierte Vorschau, Lage oder Zonenangabe werden ohne Schreibzugriff abgewiesen.
  - Ergebnis: OK.
- **Neu `tests/freight_matrix_ai_layout_controller_test.php`**: Schalter an → Lageerkennung mit Zonenangabe, Entwurf ohne Schreibzugriff; fehlende Zonenangabe wird vor dem KI-Aufruf abgewiesen; Schalter aus → bisheriger Ablauf; Preisanzeige. Ergebnis: OK.
- **Bestehende Tests vorher und nachher gleich:**
  - Grün: `freight_matrix_ai_storage`, `_ai_draft`, `_ai_controller`, `_ai`, `_ai_layout`, `_ai_flexible`, `_ai_image`, `_ai_references`, `_ai_quantity`, `_ai_return`, `_ai_price_preview`, `_ai_settings`, `freight_matrix_import_selection`, `freight_matrix_layout_import`, `freight_matrix_import_reference`, `offer_freight_import_validation`, `offer_freight_import_feedback`.
  - Speichertests an der MariaDB-Instanz `-matrix-block`: neun grün. `pallet_tiers`, `parcel` und `single_zone_parcel` sind mit und ohne Änderung rot.
- `composer check` OK.
- **Vorschau im Browser** (1440/390 px, Paket- und Palettenabschnitt): kein Überlaufen, keine Skriptfehler. Nachweise: `_manual/nachweise/frachtmatrix-einbindung-20261109/`.
- **Nicht geprüft:** echter KI-Aufruf (Kosten; erst mit deinem Test im Zielsystem) und der Ablauf im Zielsystem.

## Bekannte Grenzen

- **Noch nicht abgedeckt:** Ziele oder Länder in Zeilen, Zonenblöcke, Pauschaltarif „komplett Österreich“, „bis/ab N LDM“. Diese Tabellen werden im neuen Ablauf abgewiesen (Fehlermeldung, keine Daten). Für sie den Schalter aus lassen oder „Matrix importieren“ verwenden.
- **Mengenzeilen ohne „bis/ab“** (z. B. „1 Pal.“, „1 HP“): Die Einheit wird wie im bisherigen Import nicht gegen das gewählte Lademittel geprüft (Konzept O10).

## Upload

- Sechs Laufzeitdateien laut Uploadliste, keine Migration.
- Voraussetzung sind die Pakete „gemeinsame Prüfung“, „Lageerkennung“ und „Zonenangaben“.
- Sicherung: `../WeConnect-Sicherungen/20261109-frachtmatrix-einbindung/`.
