# v524 – Diagnosefehler Angebotsdetailseite behoben

## Problem

Auf der Angebotsdetailseite trat auf:

```text
Call to undefined function offer_structure_admin_number_map_for_superblock()
```

## Ursache

Die Superblock-Admin-Nummernkarte wurde von den Logistik-/Kontakt-Adminmaps aufgerufen, war aber im Paket nicht früh genug bzw. nicht zuverlässig definiert.

## Lösung

Die Funktion wurde direkt in den zentralen Struktur-Helperbereich verschoben/ergänzt:

```php
offer_structure_admin_number_map_for_superblock()
```

## Wirkung

Die Angebotsdetailseite kann die Child-Darstellung für Überbausteine wieder berechnen:

- Logistik
- Kontakt
- spätere Superblocks
