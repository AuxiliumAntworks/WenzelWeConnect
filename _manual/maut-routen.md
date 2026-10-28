# Mautrechner: Länder und belgische Gebiete aus der bestehenden Route

## Stand 28.10.2026

Lokal umgesetzt und geprüft. Nach Nutzerupload fehlten 206 Geodatendateien; diese wurden am 28.10.2026 mit ausdrücklicher Online-Freigabe ergänzt. **Alle 2.038 Paketdateien serverseitig hashgleich geprüft; direkte serverseitige Länderanalyse erfolgreich. Produktive Browserabnahme nach erneuter Berechnung noch offen.** Kein eigener Lkw-Router, keine Docker-/ORS-Installation, keine neue `.env` und keine Migration. Die am 27.10. zurückgezogene ORS-Vorbereitung bleibt zurückgezogen.

Der vorhandene Tools-Eintrag **Mautrechner** führt auf `/system/tools/route-distance`. Die bestehende Adresserfassung, mehrere Relationen, Gesamtdistanz/Fahrzeit, Tauschfunktion und Kundenspeicherung bleiben erhalten. Die neue Tabelle ergänzt die bestehende dunkle Ergebniskarte; der gemeinsame Kopf-Rücksprung `page_back_action()` und die übrigen Beschriftungen bleiben erhalten.

## Umsetzung und Datenstand

Der vorhandene OSRM-Aufruf fordert nun vollständige GeoJSON-Geometrie und Abschnittslängen an (`overview=full`, `geometries=geojson`, `annotations=distance`, weiterhin `steps=false`, `alternatives=false`). Keine zweite Routenberechnung, keine Rückwärtsgeokodierung je Punkt. Die originalen Abschnittslängen werden an tatsächlichen Polygon- und Rastergrenzen aufgeteilt; kein bloßes Abtasten einzelner Wegpunkte. Ganzzahlige Meter werden summenerhaltend gerundet.

- Geodaten für 50 Länder einschließlich Großbritannien und Türkei. Wiederholt durchfahrene Länder werden zusammengefasst. Länder ohne Abdeckung, Lücken und widersprüchliche Ländergrenzen bleiben gesondert unbekannt.
- Belgien: Flandern, Wallonien, Brüssel aus amtlichen Regionsgrenzen. Für Brüssel Straßenarten Autobahnen und Stadtstraßen aus expliziten OSM-Straßenklassen. Fehlende oder mehrdeutige Straßenzuordnung bleibt unbekannt. Genaue Koordinatenkanten, lediglich Start-/Zielbruchstücke mit 0,2 m Rundungstoleranz innerhalb derselben Kante; keine nächste-Straße-Näherung.
- **Quellgrenze:** OSM-Länderextrakte tragen Änderungsdaten vom 07.05.2023. Amtliche belgische Versionswerte: Brüssel 02-06-26; Flandern/Wallonien 25-08-26. OSM-Brüsseler Straßenstand 24.10.2026. Der Abruf am 28.10.2026 beweist keine aktuelle Ländergeometrie. Datenstand und Attribution werden angezeigt; Rohquellen/Versionen/Hashes stehen in den Manifesten.
- Eine DE–BE–FR-Kontrollroute enthält 5 m ohne Länderzuordnung. Der unabhängige Schnitt mit den vollständigen Ausgangspolygonen bestätigt diese Lücke; sie wird als **5 m** angezeigt, nicht zu „0,0 km“ verborgen. Nicht zugeordnet bedeutet niemals mautfrei.

**Länder-/Gebietskilometer sind keine mautpflichtigen Kilometer.** OSM-Straßenart und Verwaltungsgrenze beweisen keine konkrete Mautpflicht. Es fehlen die Zuordnung zum amtlichen Mautnetz, Betreiber, Ein-/Ausfahrten, Sonderstrecken und anschließend Fahrzeug-/Tarifwahl und Mautsumme. Die bestehende Straßenroute garantiert keine Lkw-Befahrbarkeit. Der Import offizieller Mautsätze und die mandantenweise interne NL-Korrektur bleiben getrennte, noch anzubindende Pakete.

Quellen und Lizenzen: [Geodatenbeschreibung](../data/route-areas/README.md). Reproduzierbarer Abruf und Aufbereitung: [CLI-Anleitung](../tools/route-areas/README.md). Die Python-Werkzeuge laufen ausschließlich zur Vorbereitung; auf dem PHP-Webserver ist kein Python-/Routingdienst nötig.

## Cache, Speicherung und Fehlerverhalten

Neuer Cache-Namensraum `driving-v2-full-geometry`; alte Cachezeilen und gespeicherte Kundenrouten bleiben unverändert. Beim ersten Abruf einer Route wird deren Geometrie im vorhandenen `raw_json` gespeichert, zusammen mit der geografischen Aufteilung. Algorithmus- und Geodatenmanifest-Hashes bestimmen die Auswertungsversion. Bei Datenänderungen wird die vorhandene Geometrie einmal neu ausgewertet und das Ergebnis aktualisiert, ohne neue externe Route.

