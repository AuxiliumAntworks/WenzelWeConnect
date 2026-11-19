# Funktionspostfach bei Kunden-Ansprechpartnern

Stand 19.11.2026. Status: lokal geprüft, im Projektordner bereitgestellt, **nicht hochgeladen**, nicht produktiv abgenommen.

## Auftrag und Entscheidungen (Nutzer, 19.11.2026)

In Translogica fehlt bei 6.308 von 15.315 aktiven Kontakten im Importumfang der Name. Fast alle haben eine E-Mail und eine Zuständigkeit (FiBu, Mahnung, Avis, CMR). Es sind also Funktionspostfächer. Festgelegt wurde:

- Ansprechpartner ohne Namen werden übernommen (keine künstlichen Namen). Dafür gibt es das Kennzeichen **„Funktionspostfach“** mit einer **Bezeichnung**. Anrede und Name sind dann nicht nötig.
- **Alle Mandanten** (gemeinsame Kontaktdaten, gemeinsamer Code, kein mandantenspezifischer Zweig).
- **Layout freigegeben:** Die Checkbox „Funktionspostfach“ steht als erste Zeile im Bereich „Person“. Ist sie aktiv, werden Anrede, Titel, Vor- und Nachname ausgeblendet, und „Bezeichnung *“ erscheint in voller Breite. Der Bereich „Details“ (Geburtstag) ist ausgeblendet. In der Kontaktliste steht statt des Namens die Bezeichnung mit dem Badge „Funktionspostfach“.
- **Nicht** in den Kontaktauswahlen bei Leads und Angeboten, auch nicht bei Termin-Teilnehmern im Lead, in der Kooperationsvereinbarung und in der Preisanfrage. Keine automatische Zuordnung als Ansprechpartner über die Absenderadresse einer Mail (Lead oder Angebot aus Mail).
- **Mail-Empfänger: ja.** Die Anrede ist dann „Sehr geehrte Damen und Herren“. Die Angebotsmail hat keine Kontaktauswahl, dort wird das Funktionspostfach eingetippt (keine Änderung).
- Übrige Bereiche bleiben sichtbar: Ausschreibungen, Newsletter, SMS/Telefonsuche, Adressbuch, Kundenportal, Kundenlink-Mail, Kundenvorstellung, Dokumente.
- **Translogica-Import:** Jeder Kontakt ohne Vor- und Nachnamen wird Funktionspostfach. Die Bezeichnung entsteht aus den Zuständigkeiten, aufgezählt in der Reihenfolge „Rechnungen, Mahnung, CMR-Anfrage, Zahlungsavis“, ohne Zuständigkeit „Allgemein“. Hauptkontakt wird unverändert aus TL übernommen.
- Hinweistext in der Anlegemaske freigegeben: „… Anrede, Nachname und E-Mail sind Pflicht, bei einem Funktionspostfach Bezeichnung und E-Mail.“

## Umsetzung

- Migration `522_customer_contact_function_mailbox.sql`: `customer_contacts.is_function_mailbox` (0/1) und `function_label` (VARCHAR 190). Additiv, `ALGORITHM=INSTANT`, Bestand bleibt Person.
- `App\Services\CustomerContactFunctionMailbox`: Formularwerte, Speicherung nur mit migrierter Spalte, Auswahlfilter `selectionFilterSql()`, Bezeichnung aus Zuständigkeiten.
- Anzeige zentral: `PersonNameService::listLabel/admin` und `CustomerContactNameService::display` zeigen die Bezeichnung (ohne Bezeichnung die E-Mail). `formalSalutation` ergibt bei Funktionspostfach immer „Sehr geehrte Damen und Herren“ (Ausschreibungsmail, Kundenvorstellung).
- Masken `customer-contacts/edit.php` und `create.php` mit `public/assets/admin/customer-contact-function-mailbox.js` (Inhaltsversion). Der Server prüft: Funktionspostfach → Bezeichnung Pflicht, sonst wie bisher Anrede und Nachname. Ausgeblendete Werte bleiben gespeichert.
- Kontaktliste (`customer-contacts/index.php`, Live-Suche) und Liste beim Unternehmen (`customers/show.php`): Bezeichnung und Badge. Die Suche findet die Bezeichnung. Die Gesamtliste sortiert Funktionspostfächer nach der Bezeichnung zwischen die Nachnamen. Sonst stünden die rund 6.300 Postfächer ohne Nachnamen am Anfang.
- Ausgeblendet in: Lead-Kontaktsuche mit `purpose=selection` (Lead-Formular, Stammdatenkarte; der gemeinsame Endpunkt `/system/leads/contact-search` liefert ohne Parameter weiterhin alle, z. B. für Mail-Empfänger, Ausschreibungen, Newsletter), Mandanten-Lead-Personensuche, Mail→Lead-Zuordnung, Lead-Formular/Termin-Teilnehmer, Angebots-Kontaktsuche (Wenzel- und Mandantenpfad), Kooperationsvereinbarung, Preisanfrage, Absender-Erkennung (`LeadMailCustomerService::matchSender`, `MailOfferSourceService::match`). Bereits gespeicherte Zuordnungen bleiben ladbar.
- Translogica: `TranslogicaContactFill::plan` plant für namenlose TL-Kontakte „Funktionspostfach: ja“ und „Bezeichnung“. `TranslogicaSyncWeConnectData` liest beide Felder. Der Testlauf zeigt das in der Detailzeile („wird angelegt mit“). Der echte Import (Schreiben) ist weiterhin nicht gebaut.

