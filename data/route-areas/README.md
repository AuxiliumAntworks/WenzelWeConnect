# Geografische Aufteilung des vorhandenen OSRM-Routenverlaufs

Stand des Pakets: 28.10.2026. 50 Länder einschließlich Großbritannien und Türkei; Belgien wird durch drei amtliche Regionsgeometrien ersetzt. Außerhalb vorhandener Grenzen sowie in unklaren Grenzabschnitten bleibt die Zuordnung unbekannt. Dies ist **kein vollständiges amtliches Mautnetz**.

- Ländergrenzen: © OpenStreetMap-Mitwirkende, Extrakte von [OpenStreetData](https://openstreetdata.org/), [ODbL 1.0](https://opendatacommons.org/licenses/odbl/1-0/). Die heruntergeladenen Dateien tragen HTTP-Änderungsdaten vom 07.05.2023. Abruf am 28.10.2026 beweist keine Aktualisierung der Grenzen. URLs und Quellhashes: `boundaries/manifest.json`.
- Belgische Regionen: [FOD Financiën / AAPD, CadGIS](https://financien.belgium.be/nl/experten-partners/open-patrimoniumdata/datasets/administratieve-eenheden), [CC BY 4.0](https://creativecommons.org/licenses/by/4.0/). Lizenznachweis: [amtliche Metadaten](https://publish.geo.be/geonetwork/srv/api/records/63b98ade-71dc-11eb-8bf5-3448ed25ad7c/formatters/xml). Versionswerte 02-06-26 (Brüssel), 25-08-26 (Flandern/Wallonien). Achsenreihenfolge umgestellt, in Zellen geschnitten, ohne geometrische Vereinfachung. Amtliche Grenzen haben Vorrang vor überlappenden OSM-Länderpolygonen.
- Straßenarten Brüssel: © OpenStreetMap-Mitwirkende, [BBBike-Extrakt Bruessel](https://download.bbbike.org/osm/bbbike/Bruessel/), ODbL 1.0, OSM-Zeitstempel 24.10.2026. Abgeleitete Klassifikation und Geometriehashes: `brussels-road-segments/manifest.json`.

Die abgeleiteten OSM-Geodaten werden unter ODbL 1.0 bereitgestellt, die belgischen Ausgangsdaten unter CC BY 4.0. Attributionen beibehalten; die lizenzierte Geodatenbasis und Ableitungsskripte bei Weitergabe zugänglich halten. Keine Lizenzbehauptung für fremde ergänzte Daten.

Länderliste: AL AD AM AT AZ BY BE BA BG HR CY CZ DK EE FI FR GE DE GR HU IS IE IT XK LV LI LT LU MT MD MC ME NL MK NO PL PT RO RU SM RS SK SI ES SE CH TR UA GB VA.

Alle JSON-Dateien unverändert und gemeinsam mit ihren Manifesten ausliefern. Die vorbereiteten Dateien sind außerhalb `public/` angeordnet. PHP benötigt Leserechte, keine Schreibrechte auf die Geodaten. Vorbereitung: `tools/route-areas/README.md`.
