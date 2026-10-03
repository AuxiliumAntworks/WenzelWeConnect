# Öffentliche Echtheitsprüfung `/check`

## 03.10.2026 – Prüfbereich nur noch per Variable

Ausdrücklich bestätigt: Der automatische Prüfbereich wird nicht mehr an Nachrichten angehängt. Der kompakte Bereich erscheint ausschließlich durch `{mail.pruefhinweis}` (auch doppelte Klammern) im Nachrichtentext oder der globalen Fußzeile; `{mail.pruefziffer}` liefert weiterhin nur den Code. Ohne Variable bleibt die Nachricht unverändert. Die Erzeugung/Veröffentlichung der Nachweise und deren Mandanten-/Domainbindung bleiben erhalten. Details, lokale Prüfungen und offene produktive Abnahme: `41-mandanten-mailvorlagen.md`, Uploadliste: `mail-pruefhinweis-downloadversand-upload.json`. Keine Migration oder neue Aktivierung. Diese Änderung ersetzt die nachfolgenden historischen Aussagen zum automatischen Anhängen.

## 02.10.2026 – Diagnosekorrektur zu ERR-20261002-110704-52862dff

Der bisherige Fehlerwächter erfasst alle HTTP-Statuscodes ab 500, bezeichnet sie aber im Bericht, PHP-Log und Mailbetreff pauschal als 500. `/check/verify` antwortet bei ausgeschalteter Prüfung oder abgefangenen Ausnahmen mit 503. Die auf der produktiven Prüfseite gelesene Meldung entspricht diesem Nichtverfügbarkeitszustand. Plesk-Protokoll am 02.10.2026 lesend geprüft: Die Anfrage um 11:07:04 UTC erhielt tatsächlich HTTP 503. Auch die neue synthetische Codeabfrage um 11:20:45 UTC lieferte 503. Der Ausnahmezweig hinterließ keine zusätzliche Fehlermeldung.

Korrektur: Berichte enthalten `http_status`; Statusmeldung, PHP-Log und Mailbetreff verwenden den tatsächlichen 5xx-Status. Bestehende eingereihte Berichte ohne dieses Feld bleiben kompatibel. Die Echtheitsprüfung hält einen deaktivierten Schalter ausdrücklich fest und erfasst bei Ausnahmen die bereinigte Ursache, Datei, Zeile und den Stack ohne Argumente. Öffentliche Antwort, Status 503, Schutzprüfungen, Oberfläche und Aktivierung bleiben unverändert. Fehlerberichte werden weiterhin regulär erfasst und an die bestehenden Empfänger verarbeitet.

Upload bei bereits installierter Echtheitsprüfung: zuerst `app/Core/ServerErrorMonitor.php`, danach `app/Services/SystemErrorNotificationService.php` und `app/Http/Controller/AuthenticityController.php`. Abgegrenztes Manifest: `echtheitspruefung-diagnose-upload.json`. Keine Migration oder Assetänderung; keine `.env` hochladen. Vor Upload diese drei Serverdateien sichern und zwischenzeitliche Änderungen abgleichen. Rückweg: ausschließlich deren gesicherte Fassungen, ohne Datenbank-/Register-Restore.

Lokal isoliert geprüft: Router mit synthetischer SQLite-Datenbank für deaktivierten Schalter, nicht beschreibbaren Registerpfad, Datenbankfehler und erfolgreiche Abfrage; Quelle/Stack, Datensparsamkeit und unveränderte öffentliche Antwort. Regression scheitert am Ausgangsstand und besteht mit Korrektur. Echte lokale HTTP-Tests für 500/502/503, Fehler-Mailbetreff samt Altberichten, bestehende Echtheitsprüfungs-/Mailtransporttests und PHP-Syntax erfolgreich. Keine Oberflächendatei geändert.

