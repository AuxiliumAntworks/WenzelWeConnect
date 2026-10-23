# Dokumentbestellungen: Empfänger und Zeitfensterbuchung

**Fortsetzung vom 22.10.2026:** Die Bedienung für Empfänger und Link-Auswahl wurde anschließend auf kundenspezifische [Formulareinstellungen](dokumentbestellungen-kunden-formulareinstellungen.md) verlegt. Die folgende Beschreibung dokumentiert den Stand des ursprünglichen Pakets.

Stand: 22.10.2026. Lokal umgesetzt und isoliert geprüft; zum Nutzerupload im normalen Projektordner bereitgestellt. Kein Online-Schreiben, keine produktive Migration oder Aktivierung, keine echten Testnachrichten. Produktive Fach-/Layoutabnahme offen.

## Bedienung

- **Einstellungen → Mailvorlagen → Externes Formular:** „Empfänger-Adressen für Dokumentbestellungen“, mehrere E-Mail-Adressen mit Komma trennen. Maximal 50. Leer verwendet weiterhin die Empfängeradresse für Bestellungen samt bisheriger Ersatzkette. Anfragen und bisherige Bestellungen behalten ihre Empfängerregeln. Die neue Adresse ist mandanteneigen und wird nicht aus einem gemeinsamen Grundwert geerbt. Bereits geöffnete ältere Formulare ohne das Feld löschen keine gespeicherte Empfängerliste.
- **Kunden bearbeiten → Logistik:** bis zu 20 benannte Zeitfensterbuchungslinks hinzufügen, bearbeiten und entfernen; Bezeichnung und HTTP-/HTTPS-Adresse stehen auf Desktop nebeneinander, mobil untereinander. Die Links gehören zu den bestehenden gemeinsamen Logistikstammdaten des jeweiligen Kunden. Speichern über die vorhandene Kundenaktion; keine neue Berechtigung und keine neue Route.
- **Öffentliches Dokumentbestellformular „Transportauftrag mit Dokumenten“:** einmal für den gesamten Transportauftrag einen hinterlegten Link auswählen oder „Keinen Buchungslink mitgeben“. Ohne hinterlegte Links erscheint keine Auswahl. Keine neue Pflichtangabe. Der gewählte Stand wird im Auftrag gespeichert, in der Auftragsansicht verlinkt und in interner Benachrichtigung und Kundenbestätigung als beschrifteter Button ausgegeben. Spätere Änderungen der Kundenlinks ändern historische Aufträge nicht. Im gespeicherten Klartext des Auftrags bleiben Bezeichnung und URL lesbar.

Auswahl und Übernahme buchen selbst kein Zeitfenster beim externen Anbieter. Es werden keine Links serverseitig geöffnet oder Daten an Buchungsportale übertragen.

## Verarbeitung und Schutz

`CustomerController` behält Anmeldung, `customers.edit`, CSRF und signierten Mandanten-/Zahlungsbezug. `CustomerFormService` validiert den begrenzten Katalog, erhält ältere Formulare und prüft beim Schreiben die aktuelle Benutzerberechtigung innerhalb der vorhandenen Transaktion. Globale aktive Sysadmins benötigen weiterhin keine Einzelmitgliedschaft; gesperrte Benutzer und entzogene Rechte werden zurückgewiesen. Validierungsfehler erhalten Eingaben und führen zum betroffenen Logistikfeld.

`TransportOrderController` lädt nur die Links des durch den gültigen Bestellcode gebundenen Kunden. `TransportOrderService` akzeptiert ausschließlich Kennungen aus dessen Katalog; der Client liefert keine frei wählbare URL. `TransportOrderSubmission` prüft die Auswahl nochmals nach der bestehenden Sperr-/Zugangsprüfung in der Transaktion. Der Snapshot wird im selben INSERT wie der Auftrag gespeichert. Dokumentpaare, Prüfbestätigung, Kundenzuordnung, Widerruf, Wiederholschutz und atomarer Rollback bleiben bestehen. Ein zwischenzeitlich entfernter Link wird als Feldfehler gemeldet, ohne Uploads oder Eingaben zu verwerfen.

Nur gültige HTTP-/HTTPS-Adressen ohne eingebettete Zugangsdaten, Steuerzeichen oder Backslashes; maximal 2048 Bytes je URL und 120 Zeichen je Bezeichnung. Ausgabe escaped; neue Fenster mit `noopener noreferrer`. E-Mail-Listen werden vollständig validiert, einschließlich CR/LF/NUL-Abweisung; kein stilles Weglassen ungültiger Empfänger. Bestehende Absender-, Reply-To-, Archiv-, Benachrichtigungspräferenz- und Versandprüfungen bleiben erhalten. Mandantenkonflikte und Auditfehler beim Speichern der Mailvorlagen rollen weiterhin zurück.

Keine neue Abhängigkeit, kein Secret, keine externe Integration, keine Änderung in `public/index.php` oder den Übergangs-RouteHandlers. Schemaabfragen ausschließlich über `DatabaseSchema`.

## Prüfungen

