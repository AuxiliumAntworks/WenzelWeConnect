# Kundenansicht: nicht betriebsbereiter Dokumentbereich

Stand: 22.10.2026. Lokal geprüft und im normalen Projektordner bereitgestellt; Nutzerupload und produktive Abnahme offen.

## Befund und Umfang

Die Kundenansicht `/system/customers/show?id=22` meldete HTTP 500. Nutzerreferenz: `ERR-20261022-085708-e429fb83`; beim eigenen lesenden Aufruf `ERR-20261022-085728-a214c5b4`.

Im produktiven Mail-Protokoll, Bericht 1701, steht für denselben Aufrufpfad die Ausnahme „Mandanten-Dokumentbetrieb nicht freigegeben.“ aus `TenantCustomerDocumentReadiness::requireReady()`, aufgerufen von `CustomerDetailSections::documents()` und `CustomerShowService::pageData()`. Der Bericht betrifft ursprünglich Kunde 147 (`ERR-20261022-083647-8a9cbd10`, letzte darin sichtbare Referenz `ERR-20261022-085255-7b36b86d`). Die konkrete Nutzerreferenz wurde nicht separat im Rohprotokoll zugeordnet. Der dokumentierte Fehlerpfad wurde lokal reproduziert und abgesichert.

Die Dokumentsektion fängt ausschließlich den Betriebsbereitschaftsfehler 503 ab. Die übrige Kundenansicht kann weiter gerendert werden. Der gesperrte Bereich zeigt einen Hinweis im bestehenden Warnungsmuster; Dokumentdaten, Erstellen und Upload bleiben gesperrt. Kein Rückfall auf mandantenübergreifende Altzugriffe, keine Änderung an Freigaben oder Berechtigungen. Andere Fehler werden weitergegeben. Der Hinweis wird HTML-escaped ausgegeben, die technische Ursache im Serverfehlerprotokoll festgehalten.

## Upload

Diese zwei Dateien aus dem normalen Projektordner unter ihren bestehenden Pfaden hochladen:

- `app/Services/CustomerDetailSections.php`
- `app/Views/customers/show.php`

Keine Migration, kein neuer Konfigurationsschlüssel und keine Änderung an `TRANSPORT_DOCUMENT_ORDERS_ENABLED`. Keine CSS-/JavaScript-Änderung. Der Dokumentbetrieb wird durch diesen Fehlerfix nicht aktiviert. Seine Freigabe/Workspace-Konfiguration und gegebenenfalls Schema-Vollständigkeit sind gesondert zu prüfen, bevor Dokumentfunktionen freigegeben werden. Die neue öffentliche Dokumentbestellung ist davon fachlich getrennt.

Vor Überschreiben die beiden Serverdateien sichern. Der Rückweg betrifft ausschließlich diese Dateien, keine Datenbankwiederherstellung; dabei würde der ursprüngliche Abbruch bei fehlender Dokumentfreigabe wieder auftreten. Parallele lokale Änderungen vor Bereitstellung anhand der Ausgangshashes ausgeschlossen; die vorhandene Kunden-View wurde einschließlich ihrer sonstigen Änderungen erhalten. Ein unabhängiger Serverdateivergleich blieb wegen des bereits abgewiesenen SFTP-Zugangs offen.

## Prüfungen

- PHP-Syntax beider endgültiger Laufzeitdateien bestanden.
- `php tests/customer_document_unavailable_section_test.php`: Workspace ausgeschaltet, Dokumentfreigabe ausgeschaltet und unvollständiges Schema; ausgewählter Mandantenpfad bleibt geschlossen, jeweils keine Dokument-/Adresskartendatenabfrage und keine Schreibaktion. Nach Wiederherstellung der Bereitschaft wird sofort wieder der reguläre Berechtigungspfad aufgerufen; dessen 403 wird nicht abgefangen. Isolierte SQLite-Datenbank, keine Produktionsschreibzugriffe.
- `php tests/customer_document_unavailable_view_test.php`: passender Hinweis, HTML-Escaping und fehlende Schreibformulare. Zusätzlich beide bisherigen Zustände (bereit sowie Legacy-Migrationshinweis) gegen die gesicherte View gerendert: HTML unverändert.
- `php tests/customer_detail_header_test.php`: bestehender Rücksprung im gemeinsamen Seitenkopf mit/ohne Firmenlogo erhalten.
- Echte Dokumentsektion mit globalem UIkit-/Admin-/Designsystem-CSS lokal bei 1440 und 390 Pixeln gerendert, Screenshots visuell geprüft: Hinweis lesbar, kein horizontaler Überlauf. Keine neue Layoutkomponente. Gesamte produktive Kundenansicht einschließlich Kopf und anderen Reitern noch nicht nach Upload geprüft.
- Performance: unveränderter Bereitschaftstest; im gesperrten Zustand keine zusätzlichen Datenabfragen, keine Dokument-/Adresskarten-Reads (Testzähler 0), keine externen Aufrufe. Kein allgemeiner Laufzeitgewinn behauptet.

Test-/Screenshotartefakte lokal: `/private/tmp/weconnect-customer-show-error-20261022/`. Die beiden neuen Regressionstests liegen im normalen Projektordner; sie müssen nicht auf den Produktivserver hochgeladen werden.

## Sicherheit und offene Abnahme

Im betroffenen Umfang Verfügbarkeit der Kundenansicht verbessert, bestehende Mandantentrennung und technische Freigaben erhalten, Fehler protokolliert, keine Secrets ergänzt. Bestehende NIS2-Einordnung aus `_manual/07-sicherheit-und-notfall.md` gilt weiter; dieser begrenzte Fehlerfix ist keine Konformitätsprüfung.

Nach Nutzerupload die Kundenansicht 22 normal neu laden: übrige Reiter erreichbar, Dokumentbereich mit Hinweis, keine Freigabe gesperrter Dokumentfunktionen. Anschließend die beauftragten Zugangsreiter unter Kundenbearbeitung prüfen. Bis dahin Status „bereitgestellt“, nicht „produktiv abgenommen“.
