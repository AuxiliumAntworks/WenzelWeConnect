# ZURÜCKGEZOGEN – historischer Arbeitsstand, keine Upload-/Aktivierungsanleitung

Nutzerentscheidung 27.10.2026: kein eigener Lkw-Router. Dieser Stand wurde aus dem aktuellen Paket entfernt. Aktueller Umfang: ../../maut-routen.md.

# Mautrechner: Strecken im vorhandenen Werkzeug

Stand 27.10.2026: lokal vorbereitet und mit synthetischen Daten geprüft, zum Nutzerupload bereitgestellt. Nicht hochgeladen, kein Router installiert, keine produktive Aktivierung oder Abnahme. Dies ist ein abgegrenztes Routing-Arbeitspaket; der vollständige Europa-Mautrechner bleibt offen.

## Bedienung und Umfang

Der gemeinsame Tools-Katalog führt **Mautrechner** unter der bestehenden Adresse `/system/tools/route-distance`. Die bisherige Adresserfassung, Livesuche, Relationen, Tauschfunktion und Kundenspeicherung bleiben erhalten. Keine zweite Streckeneingabe, kein neuer HTTP-Pfad und keine manuelle Eingabe von Länder-Kilometern. Der Eintrag verwendet dieselbe `customers.view`-Prüfung wie die Seite; Speichern bleibt an `customers.edit` gebunden. Die bestehenden Auth-/Sysadmin-/CSRF-Prüfungen bleiben zuständig.

Bei konfiguriertem eigenem Router erscheinen Gesamtgewicht, Achslast, Höhe, Breite und Länge. Alle fünf Angaben werden geprüft und an das HGV-Profil übergeben. Es gibt keine erfundenen Standard-Fahrzeugdaten. Änderungen verwerfen vorhandene Ergebnisse, auch Antworten einer inzwischen veralteten Anfrage. Euroklasse, CO₂-Klasse und Achsanzahl für die Tarifzuordnung sind **noch nicht angebunden**.

Die Ergebnisansicht ergänzt Kilometer je Land, Belgien zusätzlich als „davon Flandern“, „davon Wallonien“, „davon Brüssel – Autobahn“ und „davon Brüssel – Stadtstraßen“. Belgien-Unterzeilen sind Teilmengen, keine zusätzlich zu summierenden Länder. Wiederholte Durchfahrten werden zusammengezählt. Fehlende Zuordnungen bleiben sichtbar unbekannt. Ganzzahlige Meter werden vor der Anzeige so gerundet, dass Abschnittssummen exakt der Router-Gesamtdistanz entsprechen; einzelne auf 0,1 km gerundete Anzeigen können Rundungsdifferenzen haben.

**Prüfgrenze:** Brüsseler Straßenarten beruhen auf OSM/ORS-Wegkategorien; ihre Anteile werden anhand der Geometrie proportional auf die native Brüssel-Entfernung verteilt und ausdrücklich als „ca.“ angezeigt. Die amtliche Straßen-/Mautnetzzuordnung ist nicht erledigt. Eine normale Straße ist dadurch nicht automatisch mautpflichtig. Fähren/Bahnshuttles werden dort nicht als Stadtstraße eingeordnet. Es wird kein Mautbetrag und keine Scheingenauigkeit der Maut ausgegeben.

Bestehende gespeicherte Kundenrouten behalten ihre historischen Entfernungs-/Zeit-/Providerwerte. Das bestehende Schema speichert weder das neue Fahrzeugprofil noch die Gebietsaufteilung. Beim erneuten Berechnen sind die aktuellen Fahrzeugwerte erforderlich. Die historische Anzeige ist kein Nachweis eines aktuellen Profils. Eine Speicherung kompletter reproduzierbarer Mautkalkulationen ist ein weiterer offener Arbeitsschritt.

## Upload und Aktivierung

`maut-routen-upload.json` enthält die elf zusammengehörigen Web-Laufzeitdateien mit SHA-256 sowie vier gesonderte Dateien zur Vorbereitung des Routingservers. Diese liegen im normalen Projektordner an den vorgesehenen Pfaden. Tests, Nachweise und Dokumentation sind keine Web-Laufzeitdateien und brauchen nicht auf den Produktivserver. Keine Migration, kein Composer-Update, keine Änderung an `public/index.php`, `app/Http/routes.php`, CSS oder tatsächlichen `.env`-Dateien.