Isolierte Kopie: `/private/tmp/weconnect-document-recipients-20261022`. MariaDB 10.11 ausschließlich mit synthetischen Daten, Unix-Socket, Netzwerk und Event-Scheduler aus. Mailtransport in Integrationstests ersetzt; keine echten Nachrichten.

Erfolgreich:

- `tests/document_order_recipient_test.php`: Listenvalidierung, Normalisierung, neue Routingregel, unveränderte Anfrage-/Bestellregel, leere Ersatzkette, ältere Formulare und tatsächlicher Benachrichtigungsaufruf mit unveränderter Kundenbestätigung/Reply-To (Transport ersetzt).
- `tests/tenant_mail_templates_mariadb_test.php`: Speicherung/Leeren, Mandantentrennung, fehlende Grundwertvererbung, alte Formulare, Versionskonflikte, aktive Sysadmins, normale Berechtigung, gesperrte Konten, Rollenentzug und atomarer Audit-Rollback.
- `tests/customer_time_slot_booking_test.php`: tatsächlicher Kundenservice, Anlage/Bearbeitung, Speichern/GET/Entfernen, alte Formulare, ungültige und übergroße Kataloge, Eingabeerhalt auch bei Fehlern anderer Felder, Schemafehler, normale Bearbeiter, globaler Sysadmin, Rechteentzug und gesperrtes Konto. Baut auf der vorhandenen SQLite-Kundenformularfixture auf; deren begrenzte Fremdtabellen erzeugen bekannte Warnungen zu Hierarchieindex, Shipping.net und Angebotsdatum, die Assertions bestehen.
- `tests/transport_order_booking_mariadb_test.php`: Migration zweimal, Auswahl fremder/arbiträrer Links abgewiesen, erneute Prüfung in der Transaktion, unveränderlicher Snapshot, escaped Auftragsdetail/Klartext, drei Teilaufträge und sechs Original-PDFs, vollständiger Rollback bei Teilfehler, Wiederholschutz und erneutes Laden.
- Bestehende `transport_order_mariadb_test.php` ohne neuen Link/ohne Migration 465, `transport_order_access_test.php`, `transport_order_validation_test.php`, `transport_order_mail_test.php`, `mail_template_tabs_view_test.php`, `customer_form_sections_test.php`; zusätzlich `time_slot_booking_mail_test.php` für den gemeinsamen Mail-Button.
- Syntax für alle 32 PHP-/JavaScript-Dateien des Pakets. Strikte Designprüfung der neuen Webfragmente sowie betroffenen öffentlichen Ansicht und Assets erfolgreich. Der Mail-Button übernimmt absichtlich den bestehenden Inline-Mailstil.
- Browser: vollständige lokale Logistikfläche auf 1440 × 1000 und 390 × 844, fluchtende Feldpaare (44 px), leere/befüllte und lange Inhalte, Hinzufügen/Entfernen, Tabwechsel, Fehlerfarbe, Fokus auf erstes Fehlerfeld, Fehlerkorrektur und serverseitiger Fehler nach Seitenladung. Kein horizontaler Überlauf. Gemeinsames `wc-form-grid`/`wc-field`, bestehende UIkit-Aktionen. Kunden-Rücksprung bleibt einmal im gemeinsamen Kopf; Einstellungskopf bleibt unverändert (dessen gemeinsame Navigation liefert den Rücksprung im Zielsystem).
- Browser: Dokumentbestellung mit synthetischem PDF-Paar, Auswahlwechsel, Absenden und tatsächlich gespeicherter Link in der Auftragsansicht auf Desktop/Mobil. Zweiter Auftrag mit zwischenzeitlich entferntem Link: Inline-Fehler, Fokus und vollständiger Eingabe-/Dokumenterhalt; Auswahl entfernt und erfolgreich ohne Link abgesendet. Inhaltsversionierte JavaScript-URLs nach normalem Neuladen geprüft.
- Browser: Empfängerfeld auf Desktop/Mobil, mehrere Adressen, ungültige Adresse, korrektes erstes Fehlerfeld bei mehreren Fehlern, Taböffnung und Fehlerbereinigung. Im Grundwert deaktiviert.

Bekannte unabhängige Prüfgrenze: `tests/public_request_recipient_settings_test.php` scheitert bereits im unveränderten Projekt an seiner PDO-Testattrappe (`RecipientStatement::fetch`, uninitialisiertes PDO). Nicht als bestandene Prüfung gewertet. Der unveränderte Angebotsteil von `customer_offer_delivery_preference_test.php` scheiterte in der isolierten Kopie an einer fehlenden Fixture-Funktion; für den Auftrag wurden die tatsächlichen Kundenabläufe durch den eigenen oben genannten Integrationstest geprüft.

## Performance

Kundenkatalog: ein gezieltes Lesen genau einer Spalte über den Kunden-Primärschlüssel, maximal 20 Einträge; beim Absenden mit Auswahl einmal vor Validierung und erneut unter der vorhandenen Kundensperre. Keine Abfrage je Link oder Teilauftrag. Ohne Auswahl kein zusätzlicher Katalogzugriff im Submit. Snapshot wird ohne separates UPDATE im Auftrags-INSERT gespeichert. Schemaergebnisse werden auf der gemeinsamen Verbindung requestlokal wiederverwendet. E-Mail-Adressen maximal 50, keine zusätzlichen externen Aufrufe.