Fehlende/inkonsistente Geodaten oder nicht unterstützte Geometrie lassen Gesamtdistanz und Fahrzeit sichtbar; die Zusatzaufteilung meldet „nicht verfügbar“. Ein Fehler des Routendiensts bleibt ein Fehler, ohne erfundene Ersatzroute. HTTP-Antwort maximal 16 MiB, Geometrie maximal 100.001 Punkte; lokale Dateien mit Größen-/Hashprüfung und kleinen Request-Caches. Historische gespeicherte Kundenrouten zeigen weiterhin ihre gespeicherten Gesamtwerte; keine nachträgliche Umdeutung als historische Länderaufteilung. Neue Länderwerte entstehen bei einer ausdrücklichen Neuberechnung.

Ein Adresswechsel während einer Anfrage verwirft deren inzwischen unpassendes Ergebnis. Eine neue Auswahl aus der bestehenden Adresssuche blendet das alte Ergebnis aus. Das verhindert, dass neue Adressen noch die vorherige Länderaufteilung zeigen.

## Prüfungen und Messgrenzen

- 30 synthetische Geometrie-/Grenz-/Straßen-/Rundungs-/Fehlerprüfungen.
- 27 Prüfungen an fünf aufgezeichneten echten OSRM-Antworten: Brüssel, DE–BE–FR, AT–SI–IT, Türkei, Großbritannien; Antwortintegrität, Ländersequenzen, Summen, Belgien-Untergebiete und Cacheversion. Zusätzlich unabhängige Shapely-Schnitte mit vollständigen Ausgangspolygonen: alle Länderwerte innerhalb 1,1 m Rundungstoleranz bestätigt.
- 14 lokale HTTP-/Service-/Cache-/Speicherprüfungen; ein Routingaufruf beim Erstlauf, keiner beim Cachetreffer oder Datenversionswechsel. Sieben bisherige Service-/Speicherprüfungen und gemeinsamer Navigationstest erfolgreich. PDO synthetisch; keine Produktionsdatensätze verändert, kein echter DB-Lasttest.
- Browser Desktop 1440 px und Mobil 390 px: vorher/nachher, unveränderte Adressfeldpositionen, gemeinsamer Rücksprung, Asset-Hash, lange Namen, vollständige/teilweise/nicht verfügbare Aufteilung, 5-m-Rest, Adresswechsel, Tausch, Relationen hinzufügen/entfernen und bestehende Speicherbedingung. Keine JavaScriptfehler oder horizontaler Seitenüberlauf. Bestehende UIkit-Tabelle in bestehender Ergebniskarte; kein neues CSS. Das Markenlogo fehlt ausschließlich im isolierten Vorschau-Harness bereits im Ausgangsstand. Keine produktive visuelle Abnahme und keine reale Kontosperren-/Rollenentzugsprüfung durch den Auth-Stub.
- PHP-/JavaScript-/Python-Syntax geprüft. Standard-Designaudit erfolgreich. Grafikcheck vor/nach bytegleich mit bestehenden Warnungen. Dateibezogener Designaudit: dieselben sechs bestehenden Hinweise auf Inline-Styles/Hexfarben im bestehenden JavaScript; keine zusätzlichen Hinweise durch die Erweiterung. Keine fachfremde Überarbeitung dieser Stellen.
- Alle 2.029 referenzierten Geodatendateien vollständig gegen Manifest-Hashes und Laufzeit-Größengrenzen geprüft. Größte Grenzkachel 962.673 Bytes, größte Straßendatei 4.135.114 Bytes. Geodaten einschließlich Manifesten rund 59 MB dezimal.
- Fünf identische isolierte Service-Läufe je Stand mit lokaler Brüssel-Testantwort: Median Erstlauf vorher 5,55 ms / danach 136,54 ms; Cache vorher 0,02 ms / danach 1,08 ms. Vorher/nach jeweils 4 vorbereitete SQL-Ausführungen kalt und 3 im Cache; unveränderte Schema-DDL separat, nicht mitgezählt. Neuer Geodatenstand verursacht einmal zusätzlich ein Cache-UPDATE. Identischer HTTP-Fixtureinhalt in beiden Ständen zur Isolierung der Rechenmehrarbeit; keine Aussage über reale Übertragungszeit. Tatsächliche vollständige OSRM-Antworten sind größer als frühere Antworten ohne Geometrie.
- Fünf reale Antwort-Fixtures: zusätzliche Auswertung lokal 4–131 ms, wiederverwendete Auswertung etwa 1 ms, gemeinsamer PHP-Spitzenspeicher 40 MiB. Einzelgerät/Dateicache, keine Zusage für Produktivlast oder Parallelbetrieb. Cache- und Plattenwachstum im Betrieb beobachten; keine automatischen Löschungen historischer Daten.

Nachweise: `nachweise/maut-routen-20261028/`. Alte ORS-Nachweise bleiben ausschließlich historische Dokumentation. Der bekannte frühere Dashboard-Sammeltestfehler zur Åland-Beschriftung wurde nicht fachfremd bearbeitet; dieser Sammeltest ist keine bestandene Abnahme dieses Pakets.

