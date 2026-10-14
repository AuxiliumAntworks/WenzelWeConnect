# Persönliche Ansichtseinstellungen

Stand: 13.10.2026. Bisherige Listen-Einstellungsseite produktiv lesend auf Desktop/Mobil aufgenommen und Dateien mit dem Server abgeglichen. Ergänzung der persönlichen Angebotsart lokal geprüft und zum Nutzerupload bereitgestellt; diese Ergänzung noch nicht hochgeladen oder produktiv abgenommen. [Aktuelles Ergänzungspaket](ansichtseinstellungen-angebotsart.md).

## Bedienung und Geltungsbereich

Benutzermenü → **Ansichtseinstellungen** (`/system/view-settings`), auf Desktop und Mobil aus derselben Menüliste. Listenlängen sowie seit Nutzerauftrag 13.10.2026 die bevorzugte PDF-Vorlage neuer Angebote:

- Angebotsart bei neuen Angeboten: keine Vorauswahl, Jahresofferte oder Tagespreisofferte. Pro Benutzer über `view.offer_pdf_template` gespeichert; nur beim erstmaligen GET eines neuen Angebots und nur für verfügbare aktive PDF-Vorlagen übernommen. POST-Auswahl, bestehende Angebote, Kopien/Versionen und Bausteine unverändert. Voraussetzung für die Angebotswirkung ist das PDF-Vorlagenpaket einschließlich Migration 414.
- Standard-Listenlänge: 25, 50 oder 100 Einträge.
- Kundenliste: separat 100, 250 oder 500 Einträge.
- „Bisherige Vorgabe“ erhält beziehungsweise reaktiviert die bestehenden Bereichsvorgaben (beispielsweise 25, bei Umsatzbuchungen 50 und bei Kunden 100). Ohne persönliche Speicherung ändert sich nichts.

Die Vorgaben gehören zum angemeldeten Benutzer und gelten mandantenübergreifend. Sie ändern keine Berechtigungen, verfügbaren Datensätze oder fachlichen Filter. Explizite `per_page`-Werte aus Listen, offenen Tabs und bestehenden Links haben weiterhin Vorrang. Beim Wechsel einer Vorgabe werden nur die gespeicherten Seitenzahlen und Listenlängen der betreffenden Listenfamilie zurückgesetzt; Suche, Sortierung und andere Filter bleiben bestehen. Weitere Sitzungen erkennen geänderte Vorgaben beim nächsten Aufruf; explizite URL-Werte bleiben erhalten.

Anbindung über `PaginationService`, die registrierten Listenfilter in `AdminFilterMiddleware` und den eigenen Kundenlistenweg; die Ansprechpartner-Livesuche übernimmt den bereinigten serverseitigen Wert. Eigenständige Ausgaben mit festem fachlichem Limit, Exporte und Microsoft-Mailabruflimits werden nicht umgebaut.

## Betrieb, Bereitstellung und Rückweg

Konkreter Umfang und SHA-256-Werte: `ansichtseinstellungen-upload.json`. Alle neun Laufzeitdateien als zusammengehöriges Paket bereitstellen. Neue Service-, View- und Controllerdateien zuerst, danach die bestehenden Verbraucher; Routen und Menü zuletzt. Vollständig temporär übertragen und atomar austauschen. Keine neuen CSS-/JS-Dateien; die kleine JavaScript-Vorbelegung ist Teil der serverseitigen PHP-View und benötigt keine separate Asset-Version.

Keine neue Migration, Konfiguration, externe Laufzeitquelle oder Abhängigkeit. Voraussetzung ist die vorhandene Migration `299_user_preferences.sql`, die bereits das Benutzerprofil verwendet. Neue Schlüssel: `view.list_length`, `view.customer_list_length`. Der Wert `0` bedeutet Bereichsvorgabe. Ohne erreichbare Präferenztabelle behalten Listen ihre alten Vorgaben; die Einstellungsseite zeigt einen Fehler und deaktiviert das Speichern. Fehlerdetails und Zugangsdaten werden nicht ausgegeben.

Vor Upload die bisherigen neun Dateipositionen sichern (bei drei neuen Dateien deren vorherige Abwesenheit berücksichtigen). Rückweg: nur die sechs geänderten Bestandsdateien aus der zugehörigen Sicherung wiederherstellen; die neuen unreferenzierten Klassen/Views können verbleiben. Datenbank und Präferenzwerte nicht zurückspielen oder löschen. Der Nutzer führt den Upload selbst durch. Nach Upload normal neu laden, Menü und Seite auf Desktop/Mobil prüfen sowie mit autorisiertem Testkonto speichern/neuladen und die Listenwirkung kontrollieren. Keine operativen Angebote oder Kunden für Tests verändern.

## Prüfungen und Nachweisgrenzen