## Prüfungen (lokal)

- `php tests/customer_contact_function_mailbox_test.php`: 28 Prüfungen (Bezeichnung, Formular, Anzeige/Anrede, Auffüllplan, Spalten vor/nach Migration).
- `php tests/customer_contact_function_mailbox_mariadb_test.php`: 20 Prüfungen auf isolierter MariaDB mit der Produktionsstruktur von `customer_contacts` (Schema lesend am 19.11.2026, `tests/fixtures/prod_customer_contacts_20261119.sql`). Migration zweimal, Bestand unverändert, Lead-Zuordnung, Kooperation, Absender-Erkennung, Auswahlfilter, Index weiter genutzt.
- `php tests/customer_contact_optional_first_name_test.php`: 45 Fälle über den echten Controller (9 neu: Funktionspostfach speichern, fehlende Bezeichnung, Stand vor Migration).
- `node tests/customer_contact_function_mailbox_browser_test.cjs`: Desktop 1280 und Mobil 390. Geprüft werden Umschaltung, Pflichtfeld mit rotem Rand, Fokus und Meldung, Entfernen der Markierung, Formularwerte, gespeicherter Zustand, Serverfehler am Feld, Stand vor Migration 522, Anlegemaske, Kontaktliste und kein horizontaler Überlauf. Screenshots in `nachweise/funktionspostfach-20261119/`.
- Migrationsrunner: 522 ausstehend → Trockenlauf → Einzelausführung → eingetragen (`migration-522-runner.txt`).
- Regression: 86 betroffene Tests im Ausgangsstand und mit Paket ergeben dasselbe Ergebnis, je 64 grün. Die übrigen waren schon im Ausgangsstand rot, darunter `monolith_growth_guard_test`, `router_declarative_permissions_test`, `tenant_route_policy_test` mit identischer Ausgabe. `navigation_panel_browser_test` schwankt im Ausgangsstand.
- Performance: Die Sortierung der Gesamtliste wurde mit 16.400 Kontakten gemessen, Median 36,1 → 37,9 ms bei gleichem Ausführungsplan (`sortierung-messung.txt`). Die Auswahlfilter sind eine zusätzliche Bedingung in vorhandenen Abfragen, ohne neue Abfragen.
- Nicht geprüft: Zielsystem, echte Lead-/Angebotsformulare im Browser mit Datenbank (nur Abfragen und Controller isoliert), Translogica-Testlauf gegen echte Daten, Outlook-Adressbuch.

## NIS2 und Sicherheit

Es entstehen keine neuen Rechte, Routen oder externen Aufrufe. Die Speicherung läuft über die bestehenden Speicherwege mit Berechtigungs- und CSRF-Prüfung. Die Bezeichnung wird bei jeder Ausgabe escaped. Die Mandantentrennung ist unverändert.

## Upload

Manifest: `funktionspostfach-upload.json`. Reihenfolge:

1. Migration 522 **einzeln ausführen** (nicht `tools/migrate.php migrate`). Die Dateien laufen auch vor der Migration, die Checkbox erscheint aber erst danach.
2. Die Dateien aus `upload_files` hochladen.
3. Prüfen: einen Ansprechpartner als Funktionspostfach anlegen/bearbeiten (Desktop/Mobil), Kontaktliste, Lead- und Angebots-Kontaktsuche (Funktionspostfach nicht sichtbar), Lead-Mail-Empfänger (sichtbar).

Sicherung: `../WeConnect-Sicherungen/20261119-funktionspostfach/`. Sie enthält 22 Dateien, die per Hash als serverseitig identisch geprüft wurden, dazu `SHA256SUMS.txt` und `LIESMICH.md`. Rückweg: die Dateien zurückspielen und die drei neuen Dateien löschen. Die Spalten bleiben, alter Code ignoriert sie.

## Offen

- Echter Translogica-Import: 20 namenlose TL-Kontakte ohne E-Mail werden nicht importiert (Nutzerentscheidung 19.11.2026). Testlauf und Auffüllplan überspringen sie bereits.
- Produktive Abnahme nach Upload.
