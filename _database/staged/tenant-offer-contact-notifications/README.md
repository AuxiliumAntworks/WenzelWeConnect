# Kontaktbezogene Angebots-Freigabeanforderungen

Stand 02.10.2026: **lokal geprüft und für den Nutzerupload vorbereitet; nicht hochgeladen, nicht produktiv migriert oder aktiviert.** Der aktuelle lesende FTPS-Abgleich endete vor dem ersten Dateiabruf mit Timeout. Vor einer produktiven Übernahme den Serverstand erneut abgleichen. Die bestehende Angebotsoberfläche und ihre Freigabeabläufe werden durch dieses Paket nicht aktiviert oder verändert.

## Fachlicher Umfang

Nutzerentscheidung: Alle bisherigen aktiven internen Kontakte bleiben innerhalb ihrer Mandantenzuordnung auswählbar; Einschränkungen folgen später. Neue Freigabeanforderungen im vorbereiteten Mandantenweg gehen deshalb an `wenzel_contacts.email`, auch bei Sammelpostfächern oder ohne Benutzerkonto. Die Empfängeradresse wird nicht durch `users.email` ersetzt. Gleiche gültige Mailadressen werden je Anforderung einmal berücksichtigt. Die gemeinsame bestehende Benachrichtigungsregel `UserNotificationPreferenceService::allowsEmail()` bleibt wirksam: zugeordnete gesperrte/deaktivierte Konten und persönliche Abmeldungen verhindern weiterhin ihre Benachrichtigung. Ein Empfang gewährt keine Entscheidungsrechte.

Jeder neue Auftrag speichert Kontakt und konkrete `offer_approvals.id`. Vor dem Versand werden Mandantenbezug, Kontaktaktivität, offene Runde, Einstellungen, gespeicherte Adresse und Inhaltsnachweis erneut geprüft. Neue Runden mit demselben Kontakt reaktivieren keine alten Aufträge. Ohne gültige Adresse wird der Auftrag mit verständlicher Begründung übersprungen. Geänderte Adressen oder Inhalte führen zu `failed`; unklare Transportergebnisse bleiben `uncertain` und werden nicht automatisch erneut versendet. Planung und Freigabe-/PDF-Nachweise werden gemeinsam zurückgerollt, wenn der Geschäftsablauf scheitert.

Historische benutzerbezogene Aufträge behalten Empfänger, Inhalt und bisherige Berechtigungsprüfung. Benachrichtigungen über die erteilte Freigabe bleiben in diesem Paket unverändert. Die bereits vorbereiteten Mailtexte, URLs und Versandprofile werden nicht neu gestaltet. Der Abgleich mit sämtlichen produktiven Mailvorlagen und Freigabeabläufen bleibt vor Aktivierung offen.

## Abgegrenzter Uploadumfang

Diese fünf Dateien liegen an ihren normalen Projektpfaden:

- `app/Tenancy/TenantOfferApprovalNotification.php`
- `tools/check-tenant-offer-rollout.php`
- `_database/staged/tenant-offer-contact-notifications/offer_contact_notifications_01.sql`
- `_database/staged/tenant-offer-contact-notifications/schema-signatures.json`
- `_database/staged/tenant-offer-contact-notifications/README.md`

Zusätzlich im Projektordner für die lokale Testinstallation: `tools/local-test/prepare-tenant-foundation.php`. Sie bindet dieselbe additive SQL-Datei als neue lokale Migration `061_local_tenant_offer_contact_notifications.sql` ein; alte Migrationsdateien und ihre Prüfsummen bleiben erhalten. Dieses lokale Hilfstool muss nicht auf den Produktionsserver hochgeladen werden.

Tests: `tests/support/tenant_offer_contact_notification_schema_cases.php`, `tests/support/tenant_offer_contact_notification_cases.php`, geänderte Einbindung in `tests/support/tenant_offer_delivery_cases.php` und Schemaabnahme in `tests/tenant_offer_foundations_package_mariadb_test.php`. Die bestehenden vollständigen Workflow-/Release-Pakettests führen die neuen Fälle mit aus. Die vorher bereitgestellte Prüferauswahl und Sysadmin-Absicherung bleiben eine separate, bereits dokumentierte Abhängigkeit.

## Schema und Reihenfolge

Die SQL-Datei liegt bewusst außerhalb der allgemeinen Produktionsmigrationen. **Kein allgemeines Migrationskommando ausführen und keine historischen Aufbaupakete erneut abspielen.** Die endgültige vollständige Freigabeanbindung ist weiterhin nicht aktiviert; die Schemaänderung allein ist keine Betriebsfreigabe.

