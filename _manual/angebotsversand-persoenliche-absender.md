# Angebotsversand: persönliche Microsoft-Absender

Stand 06.10.2026: Kunden-PDF-Backend lokal fachlich geprüft und im Projektordner für Nutzerupload bereitgestellt. Keine produktive Aktivierung und keine vollständige Versandabnahme. Dieses Paket ändert keine Oberfläche, Vorlage, PDF-Darstellung oder bestehende Wenzel-Versandroute.

## Umfang

`TenantOfferDelivery::send()` nimmt optional das vorhandene Feld `sender_mailbox_id` entgegen. Fehlt das Feld vollständig, bleiben der bisherige Mandanten-Systemabsender und sein Wiederholungshash erhalten. Eine ausdrücklich übergebene leere, ungültige, fremde oder widerrufene Auswahl führt zum Fehler; sie fällt nie auf den Systemabsender zurück. Bestehende Oberflächen werden erst im folgenden Integrationsschritt mit den freigegebenen Optionen verbunden.

Bei persönlicher Auswahl prüft der Dienst zuerst Angebotsrecht, bisherigen Versandauftrag, technischen Mailstatus und Postfachfreigabe. Ein bereits gespeicherter identischer Auftrag liefert sein Ergebnis ohne Tokenabruf oder erneuten Versand. Ein anderes Postfach mit demselben Auftragsschlüssel ist ein Konflikt. Tokenvorbereitung erfolgt außerhalb der Datenbanktransaktion; anschließend prüft die gemeinsame Zugriffsklasse erneut. Nach PDF-Erzeugung werden Konto, Rolle, Mitgliedschaft, Postfachidentität, Freigabe und Microsoft-Senderechte innerhalb der Versandtransaktion gesperrt geprüft. Aktiver globaler Sysadmin darf eigene Verbindungen ohne Mandantenzuordnung verwenden; fremde persönliche Verbindungen bleiben ausgeschlossen.

Die Mail verwendet das ausgewählte Microsoft-Konto, nicht die System-OAuth-Verbindung. Absendername und Adresse stammen aus dessen Postfach. Antwortreihenfolge bleibt: ausdrücklich übergebene Antwortadresse, Postfachvorgabe, bestehende Einstellung `user`/`fixed`/`empty`. Alte globale Antwortvorgaben gelten vor deren Umstellung ausschließlich für Wenzel als primären Mandanten. CC/BCC, Mandanten-Archiv-BCC und die gebundenen PDF-Bytes bleiben erhalten. Benutzerkopien sind inzwischen im Kunden-PDF-Backend angebunden; Nachweis und verbleibender Formular-/HTML-Abgleich siehe `angebotsversand-benutzerkopie.md`.

Der dauerhafte Versandversuch, die zuletzt gewählte Postfach-ID und ein Vorbereitungsbeleg werden atomar geschrieben. Der Beleg `pdf.send.prepared` nutzt einen aus dem Auftrag abgeleiteten eigenen Auditschlüssel und enthält Originalauftrag, Versand-ID, Postfach-/Verbindungs-ID, Identitätshash, Absender und Antwortadresse. Keine Tokens oder Zugangsdaten. Bei Vorbereitungsfehlern werden Versandversuch, Präferenz und gegebenenfalls neu vorbereitete Archivdatei zurückgenommen. Bei unklarem Transportausgang bleibt der vorhandene Klärungsablauf wirksam; keine automatische Wiederholung.

## Upload und Voraussetzungen

Kumulativer Umfang: `_manual/angebotsversand-backend-upload.json`, jetzt 45 Laufzeitdateien. Wer die vorherigen Pakete vollständig hochgeladen hat, benötigt dieses **Delta aus zwei Dateien**, in dieser Reihenfolge:

1. `app/Tenancy/TenantOfferPersonalSender.php` – neuer Dienst.
2. `app/Tenancy/TenantOfferDelivery.php` – bestehender Kunden-PDF-Versanddienst.

