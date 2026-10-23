# Transportauftrag mit Dokumenten

Stand: 22.10.2026. **Nutzer bestätigt ursprünglichen Upload, Migration 464 und Aktivierung. Der öffentliche Formularweg ist im Zielsystem erreichbar. Eine Lücke bei Kunden ohne bisherigen Bestellcode wurde festgestellt und lokal korrigiert: 13 ergänzende Laufzeitdateien einschließlich Zugangsreitern liegen jetzt im normalen Projektordner bereit. Dieser Ergänzungsupload und die anschließende produktive Abnahme sind noch offen.**

Der Nutzer bestätigte, zuvor den normalen Projektordner hochgeladen zu haben. Dieser enthielt zu diesem Zeitpunkt noch nicht die Laufzeitänderungen. Das war ein Übergabeversäumnis. Nun liegen alle 23 Laufzeit-/Migrations-/Werkzeugdateien und sieben Tests an ihren vorgesehenen relativen Pfaden. Alle sechs geänderten Bestandsdateien entsprachen vor der Übernahme weiterhin exakt den dokumentierten lokalen Ausgangshashes; parallele Änderungen wurden nicht überschrieben. Die bereitgestellten Dateien stimmen mit den isoliert geprüften Artefakten überein. Die lokale `.env` enthält weiterhin `TRANSPORT_DOCUMENT_ORDERS_ENABLED=0`; sie wurde nicht geändert. Ein unabhängiger Vergleich mit dem tatsächlichen Serverstand ist weiterhin nicht möglich.

## Vereinbarter Ablauf

Der Kunde wird durch den Code im Link `/transportauftrag?code=…` erkannt. Im Kundenreiter „Zugänge“ gibt es nach dem Ergänzungsupload einen eigenen Abschnitt „Transportauftrag mit Dokumenten“. „Dokument-Bestellcode generieren“ benötigt keine festen Adressen. Danach stehen Code, kopierbarer Link, Öffnen, Deaktivieren/Aktivieren und Erneuern zur Verfügung. Der Zugang gilt unbefristet bis zum Widerruf; Erneuern erhält den Aktivierungsstatus. Bestehende Anfrage-/Bestellcodes und der bereits ausgelieferte Dokumentlink mit einem alten Bestellcode bleiben erhalten. Nach Einstieg wird der Code aus der URL entfernt; der Entwurf gehört zur aktuellen Sitzung.

Ein Transportauftrag enthält 1–20 Teilaufträge. Jeder Teilauftrag benötigt ein CMR- oder Transportauftrags-PDF und ein Lieferschein-PDF. Der Kunde lädt beide gemeinsam hoch, prüft die vorgeschlagenen Lieferanten-/Abhol- und Lieferadressen, ergänzt fehlende Angaben und bestätigt die Dokumentzuordnung. Referenz, Lieferdatum, Warenangaben und Zusatzinformationen sind ergänzbar. Zusatzinformationen je Teilauftrag und zum gesamten Transportauftrag verwenden den ausdrücklich gewählten Editor.js mit Variablenauswahl. Die Durchführung bleibt von der Rückbestätigung durch die Disposition abhängig.

Beide Originaldateien bleiben dem jeweiligen Teilauftrag zugeordnet. Die interne Leadansicht zeigt alle Teilaufträge und ihre Dokumente. Der bestehende geschützte Dokumentdownload prüft weiterhin aktuelle Rechte und Mandantenzuordnung. Zusammenfassungen und Benachrichtigungen enthalten sämtliche Teilaufträge; bestehende Versandempfänger, Betreffvorlagen und Versanddienste werden verwendet. Tests versenden keine Nachrichten.

## Auslesen ohne KI

Die Verarbeitung verwendet ausschließlich lokales Poppler `pdftotext -layout`. Es werden keine Dokumente an einen KI-Dienst übertragen. Die erste Erkennungsregel unterstützt die beschrifteten parallelen Adressspalten des bereitgestellten Musters. Aus dem Muster wurden Referenz, Lieferant, Empfänger und der ausdrücklich bezeichnete Liefertermin erkannt; weitere Datumsangaben ersetzen diesen Termin nicht.

Unbekannte Layouts, Bildscans, geschützte PDFs und fehlendes Poppler führen zur manuellen Eingabe mit Hinweis. Es gibt keine OCR und keine allgemeine Zusage für sämtliche CMR-Layouts. Waren/Mengen werden derzeit manuell übernommen. Der Lieferschein wird als zugehöriges Original gespeichert; seine Inhalte werden nicht automatisch mit dem Auftragsdokument abgeglichen. Dokumentinhalt ist ausschließlich Datenquelle und wird niemals als Programmanweisung ausgeführt.

