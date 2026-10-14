# Angebote: bestehendes Kunden-PDF-Mailformular im lokalen Mandantenmodus

Stand 06.10.2026: vier Laufzeitdateien samt fünf Testdateien im normalen Projektordner bereitgestellt. Isolierte Prüfung erfolgreich; Server ausschließlich lesend verglichen. **Keine produktive Aktivierung, kein Upload, keine Migration und kein Echtversand durch den Agenten.**

## Anschluss und unveränderter Bestand

Der vorhandene GET/POST-Pfad `/system/offers/send-mail` verwendet innerhalb des bereits ausschließlich lokalen `OfferReadMode` nun `TenantOfferMailController`. Der Controller rendert die unveränderte View `offers/send-mail` mit der vorbereiteten Absender-/Empfänger-/Vorlagen-/Historienaufbereitung. Kein neues Layout, kein neuer Editor, keine neue Route oder neue Betriebsfreigabe. Bei ausgeschaltetem Modus laufen GET und POST einschließlich bereits offener Bestandsformulare unverändert über den bisherigen Controller. `APP_ENV` und `TENANT_OFFER_READS` werden nicht verändert.

`TenantOfferMailSubmission` prüft die signierten Formularbindungen und übergibt die vorhandenen Mailfelder an `sendComposed()`. Anmeldung, bisheriges `offers.mail`, Rollenansicht/Impersonation, CSRF und aktueller Arbeitsmandant bleiben wirksam. Der Datenbankdienst prüft zusätzlich die aktuellen Aktions-/Objekt-/Absenderrechte. Das Formular bindet Akteur, Mandant, Angebot, Arbeitsbereich, Inhalt und Versandauftrag. Keine neue Signatur für alte ungebundene Eingaben erfinden. Ungültige oder überholte Formulare werden ohne Transport abgewiesen.

`TenantOfferMailResult` liest den gespeicherten Versuch samt Kundenbetreuer- und Benutzerkopieergebnis erneut mandanten-/akteurgebunden. Bestätigter Versand führt wie bisher zur Angebotsansicht mit den bisherigen Erfolgs-, Archiv- und Kundenbetreuerzählern; bekannte Nichtzustellung verwendet `mail_error`. Ein unklarer Transport führt zum Mailformular mit gespeichertem „ungeklärt“, ohne falsche Erfolgs- oder Nichtzustellungsbehauptung. Wiederholtes Absenden desselben Formulars erzeugt keine zweite Mail und verwendet gespeicherte Ergebnisse. Eine fehlende Benachrichtigungstabelle lässt einen bestätigten Versand als solchen erkennbar und kennzeichnet den Folgefehler.

Der genehmigte Klärungslink öffnet den bereits vorhandenen Klärungsablauf. Versuch, Angebot, Mandant, Klärungszustand und aktuelles Recht werden geprüft. Dessen Ergebnisansicht bleibt erhalten. Der alte reduzierte Klartext-Composer wird auf Klärungsseiten nicht erneut angeboten; POST auf Klärungs-/Ergebnis-GET-URLs kann die neue signierte Formularbindung nicht umgehen. Der gesonderte POST-Endpunkt der Klärung bleibt unverändert.

## Nachweise

