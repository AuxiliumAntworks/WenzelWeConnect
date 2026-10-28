# Geodaten für das vorhandene Streckenwerkzeug vorbereiten

Diese lokalen CLI-Werkzeuge erstellen ausschließlich Grenz- und Straßenklassendaten. Kein Router, kein Routinggraph und kein zusätzlicher laufender Dienst. PHP benötigt später nur die vorbereiteten JSON-Dateien unter `data/route-areas/`.

## Reproduzierbarer Ablauf

In einer isolierten Arbeitskopie Python 3.9 oder neuer und eine virtuelle Umgebung verwenden. Getestet: Python 3.9, die Versionen in `requirements.txt`. Keine Installation auf dem Webserver erforderlich.

```sh
python3 -m venv .route-areas-venv
.route-areas-venv/bin/pip install -r tools/route-areas/requirements.txt
.route-areas-venv/bin/python tools/route-areas/download-countries.py --output sources/countries
curl --fail --proto '=https' --max-time 120 --max-filesize 16777216 --output sources/belgium-regions.json 'https://ccff02.minfin.fgov.be/geoservices/arcgis/services/WMS/Cadastral_LayersWFS/MapServer/WFSServer?service=WFS&version=2.0.0&request=GetFeature&typeNames=CL:Region&count=10&outputFormat=GEOJSON&srsName=urn:ogc:def:crs:EPSG:6.9:4326'
curl --fail --proto '=https' --max-time 600 --max-filesize 268435456 --output sources/Bruessel.osm.pbf 'https://download.bbbike.org/osm/bbbike/Bruessel/Bruessel.osm.pbf'
.route-areas-venv/bin/python tools/route-areas/build-areas.py --countries sources/countries --belgium sources/belgium-regions.json --output prepared/boundaries
.route-areas-venv/bin/python tools/route-areas/build-brussels-roads.py --input sources/Bruessel.osm.pbf --output prepared/brussels-road-segments
```

Die Builder verlangen neue Zielverzeichnisse. Länderabruf unterstützt Wiederaufnahme über verifizierte Hashes. Fehlgeschlagene Downloads machen den Lauf unvollständig; keine automatische Aktivierung. Quellen ändern sich: derselbe Abrufbefehl garantiert keinen identischen historischen Datenstand. Die Manifeste dokumentieren die tatsächlich verwendeten Hashes, Quellstände und Herkunft. Für eine bitgenaue Wiederherstellung Originalquellen und Manifeste archivieren.

Der belgische WFS liefert hier EPSG:4326 in Achsenreihenfolge **Breite, Länge**. Der Builder prüft Deklaration, drei Regionsschlüssel, Polygonvalidität und Belgien-Bounds und konvertiert nach Länge/Breite. Ein geänderter Quellvertrag muss geprüft werden. Polygone werden in Rasterzellen geschnitten, nicht vereinfacht; Löcher bleiben erhalten.

Brüssel: OSM `motorway`/`motorway_link` werden Autobahnen, übrige explizit zugelassene Straßenklassen Stadtstraßen zugeordnet. Das ist eine geografische Straßenart, **kein Nachweis der amtlichen Mautpflicht**. Feld-/Waldwege, unbekannte Klassen und mehrdeutige Geometrien bleiben unbekannt. Geometrien werden auf sechs Nachkommastellen normalisiert und anhand beider Endpunkte zugeordnet; keine Zuordnung zur nächstgelegenen Straße. Nur Start-/Zielbruchstücke erlauben 0,2 m Rundungstoleranz innerhalb derselben Kante.

## Aktualisieren und prüfen

1. Neue Quellen separat laden, Quelle/Lizenz/Änderungsstand prüfen, Daten separat bauen.
2. Neue Verzeichnisse in einer isolierten Arbeitskopie unter `data/route-areas/` einsetzen. Alle Manifest-Hashes und Dateigrößen prüfen.
3. `php tests/route_areas_geometry_test.php` und `php tests/route_areas_live_fixture_test.php` ausführen. Änderungen an aufgezeichneten Kontrollrouten fachlich prüfen; fehlende Zuordnung nicht durch neue Erwartungswerte kaschieren.
4. Erst das vollständige geprüfte Paket zum Nutzerupload bereitstellen. Dateien vor den Manifesten übertragen; PHP-/View-/JS-Dateien zuletzt. Während eines Datenwechsels kann die zusätzliche Aufteilung vorübergehend nicht verfügbar sein; die bestehende Gesamtdistanz bleibt erhalten.

Die Auswertungsversion hängt von Algorithmus und beiden Manifesten ab. Vorhandene vollständige Routengeometrien werden beim nächsten Abruf neu ausgewertet; dafür wird keine zweite Route angefordert. Kein zeitgesteuerter Geodatenimport und keine automatische Tariffreigabe werden eingerichtet.

Lizenz/Herkunft: `data/route-areas/README.md`. Ausgangsdaten enthalten ausschließlich öffentliche Geodaten, keine Kundenadressen. Die PBF-Datei, Python-Umgebung und Originalquellen nicht in den Webroot hochladen.