Ohne `TOLL_ROUTING_BASE_URL` bleibt der bisherige OSRM-Ablauf aktiv. Das neue Länder-/Lkw-Ergebnis erscheint erst nach geprüfter Einrichtung des eigenen Routers. Ein Fehler des aktivierten Routers wird angezeigt; es gibt keinen stillen Rückfall auf eine Pkw-Route. Der Upload der PHP-/JS-Dateien installiert oder startet keinen Routingserver.

Für eine spätere Aktivierung sind die **konkreten** Konfigurationsänderungen zuerst lokal vorzubereiten und abzugleichen. Online-Schreiben weiterhin ausschließlich nach der projektweit geforderten konkreten Nutzerfreigabe; den jetzigen Datei-Upload übernimmt der Nutzer. Keine vollständige fremde `.env` übernehmen.

## Vorbereiteter eigener Router

`deploy/routing/compose.yaml` verwendet ORS **10.0.1**, nur das HGV-Profil und eine Bindung an `127.0.0.1:8088`. Ein Neustart erfolgt nicht automatisch. CPU, Container-RAM und Java-Heap müssen nach Prüfung des tatsächlichen Servers gesetzt werden; die Beispieldatei enthält bewusst keine erfundenen Kapazitätswerte. Docker und ein realer Europa-Graph standen für dieses Paket nicht zur Verfügung. YAML ist syntaktisch geprüft, Containerstart und Ressourcenbedarf sind nicht abgenommen.

Vor Inbetriebnahme erforderlich:

1. Zielserver, Docker, freie SSD, RAM/CPU, Backup und Zuständigkeit feststellen. Ressourcenbedarf anhand eines kontrollierten Graphaufbaus und paralleler Beispielanfragen messen. 1.500–3.000 Berechnungen/Monat allein belegen keine benötigte Servergröße.
2. Einen zusammenhängenden OSM-PBF-Datenstand mit tatsächlich geprüfter Abdeckung aller gewünschten Länder einschließlich Großbritannien/Türkei beschaffen. Lizenz/Attribution, Datum und Prüfsumme dokumentieren. Nicht ungeprüft annehmen, dass ein beliebiger „Europe“-Ausschnitt alle Gebiete enthält.
3. Ausreichend genaue, passend lizenzierte Ländergrenzen und belgische Regionsgrenzen in RFC-7946-GeoJSON beschaffen und kontrollieren. Der belgische amtliche CadGIS-Datensatz ist ein recherchierter Ausgangspunkt, noch kein importierter/qualitätsgeprüfter Datenstand. Grenzen müssen sich lücken-/überlappungsfrei ergänzen. Der CLI prüft Struktur, Code-Abdeckung und geschlossene Ringe, **keine** geografische Topologie oder Lizenzgültigkeit.
4. Quellnachweis-JSON mit `countries` und `regions`, jeweils `url`, `license`, `date`, erstellen. Danach z. B. auf einer isolierten Arbeitsmaschine ausführen (Pfade/Eigenschaftsnamen an den geprüften Datensatz anpassen):

```sh
php tools/routing/prepare-borders.php --countries=/daten/laender.geojson --regions=/daten/belgien.geojson --country-property=ISO_A2 --region-property=code --source=/daten/quellen.json --output=/daten/neue-routing-grenzen
```

Das neue Ausgabeverzeichnis enthält `borders.geojson`, `ids.csv`, `openborders.csv` und ein Hashmanifest. 49 Nicht-BE-Länder und die drei BE-Regionen ersetzen die Belgien-Gesamtfläche. Die privaten Router-IDs aus `RoutingCountries` sind **nicht** mit öffentlichen ORS-IDs kompatibel. Fehlende Gebiete und bestehende Ausgabeverzeichnisse werden abgewiesen. Diese Zuordnung und der Graph müssen gemeinsam versioniert/neu gebaut werden. `openborders.csv` enthält nur die Kopfzeile; Grenzvermeidungsfunktionen werden nicht verwendet und sind nicht Bestandteil der Abnahme.

