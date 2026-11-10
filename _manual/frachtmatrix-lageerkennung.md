# Frachtmatrix-Import: Lageerkennung durch die KI (Schritt 3)

Stand 09.11.2026 · Nutzerentscheidungen E6, E9, E10 · Konzept: `_docs/frachtmatrix-import-vereinheitlichung-konzept.md`.

## Inhalt

- `app/Services/FreightMatrixAiLayout.php` (neu): Standardanweisung (reiner Text, 2.502 Zeichen), fester technischer Vertrag und strenges Antwortschema. Die KI liefert nur Zellkennungen aus der übergebenen Liste: Zonenkopf und Zonenangaben je Zone, Zeilenbezeichnung und Hinweis je Preiszeile, ein Preisfeld je Zeile und Zone sowie nicht importierte Bereiche mit Grund. Bedeutungsfelder (Matrixtyp, Preisbedeutung, Staffelart, Werte) gibt es nicht mehr.
- `app/Services/FreightMatrixAiService.php`: neue Methoden `extractLayout()` und `extractLayoutImage()`.
  - An die KI gehen Preisbasis, Zonenangaben, Land und Lademittel.
  - Die Antwort wird mit `FreightMatrixLayoutImport` geprüft. Bei einem Prüffehler folgt eine Korrekturrunde, danach entweder ein Ergebnis oder eine klare Meldung.
  - Screenshots: Die unveränderte Abschrift ist als `transcribe()` herausgelöst und wird vom bisherigen Ablauf gleich verwendet.
  - Die Fracht-/Mautmatrix wird weiter ohne KI erkannt.
  - Der bisherige Ablauf (`extract()`, `extractImage()`) ist unverändert.
- KI-Einstellungen, Karte „Frachtmatrizenimport“ (Freigabe E10):
  - Akkordeon „Anweisung Lageerkennung (neuer Importablauf)“ mit Textfeld ohne Editor. Das Feld wird gemeinsam mit der bisherigen Anweisung versioniert, über den vorhandenen Mechanismus wie bei „Angebot aus Mail“.
  - Unter „Weitere Einstellungen“ der Schalter „Neuen Importablauf verwenden (Lageerkennung, Testphase)“, standardmäßig aus.
  - Der Akkordeontitel kommt jetzt aus dem Katalog. „Angebot aus Mail“ zeigt unverändert „Leistungsdefinitionen und Rückfragen“ (im Browser geprüft).
  - Der Hinweis zur Datenübermittlung an OpenAI nennt zusätzlich die Zonenangaben des neuen Ablaufs.

## Wirkung im Betrieb

- Sichtbar ist nur die Einstellungsseite: das neue Akkordeon und der Schalter, der aus ist.
- Der Import selbst ist unverändert. Die neuen Methoden ruft noch niemand auf, auch bei eingeschaltetem Schalter. Die Einbindung folgt in Schritt 6, dafür steht noch offen: Schalter für alle Benutzer oder nur für Sysadmins.
- Gespeicherte KI-Einstellungen bleiben gültig. Fehlende neue Schlüssel erhalten Standardwerte; eine ältere Fassung ignoriert sie.

## Prüfung (lokal)

- Neu `tests/freight_matrix_ai_layout_test.php` mit festen KI-Antworten, ohne echten KI-Aufruf → OK. Geprüft werden: Payload (kein Speichern beim Anbieter, keine Werkzeuge, strenges Schema mit nur vorhandenen Zellkennungen), Kontext, bearbeitbare Anweisung, Ergebnis, Korrekturrunde, Abweisung, Abbruch, ungültige Antworten, fehlende Auswahl, Screenshot in zwei Stufen und Einstellungsvorgaben.
- Bestehende Tests vor und nach der Änderung grün: `ai_environment_key`, `ai_instruction_editing`, `ai_instruction_versions`, `ai_recognition_settings`, `ai_settings_controller`, `ai_settings_service`, `freight_matrix_ai_settings`, `freight_matrix_ai`, `_ai_flexible`, `_ai_image`, `_ai_references`, `_ai_controller`, `_ai_quantity`, `_ai_draft`, `_ai_return`, `_ai_price_preview`, `freight_matrix_layout_import`, `freight_matrix_import_reference`.
- Schon vor der Änderung rot, weil die Datenbankumgebung fehlt: `ai_settings_page_test`, `freight_matrix_ai_storage_test`.
- `composer check` OK.
- Darstellung: Die Einstellungsseite wurde mit Playwright bei 1440 px und 390 px gerendert. Kein horizontales Überlaufen, keine Skriptfehler, Feld innerhalb der Karte, `data-editorjs="off"`, Schalter aus. Nachweise: `_manual/nachweise/frachtmatrix-lageerkennung-20261109/`.
- Befund ohne Änderung: Im Zusatzfeld erscheint der Text fett, wie bei den bestehenden Zusatzfeldern von „Angebot aus Mail“ (gleiches Muster). Das bisherige Anweisungsfeld ist normal gesetzt.
- Nicht geprüft: echte KI-Aufrufe (Schritt 5, nach Rückfrage wegen der Kosten) und die Seite im Zielsystem.

## Upload

Vier Laufzeitdateien laut Uploadliste, keine Migration. Voraussetzung ist das Paket `frachtmatrix-gemeinsame-pruefung`. Sicherung: `../WeConnect-Sicherungen/20261109-frachtmatrix-lageerkennung/`.
