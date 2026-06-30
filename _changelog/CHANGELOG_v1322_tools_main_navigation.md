# v1322 – Hauptmenü Tools

## Navigation

- Neuer Hauptmenüpunkt **Tools** im Desktop- und Mobilmenü.
- Unterpunkte:
  - **Treibstofftabelle**
  - **Währungs-Wechselkurse**
  - **Entfernungsberechnung**
- Die Entfernungsberechnung wurde aus dem Kunden-Dropdown in den neuen Tools-Bereich verschoben.
- Aktive Navigation wird für alle Tool-Seiten korrekt markiert.

## Neue Tool-Seiten

- `/admin/tools/fuel-table` zeigt die bestehende BMWET-Treibstofftabelle als eigenständige Seite.
- `/admin/tools/exchange-rates` zeigt alle verfügbaren EZB-Referenzkurse.
- Integrierter Währungsrechner für die Umrechnung zwischen den verfügbaren Währungen.
- Bestehende Cache- und Fallback-Logik wird zentral weiterverwendet.
- Manuelle Aktualisierung bleibt Superadmins vorbehalten.

## Bestand

- `/admin/tools/route-distance` bleibt unverändert funktionsfähig.
- Dashboard-Anzeigen für Treibstoff und EUR/USD bleiben bestehen.
- Keine Datenbankmigration erforderlich.