## Betrieb und Grenzen

- `TRANSPORT_DOCUMENT_ORDERS_ENABLED=0` ist der Standard. Erst nach den unten genannten Prüfungen gezielt auf `1` setzen.
- `TRANSPORT_PDFTOTEXT_BIN=/usr/bin/pdftotext` ist der Standardpfad. Bei abweichender Installation absoluten Pfad setzen. PHP benötigt `proc_open`, `fileinfo`, `mbstring` und Zugriff auf das Programm. Poppler über die Serverpaketverwaltung aktuell halten. Fehlt die Auslesung, bleibt manuelle Erfassung möglich.
- Maximal 12 MiB je PDF, 64 MiB je Transportauftrag, 20 Teilaufträge, fünf offene Entwürfe pro Sitzung. Höchstens 80 Uploadversuche je Bestellcode innerhalb von zwei Stunden, über Sitzungen hinweg mit Dateisperre gezählt. Die kleinen Zählerdateien bleiben je Code bestehen und werden bei Ablauf wiederverwendet.
- PHP `upload_max_filesize` mindestens `12M`, `post_max_size` mindestens `26M`, Webserver-Requestlimit passend für zwei Dateien plus Multipartdaten, `max_file_uploads` mindestens 2. Tatsächliche Größen/MIME/PDF-Kopf werden zusätzlich serverseitig geprüft. Dateitypprüfung ist kein Virenscanner.
- Die Auslesung hat ein 15-Sekunden-Limit und höchstens 1 MiB Textausgabe. Das begrenzt nicht den vollständigen Speicherbedarf des Poppler-Prozesses; Host-/PHP-Workerlimits, Speicherplatzüberwachung und Betrieb unter einem eingeschränkten Systemkonto bleiben erforderlich. Ein einzelner Host beziehungsweise gemeinsam genutzter privater Speicher ist vorausgesetzt.
- Temporär: `storage/transport_order_drafts`, Verzeichnisse 0700, PDFs 0600. Endgültig: bestehende private Lead-Dokumentablage in eigenen `transport-…`-Verzeichnissen. Webroot muss `public/` bleiben; keine statische Freigabe dieser Ablagen.
- Entwürfe gelten zwei Stunden ab Erstellung. Bei serverseitigen Eingabefehlern bleiben aktuelle Eingaben und Uploads auf derselben Seite erhalten. Beim manuellen Neuladen werden bisherige Uploads und ursprüngliche Extraktionswerte wiederhergestellt; noch nicht abgesendete Textkorrekturen besitzen keine dauerhafte Entwurfsfunktion.
- Stündlich als PHP-Dateieigentümer zunächst `php tools/cleanup-transport-order-drafts.php` prüfen, danach mit `--apply` ausführen. Pro Lauf werden höchstens 200 abgelaufene Entwurfsverzeichnisse entfernt, mit einer zusätzlichen Stunde Sicherheitsabstand. Bei Rückstau öfter ausführen. Endgültige Dokumente bleiben unberührt. Nach Prozessabstürzen können verwaiste endgültige Kopien verbleiben; vor einer Bereinigung gegen `lead_documents.storage_path` abgleichen, niemals pauschal löschen.

## Datenmodell, Zugriff und Performance

Migration `464_public_transport_orders.sql` ergänzt ausschließlich zwei Tabellen: Elternauftrag pro bestehendem `public_lead_requests`-Datensatz und geordnete Teilaufträge mit geprüften Feldern, Editorinhalt, Extraktionsstand und beiden Dokument-IDs. Eindeutige Indizes sichern einmaliges Absenden und Positionszuordnung. Fremdschlüssel binden Teilaufträge an den Elternauftrag und diesen an die bestehende Anfrage. Keine Altdaten werden umgeschrieben. In der bisherigen flachen Anfrage stehen erste Route und Gesamtzusammenfassung als Kompatibilitätsdaten; für diesen Typ sind die gruppierten Datensätze maßgeblich.

