# v519 – Nummerierung der Angebotsbausteine korrigiert

## Problem

Die Nummerierung stimmte nach v518 nicht zuverlässig, weil intern noch eine alte Nummerierungsfunktion verwendet wurde.
Diese Funktion nummerierte sichtbare Bausteine lückenlos, kannte aber die neue Struktur mit Überbausteinen und Subbausteinen nicht sauber genug.

## Korrektur

Die automatische Nummerierung wurde im Kern ersetzt.

## Neue Logik

Das Angebot wird in Struktur-Units aufgeteilt:

- Hauptbaustein
- optional zugehörige Subbausteine

Beispiele:

```text
1 Logistik-Leistungen
1.1 Destinationen
1.2 Frachtkosten
1.3 Laufzeiten
1.4 Zusatzleistungen

2 Schiene

3 Kontakt
3.1 Unternehmen
3.2 Ansprechpartner
3.3 Auftragskontakt
```

## Wichtig

Deckblatt und Einleitung bleiben ohne sichtbare Nummer.

## Technisch

Neue/ersetzte Logik:

- `offer_structure_child_parent_map()`
- `offer_structure_build_units()`
- `offer_structure_apply_auto()`

Die alte Nummerierungsfunktion `offer_block_renumber_offer_instances_contiguous_visible()` wird für die automatische Angebotsstruktur nicht mehr verwendet.

## Ergebnis

- Hauptbausteine erhalten Hauptnummern
- Subbausteine erhalten automatisch `x.1`, `x.2`, `x.3`
- Überbausteine und Subbausteine bleiben zusammen
- Sortierung und Nummerierung werden gemeinsam berechnet
