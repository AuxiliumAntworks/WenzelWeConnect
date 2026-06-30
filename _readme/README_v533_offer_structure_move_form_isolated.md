# v533 – Angebotsstruktur: Pfeilaktionen vom Speicherformular getrennt

## Problem

Die Umreihung mit den Pfeilen funktionierte weiterhin nicht sichtbar.

## Ursache

Die Pfeil-Buttons lagen im großen Bearbeitungsformular der Angebotsstruktur. Dadurch wurden beim Klick auch alle Tabellenfelder mitgesendet. Je nach Browser/Formularauswertung konnte die Move-Aktion indirekt durch die normalen Speicherwerte neutralisiert werden.

## Lösung

Die Move-Aktion ist jetzt vollständig vom Bearbeitungsformular getrennt:

- eigenes verstecktes Formular `offer-structure-move-form`
- Pfeilbuttons sind `type="button"`
- Klick ruft `wOfferStructureMove(id:direction)` auf
- nur `move_rule` wird gesendet
- kein Mitsenden der restlichen Strukturfelder

## Wirkung

Pfeile führen ausschließlich die Umreihung aus.
Das normale Speichern bleibt separat.