Die Mandantenzuordnung übernimmt den bestehenden öffentlichen Wenzel-Bestellweg. Es wird kein Mandant aus Browserparametern oder einer Kundenzuordnung abgeleitet. Erweiterung auf eigenständige mandantenspezifische öffentliche Bestellcodes ist nicht Bestandteil dieses Pakets. Bestehende Sysadmin-/Benutzerregeln und Geräteauthentifizierung bleiben bestehen.

Jede öffentliche Aktion prüft den aktiven, gültigen Bestellcode und Kundenstatus erneut; beim Speichern geschieht dies nochmals innerhalb der Transaktion. Schreibaktionen verlangen CSRF. Fremde Sitzungen können Entwürfe und PDFs nicht aufrufen. Interne Anzeige nutzt `LeadRequestContext` und den gleichen SQL-Zugriffsfilter; Dokumentlinks verwenden den bereits geprüften Kontext, ohne erneute Rechte-/Workspace-Abfragen je Teilauftrag. Fehlerlogs enthalten weder Dokumenttext noch Bestellcode.

PDFs werden vor der kurzen Datenbanktransaktion kopiert und per Größe/Hash geprüft. Die Transaktion umfasst Lead, Gesamtauftrag, alle Teilaufträge und Dokumentzuordnungen. Bei Fehlern bleiben die temporären Originale bestehen; endgültige Kopien werden zurückgenommen. Eindeutiger Submission-Hash verhindert Duplikate bei Wiederholung. Vorhandene Benachrichtigungen laufen nach Commit. Schemaabfragen verwenden `DatabaseSchema`; neuer Uploadzugang lädt keine ungenutzten Kundenadress-/Kontaktkataloge. Die Detailansicht lädt Teilaufträge gemeinsam; vorbereitete Inserts werden wiederverwendet.

Synthetischer lokaler MariaDB-10.11-Test mit drei kleinen Dokumentpaaren: letzter Lauf 60,3 ms für Speichern einschließlich bestehender Schema-/Serviceaufrufe, PHP-Spitzenspeicher 25 MiB. Das ist keine Produktionsmessung und keine behauptete Verbesserung gegenüber einem früheren Ablauf; diesen Formularweg gab es vorher nicht. Große PDFs, maximale Parallelität und Serverkonfiguration sind noch nicht vermessen.

## Lokale Nachweise

Isolierte Kopie: `/private/tmp/weconnect-transport-orders-20261022/work`. Testdatenbank ausschließlich lokaler Unix-Socket, Netzwerk und Events deaktiviert. Keine produktiven Datensätze, Uploads oder Nachrichten verwendet.

- `tests/transport_order_validation_test.php`: beschriftete Textauslesung, unbekannte Layouts, Datum, Dateityp/-größe, Pfade/Sitzungen, Editorbereinigung, Feldlängen, Uploadbudget, Ablaufbereinigung.
- `tests/transport_order_mariadb_test.php`: Migration zweimal, drei Teilaufträge/sechs Originale, Fehler am zweiten Teilauftrag mit vollständigem Rollback, Wiederholung, Codeentzug/Kundenbindung und erneutes Laden.
- `tests/transport_order_browser_test.cjs`: tatsächliche Controller, Flag aus, ungültiger Code, URL ohne Code nach Einstieg, CSRF, fremde Sitzung, PDF-Download, Ersetzen/Entfernen, reale Ländersuche, Editorinhalt, Auf-/Zuklappen, Pflichtfeldmarkierung/Fokus, Speichern und gruppierte interne Anzeige.
- `tests/transport_order_mail_test.php`: alle Teilaufträge und maskierte Dokumenttexte in der Zusammenfassung; kein Versand.
- Vorhandene Tests für öffentliches Formular, Fahrerfotos, Pflichtfeldrückmeldung, Mailzustellung, Zugriffssitzung, Kundencodes und geschützte Dokumentstruktur bestanden. `tenant_customer_leads_mariadb_test.php` inklusive aktuellem Sysadmin, Kontosperre, Rollenentzug, fremdem Mandanten und Dokumentbezug bestanden.
- `customer_order_access_test.php` scheitert bereits im unveränderten Projektstand an der alten Strukturannahme „Eigener Bearbeitungsbereich für Anfrage- und Bestellzugang fehlt.“ Der unveränderte Fehler wird nicht als erfolgreiche Prüfung ausgewiesen.
- Gemeinsame Muster: vorhandener öffentlicher Kopf, `wc-form-grid`, `wc-accordion`, `country-select.js`, Editor.js/Variablen. Gesamte neue Formularfläche und interne Detailausgabe bei 1440 und 390 px visuell geprüft, inklusive langen Namen und Fehlern. Bestehendes öffentliches Formular liefert beim lokalen Rendervergleich identisches HTML. Neue Assets verwenden Inhaltshashes. Screenshots liegen ausschließlich in `tmp/transport-order-qa` der isolierten Kopie und enthalten synthetische Daten.

