# v407 – Frachtkosten: Zeile löschen in Schritt 3 korrekt auf kundenspezifische Matrix angewendet

## Geändert
- In Schritt 3 **„Kundenspezifische Matrix bearbeiten“** wird die Matrixzeilenliste nun aus den tatsächlich vorhandenen Angebots-Frachtzeilen aufgebaut.
- Die Funktion **„Zeile löschen“** entfernt dadurch die Zeile nicht nur aus den Angebotsdaten, sondern blendet sie nach dem Löschen auch korrekt aus der Bearbeitungsmaske aus.

## Technischer Hinweis
- Die Stammmatrix-Zeilen bleiben für Vorschau/Übernahme unverändert.
- Die Schritt-3-Bearbeitung nutzt nun `$customerRows` aus `offer_freight_tariff_lines` statt der vollständigen Stammdaten-Zeilenliste.
