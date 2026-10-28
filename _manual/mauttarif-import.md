# Mauttarifimport aus offiziellen Quellen

Stand: 27.10.2026. Auftrag: eigener Import statt kostenpflichtiger Routing-/Maut-API. Zielumfang bleibt Europa einschließlich Großbritannien und Türkei mit einstellbaren Fahrzeugmerkmalen.

## Ergänzung 28.10.2026

Offizielle Tarifanzeige und manuelle Aktualisierung je amtlicher Quelle in den Einstellungen sowie Fahrzeugangaben im bestehenden Mautrechner lokal umgesetzt und geprüft. Frischer Gesamtimport: 14 Adapter, 460 Tarifdatensätze, 14 Abrufe. Paket und Grenzen: [Mautgebühren und Fahrzeugangaben](mautgebuehren-und-fahrzeugangaben.md). Noch nicht online bereitgestellt oder produktiv abgenommen.

## Tatsächlicher Stand des ursprünglichen Importpakets

Erstes abgegrenztes Importpaket, **kein vollständiger Europa-Mautrechner**. Das erste Paket mit 328 Tarifsätzen aus elf Quellen in sieben Ländern wurde isoliert lokal abgerufen, geparst und versioniert gespeichert. Die Ergänzung aus der Nutzerreferenz fügt 132 RDW-Tarifdatensätze für drei niederländische Zeiträume hinzu. Insgesamt liefern 14 Quelladapter 460 Datensätze; darin sind alternative amtliche Veröffentlichungen enthalten, keine 460 addierbaren Tarifpositionen. Die neue RDW-Quelle und die niederländische Staatscourant-Quelle wurden zusätzlich gemeinsam live geprüft (180 Datensätze, zwei Abrufe). Der Importer verändert die Weboberfläche und OSRM-Entfernungsberechnung nicht. Die anschließend ergänzte mandantenbezogene NL-Korrektureinstellung ist als getrenntes Paket in `maut-einstellungen.md` dokumentiert; Routenanbindung weiterhin offen. Keine Produktivdateien, Datenbanken, Einstellungen, Jobs oder operativen Datensätze verändert; keine Anbieterbuchung, kein KI-Dienst. Keine Tarife werden automatisch für Routenberechnungen aktiviert.

| Quelle | Import | Grenze |
|---|---:|---|
| DE / Toll Collect | 60 Kilometertarife, CO₂ 1–4, Gewicht/Achsen, Euro-Klasse | Befreiungen, Sondermaut und Streckennetz fehlen |
| AT / ASFINAG | 24 Lkw-Grundtarife, Achsen/CO₂/Euro | A12, Streckenmaut, Brenner-Nacht und sonstige Sonderregeln fehlen |
| BE / Viapass | 132 Regional-/Gewichts-/Emissions-Tarife | Sondermaut und Straßennetz fehlen |
| GB / GOV.UK | 24 HGV-Levy-Tarife, Gewicht/Euro/Dauer | Keine vollständige UK-Maut: Brücken, Tunnel, M6, Umweltzonen und Befreiungen fehlen |
| NL / Staatscourant | 48 Gesamttarife | Nur 01.09.–31.12.2026, keine Fortschreibung |
| NL / RDW | jeweils 44 Gesamttarife für Juli–August 2026, September–Dezember 2026 und 2027 | Getrennte Quellkennungen je Zeitraum; alternative Veröffentlichung, nicht zum Staatscourant addieren; keine gesonderte Euro-6+-Spalte |
| PL / KAS | je 8 Lkw-Tarife für A/S und G/GP | Konzessionsautobahnen und Straßennetz fehlen |
| TR / KGM | je 6 Klassen für vier Brückentariflisten | Autobahn-Einfahrts-/Ausfahrtsmatrizen fehlen; Tarife sind keine Durchfahrtsberechtigung |

