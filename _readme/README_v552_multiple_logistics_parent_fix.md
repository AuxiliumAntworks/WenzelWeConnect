# v552 – Mehrere Logistik-Bausteine: Unterbaustein-Zuordnung korrigiert

## Problem

Wenn ein Angebot zwei Logistik-Überbausteine enthält, wurden die Unterbausteine in der Darstellung alle im ersten Logistik-Baustein angezeigt.

Beispiel:

```text
Logistik 1
  Destinationen
  Frachtkosten
  Laufzeiten
  Destinationen von Logistik 2
  Frachtkosten von Logistik 2

Logistik 2
  leer
```

## Ursache

`offer_structure_units()` gruppierte Child-Bausteine bisher nur nach Parent-Area:

```text
road_freight -> logistics_container
```

Bei mehreren Logistik-Überbausteinen ist das zu grob. Dadurch landeten alle Children der Area `logistics_container` beim ersten passenden Parent.

## Lösung

Die Gruppierung wurde auf konkrete Parent-ID umgestellt:

1. `structure_parent_id` wird bevorzugt respektiert.
2. Nur nicht explizit zugeordnete Children werden anhand der sichtbaren Position zugeordnet.
3. Bei mehreren Logistik-Überbausteinen gehört ein Child zum letzten passenden Parent davor.
4. Wenn kein Parent davor liegt, wird der erste passende Parent danach verwendet.
5. Children ohne sichtbaren Parent bleiben als eigene Unit sichtbar, statt falsch unter dem ersten Parent zu verschwinden.

## Wirkung

Mehrere Logistik-Blöcke funktionieren jetzt sauber:

```text
Logistik 1
  Destinationen 1
  Frachtkosten 1

Logistik 2
  Destinationen 2
  Frachtkosten 2
```

Die vorhandene gespeicherte Zuordnung bleibt maßgeblich.
