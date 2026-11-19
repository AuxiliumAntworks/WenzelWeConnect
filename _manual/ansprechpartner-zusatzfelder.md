# Ansprechpartner: Zusatzfelder und Translogica-Auffüllplan (19.11.2026)

Status: lokal geprüft, im Projektordner bereitgestellt, **nicht hochgeladen, nicht produktiv abgenommen**.
Upload-Manifest: `_manual/ansprechpartner-zusatzfelder-upload.json`. Migration: `521_customer_contact_additional_fields.sql`.

## Auftrag und Entscheidungen (Nutzer, 19.11.2026)

- Mandanten: alle (Ansprechpartner sind mandantenübergreifend gemeinsam). Kein mandantenspezifischer Code.
- Neue Felder bei Kunden-Ansprechpartnern: Niederlassung (vorhandene Spalte `customer_address_id`, leer = Hauptadresse), Sprache (alle Sprachen, Livesuche), E-Mail 2, Telefon 2, Privattelefon. Neue Zuständigkeiten: Mahnung, CMR-Anfrage, Zahlungsavis.
- Layout freigegeben: Karte „Funktion und Kontakt“ = Position | Abteilung, Niederlassung | Sprache, E-Mail (volle Breite), E-Mail 2 (volle Breite), Telefon | Mobil, Privattelefon | Telefon 2. Zuständigkeiten: Hauptkontakt, Angebote, Rechnungen, Mahnung, CMR-Anfrage, Zahlungsavis, Dispo / Operativ. Kontaktliste: Badges „Mahnung“, „CMR“, „Avis“.
- Privattelefon nur in Kontaktmaske, Kontaktliste und Outlook-Adressbuch; nicht in Telefonsuche, SMS, Angebots-PDF, Leads, Newsletter.
- Translogica-Zuordnung, Telefonregeln und Auffüllregeln: `_docs/translogica-datenmodell.md`, Nr. 29.
- Telefonnummern, die sich nicht sicher international umwandeln lassen, werden unverändert übernommen und als „nicht international“ gekennzeichnet (ausdrückliche Ausnahme von der globalen Telefonregel).

## Umsetzung

| Bereich | Änderung |
|---|---|
| Migration 521 | 7 neue Spalten in `customer_contacts` (`email_2`, `phone_2`, `phone_private`, `language_code`, `is_dunning_contact`, `is_cmr_contact`, `is_payment_advice_contact`). Additiv, `IF NOT EXISTS`, `ALGORITHM=INSTANT`, Sperrwartezeit 5 s. Bestandsdaten unverändert. |
| Maske Bearbeiten/Anlegen aus dem Unternehmen (`customer-contacts/edit.php`) | Felder laut Freigabe; Hinweis „nicht international“ unter Telefonfeldern, deren Wert nicht mit `+` und Landesvorwahl beginnt. Neue Felder erscheinen erst, wenn die Spalten vorhanden sind. |
| Globales Anlegen (`customer-contacts/create.php`) | Gleiche Felder in der bestehenden einspaltigen Form; Niederlassungen werden nach der Unternehmensauswahl geladen (neue Route `GET /system/customer-contact/branches`, Recht `customers.edit`, Mandanten-Guard wie Anlegen). |
| Speichern (`CustomerContactController`, `CustomerContactAdditionalFields`) | E-Mail 2 wird geprüft, die Niederlassung muss zum Unternehmen gehören. Nicht migrierte Spalten werden ausgelassen. Archivieren setzt auch die neuen Zuständigkeiten zurück. |
| Kontaktliste (`customer-contacts/index.php`, Suche) | Badges und zusätzliche Kontaktwege (E-Mail 2, Telefon 2, Privattelefon); diese Felder sind durchsuchbar. |
| Outlook-Adressbuch | Telefon 2 als zweite Geschäftsnummer, Privattelefon als `homePhones`, E-Mail 2 als zweite Adresse. Nur wenn gepflegt, deshalb bleibt der Synchronisierungs-Hash unveränderter Kontakte gleich (kein Massen-Resync). |
| Sprach-Livesuche | Gemeinsame Komponente `country-select.js`, neue optionale Attribute `data-search-placeholder`, `data-empty-text`, `data-invalid-text`. Ländertexte unverändert. Sprachliste statisch in `ContactLanguageCatalog` (183 ISO-639-1-Codes, deutsche Namen). |
| Translogica-Testlauf | Liest Anrede, Titel, Sprache, Privattelefon und Zuständigkeiten. Die Abgleichliste „Ansprechpartner“ zeigt je Kontakt „wird angelegt mit“, „wird ergänzt“ und „in Notiz“ (mit „nicht international“). Ergänzungen bei vorhandenen Kontakten zählen als Kategorie „Ändern“; die Zeile zeigt „N Ansprechpartner werden ergänzt“. Schreibt weiterhin nichts. |

