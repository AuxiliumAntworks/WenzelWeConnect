# v531 – Angebotsstruktur: Pfeiltasten repariert

## Problem

Die Umreihung mit den Pfeilen auf der Seite **Angebotsstruktur** funktionierte nicht zuverlässig.

## Ursache

Die Pfeile waren als GET-Links umgesetzt. Zusätzlich lag die Tabellenbearbeitung in einem großen Formular. Je nach Browser/HTML-Struktur wurden die Klicks dadurch nicht sauber als Strukturaktion verarbeitet.

## Lösung

Die Pfeile sind jetzt echte Submit-Buttons innerhalb des bestehenden Formulars:

```text
name="move_rule"
value="{id}:up"
value="{id}:down"
```

Die POST-Verarbeitung erkennt `move_rule` vor dem normalen Speichern und führt ausschließlich die Umreihung aus.

## Technisch

Neue zentrale Funktion:

```php
offer_structure_rule_move()
```

Diese Funktion:

- lädt alle Regeln derselben Ebene
- sucht die aktuelle Zeile
- tauscht den Sortierwert mit der Nachbarzeile
- aktualisiert die Strukturregeln
- lädt die Seite neu

## Zusätzlich

Die GET-Move-Logik wurde entfernt.
