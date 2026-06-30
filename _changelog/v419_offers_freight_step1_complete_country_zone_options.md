# v419 – Frachtkosten Schritt 1: Länder/Zonenmodelle vollständig abrufbar

## Problem
Auf `/admin/offers/freight/` wurden in Schritt 1 Länder und Zonenmodelle ausschließlich aus aktiven Tarifsets abgeleitet. Dadurch fehlten Länder/Zonenmodelle, wenn noch keine passende aktive Matrix oder kein passendes Lademittel/Gewicht zugeordnet war.

## Änderung
- Länderauswahl kommt nun primär aus `freight_countries` und wird durch Länder aus aktiven Tarifsets ergänzt.
- Zonenmodell-Auswahl kommt nun primär aus `freight_zone_models` des gewählten Landes und wird durch Modelle aus aktiven Tarifsets ergänzt.
- Die Matrix-/Gewichtsauswahl bleibt weiterhin auf tatsächlich vorhandene aktive Tarifsets eingeschränkt.
- Bestehende gespeicherte Matrixauswahl im Baustein bleibt erhalten, sofern kein manueller Filter gesetzt wurde.

## Ergebnis
Schritt 1 zeigt alle gepflegten aktiven Länder und Zonenmodelle an. Nur die finale Matrixauswahl zeigt bewusst nur vorhandene aktive Stammmatrizen zur gewählten Kombination.
