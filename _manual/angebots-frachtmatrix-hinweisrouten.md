# OP-008: Bestehende Frachtmatrix-Hinweisrouten im Mandantenmodus

Aktueller kumulativer Routenstand: **67 offen** nach der Baustein-Diagnose. Für den aktuellen Routenhash und die Kontaktcontroller-Voraussetzung gilt [Baustein-Diagnoseroute](angebots-baustein-diagnoseroute.md) / `angebots-baustein-diagnoseroute-upload.json`; die unten beschriebenen Zahlen bleiben die Historie dieses Teilpakets.

Stand 15.10.2026: lokal geprüft und im normalen Projektordner zum Nutzerupload bereitgestellt. Kein Upload, keine produktive Aktivierung oder Zielsystemabnahme durch dieses Paket.

## Abgeschlossener Umfang

Die jeweils vorhandenen GET-/POST-Deklarationen `/system/offers/tariff-matrix` und `/system/offers/matrix-admin` erhalten `tenantReady: true`. Sie bleiben an `OfferSettingsController::offerScopedFreightNotice` und das Recht `offers.tariffs` gebunden. Das ist die bereits ausgelieferte, statische Hinweisseite zur angebotsgebundenen Frachtkostenpflege. Ihre vier Links, Texte und Darstellung bleiben unverändert. Die alte zentrale Matrixverwaltung wird dadurch nicht wieder aktiviert; im Handler findet weder Lesen noch Speichern von Tarif-, Angebots- oder Katalogdaten statt. Bei POST bleibt die vorhandene CSRF-Prüfung wirksam.

Vorher sperrte die Angebots-Routengrenze diese statischen Aliasse im lokalen Mandantenmodus mit HTTP 403, während der Haupteinstieg unter `/system/settings/tariff-matrix` dieselbe Seite ausgab. Dieser Fehler wurde mit dem unveränderten Routerstand über HTTP reproduziert. Nun sind alle vier bestehenden Methoden durch den tatsächlichen Router geprüft. Der ausgeschaltete Modus und `APP_ENV=production` behalten ihren bisherigen Ablauf.

Die Zählung sinkt **74 → 70**: 134 Angebotsdeklarationen, 64 mit `tenantReady`, 70 ohne; davon 21 Einstellungen/Kataloge, 16 Preisanfragen und 33 weitere Angebotsobjekt-/Nebenwege. GET und POST zählen einzeln. Hier werden vier vorhandene Hinweisrouten abgeschlossen, keine vier Frachtbearbeitungsfunktionen neu umgesetzt. Die vollständige Angebotsansicht, eigentliche Kalkulationsabläufe und Gesamtaktivierung bleiben gesondert offen.

## Nachweise

Isolierte Arbeitskopie: `/private/tmp/weconnect-offer-freight-notice-routes-20261015`. Neun betroffene Serverdateien vor Umsetzung und vor Übergabe ausschließlich lesend per SFTP abgeglichen. Controller, View, gemeinsame UI-Ausgabe, Auth-/Sysadmin-/Geräteprüfung und Routengrenze stimmen mit dem Projekt-Ausgangsstand überein. Das vorhandene Nummernkreis-Routenpaket und parallele Änderungen bleiben erhalten.

`tests/tenant_offer_freight_notice_http_test.py` prüft über einen lokalen PHP-HTTP-Server mit **echtem Auth, Router, CSRF-Prüfer, Controller und View** drei Betriebsarten: lokaler Mandantenmodus, lokal ausgeschalteter Modus und Produktionsmodus bei gesetztem, dort unwirksamem Angebotsflag. **214 HTTP-Anfragen bestanden.**

- GET, HEAD und POST beider Aliasse; bytegleiche Ausgabe gegenüber dem Haupteinstieg und erhaltene Linkziele. Eingereichte Mandanten-/Matrix-IDs, Aktions- und Preisfelder aktivieren keine Datenoperation.
- Normaler Benutzer mit/ohne Tarifrecht, aktiver globaler Sysadmin ohne Einzelgrant/Mitgliedschaft, gesperrtes Konto, Rollenentzug in laufender Sitzung und gewählte eingeschränkte Rollenansicht. Bestehender globaler Superadminzugang zu dieser statischen Seite bleibt unverändert.
- Fehlende Anmeldung/MFA, gültiges eigenes Gerät und nachträglicher Gerätewiderruf; ungültiges/fehlendes CSRF auf POST. Die benachbarte unfreigegebene Bausteinroute bleibt gesperrt.
- Jeder HTTP-Aufruf lässt die Testdatenbank bytegleich. Die Request-Verbindung ist zusätzlich mit SQLite `query_only` schreibgeschützt; Angebots-, Tarif-, Katalog- und Mitgliedschaftstabellen existieren nicht. Ein versehentlicher fachlicher Datenzugriff würde scheitern.

