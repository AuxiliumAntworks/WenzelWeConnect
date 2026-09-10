# Deployment, Migrationen und Tests

## Grundregel

Deployment besteht aus Code, Composer-Abhängigkeiten, Datenbankmigrationen, beschreibbaren Dateien und Konfiguration. Nur Dateien zu kopieren ist kein vollständiges Update.

## Empfohlener Ablauf

1. Releaseumfang und dieses Handbuch prüfen.
2. Erfolgreiches Backup erstellen und Wiederherstellungsweg kennen.
3. Wartungsfenster festlegen, wenn DDL oder große Datenmigrationen anstehen.
4. Code atomar oder über ein versioniertes Releaseverzeichnis deployen; `.env`, `.backup.env`, `storage/`, Importarchive und `rclone.conf` erhalten.
5. Composer anhand des Lockfiles installieren:

   ```bash
   composer install --no-dev --prefer-dist --optimize-autoloader
   ```

6. Migrationstatus und Dry Run:

   ```bash
   php tools/migrate.php status
   php tools/migrate.php migrate --dry-run
   php tools/migrate.php migrate
   php tools/migrate.php status --check
   ```

7. Syntax-/Regressionstests ausführen.
8. PHP-FPM/OPcache kontrolliert neu laden, wenn das Hosting alte Dateien cached.
9. Smoke-Tests durchführen.
10. Cronjobs, Mail, Microsoft-Verbindungen, öffentliche Links und Backupbericht beobachten.
11. Nach Migration `276_newsletter_system.sql` den minütlichen Newsletter-Queue-Cron einrichten und Stundenlimit unter `/admin/settings/newsletters` prüfen.
12. Nach Migration `277_newsletter_image_library.sql` einen Bild-Upload und den externen Abruf über `/newsletter/image?token=...` prüfen; `storage/newsletters/images/` muss für PHP beschreibbar sein.
13. Migration `278_newsletter_signature_block.sql` ausführen und anschließend die drei Absenderarten sowie den festen Signaturbaustein mit einer Testmail prüfen.
14. Migration `279_newsletter_scheduled_delivery.sql` ausführen. Danach eine Kampagne mit zukünftigem Termin einreihen und prüfen, dass der minütliche Queue-Cron sie erst ab diesem Zeitpunkt verarbeitet.
15. Migration `280_offer_company_signatures.sql` ausführen. Anschließend unter `/admin/settings/company-contact/` je anbietendem Unternehmen die Signaturdaten pflegen und eine Angebotsmail mit Firmenlogo, Website und Anschrift prüfen.
16. Migration `281_offer_company_legal_contact_data.sql` ausführen. Danach je Unternehmen allgemeine Telefonnummer, UID, Firmenbuchdaten, rechtliche Angaben und Zertifizierungen erfassen und die zugehörigen `{company.*}`-Variablen in einer Testmail prüfen.
17. Migration `282_newsletter_excel_custom_fields.sql` ausführen. Danach bestehende Excel-Empfängerlisten neu importieren und je eine Variable aus einer seltenen Quellspalte in Betreff, Textblock, Link, Vorschau, Testmail und Queue-Versand prüfen.
18. Migration `283_newsletter_excel_list_management.sql` ausführen. Danach eine Excel-Liste umbenennen, mit einer neuen Datei ersetzen und eine unbenutzte Testliste löschen. Eine von einer Kampagne verwendete Testliste muss beim Entfernen lediglich aus Übersicht und Neuauswahl verschwinden; Kampagne, Empfänger, Zustellungen und Personalisierungswerte müssen unverändert bleiben.
19. Migration `284_newsletter_queue_cancellation.sql` ausführen. Danach eine zukünftig geplante Kampagne abbrechen und prüfen, dass Kampagne und offene Zustellungen als „Abgebrochen“ erscheinen und der Queue-Cron sie nicht mehr verarbeitet. Zusätzlich einen Abbruch während eines Testlaufs prüfen; bereits versendete Zustellungen müssen protokolliert bleiben.
20. Migration `285_newsletter_queue_status_mail.sql` ausführen. Unter `/admin/settings/newsletters` den Empfänger `weconnect@wenzel-logistics.com` prüfen. Anschließend je eine abgeschlossene und abgebrochene Testkampagne kontrollieren: Es darf je Kampagne genau eine Statusmail eintreffen; bei einem simulierten Mailfehler muss der nächste Cron-Lauf erneut versuchen.
21. Migration `301_system_mail_footer_website.sql` ausführen. Danach unter `/admin/settings/mail` die Fußzeile prüfen; ein unveränderter historischer WeConnect-Hinweis wird zu `wenzel-logistics.com`, individuell gepflegte Inhalte bleiben bestehen.
22. Für WeMail `wemail.wenzel-logistics.com` im DNS und TLS-Zertifikat ergänzen und auf dasselbe `public/`-Verzeichnis wie WeConnect zeigen lassen. Im neuen VHost nur die Root-Anfrage `/` auf `/mail` umleiten; Anwendungs-, Asset- und OAuth-Pfade müssen unverändert erreichbar bleiben. Anschließend Login, Session-Cookie, Microsoft-Redirect-URI, persönliche sowie Shared Mailboxes und den Rücksprung zu WeConnect prüfen. Bis zur Freischaltung des Hosts ist WeMail unter `https://weconnect.wenzel-logistics.com/mail` nutzbar.
23. Migration `306_customer_form_price_lists_and_load_items.sql` ausführen. Danach bei einem Kunden aus einem Angebot eine Preislistenversion erzeugen, prüfen und aktivieren. Einen Anfrage- sowie Bestellzugang mit „Leistungen aus Preisliste“ testen und kontrollieren, dass gewählte Leistungen und mehrere Ladungspositionen im erzeugten Lead als Snapshot erscheinen. Bestehende Zugänge müssen weiterhin standardmäßig Zeitfenster verwenden.
24. Migration `307_load_equipment_categories.sql` ausführen. Danach unter `/admin/settings/package-sizes` mindestens ein Lademittel mehreren Kategorien zuordnen und im Seefracht-Baustein prüfen, dass ausschließlich aktive Einträge der Kategorie „Seefracht“ angeboten werden. Ein bestehendes Angebot mit einem inzwischen deaktivierten Lademittel muss seine gespeicherte Bezeichnung weiterhin anzeigen.

