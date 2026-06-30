# v553 – Darstellung bei zwei Logistik-Bausteinen korrigiert

## Problem

Bei zwei Logistik-Überbausteinen wurden die Unterbausteine in der Darstellung falsch gesammelt.

Beispiel aus der Admin-Ansicht:

```text
1 Logistik-Leistungen Österreich
  1.1.1 Destinationen Österreich
  1.1.2 Destinationen Deutschland/München
  1.2.1 Frachtkosten Österreich
  1.2.2 Frachtkosten Deutschland/München
  1.3.1 Laufzeiten Österreich
  1.3.2 Laufzeiten Deutschland

2 Logistik-Leistungen Deutschland
  leer
```

## Ursache

`offer_logistics_group_sections()` hat alle `road_*`-Children global eingesammelt und nicht auf den konkreten Logistik-Parent eingeschränkt.

Dadurch bekam der erste Logistik-Überbaustein alle Destinationen, Frachtkosten und Laufzeiten.

## Lösung

`offer_logistics_group_sections()` verwendet jetzt zuerst die konkrete sichtbare Struktur-Unit aus:

```php
offer_structure_units()
```

Nur Children der konkreten Parent-ID werden in die Sections aufgenommen.

## Zielbild

```text
Deckblatt
Einleitung

1 Logistik-Leistungen Österreich
  1.1 Destinationen Österreich
  1.2 Frachtkosten Österreich
  1.3 Laufzeiten Österreich

2 Logistik-Leistungen Deutschland
  2.1 Destinationen Deutschland/München
  2.2 Frachtkosten Deutschland/München
  2.3 Laufzeiten Deutschland
```

## Fallback

- Wenn keine Unit gefunden wird, werden Legacy-IDs aus `logistics_child_ids` verwendet.
- Bei mehreren Logistik-Parents wird kein globaler Fallback mehr ausgeführt, damit Children nicht erneut in den ersten Parent gezogen werden.
