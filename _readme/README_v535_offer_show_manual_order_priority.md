# v535 – Angebotsdetailseite: manuelle Reihenfolge hat Vorrang

## Problem

Die Pfeile auf der Angebotsdetailseite änderten die gespeicherte Reihenfolge, aber die Anzeige blieb gleich.

## Ursache

`offer_structure_sort_blocks()` sortierte zuerst nach `structure_area` bzw. globalem Modulgewicht.

Dadurch wurden Werte aus:

```sql
offer_block_instances.structure_manual_order
```

überstimmt.

## Lösung

Die Sortierung wurde geändert:

1. Deckblatt/Einleitung bleiben vorne
2. danach zählt `structure_manual_order`
3. erst danach globale Struktur-/Modulreihenfolge
4. dann Fallbacks wie `document_sort_order`, `sort_order`, `id`

## Wirkung

Pfeile auf der Angebotsdetailseite wirken jetzt sichtbar.
Überbausteine bleiben mit ihren Subbausteinen als Unit erhalten.
