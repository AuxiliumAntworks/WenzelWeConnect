# Externe Quellen und Lokal-Regel

Stand: 2026-09-10

## Belegter europäischer Feiertagsimport, 27.10.2026

- Serverseitige Responses-Anfrage über den vorhandenen gemeinsamen OpenAI-Zugang und die gewählte globale/EU-Region, `store=false`. Daten ausschließlich Land, Jahr, öffentliche Feiertagsnamen/-daten und technische Kalender-IDs; keine Kunden-/Personendaten. Amtliche Quellen je Land in den KI-Einstellungen, begrenzt auf das geprüfte Domainregister; konfigurierte Pfade werden vor dem tatsächlichen Belegabruf geprüft. `gpt-4.1-mini` unterstützt den Tool-Parameter `filters` nicht: dort Rechercheanweisung statt technischer Suchfilterung. Andere Modelle behalten den bisherigen Suchfilter. KI-Prompt ist kein Beleg; serverseitige Prüfung bleibt für alle Modelle verpflichtend.
- `https://nagerholidays.com/api/v4/Holidays/{country}/{year}`: unabhängige Gegenprüfung nationaler öffentlicher Feiertage. Keine Authentifizierung, Cookies oder Schlüsselübertragung. Nur Land/Jahr werden gesendet.
- Amtliche HTTPS-URLs werden nur auf den für das jeweilige Land in `EuropeanHolidayVerificationService::domains()` freigegebenen Hosts abgerufen. Beispiel: `https://www.gov.uk/bank-holidays.json`. Abruf und exakter kompakter Einzelbeleg sind zwingend; kein Import anhand von Suchtreffern allein. Maximal acht URLs pro Lauf, kein Redirect, 1 MiB/12 Sekunden je Quelle. Änderungen der Domainliste brauchen eine Prüfung ihrer amtlichen Zuständigkeit; neue Quellen werden nicht vom Modell freigeschaltet.
- Ausschließlich Cron; keine externen Aufrufe beim Betrachten der Kalenderseite. Quellenlinks öffnen die amtliche Seite mit `noopener noreferrer`, keine externen Browser-Assets oder neue CSP-Freigabe. Detailnachweise/Antwort-Hashes atomar in der lokalen Datenbank. Beschreibung und Grenzen: `_manual/europaeische-feiertage-ki.md`.

## OpenAI-Verarbeitungsregion EU, 14.10.2026

- `https://eu.api.openai.com/v1/responses`: optionaler serverseitiger HTTPS-POST aus `ContactSignatureAiService`, `OfferLoadingImportAiService` und `MailOfferAiService` anstelle von `https://api.openai.com/v1/responses`, ausschließlich wenn in den KI-Einstellungen die Verarbeitungsregion „Europäische Union“ gespeichert ist. Standard bleibt global.
- Daten: unverändert gegenüber dem jeweiligen bestehenden Eintrag (Kontakterkennung, Lademittelimport, Angebot aus Mail mit eingefügtem bzw. ausgewähltem Mailtext). Gleicher Projekt-API-Schlüssel aus `AiSettingsService`, `store: false`, keine Weiterleitungen. Voraussetzungen und Betrieb: `_manual/openai-verarbeitungsregion.md`.

## OpenAI-Verbrauchsanzeige im KI-Protokoll, 29.09.2026

- `https://platform.openai.com/usage`: ausschließlich anklickbarer Link im KI-Protokoll; keine automatische Abfrage, eingebettete Ressource oder Übertragung des Protokolls, eines Schlüssels oder Verwendungszwecks. Anzeige erfolgt im angemeldeten OpenAI-Konto. Fachliche Zwecke werden lokal anhand der gespeicherten Funktion angezeigt.

## OpenAI-Organisationskosten, 29.09.2026

