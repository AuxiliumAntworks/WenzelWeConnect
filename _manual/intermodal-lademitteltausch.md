# Intermodal: Preis mit/ohne Lademitteltausch, Direkt-PDF ohne Terminals (26.11.2026)

Status: hochgeladen (Hashabgleich 26.11.2026, 12:29–12:49 UTC), produktiv nicht abgenommen. Keine Migration.

## Umfang (Nutzerentscheidungen 26.11.2026, alle Mandanten, alle PDF-Vorlagen)

- Preiszeile im Baustein „Intermodale Zustellung“: neue Auswahl „Lademitteltausch“ nach „Zustand“ mit „k. A.“ (Standard und Bestand), „mit Lademitteltausch“ und „ohne Lademitteltausch“. Jede Kombination aus Gewicht, Fixplatz, Zustand und Lademitteltausch darf nur einmal vorkommen.
- Das Merkmal-Häkchen „Lademitteltausch“ je Relation bleibt unabhängig und unverändert.
- Titelzeile „Preise“: Schalter „Lademitteltausch im PDF“ neben „Fixplatz im PDF“, Standard ein. Desktop rechts auf Titelhöhe, mobil beide untereinander unter dem Titel.
- PDF: Spalte „Lademitteltausch“ nach „Zustand“. Sie entfällt, wenn alle Preise „k. A.“ haben oder der Schalter aus ist. Die gespeicherten Werte bleiben auch bei ausgeschaltetem Schalter erhalten.
- Textfassung und Zuschläge „je Relation berechnen“: Bezeichnung um „· mit/ohne Lademitteltausch“ ergänzt (nicht bei „k. A.“ oder Schalter aus). Bestehende Bezeichnungen ändern sich daher nicht.
- Editor ab 1001 px: feste Spaltenbreiten, damit alle Auswahltexte lesbar sind.
- Direkt-Relationen: Der PDF-Relationskopf zeigt keine Terminals mehr. vice versa erscheint als ⇄ mit „vice versa“ zwischen „Abgang / Abholung“ und „Ziel / Zustellung“. Neutral, Zuschlagszeilen, Textfassung und „Mögliche Relationen“ bleiben unverändert.

## Upload

Dateien und SHA-256: `_manual/intermodal-lademitteltausch-upload.json`.
Sicherung des vorherigen Serverstands (per Hash bestätigt): `../WeConnect-Sicherungen/20261126-intermodal-lademitteltausch/`.

Rückweg: Dateien aus der Sicherung hochladen. Danach gespeicherte Angaben „Lademitteltausch“ ignoriert der alte Code. Die Preise bleiben erhalten, die Angabe entfällt beim nächsten Speichern.

## Prüfung

Siehe `tests` im Manifest. Nachweise: `_manual/nachweise/intermodal-lademitteltausch-20261126/`.
Nicht geprüft: Ablauf in einer Webinstanz mit Produktivschema und auf dem Produktivsystem.
