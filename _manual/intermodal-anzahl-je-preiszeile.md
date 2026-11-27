# Intermodal: Anzahl je Preiszeile, ohne Lademittel leer (27.11.2026)

Status: hochgeladen (Server-Hash = Manifest, 27.11.2026 10:56 UTC), nicht produktiv abgenommen. Folgepaket: `_manual/intermodal-preis-zeilennummer.md`.
Upload: `_manual/intermodal-anzahl-je-preiszeile-upload.json` (5 Dateien, keine Migration).

## Entscheidungen (Nutzer, 27.11.2026, alle Mandanten und Vorlagen)

- **Ohne Lademittel bleibt die Ladeeinheit leer.** Im PDF erscheint kein „Anzahl 1“ mehr. Hat keine Zeile ein Lademittel, entfällt die Spalte.
- **Anzahl je Preiszeile:** Das Feld steht direkt nach „Lademittel“, bei allen Direktangeboten. Im PDF erscheint „2 × Lademittel“ in der Spalte „Fahrzeug“ (Tabelle) bzw. „Ladeeinheit“ (Detail). Ohne Anzahl steht nur das Lademittel; die Anzahl der Relation wird nicht übernommen.

## Selbst festgelegt (bitte bei Bedarf korrigieren)

- Eine Preiszeile ohne eigenes Lademittel nutzt weiter das der Relation. Im Detail-PDF steht dann wie bisher die Anzahl der Relation davor, außer die Preiszeile hat eine eigene Anzahl.
- Die Anzahl zählt zur Eindeutigkeit: Gleiche Preiseigenschaften mit 1 bzw. 2 Einheiten sind erlaubt.
- Raster auf dem Desktop, Zeile 3: Lademittel (3 Spalten) | Anzahl (1) | Paletten, Packungen, Geplante Sendungen, Laufzeit (je 2).

## Prüfung

Siehe Manifest. Nachweise: `_manual/nachweise/intermodal-anzahl-je-preiszeile-20261127/`.

## Sicherung

`../WeConnect-Sicherungen/20261127-intermodal-anzahl-je-preiszeile/` (aus dem hochgeladenen Stand, per Hash bestätigt).