Die bereits vorbereitete `app/Tenancy/TenantM365SenderAccess.php` ist erforderlich und im kumulativen Manifest enthalten. Sie wurde auf dem Server lesend hashgleich bestätigt. Ebenso wurden `TenantOfferDelivery.php` und die unveränderte Referenz `TenantOfferMailEnvelope.php` im Plesk-Editor abgeglichen. Kein Agenten-Upload. Vor Nutzerupload den vorhandenen Versanddienst sichern und zwischenzeitliche Serveränderungen berücksichtigen; Dienste vor Aufrufern übertragen.

Dieses Delta benötigt kein neues SQL. Die **separat vorbereitete** Tabelle `tenant_m365_sender_grants` muss vor der Nutzung persönlicher Absender installiert und der jeweilige Benutzer ausdrücklich freigegeben sein; Sysadmin-Ausnahme siehe oben. Installation und Verwaltung sind in `mandanten-postfachfreigaben.md` beschrieben. Der Upload dieses Deltas richtet weder Tabelle noch Freigaben ein und ändert keine Betriebsfreigaben. Den Angebots-Pilot nicht aktivieren.

Rückweg vor Aktivierung: ausschließlich den geänderten Versanddienst auf seinen gesicherten kompatiblen Stand zurücknehmen; der neue dann ungenutzte Dienst kann liegen bleiben. Keine Datenbank, Freigaben oder Archive zurücksetzen. Bereits gespeicherte persönliche Versandversuche/unklare Ergebnisse bleiben erhalten und müssen vor einer späteren Aktivierung des zurückgenommenen Pfads berücksichtigt werden. Nicht mit anderen Auftragsdaten erneut senden.

## Nachweise

Isolierter Arbeitsstand: `/private/tmp/weconnect-offer-sender-4krcaidn`; Prüfprotokolle und Basis-/Paketdateihashes unter `evidence/`. Sieben erfolgreiche Testprogramme:

- `tenant_offer_personal_sender_mariadb_test.php`: vollständiger vorhandener Angebotsworkflow plus neue persönliche Senderfälle. Native isolierte MariaDB; tatsächliche Senderdienste, Transaktionen, Archive, Wiederholschutz und Folgenachweise. Microsoft-Token und ausgewählter Graph-Transport an der externen Grenze abgefangen. Widerruf während Token-/PDF-Vorbereitung, Identitätswechsel trotz neuer Freigabe, Kontosperre, falscher Mandant/Fremdpostfach, Sysadmin/Rollenentzug, atomarer Auditfehler, Antwortmodi, unveränderte PDF-Bytes und sent/uncertain-Wiederholung nachgewiesen.
- `tenant_m365_sender_grants_mariadb_test.php`: bestehende Verwaltungs-/Zugriffsregression einschließlich Shared-Scope und Sperr-/Widerrufsprüfungen.
- `tenant_offer_mail_envelope_test.php`, `tenant_mail_prepared_transport_test.php`, `m365_mailbox_selection_test.php`, `offer_mail_delivery_workflow_test.php`, `graph_client_mail_transport_test.php`: Zusatzadressen, Transportauswahl, alte Auswahl-/Versandabläufe und vorhandener Graph-Nachrichtenaufbau.

Fünf geänderte/neue PHP-Dateien syntaxgeprüft. Testdatenbanken entfernt, eigens gestartete MariaDB beendet. Kein tatsächlicher Microsoft-Aufruf, keine Mail, keine produktive Datenänderung. Kein visueller Neuvergleich erforderlich für dieses reine Backenddelta; keine produktive UI-/PDF-/Fachabnahme daraus ableiten.

## Offen vor Abschluss

1. Bestehende vollständige Absenderauswahl und Versandformulare mit den zulässigen Optionen verbinden; Eingaben, Vorlagen, Antwortvorgaben und offene Formulare erhalten. Keine reduzierte Pilotoberfläche aktivieren.
2. Die lokal geprüfte Benutzerkopie in den vollständigen Formular-/HTML-Abgleich und den vorhandenen Mailverlauf aufnehmen; Backendintegration siehe `angebotsversand-benutzerkopie.md`.
3. Persönliche Absender und vorhandene Zusatzadressen im Kundenlink-/Internversand vollständig abgleichen und anbinden.
4. Tatsächliche Schemabereitstellung/Postfachfreigaben separat nachweisen; nach Nutzerupload Zielsystem prüfen. Erst nach Gesamtparität konkret autorisierte produktive Empfangs-/Archivabnahme und Aktivierung.
