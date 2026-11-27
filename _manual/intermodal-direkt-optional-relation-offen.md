# Intermodal: Direkt ohne Pflichtfelder, Lademittel je Preiszeile bei Detail, „Beide“ vor der Tabelle, Relation offen nach Speichern (27.11.2026)

Status: hochgeladen (Server-Hash = Manifest, 27.11.2026 10:47 UTC), nicht produktiv abgenommen. Folgepaket: `_manual/intermodal-anzahl-je-preiszeile.md`.
Upload: `_manual/intermodal-direkt-optional-relation-offen-upload.json` (8 Dateien, keine Migration).

## Entscheidungen (Nutzer, 27.11.2026, alle Mandanten und Vorlagen)

- **„Feste Adresse: Beide“:** Absender und darunter Empfänger stehen beide vor der Tabelle. Bei der Option „Empfänger“ bleibt die Zeile unter der Tabelle.
- **Pflichtfelder:** Lademittel sowie Start- und Zielterminal sind bei Direkt nie Pflicht, weder bei Tabelle noch bei Detail. Bei Neutral bleiben sie Pflicht. Ohne Terminals lautet die Textfassung „Relation 1 (Direkt)“, die Zuschlagszeilen „Relation 01 · …“.
- **Lademittel je Preiszeile:** bei allen Direktangeboten, auch bei Detail. Im Detail-PDF zeigt die Spalte „Ladeeinheit“ je Zeile Anzahl × Lademittel der Preiszeile; ist keines gewählt, das der Relation. Bei Neutral wird das Lademittel der Preiszeile ausgeblendet und nicht gedruckt.
- **Nach dem Speichern:** Alle vorher geöffneten Relationen sind wieder offen, die Seite springt zur zuletzt geöffneten. Bei einem Speicherfehler gilt weiter: Die betroffene Relation wird geöffnet.

## Technik

- `IntermodalQuickEntryService::save()`: Pflicht nur bei `variant=neutral`.
- `IntermodalRelationPdfRenderer`: Adresszeilen bei „Beide“ (4 mm zwischen den Zeilen, 10 mm zur Tabelle), `priceUnit()` für die Ladeeinheit je Zeile (nur Direkt), Textfassung ohne Terminals.
- `price-row.php`: Lademittel-Feld mit `data-intermodal-direct-visible`.
- `intermodal-relations.js`: Pflicht und Stern nur bei Neutral. Der Öffnungszustand wird beim Absenden im `sessionStorage` des Tabs gemerkt, je Angebot und Baustein. Nach dem Neuladen mit `saved=1` werden die Relationen wiederhergestellt und der Merker gelöscht. Den Sprung wiederholt das Skript nach vollständigem Laden, solange nicht selbst gescrollt wurde. Das Aufklappen wird direkt beim Klick erfasst, weil `toggle` asynchron kommt.

## Prüfung

- PHP- und Browsertests sind in `_manual/intermodal-direkt-optional-relation-offen-upload.json` aufgeführt. Neu ist `tests/intermodal_relation_reopen_browser_test.js`.
- Gefundener und behobener Fehler: Bei 390 px sprang die Seite zur vorher geöffneten Relation, weil das asynchrone `toggle` beim sofortigen Speichern noch ausstand.
- Nachweise: `_manual/nachweise/intermodal-direkt-optional-relation-offen-20261127/`.
- Offen: echter Speicherablauf im Zielsystem. Lokal ist er nur mit der Testseite nachgestellt.

## Sicherung

`../WeConnect-Sicherungen/20261127-intermodal-direkt-optional-relation-offen/` (aus dem hochgeladenen Stand, per Hash bestätigt).
