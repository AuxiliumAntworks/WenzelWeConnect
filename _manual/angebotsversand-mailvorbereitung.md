# Angebotsversand: vollständige lesende Mailvorgaben

Stand 06.10.2026: isoliert geprüft und im normalen Projektordner für den Nutzerupload bereitgestellt. Keine produktive Aktivierung, kein HTTP-Formularanschluss und kein Mailversand dieses Arbeitspakets.

## Verhalten

`TenantOfferMailPreparation::data(actor, tenant, offerId, mode)` verbindet die vorhandenen Vorlagen, persönliche/Innendienst-/Kundenbetreuer-Signaturen, Unternehmensangaben, Kundenansprache und autorisierten Linkvariablen. Modi: `pdf`, `link`, `internal`. Rückgabe: bisherige Vorlagen, Kennzeichen für Portalvariablen, gegebenenfalls registrierte Portal-URL, vollständige zulässige Variablen sowie `subjectDefault` und `bodyDefault` als Klartext.

Alle Daten und Berechtigungen werden innerhalb einer neu begonnenen `REPEATABLE READ, READ ONLY`-Transaktion erfasst. `TenantOfferMailReadSnapshot` verwaltet den Zusammenhang aus Verbindung, Akteur, Mandant, Angebot und Versandaktion. Die internen `inSnapshot`-Methoden nehmen weder beliebige Aufrufertransaktionen noch einen abweichenden Kontext an. Fehler räumen Transaktion und Kontext auf. Bestehende öffentliche Einstiege für Vorlagen, Portalvariablen und Signaturen verwenden dieselbe Grenze. Aktionsrechte, Kontosperren, globale Sysadmin-Regel und technische Betriebsschalter bleiben wirksam.

Kundenkontakte werden ausschließlich über das Unternehmen des Angebots und in der bisherigen Reihenfolge gelesen. Ein fremder Hauptansprechpartner wird abgewiesen; fremde zusätzliche Kontakte gehen nicht in die Anrede ein. Fehlende erforderliche Kontakttabellen werden nicht beim Lesen angelegt. Signaturerfassung legt weder Benutzer-Metadatenspalten noch Innendienstzuordnungen/Auditereignisse an. Die gemeinsame Datenbankverbindung wird geprüft; ein abweichender globaler PDO wird nicht stillschweigend verwendet oder umgebogen.

Die bestehende Variablenbelegung ist in `OfferMailVariableMap` ausgelagert. Dieser reine Formatierer wird vom Bestandsdienst und der neuen Vorbereitung gemeinsam verwendet. Firmenauflösung inklusive des parallelen Logo-Pakets bleibt in `OfferMailTemplateDataService::companyValues`. Bezeichnungen, Aliasnamen, Prioritäten, Werte und Zeilenumbrüche bleiben erhalten. Der Bestandsdienst behält seine bisherigen Aufrufpfade; nur die neue Vorbereitung verwendet die schreibfreie Erfassung.

Nur Vorlagen mit Portalvariablen verlangen zusätzlich `customer_link.open`. Alle acht einfachen/doppelten Punkt-/Unterstrich-Aliasse bleiben berücksichtigt. Ohne Portalvariable enthält die Rückgabe keine Portal-/allgemeinen URL-Aliasse; interne Adminlinks bleiben vorhanden. Bei ausdrücklich angefragten Portalvariablen bleibt der bisherige interne Rückfall bei fehlendem registriertem Link erhalten. Es werden keine Tokens angelegt oder erneuert. Die Rückgabe ist kein Versandbeleg: aktueller Inhalt, Rechte, Links, Empfänger und Absender müssen beim späteren Versand erneut geprüft werden.

## Nachweise

Vier vorhandene produktive Dateien vollständig lesend in Plesk verglichen: `OfferMailTemplateDataService`, `TenantOfferMailSignatures`, `TenantOfferMailTemplates`, `TenantOfferMailPortalContext`; jeweils identisch zur lokalen Ausgangsbasis. Alle vier vor Übergabe nochmals unverändert gelesen. Kein Speichern im Servereditor.

`tests/tenant_offer_mail_preparation_mariadb_test.php` läuft ausschließlich gegen eine markergeschützte, synthetische MariaDB 10.11 über lokalen Socket, ohne Netzwerk oder Events. Enthält bisherige Workflow-, Portal-, Vorlagen- und Signaturprüfungen sowie:

- vollständigen Variablenvergleich gegen die unveränderte Serverreferenz in allen drei Versandarten; Referenz in `tests/support/offer_mail_template_data_reference.php`, ausschließlich Klassenname geändert;
- bytegleichen Betreff und Mailtext mit den sechs zuvor erfassten Bestandsvorlagen, Mehrfachansprache, Firmen- und Rollensignaturen;
- vollständigen Tabellen-/Schemaabgleich unmittelbar vor/nach jedem neuen Vorbereitungsaufruf; keine Schreibvorgänge;
- nachgewiesenen Unterschied der Nebenwirkungen: ausschließlich der alte Referenzdienst ergänzt `user_signature_values` im synthetischen Alt-Schema;
- alle acht Portalaliasse, getrennte Versand-/Offenlegungsrechte, fremde Angebote/Kundenkontakte, Kontosperre, Sysadmin ohne Mitgliedschaft und Rollenentzug;
- zweiten Mandanten ohne Wenzel-Firmenrückfall;
- abgewiesene alte/unzugehörige Transaktionen, Schreibversuch in der lesenden Transaktion, Fehlerbereinigung und Produktionsmodus-Sperre.

Native Gesamtprüfung, bestehender `tests/mail_template_services_test.php` und elf PHP-Syntaxprüfungen bestanden. Nachweise: `/private/tmp/weconnect-mail-preparation-_b7ulb5g/evidence/`. Keine neue visuelle Abnahme: keine View, kein CSS/JS, kein erreichbares Formularlayout geändert.

## Upload und Rückweg

Sieben Laufzeitdateien, relative Projektpfade; Reihenfolge:

1. `app/Tenancy/TenantOfferMailReadSnapshot.php` (neu)
2. `app/Services/OfferMailVariableMap.php` (neu)
3. `app/Services/OfferMailTemplateDataService.php`
4. `app/Tenancy/TenantOfferMailPortalContext.php`
5. `app/Tenancy/TenantOfferMailTemplates.php`
6. `app/Tenancy/TenantOfferMailSignatures.php`
7. `app/Tenancy/TenantOfferMailPreparation.php` (neu)

Der Nutzer startet den Upload. Keine Migration, Einstellung oder Aktivierung. Exakte Hashes und kumulativer Paketumfang: `_manual/angebotsversand-backend-upload.json`. Die sieben Dateien gehören zusammen; neue Hilfsklassen zuerst übertragen. Tests und Dokumentation liegen ebenfalls im Projektordner. Eine bereits vor diesem Arbeitspaket abweichende Prüfsumme von `tests/support/tenant_offer_personal_sender_cases.php` wurde im Manifest auf den vorhandenen Dateistand berichtigt; der Test selbst blieb unverändert und wurde in diesem Schritt nicht erneut ausgeführt.

Das parallele Paket `_manual/mail-signatur-logobreite-upload.json` bleibt erhalten. Sein damaliger gemeinsamer `OfferMailTemplateDataService` wird durch dieses geprüfte kombinierte Exemplar ersetzt; nicht anschließend die ältere Kopie aus dem Logo-Paket darüberkopieren. Andere Logo-Dateien wurden nicht geändert.

Rückweg: die vier geänderten Bestandsdateien aus der gesicherten Ausgangsbasis gemeinsam wiederherstellen, neue Klassen können unbenutzt verbleiben. Zwischenzeitliche Änderungen vor Rückübernahme vergleichen. Keine Datenbank, gespeicherten Angebote/PDFs oder Benutzerwerte zurücksetzen.

## Offen – OP-008/OP-009

Die serverseitigen Klartextvorgaben sind verbunden und lokal geprüft. Fortschreibung 06.10.2026: Signatur-HTML, Standard-/Auswahlfußzeile und vollständige Mailkomposition der Formularvorgaben bis zum Speicher-Testtransport inzwischen lokal geprüft und bereitgestellt; siehe `_manual/angebotsversand-html.md`. Bestehende Textlinkdarstellung und Editor-Linkbehandlung unverändert. Bearbeitete Nachrichten und frische Prüfung vor Versand bleiben offen. Anschließend bestehendes HTTP-Formular ohne Layout-/Workflowänderung anbinden, bearbeitete Nachrichten sowie aktuelle Absender-/Empfänger-/Linkrechte prüfen und Zielsystemabnahme durchführen. Die bekannte Behandlung eingebetteter Editor-Linkziele bleibt unverändert und gesondert zu prüfen. Dieser Teilnachweis schließt die operative Angebotsversandabnahme nicht ab.
