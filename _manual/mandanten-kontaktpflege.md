# Mandantenbezogene Kontaktpflege – Bereitstellung 07.10.2026

## Umfang und Entscheidungen

Abteilungen, Bereiche und Rollenkatalog bleiben global. Ansprechpartner werden als eigene Datensätze pro Mandant geführt; auch dieselbe Person erhält getrennte Kontaktangaben, Funktion und Signatur. Bereichsleiter und Auftragsmail werden je Mandant und Abteilung zugeordnet. Eine leere Zuordnung übernimmt keine Personen eines anderen Mandanten.

Freigegeben sind die gemeinsame Mandantenleiste für Ansprechpartner, Verantwortlichkeiten und Auftragsmail, Editor.js mit Variablenauswahl für die eigene Signatur sowie die Aufteilung der bisherigen Abteilungs-/Auftragsmailformulare. Abteilungen enthalten Name, Sortierung und Status; Auftragsmail enthält die Mailzuordnung. Bestehende Kontaktfelder, zusätzliche Abteilungen, Bilder, Unterschriften, Filter und Löschfunktion bleiben erhalten. Die effektive Wenzel-Signatur wird bei der Übernahme als Ausgangswert kopiert; spätere Benutzerprofiländerungen ändern diese Mandantensignatur nicht automatisch.

Die gemeinsame Kontakt-Livesuche bleibt erhalten. Mehrfachauswahlen werden neu initialisiert, statt ein bereits initialisiertes Suchfeld zu klonen. Die Breite des Auswahlcontainers ist für lange Kontaktdaten begrenzt. CSS und JavaScript werden mit Inhalts-Hash referenziert. Bestehende Layouts außerhalb der freigegebenen Änderungen wurden nicht neu gestaltet.

## Stand

In einer separaten Arbeitskopie und einer lokalen, ausschließlich synthetischen MariaDB vorbereitet. Der Produktivserver wurde nur gelesen. Keine Produktivmigration, Aktivierung, Nachricht oder Änderung operativer Kontakte/Angebote ausgeführt. Der Nutzer übernimmt den Upload. Bereitstellung im Projektordner ist keine produktive Abnahme.

Der erneute SFTP-Abgleich aller bereits vorhandenen betroffenen Laufzeitdateien entsprach der Ausgangskopie. Neue Klassen, CLI und Migration fehlen dort erwartungsgemäß. Die im bestehenden Controller bereits aufgerufene, aber auch auf dem Server fehlende `ContactDepartmentSettingsService` wird im Paket ergänzt.

## Upload und Migration

Die verbindliche Dateiliste mit SHA-256 steht in `mandanten-kontaktpflege-upload.json`. Nur `upload` übertragen; Tests und lokale Vorschau gehören nicht auf den Server. Keine `.env`, produktiven Daten, `vendor` oder fremden Projektänderungen aus diesem Auftrag hochladen.