## Ergänzungsupload: Zugang ohne feste Adressen

Bei der lesenden Zielprüfung hatte der geöffnete Kunde noch keinen Bestellcode. Die ursprüngliche Codeanlage verlangte feste Adressen und deckte den neuen Ablauf deshalb nicht vollständig ab. Die Ergänzung verwendet in der vorhandenen Zugangstabelle den Typ `document_order` (bestehendes VARCHAR-Feld). **Keine weitere Migration erforderlich; Migration 464 und `TRANSPORT_DOCUMENT_ORDERS_ENABLED=1` bleiben bestehen. Die lokale `.env` nicht über die Serverkonfiguration kopieren.**

Die folgenden 13 Dateien sind an ihren normalen Projektpfaden bereitgestellt und gemeinsam hochzuladen:

- `app/Services/CustomerFormService.php`
- `app/Services/CustomerAccessService.php`
- `app/Views/customers/form.php`
- `app/Http/routes.php`
- `app/Services/TransportOrderAccess.php`
- `app/Services/TransportOrderDraft.php`
- `app/Services/TransportOrderSubmission.php`
- `app/Http/Controller/TransportOrderController.php`
- `app/Services/TransportOrderAccessManagement.php`
- `app/Http/Controller/TransportOrderAccessController.php`
- `app/Views/customers/document-order-access.php`
- `public/assets/admin/customer-form-tabs.js`
- `app/Http/Controller/CustomerController.php`

Danach: **Kunden → Kunde bearbeiten → Zugänge → Dokumentbestellung → Dokument-Bestellcode generieren**. Einzelheiten zur Reiterergänzung: [Kundenzugänge: Reiter](kundenzugaenge-reiter.md). Anschließend „Direkter Link“ kopieren und dem Kunden bereitstellen. Es wurde hier kein produktiver Code erzeugt und keine Nachricht verschickt.

Zugangsänderungen verlangen Anmeldung/Geräteprüfung, `customers.edit`, CSRF und nochmals aktuelle Konto-/Rollenrechte innerhalb der Transaktion. Die gemeinsame `SysadminAccess`-Prüfung erlaubt aktive globale Sysadmins ohne Einzelgrant; gewählte Rollenansichten bleiben wirksam. Kundensperre, Flag und technische Mandantenfreigabe bleiben verbindlich. Der bestehende öffentliche Wenzel-Weg wird nicht auf ungeklärte Mandantenpfade erweitert. Neue Dokumentcodes funktionieren ausschließlich am Dokumentformular. Optimistische Versionsprüfung verhindert Änderungen aus veralteten Seiten; wiederholtes Anlegen erneuert/aktiviert keinen bestehenden Code. Audit und Codeänderung werden gemeinsam bestätigt oder zurückgerollt; keine Zugangsdaten im fachlichen Audit.

Lokale Nachweise der Ergänzung: `transport_order_access_test.php` gegen isolierte MariaDB prüft Anlage ohne Adressen, Neuladen, Wiederholung, Erneuern/Widerruf, alte Codes, Typtrennung, Sysadmin/Editor/Leser, Rollenansicht, Rollenentzug, gesperrte Konten/Kunden und Audit-Rollback. Synthetische Anlage 25,8 ms; keine Produktionsmessung oder behauptete Performanceverbesserung. Abrufe sind über Kunden-/Typindex beziehungsweise Hashindex auf einen Zugang begrenzt; keine Katalogabfragen und kein Schemaumbau im neuen Schreibweg.

`transport_order_customer_link_browser_test.cjs` prüft komplette Kundenansicht mit fehlendem, aktivem und deaktiviertem Dokumentcode, Flag aus/an, erhaltenen bisherigen Codes und Links, Abbruch der Erneuerung sowie Feldfluchten bei 1440/390 px. Gemeinsame Muster: vorhandener Bereich „Zugänge“, `wc-form-grid` und `wc-stack`; Rücksprung weiterhin über `page_back_action()` im gemeinsamen Kopf. Vollständige Desktop-/Mobilansichten und Ausschnitte visuell geprüft; keine neuen Assets nötig. `transport_order_browser_test.cjs` verwendet nun den neuen Codetyp und besteht einschließlich drei Teilaufträgen/sechs PDFs, CSRF, Sitzungsgrenzen, Korrektur, Speichern und interner Anzeige. Alter Codetyp weiter durch MariaDB-Test abgedeckt. Parser-, Mailzusammenfassungs-, Kundencode-, Zugriffssitzungs- und öffentliche Renderregressionen sowie PHP-Syntax der elf Dateien bestehen. Die zuvor dokumentierte vorbestehende Strukturtestabweichung bleibt unverändert.

