# v1163 – Intermodal-Karte Leaflet/OSM, Nominatim-Suche, OSRM-Straßenroute

## Neu
- Kartenvorschau bleibt sichtbar und zeigt Leaflet/OpenStreetMap auch bei unvollständigen Koordinaten.
- Straßenabschnitte werden über OSRM als echte Straßenroute berechnet und gezeichnet.
- Distanz und Fahrzeit werden je Straßenabschnitt in der Vorschau angezeigt.
- Schienenabschnitt wird bewusst dunkel/gestrichelt als Verbindung zwischen den Umschlagplätzen dargestellt.
- Kontrollierte Nominatim-Suche über Backend-Proxy mit Cache für Ladestelle/Abladeort.
- Bahnhof-/Terminalsuche in den Intermodal-Umschlagplätzen.
- Fallback auf schematische SVG-Karte, wenn Leaflet/CDN nicht geladen werden kann.

## Wichtig
- Öffentliche Nominatim-Server werden nicht für clientseitiges Live-Autocomplete verwendet, sondern nur für aktive Suchabfragen mit Backend-Proxy und Cache.
- OSRM-Standardbasis ist `https://router.project-osrm.org`; kann später über Einstellung `intermodal_osrm_base_url` auf eigenen OSRM-Dienst umgestellt werden.
- Tile-URL kann später über Einstellung `intermodal_tile_url` geändert werden.