1. Bestehende betroffene Dateien und Kontakttabellen sichern; Sicherung außerhalb des Webroots ablegen. Eine Sicherung später nicht pauschal über zwischenzeitliche Produktivdaten zurückspielen.
2. Neue Klassen/Views und `tools/contact-tenancy.php` zuerst übertragen, danach geänderte Services und Assets, zuletzt den bestehenden `ContactSettingsController.php`. Dateien jeweils vollständig über temporäre Datei und Umbenennung ersetzen. Während des Uploads bleibt die neue Kontaktpflege ausgeschaltet. Keine Teilstände aktivieren.
3. PHP-Syntax aller übertragenen PHP-Dateien prüfen, Dateiliste abgleichen. Beendigung noch laufender PHP-Anfragen aus dem Stand vor dem Upload nachweisen, ohne Abmeldung oder Wartungsmodus. Neue Anfragen können weiterarbeiten. Erst danach eine Aktivierung erwägen.
4. CLI-Vorschau aus dem Projektroot: `/opt/plesk/php/8.5/bin/php tools/contact-tenancy.php`.
5. Ausschließlich die additive Migration 395 anwenden: `/opt/plesk/php/8.5/bin/php tools/contact-tenancy.php --schema`. Der Befehl verwendet `MigrationRunner::migrateSelected`; andere ausstehende Migrationen werden nicht mit ausgeführt. Die Nummer 394 gehört inzwischen zur parallelen Lead-Mailbox-Umstellung.
6. Bestandsübernahme: `/opt/plesk/php/8.5/bin/php tools/contact-tenancy.php --prepare --actor=ID`. `ID` ist ein aktuell aktiver globaler Sysadmin; keine feste Benutzer-ID verwenden. Vorschau prüft fehlende und mehrdeutige Kontaktzuordnungen. Bei Mehrdeutigkeit wird ohne Übernahme abgebrochen.
7. Nach vollständigem Datei-/Schemaabgleich und nachgewiesener Kompatibilität: `/opt/plesk/php/8.5/bin/php tools/contact-tenancy.php --activate --actor=ID`. Dieser Befehl übernimmt den letzten Wenzel-Stand erneut und aktiviert innerhalb derselben Transaktion. Keine Aktivierung allein über eine `.env`-Änderung.

Vorausgesetzt werden die bestehenden Mandanten-/Mitgliedschaftstabellen, `tenant_internal_contacts`, die Kontaktspalten einschließlich zweiter E-Mail und Soft Delete sowie die Abteilungs-/Bereichszuordnungen aus dem aktuellen Serverstand. Migration 395 erstellt eigene Profil-, Zuordnungs-, Audit- und Aktivierungstabellen. Sie baut keine große Bestandstabelle um. Die Bestandsübernahme sperrt die kleinen Kontakt- und Abteilungskataloge während ihrer Transaktion; im gelesenen Bestand waren dies 48 Kontakte und 15 Abteilungen. Laufzeit und Sperrverhalten auf dem Zielserver vor der Aktivierung beobachten.

## Laufender Betrieb und Rückweg

Kontaktpflegeanfragen und Bestandsübernahme verwenden denselben verbindungseigenen MariaDB-Advisory-Lock. Dadurch kann ein bereits laufender alter Kontaktpflegespeichervorgang nicht zwischen finaler Übernahme und Aktivierung schreiben. Andere Module bleiben verfügbar. Vorbereitungen sind wiederholbar: Zwischenzeitliche Wenzel-Änderungen werden für noch nicht im neuen Verfahren bearbeitete Profile und Zuordnungen übernommen. Bereits getrennt gepflegte Datensätze werden nicht durch Wiederholung überschrieben.

Ein vor dem Upload geöffnetes unsigniertes Formular wird ausschließlich als Wenzel-Formular verarbeitet, mit erneuter Mandantenberechtigung. Kontaktänderungen erfordern den noch unveränderten Ausgangsstand; veraltete Formulare überschreiben keine danach erfolgten Änderungen. Neue Formulare enthalten signierten Benutzer-/Mandanten-/Seitenbezug und Revision. Fehler behalten bearbeitbare Eingaben; Dateien müssen nach einem fehlgeschlagenen Upload erneut ausgewählt werden. Kein automatischer Wechsel eines offenen Formulars in einen anderen Mandanten.

Vor Aktivierung kann das unveränderte Wenzel-Verfahren weiterlaufen. Nach Aktivierung kein Rücksetzen auf globale Kontaktleser und kein Ausschalten per Datenbankedit: Neue Fremdmandantenkontakte dürfen nicht durch alte globale Kataloge sichtbar werden. Fehler dann im mandantenfähigen Pfad korrigieren bzw. betroffene Aktivierung zurückstellen; additive Tabellen und Audit erhalten. Historische Angebotszuordnungen und erzeugte PDFs werden durch diese Migration nicht neu erzeugt oder überschrieben.

## Rechte und fachliche Prüfungen

