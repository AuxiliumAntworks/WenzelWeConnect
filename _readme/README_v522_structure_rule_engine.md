# v522 – Vollständige strukturregelbasierte Engine

## Ziel

Die Angebotsstruktur wird nicht mehr über manuell gespeicherte Child-IDs gesteuert.

Die neue Engine berechnet automatisch:

- Bereich
- Parent/Child-Zuordnung
- Sortierung
- Nummerierung
- PDF-Gruppierung
- Prüfung
- Umreihung innerhalb eines Bereichs

## Neue Strukturspalten

```sql
offer_block_instances.structure_area
offer_block_instances.structure_parent_id
offer_block_instances.structure_manual_order
```

## Bereiche

Beispiele:

- `front`
- `road_container`
- `road_destination`
- `road_freight`
- `road_transit`
- `road_additional`
- `rail`
- `sea`
- `air`
- `contact_container`
- `contact_company`
- `contact_persons`
- `contact_booking`
- `terms`

## SPOT-Fracht

Frachtkosten Spot wird automatisch als `road_freight` erkannt und dem Logistikbaustein zugeordnet.

Erkennung über:

- Editor-Typ `freight_spot`
- Code `freight.spot`
- Gruppe `freight_spot`
- Text-/Namensmerkmale „Spot“

## Nummerierung

Beispiel:

```text
1 Logistik-Leistungen
1.1 Destinationen
1.2 Frachtkosten
1.3 Laufzeiten
1.4 Zusatzleistungen

2 Kontakt
2.1 Unternehmen
2.2 Ansprechpartner
2.3 Auftragskontakt
```

Deckblatt und Einleitung bleiben ohne sichtbare Nummer.

## Umreihung

Die Pfeile ↑/↓ ändern `structure_manual_order`.

Verschoben wird nur innerhalb desselben Bereichs.

Beispiel:

- Frachtkosten Spot kann nur innerhalb `road_freight` verschoben werden.
- Kontaktpersonen bleiben im Kontaktbereich.
- Logistik-Unterbausteine bleiben unter Logistik.

## Legacy

Felder wie `logistics_child_ids` und `contact_child_ids` bleiben aus Kompatibilitätsgründen erhalten, sind aber nicht mehr führend für die Struktur.