Offizielle URLs, Verlag/Betreiber und Grenzen stehen in `App\Services\Toll\SourceCatalog` und jedem Importdatensatz. `--coverage` listet 50 Länder einschließlich der ausdrücklich noch nicht implementierten Länder. Kein fehlender Datensatz wird als mautfrei oder als 0 interpretiert. Jede Quelle ist als `coverage=partial`, `calculation_ready=false` markiert.

## Ausführen

PHP 8.5 mit DOM, cURL und JSON; für PDF-Quellen zusätzlich eine gepflegte Poppler-Installation mit `pdftotext` im PATH des ausführenden Betriebssystembenutzers. Keine neuen Composer-Pakete. Der vorhandene Web-Bootstrap und `.env` werden absichtlich nicht geladen; es gibt keine DB-Verbindung.

```sh
php tools/import-toll-rates.php --list
php tools/import-toll-rates.php --coverage
# Öffentliche Quellen abrufen und prüfen, ohne dauerhafte Tarifdateien:
php tools/import-toll-rates.php
php tools/import-toll-rates.php --source=de,at,be
php tools/import-toll-rates.php --source=nl-rdw-2026-base,nl-rdw-2026-reduced,nl-rdw-2027
# Tatsächlicher Import in ein eigenes, nicht öffentlich erreichbares Verzeichnis:
php tools/import-toll-rates.php --write --output=/absoluter/kanonischer/pfad/toll-import
```

Der Zielpfad muss absolut, kanonisch (ohne symbolische Links) und außerhalb eines `public`-Verzeichnisses liegen. Unter macOS ggf. `/private/tmp/...` statt `/tmp/...` verwenden. `--write` benötigt immer einen ausdrücklich angegebenen Zielpfad. Einen Cronjob richtet dieses Paket nicht ein. Eine Ausführung auf dem Produktivserver ist ein eigener Online-Schreibzugriff und benötigt die bereits projektweit festgelegte konkrete Nutzerfreigabe.

Exitcode 0 bedeutet: alle **ausgewählten Quellen** technisch erfolgreich geprüft/importiert. Er bedeutet weder vollständige Länderabdeckung noch fertige Mautberechnung. Exitcode 1 bedeutet Fehler; Details stehen im JSON-Bericht. Bei Teilfehlern können unabhängige Quellen erfolgreich importiert sein. PDF-Zwischendateien werden auch im Prüfmodus nur temporär erzeugt und anschließend entfernt.

## Daten und Wiederholung

- `evidence/<sha256>.bin`: Originalantworten, einschließlich der offiziellen PDF-Verweisübersichten.
- `versions/<source>-<sha256>.json`: unveränderliche Tarifversionen mit Quellhash, Parser-Version, Gültigkeit, Währung, Einheit, Steuerkennzeichnung, Tarifmerkmalen und Originalzellen.
- `latest/<source>.json`: atomar aktualisierter Verweis auf die letzte erfolgreiche Version, einschließlich letzter erfolgreicher Prüfzeit.
- `source-state.json`: Ergebnis des letzten Versuchs je Quelle. Ein Fehler bleibt erkennbar, auch wenn eine frühere Tarifversion vorhanden ist.
- `runs/*.json`: Laufberichte mit Fehlern und Messwerten.

Identische Quelldaten erzeugen keine zweite Tarifversion. Eine Preisänderung erzeugt eine neue Version; frühere Versionen bleiben erhalten. Änderungen anderer Seitenbestandteile können ebenfalls neue Quellversionen erzeugen. Fehlerhafte/mehrdeutige/strukturveränderte Antworten ersetzen keine erfolgreiche Version. Fremde PDF-Hosts werden abgewiesen. Eine globale Dateisperre verhindert parallele Importe in dasselbe Verzeichnis. Eine Quelle wird pro Lauf nur einmal geladen, auch wenn mehrere Parser dieselbe Übersicht benötigen oder der Abruf dieser Übersicht fehlschlägt.

