# Angebote: dauerhafte Kundenbetreuerinformation nach Kundenversand

Stand 06.10.2026: isoliert umgesetzt, native MariaDB-Prüfung erfolgreich, sechs Uploaddateien sowie Tests im normalen Projektordner bereitgestellt. Server ausschließlich lesend abgeglichen; kein Upload, produktiver Schemaeingriff, Echtversand oder Aktivierung durch den Agenten. Das bestehende HTTP-Formular ist noch nicht an den neuen Backend-Einstieg angeschlossen.

## Verhalten und Bestandsschutz

`TenantOfferSalesNoticeQueue` speichert vor dem Kundenversand die vorbereiteten Kontaktinformationen, vollständigen Nachrichtentexte und den ursprünglichen Absender. Die Zuordnung gilt ausschließlich für den belegten Versandversuch, Akteur, Mandanten und das Angebot. Keine Zugangstokens oder SMTP-Kennwörter im gespeicherten Plan. Normale Datenbank-/Sicherungszugriffsrechte gelten auch für diese vertraulichen Nachrichteninhalte.

`TenantOfferSalesNoticeDispatch` sendet erst nach gespeichertem, bestätigtem Kundenversand. Aktuelle Konto-/Aktionsrechte, Mailkonfiguration, persönliche Microsoft-Verbindung, Kontaktzuordnung, Kontaktadresse, Präferenzen und Kundenlink-Offenlegungsrecht werden erneut geprüft. Kontakte ohne Benutzerkonto bleiben zulässig. Die bestätigten Sysadmin-Ausnahmen gelten; fremde persönliche Verbindungen bleiben ausgeschlossen. Absender/Reply-To und Text bleiben aus dem ursprünglichen Versand; keine Kunden-CC/BCC oder PDF-Anhänge an die Kundenbetreuerinformation.

Pro Nachricht verhindert eine atomare Reservierung parallele Versuche. Nur noch nicht begonnene `pending`-Nachrichten dürfen wieder aufgenommen werden. `sending` nach Unterbrechung und `uncertain` nach unbestätigtem Transport werden nicht automatisch wiederholt. Eine Exactly-once-Zustellung über Datenbank und externen Maildienst hinweg wird nicht zugesichert; zwischen letzter Datenbankprüfung und Transport besteht keine systemübergreifende Transaktion.

Eine fehlgeschlagene Kundenbetreuerinformation nimmt einen erfolgreichen Kundenversand nicht zurück. Gespeicherte Ergebnisse/Zähler und die bestehende Versandhistorie unterscheiden gesendet, ungeklärt und vor dem Transport gesperrt. Die View und ihre fünf Spalten bleiben unverändert. Wird ein unklarer Kundenversand später als gesendet bestätigt, wird ausschließlich sein gespeicherter Nachrichtenplan verwendet. Nachträglich hinzugefügte Kontakte oder aktuelle Vorlagen erzeugen keine historischen Nachrichten. Fehlender Plan bleibt ein offener Fehler, ohne Rückfall auf heutige Empfänger.

Bestehende benutzerbezogene Outbox und unmarkierte frühere Versandversuche bleiben erhalten. Die Trennung erfolgt über den gespeicherten `contacts_v1`-Beleg neuer `sendComposed()`-Versuche. Der bisherige Rohversand verwendet weiterhin seinen bisherigen Dienst. Keine Rekonstruktion, Massenänderung oder automatische Übernahme historischer Daten.

## Upload und Schema

Delta, einschließlich der vorausgehenden Abhängigkeiten aus `angebotsversand-backend-upload.json`:

1. `_database/migrations/393_offer_sales_notice_batches.sql`
2. `tools/offer-sales-notice-schema.php`
3. `app/Tenancy/TenantOfferSalesNoticeQueue.php`
4. `app/Tenancy/TenantOfferSalesNoticeDispatch.php`
5. `app/Tenancy/TenantOfferDelivery.php`
6. `app/Tenancy/TenantOfferMailHistory.php`

Der Nutzer startet den Upload. Das Manifest grenzt den Auftrag ab, filtert aber keinen VS-Code-Projektupload; parallele Pakete nicht versehentlich als Teil dieses Auftrags behandeln. Gemeinsamer aktueller `app/Database/MigrationRunner.php` mit `migrateSelected()` erforderlich, auf dem Server lesend identisch bestätigt. Vorausgesetzt sind das vorhandene Angebotsworkflow-Schema und seine zusammengesetzten Mandantenindizes.

Vor Schemaausführung aktuelle Sicherung von Schema/Migrationsprotokoll und betroffenen Versandtabellen erstellen und Sicherungsnachweis festhalten. Auf dem Server im Projektverzeichnis mit PHP 8.5 zunächst ausschließlich Vorschau:

```sh
/opt/plesk/php/8.5/bin/php tools/offer-sales-notice-schema.php
```

Die getrennte, ausdrücklich auszulösende Installation lautet:

```sh
/opt/plesk/php/8.5/bin/php tools/offer-sales-notice-schema.php --apply
```

