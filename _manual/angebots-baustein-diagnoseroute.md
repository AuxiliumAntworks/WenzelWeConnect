# OP-008: Baustein-Diagnoseroute im Mandantenmodus

Stand 15.10.2026: lokal geprüft und im normalen Projektordner zum Nutzerupload bereitgestellt. Kein Upload, keine Aktivierung oder produktive Abnahme.

## Umfang

Die vorhandene GET-Deklaration `/system/offers/load-block-check` erhält `tenantReady: true`. Der unveränderte Weg führt über `OfferController::loadBlockCheck()` und `OfferDiagnosticService::loadBlockCheck()` in die bestehende Diagnoseansicht. Er prüft ausschließlich das Vorhandensein von Tabellen/Spalten und zeigt die bereits vorhandenen technischen Requestinformationen. Er liest keine Angebote, Preise, Mandantenkontakte oder Kataloginhalte und speichert nichts.

Das bestehende Recht `offers.edit`, Anmeldung, MFA und eigene Geräteprüfung bleiben erforderlich. Ein aktiver globaler Sysadmin benötigt für diese technische Diagnose weiterhin keine Einzelberechtigung oder Mitgliedschaft; der vorhandene globale Superadminzugang bleibt erhalten. Die Diagnose ist kein mandantenbezogener Fachdatensatz, daher ist keine zusätzliche Mandantenwahl nötig. Query-Parameter mit Angebots-/Mandanten-IDs eröffnen keine Datenzugriffe. POST bleibt unregistriert. Die benachbarte tatsächliche Baustein-Ladefunktion wird nicht freigegeben.

Der Router sperrte bisher selbst diese reine Schema-Diagnose im lokalen Angebots-Mandantenmodus. GET und das vom Router abgeleitete HEAD sind nun erreichbar. Lokal ausgeschalteter Modus und `APP_ENV=production` behalten ihr vorheriges Verhalten. Keine Controller-, Fachlogik-, View-, Layout-, Asset- oder Schemaänderung.

**Zählung: 68 → 67 offen**, bei weiterhin 134 GET-/POST-Deklarationen: 67 mit `tenantReady`, 67 ohne. Übrig bleiben 19 Einstellungen/Kataloge, 16 Preisanfragen und 32 weitere Angebotsobjekt-/Nebenwege. HEAD zählt nicht zusätzlich. Abgeschlossen ist eine technische Diagnose, kein weiterer fachlicher Angebotsbearbeitungsschritt.

## Nachweise und Grenzen

Isolierte Kopie: `/private/tmp/weconnect-offer-block-diagnostic-20261015`. 13 betroffene Serverdateien vor Umsetzung sowie 14 Dateien vor Übergabe ausschließlich lesend abgeglichen, zusätzlich der benötigte Kontaktcontroller des Vorgängerpakets. Bestehender Diagnosecontroller, Dienst, Ansichten, Auth und Schema-Prüfer unverändert zum Serverstand. Die vorausgehenden lokalen Routenänderungen bleiben erhalten.

`tests/tenant_offer_block_diagnostic_http_test.py`: **133 HTTP-Prüfungen** mit echtem Router, Auth, Schema-Prüfern, Controller, Views und nativer MariaDB; 45 im lokalen Mandantenmodus, je 44 bei ausgeschaltetem bzw. Produktionsmodus. Vorherige 403-Sperre separat reproduziert. Geprüft sind vollständiges Schema, fehlende Gruppentabelle, fehlende Editor-Spalte, fehlende Baustein- und fehlende Angebotstabellen; alle Ausgaben bleiben gleich dem ursprünglichen Handler. GET/HEAD, unregistriertes POST, maskierte URL-Ausgabe, normale Benutzer mit/ohne Recht, Sysadmin, Superadmin, Kontosperre, Rollenansicht, fehlende MFA sowie Rollen-/Gerätewiderruf sind enthalten.

Jeder Aufruf läuft innerhalb einer nativen `READ ONLY`-Transaktion. Eine durchleitende PDO-Testklasse zeichnet die tatsächlich an MariaDB übergebenen SQL-Anweisungen auf: 886/879/879 Anweisungen in den drei Betriebsarten, ausschließlich SELECT/SHOW. SELECT auf fachliche Angebots-/Katalog-/Kontakttabellen wird vom Test ausdrücklich ausgeschlossen; SHOW-Prüfungen auf deren Schema bleiben erlaubt. Authentifizierungsabfragen und der bestehende Geräte-Einstellungswert sind erforderlich. Prüfsummen sämtlicher Testtabellen bleiben je HTTP-Aufruf gleich. Synthetische Datensätze zweier Mandanten werden weder ausgegeben noch verändert.

Die Sitzungserstellung und der Seitenrahmen sind Testhilfen; Auth/MFA/Geräteprüfung laufen danach unverändert. Der Arbeitsbereichsschalter ist nur in der Fixture aus. Die vollständige Mandanten-/Domainanmeldung ist nicht Gegenstand dieser Prüfung. Keine Produktionsdatenbank, echte Zugangsdaten oder Nachrichten. Zufällige Testdatenbanken, Sitzungen und Server werden entfernt; die lokale MariaDB ist durch Socket, Eigentümer, Marker, Datenpfad, abgeschaltetes Netzwerk und abgeschaltete Events abgesichert.