Beträge sind dezimale Strings mit vier Nachkommastellen, keine gerundeten Floatpreise. Deutsche Cent-Beträge werden exakt in Euro umgerechnet; die Summe der deutschen Tarifanteile wird zusätzlich gegen den Gesamtbetrag geprüft. Gültigkeit wird aus der Quelle gelesen; bei der befristeten niederländischen Bekanntmachung wird der explizite Zeitraum überprüft. Unbekannte Steuerbehandlung bleibt `not_stated_in_table`. Ein späterer Verbraucher muss vor Verwendung Währung, Steuerbehandlung, Gültigkeit, letzte erfolgreiche Prüfung, Fehlerstatus und fachliche Vollständigkeit prüfen. Ein beliebiger historischer Datensatz ist kein aktueller Tarifnachweis. RDW-Perioden werden anhand der konkreten Abschnittsüberschrift geprüft und getrennt gespeichert; das Enddatum ist inklusive. Fehlt die angeforderte Periode, erfolgt kein Rückgriff auf eine andere Tabelle. Die Jahresperiode 2027 endet am 31.12.2027; keine unbefristete Verlängerung. Der RDW-Abruf wird für alle drei Adapter wiederverwendet. Parser-Version 2 erzeugt beim ersten erneuten Import auch für bestehende Quellen eine neue nachvollziehbare Version; alte Versionen bleiben bestehen.

## Nachweise

- `php tests/toll_import_test.php`: Original-HTML/PDF-Fixtures mit Integritätshashes; erwartete Tarifzahlen und Kontrollbeträge; Bus-/Lkw-Trennung; Cent-/Euro-Umrechnung; Perioden; Fehler bei ungültigen Zahlen/Datum/Währung/Quellen; Wiederholbarkeit, Historie, parallele Sperre, Quellfehler und Hostbegrenzung.
- 168 Prüfungen nach der RDW-Erweiterung: zusätzlich alle 44 gemeinsamen Klassen gegen den Staatscourant, Euro-/CO₂-Zuordnung, Periodenenden, fehlendes Jahr, veränderte Klassen/Einheiten, unvollständige und doppelte Tabellen. Syntaxprüfung aller acht Laufzeitdateien und des Tests.
- Ergänzungsnachweise: `nachweise/mauttarif-import-rdw-20261027/`; Referenzbewertung: `mautrechner-referenz-20261027.md`. Vier niederländische Adapter live importiert, 180 Datensätze, zwei HTTP-Abrufe, 1.207 ms, 2 MiB PHP-Spitzenspeicher. Die drei neuen Adapter erzeugen zusammen nur einen zusätzlichen Seitenabruf. Diese Einzelmessung ist kein Lasttest und kein Nachweis einer Beschleunigung gegenüber dem ersten Gesamtimport.
- Erfolgreicher realer Abruf-/Importlauf: `nachweise/mauttarif-import-20261027/live-import-report.json`.
- Lokale Probeimportdaten: `nachweise/mauttarif-import-20261027/probeimport/` (keine aktive Laufzeitdatenquelle).
- PDF-Tabellen Polen A/S und Osmangazi vor Parserfreigabe zusätzlich visuell geprüft. Andere PDF-Fixtures anhand ihrer vollständigen extrahierten Tarifzeilen geprüft; keine pauschale visuelle PDF-Abnahme behauptet.
- Probelauf: 11 Quellen, 328 Tarifsätze, 13 HTTP-Abrufe, 7.270,8 ms, PHP-Spitzenspeicher 4 MiB. Netzwerkabhängige Einzelmessung, kein Lasttest und kein Vorher/Nachher-Vergleich mit einem bestehenden Importer. Poppler-Prozessspeicher ist in PHPs Speicherwert nicht enthalten.

Ein realer Integrationsfehler wurde reproduziert: `Accept-Language: de` leitete Viapass `/nl/tarieven/` auf `/de/` ohne Tariftabelle weiter. Der Importer setzt deshalb keinen davon abweichenden Sprachheader; die festgelegte Quell-URL bestimmt die Sprache. Der anschließende Viapass-Einzelabruf und Gesamtimport waren erfolgreich.

