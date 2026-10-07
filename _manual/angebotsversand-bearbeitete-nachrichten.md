# Angebote: bearbeitete Mailtexte

Stand 06.10.2026: Ergänzung zur HTML-Mailvorbereitung. Getrennte Nachweise für Standardtexte und tatsächlich bearbeitete Nachrichten. Bestehende HTTP-Formulare, Versandtransaktionen und Produktivfreigaben bleiben unverändert.

## Verhalten

`TenantOfferMailHtml::submitted(actor, tenant, offerId, mode, input)` verarbeitet `subject` und `body` im frischen autorisierten Lesestand. Der Betreff wird wie im produktiven `OfferMailRequestService` nur getrimmt, nicht erneut mit Variablen belegt. Der Nachrichtentext bleibt Klartext, HTML oder Editor-Inhalt und verwendet den bestehenden Renderer samt Signatur, Versandkennzeichnung, Fußzeile und Mailrahmen. Leere Nachrichtentexte und bereits eingebettete Signaturen behalten ihre Bedeutung.

Die eingereichte Nachricht ersetzt die Formularvorgaben. Ein inzwischen entfernter Kundenlink in der unbenutzten Vorlage verlangt kein zusätzliches Recht. Eine bereits eingebettete Signatur unterdrückt nach der bestehenden `w-mail-signature`-Regel die allgemeine Signatur; deren unbenutzter Text verlangt ebenfalls kein Linkrecht. Tatsächlich ausgegebene Portalvariablen benötigen weiter `customer_link.open` zusätzlich zum Versandrecht.

`TenantOfferMailLinks` prüft auch ausgeschriebene Kundenlinks im finalen Betreff und HTML, einschließlich HTML-Attributen, HTML-Entities, relativer Downloadlinks und URL-kodiertem Parameternamen. Der Link muss aktuell registriert, aktiv und dem Nachrichtenmandanten zugeordnet sein. Für das verlinkte Angebot wird das aktuelle Kundenlinkrecht geprüft. Es werden keine Links erzeugt, ausgetauscht oder stillschweigend entfernt. Andere gewöhnliche URLs ohne das Angebots-Tokenformat sind davon nicht betroffen.

## Nachweise und Grenzen

Die fünf produktiven Dateien `OfferMailRequestService`, `OfferMailSendService`, `TenantOfferDelivery`, `TenantOfferMailPreparation` und `TenantOfferMailHtml` wurden über den Plesk-Dateieditor ausschließlich gelesen. Die initiale Basis war identisch. Beim Schlussvergleich enthielt `TenantOfferMailPreparation` bereits die parallel ergänzten Telefonvariablen. Diese wurden mit dem zugehörigen Paket in die isolierte Prüfung übernommen und erhalten.

Native MariaDB-Testinstanz ausschließlich über lokalen Socket, ohne Netzwerk/Events; synthetische Datensätze. `tests/tenant_offer_mail_edited_mariadb_test.php` führt die bestehende Kette mit 39 Standardmailvergleichen und zusätzlich 27 vollständigen Vergleichen bearbeiteter Mails aus (neun Inhalte × drei Versandarten). Die Referenz übergibt Nachrichten ausschließlich an einen Speicheradapter. Betreff, vollständiger Body und HTML-Kennzeichen werden verglichen; Tabellen und Schemata bleiben bei der neuen Aufbereitung unverändert.

Zusätzlich: entfernte Vorlagenlinks, alle acht Portal-Aliasse, ausgeschriebene/relative/HTML-kodierte Links, zwischen zwei Aufrufen über eine zweite Datenbankverbindung festgeschriebener Konto-/Linkwiderruf, Tokenwechsel, Versandrechte, Mitgliedschaft, falscher Mandant/Host, Sysadmin ohne Mitgliedschaft, Kontosperre und Rollenentzug. Kein echtes Mail, keine operative Angebotsänderung. Die Telefonvariablen-Prüfungen laufen ebenfalls in der isolierten Kopie.

Eine bearbeitete Editor-Mail mit Überschrift, Liste, persönlichem Signaturblock, allgemeiner Signatur, Logos und Fußzeile wurde vollständig vor/nach verglichen: Desktop 1440 × 1000 und Mobil 390 × 844, identische Screenshots, kein horizontaler Überlauf. Die gemeinsamen Bestandsrenderer bleiben unverändert. Bekannte Textlink-/Editor-/Alternativtextgrenzen aus `angebotsversand-html.md` gelten weiter; keine neue Designabnahme oder Outlook-Abnahme behauptet.

Nachweise: `/private/tmp/weconnect-mail-edited-exhsqm33/evidence/`.

## Upload und Rückweg

Nach bestandenen Prüfungen liegen drei Laufzeitdateien im Projektordner bereit, zusammen hochzuladen:

1. `app/Tenancy/TenantOfferMailLinks.php` (neu)
2. `app/Tenancy/TenantOfferMailPreparation.php`
3. `app/Tenancy/TenantOfferMailHtml.php`

Voraussetzung sind die bisherigen Angebotspakete und die parallelen Telefonvariablen gemäß `_manual/user-telefonvariablen-upload.json`. Dessen ältere `TenantOfferMailPreparation.php` darf den hier zusammengeführten Stand nicht überschreiben. Die kumulative Liste `_manual/angebotsversand-backend-upload.json` führt die aktuellen Hashes. Der Nutzer startet den Upload. Keine Migration, keine Aktivierung, kein Transporttest in Produktion.

Rückweg: beide geänderten Bestandsdateien gemeinsam zur gesicherten aktuellen Basis einschließlich Telefonvariablen zurücknehmen, nach Abgleich zwischenzeitlicher Änderungen. Der unbenutzte neue Linkprüfer kann verbleiben. Keine Datenbank-Rücksicherung.

## Offen – OP-008/OP-009

Diese Aufbereitung ist noch kein Versandauftrag und keine dauerhafte Versandberechtigung. Sie ist nicht an die vorhandenen HTTP-Formulare oder `TenantOfferDelivery::send()` angeschlossen. Die produktive Versandabsicherung ist damit noch nicht abgeschlossen.

Als nächster vollständiger Schritt muss der tatsächlich eingereichte Nachrichtentext an den bestehenden Versandablauf angebunden und unmittelbar vor der Transportübergabe gemeinsam mit dem gültigen Angebots-/PDF-Stand, Absender, Empfängern und aktuellen Rechten erneut gebunden/geprüft werden. Änderungen während PDF-Erzeugung oder Microsoft-Tokenbeschaffung, Wiederholschutz und gespeicherte Versandnachweise sind dabei abzudecken. Ein zuvor erzeugtes HTML-Array darf nicht als Ersatz für diese Prüfung gelten. Link- und interner Versand samt Nebenwirkungen bleiben Teil dieser ausstehenden Integration. Abschluss: isolierter vollständiger Versand-/Archiv-/Kopientest und anschließend gesonderte autorisierte Zielsystemabnahme.

## Ergänzung 06.10.2026 – Kunden-PDF-Transport

Der separat aufrufbare `sendComposed()`-Einstieg bindet bearbeitete HTML-Nachrichten jetzt an den echten Kunden-PDF-Versand einschließlich letzter Rechte-/PDF-/Absenderprüfung und Wiederholschutz. Lokal geprüft und bereitgestellt; bestehender `send()`- und HTTP-Einstieg unverändert. Link-/interner Versand und Formularanschluss bleiben offen. Aktueller Uploadumfang und Nachweise: `angebotsversand-transportbindung.md`.