- Ausgangsstand der sechs geänderten Laufzeitdateien per lesendem SFTP-Abgleich mit dem Server verglichen: identisch. Produktives Profil und Benutzermenü lesend aufgenommen.
- PHP-Syntax der neun Laufzeitdateien bestanden. Bestehende Benutzerpräferenz-, Kundenlisten- und Ansprechpartner-Paginierungstests bestanden. Neue GET-/POST-Routen explizit mit `Router::LOGIN` geprüft.
- `tests/user_view_preferences_test.php`: echte isolierte MariaDB, alle Auswahlkombinationen speichern/lesen, Rücksetzen, ungültige Werte ohne Teiländerung, Benutzertrennung, aktiver Sysadmin ohne Einzelgrant, normaler Benutzer, Rollenentzug auf normale Rolle, gesperrte/deaktivierte/fehlende Konten, unveränderte andere Präferenzen, fehlendes Schema, Paginierung und Filtererhalt bestanden.
- `tests/user_view_settings_http_test.py`: tatsächlicher Controller in synthetischer Loopback-Testumgebung, CSRF, Validierungsfehler, Speichern/Neuladen, zweite Sitzung, fremde übergebene Benutzer-ID, gesperrtes Konto, Standard-/Kundenwerte und Filtergedächtnis bestanden. Der Fixture-Login ersetzt die produktive Authentifizierung; deren MFA-/Geräteprüfung bleibt im unveränderten `Auth::requireLogin()`.
- Browserprüfung der tatsächlichen View und der gemeinsamen Header-/Menüfragmente mit globalen Assets: Desktop, 390 px und 320 px; leere Vorgaben, 50/250 und längste Werte 100/500, Erfolgsmeldung, Speichern/Reload, mobile Navigation und langer synthetischer Benutzername. Desktop-Felder exakt gleiche obere Kante und 44 px Höhe; mobil einspaltig, kein horizontaler Überlauf. Rücksprung genau einmal im gemeinsamen Kopf über `page_back_action()`. Die Ansprechpartnerübersicht hat vorher/nachher keinen eigenständigen Rücksprung; ihre Darstellung bleibt unverändert, nur die JS-Vorbelegung ist angepasst. Kein visueller Vollvergleich dieser unveränderten Bestandsansicht.
- `graphics-guidelines-check.php`: keine neuen Risikosignale gegenüber dem Ausgangsstand. Bestehende globale Warnungen nicht in diesem Auftrag verändert.
- Bekannter unabhängiger Bestandsfehler: `router_declarative_permissions_test.php` scheitert vor und nach der Änderung an der vorhandenen öffentlichen Route `/system/login/device-request`. Nicht im Auftrag korrigiert.
- Offen: produktive Desktop-/Mobilabnahme und Speichern nach Nutzerupload; hierfür ist der tatsächlich ausgelieferte Stand erforderlich. Keine Fertig- oder Produktivabnahmebehauptung.

Lokale Tests: `bash tools/local-test/view-settings-mariadb.sh start`, dann `php tests/user_view_preferences_test.php`. Für UI/HTTP: `php tests/support/user_view_settings_router.php`, anschließend `php -S 127.0.0.1:8876 -t public tests/support/user_view_settings_router.php` und `python3 tests/user_view_settings_http_test.py`. Nur synthetische Datenbank, lokale Socketinstanz ohne Netzwerk/Events; kein `.env`- oder Produktivdatenbankzugriff. Testdateien nicht produktiv hochladen.

## Sicherheit und NIS2

Risikogerechter Umfang: sichere Wartung, Zugriffsschutz, Integrität und Verfügbarkeit gemäß [NIS2, Artikel 21](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de). Österreichische Einordnung am 10.10.2026 anhand [NISG 2026 im RIS](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065), insbesondere §§ 24–28 (Anwendungsbereich), § 32 und § 51 (Inkrafttreten/Übergang), geprüft. § 51 knüpft das allgemeine Inkrafttreten an neun Monate nach Kundmachung und den folgenden Monatsersten; spezielle Übergangsregeln bleiben zu beachten. Die konkrete rechtliche Einstufung des Betreibers ist weiterhin betrieblich zu klären; diese rein persönliche Anzeigepräferenz benötigt keine Änderung betrieblicher Melde- oder Zuständigkeitsprozesse. Keine Konformitätsbehauptung.

Maßnahmen: bestehende Anmeldung/MFA/Geräteprüfung, CSRF, Benutzer-ID ausschließlich aus der Sitzung, aktuelle Kontoaktivität beim Zugriff und unter Zeilensperre in der Schreibtransaktion, strikt erlaubte Zahlenwerte, feste Limits, vorbereitete SQL-Statements, getrennte Benutzerschlüssel, keine Mandantendaten, keine Secrets oder neuen externen Abhängigkeiten. Änderung im bestehenden Auditweg als `user.view_preferences.updated` mit Vorher/Nachher protokolliert (bestehendes Best-Effort-Verhalten). Die Einstellungsseite wird nicht gecacht. Prüfungen und Rückweg siehe oben; organisatorische Vorfall-, Backup- und Wiederherstellungsverantwortung bleibt bei den im Betriebshandbuch benannten Verantwortlichen.