## Außendienst-Zuordnungen (07.09.2026)

`310_sales_assignment_requests.sql` weiterhin über den regulären Migrationslauf ausführen, sofern noch nicht angewendet. Die Anforderungstabelle wird weiter benötigt. Die darin historisch registrierte Rollenberechtigung `sales.assignments.edit` wird für Zuordnungsrechte nicht mehr ausgewertet; bestehende Migrationsdateien bleiben unverändert. Für die Korrektur auf explizite Benutzer ist keine weitere SQL-Migration nötig. Neue Services, Views, Routentabelle, Navigation und den verkleinerten Benutzer-Handler gemeinsam ausliefern.

Als Superadmin/Sysadmin unter **Benutzerverwaltung → Benutzer bearbeiten → Außendienst-Zuordnungen** die gewünschten aktiven Benutzer berechtigen. Bei einem davon zusätzlich **Änderungsanforderungen an diesen Benutzer senden** aktivieren. Die bisherige Superadmin-Auswahl wird nicht automatisch übernommen. Der neue Einstellwert `sales_assignment_access` enthält Benutzerliste und Empfänger gemeinsam. Systemmailversand muss eingerichtet sein. Ohne gültigen Empfänger bleiben Anforderungen mit Versandfehler zur Bearbeitung sichtbar.

Prüfen: Ein nicht ausdrücklich ausgewählter Superadmin/Sysadmin kann konfigurieren, aber keine Zuordnung ändern oder Anforderung entscheiden. Ein ausgewählter normaler Benutzer kann zuordnen/entscheiden, aber keine Konfiguration ändern. Normale Benutzerverwalter dürfen auch per manipuliertem POST keine Rechte vergeben. Kundenstandards werden weiterhin auf neue Angebote, Kopien und Versionen übernommen. Benutzer sperren oder aus der Auswahl entfernen und den sofortigen Zugriffsentzug prüfen. Empfängerwechsel sowie Freigabe/Ablehnung mit kontrollierten Testdaten prüfen.

Die lokale Regression verwendet isolierte SQLite-Datenbanken und kontrollierte Mailadapter; Live-MySQL, echter Mailversand und Deployment wurden dabei nicht ausgeführt.

## Migrationen

SQL-Dateien unter `_database/migrations/` werden lexikografisch nach vollständigem Dateinamen ausgeführt. Bereits angewendete Dateien niemals ändern, löschen oder umbenennen. Für jede Änderung eine neue, eindeutig benannte Migration erstellen.

Der Runner:

- verwendet `schema_migrations` mit SHA-256-Checksummen
- sperrt parallele Läufe per MySQL Advisory Lock
- bricht beim ersten Fehler ab
- markiert nur vollständig erfolgreiche Dateien

MySQL-/MariaDB-DDL erzeugt oft implizite Commits. Nach einem Fehler kann ein Teil der Datei bereits angewendet sein. Nicht blind erneut starten: Schema prüfen, Ursache verstehen und fachlich sichere Reparaturmigration erstellen.

`baseline --yes` ist nur für die einmalige Übernahme einer nachweislich vollständig migrierten Altinstallation gedacht. Es führt kein SQL aus und darf nicht verwendet werden, um unbekannte Lücken zu überspringen.

Die aktuellen Mehrfirmenänderungen liegen in:

- `273_offer_companies.sql`
- `274_customer_document_companies.sql`

## Tests

Schnelle Grundprüfungen:

```bash
composer check
php -l public/index.php
php tests/monolith_growth_guard_test.php
php tests/system_compatibility_check_test.php
php tests/migration_runner_test.php
php tests/customer_document_tool_test.php
php tests/offer_companies_test.php
```

