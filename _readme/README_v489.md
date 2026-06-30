# v489 – Angebotsmatrix-Grunddaten sicher speichern

## Problem
Beim Bearbeiten der Grunddaten einer Matrix im Angebot durfte die bestehende kundenspezifische Matrix nicht verändert oder verworfen werden.

## Änderung
Die Aktion **Grunddaten nur im Angebot aktualisieren** speichert ab sofort ausschließlich Angebots-/Baustein-Overrides:

- Matrixname
- Land
- Lademittel-Bezeichnung
- Palettenhöhe
- Gewicht von/bis
- Geltungsbereich
- Beschreibung
- Gültigkeit

## Wichtig
Es erfolgen keine Änderungen an:

- `offer_freight_tariff_lines`
- Preisen
- Preiszeilen
- Zonen
- bestehender Matrixstruktur
- Stammmatrix

Die bestehende Matrix bleibt vollständig erhalten.