Der Installer führt ausschließlich Migration 393 aus: additive Tabelle `tenant_offer_sales_notice_batches`, keine Bestandsaktualisierung und keine Aktivierung. Gemeinsame Migrationssperre/Prüfsummen/Protokollierung; beide Datenbank-Sperrwartezeiten auf fünf Sekunden begrenzt. Bei Abweichung oder Sperre abbrechen und Ursache klären. Fremde Migrationen werden weder ausgeführt noch als erledigt markiert. Vorschau nach Ausführung wiederholen und Tabelle/Fremdschlüssel/Protokoll prüfen. Schema vor Aktivierung des neuen Formularversands installieren. Ein Dateiupload führt keine Migration aus. Neue Klassen vor ihren Aufrufern bereitstellen.

Das Paket installiert keinen Cronjob. `dispatchPending()` ist ein geprüfter Service-Einstieg für die spätere Einbindung; produktive Workeranbindung bleibt offen. Keine manuelle Statusrücksetzung zur Wiederholung ungewisser Nachrichten.

## Rückweg

Solange der neue HTTP-Weg unbenutzt bleibt, können ausschließlich die beiden geänderten Aufruferdateien auf ihre gesicherte Basis zurückgestellt werden. Die additive Tabelle und neuen Klassen können erhalten bleiben. Keine Datenbankrücksicherung und keine Löschung gespeicherter Pläne. Nach späterer Nutzung nicht auf eine alte Version zurückrollen, die markierte Kontaktversuche erneut als Benutzerbenachrichtigungen interpretiert; stattdessen den neuen Einstieg kontrolliert deaktivieren und Klärung/gespeicherte Nachweise erhalten. Mandantentrennung niemals umgehen.

## Nachweise und offene Abnahme

Isolierter Lauf `tests/tenant_offer_sales_dispatch_mariadb_test.php` mit synthetischen Daten, eigener MariaDB ohne Netzwerk/Event-Scheduler und Speichertransport erfolgreich. Tatsächliche Backend-Kette Formularwerte → Kunden-PDF-Versand → Archiv/Audit → Kontaktauftrag → Transport/Ergebnis/Historie geprüft. Zusätzlich 39 Standard- und 27 bearbeitete vollständige Mailvergleiche sowie bestehende Workflow-/Formulartests. Konkurrenz, Wiederholung, Rechte-/Konten-/Kontakt-/Postfachentzug über zweite Datenbankverbindung, Sysadmin, Präferenzen, unklarer Transport, fehlerhafte Ergebnisspeicherung, Wiederaufnahme ungestarteter Aufträge, spätere Kundenversandklärung, fehlende Queue-Tabelle und unveränderte historische Benutzeroutbox geprüft. Wiederholte additive Migration sowie ausgewählter Migrationslauf einschließlich schreibfreier Vorschau bestanden. Acht PHP-Syntaxprüfungen, CLI-Hilfe/ungültige Optionen und neun bytegleiche Formularvergleiche erfolgreich.

Sechs aktuelle Serverdateien vor Bereitstellung per SFTP GET mit strikter Hostschlüsselprüfung gelesen; Ausgangsstände identisch, vier neue Dateinamen ausgeschlossen. Referenzen und Endlauf: `/private/tmp/weconnect-sales-dispatch-2qm5zulv/evidence/`, insbesondere `native-sales-dispatch-final.log` und `server-comparison-final.json`. Wissensgraph in dieser Sitzung nicht erreichbar (Transport geschlossen), daher gezielte Dateilesung.

Bestehende View mit gemeinsamen UIkit-/Admin-/Designsystem-Assets und synthetischer Historie (gesendet/ungeklärt/Fehler) bei 1440 × 1000 und 390 × 844 visuell geprüft. Keine View-/CSS-/JS-Änderung, keine neue Assetversion erforderlich. **Unveränderte Bestandsabweichung:** Auf Mobil bleibt die fünfspaltige Historie horizontal überbreit, entgegen `_docs/grafik-und-designregeln.md`, Abschnitt „Tabellen und Listen“. Eine Karten-/Einspaltenlösung wäre die konforme Gestaltung, ist wegen des ausdrücklichen Bestandsschutzes aber separat zu beauftragen. Kein pauschaler Konformitätsnachweis. Diese Komponenten-Vorschau umfasst weder Editorinitialisierung noch produktive GET/POST-Abnahme.

Fortschreibung: Der Formularadapter ist inzwischen im lokalen Modus angeschlossen; aktueller Prüfstand und neu belegte Aktivierungsgrenzen unter [HTTP-Formularstand](angebotsversand-http-formular.md). Die folgenden Punkte dokumentieren die ursprüngliche Übergabe.

OP-008 bleibt offen mit konkreten nächsten Schritten:

- Bestehendes Kunden-PDF-HTTP-Formular ohne Workflow-/Layoutänderung anschließen; GET/POST, Weiterleitungen, Meldungen mit Ergebniszählern, offene Formulare und geladenen Zielstand abnehmen.
- Wiederaufnahme-Service in den vorhandenen Betriebsweg einbinden; Behandlung dauerhaft ungewisser Kundenbetreuernachrichten anhand belegter Transportnachweise festlegen. Bis dahin keine automatische Wiederholung und keine neue Klärungsoberfläche.
- Link-/Internversand und autorisierte reale Zustellung/Empfang/Archivprüfung separat abschließen. Dieses Paket sendet keine reale Nachricht.
- Mobile Historienabweichung sowie bereits dokumentierte Mail-Link-/Alternativtextabweichungen getrennt führen; Änderung erst nach konkreter Designfreigabe.
