# v532 – Angebotsstruktur: Umreihung endgültig stabilisiert

## Problem

Die Pfeile auf der Seite **Angebotsstruktur** haben keine sichtbare Sortieränderung erzeugt.

## Ursache

Die bisherige Funktion hat nur zwei vorhandene `sort_order`-Werte getauscht.
Wenn diese Werte bereits gleich, beschädigt oder durch vorherige Versionen ungünstig normalisiert waren, blieb die sichtbare Reihenfolge unverändert.

## Lösung

Die Umreihung arbeitet jetzt anders:

1. komplette Liste derselben Ebene laden
2. angeklickte ID in der Liste nach oben/unten verschieben
3. alle Sortierwerte dieser Ebene sauber neu vergeben
4. Cache neu laden
5. Seite neu öffnen

## Betroffene Funktion

```php
offer_structure_rule_move()
```

## Zusätzlich

`offer_structure_rules_normalize_order()` wurde robuster gemacht.
Beim normalen Speichern werden alle vorhandenen Parent-Ebenen normalisiert, nicht nur fixe Standard-Parents.
