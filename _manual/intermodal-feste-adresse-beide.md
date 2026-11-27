# Intermodal: Feste Adresse „Beide“ und Lademittel optional bei Tabelle (27.11.2026)

Status: hochgeladen (Server-Hash = Manifest, 27.11.2026 09:31 UTC), nicht produktiv abgenommen. Folgepaket: `_manual/intermodal-preis-lademittel-terminals.md`.
Upload: `_manual/intermodal-feste-adresse-beide-upload.json` (7 Dateien, keine Migration).

## Auftrag und Entscheidungen (Nutzer, 27.11.2026)

- Gilt für alle Mandanten (gemeinsamer Baustein-Code, keine Mandanteneinstellung).
- „Feste Adresse in der Tabelle“ hat die Optionen Absender, Empfänger und neu **Beide**.
  - PDF: Absender als Zeile vor der Tabelle, Empfänger als Zeile unter der Tabelle. Die Adressspalte je Preis (Land, Absender/Empfänger, PLZ/Ort) entfällt.
  - Editor: Beide Adressblöcke sind bearbeitbar. Die Adressfelder je Preis sind ausgeblendet, ihre gespeicherten Werte bleiben erhalten und erscheinen wieder, wenn auf Absender oder Empfänger zurückgestellt wird.
- Das Lademittel ist nur bei „Ausgabe im PDF: Tabelle“ (Variante Direkt) nicht mehr Pflicht. Bei Detail und bei Neutral bleibt es Pflicht, im Browser und beim Speichern.
  Ohne Lademittel entfällt die Spalte „Fahrzeug“ im PDF (bestehende Regel: Spalten ohne Werte entfallen).

## Technik

- `IntermodalRelationData::TABLE_FIXED_SIDES` um `both` ergänzt, `fixedSide()` liest `both`, neu `fixedStopSides()`.
- `IntermodalRelationPdfRenderer::relationsTable()` sammelt die festen Adresszeilen je Seite; bei `both` keine Adresswerte je Preis.
- `IntermodalQuickEntryService::save()`: Pflichtprüfung Lademittel nur, wenn nicht `usesPdfTable()`.
- Editor: Option und Hilfetext in `intermodal/relation.php`, Adressfelder je Preis mit `data-intermodal-price-address`. `intermodal-relations.js` schaltet `required` beim Lademittel und die Adressblöcke um, `intermodal-relations.css` blendet Adressfelder und Pflichtstern aus.
- Asset-Version über Inhalt/mtime (Layout), keine manuelle Versionsnummer.

## Prüfung

- `tests/intermodal_relation_extension_test.php` (ergänzt), `tests/intermodal_fixed_side_both_browser_test.js` (neu): grün.
- Vergleich vorher und nachher: 66 PHP-Tests und 9 Browsertests mit gleichem Ergebnis. Die bereits vorher roten Tests betreffen andere Bereiche.
- Visuell geprüft: Editor bei 1440 und 390 px, PDF mit mPDF. Nachweise liegen unter `_manual/nachweise/intermodal-feste-adresse-beide-20261127/`.
- Offen: Abnahme im Zielsystem (z. B. WeCombi Angebot 1098, Baustein 15934) nach dem Upload.

## Sicherung und Rückweg

Sicherung: `../WeConnect-Sicherungen/20261127-intermodal-feste-seite-beide/` (SHA256SUMS, LIESMICH).
Nach einer Rücksicherung liest der alte Stand mit „Beide“ gespeicherte Relationen als „Absender“. Relationen ohne Lademittel verlangen beim nächsten Speichern wieder ein Lademittel.