Außerdem bestanden `tests/offer_settings_new_structure_test.php` und die PHP-/Python-Syntaxprüfungen. Alle Testdaten, Geräte und Sitzungen sind synthetisch; keine Produktionsdatenbank, `.env`, Nachricht oder echte Geräteanmeldung. Die temporären Datenbanken, Sitzungen und Server werden vom Test entfernt bzw. beendet.

**Nachweisgrenzen:** Die Sitzungserstellung und der gemeinsame Seitenrahmen sind Testhilfen; die reale Anmelde-/MFA-/Geräteprüfung nach Sitzungserstellung läuft unverändert. Der Arbeitsbereichsschalter ist in der Fixture aus; eine vollständige Mandanten-Login-/Domainabnahme ist nicht enthalten. SQLite prüft hier die lesenden Auth-Abfragen und den datenfreien Seitenhandler, keine MySQL-Schreiblogik. Keine View-/Asset-/Navigationsänderung und kein neuer Desktop-/Mobil-Screenshotvergleich; keine produktive visuelle Abnahme behauptet.

Reproduktion: in isolierter Kopie `python3 tests/tenant_offer_freight_notice_http_test.py` (PHP mit PDO SQLite erforderlich). Die Testdateien und Nachweise gehören nicht auf den Webserver. Protokoll und strukturierte Zählung: `_docs/pruefnachweise/angebots-frachtmatrix-hinweisrouten/`.

## Nutzerupload und Rückweg

Eigene Laufzeitänderung: ausschließlich **`app/Http/routes.php`**, gemäß `angebots-frachtmatrix-hinweisrouten-upload.json`. Die bereitgestellte gemeinsame Routendatei enthält zusätzlich das bereits geprüfte Nummernkreisdelta des Vorgängerpakets. Das neue Manifest ersetzt dafür den vorherigen Routenhash; keine früheren Routendateien zurückkopieren. Frischen Serverausgangsstand und unveränderte Abhängigkeiten enthält das Manifest. Zwischenzeitliche Änderungen vor einem späteren Upload erneut abgleichen und erhalten.

Keine neue Migration, Einstellung, Abhängigkeit, Runtime-URL, Job- oder Assetänderung. Der Nutzer startet den Upload. Anschließend aktuellen Routenstand und regulären lesenden Seitenaufruf im Zielsystem prüfen; die vollständige Angebots-Mandantenaktivierung bleibt ausgeschaltet. Das lokale Ergebnis ist noch keine produktive Abnahme.

Rückweg: nur die vier hinzugefügten `tenantReady`-Argumente entfernen; Nummernkreisfreigaben und andere zwischenzeitliche Änderungen erhalten. Die Aliasse sind dann im Mandantenmodus wieder gesperrt; die bestehenden Einstellungswege bleiben erhalten. Keine Datensicherung zurückspielen oder historische Angebote verändern.

## Sicherheit und Betrieb

Risiko und Maßnahmen: keine tarifbezogenen Datenzugriffe trotz Routenfreigabe; unveränderte aktuelle Konto-/Rollen-, MFA-/Geräte- und CSRF-Prüfungen; belegter lesender Ablauf und eng begrenzter Rückweg. Keine neuen Secrets, Kryptografie-, Logging-, Backup- oder Meldeprozesse. Organisatorische Zuständigkeiten, Vorfälle und Wiederherstellung bleiben nach `07-sicherheit-und-notfall.md` zu behandeln.

NIS2-Rechtsquellen und Nachweisgrenzen wurden am 15.10.2026 im vorausgehenden Nummernkreis-Routenpaket geprüft: [NIS2-Richtlinie](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de), [geltendes NISG 2026 im RIS](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065), insbesondere Anwendungsbereich und § 51. Dieses anschließende Routenpaket ändert weder rechtliche Einordnung noch betriebliche Zuständigkeiten. Betreiberbetroffenheit und organisatorische Pflichten bleiben gesondert zu klären; keine NIS2-Konformitätsaussage.