1. Tatsächlichen Serverstand und Tabelle `tenant_offer_approval_notifications` lesend aufnehmen. Vorher Struktur und vorhandene Zeilen dieser Tabelle sowie die beiden zu ersetzenden PHP-Dateien privat sichern. Aktuelle Queuezustände und laufende Worker berücksichtigen; keine offenen Geschäftsformulare schließen.
2. Zuerst die geprüften PHP-Dateien und das getrennte Schema-Paket bereitstellen. Die neue Klasse kann alte Versandaufträge und die Historie auch vor der Migration lesen. Neue kontaktbezogene Anfragen verlangen die Schemaerweiterung ausdrücklich. Alte Worker dürfen nicht nach Beginn neuer Kontaktaufträge weiterarbeiten; vor Aktivierung sicherstellen, dass Worker und Webprozess denselben Stand laden.
3. Ausschließlich `offer_contact_notifications_01.sql` in der vorgesehenen Anwendungsdatenbank ausführen. Sie macht `recipient_user_id` nullable und ergänzt `recipient_contact_id`, `approval_entry_id` sowie einen eindeutigen Kontakt-/Anforderungsindex. Alle vorhandenen Zeilen und Fremdschlüssel bleiben erhalten; historische Zeilen erhalten keine nachträgliche Kontaktdeutung. Kein FK auf die löschbaren Freigaberunden oder widerrufbaren Kontaktzuordnungen: diese werden unmittelbar vor dem Versand unter der bestehenden serialisierbaren Transaktion geprüft.
4. MariaDB 10.11 ist mit `ALGORITHM=INPLACE, LOCK=NONE` getestet; Metadaten-/InnoDB-Sperrwartezeit ist jeweils auf fünf Sekunden begrenzt. Wenn der tatsächliche Server dieses Verfahren ablehnt, abbrechen und Ursache klären, nicht auf `COPY` oder eine Schreibsperre ausweichen. Die fünf Sekunden begrenzen Sperrwartezeiten, nicht die gesamte Laufzeit des Indexaufbaus. Der reale Tabellenumfang und die Serverlast sind vor dem Lauf zu prüfen.
5. Nach der Erweiterung den lesenden Abgleich ausdrücklich mit der neuen Prüfbasis ausführen:

```sh
/opt/plesk/php/8.5/bin/php tools/check-tenant-offer-rollout.php --contact-notifications --json
```

Erwartet: 23/23 Tabellen passend. Das bisherige Standardmanifest bleibt absichtlich unverändert; ohne `--contact-notifications` prüft das Tool weiterhin den vorherigen Stand nach Migration 366 und meldet nach dieser Erweiterung genau diese eine Tabelle als abweichend. Kein Manifest ohne zugehörige Schemaänderung ersetzen. Anschließend Daten-/Queueerhalt und normal geladene PHP-Versionen prüfen. **Pilot und Angebotsfreigaben nicht mit diesem Paket einschalten.**

## Rückweg

Keine Datenbank zurückspielen, keine Kontaktspalten oder Nachweise löschen und `recipient_user_id` bei vorhandenen Kontaktaufträgen nicht wieder auf NOT NULL setzen. Die additive Struktur kann bei ausgeschaltetem Pilot verbleiben. Sobald kontaktbezogene Aufträge existieren, die neue Dispatch-Implementierung erhalten: alte Worker verstehen diese Empfänger nicht. Unklare Versandzustände nicht auf `pending` zurücksetzen. Bei Fehlern vorwärts korrigieren beziehungsweise nur eine belegbar kompatible Dateiversion verwenden; vorhandene zwischenzeitliche Aufträge erhalten.

## Nachweise und Grenzen

PHP 8.5.7 / bewachte MariaDB 10.11.18, ausschließlich synthetische Daten und in-memory Mailtransport:

- Vollständige Angebotsregression mit normalem Benutzer und Sysadmin, Freigaberegeln, PDF-/Archivbindung, Versand-/Linkpfaden, Rechteentzug und atomarem Rollback bestanden.
- Historisches Release-Aufbaupaket plus Erweiterung bestanden; alte Versanddaten erhalten, Wiederholung auch bei gefüllten Kontaktaufträgen ohne Datenänderung.
- Vollständige Schema-Prüfbasis 23/23 passend; unerwartete zusätzliche Spalte weiterhin erkannt.
- Kontakt ohne Konto, Sammelpostfach, gleiche Adresse, abweichende Benutzer-Mailadresse, fehlendes Empfänger-Entscheidungsrecht/Mitgliedschaft, persönliche Benachrichtigungseinstellung, gesperrtes Konto, Mandantenwiderruf, fremder Kontakt, spätere Runde, geschlossene Freigabe, Inhalts-/Adresswechsel, Wiederholung, unklarer Transport und ungültige Empfängerbezüge geprüft.
- Alter benutzerbezogener Versandauftrag nach Migration weiterhin an seine ursprüngliche Benutzeradresse zugestellt; keine automatische Umdeutung.

Keine HTML-/CSS-/JS-/View- oder PDF-Layoutdatei geändert; keine neue visuelle Abnahme behauptet. Keine echten Nachrichten, keine Produktivmigration, kein Upload. Die gemeinsam verwendete lokale Web-Testdatenbank wurde nicht durch den Vorbereitungshelfer neu aufgebaut. Aktueller Serververgleich, produktive Schemaausführung und vollständige Freigabe-/Mailvorlagenparität bleiben offen. Lokale Arbeitskopie und Prüfprotokolle: `/private/tmp/weconnect-offer-contact-mail-yt6k9_za/`.
