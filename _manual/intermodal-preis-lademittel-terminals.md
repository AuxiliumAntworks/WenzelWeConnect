# Intermodal: Lademittel je Preiszeile, Terminals optional bei Tabelle, Köpfe hellblau (27.11.2026)

Status: hochgeladen (Server-Hash = Manifest, 27.11.2026 10:00 UTC), nicht produktiv abgenommen. Folgepaket: `_manual/intermodal-preise-wechsel-duplizieren.md`.
Upload: `_manual/intermodal-preis-lademittel-terminals-upload.json` (9 Dateien, keine Migration).
Baut auf dem bereits hochgeladenen Paket `intermodal-feste-adresse-beide` auf.

## Entscheidungen (Nutzer, 27.11.2026, alle Mandanten)

- **Lademittel je Preiszeile:** Das Lademittel der Relation bleibt als Vorgabe. In der Preiszeile bedeutet die leere Auswahl „wie Relation“.
  - Das Feld erscheint nur bei „Ausgabe im PDF: Tabelle“ (Direkt), im Editor vorne in Zeile 3 (Lademittel | Paletten | Packungen | Geplante Sendungen | Laufzeit).
  - Im PDF bleibt der Spaltenkopf „Fahrzeug“; jede Zeile zeigt das Lademittel ihrer Preiszeile, sonst das der Relation. Das Detail-PDF bleibt unverändert.
  - Das Lademittel zählt zur Eindeutigkeit: Gleiche Preiseigenschaften mit verschiedenen Lademitteln sind erlaubt.
- **Start-/Zielterminal:** Bei „Tabelle“ keine Pflicht mehr. Die Felder bleiben sichtbar, der Stern entfällt. Bei Detail und Neutral bleiben sie Pflicht. Sind beide gewählt, müssen sie verschieden sein.
- **Zuschläge je Relation** ohne Terminals beschriften ihre Zeilen nur mit „Relation 01 · …“.
- **Köpfe „Preise“ und „Enthaltene Leistungen“** haben einen hellblauen Hintergrund (`--wc-color-record-highlight`, wie „Feste Adresse in der Tabelle“). Die 4-px-Linie links bleibt. Die Ausnahme ist in `_docs/grafik-und-designregeln.md` festgehalten.

## Technik

- `IntermodalRelationData`: `load_equipment_code` je Preis (Formular/Ansicht), Eindeutigkeitsschlüssel ergänzt.
- `IntermodalQuickEntryService::save()`: Preis-Lademittel mit Bezeichnung als Snapshot (Katalog oder gespeicherte Bezeichnung), Terminalpflicht nur ohne Tabellenausgabe.
- `IntermodalRelationPdfRenderer`: Spalte „Fahrzeug“ je Zeile. `IntermodalServiceSurcharge`: Beschriftung ohne Terminals.
- `intermodal/terminal-fields.php`: Die schaltbare Pflicht kommt nur über `tableOptional` aus dem Intermodal-Baustein. Die Ausgabe im Tagespreis-Baustein bleibt bytegleich.
- JS/CSS: `required`/Stern für Terminals umschaltbar, Raster Zeile 3, Kopf-Hintergrund. Das Relationslademittel wird über `.w-intermodal-relation__equipment` angesprochen.

## Prüfung

- PHP: `tests/intermodal_relation_extension_test.php` (ergänzt), 75 Tests vorher und nachher gleich.
- Browser: `tests/intermodal_fixed_side_both_browser_test.js` (ergänzt) und alle Intermodal-/Tagespreis-Browsertests grün. Ausnahme ist `intermodal_terminal_relations_browser_test.cjs`, der schon vorher rot war.
- Bestehende Browsertests sind an die neuen Preisfelder angepasst. Die Fluchtprüfung bei 1000 px misst jetzt beide Felder im selben Moment, weil sich die Relation nach dem Größenwechsel kurz als Ganzes verschiebt.
- Visuell geprüft bei 1440 und 390 px. Nachweise: `_manual/nachweise/intermodal-preis-lademittel-terminals-20261127/`.
- Offen: Abnahme im Zielsystem.

## Sicherung und Rückweg

Sicherung: `../WeConnect-Sicherungen/20261127-intermodal-preis-lademittel-terminals/` (aus dem hochgeladenen Stand, per Hash bestätigt).
Nach einer Rücksicherung ignoriert der alte Stand die Lademittel je Preiszeile. Relationen ohne Terminals verlangen beim nächsten Speichern wieder Terminals.
