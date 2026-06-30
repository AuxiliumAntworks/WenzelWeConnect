# v527 – Struktur-Core stabilisiert

## Problem

Auf der Angebotsseite erschienen Debug-/Diagnosemeldungen:

```text
Call to undefined function offer_structure_is_superblock_area()
Call to undefined function offer_structure_admin_number_map_for_superblock()
```

## Ursache

Die Struktur-Engine wurde über mehrere Versionen erweitert, aber zentrale Helper standen nicht zuverlässig vor ihrer Nutzung.

## Lösung

Alle kritischen Struktur-Core-Funktionen wurden in einen einzigen früh geladenen Block zusammengeführt:

- `offer_structure_default_rules()`
- `offer_structure_rules_schema_ensure()`
- `offer_structure_rules()`
- `offer_structure_rule()`
- `offer_structure_superblock_definitions()`
- `offer_structure_is_superblock_area()`
- `offer_structure_superblock_area_for_child()`
- `offer_structure_admin_number_map_for_superblock()`

## Wirkung

Die Angebotsdetailseite kann Struktur, Superblocks und Admin-Nummern berechnen, ohne Fatal Errors auszugeben.