- `https://api.openai.com/v1/organization/costs`: serverseitiger HTTPS-GET aus `OpenAiCreditService` beim Aufruf der geschützten KI-Einstellungen, höchstens nach Ablauf des zehnminütigen Erfolgs-/Fehlercaches. Tages-Buckets über alle Seiten; keine Projektfilter.
- Daten: Beginn des Kostenzeitraums, Bucketbreite, Seitenlimit und ggf. Pagination-Cursor; kein zusätzlicher `end_time`-Parameter; separater `OPENAI_ADMIN_API_KEY` ausschließlich im serverseitigen Authorization-Header. Keine Kontakt-, Kunden- oder Mandantendaten, keine direkten Browseraufrufe oder zusätzliche CSP-Freigabe.
- Antwort: tatsächliche Organisationskosten; lokale Berechnung aus `OPENAI_PREPAID_INITIAL_CREDIT` und `OPENAI_CREDIT_START_DATE`. Timeouts, begrenzte Antwortgröße, keine Redirects. Betrieb, Schlüsseltrennung, Dateicache und Grenzen der Saldoanzeige: `_manual/06-integrationen.md`.

## OpenAI-Kontakterkennung, 29.09.2026

- `https://api.openai.com/v1/responses`: optionaler serverseitiger HTTPS-POST aus `ContactSignatureAiService`; ausgelöst ausschließlich durch **Mit OpenAI erkennen** beim Anlegen eines Kunden-Ansprechpartners. Aktivierung, Projekt-API-Key und Modell über `CONTACT_SIGNATURE_AI_ENABLED`, `CONTACT_SIGNATURE_OPENAI_API_KEY`, `CONTACT_SIGNATURE_OPENAI_MODEL` in der `.env`.
- Daten: ausschließlich eingefügter Signatur-/Freitext, Extraktionsanweisung und Feldschema; keine Datenbankabfrage, automatischen Firmenzuordnungen, Websuche oder externen Browser-Assets. `store: false`, keine Inhaltsprotokollierung in WeConnect. Die OpenAI-Aufbewahrung für Missbrauchskontrollen bleibt davon unabhängig; siehe `_manual/06-integrationen.md`.
- Lokal-Alternative: bestehender Button **Kontaktdaten aus Signatur auslesen** sowie manuelle Eingabe bleiben ohne API nutzbar.
- Die Seite `/system/settings/ai` verwaltet Zugang und Regeln. `https://platform.openai.com/settings/organization/billing/overview` und `https://developers.openai.com/api/docs/guides/your-data` sind ausschließlich anklickbare Informationslinks; keine serverseitigen Abfragen, eingebetteten Ressourcen oder Übertragung des API-Keys an diese Links. Ein automatischer Guthabenabruf ist nicht eingerichtet.

## Signatur-Kontaktseite, 16.09.2026

- `https://signatur.wenzel-logistics.com`: eigene öffentliche Subdomain derselben WeConnect-Installation, Document Root `public/signatur`. Keine externe API und keine Weitergabe an Drittanbieter; direkte Nutzung der lokalen Datenbank und Portraitdateien. Auslöser ist das Öffnen eines Signatur-Kontaktlinks.
- CSS, Logo und Portraits werden lokal ausgeliefert. Die Website aus den zentralen Firmenkontaktdaten ist nur ein anklickbarer Link, kein serverseitiger Abruf. Keine externen Schrift-, Bild- oder Skriptressourcen.
- Einmalige Format-/Importrecherche: https://www.rfc-editor.org/rfc/rfc2426, https://support.apple.com/en-euro/guide/contacts/adrbk1457/mac, https://support.microsoft.com/de-de/outlook/import-vcards-to-outlook-contacts. Keine Runtime-Abhängigkeit.

## Intermodal Wels–Wiencont, 10.09.2026