Aktiver globaler Sysadmin ohne Mitgliedschaft/Einzelrecht kann alle Mandanten konfigurieren. Andere Benutzer benötigen die bestehende Kontaktpflegeberechtigung und aktive Mitgliedschaft im freigegebenen Mandanten. Konto und Rollen werden beim Schreiben innerhalb der Transaktion erneut geprüft. Ansichtwechsel/Impersonation, CSRF, signierter Formularbezug, gültige Kontakt-/Mandantenzuordnung und fachliche Prüfungen bleiben wirksam. Kontaktbilder unterliegen ebenfalls der Mandantengrenze.

Die Kontaktkataloge für Angebote, Kundenbeziehungen, Freigabeauswahl, Auftragsmail, Kooperation, interne Leadmails und Newsletter werden auf ihren Mandanten begrenzt. Bisherige Wege ohne expliziten Mandanten bleiben auf Wenzel begrenzt. Die öffentliche Wenzel-Signaturseite liefert ausschließlich Wenzel-Kontakte. Der alte Wenzel-Bootstrap darf bereits einem anderen Mandanten zugewiesene Kontakte nicht nochmals Wenzel zuordnen.

## Prüfnachweise und offene Abnahme

- Native MariaDB: additive DDL wiederholt, unabhängige Kontakte/Signaturen/Auftragsmails/Leiter, Fremdmandant abgewiesen, normale Mitgliedschaft, Sysadmin ohne Mitgliedschaft, gesperrter Benutzer, Rollenentzug, veraltete Revision, Rollback bei Auditfehler, Soft Delete, erneute Übernahme zwischenzeitlicher Wenzel-Änderungen, atomare Aktivierung, Editor.js und Firmenvariablen, Bildberechtigung und globale Abteilungsanlage.
- Bestehende Regressionen: Abteilungsverantwortlichkeiten, zusätzliche Abteilungen, Kontaktlöschung, Rollen-/Bereichsauswahl, Standardzuordnung, Kontaktrenderer, Signaturrenderer, Außendienst-Fallback, Kooperation, Freigabeablauf, zweite E-Mail sowie gemeinsamer Einstellungsnavigationstest bestanden. PDF-Kontaktgruppenvergleich und PDF-Benutzersignaturtest bestanden.
- Lokaler Browser mit echten Views/Controller und synthetischer Datenbank: Kontakt bearbeiten/speichern/erneut öffnen, Telefonvalidierung mit Eingabeerhalt, Signatur-Editor, Auftragsmail auswählen/speichern, Bereichsleitung auswählen/hinzufügen/entfernen/speichern, Mandantenwechsel sowie Desktop und 390-px-Mobilansicht. Feldpositionen im Kontaktformular verglichen; Mobilbreite der Livesuche nach Korrektur gemessen. Authentifizierungs-/Modulbootstrap in dieser lokalen Vorschau ist synthetisch; Berechtigungen werden im separaten Datenbanktest geprüft.
- Bekannter unveränderter Testfehler: `signature_contact_test.php` erwartet eine ältere Route-Liste für den öffentlichen Signaturhost (Zeile 164). Derselbe Fehler ist in der unangetasteten Ausgangskopie reproduziert; die vorangehenden Kontakt-/QR-Prüfungen laufen mit vorhandenen Vendor-Abhängigkeiten durch.
- Noch offen: tatsächlicher Nutzerupload, Prüfung des vollständig ausgelieferten Pakets, Migration/Übernahme/Aktivierung, danach Desktop-/Mobilabnahme im Zielsystem einschließlich normalem Neuladen der Assets und Prüfung der bestehenden Angebots-/PDF-Wege. Keine produktiven Schreib- oder Versandtests ohne konkreten Testfall. Bestehende dreispaltige Kontakt-/Zuordnungsfelder und die doppelte Beschriftung der Bereichsleiter-Livesuche wurden nicht beiläufig umgestaltet; keine pauschale Designkonformität behauptet.