- Zwölf aktuelle Serverquellen per SFTP GET mit strikter Hostschlüsselprüfung aufgenommen und vor Übernahme erneut mit der Ausgangsbasis identisch verglichen; drei neue Klassennamen ausgeschlossen. Keine Serveränderung.
- `tests/tenant_offer_mail_controller_test.php`: tatsächlicher Router und neue/bestehende Controller, bestehende vollständige View-Auswahl, POST/303-Ziel, CSRF/Login/RBAC/Rollenansicht, Kontext-/Signatur-/Methodenprüfung, fehlende Freigabe, genehmigter Klärungsweg und dessen Ergebnis, kein alter POST-Ausweichweg, unveränderte Legacy-Verzweigung. Datenbank-/Authentifizierungsdienste sind in diesem Verdrahtungstest Testdoubles.
- `tests/tenant_offer_mail_submission_mariadb_test.php`: native isolierte MariaDB mit synthetischen Daten; echte Formulardaten, Signaturprüfung, Versanddienst, gespeicherter PDF-/Archiv-/Auditstand und neu geladene Historie. Transport/OAuth ausschließlich Testdoubles. Gespeicherte Rückmeldungen, Replay, fehlende Queue, unklare/fehlgeschlagene Versuche, Mandantengrenzen und Rechteentzug geprüft. Vollständige bisherige Workflowkette einschließlich 39 Standard- und 27 bearbeiteter Mailvergleiche sowie Kontaktversand-/Wiederaufnahmeprüfungen erfolgreich.
- Vorhandene Freigabe-GET-/POST-Controllerregressionen erfolgreich; neun bytegleiche Formularvergleiche und neun PHP-Syntaxprüfungen bestanden.
- Ein überholter Portal-Kontexttest erwartete noch entfernte Editor.js-Linkziele. An die ausdrücklich beauftragte parallele Funktion aus `editor-variablen-links.md` angepasst: sichere autorisierte Links müssen jetzt erhalten bleiben. Die Offenlegungs- und Mandantengrenzen bleiben geprüft; keine Runtime-Datei dieses Parallelpakets geändert.
- Echter neuer Controller plus unveränderte View mit synthetischem PageData-/Auth-Adapter im lokalen Browser geprüft: Desktop 1440 × 1000, Mobil 390 × 844, lange Bezeichnungen, ausgewähltes/fehlendes Postfach, leere Felder und unklarer Status/Klärungslink. CC/BCC oben pixelgleich bei 462,34375 px, jeweils 44 px Höhe. Vorhandene UIkit-/Admin-/Designsystem-Komponenten verwendet. Keine CSS-/JS-/View-Änderung, daher keine neue Assetversion. Der globale produktive Rahmen, Editorinitialisierung und reale Browser-POST-Kette sind damit nicht abgenommen.

Nachweise: `/private/tmp/weconnect-mail-http-y0pa61gy/evidence/`, insbesondere `native-submission-final.log`, `lint.log` und `server-comparison-final.json`. Wissensgraph nicht erreichbar; gezielte Dateilesung verwendet.

## Vor Aktivierung offen – OP-008

Die lokale Formularanbindung ist **keine Freigabe zur produktiven Angebotsumschaltung**. Der aktuelle Serverabgleich zeigt weitere konkrete Bestandsunterschiede:

1. **Lokal erledigt im Folgepaket, produktiv noch nicht aktiviert:** Status-/Datums- und Erinnerungsparität einschließlich Wiederholversand mit erhaltener PDF-Bindung nachgewiesen; siehe `angebotsversand-status-erinnerungen.md`. Ursprünglicher Befund: `OfferDeliveryStatusService::markDelivered()` erhält den Status `accepted`, setzt Versand-/Zustelldatum mit `COALESCE` und plant `OfferReminderScheduleService`. Der neue Backendweg setzt bisher `sent`, erneuert `sent_at` und weist die Erinnerungsplanung nicht gleichwertig nach. Status-/Datums- und Erinnerungsparität mit synthetischen Bestandsfällen herstellen.
2. `LeadOfferMailEventService` übernimmt den tatsächlichen Mailbetreff, erzeugt das Ereignis `offer_mail` mit bestehendem Beschreibungstext, ruft Kundenaktivitätsbenachrichtigung und persönlichen Kalendersync auf. `TenantOfferSentLead` erzeugt bisher ein anders beschriebenes `tenant_offer_delivery`-Ereignis ohne diese nachgewiesenen Folgeaktionen. Sichtbare Inhalte und Folgeaktionen unter Beibehaltung des Wiederholschutzes angleichen; keine historischen Ereignisse umschreiben.
3. **Backend inzwischen lokal geprüft; Zielansicht und Produktivabnahme offen:** `angebotsversand-nachbereitung.md`. Ursprünglicher Befund: Die bestätigte Versandnachbereitung behandelt Archiv-/Folgefehler im Bestand getrennt vom bereits erfolgreichen Mailtransport. Der neue Weg kann nach bestätigter Transportübergabe bei einem Archiv-/Leadfehler noch `uncertain` melden. Dies vor Aktivierung gegen den Bestandsablauf abgleichen, ohne ungewisse Transportausgänge automatisch zu wiederholen.
4. Die lokale Angebotsdetailroute rendert weiterhin `tenancy/offer-detail`, nicht die volle produktive `offers/show`-Ansicht mit den bisherigen Rückmeldungen. Die Rückleitungsparameter sind jetzt erhalten; vollständige sichtbare Meldungen und Bestandsdetailansicht bleiben vor Umschaltung nachzuweisen. Keine reduzierte Ansicht produktiv aktivieren.
5. Globalen Seitenrahmen/Editorinitialisierung, echten Browser-GET/POST/Weiterleitung, offene Formulare beim späteren Wechsel, tatsächliche geladenen Assets, autorisierte reale Zustellung/Empfang und Archivabnahme im Zielsystem nachweisen. Der unveränderte ausgeschaltete Legacy-Weg schützt heute offene produktive Formulare; er ist kein Nachweis für deren Übergang bei späterer Aktivierung.
6. Kontakt-Workeranbindung und Umgang mit ungewissen Kundenbetreuerinformationen sowie Link-/Internversand bleiben entsprechend den vorherigen Unterlagen offen. Migration 393 aus dem vorausgehenden Paket vor Nutzung nachweisen.

Bestandsabweichungen der Darstellung bleiben erfasst: mobile Historientabelle horizontal überbreit (`grafik-und-designregeln.md`, „Tabellen und Listen“); bestehende breite Formularfelder weichen vom heutigen Zweispaltenmuster ab. Keine Neugestaltung im Backendauftrag. Die bereits dokumentierten Mail-Link-/Alternativtextpunkte bleiben separat; der frühere entfernte Editorlink ist durch das beauftragte Parallelpaket inzwischen behoben.

**Nächster fachlicher Schritt (aktualisiert):** Fehler nach bestätigtem Kundenversand getrennt behandeln sowie Lead-/Kalenderfolgen am realen Bestand angleichen. Status/Versanddatum und Erinnerungsplanung sind im Folgepaket lokal nachgewiesen. Danach vollständige Zielansicht/HTTP-Abnahme; bis dahin keine Aktivierung.

## Upload und Rückweg

Vier Dateien in dieser Reihenfolge zusammen mit den bisherigen Paketabhängigkeiten:

1. `app/Tenancy/TenantOfferMailResult.php` (neu)
2. `app/Tenancy/TenantOfferMailSubmission.php` (neu)
3. `app/Http/Controller/TenantOfferMailController.php` (neu)
4. `app/Http/Controller/TenantOfferOperationController.php`

Kumulative Hashliste: `angebotsversand-backend-upload.json`. Nutzer startet Upload. Dieses Delta hat keine neue Migration; kumulativ bleibt Migration 393 aus dem vorherigen Paket erforderlich. Keine `.env`-Änderung und keine Aktivierung vornehmen. Vor Upload den bestehenden OperationController sichern und Änderungen anderer Pakete abgleichen; ein Projektupload kann auch parallele Änderungen einschließen.

Rückweg vor Aktivierung: den einen geänderten Controller gezielt auf die gesicherte kompatible Basis zurücknehmen. Neue unbenutzte Klassen und additive Daten bleiben erhalten. Keine Datenbankrücksicherung, keine Löschung von Versandnachweisen. Den lokalen Pilotcontroller nicht als produktiven Ersatzweg verwenden. Bereits verwendete Kontakt-Versanddaten weiterhin mit der dafür vorgesehenen neuen Queue-/Klärungslogik behandeln.
