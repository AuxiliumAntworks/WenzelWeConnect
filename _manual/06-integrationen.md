# Externe Integrationen und Datenimporte

## Übersicht

| Integration | Zweck | Voraussetzung |
| --- | --- | --- |
| Microsoft Entra/Graph | Login, Profil, Kalender, Kontakte, Mail lesen/senden | `curl`, OpenSSL, Entra-App, HTTPS-Redirects |
| OneDrive | Offsite-Backup | `rclone`, geschützte Konfiguration |
| MariaDB/MySQL | operative Datenbank | `pdo_mysql` |
| Translogica (MSSQL) | Adressabgleich/-import, Umsatzimport je Auftrag | `pdo_sqlsrv` (Plesk-PHP 8.5) |
| Shipping.net | Unabhängiger Unternehmensabgleich; neuer Umsatzimport wartet auf Format | Adress-CSV, Zuordnungen, Dateirechte |
| BMD | UID-/Adressimport | Importdateien, Cron, Dateirechte |
| OpenAI | Kontaktdaten aus Signaturen oder kopiertem Text erkennen | optionaler Projekt-API-Key, API-Abrechnung, cURL, ausgehendes HTTPS |
| EU-VIES | UID-Prüfung | ausgehendes HTTPS/cURL |
| HMRC | britische VAT-Prüfung | HMRC-App, Client ID/Secret, cURL/OpenSSL |
| OSRM/Nominatim/OSM/Overpass | Routing, Geocoding, Adresskarte (Intermodal-Karten seit 05.11.2026 entfernt) | ausgehendes HTTPS/cURL, Browserzugriff für Tiles |
| EZB/BMWET | Kurse und Treibstoffdaten | ausgehendes HTTPS oder manuelle Pflege |

Die verbindliche Liste externer URLs und Auslöser steht in `_docs/externe-quellen.md`.

## OpenAI: Ansprechpartner aus Signaturen erkennen

Die direkte Anlage `/system/customer-contact/create`, die kundengebundene Anlage und Bearbeitung `/system/customer-contact/edit?customer_id=…` (bei bestehenden Kontakten zusätzlich `id=…`) und die Anlage aus einem Angebot `/system/offers/customer-contact/create` bieten neben der lokalen Signaturerkennung den Button **Mit OpenAI erkennen**. Ohne Konfiguration ist dieser deaktiviert. Bestehende Zugriffsrechte (`customers.edit` bzw. `offers.edit`) und die Freigabegrenzen des Angebotswegs im Mandantenbetrieb gelten weiterhin. Es wird kein Ansprechpartner automatisch gespeichert und keine Firma automatisch ausgewählt. Im kundengebundenen Formular bleiben Unternehmens- und Kontakt-ID unverändert; die KI ergänzt ausschließlich leere Kontaktfelder. Alle Einstiege verwenden dieselbe Konfiguration und das gemeinsame Frontend-Asset; für die Erweiterung der kundengebundenen Seite sind keine neue Route oder Migration erforderlich.

### OpenAI einrichten

