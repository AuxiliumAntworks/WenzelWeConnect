# v1438 – Bausteinbearbeitung: Schließen zuerst und vollständig farbcodierte Aktionen

## Änderung

Die Aktionsleiste der Bausteinbearbeitung wurde hinsichtlich Reihenfolge, Benennung und Farbsemantik überarbeitet.

## Reihenfolge

1. **Schließen**
2. **Baustein speichern**
3. **Speichern und zur Übersicht**
4. **Speichern und weiter**
5. **Fertig, Speichern und weiter**

Die bisherige Bezeichnung **„Ohne Speichern zurück“** wurde vollständig durch **„Schließen“** ersetzt.

## Farbsemantik

- **Rot:** Schließen ohne Speichern
- **Blau:** aktuellen Baustein speichern
- **Orange:** speichern und zur Angebotsübersicht wechseln
- **Dunkelblau:** speichern und nächsten Baustein öffnen
- **Wenzel-Grün:** Baustein als fertig abschließen, speichern und weiter

Jede Hauptaktion besitzt nun eine eigene vollflächige Farbe einschließlich Hover- und Fokuszustand.

## UX

- **Schließen** steht auch in der oberen Werkzeugleiste an erster Stelle.
- Die untere Aktionsleiste enthält alle fünf Aktionen in einer gemeinsamen Button-Gruppe.
- Responsive Darstellung: fünf Spalten auf großen Bildschirmen, drei beziehungsweise zwei Spalten auf kleineren Ansichten und eine Spalte mobil.
- Die bestehende Speicher- und Weiterleitungslogik bleibt unverändert.

## Technik

- keine Datenbankmigration erforderlich
- Build-ID: `v1438_block_edit_colored_actions`