## Noch offen und Rückweg

- **Ergänzungsupload offen:** Der Nutzer führt ihn aus. Erst danach können die neue Codeverwaltung und die endgültige Darstellung im Zielsystem geprüft werden. Die Browserprüfung des alten Zielstands bestätigt die erreichbare aktive Route, noch keinen vollständigen Auftrag und keine Mailzustellung.
- **Unabhängiger Datei-/Serververgleich offen:** SFTP-Anmeldung weiterhin abgewiesen. Übergabe beruht auf bestätigtem Upload und vor Übernahme unveränderten lokalen Ausgangshashes. Die endgültigen Dateihashes sind im Paketmanifest dokumentiert, parallele Änderungen wurden erhalten.
- **Betriebliche Abnahme offen:** Poppler, private Ablage, PHP-Limits und Bereinigungsjob wie oben prüfen. Produktive Schreib-/Versandtests benötigen einen konkret autorisierten synthetischen Fall und festgelegte Empfänger. Keine produktiven Aufträge als Testdatensätze ändern.
- **Rückweg:** Neuen Eingang mit `TRANSPORT_DOCUMENT_ORDERS_ENABLED=0` deaktivieren; vorhandene Tabellen, Dokumente und neue Zugangstypprüfung behalten. Bereits erfasste Aufträge bleiben in der neuen Detailanzeige lesbar. Kein pauschales Datenbankrestore; ältere Dateien ohne Typtrennung nicht über bestehende Dokumentcodes zurückkopieren.
- Der frühere Vorbereitungspatch ist nur ein historisches Artefakt und enthält diese Ergänzung nicht. Nicht zusätzlich anwenden.

## Sicherheits- und Betriebseinordnung

Berücksichtigt sind Zugriffsschutz, Mandantengrenzen, Eingabe-/Uploadprüfung, private Speicherung, begrenzte Verarbeitung, atomare Zuordnung, Wiederholbarkeit und bestehende Protokollierung. Bestehende Backupregeln müssen die beiden Tabellen und beide privaten Dokumentablagen einschließen; Restore und Dateiverweise vor Aktivierung gemeinsam prüfen. Betrieb verantwortet Poppler-Updates, Ablage-/Speicherüberwachung und Bereinigungsjob. Bei einem Vorfall neuen Eingang deaktivieren, Protokolle sichern, Sicherheitsverantwortliche einbeziehen und die Meldebewertung nach Abschnitt „NIS2 in Entwicklung und Betrieb“ in `07-sicherheit-und-notfall.md` durchführen.

Offizielle Grundlagen, am 22.10.2026 geprüft: [NIS2-Richtlinie, Artikel 20/21/23](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de), [österreichisches NISG 2026, insbesondere §§ 24–35 und 51](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065). Laut [Bundesamt für Cybersicherheit](https://www.bundesamt-cybersicherheit.gv.at/faq/gesetzgebung.html) gilt das NISG 2026 vollständig seit 1.10.2026; es besteht keine allgemeine weitere Umsetzungsfrist. Die konkrete Einordnung des Unternehmens nach Tätigkeit, Größe und gegebenenfalls Einstufung ist hier nicht belegt und bleibt bei den organisatorisch Verantwortlichen. Das Paket behauptet keine NIS2-Konformität und führt keine zusätzlichen rechtlich begründeten Fachsperren ein. Neue externe Runtime-Dienste oder URLs wurden nicht eingeführt.

## Fehlerbehebung: fehlende Adressübernahme (22.10.2026)

Produktiv fehlt Poppler; zusätzlich PHP-Dateivorprüfung unter Plesk und erneutes Auslesen gespeicherter PDFs korrigiert. Drei Dateien bereitgestellt, Installation und produktive Abnahme offen. [Serverinstallation, Uploadumfang und Prüfungen](transportauftrag-pdf-auslesung.md).
