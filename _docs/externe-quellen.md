# Externe Quellen und Lokal-Regel

Stand: 2026-09-10

## Grundsatz

Externe Verbindungen werden vermieden. Assets, Schriften, JavaScript-Bibliotheken
und CSS werden lokal ausgeliefert, wenn sie fuer die Anwendung gebraucht werden.
Eine externe Quelle ist nur zulaessig, wenn sie fuer eine Fachfunktion notwendig
ist oder bewusst als konfigurierbarer Dienst betrieben wird.

Neue externe Quellen duerfen nicht stillschweigend eingebaut werden. Sie muessen
in dieser Datei mit Zweck, Ausloeser und Lokal-Alternative dokumentiert werden.

## Lokal abgelegte Quellen

| Quelle | Lokaler Pfad | Zweck | Status |
| --- | --- | --- | --- |
| Google Fonts / Montserrat | `storage/fonts/montserrat/` | Standardschrift fuer Admin und oeffentliche Anfrage | lokal aus `/storage/fonts/...` |
| EditorJS | `public/vendor/editorjs/` | Rich-Text-Editor im Adminbereich | lokal aus `/vendor/editorjs/...` |
| Leaflet | `public/vendor/leaflet/` | Kartenbibliothek fuer Intermodal-/Routendarstellung | lokal aus `/vendor/leaflet/...` |
| UIkit | `public/vendor/uikit/` | UI-Basisbibliothek | lokal aus `/vendor/uikit/...` |

## Erlaubte externe Fachdienste

| Quelle | Code-Ort | Zweck | Ausloeser | Lokal-Alternative / Hinweis |
| --- | --- | --- | --- | --- |
| OpenStreetMap Tiles `https://tile.openstreetmap.org/{z}/{x}/{y}.png` | `app/Services/IntermodalMapService.php`, `app/Services/IntermodalRoutingService.php` | Kartenkacheln fuer Intermodal-Karten | Kartenansicht wird geladen | Immer extern, ausser ein eigener Tile-Server wird betrieben. Konfigurierbar ueber `intermodal_tile_url`. |
| Nominatim `https://nominatim.openstreetmap.org/search` | `app/Services/IntermodalRoutingService.php`, `app/Services/RouteDistanceService.php` | Geocoding von Adressen | Adresssuche/Routenberechnung | Eigener Nominatim-/Geocoding-Dienst moeglich. |
| OSRM `https://router.project-osrm.org` | `app/Services/IntermodalRoutingService.php`, `app/Http/Controller/RouteDistanceController.php`, `app/Services/RouteDistanceService.php` | Strassenrouting und Distanzen | Routenberechnung | Eigener OSRM-Server moeglich; konfigurierbar ueber `ROUTE_OSRM_BASE_URL`, `OSRM_BASE_URL` bzw. `intermodal_osrm_base_url`. |
| Overpass API `https://overpass-api.de/api/interpreter` | `app/Services/IntermodalMapService.php`, `IntermodalConnectionService.php` | Ungeprüfte Bahnnetz-Vorschläge in der Streckenverwaltung; keine automatische Bahn-Neuberechnung im Angebot/PDF | Benutzeraktion „Verlauf aus Bahnnetz vorschlagen“ | Eigene Overpass-Instanz moeglich. |
| Microsoft Login `https://login.microsoftonline.com/...` | `public/index.php` | OAuth fuer Microsoft 365 | Kalender/Mail/Profile verbinden | Fachlich extern erforderlich. |
| Microsoft Graph `https://graph.microsoft.com/v1.0/...` | `public/index.php` | Mailversand, Kalender, Profilfoto, Shared Mailboxes | Microsoft-365-Funktionen | Fachlich extern erforderlich. |
| VIES `https://ec.europa.eu/taxation_customs/vies/services/checkVatService` | `public/index.php`, `app/Services/ShippingnetCompanyImportService.php` | UID-/USt-Pruefung | UID-Pruefung, Firmenimport | Fachlich extern erforderlich; Ergebnisse werden im System dokumentiert/gecacht. |
| HMRC VAT API `https://api.service.hmrc.gov.uk` / `https://test-api.service.hmrc.gov.uk` | `public/index.php` | UK-UID-/VAT-Pruefung | UID-Pruefung fuer GB/UK | Fachlich extern erforderlich. Test-Endpoint nur fuer Nicht-Produktion. |
| EZB `https://www.ecb.europa.eu/stats/eurofxref/eurofxref-daily.xml` | `public/admin/index.php`, `public/index.php` | Tageskurse | Kursimport/-aktualisierung | Manuelle Pflege oder eigener Mirror moeglich. |
| BMWET `https://www.bmwet.gv.at/Themen/Energie/kosten.html` | `public/admin/index.php`, `public/index.php` | Treibstoffpreise | Treibstoffpreis-Import/-aktualisierung | Manuelle Pflege oder eigener Mirror moeglich. |
| OpenFirmenbuch `https://openfirmenbuch.at/company/...` | `public/index.php` | Externer Firmenbuch-Link | Klick auf Firmenbuch-Link in Kunden-/Unternehmensansichten | Nur ausgehender Benutzer-Link, keine automatische Runtime-Abfrage. |
| App-Basis-URL `https://weconnect.wenzel-logistics.com` | `public/index.php`, `app/Services/ShippingnetCompanyImportService.php` | Absolute Links in Mails/Reports und User-Agent-Hinweise | Link-Erzeugung / HTTP-User-Agent | Keine externe Fremdquelle, aber als oeffentliche Basis-URL dokumentiert. |
| Wenzel Website `https://www.wenzel-logistics.com` | `public/index.php` | Footer-/Signatur-/Platzhalter-Link | Kundenportal-Footer, Mail-Signatur | Wenzel-eigener externer Link, keine technische Abhaengigkeit. |
| MSSQL-Kontakt-Connector `MSSQL_CONTACTS_HTTP_URL` | `public/index.php` | Externer Kontaktimport per Connector | Nur wenn konfiguriert | Muss produktiv auf einen kontrollierten internen/vertraglichen Endpunkt zeigen. |