Nicht geändert: Angebots-Schnellanlage von Ansprechpartnern (`/system/offers/customer-contact/create`), Ansprechpartner-Reiter im Unternehmen, PDFs, Variablen, Newsletter, SMS, Telefonsuche.

## Prüfungen (lokal, isolierte Arbeitskopie)

- `tests/customer_contact_additional_fields_test.php` (neu, 39 Prüfungen): Sprachen, Telefonumwandlung, Auffüllplan, Formularwerte, Spalten vor/nach Migration, Niederlassungsauswahl.
- `tests/customer_contact_additional_fields_browser_test.cjs` (neu): Anordnung und Fluchten der Feldpaare, Hinweis, Zuständigkeiten, Sprach-Livesuche (Auswahl, change-Ereignis, Leertext), Niederlassungen beim Anlegen (laden, zurücksetzen), Stand vor Migration, Desktop 1280 und Mobil 390 ohne Überlauf. Screenshots: `_manual/nachweise/ansprechpartner-zusatzfelder-20261119/`.
- `tests/translogica_sync_comparison_test.php` (neu Abschnitt 13), `tests/translogica_sync_run_mariadb_test.php` (Zusatzfelder vor/nach echter Migration 521), `tests/customer_contact_optional_first_name_test.php` (an neue Dienste angepasst): OK.
- Migration 521 zweimal gegen die isolierte MariaDB, auch auf einer Kopie der produktiven Tabellendefinition (`SHOW CREATE TABLE`, lesend): OK. `migrate --dry-run` erkennt 521.
- Unverändert grün: translogica_sync_vies, translogica_sync_report_mariadb, translogica_vies_queue_mariadb, customer_address_translogica_*, customer_contact_save_sync, customer_contact_create_button, customer_contact_pagination/search_initialization/sync_status_render, country_picker_browser/reopen, country_checkbox_eu_selection, tenant_route_policy, `composer check`.
- Rot wie im unveränderten Ausgangsstand (gleiche Meldung): customer_contact_address_book_sync_test, router_declarative_permissions_test (`/system/login/device-request`), monolith_growth_guard_test, country_picker_global_browser_test (fehlende Testklasse).
- TL-Abfrage lesend gegen Translogica geprüft (Joins vervielfachen keine Zeilen: 38.972 aktive Kontakte).
- Nicht geprüft: Zielsystem nach Upload, echter Testlauf gegen Translogica, Kontaktliste visuell (nur Code und JS-Renderer-Tests), Outlook-Synchronisierung gegen Microsoft.

Speicherbedarf Testlauf: je TL-Kontakt nur gefüllte Zusatzwerte; geschätzt unter 1 MB zusätzlich je Lauf (rund 16.000 Kontakte).

## Upload und Aktivierung

1. Pakete `translogica-vies-abgleich` und `translogica-detailzeile` müssen hochgeladen sein (Serverstand 19.11.2026 per Hash: ja, Dateien = lokaler Stand vor diesem Paket).
2. Migration 521 **einzeln** ausführen (Inhalt der Datei; nicht `tools/migrate.php migrate`, siehe Register-Hinweis in `04-betrieb-und-backup.md`). Die Dateien laufen auch vor der Migration (neue Felder ausgeblendet).
3. `upload_files` laut Manifest hochladen.
4. Prüfen: Ansprechpartner bearbeiten (Desktop/Mobil), Ansprechpartner anlegen mit Niederlassung, Kontaktliste; Einstellungen → Translogica-Abgleich: Testlauf starten, Detailzeile „Ansprechpartner“.

Sicherung: `../WeConnect-Sicherungen/20261119-ansprechpartner-zusatzfelder/` (Server = lokal per Hash, `SHA256SUMS.txt`, `LIESMICH.md` mit Rückweg).

## Offen

- Eigentlicher Import (Schreiben in WeConnect) ist ein Folgeschritt nach Prüfung des Testlaufs; Notizeinträge dann einmal je Abweichung mit Datum und Vermerk „Translogica“.
- Darstellung des Hinweises „nicht international“ (kleiner grauer Text unter dem Feld) zur Freigabe vorgelegt.
- `Comment` aus Translogica: Übernahme nicht entschieden.
- `is_primary` aus TL kann mehrere Hauptkontakte je Unternehmen ergeben (nur ergänzt, nie entfernt).
