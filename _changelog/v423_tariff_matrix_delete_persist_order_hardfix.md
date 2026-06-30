# v423 – Tarifmatrix: Zonen löschen dauerhaft + Reihenfolge stabil

- `/admin/settings/tariff-matrix` löscht Zonen jetzt dauerhaft aus der aktiven Quelle.
- Bei Matrixen mit `zone_model_id` wird nach dem Löschen nicht mehr auf Länder-Zonen zurückgefallen.
- Dadurch erscheinen gelöschte Zonen nach Speichern/Reload nicht wieder.
- Anzeige und Sortierung der Zonen erfolgen stabil numerisch nach Zonennummer.
- `sort_order` wird in Quelle und Matrix nach dem Löschen normalisiert.