**Produktiver Befund vom 02.10.2026:** Nach erneuter Plesk-Anmeldung wurde über das SSH-Terminal ausschließlich der einzelne Aktivierungsschalter ausgewertet: In `/var/www/vhosts/weconnect.wenzel-logistics.com/httpdocs/.env` existiert keine Definition von `AUTHENTICITY_CHECK_ENABLED`. Die tatsächliche CLI-Auswertung mit PHP 8.5.11 bestätigt `enabled=false`. Die vom Nutzer genannte `1` ist in dieser wirksamen Serverdatei nicht vorhanden. Die vollständige `.env` wurde nicht angezeigt; deren Öffnung im Dateieditor war von der automatischen Freigabeprüfung wegen enthaltener Zugangsdaten abgelehnt worden. Die begrenzte Prüfung gab nur Anzahl/Wirksamkeit des benannten Schalters aus.

Sämtliche 18 Laufzeitdateien des erweiterten Pakets auf dem Server vorhanden. Die drei Diagnosekorrekturen stimmen inzwischen per SHA-256 mit dem vorbereiteten lokalen Paket überein (Upload erfolgte nicht durch den Agenten). Die Routen entsprechen dem aktuellen gemeinsamen Projektstand einschließlich paralleler Änderungen. Privater Registerpfad außerhalb von `public`, kanonischer und beschreibbarer vorhandener Elternpfad, aktiver Wenzel-Mandant und passende Prüfdomain lesend bestätigt. `storage/authenticity` existiert noch nicht und wird bei aktivierter erster Abfrage angelegt; vorhandenes Mail-Log ist beschreibbar.

**Nachkontrolle 02.10.2026, 11:27:48 UTC / 13:27:48 Europe/Vienna:** Nach Nutzerhinweis erneut eng begrenzt geprüft. Die Serverdatei wurde inzwischen um 11:26:39 UTC geändert und enthält nun genau eine Definition in Zeile 47: `AUTHENTICITY_CHECK_ENABLED=1`. Die tatsächliche PHP-Auswertung bestätigt `enabled=true` und verfügbaren Prüfdienst. Der frühere Fehlbefund beschreibt den damaligen Dateistand, nicht den aktuellen. Keine Änderung der Serverkonfiguration durch den Agenten; die angefragte Ergänzung ist nicht mehr erforderlich.

Frisch geladene Produktivseite im Browser geprüft: unbekannter synthetischer Mailcode liefert korrekt „Kein Versandnachweis gefunden“; eine nicht registrierte lokale synthetische Textdatei wird im Browser gehasht und liefert korrekt „Kein Dateinachweis gefunden“. Beide Abfragen ohne Nichtverfügbarkeitsfehler. Keine operative Datei verändert, kein echter Versand und kein Altbestandsindexlauf. Damit ist die gemeldete Nichtverfügbarkeit behoben. Positive Nachweise aus regulären Mails/registrierten Bestandsdateien sowie Indexjobs bleiben gesonderte Abnahmepunkte.


Stand: 02.10.2026. Paket auf dem Server vorhanden, Aktivierung inzwischen wirksam und negative Mail-/Dateiabfragen produktiv geprüft; positive Nachweise und Indexjobs noch gesondert abzunehmen. Verbindlicher Paketumfang: `echtheitspruefung-upload.json`. Der Nutzer führt den Upload aus.

## Vereinbarter Umfang