- Terminaladresse und GPS: https://www.wiencont.com/downloads/SEB_DE.pdf sowie https://www.wiencont.com/kontakt (Betreiber). Einmalige Recherche, keine neue Runtime-Abhängigkeit.
- OSM-Gleisverlauf: https://overpass-api.de/api/interpreter; fehlender Hafenanschluss einmalig über https://overpass.private.coffee/api/interpreter bezogen, nachdem der erste Dienst Zeitüberschreitungen lieferte. Der Ersatzserver wird nicht zur Runtime aufgerufen. Lizenz ODbL, https://www.openstreetmap.org/copyright. Abfragen und verwendete OSM-IDs: `app/data/intermodal-wels-wien.sources.json`.
- Lokale Vorlage verbindet Wels mit dem bestätigten Wiencont-Terminal Freudenau. Ein durchgehender Netzpfad bestätigt keinen betrieblichen Zuglauf. Die bestehende optionale externe Netzsuche ist auf insgesamt 8 Sekunden begrenzt; keine direkten Wiederholungen bei Dienstfehlern, negative Ergebnisse werden eine Stunde gecacht.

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
| OpenRailwayMap Tiles `https://tiles.openrailwaymap.org/standard/{z}/{x}/{y}.png` | `app/Services/IntermodalRoutingService.php` (`railwayOverlayUrl`), `app/Views/settings/intermodal.php`, `public/assets/admin/intermodal-settings.js` | Schienennetz-Overlay zum Ermitteln und Prüfen des Streckenverlaufs im Abschnitts-Editor | Streckenvorschau wird geladen (Overlay per Ebenen-Auswahl abschaltbar) | Attribution „Data © OpenStreetMap contributors, Style: CC-BY-SA 2.0 OpenRailwayMap“. Kommerzielle Nutzung erfordert einen eigenen Kachelserver – dann `intermodal_railway_overlay_url` auf die interne URL setzen; leerer Wert schaltet das Overlay ab. Kein Routing, keine Datenübernahme. |
| Nominatim `https://nominatim.openstreetmap.org/search` | `app/Services/IntermodalRoutingService.php`, `app/Services/RouteDistanceService.php` | Geocoding von Adressen | Adresssuche/Routenberechnung | Eigener Nominatim-/Geocoding-Dienst moeglich. |
| OSRM `https://router.project-osrm.org` | `app/Services/IntermodalRoutingService.php`, `app/Http/Controller/RouteDistanceController.php`, `app/Services/RouteDistanceService.php` | Strassenrouting und Distanzen | Routenberechnung | Eigener OSRM-Server moeglich; konfigurierbar ueber `ROUTE_OSRM_BASE_URL`, `OSRM_BASE_URL` bzw. `intermodal_osrm_base_url`. |
| Overpass API `https://overpass-api.de/api/interpreter` | `app/Services/IntermodalMapService.php` (`pdfRailOverpassFetch`, `overpassUrl`) | Bahnnetz-Vorschläge in der Streckenverwaltung; keine automatische Bahn-Neuberechnung im Angebot/PDF | Benutzeraktionen „Strecke automatisch ermitteln“ / „Verlauf aus Bahnnetz vorschlagen“ | Der öffentliche Server begrenzt die Rate stark (HTTP 429/504); Ausfälle werden jetzt als solche gemeldet. Konfigurierbar über `intermodal_overpass_url` – für den Betrieb einen weniger ausgelasteten Mirror (z. B. `https://overpass.kumi.systems/api/interpreter`, `https://overpass.private.coffee/api/interpreter`) oder eine eigene Instanz eintragen. |
| Bahn-Router (OSRM-kompatibel, optional) | `app/Services/IntermodalRoutingService.php` (`railRoute`) | Optionales zweites Streckenvorschlagsverfahren in der Streckenverwaltung; keine automatische Bahn-Neuberechnung im Angebot/PDF | Benutzeraktion „Verlauf über Bahn-Router laden“ – nur wenn konfiguriert | **Standardmäßig aus** (`intermodal_rail_router_url` leer): `signal.eu.org` ist unzuverlässig erreichbar. Der Verlauf wird über das OpenStreetMap-/OpenRailwayMap-Schienennetz (Overpass) ermittelt. Für ein zweites Verfahren eine eigene OSRM-Rail-/OpenRailRouting-Instanz unter `intermodal_rail_router_url` (und `intermodal_rail_router_profile`) hinterlegen. |
| Microsoft Login `https://login.microsoftonline.com/...` | `app/Http/Controller/TenantM365ConnectionController.php`, bestehende Microsoft-Controller | OAuth fuer Microsoft 365 | Mandantenmail, Kalender/Mail/Profile verbinden | Mandantenmail verwendet als Redirect `https://<entry_domain>/system/settings/tenant-operations/oauth/callback`; Entra muss jede verwendete Mandantendomain ausdrücklich kennen. |
| Microsoft Graph `https://graph.microsoft.com/v1.0/...` | `app/Tenancy/TenantM365Connection.php`, `app/Services/GraphMailTransport.php`, bestehende Microsoft-Dienste | Mailversand, Kalender, Profilfoto, Shared Mailboxes | Microsoft-365-Funktionen | Mandantenmail nutzt nur den eigenen verschlüsselten Verbindungsdatensatz; kein globaler Fallback. |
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