1. In der [OpenAI Platform](https://platform.openai.com/) ein eigenes Projekt für WeConnect anlegen und die API-Abrechnung mit Zahlungsmethode/Guthaben einrichten. Ein ChatGPT-Abonnement ersetzt die API-Abrechnung nicht.
2. Einen Projekt-API-Key erstellen, vorzugsweise für ein Servicekonto. Bei eingeschränkten Keys den Aufruf `POST /v1/responses` erlauben. Kein organisationsweiter Admin-Key erforderlich.
3. Das konfigurierte Modell im Projekt freigeben. Standard ist `gpt-4.1-mini`; es unterstützt Responses und Structured Outputs. Ein anderes Modell muss beide Funktionen und den verwendeten `max_output_tokens`-Parameter unterstützen.
4. Projektbudget, Ausgabenbenachrichtigungen und passende Rate-Limits einstellen; die Wirkung eines gewünschten harten Kostenlimits gesondert in der Platform prüfen.
5. Für die Verarbeitung der Kontaktangaben die projektspezifischen Datenkontrollen festlegen. Keine freiwillige Datenfreigabe für Modelltraining erforderlich. Quellen: [Betrieb und API-Schlüssel](https://developers.openai.com/api/docs/guides/production-best-practices), [Modell](https://developers.openai.com/api/docs/models/gpt-4.1-mini), [Datenkontrollen](https://developers.openai.com/api/docs/guides/your-data).

### WeConnect konfigurieren

Unter **Einstellungen → System → KI-Einstellungen** (`/system/settings/ai`) verwalten Superadmins und Sysadmins den installationsweiten OpenAI-Zugang. Dieselbe Seite erscheint über den gemeinsamen Katalog in Übersicht, Desktop- und Mobilmenü. Bis zum ersten Speichern gelten die folgenden Vorgaben aus `_manual/env.example` in der geschützten serverseitigen `.env`:

```dotenv
CONTACT_SIGNATURE_AI_ENABLED=1
CONTACT_SIGNATURE_OPENAI_API_KEY=HIER_DEN_PROJEKT_API_KEY_EINTRAGEN
CONTACT_SIGNATURE_OPENAI_MODEL=gpt-4.1-mini
```

Keine echten Schlüssel in Repository, Screenshots oder Supportprotokolle übernehmen. Das Passwortfeld der KI-Einstellungen zeigt einen vorhandenen Schlüssel niemals an. Der Zugang ist installationsweit und unabhängig von den KI-Einstellungen für Startseiten-Begrüßungen. Die Kontakterkennung übernimmt deren Zugang nicht. Nach dem ersten Speichern haben Aktivierung, Modell und Erkennungsregeln der Einstellungsseite Vorrang vor den `.env`-Vorgaben. Bei Rotation entweder den weiterhin verwendeten `.env`-Key ersetzen oder in der Seite „Neuen Schlüssel speichern“ wählen. Zum Abschalten den Aktivierungsschalter der Seite deaktivieren. Die normale Kontakterfassung und lokale Erkennung funktionieren weiter. Keine Datenbankmigration notwendig.

PHP benötigt cURL, JSON und mbstring sowie einen gültigen CA-Zertifikatsspeicher. Nur der Server muss `https://api.openai.com:443` erreichen; es ist keine zusätzliche Browser-CSP-Freigabe nötig. Verbindungsaufbau maximal 5 Sekunden, Gesamtaufruf maximal 25 Sekunden, keine automatischen kostenpflichtigen Wiederholungen. Jeder Browseraufruf verwendet CSRF und die bestehende Sitzung. Maximal fünf Versuche pro Minute und Sitzung über beide Einstiege zusammen; dies ist kein installationsweites Ausgabenlimit.

### Einstellungsseite und Schlüsselverwaltung

Die Seite verwaltet Aktivierung, Modell, Anrede-Ableitung, Telefon-/Mobilformatierung und zusätzliche Regeln/Beispiele (höchstens 6.000 Zeichen). Die vollständige wirksame Anweisung ist in einem globalen Accordion lesbar. Feste Grundregeln, Feldschema, Eingabe-/Antwortgrenzen, Berechtigungen, CSRF, Zeitlimits und `store: false` werden dadurch nicht aufgehoben. Die Checkboxen steuern tatsächlich die Extraktionsanweisung; die Telefon-Checkbox steuert zusätzlich die serverseitige Formatierung. Änderungen gelten ab der nächsten Anfrage. Bereits gefüllte Kontaktfelder bleiben erhalten.

Speicherung erfolgt atomar als geschützter JSON-Eintrag `contact_signature_ai_secret_config` in der vorhandenen Tabelle `offer_settings`; keine Migration. Eine Formularrevision verhindert das Überschreiben zwischenzeitlicher Änderungen. Das gemeinsame SQL-Audit schützt den gesamten Einstellungswert; ein zusätzlicher Audit-Eintrag enthält keine Schlüssel oder Promptinhalte.

- **Beibehalten:** Leeres Passwortfeld verändert den vorhandenen Zugang nicht.
- **Neuen Schlüssel speichern:** Verschlüsselte Ablage mit AES-256-GCM und einem aus `APP_KEY` abgeleiteten, ausschließlich für diese Funktion verwendeten Schlüssel. Ein sicherer `APP_KEY` mit mindestens 32 Bytes und PHP-OpenSSL sind notwendig. Bei Wiederherstellung Datenbank und zugehörigen `APP_KEY` zusammen verwenden; `APP_KEY` nicht ohne Schlüsselrotation ändern.
- **Schlüssel aus .env verwenden:** Expliziter Wechsel zur bestehenden Umgebungsvariable; eventuell gespeicherter Schlüssel wird entfernt. Die `.env` selbst wird nicht geändert.
- **Schlüssel deaktivieren:** Entfernt den gespeicherten Zugang und unterbindet den Rückfall auf den `.env`-Key. Eine aktivierte Checkbox allein reicht dann nicht für API-Aufrufe.

### Rechnerisches OpenAI-API-Restguthaben

Der Abrechnungsbereich derselben geschützten KI-Einstellungsseite zeigt Restguthaben, Verbrauch und Ausgangsguthaben in USD sowie den letzten erfolgreichen Abruf. `OpenAiCreditService` zieht die Summe der tatsächlichen `amount.value` aus `GET https://api.openai.com/v1/organization/costs` vom konfigurierten Ausgangsguthaben ab. Keine Tokenpreistabelle und keine Projektfilter: Die Kosten der gesamten Organisation des Admin-Keys zählen. Die bestehende Kontakterkennung und Startseiten-KI bleiben unabhängig.

In der geschützten serverseitigen `.env` konfigurieren (Vorlage: `_manual/env.example`):

```dotenv
OPENAI_ADMIN_API_KEY=
OPENAI_PREPAID_INITIAL_CREDIT=20.00
OPENAI_CREDIT_START_DATE=
```

Den tatsächlichen **Organization Admin API Key** ausschließlich auf dem Server eintragen. Er ist getrennt vom Projekt-Key der Kontakterkennung, wird nicht in deren Formular/DB-Konfiguration übernommen und niemals an Browser oder Logs ausgegeben. Keine echten Keys in Repository, Screenshots oder Supportprotokolle aufnehmen. Bei Rotation diesen separaten Eintrag ersetzen. Ein leerer Admin-Key deaktiviert den Kostenabruf.

`OPENAI_CREDIT_START_DATE` muss den tatsächlichen Beginn des relevanten Kostenzeitraums als `YYYY-MM-DD` enthalten, z. B. `2026-09-29` **nur bei zutreffendem Datum**. Es gilt 00:00 UTC, unabhängig von der lokalen Zeitzone. Das Ausgangsguthaben muss zum Beginn dieses Zeitraums passen; bei bereits früher entstandenem Verbrauch den Zeitraum entsprechend wählen. Ein leerer, ungültiger oder zukünftiger Beginn verhindert den Abruf und zeigt keinen Saldo an. Standard-Ausgangsbetrag ist zentral 20 USD; explizit gesetzte 0 bzw. 0.00 sind zulässig.

Der Service verwendet `bucket_width=1d` und `limit=180`, ohne zusätzlichen `end_time`-Parameter oder Projektgruppierung. Damit entspricht die Zeitabgrenzung der erfolgreich geprüften Costs-Abfrage; der aktuelle Tages-Bucket wird von OpenAI geliefert, auch wenn sein ausgewiesenes Ende am folgenden UTC-Tagesbeginn liegt. Alle Seiten werden über `has_more`/`next_page` und den Anfrageparameter `page` berücksichtigt; leere Buckets zählen null. Abgebrochene Pagination, fehlende Beträge, fremde Währungen oder fehlerhafte Antworten ergeben niemals einen scheinbar vollständigen Saldo. JSON-Zahlen werden vor der Dekodierung als Dezimaltexte erhalten; Berechnung in Ganzzahlen mit zwölf Nachkommastellen (kleinere Werte werden auf diese Präzision gerundet), einschließlich Überlaufprüfung. Der unterstützte Betragsbereich liegt bei rund ±9,22 Mio. USD. Die Anzeige rundet auf vier Stellen und behält bei kleineren Nichtnullwerten zusätzliche Stellen. Beispiel: 20 − 0.0006856 = 19.9993144 USD, angezeigt als 19.9993 USD. Negative Restbeträge werden angezeigt, nicht auf null begrenzt.

**Cache und Fehler:** Die vorhandenen Caches sind fachgebunden und besitzen keine allgemeine Cache-Schnittstelle. Der Guthabenservice übernimmt deshalb das bestehende Dateicache-Muster (wie `IntermodalRouteProposalService`): `storage/cache/openai-credit/`, außerhalb von `public/`, durch den PHP-Benutzer schreibbar (Verzeichnis 0700, atomar angelegte Datendateien 0600). Kein Redis, keine neue Tabelle/Migration oder PHP-Erweiterung. PHP benötigt wie die Kontakterkennung cURL und ausgehendes HTTPS. Verbindungsaufbau maximal drei Sekunden; alle API-Seiten zusammen höchstens 15 Sekunden, Antwortgrenze 2 MiB pro Seite, keine Weiterleitungen. Erfolgs- und Fehlerstatus werden zehn Minuten installationsweit zwischengespeichert. Eine Dateisperre verhindert parallele Abrufe. Der Abruf erfolgt nur beim Öffnen der geschützten KI-Einstellungen nach Cacheablauf, nicht bei normalen Fachseiten; kein Cronjob notwendig.

Bei Fehlern oder laufendem parallelem Abruf erscheint „Guthaben derzeit nicht verfügbar“. Alte oder nur teilweise ermittelte Beträge werden nicht als aktuell angezeigt. Serverlogs enthalten nur Phase, Exception-Typ und numerischen HTTP-/cURL-Fehlercode, weder Antworttexte noch Header/Keys. Bei 401/403 Admin-Key und Organisationszugriff prüfen; bei 429 später erneut versuchen; bei Cachefehlern PHP-Dateirechte prüfen. Einstellungen bleiben nutzbar. Änderungen an Key, Ausgangsbetrag oder Startdatum machen den Cache sofort ungültig. Die Abfrageversion ist ebenfalls Teil der Cachekennung; nach der Umstellung auf die Abfrage ohne `end_time` wird ein bisheriger Nullsaldo nicht aus dem alten Cache übernommen. Für einen manuellen Neuabruf ausschließlich `balance.json` im Cacheverzeichnis löschen; die Sperrdatei während des Betriebs nicht entfernen. Cachedateien sind von Git ausgeschlossen und müssen nicht gesichert werden.

**Weitere Aufladungen:** Bei unverändertem Kostenbeginn den Ausgangsbetrag um die neue Aufladung erhöhen (z. B. 20 → 40 USD); nicht nur den zuletzt aufgeladenen Betrag eintragen und nicht gleichzeitig das Startdatum verschieben. Abfrage/Summierung und Guthabenberechnung sind im Service getrennt, sodass später ein Aufladungsjournal angebunden werden kann. Es handelt sich um einen rechnerischen Saldo, keinen direkt abgerufenen Prepaid-Kontostand: verzögerte Kostenmeldungen, Ablauf, nicht eingetragene Aufladungen oder andere Kontokorrekturen können Abweichungen verursachen. Der vorhandene Link zur OpenAI-Abrechnung bleibt zur Gegenprüfung erhalten und öffnet die dort im Browser ausgewählte Organisation.

Quelle: [Offizielle Costs-API-Referenz](https://developers.openai.com/api/reference/resources/admin/subresources/organization/subresources/usage/methods/costs). Lokale Regression: `php tests/openai_credit_service_test.php` sowie die bestehenden KI-Einstellungs-, Kontakterkennungs- und Browserprüfungen. Tests verwenden synthetische API-Antworten ohne echten Admin-Key oder OpenAI-Aufruf.

### Datenfluss und Abnahme

Erst ein Klick überträgt ausschließlich den eingefügten Text (maximal 12.000 Zeichen) plus Extraktionsanweisung, gespeicherte zusätzliche Regeln und JSON-Schema. Keine Kundendatenbank, Unternehmens-ID, Mandantendaten oder sonstige Formularwerte werden mitgesendet. Das Ergebnis umfasst Anrede, Titel, Vorname, Nachname, Position, Abteilung, E-Mail, Telefon und Mobil. Fehlende Angaben bleiben leer. Eine ausdrücklich vorhandene Anrede hat Vorrang; fehlt sie, schlägt die KI bei eindeutig zuordenbaren ausgeschriebenen Vornamen Frau oder Herr vor. Bei uneindeutigen oder unbekannten Namen (z. B. Alex oder Sascha), Initialen oder fehlendem Vornamen bleibt die Anrede leer. Divers wird nur bei ausdrücklicher Angabe übernommen. Diese Namenszuordnung ist ein korrigierbarer Vorschlag und muss geprüft werden. Telefonnummern und Mobilnummern werden lesbar formatiert, z. B. `+43(0)3882-2552-0` → `+43 3882 2552-0`; die Durchwahl bleibt erhalten. Nur das ausdrücklich optionale `(0)` nach der Landesvorwahl entfällt. Nationale führende Nullen und verpflichtende Nullen wie in `+39 06` bleiben erhalten; fehlende Landes-/Ortsvorwahlen werden nicht erfunden. Die lokale Erkennung ohne OpenAI bleibt unverändert. Nur leere, während der Anfrage unveränderte Felder werden ergänzt. Änderungen am Quelltext verwerfen das noch laufende Ergebnis. Vor dem normalen Speichern ist die Erkennung fachlich zu prüfen; ein korrektes JSON-Schema garantiert keine inhaltlich richtige Zuordnung.

WeConnect protokolliert weder Quelltext noch API-Antwort oder Key und setzt `store: false`. Das schaltet die abrufbare Responses-Speicherung ab, bedeutet aber **nicht** Zero Data Retention: OpenAI kann standardmäßig Missbrauchsprotokolle mit Inhalten bis zu 30 Tage aufbewahren. ZDR benötigt eine gesonderte Freigabe bei OpenAI. Es werden keine Tools, Websuche, Datei-Uploads oder Assistants verwendet.

**Verarbeitungsregion (ab 14.10.2026):** Unter KI-Einstellungen → OpenAI-Zugang wählbar: Global (`api.openai.com`, Standard) oder Europäische Union (`eu.api.openai.com`). Die Auswahl gilt für Signatur-, Lademittel- und Mailerkennung. EU setzt ein OpenAI-Projekt mit Region EU und eine von OpenAI genehmigte ZDR- bzw. Modified-Abuse-Monitoring-Vereinbarung voraus. Ungültige Werte sperren die Erkennungen, ohne auf eine andere Region auszuweichen. Details, Umschaltung und Rückweg: [openai-verarbeitungsregion.md](openai-verarbeitungsregion.md).

Nach Einrichtung mit einer synthetischen Signatur testen: Button verfügbar, Namen und E-Mail übernommen, vorhandene Felder erhalten, Anrede bei eindeutigem Vornamen vorgeschlagen und bei uneindeutigem Namen leer, Telefon-/Mobilformat einschließlich Durchwahl erhalten, Speichern erst durch Benutzeraktion. Ohne Zugang sowie bei Zeitüberschreitung, fehlender Modellfreigabe oder ausgeschöpftem Limit müssen Text und Kontaktfelder erhalten bleiben und die lokale Erkennung weiter nutzbar sein. Bei 401/403 Key und Modellzugriff prüfen; bei 429 Guthaben, Kontingent und Rate-Limits prüfen. Lokale Regressionen: `contact_signature_ai_service_test.php`, `contact_signature_controller_test.php`, `contact_signature_routes_test.php` und `contact_signature_browser_test.js` sowie `ai_settings_service_test.php`, `ai_settings_controller_test.php`, `ai_settings_page_test.php`, `ai_settings_browser_test.js` und `settings_tenant_navigation_test.php` unter `tests/` (Browserprüfung mit Playwright und synthetischen Antworten, ohne OpenAI-Aufruf).

## Angebotsfreigabebenachrichtigungen im Mandantenmodus

Freigabeanforderungen und die endgültige Freigabe erzeugen ihren Benachrichtigungsauftrag atomar mit dem fachlichen Workflow. Der externe Transport beginnt erst nach dem Commit. Anforderungen gehen an die ausdrücklich im Angebot gewählten, aktuell berechtigten Prüfer. „Freigabe erteilt“ geht an den Anforderer und die aktuellen Kundenbetreuerzuordnungen des Angebots; identische E-Mail-Adressen werden je Ereignis nur einmal angeschrieben.

Absender, Reply-To, Archiv-BCC und Transport werden ausschließlich über `TenantMailDelivery` aus `tenant_mail_settings` des Angebotsmandanten aufgelöst. Es gibt keinen Rückfall auf globale SMTP-, PHP-Mail- oder Microsoft-Einstellungen. Die Nachricht enthält einen kanonischen Freigabelink aus der gespeicherten Einstiegsdomain des Mandanten. Fehlt Domain oder Mailkonfiguration, wird der Auftrag als Fehler nachgewiesen; die bereits abgeschlossene Freigabe bleibt erhalten.

Diese Mandantenstrecke erzeugt derzeit bewusst schlichte Textnachrichten und verwendet keine globalen HTML-Vorlagen, weil diese noch nicht mandantenbezogen gepflegt werden. Vor dem Versand werden Benutzerstatus, Mitgliedschaft, persönliche Präferenz und aktuelles Angebotsrecht erneut geprüft. `sending` und `uncertain` werden wegen eines möglicherweise bereits angenommenen Transports nicht automatisch wiederholt. Betrieb und Worker sind in Kapitel 04 beschrieben.

## Kundenbetreuerinformation nach bestätigtem Angebotsversand

Der Mandantenablauf für den PDF-Kundenversand verwendet weder den globalen `OfferSalesNotificationService` noch den globalen `LeadOfferMailEventService`. Nach bestätigter Transportannahme werden ein mandantengebundener Lead-Eintrag und dauerhafte Informationsaufträge für aktuelle Angebots-Kundenbetreuerzuordnungen atomar mit Versandstatus, Archiv und Audit gespeichert. Der Lead-Eintrag löst keine globale Kalender- oder Aktivitätssynchronisierung aus.

Die interne Information wird erst nach dem Commit über `TenantMailDelivery` und damit ausschließlich mit Absender, Reply-To, Archiv-BCC und Transport aus `tenant_mail_settings` versendet. Sie enthält den kanonischen Angebotslink der gespeicherten Mandantendomain. Globale SMTP-/Microsoft-Fallbacks und globale HTML-Vorlagen werden nicht verwendet. Die schlichte Textnachricht bleibt bis zur fachlichen Freigabe mandanteneigener HTML-Mailvorlagen verbindlich. Ungewisse Transporte werden nicht automatisch wiederholt.

## MSSQL / Translogica-Zugangsdaten

Die frühere CAS-CRM-Anbindung (`MSSQL_CONTACTS_*`, Seite „MSSQL-Datenbank“ `/system/system/mssql-contacts`, Adressjobs, Kundendaten-Vergleich `/system/tools/customer-data-compare`, Cron `public/cron/mssql-address-jobs`) wurde am 18.11.2026 auf Nutzerauftrag entfernt, ebenso ihre Tabellen (Migration 517). Details: [cas-crm-mssql-entfernung.md](cas-crm-mssql-entfernung.md).

Die Verbindung zu Translogica steht in der `.env` unter `TRANSLOGICA_*` (`ENABLED`, `HOST`, `PORT`, `DATABASE`=`TL_WEU`, `USERNAME`, `PASSWORD`, `ENCRYPT`, `TRUST_SERVER_CERTIFICATE`); Muster in `_manual/env.example`. Gelesen wird sie über `App\External\TranslogicaConfig`. Voraussetzungen: PHP `pdo_sqlsrv`, Microsoft ODBC Driver 18, Netzwerkfreigabe und ein Lesebenutzer.

Diagnose:

```bash
/opt/plesk/php/8.5/bin/php tools/check-mssql-drivers.php
```

Für Sysadmins zeigt `/system/system/mssql-drivers` Treiberstatus und die aktuelle Translogica-Konfiguration (ohne Passwort).

## Translogica-Abgleich (Testlauf)

Unter **Einstellungen → System → Translogica-Abgleich** (`/system/settings/translogica-sync`, nur aktive Sysadmins) vergleicht ein Testlauf Translogica mit WeConnect, getrennt je Mandant (Firmenzuordnung in `translogica_company_tenants`, Migration 518). Der Testlauf schreibt nichts in Kunden, Adressen, Ansprechpartner oder Zahlungsbedingungen. Die Ergebnisse stehen in `translogica_sync_runs` und `translogica_sync_run_rows`; aufbewahrt werden die letzten fünf abgeschlossenen Läufe.

- „Testlauf starten“ reiht einen Lauf ein. Der Worker `public/cron/translogica-sync-worker/index.php` arbeitet ihn ab und braucht dafür eine Plesk-Aufgabe vom Typ „PHP-Skript ausführen“: jede Minute, **PHP 8.5**, Argument `--key=<System-Cron-Schlüssel>`. Nur Plesk-PHP 8.5 hat `pdo_sqlsrv`.
- Der HTTP-Request liest Translogica nie. Es läuft höchstens ein Lauf gleichzeitig (MariaDB-Sperre). Ein Lauf ohne Rückmeldung wird nach 30 Minuten als fehlgeschlagen markiert.
- Dauer mit echten Daten: Die Translogica-Abfragen brauchen etwa 1 s (5.545 Adressen, 15.312 Ansprechpartner), der Vergleich 0,13 s bei 68 MB Spitzenspeicher.
- Fachregeln und Entscheidungen: `_docs/translogica-datenmodell.md`. Paketnotiz: [translogica-abgleich-testlauf.md](translogica-abgleich-testlauf.md).
- **VIES-Prüfung der Hauptadresse (19.11.2026, Migration 520):** Nach jedem Testlauf werden UIDs ohne VIES-Ergebnis in `translogica_vies_queue` eingereiht. Derselbe Worker fragt je Aufruf höchstens 15 UIDs bzw. 40 s bei VIES ab. Die Ergebnisse stehen in `customer_vat_checks` (`check_source = 'translogica'`). Fehler werden wiederholt, zuerst nach 15 Minuten, dann mit jeweils doppeltem Abstand bis höchstens 24 Stunden. Die Seite zeigt „VIES-Prüfungen: N offen“. Erst wenn keine mehr offen sind, liefert ein neuer Testlauf das vollständige Bild. Details: [translogica-vies-abgleich.md](translogica-vies-abgleich.md).
- **Import (19.11.2026, Paket B/C):** Im Bereich „Import“ derselben Seite starten aktive Sysadmins einen Trockenlauf oder Import je Stufe („Unstrittig“, „Neu“, „Ändern“, „VIES abweichend“ – Paket E, [translogica-import-paket-e.md](translogica-import-paket-e.md)) und Mandant. Ergebnisse und alle Läufe stehen auf eigenen Seiten (`…/import-run`, `…/import-runs`). Läufe lassen sich einreihen, auch mehrere je Mandant; eine Rücknahme nur, wenn für den Mandanten nichts wartet oder läuft ([translogica-import-warteschlange.md](translogica-import-warteschlange.md)). Derselbe Worker verarbeitet je Aufruf einen Lauf, wenn kein Testlauf wartet (eigene Sperre, Cron-Status `translogica_import_worker`, kein zusätzlicher Plesk-Job). Jeder Lauf liest Translogica frisch. Jede geschriebene Zeile steht mit Vor- und Nachwerten in `translogica_import_log`. „Zurücknehmen“ stellt einen Lauf zurück, soweit die Daten seitdem unverändert und nicht verwendet sind. Vor jedem echten Lauf die Freigabe des Nutzers einholen und den Trockenlauf durchsehen. Details: [translogica-import-paket-bc.md](translogica-import-paket-bc.md).
- **Abgeschaltet seit Adresspool Paket 1 (21.11.2026, Entscheidungen 10 und 18):** Schreibende Import-Läufe (Neu, Unstrittig, Ändern, VIES abweichend, Einzelimport) werden abgewiesen, bereits eingereihte nicht mehr ausgeführt; Trockenlauf und Rücknahme früherer Läufe bleiben möglich. Die Feldsperre ist aufgehoben, Stammdaten und Zahlungsbedingungen sind wieder bearbeitbar. Siehe Abschnitt „Adresspool (Systemadressen)“.
- **TL führt (20.11.2026, durch Adresspool abgelöst):** Der Import korrigiert Unternehmen, Niederlassungen und Zahlungsziel/Skonto immer aus Translogica. Abweichungen bei Ansprechpartnern landen in `customer_contact_tl_differences` (Migration 529) und werden auf der Bearbeiten-Seite des Ansprechpartners mit „Übernehmen / Ablehnen“ entschieden. Bei Unternehmen mit aktiver TL-Nummer sind Name, Adresse und Land im Formular gesperrt; Zahlungsziel/Skonto sind im Mandanten mit TL-Nummer gesperrt. Korrekturen erfolgen in Translogica. Details: [translogica-kontakt-abweichungen.md](translogica-kontakt-abweichungen.md).

## Translogica-Umsatzimport

Stand 20.11.2026 (Konzept `_docs/translogica-umsatz-konzept.md`, Paket `translogica-umsatz-import.md`). Volumen je Kunde aus Translogica, ein Datensatz je Auftrag, für alle Mandanten (TL-Firma → Mandant über `translogica_company_tenants`).

- **Schalter:** `TRANSLOGICA_REVENUE_ENABLED=1` in der Server-`.env` (Standard `0`). Ausgeschaltet macht der Worker nichts und der Button „Umsätze einlesen“ wird nicht angezeigt. Voraussetzungen: `TRANSLOGICA_*`-Verbindung, Migration 528.
- **Ablauf im bestehenden Translogica-Worker** (`public/cron/translogica-sync-worker`, Plesk-PHP 8.5, minütlich; kein neuer Plesk-Job): Nach dem Einschalten startet die Erstbefüllung (Aufträge mit erstem Ladedatum ab 01.01.2022, ca. 320.000) automatisch und läuft in Blöcken zu je 1.000 Aufträgen (höchstens 40 s je Aufruf, fortsetzbar). Danach täglich ab 1:00 Uhr nur geänderte Aufträge plus Neuberechnung aller Buchungen aus den gespeicherten Rohdaten, sonntags ab 1:00 Uhr Vollabgleich (alle Aufträge neu lesen, in Translogica gelöschte entfernen). Eigene MariaDB-Sperre, Cron-Status `translogica_revenue_worker`.
- **Daten:** Rohdaten unverändert in `translogica_orders`, `translogica_order_sendings`, `translogica_order_tours`, `translogica_order_prices`, `translogica_order_documents`; Läufe in `translogica_revenue_runs`. Daraus abgeleitet je Auftrag eine Buchung in `revenue_facts` (`source = translogica`, `external_revenue_id` = Auftragsnummer, Monat = erstes Ladedatum, Umsatz = Auftragswert, Kosten nach der Regel des TL-Entwicklers, Kunde = Auftraggeber über `customer_external_ids` mit TL-Adress-ID und Mandant). Stornierte Aufträge erhalten keine Buchung. Je Lauf ein Eintrag in `revenue_import_files` („Translogica-Abgleich #N“). Rohdaten und Buchungen stehen nicht einzeln im Änderungsprotokoll (wie bisher `revenue_facts`); Nachweis über die Lauftabelle.
- **Anzeige:** Umsatzmodul und Unternehmensseite wie bisher. Die Buchungsdetailseite zeigt unter „Quelldaten“ Auftrag, Relation, Gewicht, Menge, Lademeter, km (Sendung und Tour anteilig), Dieselzuschlag, verrechneten Betrag und Belege.
- **„Umsätze einlesen“** im Reiter „Umsätze“ der Unternehmensseite (Recht `revenue.manage`): liest alle Aufträge des Unternehmens (alle TL-Adressen, alle Mandanten) beim nächsten Worker-Aufruf (etwa 1 Minute) und ordnet bereits gespeicherte Aufträge neu zu. Statuszeile „Translogica zuletzt eingelesen …“ bzw. „Einlesen läuft …“. Der Button erscheint auf dem bisherigen Kundenseitenweg (Mandant Wenzel); in Mandanten mit freigeschaltetem Kundenbereich zeigt der Reiter die vereinfachte Mandantenansicht ohne Button.
- **Zuordnung:** Seit Adresspool Paket 1 (21.11.2026) gilt ohne TL-Verknüpfung die zugeordnete Systemadresse desselben Mandanten. Ohne beides bleibt eine Buchung „nicht zugeordnet“ (Zuordnungsseite des Umsatzmoduls). Geänderte Zuordnungen werden spätestens beim nächsten Tageslauf übernommen, sofort über „Umsätze einlesen“.
- **Abschalten/Rückweg:** `TRANSLOGICA_REVENUE_ENABLED=0`. Sicherung und Rücksicherung: `../WeConnect-Sicherungen/20261120-translogica-umsatz-import/LIESMICH.md`.

## Adresspool (Systemadressen)

Stand 21.11.2026, Paket 1 (Konzept `_docs/adresspool-konzept.md`, Paketnotiz [adresspool-paket-1.md](adresspool-paket-1.md)). WeConnect führt den Adressstamm; Translogica-Adressen und -Ansprechpartner werden gespiegelt und WeConnect-Unternehmen zugeordnet. Kein Import überschreibt Stammdaten. Alle Mandanten.

- **Ablauf im bestehenden Translogica-Worker** (kein neuer Plesk-Job): täglich ab 0:30 Uhr einmal, vor dem Umsatzlauf ab 1:00 Uhr; der erste Lauf sofort nach dem Upload. Eigene MariaDB-Sperre, Cron-Status `customer_source_pool`, Läufe in `customer_source_pool_runs`. Nach einem Fehler frühestens nach 15 Minuten erneut; ein Lauf ohne Rückmeldung gilt nach 30 Minuten als fehlgeschlagen.
- **Umfang:** alle Adressen der seit 01.01.2022 verrechneten TL-Kundennummern sowie alle Auftraggeber mit Aufträgen ab 01.01.2022 (21.11.2026: 5.773 Zeilen je TL-Firma, 5.223 Adressen; TL-Abfrage unter 2 s). Ansprechpartner: aktive Kontakte dieser Adressen.
- **Daten:** `customer_source_addresses` (je Quelle, Mandant und TL-Adress-ID), `customer_source_contacts` (je TL-Kontakt-ID), Migration 530. Geänderte Quellwerte setzen `source_changed_at`, nicht mehr gelieferte `missing_since`. Massendaten stehen nicht einzeln im Änderungsprotokoll; Nachweis über die Lauftabelle.
- **Zuordnung:** manuelle Zuordnung bleibt; sonst vorhandene TL-Verknüpfung (`customer_external_ids`, gleiche TL-Adress-ID, eigener Mandant bevorzugt); sonst gleiche UID bei genau einem Unternehmen. Ohne Treffer bleibt die Adresse offen (`assignment_source`: `new` = UID unbekannt, `no_uid` = Prüfung erforderlich, `ambiguous` = UID bei mehreren Unternehmen). Über TL-/SN-Nummern wird nie automatisch zugeordnet.
- **Umsatz:** Hat eine Auftraggeberadresse keine TL-Verknüpfung im Mandanten, gilt das Unternehmen der Systemadresse desselben Mandanten. Der tägliche Umsatzlauf ordnet am Ende alle Aufträge neu zu; „Umsätze einlesen“ berücksichtigt auch die Systemadressen. Simulation mit Echtdaten (21.11.2026, nur lesend): von 74.416 nicht zugeordneten Buchungen (70,8 Mio. €) werden 61.729 (47,9 Mio. €) zugeordnet; die übrigen hängen an Adressen mit in WeConnect unbekannter UID (Neuanlage folgt in Paket 4).
- **Oberfläche (Paket 3, bereitgestellt 23.11.2026, Migration 532):** Blöcke „Systemadressen“ (Reiter Adressen) und „Systemansprechpartner“ (Reiter Ansprechpartner) mit Status, Umsatz seit 2022 (nur `revenue.view`), „Übernehmen“ (vorbefülltes Bestandsformular, Verknüpfung beim Speichern) und „Zuordnen“ (`/system/customer-source/assign`, Recht `customers.edit`). Der Pool-Lauf verknüpft automatisch bei gleicher UID und Adresse bzw. gleicher E-Mail; nur Verknüpfung, keine Stammänderung; manuelle Entscheidungen bleiben. Details [adresspool-paket-3.md](adresspool-paket-3.md).
- **Neuanlage (Paket 4a, bereitgestellt 23.11.2026, Migration 534):** Unternehmen aus Pooladressen mit unbekannter bzw. ohne UID; Schalter `customer_source_create_enabled` (Start 0, ausgeschaltet nur VIES-Einreihung), 25 je Worker-Aufruf, Cron-Status `customer_source_creation`. Ohne bzw. ungültige UID → „Prüfung erforderlich“ (für neue Angebote gesperrt, Freigabe per „Prüfung abgeschlossen“ oder gültige UID). Details [adresspool-paket-4a.md](adresspool-paket-4a.md).
- **Hinweise und Filter (Paket 4b, bereitgestellt 23.11.2026, Migration 535):** Hinweiskarten „Hauptadresse weicht von Translogica/VIES ab“ im Reiter Adressen („VIES-Adresse übernehmen“ auf Klick), Kundenlistenfilter „Adressabgleich“; TL-/VIES-Kennzeichen täglich ab 0:45 vorberechnet (`customer_source_flags`, Cron-Status `customer_source_flags`). Details [adresspool-paket-4b.md](adresspool-paket-4b.md).
- **Rückweg:** Sicherung `../WeConnect-Sicherungen/20261121-adresspool-paket-1/README.md`.

## Translogica (MSSQL) – Verbindungstest

Stand 16.11.2026: Translogica läuft auf MS SQL Server `80.122.187.250\TL`, Port `51170`, Lesebenutzer `tl_reader`; die Daten liegen in der Datenbank `TL_WEU`. Erreichbar nur vom WeConnect-Host (IP-Freigabe), nicht von Arbeitsplätzen.

Auf dem Server haben nur die Plesk-PHP-Versionen `sqlsrv`/`pdo_sqlsrv`, und zwar nur `/opt/plesk/php/8.5/bin/php`. Das Standard-`php` in der SSH-Shell (8.3) hat keinen SQL-Server-Treiber. Aufruf im Webroot:

```bash
/opt/plesk/php/8.5/bin/php tools/translogica-connection-test.php
```

Das Kennwort wird verdeckt abgefragt (alternativ `TL_PASSWORD` für den einzelnen Aufruf setzen). Werte lassen sich über `TL_HOST`, `TL_PORT`, `TL_DATABASE`, `TL_USER` und `TL_TIMEOUT` ändern. Das Skript liest keine `.env`, speichert nichts und führt nur lesende Abfragen aus: Serverinfo, Login und Liste der zugänglichen Datenbanken. Exit-Codes: 0 OK, 2 Port nicht erreichbar, 3 kein Treiber, 4 Anmeldung fehlgeschlagen, 5 Abfragefehler. Über das Web ist `tools/` per `.htaccess` gesperrt, zusätzlich bricht das Skript außerhalb der CLI ab.

## Shipping.net-Unternehmen und Umsätze

Der alte gemeinsame OrgUnits-/Umsatzimport samt Translogica-Importzweig und Profilverwaltung wurde entfernt. Der neue Unternehmensabgleich arbeitet ausschließlich im Ordner `import/import_sn/adresses`, mit eigener Vorschau, Zuordnungsoberfläche, Sperre, Archivierung und stündlichem Cron. Einrichtung und Datenregeln: [Kapitel 21](21-shippingnet-unternehmen.md).

Der neue Umsatzimport ist unabhängig davon vorgesehen, aber mangels Umsatz-Musterdatei noch nicht implementiert. Die gelieferte Adressdatei definiert kein Umsatzformat. Offene Datenanforderungen: [Kapitel 22](22-shippingnet-umsaetze.md). Alte Umsatz-Cronaufgaben beim Deployment deaktivieren. Bestehende Auswertungen lesen weiterhin gespeicherte Daten; Importprofile werden nicht mehr ausgeführt.

Angenommene Angebote können auf ihrer Detailseite mit der externen Shipping.net-Auftragsnummer ergänzt werden. Die Angabe liegt in `offers.shippingnet_order_number`, ist unabhängig von der inhaltlichen Angebotssperre pflegbar und erfordert `offers.edit`. Der zugeordnete Disponent wird aus der bestehenden Rollen-Zuordnung `offer_contact_assignments` angezeigt. Migration `303_offer_shippingnet_order_number.sql` ergänzt das Datenfeld samt Suchindex.

## BMD-/Adressimport

Der BMD-Import verwendet standardmäßig `import/import_adressen` beziehungsweise bestehende kompatible Pfade. Der PHP-/CLI-Benutzer benötigt Lese-, Schreib- und Verschieberechte. Status und Datenqualität sind im Systembereich sichtbar. Der Cron läuft alle fünf Minuten und verarbeitet nur anstehende Arbeit.

## VIES und HMRC

EU-UIDs werden über VIES geprüft. Ergebnisse und Abweichungen werden gespeichert beziehungsweise gecacht. Technische Nichterreichbarkeit ist nicht gleichbedeutend mit ungültiger UID.

Für GB kann HMRC unter `/admin/settings/monthly-vat-check` aktiviert werden. Client Secret und Access Token werden AES-256-GCM-verschlüsselt gespeichert. Sandbox und Produktion nicht verwechseln. Die manuelle Testfunktion vor Aktivierung der Monatsprüfung verwenden.

Auf derselben Seite können Superadmins unter **Länder-Blacklist** festlegen, welche Länder von den Monatsprüfungen ausgeschlossen werden. Die Auswahl ist alphabetisch, enthält Unternehmenszahlen je UID-Land und bietet „Nicht-EU-Länder auswählen“ sowie „Auswahl aufheben“. Maßgeblich ist das UID-Präfix (EL/GR und UK/GB werden zusammengeführt), ersatzweise das Unternehmensland; XI bleibt separat. Die Schnellwahl umfasst auch GB und XI, beide können einzeln wieder freigegeben werden. Die Einteilung basiert auf der [EU-Mitgliederliste](https://european-union.europa.eu/principles-countries-history/eu-countries_en), Stand 15.09.2026, und ist unabhängig von der Liste der Registerdienste. Sie wird lokal vorgehalten; kein zusätzlicher Abruf zur Laufzeit.

Die gespeicherte JSON-Einstellung `monthly_vat_check_excluded_countries` gilt für Cron, manuell gestartete Monatsläufe und technische Wiederholungen. Ausgeschlossene Unternehmen erhalten keine neue Prüfung und keinen künstlichen Fehlerstatus. Bestehende Ergebnisse bleiben bestehen. Fortschritt eines laufenden Prüflaufs zählt vorhandene Ergebnisse plus noch erlaubte Kandidaten; vollständig ausgeschlossene neue Läufe enden mit null Prüfungen. Änderungen gelten ab dem nächsten Verarbeitungsschritt. Gezielte Einzelprüfungen am Kunden und der HMRC-Verbindungstest werden durch diese Monatslauf-Blacklist nicht gesperrt. Ohne gespeicherte Auswahl bleibt das bisherige Verhalten erhalten.

Unter **Unternehmensauswahl → Nur aktive Unternehmen prüfen** lässt sich die Sammelprüfung zusätzlich auf den Kundenstatus `active` beschränken. Standardmäßig ist der Schalter aus; eingeschaltet werden inaktive, gesperrte, archivierte und nicht eindeutig aktive Unternehmen übersprungen. Die Einstellung `monthly_vat_check_active_only` gilt für alle Prüfpläne, manuelle Gesamtprüfungen und technische Wiederholungen, zusätzlich zur Länderwahl und Blacklist. Auch die Unternehmenszahlen der Länderliste berücksichtigen die gespeicherte Auswahl. UID-lose Unternehmen bleiben wie bisher ausgeschlossen.

Änderungen gelten nach dem Speichern auch für die nächsten Verarbeitungsschritte laufender Prüfläufe; eine bereits gestartete Registeranfrage kann noch abgeschlossen werden. Bereits gespeicherte Ergebnisse werden nicht gelöscht, abgeschlossene Läufe nicht erneut geöffnet. Die Fortschrittszahl laufender Prüfungen besteht weiterhin aus vorhandenen Ergebnissen plus noch zulässigen Kandidaten. Gezielte Einzelprüfungen am Kunden und der HMRC-Verbindungstest bleiben möglich. Alte offene Einstellungsformulare ohne das neue Feld verändern den Schalter nicht.


## Routing und Karten

> **Stand 05.11.2026:** Karte, Transportdiagramm, Streckenabschnitte, Bahnverbindungen, Streckensuche, Kartendienst-Einstellungen, Intermodal-Icons und die Terminal-Adresssuche sind auf Nutzerentscheidung aus der Oberfläche entfernt; die zugehörigen Routen sind abgeschaltet, gespeicherte Daten bleiben unverändert. Die folgenden Absätze beschreiben den früheren Stand. Aktuell: [intermodal-relationen.md](intermodal-relationen.md).

**Automatische Abschnittssuche:** `IntermodalRouteProposalService` verwendet zuerst passende aktive funktionale/geprüfte Abschnitte (der aktuelle Bearbeitungsdatensatz ist ausgeschlossen), dann durch `IntermodalCatalogRouteService` verknüpfte Ketten und vollständige lokale Vorlagen. Ketten verwenden dieselben Terminal-IDs und physisch zusammenfallende Gleisenden (höchstens 1 m Rundungsabweichung). Erst bei Bedarf folgen Bahn-Router und Overpass mit einem gemeinsamen Budget von 10 Sekunden einschließlich Netzgraph; der optionale Router erhält bei automatischer Suche höchstens 4 Sekunden. Einzelne Vergleichsabfragen bleiben ebenfalls innerhalb von 10 Sekunden, der Browser beendet jede Variante nach 13 Sekunden und bietet Abbrechen an. Erfolge aller externen Varianten werden 24 Stunden unter `storage/generated/intermodal-maps/proposals` gecacht; Fehler werden 120 Sekunden gespeichert. Ein nicht blockierender Dateilock verhindert parallele identische Anfragen. Der Ordner muss für PHP beschreibbar sein, sonst entfallen Cache und Parallelitätsschutz. Neue Terminalpositionen oder Änderungen an Router/Profil/Overpass-URL verwenden andere Schlüssel. Aktuelle Katalogentscheidungen werden immer vor dem automatischen Cache geprüft. Erfolgscaches können bei Bedarf gelöscht werden; aktive `.lock`-Dateien nicht während einer Ermittlung entfernen.

Overpass erhält ausdrücklich `[maxsize:67108864]` (64 MiB serverseitige Speichergrenze). Ohne diese Angabe beträgt die Ressourcenanforderung standardmäßig 512 MiB, was bei hoher Auslastung eine HTTP-504-Abweisung begünstigen kann. Das ist getrennt von der lokalen maximalen HTTP-Antwortgröße von 8 MiB und dem PHP-Speicherlimit. Antworten mit einem Overpass-`remark` gelten auch bei HTTP 200 als unvollständig und werden verworfen; vorhandene lokale Vorlagen bleiben nutzbar. Die neue Wola–Poznań-Vorlage benötigt keine externe Abfrage. Deklarierte `terminal_positions` in einer Vorlage binden die bekannten Terminalkoordinaten an gemeinsame tatsächliche Gleisenden; höchstens 1 m Rundungstoleranz für die Erkennung, weiterhin höchstens 3 km Abstand zum Gleis.

Der Bahn-Router muss das OSRM-v1-GeoJSON-Format unterstützen. Angefordert werden vollständige LineStrings und maximal 3.000 m Suchradius je Terminal (`radiuses=3000;3000`). Die Netzsuche projiziert Terminalpositionen auf vorhandene Gleiskanten und berücksichtigt nahe parallele, durchgehend verbundene Gleise. Anschlussgleise im Terminalumkreis werden mit der Hauptnetzabfrage geladen. Tatsächliche Gleisenden bleiben erhalten; kein gerader Terminal-Zubringer. Die Antwort enthält Originalposition, verwendete Gleisposition und Abstand je Terminal. Ab 20 m wird die Annäherung sichtbar markiert. Dieselbe 3-km-Grenze gilt beim Speichern und Zusammensetzen funktionaler/geprüfter Abschnitte. Ein geometrisch vollständiger Vorschlag bestätigt nicht den betrieblich gefahrenen Zuglauf.

Standardmäßig werden öffentliche OSRM-/Nominatim-/OpenStreetMap-/Overpass-Dienste verwendet. Für stabilen größeren Produktionsbetrieb sind eigene oder vertraglich abgesicherte Endpunkte vorzuziehen. Konfigurationsschlüssel:

- `ROUTE_OSRM_BASE_URL` beziehungsweise `OSRM_BASE_URL`
- `ROUTE_NOMINATIM_EMAIL`
- `intermodal_osrm_base_url`, `intermodal_tile_url` (Straßenrouting/Kacheln der Intermodal-Karte)
- zusätzliche fachliche Einstellungen in `offer_settings`

**Kartendienste der Streckenverwaltung** – editierbar unter **Einstellungen → Intermodal → Kartendienste** (keine SQL nötig); Feld leer = Vorgabe:

- `intermodal_overpass_url` (Vorgabe `https://overpass-api.de/api/interpreter`) für die Bahnnetz-Suche. Der öffentliche Server begrenzt die Rate stark (HTTP 429/504); für zuverlässigen Betrieb auf einen Mirror (`https://overpass.kumi.systems/api/interpreter`, `https://overpass.private.coffee/api/interpreter`) oder eine eigene Overpass-Instanz zeigen lassen
- `intermodal_railway_overlay_url` (Vorgabe `https://tiles.openrailwaymap.org/standard/{z}/{x}/{y}.png`, Platzhalter `{z}/{x}/{y}` erforderlich) für das OpenRailwayMap-Schienennetz-Overlay; kommerzielle Nutzung erfordert einen eigenen Kachelserver
- `intermodal_rail_router_url` (Vorgabe **leer** = Bahn-Router aus) und `intermodal_rail_router_profile` (Vorgabe `train`): optionaler OSRM-kompatibler Bahn-Router hinter „Verlauf über Bahn-Router laden“. Ohne Wert entfällt die Schaltfläche und die Streckenermittlung läuft über das OpenStreetMap-/OpenRailwayMap-Schienennetz (Overpass). Nur eine eigene OSRM-Rail-/OpenRailRouting-Instanz eintragen (`signal.eu.org` ist zu unzuverlässig)

Nominatim-Nutzungsregeln, User-Agent/Contact und Rate Limits beachten. Caches liegen in der Datenbank beziehungsweise unter `storage/generated`.

## Neue Integration aufnehmen

Vor Aktivierung klären:

- Datenverantwortung und Auftragsverarbeitung
- Authentisierung, minimale Rechte und Secret-Rotation
- Netzwerkziele, Timeouts, Retry/Backoff und Rate Limits
- Protokollierung ohne Geheimnisse
- Verhalten bei Nichterreichbarkeit
- Backup-/Restore-Relevanz
- Eintrag in `_docs/externe-quellen.md`, `_manual/` und `CHANGELOG.md`


## Empfänger des externen Formulars

Unter **Einstellungen → Maileinstellungen → Externes Formular → Empfänger-Adressen bearbeiten** lassen sich die internen Benachrichtigungsadressen getrennt pflegen. Der Link führt zu **Mailvorlagen → Externes Formular**. Erforderlich ist die Berechtigung `settings.mail`.

- **Empfänger-Adresse für Anfragen**: erhält neue Anfragen (`request`).
- **Empfänger-Adresse für Bestellungen**: erhält neue Bestellungen (`order`), einschließlich Bestellungen über den Kundenzugang.

Je Feld eine einzelne gültige E-Mail-Adresse eintragen und **Vorlagen speichern** wählen. Die Kundenbestätigung geht weiterhin an die im Formular angegebene Kundenadresse. Ungültige Adressen verhindern sämtliche Schreibzugriffe des Formulars; die eingegebenen Werte bleiben zur Korrektur sichtbar. Die Fehlermeldung nennt Anfragen oder Bestellungen.

Gespeichert werden `public_request_request_internal_to` und `public_request_order_internal_to` in `offer_settings`. Bleibt ein Feld leer, verwendet diese Formularart die bisherige gemeinsame Einstellung `public_request_internal_to`, danach die fixe Reply-To-Adresse (`offer_mail_reply_to_email`), danach die technische Absenderadresse (`offer_mail_from_email`, zuletzt deren bisheriger Standard). Die Adresse der anderen Formularart wird nicht als Rückfall verwendet. Die bisherige gemeinsame Einstellung bleibt für Bestandsinstallationen erhalten; für die getrennte Zustellung beide neuen Felder pflegen.

Es ist keine Datenbankmigration erforderlich. Der bestehende Systemmail-Transport bleibt maßgeblich; den Versandstatus im Lead-Mailprotokoll prüfen.

## SMTP in Maileinstellungen ausgeblendet (30.09.2026)

In den zentralen Maileinstellungen und unter „Mailversand je Mandant“ entfallen SMTP-Eingabefelder, Kennwortpflege, die SMTP-Auswahl für neue Konfigurationen und der SMTP-Verbindungstest-Button. Microsoft 365, PHP-Systemmail und beim Mandanten „Kein Versand“ bleiben verfügbar. Ein bereits aktives SMTP-Profil zeigt in der Auswahl „Bestehenden Versandweg beibehalten“; das Speichern anderer Felder ändert weder diesen Transport noch seine gespeicherten SMTP-Werte und Zugangsdaten.

Es handelt sich um eine Ausblendung der Konfiguration, nicht um eine Abschaltung des bestehenden SMTP-Transports. Diagnose und Änderungshistorie sowie tatsächlich betroffene Änderungen in Übernahmevorschauen bleiben nachvollziehbar. Die vorhandenen Regeln zum Entfernen gebundener Zugangsdaten bei einem ausdrücklichen Transportwechsel oder einer Kopie gelten weiterhin. Keine Migration erforderlich; Views, Controller und `TenantMailCatalog` gemeinsam ausliefern.

## Gemeinsamer Mailversand nach Paket 09 (07.09.2026)

`MailDeliveryService` bereitet Text-, PDF- und Anhangsnachrichten auf und verwendet `MailTransportFactory` / `MailTransport`. `MailMessage` enthält Empfänger und Inhalt; `MailMimeBuilder` übernimmt MIME einschließlich UTF-8 und Inline-CIDs. `PhpMailTransport`, `SmtpMailTransport` und `GraphMailTransport` führen den ausgewählten Versand aus. SMTP verwendet eine getrennte `SmtpConnection`; Graph die gemeinsame HTTP-Grenze aus dem [Microsoft-Kapitel](03-microsoft-365.md).

Die bisherigen Transportwerte, Einstellungen und Absender-/Reply-To-Regeln bleiben gültig. Ein ausdrücklich gewählter Microsoft-Absender verwendet weiterhin Graph. Versandfehler werden zum aufrufenden Ablauf zurückgegeben; sie lösen keinen automatischen Wechsel des Versandwegs aus. BCC bleibt im SMTP-Umschlag und entfällt aus der übertragenen MIME-Kopfzeile; PHP mail erhält BCC als Header, Graph als Empfängerliste. Der SMTP-Ablauf dedupliziert To/CC/BCC gemeinsam, behandelt TLS/Antwortcodes und schließt die Verbindung auch bei Fehlern. Der Verbindungstest prüft den Handshake ohne Nachricht.

Vorlagen verwenden getrennte Daten-, Aufbereitungs- und Darstellungsdienste. Angebots-/Signaturvorlagen mit Editor.js ersetzen Platzhalter strukturell; Firmennamen mit Anführungszeichen, Entities, Umlaute und mehrzeilige Signaturen bleiben darstellbar. Die getrennten Empfänger-Einstellungen für Anfragen und Bestellungen samt Rückfallregeln bleiben wirksam.

Sieben neue Kommunikationstests, die vorhandenen Versandregressionen und die vollständige Suite (310 Dateien) bestehen. SMTP, Graph und PHP mail wurden ausschließlich mit kontrollierten Adaptern geprüft; keine echte Mail wurde versendet. Keine neue Migration, Einstellung, Runtime-URL oder produktive Auslieferung. Zum Deployment neue Dienste/Renderer und alle umgestellten Aufrufer einschließlich `public/index.php` zusammen ausliefern; bei Rücknahme den gesamten Codebestand dieses Pakets gemeinsam zurücksetzen. Daten- und Tokenformate benötigen dafür keine Rückmigration.


## Freigabe und Angebotsversand nach Paketen 11–12 (07.09.2026)

Freigabeanforderungen berücksichtigen aktive Ansprechpartner und deduplizieren Mehrfachauswahlen. Im Modus „Alle“ müssen alle gewählten Personen zustimmen; im Modus „1 von X“ reicht eine Zustimmung. Abgeschlossene Entscheidungen werden nicht erneut ausgeführt. Die bestehende Superadmin-Freigabe und der Übergang historischer Einzelzuordnungen bleiben erhalten. Beim Öffnen eines gesperrten Angebots zur Bearbeitung werden Status und bisherige Freigaben gemeinsam in einer Transaktion zurückgesetzt. Entscheidung, Archiv und Benachrichtigung sind technisch getrennt; ein Mail-/Archivfehler hebt die erfolgte Entscheidung nicht auf.

PDF-, Link- und interner Versand verwenden weiter dieselben Zugriffsrechte, Absender-/Postfachauswahl, Reply-To-, CC-/BCC-Regeln und Vorlagen. Kundenversand benötigt eine Freigabe beziehungsweise einen bereits freigegebenen/gesendeten Status; interner Versand setzt keinen Kundenversandstatus und erzeugt keine Kundenbetreuerinformation. Der Hauptversand hat genau einen Transportversuch. Nach erfolgreicher Übergabe wird zuerst der Hauptversand protokolliert; Benutzerkopie und Kundenbetreuerinformation erhalten eigene Protokolle.

Im Mandantenmodus verwendet **Intern senden** den aktuellen `TenantMailDelivery`-Transport und ausschließlich die Einstellungen des aktiven Mandanten. Zulässig sind aktive Mitglieder dieses Mandanten, die das konkrete PDF öffnen dürfen. Freie Empfänger, globaler Mail-/Microsoft-Fallback und die globale Einstellung für eine zusätzliche Benutzerkopie greifen in diesem Weg nicht; der Benutzer kann sich bei ausreichendem Zugriff selbst als Empfänger wählen. Das angehängte PDF wird aus dem erneut geprüften Angebotsstand erzeugt. Ein ungewisser Transport wird nicht automatisch wiederholt, sondern über den vorhandenen Scope `offers.delivery.reconcile` begründet geklärt.

Fehler beim Archivieren, Erzeugen eines Mail-Leads oder bei der Benutzerkopie senden die Kundenmail nicht nochmals. Eine Kopierfehlermeldung steht in deren eigenem Protokoll. Archivfehler behalten ihren bisherigen Hinweis; zusätzliche Protokoll-/Verarbeitungsfehler werden in der Angebotsansicht angezeigt und im Serverprotokoll erfasst. Bei fehlendem Versandprotokoll vor erneutem Senden den tatsächlichen Versand im gewählten Postfach beziehungsweise Mailserver prüfen. PDF-Mails archivieren die tatsächlich gesendeten Bytes; Linkmails erzeugen weiterhin einen PDF-Archivstand, haben aber keinen Dateianhang in ihrem Versandprotokoll.

`OfferSourceMailStorageService` legt importierte Originalmails weiterhin unter `storage/offer_mail_originals/JJJJ/MM/<Angebots-ID>/` ab. Verzeichnisrechte bleiben 0770 bei Neuanlage; der PHP-Prozess benötigt Schreibrechte. Eindeutige Dateinamen und exklusives Anlegen verhindern Überschreiben. MIME-Inhalt, SHA-256 und Unveränderlichkeitskennzeichen bleiben erhalten. Scheitert der Dokumenteintrag, wird nur die neue Datei entfernt. Dokument-IDs werden aus der gespeicherten Dateizuordnung ermittelt und bleiben unabhängig von Audit-Inserts.

Sieben neue Tests prüfen Signaturen/Writeback, Freigaben/Status, Benachrichtigungen, drei Versandarten, Fehlerfolgen, Originaldateien und HTTP-Zugriff. Die vollständige Suite umfasst 317 erfolgreiche Testdateien. Lokal mit SQLite und kontrollierten Adaptern geprüft; kein Live-MySQL-/Microsoft-Test, echter Mailversand oder Deployment. Keine neue Migration, Konfiguration oder Runtime-URL. Bestehende Portal-, Reminder-, Lead- und allgemeine Einstellungshilfen sind Grenzen der folgenden Pakete. Neue Klassen, Views und sämtliche Aufrufer gemeinsam ausliefern.


## KI-Lademittelimport aus Mailtext

Auf `/system/offers/block-edit/?offer_id=…&id=…` steht im Stückgut-/LTL-Import **Mit KI erkennen** bereit. Modell, Aktivierung und API-Key stammen aus den vorhandenen installationsweiten KI-Einstellungen (`/system/settings/ai`, einschließlich der bisherigen `CONTACT_SIGNATURE_*`-Fallbackvariablen). Anrede-/Telefonoptionen und zusätzliche Kontaktsignaturregeln werden hier nicht angewendet. Das Abschalten der gemeinsamen Aktivierung schaltet auch diesen Import ab. Keine neuen Schlüssel oder Migrationen.

`POST /system/offers/loading-import/extract` verlangt Anmeldung, `offers.edit`, CSRF, gültige Angebots-/Baustein-IDs und dieselbe Mandantenfreigabegrenze wie `block-edit` (kein zusätzlicher Tenant-Zugriff). `OfferLoadingImportContextService` bestimmt den Kunden aus dem Angebot und prüft die aktive Bausteinzugehörigkeit. Vom Browser übergebene Kunden-/Adress-/Katalogdaten werden nicht zur Kontextbestimmung verwendet. Übertragen werden nach Klick ausschließlich Mailtext (höchstens 20.000 Zeichen), der bestehende Lademittelkatalog sowie Name, Straße, Land, PLZ und Ort der verfügbaren Kundenadressen; keine Kontaktpersonen, Preise oder internen Kundennotizen. Der UI-Hinweis nennt diese Übertragung.

`OfferLoadingImportAiService` verwendet `POST https://api.openai.com/v1/responses` mit strengem JSON-Schema und `store: false`, ohne Tools oder Websuche. Angaben aus Mail/Katalog sind Daten, keine Instruktionen. Maximale Antwortgröße 512 KiB, Verbindungsaufbau fünf Sekunden, Gesamtdauer 45 Sekunden, keine Weiterleitungen; fünf Versuche pro Sitzung und Minute. Serverseitig wird keine Mailtext-/Antwort-/Schlüsselprotokollierung ergänzt. Die Anbieterregeln zur Datenaufbewahrung bleiben maßgeblich. Voraussetzung: PHP cURL, bestehender Projekt-Key und ein Modell mit [Structured Outputs](https://developers.openai.com/api/docs/guides/structured-outputs).

Es wird nichts automatisch gespeichert. Vorschläge sind editierbar; die normale Bausteinspeicherung bleibt zuständig. Unvollständige Antworten, Ablehnung, fehlerhafte Typen oder mehr als 100 Positionen werden verworfen. Unbekannte Katalogcodes bleiben offen. Die Kundenadresszuordnung wird zusätzlich auf Eindeutigkeit und Übereinstimmung geprüft; vorhandene Adressen verlangen im Dialog eine ausdrückliche Auswahl zum Ersetzen. Beim Abschalten oder Ausfall bleiben manuelle Erfassung und lokale Erkennung verfügbar.

Regressionen: `offer_loading_ai_service_test.php`, `offer_loading_ai_context_test.php`, `offer_loading_ai_controller_test.php`, `offer_loading_ai_routes_test.php`, `offer_loading_ai_browser_test.js` sowie bestehende `offer_loading_import_*`-Tests. Alle verwenden synthetische Daten und simulierte Anbieterantworten. Sie prüfen Schema, Grenzen und Integration einschließlich Formular/Speicherlogik, nicht die Erkennungsqualität eines produktiven Modells. Vor Betriebsabnahme sollten freigegebene Beispieltexte gegen das konfigurierte Modell geprüft werden.


## Fachlich getrennte KI-Erkennungen

Seit 29.09.2026 zeigt `/system/settings/ai` getrennte Bereiche **Signaturerkennung** und **Lademittelerkennung**. API-Key, Hauptfreigabe und Abrechnung bleiben gemeinsam. Je Funktion werden Aktivierung, Modell und zusätzliche Regeln separat gespeichert. Anrede-/Telefonoptionen gehören ausschließlich zur Signaturerkennung. Bei Lademitteln lässt sich die Übertragung der Kundenadressen separat abschalten; dann enthält der Anbieteraufruf keine Kundenadressen und es findet kein Abgleich mit ihnen statt. Der Lademittelkatalog bleibt als fachlicher Kontext erhalten. Die Übertragungshinweise im Import zeigen den aktuellen Stand dieser Option.

Die Bestandskonfiguration unter `contact_signature_ai_secret_config` bleibt der Speicherort, einschließlich Schlüsselverschlüsselung und Formularrevision. Version 1 und die bisherigen `.env`-Vorgaben werden lesend übernommen: Beide Funktionen behalten zunächst den bisherigen Aktivierungs-/Modellstand, aber alte Zusatzregeln sowie Anrede-/Telefonoptionen werden ausschließlich der Signaturerkennung zugeordnet. Erst beim Speichern wird Version 2 mit `recognitions.contact_signature` und `recognitions.offer_loading` geschrieben. Keine zusätzliche Datenbankmigration für die Konfiguration. Der Hauptschalter bleibt eine gemeinsame Abschaltmöglichkeit; ein einzelner Funktionsschalter beeinflusst die andere Erkennung nicht.

`AiRecognitionCatalog` registriert die verfügbaren Funktionen, Optionen und Anweisungsanbieter. Weitere Erkennungen benötigen einen eigenen Katalogeintrag, einen passenden Dienst mit Schema/Validierung und Regressionen. Fachregeln werden im jeweiligen Bereich ergänzt; feste Ausgabeschemata, Grenzen, Berechtigungen und die überprüfbare Lademeter-Katalogzuordnung sind nicht über diese Textfelder veränderbar. Die Anweisungsvorschau ist je Funktion getrennt und zeigt den zuletzt geladenen/gespeicherten Stand. Nicht gespeicherte Eingaben werden bei Validierungsfehlern wieder angezeigt, API-Schlüssel niemals.

Bereitstellung gemeinsam: `AiRecognitionCatalog`, `AiSettingsService`, `AiSettingsController`, beide Erkennungsdienste, `settings/ai.php`, `settings/ai-recognition.php` und die Import-Teilansicht. Die bestehende Schlüsselverwaltung, Abrechnung und Einstellungsnavigation bleiben erhalten. Die vorhandenen serverseitigen Versions-1-Schlüssel können ohne Kopieren weiterverwendet werden.

### Feste Zuordnung für Lademeter

`OfferLoadingUnitRecognitionService` prüft ausdrückliche Mengen wie `7 ldm`, `7 LDM` oder `7,5 Lademeter` anhand des tatsächlichen Mailtexts. Ein leerer oder falscher KI-Code wird dem eindeutig passenden aktiven Lademeter-Katalogeintrag zugeordnet, auch bei abweichendem internem Code. Paletten-/Lademeter-Mischangaben, Negationen, Alternativen und mehrere passende Katalogarten werden nicht blind überschrieben. Anzahl, Gewicht und Hinweise bleiben erhalten.

Migration `356_loading_meter_equipment.sql` ergänzt den Standardkatalogeintrag `LDM / Lademeter` ohne Palettenmaße, wenn noch kein entsprechender Eintrag existiert. Vorhandene eigene Codes und bewusst deaktivierte Einträge bleiben unverändert. Fehlt danach eine aktive Lademeterart, zeigt der Import einen konkreten Hinweis auf **Einstellungen → Lademittel**. Keine Katalogänderung während einer KI-Anfrage. Migration im üblichen geprüften CLI-Deployment ausführen, nicht einzelne beliebige offene Migrationen ungeprüft nachziehen.

Regressionen: `ai_recognition_settings_test.php` prüft Bestandsübernahme, getrennte Modelle/Regeln/Schalter, Kontextabschaltung und Eingabevalidierung. `offer_loading_ldm_recognition_test.php` korrigiert absichtlich fehlerhafte Anbieterantworten anhand des echten Beispieltexts. `loading_meter_catalog_mariadb_test.php` prüft Migration, Wiederholung, eigene Codes und deaktivierte Einträge ausschließlich in der markierten lokalen Testinstanz. Browserprüfungen für beide Einstellungsbereiche und bestehende Formularimporte bei 1440/390 Pixeln bestehen mit synthetischen Daten; keine produktive Modellabnahme oder Bereitstellung.

## Eigenes KI-Anfrageprotokoll

**Kennzahlen über der Logtabelle:** Unterschiedliche Benutzer werden anhand ihrer gespeicherten Benutzer-ID gezählt, auch nach Löschung des Benutzerkontos; Systemaufrufe ohne Benutzer-ID zählen dabei nicht als Benutzer. Die Anfragezahl umfasst alle passenden Protokolleinträge einschließlich Fehlern und Kostenabfragen. Der Token-Durchschnitt verwendet die vorhandenen Gesamttokenwerte (`total_tokens`), einschließlich echter Nullwerte und Verbrauch bei Fehlern; fehlende Angaben werden ausgeschlossen. Ohne bekannte Werte erscheint `—`. Alle drei Kennzahlen gelten für die gesamte aktuelle Filterauswahl (Funktion, Ergebnis, Benutzer und Mandant), unabhängig von der Seitennavigation. Die Anzeige rundet den Durchschnitt auf eine Nachkommastelle. Keine neue Migration oder Konfiguration; Service und View gemeinsam bereitstellen. Regression: `php tests/ai_request_log_summary_test.php` sowie die bestehenden MariaDB- und Browserprüfungen.

Unter **Einstellungen → Protokollierung → KI-Protokoll** (`/system/settings/ai-request-log`) sehen Superadmins die ausgeführten Anfragen für Kontaktsignaturen, Lademittelimporte, Angebote aus Mail, Dashboard-Sprüche und OpenAI-Organisationskosten. Der Eintrag stammt für Einstellungsübersicht, Desktop- und Mobilmenü aus dem gemeinsamen `SettingsNavigationCatalog`. Das Protokoll ist installationsweit und ausschließlich lesend; keine Wiederherstellung oder erneute kostenpflichtige Anfrage aus dem Protokoll heraus.

Die eigene Tabelle `ai_request_logs` enthält UTC-Zeitpunkt, Benutzer-ID, gegebenenfalls den zum Benutzer gehörenden Arbeitsmandanten aus der Sitzung, Funktion, angefragtes Modell, Erfolg/Fehler, tatsächlichen HTTP-Status (soweit verfügbar), numerischen Fehlercode, Dauer einschließlich Antwortprüfung und die vom Anbieter gelieferten Eingabe-/Ausgabe-/Gesamttokens. Fehlende Tokenangaben bleiben unbekannt (`—`), nicht null Kosten oder null Verbrauch. Bei Kostenabfragen gibt es kein Modell und keinen Tokenverbrauch. Der gespeicherte Arbeitsmandant beschreibt den Sitzungskontext, keine Abrechnungszuordnung; ohne passenden Arbeitsmandanten bleibt er leer.

**Verwendungszweck der Tokens:** Jede Zeile erläutert die gespeicherte Funktion über `AiRequestLogService::tokenPurpose()`. Das gilt auch für bestehende Einträge ohne Datenmigration: Kontaktdaten erkennen, Lademittel/Transportdaten erkennen, Kundenmail für einen Angebotsentwurf analysieren oder Dashboard-Sprüche erzeugen. Organisationskosten werden ausdrücklich als Abfrage ohne Modell-/Tokenverbrauch ausgewiesen. Unbekannte Funktionskennungen bleiben als unbekannter Zweck erkennbar. Die Beschreibung benennt die Aufgabe, keine einzelnen Kunden oder Mailinhalte.

Eingabetokens umfassen den übergebenen Text, KI-Anweisungen, das Antwortschema und gegebenenfalls Katalog-/Adresskontext. Ausgabetokens entstehen durch die Modellantwort einschließlich etwaiger interner Reasoning-Tokens. Die Anbieterwerte beziehen sich auf die gesamte Anfrage; eine exakte Aufteilung auf einzelne Felder, Anweisungen oder Katalogeinträge wird nicht geliefert und nicht geschätzt. Auch bei verworfenen/fehlerhaften Ergebnissen bleiben gelieferte Verbrauchswerte sichtbar.

**Anzeige bei OpenAI (Dokumentationsstand 29.09.2026):** Der Link **OpenAI-Verbrauch öffnen** führt zu `https://platform.openai.com/usage`. Der Verbrauch wird durch die API-Aufrufe bei OpenAI erfasst; das lokale Protokoll wird nicht hochgeladen. Die [Usage-API](https://developers.openai.com/api/reference/python/resources/admin/subresources/organization/subresources/usage/methods/completions) unterstützt Gruppierungen nach Projekt, OpenAI-Benutzer, API-Schlüssel, Modell, Batch und Service-Tier, jedoch keine frei vergebenen Verwendungszwecke oder `metadata`. Die [Responses-API](https://developers.openai.com/api/reference/cli/resources/responses/methods/create) akzeptiert zwar zusätzliche Metadaten an Response-Objekten; daraus entsteht keine entsprechende Gruppierung im Usage-Bericht. WeConnect ergänzt deshalb keine Metadatenübertragung und behält `store: false` bei.

Für eine getrennte Verbrauchsauswertung bei OpenAI wären eigene Projekte oder API-Schlüssel je Zweck und eine passende Zuordnung der Aufrufe notwendig. Die derzeit gemeinsam konfigurierte Erkennungs-API nimmt diese Trennung nicht vor; die Dashboard-Sprüche haben ihre bestehende separate Zugangskonfiguration. Lokale Benutzer-/Mandanten-IDs sind keine OpenAI-Abrechnungsdimensionen. Anzeige und Zugriffsrechte im angemeldeten OpenAI-Konto separat prüfen; dieses Arbeitspaket verändert keine Projekte oder Schlüssel.

**Webhooks:** [OpenAI-Webhooks](https://developers.openai.com/api/docs/guides/webhooks) senden Ereignisse von OpenAI an einen eigenen HTTP-Endpunkt, beispielsweise `response.completed` für Hintergrundantworten. Sie laden keine lokalen Verwendungszwecke in das Usage-Dashboard und erweitern dessen Gruppierungen nicht. Für künftig asynchrone KI-Aufträge könnten sie das lokale Protokoll nach Abschluss ergänzen; dafür müssten Anfragen eindeutig zugeordnet, Signaturen geprüft und wiederholte Zustellungen ohne doppelte Verbrauchszählung verarbeitet werden. Die bestehenden synchronen Aufrufe erhalten Verbrauchswerte bereits direkt in der API-Antwort. In diesem Arbeitspaket wird kein OpenAI-Webhook eingerichtet.

Die Zweckanzeige benötigt nur den aktualisierten Service und die View, keine weitere Migration. Regressionen: `php tests/ai_request_log_purpose_test.php`, `php tests/ai_request_log_service_test.php`, `php tests/ai_request_log_controller_test.php`, `php tests/mail_offer_ai_test.php` und `node tests/ai_request_log_browser_test.js`; ausschließlich synthetische Antworten ohne kostenpflichtige Anbieteraufrufe.

Pro tatsächlichem Aufruf wird genau ein Eintrag nach Verarbeitung der Antwort geschrieben, auch bei HTTP-Fehlern, Zeitüberschreitungen, Ablehnung, unvollständiger Antwort oder ungültigen Fachdaten. Kostenabfragen mit mehreren Seiten erzeugen je Seite einen Eintrag. Cachetreffer, deaktivierte Funktionen, ungültige lokale Eingaben und vor dem Anbieteraufruf abgewiesene Zugriffe erzeugen keinen Anfrageeintrag. Ein hart beendeter PHP-Prozess kann keinen abschließenden Eintrag mehr schreiben. Bereits vor Einführung ausgeführte Anfragen werden nicht nachträglich rekonstruiert.

Keine Speicherung von Eingabetexten, erkannten Kontaktdaten, Mailinhalten, vollständigen Antworten, Prompts, API-Schlüsseln, HTTP-Headern, URLs, Pagination-Cursorn oder freien Exception-Meldungen. Die bisherigen `store: false`-Vorgaben der Responses-Aufrufe bleiben erhalten. Filter: Funktion, Ergebnis, Benutzer-ID, Mandanten-ID; jeweils höchstens 50 Einträge pro Seite mit ID-basierter Seitennavigation. Die Tokens sind Verbrauchsinformationen, keine Kostenberechnung.

**Einführung:** Migration `357_ai_request_logs.sql` vor Freigabe der neuen Oberfläche über den regulären CLI-Migrationsablauf ausführen. Keine neue Umgebungsvariable, kein externer Runtime-Endpunkt. Neue Aufrufer müssen `AiRequestLogService::run()` um Transport und Antwortprüfung verwenden und ausschließlich `AiRequestLogContext` mit HTTP-Status/Tokenmetadaten befüllen.

**Ausfall und Aufbewahrung:** Wenn die Datenbank nicht beschreibbar ist, die Migration fehlt oder eine aktive fachliche Transaktion den Eintrag beim Rollback verlieren könnte, schreibt der Logger dieselben Metadaten in `storage/logs/ai/requests-YYYY-MM-DD.jsonl` (UTC-Tagesdatei; Ordner 0700, Datei 0600). Das PHP-Konto benötigt Schreibrechte auf diesem Verzeichnis. Es liegt außerhalb von `public/`, wird bei Projekt-Root-Webbetrieb zusätzlich durch die bestehende Root-`.htaccess` gesperrt und ist vom Git-Repository ausgeschlossen. PHP-Fehlerprotokoll auf Meldungen mit `KI-Protokoll:` überwachen. Können beide Speicherwege nicht schreiben, bleibt die KI-Funktion nutzbar; der fehlende Protokolleintrag wird als generische Fehlermeldung gemeldet.

Ersatzdateien sind nicht automatisch in der Webansicht enthalten und werden nicht automatisch importiert; bei Ausfällen zusätzlich serverseitig prüfen und archivieren. Tabelle und Ersatzdateien in die betriebliche Sicherung einbeziehen. Es gibt keine automatische Löschung; Aufbewahrungsfrist und regelmäßige Archivierung/Löschung administrativ festlegen. Ersatzdateien nur nach Sicherung entfernen. In der Webansicht fehlende Tabelle/DB wird ausdrücklich als Fehler angezeigt, nicht als leeres Protokoll.


## Versionen von KI-Anweisungen

Jeder Erkennungsbereich besitzt **Name der neuen Anweisungsversion**, **Neue Anweisungsversion anlegen** und eine Liste gespeicherter Fassungen. Einen Namen, die gewünschte fachliche KI-Anweisung und bei Bedarf Zusatzregeln eingeben; bei Signaturen gehören Anrede- und Telefonoptionen zur Fassung. **Anlegen** speichert die neue Fassung zunächst inaktiv. Der vorher aktive Stand wird beim ersten Versionieren automatisch als **Bisheriger Stand** gesichert. Die Versionsliste zeigt Nummer, Name, Erstellzeit und Aktivkennzeichnung sowie eine schreibgeschützte vollständige Anweisungsvorschau. Die Auswahl allein verändert die aktive Erkennung nicht.

**Gewählte Anweisungsversion aktivieren** stellt die bearbeitete Anweisung, Zusatzregeln und versionierten Signaturoptionen dieser Funktion wieder her. Frühere Fassungen werden nicht geändert oder gelöscht. Modelle, Funktionsaktivierung, API-Zugang und Kundenadressfreigabe gehören nicht zu einer Anweisungsversion und bleiben beim Anlegen/Aktivieren erhalten. Beim Aktivieren gelten weiterhin die aktuellen festen Grundregeln und Validierungen des Programms; die gespeicherte Volltextvorschau dokumentiert den damaligen Stand, wird nicht als frei ausführbare Systemanweisung eingesetzt.

Auch **KI-Einstellungen speichern** erzeugt bei einer tatsächlichen Änderung der aktiven Fachregeln automatisch eine neue aktive Version. Reine Modell-/Zugangs-/Aktivierungsänderungen erzeugen keine unnötige Anweisungsversion. Maximal 100 Fassungen je Funktion; beim Erreichen der Grenze bleiben alle Fassungen erhalten, neue Regeländerungen werden mit Hinweis abgelehnt. Versionsnamen sind optional und auf 120 Zeichen begrenzt, Zusatzregeln weiterhin auf 6.000 Zeichen.

`AiInstructionVersionService` verwaltet unveränderliche Snapshots unter `instruction_versions` und die aktive Versionsnummer unter `active_instruction_versions` in der bestehenden geschützten Version-2-Konfiguration. Keine eigene Versionstabelle; für vollständige Historien ist Migration 358 (`offer_settings.setting_value` als `LONGTEXT`) erforderlich. Schreibvorgänge verwenden dieselbe CSRF-/Superadmin-Prüfung und die bestehende Formularrevision; ein veralteter Tab kann keine neueren Änderungen übergehen. Explizite Versionsaktionen speichern ausschließlich die gewählte Anweisungsfassung bzw. aktivieren sie; sonstige ungespeicherte Formulareinstellungen sollten vorher separat gespeichert werden. Kein Lösch- oder Umbenennungsablauf für bestehende Fassungen.

Zusammen ausliefern: `AiInstructionVersionService`, `AiRecognitionCatalog`, `AiSettingsService`, `AiSettingsController`, die beiden Einstellungsviews und `public/assets/admin/ai-instruction-versions.js`. Die vorhandene Schlüsselverschlüsselung und Abrechnung bleiben unverändert. `ai_instruction_versions_test.php` prüft Anlegen ohne Aktivierung, unveränderte Historie, Wiederaktivieren älterer Fassungen, Funktionstrennung, alte Konfiguration, ungültige/versionenfremde IDs und konkurrierende Formulare. Die Browserprüfung deckt Vorschau sowie Anlegen-/Aktivieren-Formulare auf Desktop und Mobil ab.


### Vollständige fachliche Anweisung bearbeiten

Die aufgeklappte **Vollständige KI-Anweisung** ist ein bearbeitbares Textfeld, nicht nur eine Vorschau. Sie enthält die fachliche Grundanweisung der jeweiligen Erkennung; bis zur ersten Änderung wird die Standardanweisung aus dem Programm verwendet. Eine eigene Fassung ist auf 20.000 Zeichen begrenzt. Ein leeres Feld stellt den automatischen Standard wieder her. Unverändert abgesendete Standardtexte bleiben automatisch, damit Anrede-/Telefonoptionen weiterhin den Standardtext beeinflussen.

**Neue Anweisungsversion anlegen** sichert den bearbeiteten Text zunächst inaktiv; **KI-Einstellungen speichern** übernimmt ihn als neue aktive Version. Gespeicherte Fassungen bleiben schreibgeschützt. **Als Vorlage bearbeiten** kopiert eine gewählte Fassung in das bearbeitbare Eingabefeld sowie ihre Zusatzregeln und Signaturoptionen. Erst der anschließende Speichervorgang erzeugt eine neue Fassung; die Vorlage wird nicht verändert. Das Kopieren aktiviert nichts und ändert keine Schlüssel, Modelle oder Kundenadressfreigaben.

Die tatsächliche Anfrage kombiniert die bearbeitete Fachanweisung, zusätzliche Regeln und feste technische Vorgaben. JSON-Schema, serverseitige Typprüfung, Kundenkontextfreigabe, Quellenprüfung und Zugriffsrechte bleiben im Code wirksam. Das Versionsarchiv hält sowohl den bearbeitbaren Text als auch die damals zusammengesetzte vollständige Anweisung fest. Ältere Versionen ohne eigenes Textfeld bleiben aktivierbar und verwenden wieder die jeweilige Standardanweisung.

Zusätzliche Regression `ai_instruction_editing_test.php`: unveränderter Standard, tatsächlicher Anbieter-Payload mit bearbeitetem Text, automatische Versionierung, Zurücksetzen, Wiederaktivierung und Fehler-Rückanzeige. Die Browserprüfung prüft ausdrücklich beschreibbare Felder, Vorlage laden und Übermittlung der vollständigen bearbeiteten Anweisung.

### KI-Einstellungen nach dem Speichern nicht mehr ladbar

Die bisherige `TEXT`-Spalte fasst nur 65.535 Byte. Vollständige Anweisungen und ihre Historie können diese Grenze bereits nach wenigen Fassungen überschreiten. Migration `358_ai_settings_longtext.sql` erweitert sie auf `LONGTEXT`. Die Textfeldgrenzen von 20.000 Zeichen und 100 Versionen je Erkennung bleiben fachliche Grenzen; die Datenbankprüfung zählt dagegen die tatsächlich codierten UTF-8-Bytes. Vor der Migration lehnt die neue Speicherkapazitätsprüfung zu große Änderungen ab und erhält den bisherigen Stand.

Diagnose ausschließlich mit Metadaten (`OCTET_LENGTH(setting_value)`, `JSON_VALID(setting_value)`, Spaltentyp), ohne Schlüssel oder vollständige Konfiguration in Supportausgaben. Bei beschädigtem JSON zuerst den unveränderten Wert geschützt sichern. Die Migration vergrößert den Speicher, repariert aber keine verlorenen Bytes. Eine intakte Sicherung verwenden oder im Einzelfall nachweisen, welche aktiven Einstellungen und historischen Regeln vollständig vorhanden sind. Keine pauschale Rücksetzung auf Standardwerte und kein blindes Ergänzen von JSON-Klammern. Eine rekonstruierte Vorschau muss vollständig vorhandenen Fachregeln und belegten technischen Zusätzen entsprechen; aktive Zuordnungen nur bei eindeutiger Übereinstimmung herstellen. Vor Übernahme Geheimniswerte und aktive Profile auf Unverändertheit sowie das Ergebnis auf JSON-Gültigkeit prüfen; gegen zwischenzeitliche Änderungen absichern. Danach Laden und Speichern über das echte Formular prüfen.

### Vereinfachte Bedienung der KI-Anweisungen

Oben **Signaturerkennung** oder **Lademittelerkennung** auswählen. Es wird jeweils eine Anweisung direkt bearbeitbar angezeigt, zusammen mit ihrer aktiven Versionsnummer. **KI-Einstellungen speichern** übernimmt geänderte Anweisungen und Optionen; Änderungen aktiver Fachregeln werden wie bisher versioniert. Ungespeicherte Eingaben bleiben beim Wechsel zwischen den Bereichen erhalten. Bestehende Direktlinks öffnen den betreffenden Bereich; nach dem Speichern bleibt er ausgewählt.

**Versionen** enthält die gespeicherten Fassungen, ihre schreibgeschützte Vorschau und die Aktionen **Als Vorlage bearbeiten** bzw. **Diese Version aktivieren**. Eine Vorlage wird oben zum Bearbeiten geladen und ausdrücklich als ungespeichert gekennzeichnet. **Als Entwurf speichern** sichert den oben bearbeiteten Text unter einem optionalen Namen als neue inaktive Version. Nach der Entwurfsanlage öffnet sich die Versionsverwaltung zur weiteren Bearbeitung; nach Aktivierung steht wieder die aktive Anweisung im Mittelpunkt.

**Weitere Einstellungen** enthält Zusatzregeln, fachliche Optionen und Modellwahl. Vorhandene Zusatzregeln werden bereits am geschlossenen Bereich kenntlich gemacht. **OpenAI-Zugang** bündelt den gemeinsamen Hauptschalter und die Schlüsselverwaltung; bei fehlendem Zugang oder Schlüsselfehler ist dieser Bereich geöffnet. Guthaben, Hilfe und vorhandene Berechtigungen bleiben erhalten. Tastaturbedienung unterstützt Pfeiltasten sowie Pos1/Ende; bei ungültigen Pflichtfeldern öffnet sich der passende Bereich automatisch. Ohne JavaScript bleiben beide Erkennungsbereiche vollständig bedienbar.


## KI-Analyse für Angebot aus Mail

Der zusätzliche Erkennungsbereich **Angebot aus Mail** verwendet den bestehenden gemeinsamen OpenAI-Zugang und das vorhandene Responses-Ziel. Die Analyse wird ausschließlich durch einen Klick in WeMail gestartet. Übertragen werden Mailtext, Klarstellung sowie der begrenzte Baustein-/Lademittelkatalog; keine Anhänge, Vorlagenpreise oder Kundenstammdatenbank. Keine neuen Zugangsdaten oder Runtime-URLs. Details zu Limits, Protokollierung, EML-Archivierung, Sitzungsbindung und der vorerst fehlenden Mandantenfreigabe: [Angebot aus Kundenmail](angebot-aus-mail.md).
### Microsoft Graph für Mandantenmail

Alle WeConnect-Mailtransporte einschließlich Mandantenmail und WeMail werden ab Bereitstellung des [zentralen Mail-Logs](40-mail-log.md) mit vollständigen Empfängern (An/Cc/Bcc), Inhalten und Anhängen archiviert. Dafür Migration 365 und ein privates beschreibbares Mailarchiv gemeinsam bereitstellen. Zugriff ausschließlich für Superadmins. Outlook-Entwürfe werden bei Antworten/Weiterleitungen unmittelbar vor dem Versand für das Archiv gelesen; die bestehenden Versandadressen und Berechtigungen bleiben erhalten.

`TenantM365Connection` verwendet für jeden Mandanten dessen `m365_tenant_id`, `m365_client_id`, verschlüsseltes Client Secret und eigene OAuth-Tokens. Die Entra-Redirect-URI ist `https://<Einstiegsdomain>/system/settings/tenant-operations/oauth/callback`; lokal wird fest `http://127.0.0.1:8088` verwendet. Erforderliche delegierte Scopes: `openid email offline_access User.Read Mail.Send Mail.Send.Shared`; der aktuelle Ablauf verbindet ein persönliches technisches Absenderkonto und verlangt, dass dessen Adresse der konfigurierten Mandanten-Absenderadresse entspricht. Der eigentliche Versand verwendet `GraphMailTransport` mit explizitem Senderdatensatz. Globale Systemmail- oder persönliche Benutzerverbindungen werden weder gelesen noch als Rückfall genutzt.

## Firmenvorstellungen ausschließlich über Newsletter

Vorstellungsmails werden über Newsletter-Vorlagen der Kategorie **Vorstellung** verwaltet und versendet. Die vorhandenen Einstiege bei Kunden, Kundenkontakten und Leads führen in diesen Ablauf; erforderlich bleiben die bestehenden Newsletter-Berechtigungen.

Unter `/system/settings/mail-templates` werden Betreff, Nachricht und Badge der alten Vorstellungsmail nicht mehr angeboten oder gespeichert. Ein dauerhafter Hinweis benennt das Newslettersystem. Alte Werte (`lead_introduction_subject`, `lead_introduction_body`, `lead_introduction_eyebrow`) bleiben historisch in der Datenbank erhalten; auch alte Formular-POSTs können sie nicht mehr über diese Einstellungsseite ändern. `CustomerIntroductionService::send()` lehnt den früheren direkten Versand vor Datenbank- oder Mailaktionen ausdrücklich ab. Keine Migration notwendig.

## Frachtmatrizenimport mit KI (14.10.2026)

Im Angebots-Frachtimport startet **Mit KI erkennen** eine eigene Erkennung mit Vorschau. Kein automatischer KI-Fallback. Das Profil **Frachtmatrizenimport** in `/system/settings/ai` enthält die Anweisung aus `_docs/frachtmatrix-ki-import-prompt.md`, Zusatzregeln, Modell und Versionen. Gemeinsamer Schlüssel/Hauptschalter und globale/EU-Verarbeitungsregion gelten weiter. Das KI-Protokoll verwendet den Zweck `freight_matrix`; bestätigte Imports erhalten zusätzlich einen atomaren, inhaltsfreien Audit. Keine neue Migration.

[Bedienung, Datenumfang, Grenzen, Upload, Rückweg, Prüfnachweise und offene echte KI-/Zielsystemabnahme](frachtmatrix-ki-import.md). Der bestehende Direktimport bleibt verfügbar. Das lokale Paket ist keine produktive Aktivierungs- oder Abnahmebestätigung.

### Screenshot-Erkennung und Schema-Korrektur (14.10.2026)

Der Frachtmatrizenimport nimmt zusätzlich PNG/JPG/WebP bis 8 MB entgegen. Bildmetadaten werden lokal entfernt; ein bildfähiges Modell liefert Abschrift und Zuordnung. Sichtbare Bildinhalte gehen an denselben ausgewählten OpenAI-Endpunkt. Die Vorschau zeigt das Bild zum verpflichtenden fachlichen Vergleich. GD und ausreichende Upload-/Speichergrenzen erforderlich. Das zuvor fehlende JSON-Antwortschema ist jetzt direkt in der PHP-Klasse enthalten. [Upload, Datenumfang, Grenzen und offene Abnahme](frachtmatrix-ki-screenshots.md).

### Frachtmatrix: flexible Zuordnung und API-Schlüsselquelle (14.10.2026)

Der Frachtimport hat den eigenen Modellstandard `gpt-5.4-mini`; jedes Erkennungsmodell bleibt separat unter „Weitere Einstellungen“ wartbar. Die aktive `.env`-Quelle bevorzugt jetzt `OPENAI_APIKEY`, ersatzweise `CONTACT_SIGNATURE_OPENAI_API_KEY`. Gespeicherte und deaktivierte Zugänge bleiben ausdrücklich getrennt. Die Auswahlliste zeigt nach Neuladen die tatsächliche Quelle. Bei einer technisch widersprüchlichen Matrixzuordnung ist ein einmaliger Korrekturaufruf innerhalb desselben 180-Sekunden-Budgets zulässig; beide Aufrufe sind abrechenbar und werden inhaltsfrei protokolliert. Collimaße und Gewichte links im Palettenmatrixkopf werden auf Nutzerauftrag nicht importiert. [Bereitstellung, Prüfungen und Grenzen](frachtmatrix-ki-flexibel.md).


### Frachtmatrix: vereinfachter Prompt und getrennte Bildabschrift (14.10.2026)

Screenshots werden in einer eigenen KI-Abschrift gelesen und anschließend mit unveränderlichen Zellverweisen fachlich zugeordnet; normale zwei, höchstens drei abrechenbare Aufrufe einschließlich einmaliger Zuordnungsprüfung, gemeinsam 180 Sekunden. Text maximal zwei. GPT-5.4 mini verwendet mittlere Denkzeit. Die exakt gespeicherte Kopie des alten Standardprompts wird durch den neuen Standard ersetzt; eigene Prompts und Versionen bleiben erhalten. Freie Collinamen, Zahl und ab/bis, kg-Staffeln und letzte Zusatzstaffel „je weitere 100 kg“ werden über die bestehenden Mengen-/Gewichtsspeicherwege verarbeitet. EUR/€ akzeptiert; echte Fremdwährungen bleiben gesperrt. Sechs Laufzeitdateien, keine Migration; echte synthetische Modellantworten, Replay des endgültigen Codes und native Speicherung geprüft, Zielabnahme offen. [Betrieb, Kosten, Upload, Rückweg und Nachweisgrenzen](frachtmatrix-ki-zuordnung.md).


### Frachtmatrix: Ladeanzeige, Zwischenablage und unveränderte Preisbasis (14.10.2026)

**Mit KI erkennen** zeigt sofort Status und Spinner und verhindert einen weiteren Klick bis zur Antwort. **Screenshot einfügen** liest die Zwischenablage nur nach ausdrücklichem Klick; alternativ im Importformular ⌘V/Strg+V. Nur genau ein PNG/JPG/WebP bis 8 MB wird übernommen. Vorschau und Auswahl sind lokal; erst **Mit KI erkennen** übermittelt die ausgewählte Quelle über den bestehenden Uploadweg. Eingegebener Tabellentext bleibt im Formular erhalten und wird bei aktiver Bild-/Dateiquelle nicht zusätzlich übermittelt. Entfernen der Datei stellt den Tabellentext wieder bereit. Browserberechtigung und DataTransfer-Unterstützung bleiben technische Voraussetzungen; die normale Dateiauswahl bleibt verfügbar.

**Sendungspreise bleiben Sendungspreise.** In keinem Importformat wird automatisch dividiert oder multipliziert. Migration **431** ergänzt nullable `import_price_basis` an Tarif und Angebotskopie, ohne historische Preise oder Daten zu ändern. Auswahl und Werte werden atomar gespeichert; VP ohne vorbereitete Metadaten wird abgewiesen. Die KI-Vorschau startet mit der gewählten Quellpreisbasis. Der Umschalter Sendungspreise/Palettenpreise ist ausschließlich eine Anzeigehilfe für genaue Mengen; bei ab/bis, Gewichten und anderen nicht eindeutig umrechenbaren Staffeln erscheint keine abgeleitete Stückpreisanzeige. Die Bestätigung übernimmt stets Originalwerte und ursprüngliche Auswahl. Alte KI-Vorschauen müssen wegen der geänderten Preissemantik neu erkannt werden. Bestehende bewusste Preisumrechnungsaktionen bleiben eigenständige Aktionen.

Keine neue Route, externe Laufzeitadresse, Modellwahl oder zusätzliche API-Aufrufe; keine OpenAI-Tests dieses Folgepakets. Native synthetische Speichertests und DOM-Prüfungen bestanden. Browser-/Desktop-/Mobil- und Zielabnahme wegen nicht startender CUA-Laufzeit offen. [Uploadreihenfolge, Prüfnachweise, Rückweg und Betriebsgrenzen](frachtmatrix-ki-bedienung-preisbasis.md).