- Alle künftig über WeConnect versendeten Kundenmails erhalten bei verfügbarer Prüfung einen zufälligen Prüfcode. Die zentralen Transportwege ergänzen ihn auch bei anderen über dieselben Wege versendeten Nachrichten. Outlook-Versand außerhalb von WeConnect wird nicht erfasst.
- Nach Eingabe des Codes werden Unternehmen, Versanddatum (Europe/Vienna), Betreff und Absender angezeigt. Empfänger, Cc/Bcc, Inhalt, interne Datensatznummern und Downloadlinks werden nicht öffentlich ausgegeben.
- Jeder Nachweis gehört einem Mandanten. Ein expliziter Versand-/Vorlagenmandant hat Vorrang. Vom Nutzer ausdrücklich bestätigt: bisherige Versandwege und persönliche WeMail-Wege ohne eigenen Mandanten gehören zu Wenzel. Die aktuelle Browser-Mandantenauswahl wird hierfür nicht verwendet.
- Am 02.10.2026 bestätigt: Auch bereits vorhandene, eindeutig zugeordnete Angebots-PDFs und gespeicherte Ausschreibungs-ZIPs werden beim ersten Indexlauf erfasst. Dafür ist keine zusätzliche Laufzeitentwicklung erforderlich; einmaliges Lesen und Hashen benötigt abhängig vom Archivumfang Serverzeit. Die Originaldateien bleiben unverändert.
- Dateien werden über SHA-256 verglichen. Der Browser liest sie in einem Worker in 2-MiB-Stücken; ausschließlich der Fingerabdruck wird übertragen, weder Dateiname noch Inhalt. Gleiche Dateien unterschiedlicher Mandanten haben getrennte Nachweise.
- Eine Prüfung ist nur auf der beim jeweiligen Mandanten hinterlegten `entry_domain` möglich; mehrere Mandanten können dieselbe Domain verwenden. Deaktivierte Mandanten liefern keine positiven Ergebnisse. Bestehende Domain-Betriebssperren bleiben wirksam.

Ein gültiger Mailcode belegt die Übergabe an den Mailtransport, nicht den Empfang im Postfach oder einen unveränderten Mailtext. Ein Code kann kopiert werden. Deshalb nennt die Seite ausdrücklich die Vergleichsangaben und die Nachweisgrenze. Eine passende Datei ist bytegleich mit einem hinterlegten Nachweis; sie wird nicht pauschal als vom Unternehmen erstellt, aktuell freigegeben oder rechtsverbindlich bezeichnet. Keine Übereinstimmung bedeutet nicht automatisch Fälschung.

## Anbindung und Speicherung

`MailLogService` reserviert den Code vor dem Versand, protokolliert die ergänzte tatsächliche Nachricht und veröffentlicht den Nachweis erst nach gespeichertem Status `accepted`. Die Callback-Verträge von PHP-Mail, SMTP, Graph, Systemfehlermail und WeMail erhalten deshalb die vorbereitete Nachricht. Bei WeMail wird der tatsächlich gesendete Microsoft-Entwurf vor `/send` um den Prüfbereich ergänzt. An/CC/BCC, Betreff, Antwortadresse, Anhänge, Rechte, Versandbedingungen und sonstiger Inhalt bleiben erhalten.

`pending`, `rejected` und `uncertain` werden nie positiv bestätigt. Ein verspäteter Indexlauf eines noch offenen Snapshots kann einen bereits angenommenen Nachweis nicht zurückstufen. Ein Fehler des zusätzlichen Registers löst keine Versandwiederholung aus. Kann schon die Codevorbereitung nicht erfolgen, wird die vorhandene Nachricht ohne Prüfcode versendet und eine Meldung mit Präfix `Echtheitsprüfung:` geschrieben. Das bestehende obligatorische Mail-Log bleibt unverändert Voraussetzung des Versands. Der Dateinachweis erfasst alle nicht eingebetteten, tatsächlich archivierten Binäranhänge akzeptierter Nachrichten; externe Referenzanhänge ohne gespeicherten Inhalt werden nicht als Datei bestätigt.

Das zusätzliche Register liegt privat unter `storage/authenticity`, alternativ `AUTHENTICITY_DIRECTORY` (absoluter kanonischer Pfad ohne Symlinks, außerhalb des Webroots). Verzeichnisse werden mit 0700, Dateien mit 0600 angelegt. Es enthält nur Hashschlüssel, Status und Quellbezüge; die Mailmetadaten kommen bei der Prüfung aus dem privaten Mail-Log. Codes sind 128 zufällige Bits, dargestellt als acht Vierergruppen. Der Code wird nie Bestandteil eines Links oder GET-Parameters.

Das Register ist ein wiederaufbaubarer Nachweisindex, keine weitere fachliche Datenquelle. `storage/mail-log` beziehungsweise `MAIL_LOG_DIRECTORY` und `storage/authenticity` in Sicherungen aufnehmen. Web, CLI und Worker müssen dieselben Verzeichnisse und den passenden Betriebssystembenutzer verwenden. Bestehende Dokumentarchive bleiben unverändert; keine Datenbankmigration erforderlich. Es gibt keine öffentlichen Registrierungs-, Listen- oder Downloadendpunkte.