Seit dem zentralen Mail-Log (30.09.2026) liest `WeMailComposeService` den gerade vorbereiteten Entwurf über den vorhandenen Microsoft-Graph-Message-Endpunkt mit `?$expand=attachments` und gegebenenfalls `attachments@odata.nextLink`, bevor `/send` aufgerufen wird. Dies erhält auch übernommene Anhänge im privaten Archiv. Keine neue Runtime-Domain oder neue Berechtigung; die bestehende WeMail-Verbindung mit Lese-/Schreib- und Senderecht wird verwendet. Mail-Log-Ansichten laden keine externen Bilder oder Links aus Nachrichteninhalten.

- Geplante Runtime-URL: `https://wemail.wenzel-logistics.com`
- Technische Anwendung: identisch mit WeConnect; interner Einstieg `/mail`
- Externe Abhängigkeit: Microsoft Graph für persönliche und freigegebene Postfächer
- Infrastruktur: zusätzlicher DNS-/TLS-/Webserver-Host auf dasselbe `public/`-Verzeichnis; Root-Weiterleitung auf `/mail`

## Ladungssicherungsplaner (06.09.2026)

Die Quellen in [trailer-ladungssicherung-grundlagen.md](trailer-ladungssicherung-grundlagen.md) werden als anklickbare fachliche Referenzen im Tool angezeigt. Neue Linkziele: `www.ris.bka.gv.at`, `eur-lex.europa.eu`, `www.bg-verkehr.de`, `auva.at`. Keine serverseitigen Abrufe, keine externen Skripte, keine Übermittlung von Ladungs- oder Fahrzeugdaten; Links öffnen erst auf Benutzeraktion.

### Intermodal-Streckengeometrie, Korrektur vom 10.09.2026

Die korrigierten Gleispunkte zwischen Bruck an der Mur und Linz wurden aus OpenStreetMap über die bereits dokumentierte Overpass-API abgerufen. Herkunft, Abfragen und verwendete OSM-Knoten/-Wege stehen in `app/data/intermodal-rail-lines.sources.json`; Lizenz ODbL 1.0, Attribution OpenStreetMap-Mitwirkende. Keine Datenübernahme aus RailsMaps. Die Daten sind eine Netzgeometrie, keine bestätigte Betreiberroute.

Für Duisburg–Wels wurden am 10.09.2026 vier räumlich begrenzte Offline-Abfragen über dieselbe Overpass-API ausgeführt: Duisburg/Rheinhausen, Nürnberg–Regensburg, Regensburg–Passau und Passau–Wels. Die Duisburger Terminalanbindung und der neue Teilpfad ab Nürnberg wurden ausschließlich über gemeinsame OSM-Knoten berechnet; der vorhandene Mittelteil Duisburg Hbf–Nürnberg bleibt erhalten. `app/data/intermodal-duisburg-wels.sources.json` dokumentiert Abfragen, Antwortprüfsummen, die hinzugefügten Gleispunkte sowie deren Node-/Way-IDs. ODbL 1.0, Attribution OpenStreetMap-Mitwirkende. Die vollständige Vorlage liegt lokal; diese vier Abfragen werden zur Laufzeit nicht wiederholt. Es handelt sich um einen ungeprüften Netzverlauf, nicht um die Bestätigung einer betrieblichen Güterzugführung.

