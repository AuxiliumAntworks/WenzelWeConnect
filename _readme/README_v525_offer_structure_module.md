# v525 – Wartungsmodul Angebotsstruktur

## Neue Seite

`/admin/settings/offer-structure`

Menü:

`Einstellungen → Grundeinstellungen → Angebotsstruktur`

## Zweck

Die Reihenfolge der Angebotsbausteine ist jetzt wartbar.

Definierbar sind:

- Bereich / Struktur-Key
- Bezeichnung
- Parent / Überbaustein
- Reihenfolge
- Nummerierung aktiv
- ist Überbaustein
- aktiv

## Hauptmodule laut Vorgabe

- Deckblatt / Einleitung
- Logistik-Bausteine
- Zuschläge & Mehrkosten
- Kontakt

## Neue Tabelle

`offer_structure_rules`

## Engine

Die Struktur-Engine liest die Regeln aus der Datenbank.
Wenn die Tabelle fehlt, werden Default-Regeln verwendet und automatisch angelegt.

## Wichtig

Die Zuordnung der Bausteine zu Bereichen erfolgt weiterhin über Struktur-Erkennung.
Die Reihenfolge und Parent/Child-Logik kommt aus `offer_structure_rules`.
