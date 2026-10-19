# OP-008: Angebotsalias für Nummernkreise vollständig lokal angebunden

Aktueller kumulativer Routenstand: **67 offen** nach der Baustein-Diagnose. Für den aktuellen Routenhash und die Kontaktcontroller-Voraussetzung gilt [Baustein-Diagnoseroute](angebots-baustein-diagnoseroute.md) / `angebots-baustein-diagnoseroute-upload.json`; die unten beschriebenen Zahlen bleiben die Historie dieses Teilpakets.

**Früherer Zwischenstand 15.10.2026:** Vier zusätzliche Frachtmatrix-Hinweisaliase senkten die Zahl von 74 auf 70. Die Nummernkreisänderungen bleiben auch im jüngsten Ansprechpartner-Paket enthalten; maßgeblich ist der oben verlinkte aktuelle Uploadumfang mit 67 offenen Deklarationen.

Stand 15.10.2026: lokal durch den echten Router, Controller, View und Schreibdienst geprüft und im normalen Projektordner zum Nutzerupload bereitgestellt. Kein Upload, keine Aktivierung des Angebots-Mandantenmodus und keine produktive Abnahme durch dieses Paket.

## Ergebnis und Zählung

`GET /system/offers/settings` und `POST /system/offers/settings` verwenden bereits den bestehenden `OfferNumberingController::index`, hatten aber noch kein `tenantReady`. Dadurch sperrte die Angebots-Routengrenze im lokalen Mandantenmodus beide Aliasse vor dem bereits mandantengebundenen Controller. Der gleichwertige Haupteinstieg `/system/settings/offer-numbering` war erreichbar. Der Fehler wurde mit der unveränderten Routendatei über HTTP als 403 reproduziert.

Die zwei Angebotsdeklarationen erhalten nun `tenantReady: true`. Handler, `offers.templates`, Modulbereitschaft, Ansichtswechsel-Sperre, aktuelle Mandantenverwaltung, globale Sysadmin-Prüfung, CSRF, Formularsignatur, Versionsprüfung und atomarer Schreib-/Auditweg bleiben unverändert. Das bestehende Formular speichert weiterhin an `/system/settings/offer-numbering?tenant=…`; auch ein direkter POST zum alten Angebotsalias wird geprüft und führt nach Erfolg wie bisher mit 303 zum Haupteinstieg zurück. Es wird kein neuer Endpunkt ergänzt.

Aktuell: **134 Angebotsdeklarationen, 60 mit `tenantReady`, 74 ohne**. GET und POST werden separat gezählt. Die offenen Deklarationen verteilen sich auf 25 Einstellungs-/Katalog-, 16 Preisanfrage- und 33 weitere Angebotsobjekt-/Nebenwege. Die Reduktion 76 → 74 betrifft genau diese beiden Einstellungsaliase. Sie bedeutet keine Freigabe der gesamten Angebotsumstellung oder der vollständigen Angebotsdetailansicht.

## Prüfungen

Die Umsetzung erfolgte außerhalb des Uploadordners unter `/private/tmp/weconnect-offer-numbering-routes-20261015`. Neun betroffene Serverdateien wurden vor und nach der Arbeit ausschließlich lesend per SFTP abgerufen. Die acht Controller-/Service-/Berechtigungs-/View-/Modusdateien sind unverändert zum Projektstand. Eine zwischenzeitliche Impressumsroute wurde erhalten und war beim abschließenden Serververgleich ebenfalls vorhanden. Gegen diesen frischen Serverstand besteht das Laufzeitdelta ausschließlich aus den zwei Routenkennzeichnungen.

`tests/tenant_offer_numbering_routes_http_test.py` startet einen lokalen PHP-HTTP-Server und benutzt den tatsächlichen Routenkatalog, Router samt Angebotsgrenze, Controller, Formular, CSRF-/Signaturprüfer, Mandantendienste und MariaDB-Schreibweg. Der Test legt pro Betriebsart eine eigene Zufallsdatenbank auf einer geprüften Socket-Instanz an; kein `.env`, kein Produktionsbootstrap, keine operativen Daten, keine Nachricht. Kontrollen: Eigentümer/Instanzmarker/Datenpfad, Netzwerk deaktiviert, Events deaktiviert. Die Testdatenbanken und Sitzungen werden danach entfernt.

Bestanden in lokalem Mandantenmodus und simuliertem `APP_ENV=production` mit gesetztem, dort wirkungslosem `TENANT_OFFER_READS=1`:

- GET, HEAD und direkter POST des alten Alias; vorhandenes kanonisches Formularziel und 303-Rücksprung; Speichern und erneutes Laden.
- Identische HTML-Ausgabe von Alias und Haupteinstieg, abgesehen von kurzlebigen Signaturfeldern; korrekte getrennte Zählerquelle (Mandant bzw. bestehende Wenzel-Brücke), keine Änderung der Oberfläche.
- Fremder Mandant/Kontakt, veraltetes Formular, ungültige/fehlende Signatur, CSRF, ungültige Währung, altes Firmenformular und Zählerrücksetzung abgewiesen; nach abgewiesenen Schreibversuchen unveränderte Grundwerte, Zähler und Auditzeilen.
- Globaler Sysadmin ohne Mandantengrant, normaler Benutzer mit explizitem Schreibrecht, rein lesender Benutzer, fehlendes Recht, Kontosperre, Rollenentzug und Entzug der Delegation. Reale aktuelle Berechtigung im Mandantendienst; keine künstlichen Sysadmin-Mitgliedschaften.
- Die unfreigegebene Dokumentenroute bleibt im Mandantenmodus gesperrt.

