# v554 – Frachtkosten Spot nicht doppelt im PDF ausgeben

## Problem

Wenn der Baustein **Frachtkosten Spot** verwendet wurde, erschien er im PDF doppelt:

```text
1.2 Frachtkosten
...
4 Frachtkosten Spot
Anzahl Lademittel / Größe Beschreibung Preis
...
```

Der Spot-Baustein war bereits unter dem Logistikblock `1.2` korrekt enthalten, wurde danach aber nochmals als eigener Hauptpunkt ausgegeben.

## Ursache

Die PDF-Hauptschleife hat alle Bausteine sequenziell ausgegeben. Child-Bausteine, die bereits innerhalb eines Überbausteins gerendert wurden, wurden nicht zuverlässig übersprungen.

## Lösung

Neue Funktion:

```php
offer_grouped_child_ids_for_pdf()
```

Diese sammelt alle Child-Bausteine, die bereits in einem Überbaustein ausgegeben werden:

- Logistik-Children
- Kontakt-Children

Die PDF-Hauptschleife überspringt diese Child-IDs anschließend.

## Ergebnis

Frachtkosten Spot wird nur noch dort ausgegeben, wo er fachlich hingehört:

```text
1 Logistik-Leistungen
1.2 Frachtkosten
```

Kein zusätzlicher Hauptpunkt `4 Frachtkosten Spot` mehr.
