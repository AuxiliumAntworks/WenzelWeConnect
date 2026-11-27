# Intermodal: Preiszeilen abwechselnd weiß/grau, Preiszeile duplizieren (27.11.2026)

Status: hochgeladen (Server-Hash = Manifest, 27.11.2026 10:10 UTC), nicht produktiv abgenommen. Folgepaket: `_manual/intermodal-direkt-optional-relation-offen.md`.
Upload: `_manual/intermodal-preise-wechsel-duplizieren-upload.json` (3 Dateien, keine Migration).

## Entscheidungen (Nutzer, 27.11.2026, alle Mandanten, nur Editor)

- **Abwechselnd weiß/grau:** Das Grau ist `--wc-color-surface-muted`. Nach einer sichtbaren Zwischenzeile beginnt der Wechsel wieder mit weiß. Zwischenzeilen sind nur bei „Tabelle“ sichtbar, bei „Detail“ läuft der Wechsel deshalb durch. Hover und Fokus bleiben hellblau.
- **Duplizieren:** Der Button „Duplizieren“ steht links neben „Entfernen“. Die Kopie übernimmt alle Werte (einschließlich Land und Lademittel), steht direkt unter der Quelle und bekommt den Fokus im Feld „Gewicht“.
  - Eine unveränderte Kopie lehnt das Speichern mit der bestehenden Eindeutigkeitsmeldung ab.
  - Bei 12 Preisen (Höchstzahl) ist „Duplizieren“ gesperrt.

## Technik

`intermodal/price-row.php` (Button), `intermodal-relations.js` (`stripePrices()`, Duplizieren über die vorhandene Zeilenvorlage mit neuen Feldnamen, Wertübernahme je Feld, `change` für Auswahlfelder), `intermodal-relations.css` (`w-intermodal-price--alt`).

## Prüfung

- `tests/intermodal_fixed_side_both_browser_test.js` (ergänzt) und alle Intermodal-/Tagespreis-Browsertests grün. Ausnahme ist `intermodal_terminal_relations_browser_test.cjs`, der schon vorher rot war.
- 75 PHP-Tests mit demselben Ergebnis wie im Ausgangsstand.
- Visuell geprüft bei 1440, 1000 und 390 px. Nachweise: `_manual/nachweise/intermodal-preise-wechsel-duplizieren-20261127/`.

## Sicherung

`../WeConnect-Sicherungen/20261127-intermodal-preise-wechsel-duplizieren/` (aus dem hochgeladenen Stand, per Hash bestätigt).