`tests/tenant_offer_block_diagnostic_browser_test.js`: zehn stabile Bildpaare bei 1400 und 390 px, jeweils vollständiger Stand und vier fehlende Schema-Zustände, **pixelgleich**. Reale HTTP-Ausgaben werden mit unveränderten lokalen UIkit-/Admin-/Design-System-Styles gerendert; Desktop/Mobil zusätzlich gesichtet. Der gemeinsame Produktivheader ist nicht eingebunden. Diese Prüfung belegt unveränderte Diagnoseinhalte, keine vollständige produktive Layoutabnahme. Bestehende Struktur- und PHP-/Python-/JavaScript-Syntaxprüfungen bestanden.

**Bestehende Layoutabweichungen bleiben offen:** Die lange technische Pfadangabe wird mobil abgeschnitten. „Zur Angebotsliste“ steht in der Diagnosekarte statt gemäß `_docs/grafik-und-designregeln.md`, Abschnitt „Layout / Seitenstruktur“, über `page_back_action()` im gemeinsamen Kopf. Dieses Routingpaket verändert keine Ansicht. Eine gesondert genehmigte Korrektur müsste den Pfad mobil lesbar halten und den Rücksprung bei unverändertem Ziel in den Kopf übernehmen; danach Desktop-/Mobil- und Zielsystemabnahme. Keine neue Layoutkonformität behauptet.

Nachweise: `_docs/pruefnachweise/angebots-baustein-diagnoseroute/`. Reproduktion in isolierter Kopie mit `tools/local-test/numbering-mariadb.sh start`, anschließend `python3 tests/tenant_offer_block_diagnostic_http_test.py`. Optional `WECONNECT_DIAGNOSTIC_CAPTURE` auf einen lokalen Ausgabeordner setzen; der Browservergleich liest diese HTML-Paare und schreibt über `WECONNECT_DIAGNOSTIC_SCREENSHOTS` lokale Bilder. Er benötigt vorhandenes Playwright/Chrome und lokale Assets. Tests/Nachweise nicht auf den Webserver übertragen.

## Upload und Rückweg

Eigene Laufzeitänderung: ausschließlich `app/Http/routes.php`. Weil diese gemeinsame Datei zusätzlich die bisherigen Nummernkreis-, Frachtmatrix-Hinweis- und Ansprechpartner-Freigaben enthält, umfasst das **kumulative** Manifest `angebots-baustein-diagnoseroute-upload.json` zwei Dateien:

1. `app/Http/Controller/ContactSettingsController.php` – unverändert geprüft aus dem vorausgehenden Ansprechpartner-Paket; erforderlich für dessen neue Routenmethode.
2. `app/Http/routes.php` – aktuelle gemeinsame Fassung einschließlich dieser Diagnosefreigabe.

Kein pauschaler Projektupload. Das neue Manifest ersetzt die älteren Routenhashes; keine frühere Routendatei zurückkopieren. Bei späterem Upload zwischenzeitliche Änderungen erneut abgleichen und erhalten. Keine neue Migration, Einstellung, Betriebsfreigabe, externe URL oder Abhängigkeit. Der Nutzer startet den Upload. Danach den normalen lesenden Diagnoseaufruf im Zielsystem prüfen; vollständige Angebots-Mandantenaktivierung bleibt ausgeschaltet.

Rückweg dieses Deltas: nur das zusätzliche `tenantReady` am Diagnose-GET entfernen, übrige Routen und Kontaktcontroller erhalten. Keine Datenbank zurückspielen, keine historischen Angebote oder PDFs ändern. Bereitstellung, Upload, Aktivierung und produktive Abnahme getrennt führen.

## Sicherheit und weitere Arbeit

Im Umfang berücksichtigt: unveränderte aktuelle Zugriffskontrolle, MFA/Gerätebindung, Maskierung technischer Ausgabe, belegte reine Metadatenprüfung ohne Fachdatenzugriff, unveränderte Betriebsfreigaben und kleiner dateibasierter Rückweg. Keine neuen Secrets oder Änderungen an Kryptografie, Audit-/Backup-/Meldeprozessen. Betriebliche Zuständigkeiten bleiben nach `07-sicherheit-und-notfall.md` geregelt.

Die am 15.10.2026 im vorausgehenden Nummernkreis-Paket geprüften offiziellen Grundlagen bleiben maßgeblich: [NIS2-Richtlinie](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de) und [NISG 2026 im RIS](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065), einschließlich Anwendungsbereich und § 51. Abrufgrenzen sind dort dokumentiert. Keine neue rechtliche Einordnung oder Behauptung einer NIS2-Konformität.

Offen bleiben Nutzerupload/Zielsystemprüfung, die genannten Bestandslayouts und die 67 Fach-/Nebenrouten. Die Leistungsgruppen sind bereits vorbereitet, benötigen aber die gemeinsame Anbindung mit der vollständigen signierten Angebotsansicht; einzelne Freigaben ihrer Dialoge würden diesen offenen Zusammenhang nicht schließen.
