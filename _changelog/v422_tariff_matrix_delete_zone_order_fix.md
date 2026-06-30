# v422 – Tarifmatrix: Zonen löschen und Reihenfolge korrigiert

## Bereich
- `/admin/settings/tariff-matrix`

## Änderungen
- Löschfunktion für Zonen korrigiert.
- Beim Löschen wird jetzt auch die zugrunde liegende Zonenmodell-Zone entfernt, damit sie beim nächsten Öffnen nicht erneut synchronisiert wird.
- Fallback für alte Länder-Zonen-Tabellen ergänzt.
- Zugehörige PLZ-Bereiche und Preise werden sauber entfernt.
- Bestehende Angebotszeilen behalten Bestand und verlieren nur die Zonenzuordnung.
- Reihenfolge der Zonen wird stabil nach Zonennummer sortiert.
- `sort_order` der verbleibenden Matrix-Zonen wird nach dem Löschen neu normalisiert.

## Ursache
Die bisherige Löschung entfernte primär die Zone aus `freight_tariff_zones`. Durch die automatische Synchronisation aus Zonenmodell-/Länder-Zonen konnte die Zone danach wieder erscheinen. Zusätzlich war die Anzeige teilweise von inkonsistenten `sort_order`-Werten abhängig.