5. Geprüfte Grenzdateien und `coverage.osm.pbf` außerhalb des Webroots in `deploy/routing/data/` für den Container bereitstellen. Der CLI erzeugt 0600/0700; bei der Bereitstellung gezielt Besitz-/Leserechte für den Containerbenutzer setzen, keine pauschal weltweiten Schreibrechte. Konfiguration und Quelldaten werden nur lesend eingebunden. Graph- und Log-Volumes benötigen ausreichende Kapazität und Überwachung.
6. `runtime.env.example` in eine gesonderte lokale Runtime-Konfiguration übernehmen und geprüfte Ressourcen setzen. Vor Start `docker compose --env-file runtime.env config` prüfen. Erst im freigegebenen Zielbetrieb starten. Graphaufbau, Status und reale Kontrollrouten abnehmen, dann erst WeConnect aktivieren.

Auf demselben Host kann WeConnect `TOLL_ROUTING_BASE_URL=http://127.0.0.1:8088/ors` verwenden, sofern PHP diese Loopback-Schnittstelle tatsächlich erreicht. Auf einem separaten Host sind HTTPS, ein vorgeschalteter Zugangsschutz mit Bearer-Prüfung, Netzwerkbeschränkung und `TOLL_ROUTING_TOKEN` erforderlich. ORS selbst wird durch das Setzen dieses Tokens in WeConnect **nicht** geschützt; der vorgeschaltete Dienst muss den Schutz durchsetzen. Schlüssel nicht in Logs/Quellcode ablegen. Die App liest die Werte über `App\Core\Env`.

Abnahmerouten: national, mehrere Länder, DE–BE–NL mit erneuter Einfahrt, jede belgische Region, Brüsseler Autobahn/Stadtwechsel und Regionsrand, GB/Fähre/Shuttle, Türkei und Abdeckungsrand, verschiedene Fahrzeugmaße, unerreichbare Ziele und Routerausfall. Gegen tatsächliche Strecken, Referenzkarten und später das amtliche Mautnetz prüfen. Keine geografische Freigabe aus den synthetischen Testkilometern ableiten.

## Prüfungen und Sicherheit

- 42 Parser-/Profil-/Summen-/Konfigurationsprüfungen; 14 lokale HTTP-/Service-/Speicherprüfungen mit synthetischem PDO und lokalem Fake-Router; neun Prüfungen des Grenzdaten-CLI. HTTP prüft tatsächlichen POST, alle Restriktionen, alter OSRM-Cachepfad, Speicherdaten, Fehler/Redirect/zu große Antwort ohne Fallback oder Wiederholung.
- Gemeinsamer Navigationstest bestanden. Lokaler Browser: 1440 px Desktop und 390 px Mobil, gemeinsame Kopf-Rücksprungaktion, kompakte `wc-section`/`wc-form-grid`/`wc-field`, fluchtende Eingaben, lange Firmennamen, Fehlerfarbe/Fokus/Erhalt der Eingaben, Länder-/BE-Zeilen, Profiländerung und veraltete Anfrage, Relationen hinzufügen/entfernen, unveränderte Speicherbedingung und abgeschalteter Router. JS erhält einen Inhalts-Hash. Screenshots unter `nachweise/maut-routen-20261027/`. Lokale Logo-Darstellung im synthetischen Harness unvollständig; keine produktive Designabnahme. Login, reale Kontosperre/Rollenentzug und echtes Datenbank-Neuladen wurden nicht durch diesen Browser-Harness nachgewiesen.
- PHP-Syntax, JS-Syntax und YAML-Parsing geprüft. Graphics-Check zeigt für die bearbeiteten Dateien keine neuen Treffer; der projektweite Bestand enthält Warnungen. Der breitere `dashboard_tools_services_test.php` scheitert bereits mit unverändertem Service an „Åland (AX)“ gegenüber „Åland“, vor den Routingchecks. Kein grüner Gesamttest behauptet und kein Nebenumbau durchgeführt.
- Bestehende fünf Webdateien vor Entwicklung und erneut vor Übergabe ausschließlich lesend mit dem Server verglichen: identische Ausgangshashes. Das ist ein Quellvergleich, keine Prüfung des ausgelieferten HTML im Zielsystem. Neue Erweiterungen werden erst mit diesem Paket lokal bereitgestellt.
- Eine normale Berechnung löst genau einen Router-POST aus; der vorhandene Speicherweg berechnet erneut. Kein zusätzlicher DB-Zugriff im neuen Router/Parser. Antwortlimit 16 MiB, 100.001 Koordinaten, Zeitlimits 5/35 Sekunden, keine Redirects/Proxies/automatischen Wiederholungen, TLS-Prüfung. Empfangene Texte werden bei Ausgabe escaped bzw. als Text gesetzt. Nur Koordinaten/Fahrzeugrestriktionen gehen an den eigenen Router, keine Firmennamen.
- Einzelmessung: 1.000 Normalisierungen der kleinen synthetischen Teststrecke etwa 12 ms, 2 MiB PHP-Spitzenspeicher. Kein Europa-/Parallel-Lasttest und kein Beleg eines Performancegewinns. Kartenqualität, Graphgröße, Serverlatenz und Last sind offen.