Isolierte Stichprobe derselben Testfixture mit drei Teilaufträgen/sechs PDFs: ohne Auswahl 99,6 ms, mit Auswahl im endgültigen Stand 78,7 ms; beide 25 MiB PHP-Spitzenspeicher. Einzelmessungen mit Cache-/Messrauschen, keine Aussage über eine Beschleunigung oder Produktivlast. Keine produktiven Lasttests oder großen Tabellenmigrationen durchgeführt. Migration verwendet `ALGORITHM=INSTANT` und fünf Sekunden Metadaten-Lock-Wartezeit.

## Upload und Migration

Exakte Dateiliste und SHA-256: [dokumentbestellungen-einstellungen-upload.json](dokumentbestellungen-einstellungen-upload.json). **21 Laufzeitdateien und eine Migration**; Tests und Dokumentation separat ausgewiesen. Nur diesen Umfang übertragen, keinen vollständigen Projektupload mit parallelen Änderungen.

1. Betroffene Serverdateien und Datenbank nach bestehendem Backupverfahren sichern. Aktuellen Serverstand mit dem Paket vergleichen; parallele Änderungen erhalten. Der lesende SFTP-Vergleich war mit den vorhandenen Zugangsdaten nicht möglich (Anmeldung abgewiesen). Die produktiven Kunden-/Mail-Einstellungsansichten wurden lesend aufgenommen, dies ersetzt keinen Datei-/Schemaabgleich.
2. Voraussetzungen des bestehenden Dokumentbestellwegs einschließlich Migration 464 erhalten. Neue Migration `_database/migrations/465_customer_time_slot_booking_links.sql` über das bestehende Migrationsverfahren ausführen. Sie ergänzt nullable `customers.time_slot_booking_links_json` und `public_transport_orders.booking_link_json`, ohne Bestandsdaten neu zu berechnen. Wiederholbar; bei Locktimeout Ursache/Last prüfen und erneut ausführen. Die Sitzung nach Migrationsfehler schließen, damit die temporäre Lockwartezeit nicht weiterverwendet wird.
3. Alle 21 Laufzeitdateien gemeinsam übertragen. Die Empfängereinstellung benötigt keine eigene Schemaänderung. Es werden keine `.env`-Werte oder Betriebsflags geändert; der bestehende Aktivierungsstatus der Dokumentbestellung bleibt erhalten.
4. Empfänger im gewünschten Mandanten eintragen; benannte Kundenlinks unter Logistik speichern. Nach normalem Neuladen Kundenformular, Mailvorlagen und öffentliches Formular auf Desktop/Mobil sowie gespeicherte Auswahl prüfen. Echte Versandprüfung nur mit konkret freigegebenem Testfall und Empfängern.

Kompatibilität: Alte offene Kunden-/Mailformulare ohne neue Felder erhalten vorhandene Werte; alte öffentliche Formulare ohne Auswahl funktionieren weiter. Fehlt Migration 465, sind die Kundenfelder deaktiviert; ohne Buchungslink bleibt der vorhandene Bestellweg nutzbar. Die neue Auswahl wird nur mit vollständig vorhandenem Speicherschema akzeptiert.

Rückweg: Vorher gesicherte betroffene Laufzeitdateien gemeinsam zurücknehmen; additive Spalten und neue Auftragssnapshots erhalten. Kein pauschales Zurückspielen der Datenbank und kein Löschen neu entstandener Aufträge. Betreiber prüfen bei einem Rückweg die dann sichtbaren Informationen; ältere Darstellung zeigt den neuen Snapshot nicht an.

## Sicherheit und NIS2 / offene Abnahme

Berücksichtigt: sichere Eingabe/Ausgabe, aktueller Zugriffsschutz, bestehende Mandantentrennung, begrenzte Last, keine serverseitigen URL-Aufrufe, unveränderte Secrets, Audit-/Transaktionspfade und datenerhaltender Rückweg. Grundlage: [Richtlinie (EU) 2022/2555, Art. 20/21/23](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de) und [österreichisches NISG 2026, insbesondere §§ 24 und 51](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065). Die RIS-Fassung wurde im Arbeitslauf gelesen; EUR-Lex war durch eine JavaScript-Prüfung nicht textuell zugänglich. § 51 regelt den zeitversetzten Beginn; konkrete Betreiberbetroffenheit, Meldepflichten und organisatorische Umsetzung bleiben betrieblich zu klären. Keine NIS2-Konformitätsbehauptung. Zuständigkeiten und Vorfall-/Meldeabläufe bleiben im [Betriebshandbuch](07-sicherheit-und-notfall.md#nis2-in-entwicklung-und-betrieb) verankert; dieser Auftrag verändert sie nicht.

Offen bis Abschluss im Zielsystem: Serverdatei-/Schemaabgleich, Nutzerupload, Migration 465, produktive Darstellung/Bedienung und gegebenenfalls ausdrücklich autorisierter Versandtest. Lokale Prüfung und Bereitstellung sind keine produktive Abnahme.
