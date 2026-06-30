# v517 – Bausteinbearbeitung: Speichern und weiter

## Änderung

In der Angebots-Bausteinbearbeitung gibt es jetzt zwei Speicherbuttons:

- **Baustein speichern**
- **Speichern und weiter**

## Verhalten

### Baustein speichern

Speichert den aktuellen Baustein und bleibt im selben Baustein.

### Speichern und weiter

1. speichert den aktuellen Baustein
2. wendet die automatische Angebotsstruktur/Sortierung an
3. öffnet automatisch den nächsten Baustein in der gültigen Angebotsreihenfolge

Wenn kein nächster Baustein vorhanden ist, wird zur Angebotsübersicht zurückgeleitet.

## Ziel

Weniger Klicks bei der Angebotsbearbeitung.
Der User kann Bausteine sequenziell abarbeiten.

## Neue Funktion

- `offer_structure_next_block_id()`

## Keine Änderung

- keine Datenbankänderung
- keine PDF-Änderung
- keine Änderung an Bausteininhalten
