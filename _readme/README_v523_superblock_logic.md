# v523 – Grundlegende Überbausteinlogik

## Ziel

Überbausteine sind jetzt ein allgemeines Strukturprinzip, nicht mehr Sonderlogik nur für Logistik.

## Überbausteine

Aktuell definiert:

- `road_container` → Logistik Straße
- `contact_container` → Kontakt
- `rail_container` → Logistik Schiene
- `sea_container` → Logistik Seefracht
- `air_container` → Logistik Luftfracht

## Child-Bereiche

### Logistik Straße

- `road_destination`
- `road_freight`
- `road_transit`
- `road_additional`

### Kontakt

- `contact_company`
- `contact_persons`
- `contact_booking`

## Wirkung

Ein Überbaustein:

- bekommt eine Hauptnummer
- sammelt seine Child-Bausteine automatisch
- gibt Children als x.1, x.2, x.3 aus
- wird mit Children als Struktur-Unit behandelt
- kann später für Schiene, Seefracht und Luftfracht erweitert werden

## Wichtig

Die Zuordnung erfolgt über Strukturregeln:

```php
offer_structure_superblock_definitions()
offer_structure_parent_area_for_child()
offer_structure_units()
```

Nicht mehr über manuelle Child-IDs.
