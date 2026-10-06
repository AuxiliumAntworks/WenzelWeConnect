# Angebotsversand: Benutzerkopie im Mandanten-PDF-Backend

Stand 06.10.2026: isoliert fachlich geprüft und als abgegrenztes Paket für Nutzerupload vorbereitet. Keine Aktivierung, keine Echtmail, keine produktive Versandabnahme. Bestehendes Wenzel-Formular, Design und PDF-Layout bleiben unverändert.

## Verhalten

Nach bestätigtem und dauerhaft protokolliertem Kunden-PDF-Versand führt `TenantOfferDelivery` die bestehende optionale Benutzerkopie über `TenantOfferUserCopy` aus. Ziel ist die aktuelle E-Mail-Adresse des tatsächlichen Absendebenutzers. Persönliche Präferenz `notifications.offer_mail_copy`, Mandanteneinstellung `offer_mail_user_copy_enabled` und Betreffpräfix bleiben maßgeblich. Vor Aktivierung der mandanteneigenen Mailkonfiguration gelten die alten globalen Kopie-Einstellungen ausschließlich für den primären Wenzel-Mandanten. Andere Mandanten übernehmen diese privaten Altwerte nicht.

Die Kopie verwendet denselben vorbereiteten Absender, Antwortadresse, Nachrichteninhalt und exakt dieselben PDF-Bytes wie die Kundenmail. Kunden-CC, Kunden-BCC und Archiv-BCC werden nicht in die Kopie übernommen. Kein erneuter PDF-Aufbau, keine neue Freigabe, kein erneuter Kundenversand. Persönliches Microsoft-Postfach, seine aktuelle Freigabe/Identität, Benutzeraktivität und Angebotszugriff werden unmittelbar vor der Kopie in einer eigenen Transaktion erneut geprüft. Die bestätigte Sysadmin-Ausnahme für eigene Postfächer gilt weiterhin. Systemabsender bleiben ebenfalls unterstützt; kein Rückfall auf einen anderen Absender.

Die vorhandene Workflow-Audittabelle erhält zwei getrennte Ereignisse: `pdf.send.copy` reserviert genau einen Versuch je Kundenversand; `pdf.send.copy.result` enthält das Ergebnis `sent`, `skipped` oder `uncertain`. Reservierung vor externem Transport, kein automatischer Wiederholversand. Fehlendes Ergebnis nach einer Reservierung bedeutet ungeklärt, nicht versandfrei. Gespeichert werden Versandbezug, Empfänger/Betreff/Absender und Inhalts-/PDF-Hashes, keine Tokens, Mailinhalte oder PDF-Bytes. Deaktivierte Kopien und ungültige Benutzeradressen werden mit Grund protokolliert. Protokollfehler vor dem Transport verhindern die Kopie; Fehler nach dem Transport lassen den Versuch als ungeklärt bestehen.

Kundenversand, Archiv und Lead-Folge bleiben bei einem Kopiefehler bestätigt. `userCopyStatus()` liefert dem späteren vollständigen Formularanschluss den getrennten Ausgang. Der bestehende Benachrichtigungsversand läuft anschließend weiter. Eine Klärung eines ursprünglich ungewissen Kundenversands erzeugt keine nachträgliche Benutzerkopie; der Dienst rekonstruiert keine historischen Mailtexte. Wiederholte Hauptaufträge versenden weder Kundenmail noch Kopie erneut.

## Upload und Rückweg

Für dieses Delta **zwei Laufzeitdateien** in dieser Reihenfolge hochladen:

1. `app/Tenancy/TenantOfferUserCopy.php` – neuer Dienst.
2. `app/Tenancy/TenantOfferDelivery.php` – Anschluss nach bestätigtem Kundenversand.

Kumulativer Umfang und Hashes: `_manual/angebotsversand-backend-upload.json`, 46 Laufzeitdateien. Frühere Sender-/PDF-Voraussetzungen sind weiterhin erforderlich. Kein neues SQL, keine neue Betriebsfreigabe. Nutzer führt den Upload aus. Den Angebots-Pilot weiterhin nicht aktivieren.

Vorbereitungsabgleich: tatsächlicher Serverdienst `TenantOfferDelivery.php` und bestehende Referenz `OfferMailCopyService.php` wurden am 06.10.2026 im Plesk-Editor vollständig gelesen und ohne Speichern verlassen; beide stimmen mit der lokalen Ausgangsbasis überein. Vor späterem Upload zwischenzeitliche Serveränderungen beachten und den vorhandenen Versanddienst sichern. Rückweg: ausschließlich diesen Aufrufer auf seinen gesicherten Stand zurücknehmen; neue ungenutzte Klasse kann verbleiben. Keine Datenbank, Archive oder Versandbelege zurücksetzen. Bereits reservierte/ungeklärte Kopien niemals durch Löschen der Belege erneut versendbar machen.

## Nachweis und Grenzen

Isolierter Arbeitsstand: `/private/tmp/weconnect-offer-mail-form-x47h_bm1`, Protokolle und Ausgangshashes unter `evidence/`. Vier Testprogramme erfolgreich: `tenant_offer_user_copy_mariadb_test.php` (vollständige native Angebotsworkflow-Regression einschließlich persönlicher Absender und neuer Kopiefälle), `offer_mail_delivery_workflow_test.php`, `tenant_offer_mail_envelope_test.php`, `tenant_mail_prepared_transport_test.php`. Sieben PHP-Dateien syntaxgeprüft. Synthetische Datenbank und abgefangene Microsoft-/Mailtransporte; keine operative Datenänderung.

Nachgewiesen: persönliche und Systemabsender, Sysadmin ohne Mitgliedschaft/Einzelgrant, Ablehnung fremder Mandanten/Angebote, identische PDF-Bytes, ausschließlicher Kopieempfänger, persönliche/mandanteneigene/alte Wenzel-Einstellungen, aktuelle Opt-outs, Kontosperre und Postfachwiderruf während des Kundenversands, ungültige Adresse/Betreffpräfix, Wiederholschutz, Reservierungs-/Ergebnisfehler sowie unveränderter Erfolg der Kundenmail.

**Vor Aktivierung weiter offen:** vollständiges bestehendes Versandformular mit Absenderauswahl, HTML-Vorlagen, Editor, Signaturen, Kundenlinkvariablen und bestehender Rückkehransicht anbinden. Kopieergebnis und Kopiehistorie dort in den vorhandenen Mailverlauf einbinden; die neuen Belege sind bisher ausschließlich im Workflow-Audit und als Serviceergebnis verfügbar. Die vollständige HTML-Vorlagen-/Systemmail-Parität der Kopie gehört zu diesem Formularabgleich; dieses Paket übernimmt die bereits vorbereitete Backendnachricht unverändert. Persönliche Absender/Kopien im Link- und Internversand bleiben ein eigener offener Integrationspunkt. Produktive Empfangs-/Archivabnahme erst mit konkret autorisiertem Testfall.

Beim lesenden Formularabgleich wurde außerdem festgestellt: `OfferMailTemplateDataService::values()` ruft bereits beim Vorlagenaufbau `OfferPortalTokenService::url()` auf. Der Altweg kann dabei einen Kundenlink anlegen; der Mandantenpilot liefert dort bisher einen leeren Wert. Deshalb keine Umschaltung auf leere Portalvariablen, keinen Ersatz des Kundenlinks durch einen internen Verwaltungslink und keine ungefragte Anlage produktiver Links zum Testen. Bestehende Kundenlinkfunktion samt Mandanten-/Domainbindung vor Formularumschaltung vollständig erhalten und nachweisen.
