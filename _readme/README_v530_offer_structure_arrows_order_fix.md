# v530 – Angebotsstruktur: Pfeile und Reihenfolge stabilisiert

## Problem

Die Pfeile auf der Seite **Angebotsstruktur** funktionierten nicht zuverlässig.
Außerdem sprang die Reihenfolge wieder zurück.

## Ursache

Die Runtime-Seeding-Funktion `offer_structure_rules_schema_ensure()` hat bestehende Werte bei jedem Aufruf wieder mit Default-Werten überschrieben.

Dadurch wurden Änderungen durch Pfeile oder manuelle Sortierwerte direkt wieder neutralisiert.

## Lösung

- Default-Regeln werden nur noch eingefügt, wenn sie fehlen.
- Bestehende Werte werden nicht mehr automatisch überschrieben.
- Pfeile verschieben anhand der aktuellen Reihenfolge innerhalb derselben Ebene.
- Danach werden Sortierwerte normalisiert.
- Button **Standardreihenfolge wiederherstellen** ergänzt.

## Wartung

Seite:

```text
/admin/settings/offer-structure
```

Dort können Reihenfolge und Parent/Überbaustein dauerhaft gepflegt werden.
