# v1188 Dashboard Treibstoffpreise

- Dashboard unten um Tabelle "Treibstoffpreise aktuell" erweitert.
- Datenquelle: https://www.bmwet.gv.at/Themen/Energie/kosten.html
- Einlesen serverseitig mit Datenbank-Cache, frühestens alle 60 Minuten.
- Bei Fehlern wird der letzte gespeicherte Stand weiter angezeigt.
- Neue Migration: `139_dashboard_fuel_price_cache.sql`.