## Bereitstellung und Aktivierung

1. Vor dem Nutzerupload aktuelle Serverdateien sichern und gegen das Paket abgleichen. Der direkte Abgleich war hier nicht abschließbar: IP-/Anwendungsdomain passten nicht zum FTPS-Zertifikat; der belegte Plesk-Servername bestand die Zertifikatsprüfung, danach lief der FTPS-Datenkanal in einen Timeout. Zertifikatsprüfung wurde nicht abgeschaltet. Der alternative Dateimanager führte zur Plesk-Anmeldeseite. Fremde Änderungen am Server dürfen nicht überschrieben werden.
2. Die gemeinsame `app/Http/routes.php` enthält bereits die parallel vorbereiteten Kundenportalrouten. Deren vollständiges Paket gemäß `kundenportal-upload.json` muss vorher oder gemeinsam bereitstehen; für die gemeinsame Routendatei gilt der neuere Hash aus `echtheitspruefung-upload.json`. Keine ältere Routendatei aus einem anderen Paket darüberkopieren. Alle im Manifest genannten Laufzeitdateien zusammen bereitstellen, neue Services/Views/Assets zuerst, danach `MailLogService` und Transporte, Routen zuletzt. Die Transportcallbacks akzeptieren auch den bisherigen Aufruf ohne Zusatzargument; der Prüfschalter muss während des Dateiaustauschs aus bleiben. Keine `.env`, Datenbank, Dokumentarchive oder lokalen Testdaten hochladen. Die Aktivierung bleibt zunächst aus (`AUTHENTICITY_CHECK_ENABLED=0`, Standard).
3. Private Schreibpfade, bestehendes Mail-Log, aktive Mandanten und deren kanonische `entry_domain` prüfen. `/check` normal neu laden und die inhaltlich versionierten JavaScript-/Worker-/CSS-URLs prüfen. PHP-OPcache nach dem üblichen Deploymentverfahren aktualisieren.
4. Nach Serververgleich und betrieblicher Prüfung `AUTHENTICITY_CHECK_ENABLED=1` setzen. `AUTHENTICITY_LEGACY_TENANT_CODE=wenzel` ist der bestätigte Standard für nicht explizit zugeordnete Altwege. Ein anderer expliziter Mandant oder ein ungültiger/deaktivierter expliziter Bezug fällt niemals auf Wenzel zurück.
5. Den bestätigten Altbestand nach dem folgenden Abschnitt mit `--include-existing` zunächst in der Vorschau prüfen und anschließend mit `--apply` registrieren. Für die laufende Erfassung `--include-existing --new-only --apply` verwenden. Im gewählten Modus ist kein `AUTHENTICITY_FILES_FROM` erforderlich. Der produktive Erstlauf steht bis nach dem Upload und der Serverprüfung aus.
6. Nach dem Upload die öffentliche Seite auf Desktop/Mobil prüfen. Eine regulär versendete Kundenmail mit Prüfcode kontrollieren; keine operative Nachricht allein als Test versenden. Bei einem gewünschten zusätzlichen Testversand zuvor konkreten Testfall und Empfänger festlegen. Graph-/SMTP-/PHP-Annahme allein ersetzt keine Darstellungskontrolle im tatsächlich verwendeten Mailclient.

Die bestehenden Mail-/Dateiabläufe werden weder gesperrt noch aktiviert. Der Schalter steuert nur die zusätzlichen Nachweise. Abschalten beendet neue Codeerzeugung und öffentliche Abfragen; vorhandene Nachweise bleiben gespeichert. Für einen Rückweg entweder diesen Schalter ausschalten oder ausschließlich das gesicherte Dateipaket wiederherstellen. Kein Datenbank-Restore und keine Löschung zwischenzeitlicher Mails oder Dateien.

## Dateien auf dem Server erfassen

