# Offline-Mautnetzprüfung

Teilabdeckung, keine vollständige Mautberechnung. Fachliche Regeln, Quellen, Upload und Grenzen: `../../_manual/maut-strassenabschnitte.md`.

In einer isolierten Arbeitskopie mit Python 3.9+ und `osmium==4.3.2`:

```sh
python3 -m venv /private/tmp/weconnect-network-venv
/private/tmp/weconnect-network-venv/bin/pip install -r tools/toll-network/requirements.txt
python3 tools/toll-network/fetch-sources.py --output /private/tmp/new-toll-sources --include-osm
/private/tmp/weconnect-network-venv/bin/python tools/toll-network/build-road-index.py \
  --osm /private/tmp/new-toll-sources/belgium.osm.pbf \
  --osm /private/tmp/new-toll-sources/netherlands.osm.pbf \
  --rules tools/toll-network/reviewed-rules.json \
  --output /private/tmp/new-toll-road-bundle
```

Vor Verwendung Quellen, Datengültigkeit, Änderungen der amtlichen Straßenlisten, OSM-Zeitstempel und Regeln fachlich prüfen. Der Abruf aktualisiert keine produktiven Daten. Die festgehaltene Fassung ist kein automatisch fortgeschriebener Gesetzesstand. Ein Builderlauf ersetzt keine Prüfung neuer Straßenabschnitte. Originalbelege und Hashes aufbewahren. Keine Kundenrouten oder Adressen an Geodienste übermitteln.

Das neue Bundle erst nach Tests vollständig nach `data/toll-network/roads/` einer isolierten Arbeitskopie übernehmen. Laufzeit benötigt nur PHP und die bestehenden Landesgrenzen. Alle veröffentlichten Geometriedateien stehen unter ODbL; Quellen/Attribution im Manifest erhalten. Geografische Routendaten bleiben lokal und gehören nicht ins Bundle.

```sh
php tests/toll_network_test.php
/private/tmp/weconnect-network-venv/bin/python tests/toll_network_builder_test.py
php tools/toll-network/analyse-route.php /private/local-route.json 2026-10-29 data/route-areas/boundaries
```

Die CLI erwartet genau ein OSRM-Routeobjekt mit vollständiger GeoJSON-LineString-Geometrie und `legs[0].annotation.distance`, nicht die äußere `routes`-Antwort. Sie liest lokal und schreibt ausschließlich JSON auf stdout. `tolled_network_m` ist die Länge zugeordneter Mautnetzabschnitte, keine Fahrzeug-/Preisberechnung. `unresolved_m` bleibt ungeklärt; daraus darf weder Mautfreiheit noch ein vollständiger Preis abgeleitet werden. `sections` enthält die zusammenhängenden Abschnitte in Routenreihenfolge einschließlich Meterpositionen; die Webtabelle fasst gleiche Straßen je Gebiet zusammen.


## Ergänzende Nulltarif-Zuordnung

`fetch-registries.py --output /private/tmp/new-official-road-registers` lädt feste öffentliche WFS-Quellen vollständig mit begrenzter Paginierung: AWV-Regionalstraßen, kommunale Antwerpener Straßen und NWB für Amsterdam. Keine Routenkoordinaten werden übertragen. Rechtlichen Geltungsbereich und Datumsstände vor Verwendung erneut prüfen. Der Downloader wurde mit isolierten HTTP-Fixtures geprüft; die hier verwendeten amtlichen Dateien wurden zusätzlich direkt abgerufen und anhand ihrer IDs/Anzahl/Hashes abgeglichen.

AWV zwingend in **EPSG:31370** abrufen. Der WGS84-GeoJSON-Export rundet auf drei Dezimalstellen und ist für einen Straßenabgleich ungeeignet. Ein solcher Export wird vom Builder zurückgewiesen. Wegenregister und NWB werden in WGS84 eingelesen und lokal metrisch projiziert. Kommunale Straßen benötigen übereinstimmenden Namen, Straßenklasse, Verwaltungszuordnung, vollständige geometrische Abdeckung innerhalb 5 m und mehr als 25 m Abstand zum im jeweiligen Register ausgeschlossenen Haupt-/Regionalnetz. Die 5 m sind kein freier Fangradius für eine beliebige benachbarte Straße. OSM-Referenzen auf A-/N-Straßen verhindern kommunale Nulltarif-Zuordnung. Separat ist nur N148 mit zusätzlicher amtlicher AWV-Geometrie und der abschließenden flämischen Straßenliste freigegeben.

Nach Quellenprüfung:

```sh
/private/tmp/weconnect-network-venv/bin/python tools/toll-network/build-road-index.py \
  --osm /private/tmp/new-toll-sources/belgium.osm.pbf \
  --osm /private/tmp/new-toll-sources/netherlands.osm.pbf \
  --rules tools/toll-network/reviewed-rules.json \
  --registries /private/tmp/new-official-road-registers \
  --output /private/tmp/new-toll-road-bundle
/private/tmp/weconnect-network-venv/bin/python tests/toll_zero_rate_registry_test.py
python3 tests/toll_registry_download_test.py
```

`zero_rate_network_m` ist eine eigene Kategorie. Sie darf weder zu gebührenpflichtigen Kilometern addiert noch aus unbekannten Kilometern abgeleitet werden. Ein Nulltarif eines Straßenabschnitts ist keine allgemeine Befreiung von OBU-/Registrierungs- oder sonstigen Pflichten. Bereiche mit unklarer Zuordnung, Geometrieänderungen, Rampengrenzen oder unpassender Datengültigkeit bleiben ungeklärt. Das Bundle enthält ausschließlich öffentliche Straßeninformationen, keine Kundengeometrien.

## Amtliche A10-Rampen ergänzen

Nach dem bisherigen vollständigen OSM-/Nulltarif-Build, ausschließlich lokal:

```sh
python3 tools/toll-network/fetch-ndw-2026.py --output /private/tmp/new-ndw-2026
```

Die sechs heruntergeladenen NDW-Dateien gemeinsam mit dem bereits geprüften `nwb-amsterdam-complete.json` in einem isolierten Quellenverzeichnis bereitstellen. Der historische Netzstand gilt ab 01.07.2026. Die Septemberdatei mit Gültigkeit 2027 ist hierfür ungeeignet. `reviewed-ndw-2026.json` enthält die geprüften SHA-256-Werte; abweichende Downloads nicht durch bloßes Neuberechnen der Prüfsummen freigeben, sondern zeitliche und fachliche Änderungen erneut prüfen.

```sh
/private/tmp/weconnect-network-venv/bin/python tools/toll-network/enrich-ndw.py \
  --source /private/tmp/new-toll-road-bundle \
  --registries /private/tmp/reviewed-ndw-and-nwb \
  --review tools/toll-network/reviewed-ndw-2026.json \
  --output /private/tmp/new-enriched-road-bundle
/private/tmp/weconnect-network-venv/bin/python tests/toll_ndw_registry_test.py
python3 tests/toll_ndw_download_test.py
```

Nur positive, unabhängig bestätigte A10-Rampen in Amsterdam werden ergänzt. Änderungen/Statusmeldungen Juni–Oktober sperren betroffene IDs; amtliche Klasse, Referenz, Verwaltung und beidseitige Registergeometrie sind erforderlich. Unbekannte Straßen bleiben unbekannt. Eingabebundle bleibt unverändert; Ausgabeverzeichnis muss neu sein. Keine Kundenroute wird eingelesen oder gesendet. Geänderte PHP-Klasse und vollständiges zusammengehöriges Straßenbundle prüfen, bevor der Nutzer sie hochlädt.
