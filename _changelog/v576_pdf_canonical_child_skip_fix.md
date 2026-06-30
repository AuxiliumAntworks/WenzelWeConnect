# v576 – PDF-Hauptbausteine nicht mehr fälschlich ausblenden

## Problem
In der Angebotsansicht war `Zusatzleistungen` als eigener Hauptpunkt sichtbar, im PDF wurde der Punkt jedoch übersprungen. Das PDF sprang dadurch von `1.3 Laufzeiten` direkt auf `3 Mehrkosten`.

## Ursache
Neben der neuen kanonischen Structure-Unit-Sperrliste existierte im PDF-Hauptloop noch eine alte globale Sperrliste. Diese markierte bei vorhandenem Logistik-Überbaustein pauschal alle `road_*`-Bausteine als bereits gruppiert – auch dann, wenn sie in der Angebotsansicht als eigenständiger Hauptbaustein geführt wurden.

## Fix
Der PDF-Hauptloop überspringt nur noch Bausteine, die tatsächlich von `offer_grouped_child_ids_for_pdf()` als gerenderte Children einer konkreten Structure-Unit geliefert werden.

## Ergebnis
- Angebotsansicht und PDF verwenden dieselbe sichtbare Bausteinliste.
- Standalone-Bausteine wie `Zusatzleistungen` bleiben im PDF erhalten.
- Nummernlücken durch unterdrückte Hauptbausteine werden vermieden.
- Alte globale Skip-Listen für Logistik/Kontakt greifen nicht mehr zusätzlich in die PDF-Ausgabe ein.