Weitere betroffene PHP-Tests direkt mit `php tests/<datei>.php` ausführen. Viele Tests prüfen Strukturinvarianten ohne separate Testdatenbank. Für Browserabläufe stehen Playwright-Tests zur Verfügung:

```bash
npm ci
npx playwright test
```

Node/Playwright ist Entwicklungs-/Abnahmeinfrastruktur, keine Produktionsabhängigkeit.

## Smoke-Test nach Deployment

- Login lokal und optional mit Microsoft
- Dashboard und Kundenliste
- Lead öffnen, Verantwortlichenfilter, Kalenderstatus
- Angebot öffnen/erstellen, PDF erzeugen, Testversand
- Firma und Briefpapier eines Angebots prüfen; Intermodal-Mischung muss blockiert werden
- Ausschreibungsliste und Kundenbezug
- Systembrief mit korrektem Absendeunternehmen als PDF erzeugen
- Dokument-/Angebotslisten nach Unternehmen filtern
- Upload und geschützter Download
- Umsatz-/Importstatus ohne Importzwang öffnen
- `/admin/system/compatibility`
- Cronstatus und Testmail

## Rollback

Code-Rollback und Datenbank-Rollback sind getrennt. SQL-Migrationen besitzen nicht automatisch Down-Migrationen. Vor einem Release mit Schemaänderung:

- vollständiges Backup sicherstellen
- Vorwärtskompatibilität des alten Codes prüfen
- bei destruktiven Änderungen expliziten Rückweg planen
- keine Rücksetzung mit `git reset --hard` auf produktiven, ungesicherten Dateien

Bei fehlgeschlagenem Deployment zuerst Schreibverkehr begrenzen, Fehler dokumentieren und entscheiden, ob Vorwärtsreparatur oder vollständige Wiederherstellung sicherer ist.

## Dokumentationspflicht bei Änderungen

Jeder betriebsrelevante Change aktualisiert im selben Commit/Arbeitspaket:

- betroffenes Kapitel in `_manual/`
- `_manual/CHANGELOG.md`
- bei neuen externen URLs zusätzlich `_docs/externe-quellen.md`
- bei Sicherheitsauswirkungen zusätzlich `_docs/security-risiken.md`
- bei neuen Cronjobs die Tabelle in `04-betrieb-und-backup.md`
- bei neuen `.env`-Schlüsseln `_manual/env.example`


Für die angebotsweite Ansprechpartner-PDF-Steuerung Migration `312_offer_contact_pdf_roles.sql` ausführen und `OfferContactPdfService`, Formular-/Kontaktbaustein-Views, Daten-/Speicherdienste, PDF-Auswahl sowie Klonservice gemeinsam ausliefern. Die Spalte `offers.contact_pdf_roles_json` ist nullable; bestehende Angebote bleiben bis zur ersten Speicherung in der bisherigen Ausgabelogik. Nach dem Deployment ein Altangebot öffnen, gespeicherte Schalter vergleichen, eine Rolle deaktivieren, speichern und PDF sowie eine neue Angebotsversion prüfen. Bei automatischer Schemaergänzung beim ersten Speichern sind ALTER-Rechte nötig.


### Angebotsbezogener Auftragsmail-Ersatztext (Migration 313)

`_database/migrations/313_offer_booking_fallback_text.sql` vor Veröffentlichung ausführen. Sie ergänzt wiederholbar die nullable TEXT-Spalte `offers.booking_fallback_text`; bestehende Angebote erhalten ohne Datenumschreibung den Standardtext. Alternativ kann der benannte Service die Spalte beim ersten Speichern ergänzen, wofür der Datenbankbenutzer ALTER-Rechte benötigt. Für den geregelten Betrieb Migration vorab ausführen. Service, Formular-/PDF-Views, Formulardaten-/Speicherintegration und Kopierdienst gemeinsam ausliefern. Kein Cronjob erforderlich.

### Feste Intermodal-Verbindungen (Migration 314)

1. `314_intermodal_fixed_connections.sql` ausführen; bestehende Angebotsdaten werden nicht geändert.
2. Intermodal-Controller/-Services/-Views und die Frontend-Assets gemeinsam bereitstellen.
3. Unter Einstellungen → Intermodal eine Strecke prüfen und eine Verbindung daraus anlegen. Ungeprüfte Netzvorschläge werden nicht automatisch freigegeben.
4. In einem Testangebot die Verbindung auswählen, Zwischenhalte und Kartenlinien prüfen. „Karte im PDF anzeigen“ aus- und wieder einschalten; Stationen müssen in beiden Fällen erhalten bleiben. Eine spätere Katalogänderung darf das gespeicherte Angebot erst nach ausdrücklichem Aktualisieren verändern.

Rollback: Die beiden zusätzlichen Katalogtabellen und gespeicherte JSON-Daten nicht löschen. Vorherigen Anwendungscode ausrollen; die neuen Katalogdaten bleiben für eine erneute Bereitstellung erhalten.
