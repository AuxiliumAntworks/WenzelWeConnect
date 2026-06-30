# v1282_spot_block_grouped_ltl_requests

## Baustein Frachtkosten SPOT

- Direkte Eingabe im Baustein auf dieselbe Logik wie Schnell-Preisanfrage umgestellt.
- LTL wird nicht mehr als einzelne flache Zeile je Land geführt, sondern als Relation/Länderbereich mit beliebig vielen Lademittel-/Colli-Positionen.
- FTL wird ebenfalls als eigene Relation/Länderbereich geführt.
- Beim Speichern werden LTL-/FTL-Relationen in PDF-/Angebotszeilen geflattet, damit bestehende Ausgabe kompatibel bleibt.
- Bestehende Schnell-Preisanfragen werden im Spot-Baustein sichtbar angezeigt.
- Nur Preisanfragen mit Dispo-Preis sind übernehmbar; offene Preisanfragen werden angezeigt, aber deaktiviert.
- Übernahme aus Preisanfrage benötigt nur noch einen eingetragenen Dispo-Preis, nicht zwingend den exakten Status `answered`.

## Technisch

- Keine Datenbankänderung.
- Build-ID: `v1282_spot_block_grouped_ltl_requests`.