`tools/reindex-authenticity.php` liest ausschließlich fest definierte Datenquellen mit bestätigter Mandanten-/Objektzuordnung:

| Quelle | Inhalt |
|---|---|
| `offer_pdf` | Unveränderliche Angebots-PDF-Archive aus `offer_documents`, Mandant über `offers` |
| `tender_package` | Gespeicherte Ausschreibungs-Kundenpakete aus `tenant_tender_public_links` |
| `tender_archive` | Gespeicherte Ausschreibungs-Abschlussarchive aus `tenant_tender_archives` |

Vor der ersten Registrierung müssen tatsächlicher Dateipfad, zugehörige Angebots-/Ausschreibungsnummer im Pfad, Dateigröße und SHA-256 mit den gespeicherten Angaben übereinstimmen. Verknüpfte Dateien, falsche Objektpfade, fehlende Dateien oder abweichende Hashes werden abgewiesen. Keine beliebige Registrierung des Serverdateisystems, keine PDF-Neuerzeugung und keine fachlichen Statuswechsel. Nicht installierte optionale Quellen werden als `available:false` ausgewiesen.

Beispiele, jeweils als PHP-/Worker-Benutzer im Projektverzeichnis:

```sh
# Bestätigte Auswahl einschließlich vorhandener Dateien, zunächst als Vorschau:
php tools/reindex-authenticity.php --include-existing
# Nach Prüfung der Vorschau dieselbe Auswahl registrieren:
php tools/reindex-authenticity.php --include-existing --apply
```

Ohne `--apply` ist der Lauf eine Vorschau. `--include-existing` erfasst passende Quellen ohne zeitlichen Stichtag; eine eventuell gesetzte Variable `AUTHENTICITY_FILES_FROM` begrenzt diesen Modus nicht. Ohne `--include-existing`, `--from` oder `AUTHENTICITY_FILES_FROM` verweigert das Werkzeug einen Dateilauf.

Für die laufende Erfassung beispielsweise alle fünf Minuten `php /absoluter/projektpfad/tools/reindex-authenticity.php --include-existing --new-only --apply` ausführen. `--new-only` überspringt die erneute Dateilesung bereits registrierter Fingerabdrücke. Es ist keine nachträgliche Integritätsprüfung des gesamten Archivs. Eine neu erzeugte, ausschließlich auf dem Server gespeicherte Datei wird spätestens nach dem nächsten erfolgreichen Lauf prüfbar. Mailanhänge werden unmittelbar beim akzeptierten Versand registriert.

Die Abfragen laufen ohne fachliche Schreibtransaktion, in Stapeln von 250 Datensätzen. Die Ausgabe nennt `source`, `after`, `more`, `checked`, `registered`, `existing` und `invalid`. Für einen begrenzten/fortgesetzten Einzellauf `--source=offer_pdf --after=123 --limit=250` ergänzen. Vollständige Läufe sind wiederholbar; es werden keine Dateien oder Geschäftsdatensätze überschrieben. `invalid>0` beziehungsweise Rückgabecode 1 erfordert Prüfung. Bei gleichzeitig noch offenen Fachtransaktionen bleibt ein späterer regulärer Lauf nötig, um inzwischen bestätigte Dateien zu erfassen.

Mailnachweise einschließlich Anhänge lassen sich aus akzeptierten Mail-Log-Einträgen wieder aufbauen:

```sh
php tools/reindex-authenticity.php --mail-logs --since-days=2 --apply
```

Diesen Abgleich ebenfalls periodisch ausführen. Nach längerer Störung oder Wiederherstellung `--since-days` weglassen. Es werden ausschließlich Einträge mit ursprünglich erzeugtem Prüfcode übernommen; historischen Mails ohne Code wird kein Code nachträglich unterstellt. Bei einem `pending`-Archivstand wird kein Versand behauptet. Original-Mail-Log und Transporthistorie müssen erhalten bleiben.

## Prüfungen und offene Abnahme