Zusätzlich bestanden der bestehende native `tenant_offer_numbering_settings_mariadb_test.php` (unter anderem parallele Zählerfortschreibung, Fremdkontakte, Rollenentzug, Präfixkollision und vollständiger Audit-Rollback), `offer_numbering_settings_new_structure_test.php` sowie PHP-/Python-Syntaxprüfungen. Im ersten HTTP-Testlauf wurde die Erwartung einer manipulierten Signatur an das bestehende HTTP 403 angepasst; Laufzeitlogik unverändert. Eine fehlende Frontcontrollerdatei in der isolierten Strukturtestkopie wurde übernommen; danach bestand der Strukturtest.

**Nachweisgrenzen:** Anmeldung, Geräteprüfung, globale Routenrechte und Seitenrahmen sind in der HTTP-Fixture Testdoppel. Der Test belegt keine produktive Anmeldung/MFA oder visuelle Zielsystemabnahme. Keine View, kein Asset, keine Navigation und kein Formularlayout wurden geändert; das bestehende `page_back_action()` bleibt in der unveränderten View erhalten. Es wurde kein neuer Desktop-/Mobil-Screenshotvergleich durchgeführt. Eine etwaige allgemeine Überarbeitung bestehender Formulargestaltung ist nicht Bestandteil dieses Routenpakets.

Prüfnachweise: `_docs/pruefnachweise/angebots-nummernkreis-routen/verification.json`, `http-final.log` und beide Serververgleichsprotokolle. Reproduktion: isolierte Kopie ohne `.env`, `bash tools/local-test/numbering-mariadb.sh start`, anschließend `python3 tests/tenant_offer_numbering_routes_http_test.py`. Die beiden neuen Testdateien gehören nicht auf den Webserver.

## Nutzerupload, Rückweg und offener Abschluss

Eigener Laufzeitumfang: ausschließlich `app/Http/routes.php`, gemäß `angebots-nummernkreis-routen-upload.json`. Die Datei enthält den erhaltenen gemeinsamen Projektstand einschließlich der separat bearbeiteten Impressumsroute. Ihr abschließend gelesener Server-Ausgangsstand und sämtliche unveränderten Voraussetzungen sind im Manifest festgehalten. Bei einem späteren Upload zwischenzeitliche Änderungen erneut vergleichen und erhalten; keine ältere gesamte Routendatei blind darüberkopieren. Ältere Routenhashes anderer Teilpakete beschreiben Zwischenstände; für dieses Delta ist das neue Manifest maßgeblich.

Keine neue Migration, kein Datenimport, kein Assetwechsel, keine Einstellung und kein Job erforderlich. Die bestehenden Nummernkreis-/Mandantentabellen und aktuellen Dienste bleiben Voraussetzung. Keine Produktivnummer zu Testzwecken reservieren. Die globale Angebotsaktivierung bleibt gesperrt und wird hier nicht geändert.

Nach Nutzerupload den regulären Einstellungsaufruf und beide Methoden des Alias im passenden freigegebenen Zielkontext abnehmen. Ein produktiver Schreibtest benötigt einen konkreten autorisierten synthetischen Testfall. Da der Angebots-Mandantenmodus weiterhin nur lokal möglich ist, ist dieses Paket keine produktive Mandantenfreigabe. Abschlusskriterium für die Übergabe: hochgeladener aktueller Routenstand und Zielsystemprüfung getrennt bestätigen.

Rückweg: ausschließlich die beiden neuen `tenantReady`-Argumente entfernen und andere inzwischen erfolgte Routenänderungen erhalten. Damit werden die alten Aliasse im Mandantenmodus wieder gesperrt; der kanonische mandantengebundene Einstellungsweg bleibt erhalten. Keine Änderung an gespeicherten Nummern, Grundwerten oder Auditdaten und kein Datenbank-Restore.

## Sicherheits- und NIS2-Bezug

Risikobezogen geprüft sind Mandantentrennung, aktueller Zugriff, Sysadmin-Regel, Formularintegrität, atomare Protokollierung, konkurrierende Zähler und rückbaubare Bereitstellung. Keine neue Abhängigkeit, Runtime-URL, Secret-, Verschlüsselungs-, MFA-, Backup- oder Jobkonfiguration. Verantwortlichkeiten, Vorfallbehandlung, Meldeprozesse und Wiederherstellung bleiben nach `07-sicherheit-und-notfall.md` organisatorisch zu führen.

Die offizielle [NIS2-Richtlinie](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de) wurde am 15.10.2026 aufgerufen; der direkte Abruf scheiterte an der vorgeschalteten JavaScript-Prüfung. Die geltende [RIS-Fassung des NISG 2026](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065), insbesondere die Einordnung §§ 24–28 und Inkrafttretens-/Übergangsbestimmungen § 51, wurde lesend geprüft. Konkrete Betreiberbetroffenheit und organisatorische Fristen bleiben gesondert zu klären. Dieses begrenzte technische Paket begründet keine NIS2-Konformitätsaussage.