## Sicherheits- und Betriebsgrenzen

Keine neue HTTP-Route oder Berechtigung. Bestehender Controller mit Anmeldung, aktuellen Kundenrechten, CSRF und bisherigen Speicherprüfungen bleibt unverändert. Geodaten enthalten keine Kundendaten; der bereits verwendete Router erhält wie bisher Start-/Zielkoordinaten. Keine weiteren externen Aufrufe pro Routenpunkt. Lokale Daten werden schreibgeschützt verarbeitet, Dateien/JSON-Größen und Hashes geprüft, Fehler ohne Adressen oder Secrets protokolliert. Regionsergebnisse werden per `textContent` ausgegeben. Die vorhandenen Cache-/Mandantenregeln werden nicht erweitert oder umgangen.

NIS2-Bezug im beauftragten Umfang: begrenzte Ressourcen, nachvollziehbare Quellen und Abhängigkeiten, Integritätsprüfung, bestehender Zugriffsschutz und wiederherstellbare Bereitstellung. Betriebliche/rechtliche Einordnung und Meldeprozesse verbleiben beim bestehenden Handbuch `_manual/07-sicherheit-und-notfall.md`; keine neue Aussage über rechtliche Betroffenheit oder NIS2-Konformität. Aktualisierung der Python-Aufbereitung und ihrer Abhängigkeiten sowie der Geodaten bleibt eine kontrollierte Betreiberaufgabe.

## Upload und Rückweg

**Exakter Umfang:** `maut-routen-upload.json`, Abschnitt `runtime`, einschließlich sämtlicher dort aufgeführter Dateien unter `data/route-areas/`. Sechs PHP-/View-/JavaScript-Laufzeitdateien plus vollständiges Geodatenpaket. Tests, Nachweise und CLI-Aufbereitung gehören zum Projekt, müssen nicht auf den Webserver. Keine vollständigen Projekt-/`.env`-Uploads.

Am 28.10.2026 vor Bereitstellung sechs betroffene Bestandsdateien einschließlich Navigation ausschließlich per SFTP lesend mit lokalem Ausgangsstand verglichen: identisch. Zwei Routing-Einstellungsschlüssel und relevante Umgebungsvariablen lesend geprüft: keine Überschreibung des vorhandenen Standardrouters. PHP am Server 8.3.6. Kein Login-/Geräte-/Berechtigungsweg dafür geändert, keine Online-Schreibaktion.

1. Die drei zu ersetzenden Bestandsdateien `RouteDistanceService.php`, `route-distance.php`, `route-distance.js` sichern. Neue Klassen und komplette Geodatendateien bereitstellen; Daten vor ihren Manifesten, Service/View/JavaScript zuletzt. Bei nicht atomarem Upload kann die Zusatzaufteilung kurz fehlen; Gesamtentfernung bleibt verfügbar.
2. PHP-Leserechte auf `data/route-areas/` sicherstellen. Keine Migration, Cronaktivierung oder neue Einstellungen notwendig. Der Tools-Menüpunkt ist laut gelesenem Navigationsdateistand bereits vorhanden und wird in diesem Paket nicht erneut verändert.
3. Nach Nutzerupload bei normalem Neuladen tatsächliche JS-Hash-URL, Browserfehler, Länder-/Belgienaufteilung und bestehenden Speicherablauf im freigegebenen Testkontext prüfen. Produktive Abnahme ist noch offen; keine operativen Kundendaten als Wegwerftest verwenden.
4. Rückweg: nur die drei gesicherten Bestandsdateien wiederherstellen. Neue Geodaten/Klassen können unbenutzt verbleiben. Keine Datenbankrücksicherung und keine Löschung inzwischen gespeicherter Kundenrouten. Der alte Cache-Namensraum bleibt erhalten.

Offen bis zum fertigen Mautrechner: aktuelles/amtliches Mautnetz und vollständige offizielle Tarife für den gewünschten Länderumfang, Fahrzeugwahl, belastbare Tarifzuordnung, Mautsumme, Anwendung der internen NL-Korrektur sowie produktive Abnahme. Details: `mauttarif-import.md`.

## Nachtrag: behobener unvollständiger Geodatenupload

Fehlerbild „Die Länder-/Mautgebietsaufteilung ist nicht verfügbar“ für Hoboken–Amsterdam: Grenzindex, Grenzmanifest und weitere Geodatendateien fehlten. Unveränderte Cachegeometrie mit 1.812 Punkten lokal und nach Ergänzung direkt auf dem Server ausgewertet: 52.245 m Belgien/Flandern, 115.772 m Niederlande, keine unbekannten Anteile. Ausschließlich 206 ausdrücklich freigegebene fehlende Dateien ergänzt, kein Überschreiben abweichender Dateien und keine DB-Änderung. [Diagnose, konkrete Freigabe und Nachprüfung](nachweise/maut-routen-20261028-upload-repair/README.md).
