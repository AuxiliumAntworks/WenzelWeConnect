# v534 – Angebotsdetailseite: Baustein-Umreihung repariert

## Problem

Die Umreihung auf der Angebotsdetailseite funktionierte nicht.

Im HTML war sichtbar, dass es nicht die Wartungsseite `Angebotsstruktur` betrifft, sondern die Bausteinliste im Angebot:

```text
/admin/offers/move-block?offer_id=7&id=...&direction=up
```

## Ursache

Die bisherige Funktion `offer_structure_move_block()` verschob nur Bausteine innerhalb derselben `structure_area`.

Bei Überbausteinen wie:

- Kontakt
- Logistik-Leistungen

musste aber die komplette sichtbare Unit verschoben werden:

```text
Kontakt
  Unternehmen
  Ansprechpartner
  Auftragskontakt
```

bzw.

```text
Logistik-Leistungen
  Destinationen
  Frachtkosten
  Laufzeiten
```

Außerdem sortierte die Struktur-Engine beim Neuladen wieder nach Modulgewicht und neutralisierte damit die sichtbare Umreihung.

## Lösung

`offer_structure_move_block()` wurde neu aufgebaut:

1. sichtbare Struktur-Units laden
2. Unit des geklickten Bausteins ermitteln
3. komplette Unit nach oben/unten tauschen
4. `structure_manual_order`, `document_sort_order` und `sort_order` für alle Zeilen neu setzen
5. Struktur/Nummerierung neu berechnen

## Wirkung

- Kontakt wird mit Unterbausteinen gemeinsam verschoben
- Logistik wird mit Unterbausteinen gemeinsam verschoben
- Child-Klicks verschieben die zugehörige komplette Unit
- Deckblatt/Einleitung bleiben gesperrt und werden nicht mit normalen Modulen vertauscht