- Neue Regressionen: `authenticity_service_test.php`, `authenticity_transport_test.php`, `authenticity_controller_test.php`, `authenticity_hash_test.js`. Synthetische SQLite-Daten, kontrollierte PHP-/SMTP-/Graph-Adapter, echte lokale Controller-/Worker-Ausführung. Geprüft: tenant-/domainübergreifende Abfragen, gleiche Dateien mehrerer Mandanten, deaktivierter Mandant, expliziter Vorlagenkontext, Wenzel-Altwege trotz anderem Workspace, Metadatenbegrenzung, CSRF, Größen-/Uploadschutz, Rate-Limit, positive/negative/ungewisse Transporte, Speicherfehler mit Wiederaufbau und unveränderte Binäranhänge.
- Altbestandsmodus zusätzlich mit einem synthetischen historischen PDF lokal geprüft: Vorschau veröffentlicht nichts, Registrierung und Wiederholung funktionieren, Mandantengrenzen bleiben wirksam, Originaldatei und fachliche Datenbankzeilen bleiben unverändert. Kein produktiver Indexlauf ausgeführt.
- Bestehende Tests für Mail-Log, Transporte, Graph, Systemfehlermail, WeMail, Inlinebilder und Headerinjektion bestanden. Zusätzlich ist der Mischstand aus bisherigem Logger und neuen Transportcallbacks in vier Transportregressionen erfolgreich geprüft. PHP-Syntax, JS-Syntax und App-Klassenimporte geprüft.
- Die inkrementelle SHA-256-Berechnung ist gegen Node `crypto` für bekannte Vektoren, Binärdaten, Paddinggrenzen und Dateien über mehrere 2-MiB-Stücke geprüft.
- Ganze Seite mit leerem Formular, gültigem Mail-/Dateitreffer, langem Unternehmen/Betreff, unbekanntem Code und veränderter Datei im lokalen Browser geprüft. Desktop 1440 px: Beschriftungen und beide 44-px-Eingaben fluchten; Mobil 390/320 px ohne horizontalen Überlauf. Dateiauswahl, Worker, API, Fehleranzeige und normales Asset-Neuladen geprüft. Mailfuß im Browser bei 1440/390 px geprüft, noch nicht in echten Outlook-/anderen Mailclients.
- Gemeinsame Muster: UIkit-Container, `wc-section`, `wc-form-grid`, `wc-field`, `wc-input`, `wc-button`, `wc-alert` und `wc-integrity-hash`; keine neue CSS-Datei und keine Änderung globaler Styles. Mailfuß übernimmt `MailStyleService` und vorhandenes Mail-Buttonmuster mit Mandanten-Mailfarbe. Design-Audit der Prüfseite ohne Meldungen; die eine Renderer-Meldung betrifft den für HTML-Mails übernommenen Inline-Mailstil. Grafikprüfung: 467 Bestandssignale, keine neue Grafikmeldung in den neuen Views.
- `monolith_growth_guard_test.php` scheitert auch im ursprünglichen Projekt mit „Die Angebotsansicht muss den vorbereiteten Kommentarbereich verwenden.“ Dieser bestehende Fehler wurde nicht im Rahmen der Echtheitsprüfung verändert. `public/index.php` und Übergangs-RouteHandler bleiben unverändert.

Offene Punkte und Abschlusskriterien:

| Punkt | Status / Abschlusskriterium |
|---|---|
| Bestehende Dateien | Einbeziehung am 02.10.2026 bestätigt; Erstlauf mit `--include-existing` nach Upload und Serverprüfung ausführen |
| Serververgleich | Aktuelle Serverfassungen nach verfügbarer FTPS-/Plesk-Verbindung abgleichen und sichern |
| Bereitstellung | Paket liegt im normalen Projektordner; tatsächlicher Upload durch Nutzer steht aus |
| Aktivierung / Jobs | Erst nach Serverprüfung Schalter, private Pfade und regelmäßige Indexläufe einrichten |
| Produktive Abnahme | Tatsächlich ausgelieferte Seite, normale Asset-URLs und regulär versendete Mail mit passendem Dateiinhalt prüfen |

Eine lokale Browserabnahme ersetzt keinen dieser noch offenen produktiven Nachweise.