| RailsMaps `https://railsmaps.com/de/europe` | `app/Views/settings/intermodal.php` | Externe zoombare Bahnkarte zur manuellen Streckenprüfung | Nur Klick auf „Bahnnetz prüfen“, neuer Tab | Keine Einbettung und kein automatischer Import von RailsMaps-Bildern oder Kartendaten. |

## Technische URLs ohne Runtime-Verbindung

| Quelle | Code-Ort | Bedeutung |
| --- | --- | --- |
| `https://www.openstreetmap.org/copyright` | `public/index.php` | Attribution-Link in der Leaflet-Karte. |
| `http://schemas.xmlsoap.org/...` | `public/index.php`, `app/Services/ShippingnetCompanyImportService.php` | XML-Namespace fuer SOAP/VIES. |
| `http://schemas.openxmlformats.org/...` | `public/index.php` | XML-Namespace fuer XLSX-Erzeugung/-Analyse. |
| `http://www.w3.org/...` | `public/index.php`, Assets | SVG-/XML-Namespace, keine HTTP-Abfrage. |
| `https://...` | `public/index.php` | Platzhalter in Formularfeldern, keine konkrete Quelle. |

## Nicht mehr zulaessig

- Frontend-CDNs fuer Schriften, CSS oder JavaScript ohne lokale Kopie.
- Neue `https://...`-Assets in Views, Layouts oder Inline-Scripten ohne Eintrag
  in dieser Datei.
- `@latest`-CDN-Links im produktiven Runtime-Code.

## Pruefung

Bei Struktur- oder Designarbeit nach externen Runtime-Quellen suchen:

```text
rg -n "https?://|cdn.jsdelivr|unpkg|fonts.googleapis|fonts.gstatic" app public --glob "!public/vendor/**"
```

Treffer sind entweder zu lokalisieren oder in dieser Datei zu begruenden.
## WeMail

- Geplante Runtime-URL: `https://wemail.wenzel-logistics.com`
- Technische Anwendung: identisch mit WeConnect; interner Einstieg `/mail`
- Externe Abhängigkeit: Microsoft Graph für persönliche und freigegebene Postfächer
- Infrastruktur: zusätzlicher DNS-/TLS-/Webserver-Host auf dasselbe `public/`-Verzeichnis; Root-Weiterleitung auf `/mail`

## Ladungssicherungsplaner (06.09.2026)

Die Quellen in [trailer-ladungssicherung-grundlagen.md](trailer-ladungssicherung-grundlagen.md) werden als anklickbare fachliche Referenzen im Tool angezeigt. Neue Linkziele: `www.ris.bka.gv.at`, `eur-lex.europa.eu`, `www.bg-verkehr.de`, `auva.at`. Keine serverseitigen Abrufe, keine externen Skripte, keine Übermittlung von Ladungs- oder Fahrzeugdaten; Links öffnen erst auf Benutzeraktion.

### Intermodal-Streckengeometrie, Korrektur vom 10.09.2026

Die korrigierten Gleispunkte zwischen Bruck an der Mur und Linz wurden aus OpenStreetMap über die bereits dokumentierte Overpass-API abgerufen. Herkunft, Abfragen und verwendete OSM-Knoten/-Wege stehen in `app/data/intermodal-rail-lines.sources.json`; Lizenz ODbL 1.0, Attribution OpenStreetMap-Mitwirkende. Keine Datenübernahme aus RailsMaps. Die Daten sind eine Netzgeometrie, keine bestätigte Betreiberroute.