## Sicherheit und Betrieb

Feste offizielle Quellhosts, ausschließlich HTTPS, Zertifikatsprüfung, erneute Hostprüfung nach Weiterleitungen, Auflösung auf öffentliche IPv4-Adressen mit DNS-Pinning, keine Proxy-Übernahme, keine Cookies/Zugangsdaten und keine Kundendatenübertragung. Pro Antwort maximal 8 MiB, begrenzte Verbindungs-/Abrufzeit. HTML wird ohne Skriptausführung und ohne externe Entitätsauflösung verarbeitet. PDF-Verarbeitung ohne Shellinterpolation, maximal zehn Seiten, 15 Sekunden und 2 MiB Text-/Fehlerausgabe. Poppler bleibt als native Abhängigkeit zu aktualisieren und im Betrieb mit angemessenen Prozessressourcen zu begrenzen. Speicherdateien werden mit Modus 0600 angelegt; neue Verzeichnisse 0700.

Der Betrieb muss Importfehler überwachen, Quelländerungen prüfen, Speicherwachstum überwachen und das Importverzeichnis mit Versionen/Belegen sichern. Bei Problemen den Importlauf aussetzen und erfolgreiche historische Versionen erhalten; kein Datenbank-Rollback nötig. Keine automatische Tarifaktivierung und keine versteckten Fallbackpreise. Eine spätere Webverwaltung muss aktuelle Berechtigungen, Sysadmin-Regel und Mandantentrennung gesondert anbinden. Diese CLI schafft keinen neuen HTTP-Zugriffspfad.