Wiencont–Zduńska Wola wurde am 10.09.2026 aus fünf regionalen OSM-Gleisabfragen über dieselbe Overpass-API zusammengesetzt und durchgehend über gemeinsame Node-IDs berechnet. Die erfolgreiche Wiener Abfrage wurde räumlich verkleinert; eine zwischenzeitliche Anfrage an den bereits dokumentierten Kumi-Mirror blieb ohne Daten. Quellen und Antwortprüfsummen der erfolgreichen Abrufe stehen in `app/data/intermodal-wien-wola.sources.json`. Die 6.539 Gleispunkte werden lokal ausgeliefert, keine neuen Runtime-Aufrufe. Lizenz ODbL 1.0. Die Wiener Position stammt aus der [Wiencont-Terminalbeschreibung](https://www.wiencont.com/downloads/SEB_DE.pdf), Seite 2: Freudenauer Hafenstraße 8–10, GPS 48.181337 / 16.467182. Diese bestätigt den Terminalstandort; die neue Netzgeometrie ist weiterhin keine bestätigte betriebliche Zugführung.

Wola–Poznań wurde am 10.09.2026 aus zwei regionalen OSM-Abfragen über dieselbe Overpass-API berechnet. Verwendet werden die zuletzt vom Benutzer geänderten Terminalpositionen Wola `51.5792461,19.0074081` und Poznań `52.3707231,16.9818773`. `app/data/intermodal-wola-poznan.sources.json` enthält Abfragen, Antwortprüfsummen, Node-/Way-IDs und den durchgehenden Anschluss zur verlängerten Wien–Wola-Vorlage (nun 6.614 Punkte). Kein bestätigter betrieblicher Zuglauf. Lizenz ODbL 1.0. Der alternative Abruf bei `overpass.private.coffee` lieferte keine Daten; alle verwendeten Daten stammen vom regulären Overpass-Endpunkt.

Werndorf–Batajnica wurde am 10.09.2026 als durchgehend verbundener OSM-Gleispfad aus sechs regionalen Abfragen über dieselbe Overpass-API berechnet. Die Bereiche umfassen Werndorf–Maribor, Maribor–Zidani Most, Zidani Most–Zagreb, Zagreb–Novska, Novska–Vinkovci und Vinkovci–Batajnica. Jede Kante verwendet gemeinsame OSM-Knoten; keine Koordinatennähe-Verbindungen zwischen getrennten Gleisen. Die 6.228 Gleispunkte werden lokal ausgeliefert. `app/data/intermodal-werndorf-batajnica.sources.json` dokumentiert die tatsächlichen WeConnect-Terminalpositionen, Abfragen, Antwortprüfsummen und Node-/Way-IDs. Der Verlauf ist ein ungeprüfter Netzvorschlag, keine Bestätigung des tatsächlich betriebenen Güterzuglaufs. ODbL 1.0, Attribution OpenStreetMap-Mitwirkende. Keine neuen Runtime-Domains und keine Datenübernahme aus RINF/SCHIG für diese Geometrie.

Die Laufzeitabfrage deklariert nun `[maxsize:67108864]`. Die [offizielle Overpass-Dokumentation zu Ressourcenquoten](https://dev.overpass-api.de/overpass-doc/en/preface/commons.html) beschreibt die sonst geltende Vorgabe von 512 MiB und die mögliche HTTP-504-Abweisung bei unzureichenden freien Ressourcen. Nach der niedrigeren Speicher- und Laufzeitdeklaration wurden beide regionalen Abfragen erfolgreich abgeschlossen (rund 1,0 / 2,2 Sekunden); die öffentliche Auslastung kann sich unabhängig davon ändern. Keine neuen Runtime-Domains.

Ein zusätzlicher vollständiger Live-Aufruf der bestehenden Wola–Poznań-Netzsuche endete nach rund 4,6 Sekunden ohne Providerfehler, aber ohne Pfad. Die lokal rekonstruierte Linie liegt bis zu 34,6 km neben der Luftlinie; die externe Standardsuche für diese Entfernung deckt nur 20 km seitlich ab. Die neue lokale Vorlage liefert den vollständigen Verlauf unabhängig von dieser weiterhin bestehenden Begrenzung.

Am 10.09.2026 lieferte eine einzelne Live-Abfrage der Gleise im Bereich des öffentlichen Wels-Terminals über die konfigurierte Overpass-API 662 Elemente in rund 1,1 Sekunden. Der Test bestätigt den Datenabruf mit begrenzter Laufzeit; ein vollständiger betrieblicher Streckenverlauf ist damit nicht geprüft.

## Verbesserte Abschnittsermittlung

Die vorhandenen Bahn-Router- und Overpass-Endpunkte werden durch „Strecke automatisch ermitteln“ nur aufgerufen, wenn kein passender lokaler Abschnitt, keine physisch anschließende Abschnittskette und keine vollständige Vorlage vorliegen. Koordination: `IntermodalRouteProposalService`; lokale Ketten: `IntermodalCatalogRouteService`. Gemeinsames externes/Graph-Zeitbudget 10 Sekunden, Erfolgscache 24 Stunden, Fehlercache 120 Sekunden und Schutz vor parallelen identischen Abfragen; keine neuen Runtime-Domains. Geometrie bleibt auf den Gleisen, Terminalpositionen werden innerhalb von höchstens 3 km angenähert und mit Abstand/Koordinaten ausgegeben. OSRM-Parameter `radiuses=3000;3000` und `overview=full` gemäß [offizieller OSRM-API-Dokumentation](https://project-osrm.org/docs/v5.24.0/api/). Overpass lädt Anschlussgleise im 3-km-Terminalumkreis im selben Request, begrenzt die Antwort auf höchstens 8 MiB und berücksichtigt den vorhandenen PHP-Speicher. Einmaliger öffentlicher Router-Test am 10.09.2026 schlug nach etwa 10 Sekunden wegen Nichterreichbarkeit fehl; Rückfallverhalten wurde mit kontrollierten Providerantworten getestet.

## Adresskarte: GeoNames-PLZ-Daten (14.09.2026)

- Runtime: `https://download.geonames.org/export/zip/{ISO2}.zip`, ausschließlich serverseitig für zweistellige normalisierte Ländercodes. Download einmal je Land, lokaler Cache, keine Adressübermittlung. Übersicht: https://download.geonames.org/export/zip/ ; Format, Abdeckung und Attribution: https://download.geonames.org/export/zip/readme.txt . GeoNames bezeichnet die Koordinaten als geschätzt; nicht alle Länder/PLZ sind enthalten. GB/CA/NL-Standarddumps enthalten nur Teil-PLZ. UI-Attribution: https://www.geonames.org/ (CC BY 4.0 gemäß aktueller Readme).
- Kartenkacheln nutzen die vorhandene Einstellung `intermodal_tile_url` (Standard `https://tile.openstreetmap.org/{z}/{x}/{y}.png`) mit OpenStreetMap-Attribution. Leaflet ist lokal gebündelt. Kein Nominatim-Aufruf für das neue Tool.

- Ergänzung 17.09.2026: `https://signatur.wenzel-logistics.eu` wird ebenfalls als eigene Signatur-Domain verwendet (gleicher öffentlicher PHP-Einstieg, keine Drittanbieter-API).


## GlobalMind-Mandantendomain, 21.09.2026

`https://weconnect.global-mind.at` ist die eigene GlobalMind-Zugangsadresse derselben WeConnect-Installation. Auslöser sind spätere Benutzer- und Kundenlinkaufrufe; keine neue externe API oder eingebettete Drittanbieterressource. Cloudflare-DNS besteht bereits, gemeinsamer Server/Document Root vom Betreiber bestätigt. Lokal dient ausschließlich `http://127.0.0.1:8088` der synthetischen Wenzel-Vorschau. Domainzuordnung mit Einrichtungssperre vorbereitet; keine produktive Freigabe und keine Infrastrukturänderung durch Codex. Details in `_manual/32-mandantendomains.md`.


## OpenAI-Lademittelimport, 29.09.2026

- `https://api.openai.com/v1/responses`: zusätzlicher optionaler HTTPS-POST aus `OfferLoadingImportAiService`, ausschließlich nach **Mit KI erkennen** im Lademittelimport der Angebotsbausteinseite.
- Daten: eingefügter Mailtext, Lademittelcodes/-bezeichnungen, Name und postalische Adressen des Angebotskunden, Extraktionsanweisung und JSON-Schema. Kein Versand von Kontaktpersonen, Preisen oder internen Notizen; keine Websuche. Kundenkontext stammt serverseitig aus dem gewählten Angebot.
- Gemeinsame KI-Aktivierung, Modell und Projekt-Key aus `AiSettingsService`; `store: false`, keine Inhaltsprotokollierung, keine neuen externen Runtime-URLs. Limits und Bereitstellung siehe `_manual/06-integrationen.md`, Bedienung `_manual/26-angebote-nach-typ.md`.


### 06.10.2026 – Dedizierte WeMail-Einstiegsdomains

Zusätzliche geplante eigene Runtime-URL: `https://wemail.global-mind.at` (Global Mind). Die bereits geplante URL `https://wemail.wenzel-logistics.com` ist Wenzel zugeordnet. Beide verwenden dieselbe WeConnect-Anwendung und deren bestehende Microsoft-Schnittstellen; keine neue Fremdquelle. Domainzuordnung ebenfalls für `https://weconnect.global-mind.at`; dessen bestehende Einrichtungssperre bleibt erhalten. DNS/VHost/TLS sowie Anmeldung und Microsoft-Rücksprünge vor operativer Nutzung separat prüfen; Stand und Abnahmegrenzen in `_manual/32-mandantendomains.md`.


## SMS-Servicetool – LINK Mobility (06.10.2026)

- Dokumentation: https://developer.linkmobility.eu/sms-api/rest-api sowie die vollständig lesbare Fassung https://developer.linkmobility.eu/de/sms-api/rest-api (am 06.10.2026 geprüft).
- Neue serverseitige Runtime-Ziele, je Mandant auswählbar passend zum Anbieter-Konto: `https://api.linkmobility.eu/rest/smsmessaging/text` und `https://api.websms.com/rest/smsmessaging/text`.
- POST/JSON mit Bearer-Token im Header; keine Zugangsdaten in URLs, kein Redirect-Following. Übertragen werden ausgewählte Mobilnummer, Klartextnachricht, Absender, Anfrage-ID, Testmodus und Segmentlimit. TLS-Verifikation aktiv. Keine neuen Browser-CDNs oder Trackingquellen.
- HTTP 200 allein gilt nicht als Erfolg: Providerstatus wird ausgewertet. Testmodus ist Simulation; Annahme/Einreihung ist keine bestätigte Zustellung. Keine automatische Wiederholung bei unklarem Ergebnis. Lokale Tests ohne Anbieterkommunikation. Details: `_manual/sms-servicetool.md`.

## KI-Frachtmatrizenimport (14.10.2026)

- Verwendet nach ausdrücklichem Klick **Mit KI erkennen** den vorhandenen OpenAI-Responses-Endpunkt entsprechend der gemeinsamen Regionswahl: `https://api.openai.com/v1/responses` oder `https://eu.api.openai.com/v1/responses`. Keine zusätzliche Domäne und kein Ausweichen in eine andere Region.
- Zweck: Tabellenzellen zu Zonen/Staffeln/Preisen zuordnen. Daten: ausdrücklich übergebene Tabelle einschließlich Kopftexten, Preisbasis, ausgewähltes Land und Lademittel; keine zusätzlichen Kundenadressen. Striktes JSON, `store: false`, keine Werkzeuge/Recherche; Werteprüfung und Berechnung lokal.
- Bestehender deterministischer Import bleibt ohne KI nutzbar. 180 Sekunden Anfragegrenze, unvollständige Antworten führen zum Abbruch. Auf Nutzerfreigabe echte synthetische Providerprüfungen durchgeführt; aktuelle Nachweise im Folgepaket. Betreiberfreigaben und Datenkontrollen unverändert erforderlich.
- Offizielle technische Referenz: [Structured Outputs](https://developers.openai.com/api/docs/guides/structured-outputs). [Betriebs- und Übergabehinweise](../_manual/frachtmatrix-ki-import.md).

### Frachtmatrix-Screenshots (Ergänzung 14.10.2026)

Auf ausdrücklichen Nutzerauftrag zusätzlich PNG/JPG/WebP. Nach Größen-/Typprüfung und PNG-Neukodierung ohne Originalmetadaten geht der sichtbare Screenshot als Base64-`input_image` an denselben konfigurierten globalen/EU-Responses-Endpunkt. Keine Files-API, externe Bild-URL, neue Domäne oder Recherche. Seit dem Folgepaket getrennte Aufrufe: Bild nur zur Abschrift, danach eingefrorene Textquelle zur Zuordnung; `store: false` und bestehende Limits. [Offizielle Bildinput-Dokumentation](https://developers.openai.com/api/docs/guides/images-vision). Lokale Alternative bleibt Text/CSV/Direktimport; [Betriebs- und Prüfnachweise](../_manual/frachtmatrix-ki-screenshots.md).

### Frachtmatrix-Korrekturaufruf (14.10.2026)

Bei einer formal abgeschlossenen, aber technisch ungültigen KI-Zuordnung kann derselbe vorhandene Responses-Endpunkt einmal zusätzlich aufgerufen werden. Übergeben werden unveränderte Originalquelle, vorherige Zuordnung und konkreter Validierungsfehler; keine zusätzlichen Kunden- oder Angebotsdaten. Gemeinsames 180-Sekunden-Budget, `store: false`, kein Modell-/Regionswechsel, beide Aufrufe abrechenbar. [Betriebsdetails](../_manual/frachtmatrix-ki-flexibel.md). Keine neue externe Laufzeit-URL.


### Frachtmatrix: getrennte Abschrift und Zuordnung (14.10.2026)

Derselbe konfigurierte Responses-Endpunkt erhält beim Screenshot normalerweise zwei, höchstens drei abrechenbare Requests: Bildabschrift, Textzuordnung, gegebenenfalls eine Zuordnungsprüfung. Bei Text höchstens zwei. Korrektur kann auch einen fachlichen Modellabbruch erneut prüfen; tatsächliche Bildlesefehler, Refusal und Providerfehler stoppen vorher. Gemeinsame 180 Sekunden, kein Regions-/Modellwechsel, keine neue Domäne. GPT-5.4 mini mit dokumentierter mittlerer Denkzeit. [Betriebs- und Prüfnachweis](../_manual/frachtmatrix-ki-zuordnung.md), [offizieller Modellvertrag](https://developers.openai.com/api/docs/models/gpt-5.4-mini).

## Offizielle Mauttarife – Importpaket 27.10.2026

`tools/import-toll-rates.php` / `app/Services/Toll/` lesen öffentliche Tarifseiten von Toll Collect, ASFINAG/GO-Maut, Viapass, GOV.UK, Overheid.nl, e-TOLL/KAS und KGM. Feste HTTPS-Quellen und erlaubte Hosts in `SourceCatalog`; keine Zugangsdaten, Kundendaten oder KI-Dienste. Abruf nur beim ausdrücklichen CLI-Aufruf, kein Seitenaufruf- oder Cron-Automatismus. PDF-Extraktion lokal über Poppler `pdftotext`, keine neue Composer-Abhängigkeit. Vollständige Quell-URLs, Datenmodell, Sicherheitsgrenzen, geprüfte Teilabdeckung und offene Länder/Sondertarife: `_manual/mauttarif-import.md`. Laufzeitdateien zum Nutzerupload vorbereitet, nicht online aktiviert.


### Mautimport – Ergänzung RDW aus Nutzerreferenz (27.10.2026)

- Offizielle Quelle: https://www.vrachtwagenheffing.nl/dit-gaat-u-betalen (Weiterleitungsziel des Links `/bedragen` aus der beigesteuerten HTML-Datei). Drei veröffentlichte Zeiträume werden getrennt geprüft/importiert: 01.07.–31.08.2026, 01.09.–31.12.2026, 01.01.–31.12.2027, jeweils 44 Fahrzeugkonstellationen.
- Ein gemeinsamer Abruf je Lauf; keine Browser-Proxys oder Google-Relays. Alternative Veröffentlichung zum Staatscourant; Preise nicht addieren. Alle 44 gemeinsamen aktuellen Klassen im Fixture-Test und realen lokalen Probeimport übereinstimmend. Keine Aussage über vollständiges Mautnetz oder produktive Berechnungsfreigabe.
- Nachweise und Referenzgrenzen: `_manual/mautrechner-referenz-20261027.md`, `_manual/nachweise/mauttarif-import-rdw-20261027/`.