Betrieb: Daten-/Imageversionen und Hashes führen, Updates zunächst isoliert testen, Routerzugang und Ressourcen überwachen, geschützte Backups der Konfiguration und Quelldaten/Graphversionen halten. Keine neuen Kunden-/Adresslogs in der Integration. Für Rücknahme die vorherige Routerkonfiguration wiederherstellen bzw. den neuen Konfigurationsschlüssel entfernen; historische Routendaten nicht zurückspielen. Ein generischer OSRM-Rückweg darf fachlich nicht als Lkw-/Mautberechnung ausgegeben werden.

NIS2-relevanter technischer Umfang: Zugriffsschutz, Secret-Schutz, gepflegte Abhängigkeiten, begrenzte Fremdantworten, Verfügbarkeit und Wiederherstellbarkeit. Rechtliche/organisatorische Einordnung und Meldeprozesse bleiben bei `_manual/07-sicherheit-und-notfall.md` und dem dokumentierten Prüfstand in `mauttarif-import.md`; dieses Paket stellt keine NIS2-Konformität fest. Betreiber, Alarmierung und regelmäßige Update-/Wiederherstellungsprüfung sind vor Aktivierung festzulegen.

## Verifizierte technische Quellen

- [ORS 10.0.1 Release](https://github.com/GIScience/openrouteservice/releases/tag/v10.0.1), [Dockerbetrieb](https://giscience.github.io/openrouteservice/run-instance/running-with-docker), [Systemanforderungen](https://giscience.github.io/openrouteservice/run-instance/system-requirements).
- [HGV-Routingoptionen](https://giscience.github.io/openrouteservice/api-reference/endpoints/directions/routing-options), [Zusatzinformationen](https://giscience.github.io/openrouteservice/api-reference/endpoints/directions/extra-info/), [Wegkategorien](https://giscience.github.io/openrouteservice/api-reference/endpoints/directions/extra-info/waycategory): Highway-Bit für motorway/motorway_link, Ferry-Bit auch für Bahnshuttle. OSM-Kategorien ersetzen kein amtliches Mautnetz.
- [Graph-/Borders-Konfiguration](https://giscience.github.io/openrouteservice/run-instance/configuration/engine/profiles/build), [Grenzdatenformat](https://giscience.github.io/openrouteservice/run-instance/data).
- [Belgien: amtliche administrative Grenzen](https://financien.belgium.be/nl/experten-partners/open-patrimoniumdata/datasets/administratieve-eenheden).

Offene Gesamtergebnisse: echte Länder-/Regionsdaten und Routerabnahme; amtliches Mautnetz und präzise Brüsseler Tarifsegmente; vollständige Europa-Tarifabdeckung; Euro-/CO₂-/Achsprofile; Preis-, Währungs-/Steuer- und Sonderstreckenlogik; Anwendung der bereits vorbereiteten mandantenspezifischen NL-Korrektur; reproduzierbare Speicherung und produktive Abnahme.