NIS2-Prüfbezug im betroffenen Umfang: sichere Abhängigkeiten/Parser, Verfügbarkeit, nachvollziehbare Änderungen und Wiederherstellbarkeit. Offizielle Grundlagen: [Richtlinie (EU) 2022/2555](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de), [NISG 2026 § 2](https://ris.bka.gv.at/Dokumente/Bundesnormen/NOR40273861/NOR40273861.html), [österreichische Behörde zu Inkrafttreten und Übergang](https://www.bundesamt-cybersicherheit.gv.at/faq/gesetzgebung.html). Letztere bestätigt das vollständige Inkrafttreten am 01.10.2026. Die konkrete organisatorische/rechtliche Betroffenheit von Wenzel wurde in diesem technischen Paket nicht festgestellt; keine NIS2-Konformitätsaussage. Betriebliche Zuständigkeiten/Meldeprozesse verbleiben beim bestehenden Betriebshandbuch `_manual/07-sicherheit-und-notfall.md`; keine organisatorischen Änderungen durch dieses Paket.

## Offene Arbeitsliste zum Gesamtauftrag

1. **Offen: vollständige Europaabdeckung.** Alle in `--coverage` mit `not_implemented` geführten Länder benötigen eigene amtliche Quellen, Parser und belastbare Kontrollfälle. Abschluss erst mit belegt vollständiger Abdeckung der erforderlichen Lkw-Tarife, einschließlich Ausnahmen. Schweiz: gefundener älterer offizieller PDF-Link antwortete beim direkten Abruf mit HTTP 404; nicht als funktionierende Quelle eingebaut. Dänemark: Quelle enthält sowohl aktuelle als auch vorbehaltlich Gesetzesbeschluss für 2027 geplante Tarife; noch keine geprüfte Gültigkeitszuordnung implementiert.
2. **Offen: Vollständigkeit der sieben begonnenen Länder.** Die oben konkret benannten Sondertarife, Befreiungen, Zeitregeln, Vignetten sowie Konzessions-/Autobahnmatrizen fehlen. Die amtliche türkische Übersicht enthält 20 Dokumentverweise; umgesetzt sind davon die ersten vier Brückentariflisten. Kein vollständiger Türkeiimport.
3. **Offen: befristete und kommende Tarife.** NL 2027 ist jetzt über die RDW-Quelle importiert. Die befristeten Perioden sind getrennt und werden nicht automatisch als aktuell ausgewählt. Alle Länder benötigen einen nachgewiesenen Aktualisierungs-/Gültigkeitsablauf einschließlich Tarifwechseln. Abruf eines alten amtlichen Dokuments allein beweist nicht, dass inzwischen kein neuer Tarif gilt.
4. **Teilweise lokal umgesetzt: Strecken-/Länderaufteilung.** Das bestehende OSRM-Werkzeug liefert jetzt die vollständige Route; lokale Grenzdaten teilen sie nach Ländern und amtlichen belgischen Regionen auf, Brüssel zusätzlich nach OSM-Straßenarten. Geodaten für 50 Länder, darunter Großbritannien und Türkei. Bekannte Grenze: Länderdateien 2023, geografische Lücken/unklare Straßen bleiben ausdrücklich unbekannt. Noch offen: amtliche mautpflichtige Straßen, Betreiber, Ein-/Ausfahrten und Sonderstrecken. Gesamtkilometer eines Landes dürfen nicht pauschal mit einem Mautsatz multipliziert werden. Siehe [Routing-Stand und Nachweise](maut-routen.md).
5. **Teilweise lokal umgesetzt: Fahrzeugangaben; automatische Mautberechnung offen.** Achsen, technische Massen, Euro-/CO₂-Klasse und Fahrtdatum pro Relation samt Speicherung/Wiederöffnung sind lokal geprüft. [Paket vom 28.10.2026](mautgebuehren-und-fahrzeugangaben.md). Tools-Eintrag „Mautrechner“ vorhanden. Nutzerkorrektur **kein eigener Lkw-Router** umgesetzt; der vorhandene RouteDistance-/OSRM-Ablauf bleibt Grundlage. Länder-/Belgien-Aufteilung lokal vorbereitet; amtliches Mautnetz, Tarif-/Euro-/CO₂-/Achszuordnung und Mautsumme fehlen noch. Bestätigt und lokal bereitgestellt: NL-Abzug mit Ausgangswert 12,50 € als separate interne Korrektur, Betrag **je Mandant** in den Einstellungen wartbar. Anwendung auf die tatsächlich ermittelte NL-Maut bleibt offen. Siehe [Maut-Einstellungen](maut-einstellungen.md).
6. **Offen: produktive Bereitstellung/Ausführung/Abnahme der Tarif-/Fahrzeugerweiterung.** Neues Paket lokal bereitgestellt; kein Upload und keine Aktivierung. Importerdependencies und `pdftotext` am 28.10.2026 auf dem Server lesend geprüft und vorhanden; betroffene lokale Baseline-Dateien stimmen mit dem Server überein. Drei Tariftabellen und Fahrzeugspalte fehlen noch. Migrationen 473/474 erforderlich. Tatsächlicher Webimport unter PHP-FPM, Betriebssystemrechte auf das neue Bundle, Monitoring und Zielsystemabnahme offen. Keine automatische zeitgesteuerte Aktualisierung eingerichtet.

## Uploadumfang

Acht neue Laufzeitdateien: `tools/import-toll-rates.php` und die sieben im Importmanifest genannten PHP-Dateien unter `app/Services/Toll/` (weitere Dateien dort gehören zum getrennten Einstellungspaket). Exakte Pfade/Hashes: `mauttarif-import-upload.json`. Keine Migration, kein Composer-Update, keine `.env`-Änderung, keine Assetänderung. Testdaten, Nachweise und Dokumentation bleiben im normalen Projektordner, müssen für den Betrieb nicht hochgeladen werden. Den Upload führt der Nutzer aus. Geprüfte lokale Skripte sind nicht gleichbedeutend mit aktiviertem oder produktiv abgenommenem Mautrechner.
