# Angebote: bestehendes PDF-Mailformular anbinden

Stand 06.10.2026: Formularwerte, signierte Übernahme der Eingaben und Historienaufbereitung lokal geprüft und für Nutzerupload vorbereitet. **Der HTTP-Controller bleibt unverändert.** Der Anschluss an den neuen Versanddienst ist wegen der unten belegten Abweichung bei Kundenbetreuerinformationen noch nicht freigegeben. Keine Aktivierung, Migration oder echte Mail.


**Fortschreibung 06.10.2026:** Kontaktversand und lokale HTTP-Formularanbindung inzwischen geprüft und bereitgestellt. Der frühere Kontaktparitätsblocker ist lokal behoben. Weitere konkrete Aktivierungsgrenzen (Versandstatus/Datum, Erinnerungen, Lead/Kalender, Folgefehler und Bestandsdetailansicht) sind verbindlich in [HTTP-Formularstand](angebotsversand-http-formular.md) geführt. Keine produktive Umschaltung.

## Vorbereiteter Umfang

`TenantOfferMailPageData` erfasst die vorhandenen Formularwerte zusammenhängend in einem autorisierten, lesenden Datenbankstand: Unternehmen/Ansprechpartner, Empfänger/CC, zulässige persönliche Absender, ursprüngliche Auswahlreihenfolge, Betreff/Nachricht, Antwortadresse, Archiv-BCC, Versandweg und Benutzerkopie-Einstellungen. Derselbe Stand liefert den signierten Angebotsfingerabdruck. Der bestehende eigenständige Aufruf von `TenantOfferMailParties::data()` bleibt kompatibel; nur der neue Aufruf `inSnapshot()` benötigt den passenden internen Mail-Lesekontext.

`TenantOfferMailForm` bindet das Formular an Akteur, Mandant, Angebot, Arbeitsbereich, Angebotsstand und eindeutigen Versandauftrag. Es übersetzt das bestehende Feld `to_email` für den Versanddienst und erhält Betreff, Nachricht, CC/BCC, Antwortadresse und Absenderauswahl. Manipulierte, abgelaufene oder nach einem Mandantenwechsel eingereichte Formulare werden abgewiesen. Anmeldung, CSRF und Rollenansicht bleiben zusätzlich Aufgabe des später anzuschließenden Controllers. Dieser Baustein ersetzt keine HTTP-Sicherheitsprüfung.

`TenantOfferMailHistory` erhält die alten Mailprotokolle mit damaligen Empfängern/Absendern/Antwortadressen und ergänzt gespeicherte Kunden-PDF-Versandversuche sowie tatsächlich versuchte Benutzerkopien. Ein neuer zusammengesetzter Versandauftrag speichert Absender und Antwortadresse im bereits vorhandenen vorbereiteten Audit. Fehlende historische Werte werden nicht aus heutigen Einstellungen erfunden. Nach Präferenz übersprungene Kopien werden nicht als fehlgeschlagene Nachrichten dargestellt. Die weitere Zusammenführung von Link-/internem Versand und Kundenbetreuerinformationen gehört zu deren noch offenem Anschluss.

Die bestehende View `offers/send-mail` erhält zwei unsichtbare signierte Felder, wenn die neue Aufbereitung ausdrücklich übergeben wird. Ohne diese Daten bleibt die Bestandsausgabe unverändert.

## Ausdrücklich genehmigte sichtbare Ergänzung

Der Nutzer hat am 06.10.2026 ausdrücklich zugestimmt: In derselben fünfspaltigen Versandhistorie bei unklarem Transportausgang **„ungeklärt“** und **„Versand klären“** anzeigen. Der Link führt zum vorhandenen Klärungsablauf und wird nur mit aktuellem Klärungsrecht beziehungsweise globalem Sysadmin-Zugriff vorbereitet. Die HTTP-Verzweigung für diesen Link bleibt zusammen mit dem Formularanschluss zurückgestellt; die Ergänzung ist noch nicht im produktiven Formular aktiv. Normale Statusbeschriftungen, Felder, Reihenfolge, Layout, Editorattribute und Buttons bleiben erhalten.

## Nachweise

- Produktive Quellen `OfferMailController`, `OfferMailPageService`, `TenantOfferOperationController`, `TenantOfferDelivery`, `TenantOfferMailParties`, `offers/send-mail` sowie `OfferSalesNotificationService` lesend erfasst, zur lokalen Basis identisch. Die drei geänderten Bestandsdateien vor Bereitstellung nochmals unverändert gelesen.
- `tenant_offer_mail_form_mariadb_test.php`: echte isolierte MariaDB, synthetische Daten, vollständige bestehende Workflow-/Versandkette sowie 39 Standard- und 27 bearbeitete Mailvergleiche. Neue Formulardaten → signierte Feldübernahme → echter zusammengesetzter Versanddienst → Speichertransport → Archiv/Audit → Historie nach erneutem Laden. Wiederholschutz, veraltete/manipulierte/abgelaufene Formulare, fremder Akteur/Mandant/Datensatz, Arbeitsbereichswechsel und fehlendes Recht geprüft. Klärungslink mit aktuellem Recht, nach Rechteentzug und mit Sysadmin geprüft.
- `tenant_offer_mail_parties_mariadb_test.php`: bestehende Absender-/Empfängeraufrufe einschließlich Rechte, Sysadmin, Entzug, fehlenden Postfächern und ursprünglicher Auswahl-/CC-Regeln erfolgreich; keine OAuth-Aufrufe, Migrationen oder GET-Schreibvorgänge.
- `tenant_offer_mail_form_view_test.php`: neun bytegleiche Bestandsvergleiche über PDF-/Link-/internes Formular und befüllte/leere/Fehlerzustände, nur zusätzliche versteckte Felder herausgerechnet. Ohne neue Formulardaten vollständige unveränderte Ausgabe. Fünf Spalten, genehmigter Status/Link und HTML-Escaping geprüft.
- 13 PHP-Syntaxprüfungen bestanden. Desktop 1440 × 1000 und Mobil 390 × 844: pixelgleiche Vorher-/Nachher-Bilder der normalen Formularfläche, zusätzliche Sichtprüfung leerer Felder, langer Firmen-/Postfachnamen sowie „ungeklärt“. CC/BCC-Eingabekanten und Höhen auf Desktop identisch. Mobil kein Seitenüberlauf; vorhandene breite Historientabelle bleibt im bestehenden horizontal scrollbaren Container.

Browsernachweis in einer synthetischen Komponenten-Vorschau mit bestehenden lokalen CSS-/UIkit-Dateien. Globaler Seitenrahmen, Initialisierung des Rich-Editors, echter HTTP-POST und Produktivdarstellung sind damit **nicht** abgenommen. Bestehende Editorwahl/Attribute wurden nicht geändert. Keine ungefragten Änderungen an operativen Angeboten.

Nachweise: `/private/tmp/weconnect-mail-form-o2g7xr70/evidence/`; Endläufe `native-form-release.log`, `parties-regression-final.log`, `view-parity.log` und `lint.log`.

## Belegter Blocker vor HTTP-Anschluss – OP-008

Der tatsächlich ausgelieferte `OfferSalesNotificationService` verwendet aktive `wenzel_contacts` aus `offer_contact_assignments` mit `assignment_role='sales'`. Dafür ist kein Benutzerkonto notwendig. Er berücksichtigt TO, CC und BCC als bereits informierte Empfänger, Kontaktpräferenzen, die bisherigen Vorlagen samt HTML/Signatur/Fußzeile, den ursprünglichen Absender und konkrete Ergebniszähler für die bestehende Angebotsansicht.

Der vorbereitete `TenantOfferSentNotification` verwendet stattdessen `tenant_offer_assignments.user_id` mit aktiver Benutzer-Mitgliedschaft, berücksichtigt bislang nur die direkte Kundenadresse und erzeugt einen anderen Benachrichtigungstext über den Mandanten-Systemtransport. Ein unmittelbarer Controllerwechsel würde deshalb Empfänger und Inhalte verändern. Der bereits begonnene Controllerentwurf wurde nicht übernommen; produktiver Controller und Routing sind unverändert.

Nächster notwendiger Schritt: die vorhandene kontaktbezogene Kundenbetreuerinformation einschließlich Kontakte ohne Konto, TO/CC/BCC-Deduplizierung, Präferenzen, Vorlagen, Absender, Protokoll und Ergebniszählern mandantengebunden erhalten. Dafür keinen Benutzer/Mandantengrant automatisch anlegen und keinen heutigen Kontakt als historischen Empfänger rekonstruieren. Anschließend HTTP-GET/POST, bestehende Fehler-/Freigabezustände, Weiterleitungen und Klärungslink gemeinsam nachweisen. Link-/interner Versand und produktive Abnahme bleiben gesondert offen.

## Upload und Rückweg

Sechs Laufzeitdateien, zusammen mit den bisherigen Angebotspaketen:

1. `app/Tenancy/TenantOfferMailParties.php`
2. `app/Tenancy/TenantOfferMailForm.php` (neu)
3. `app/Tenancy/TenantOfferMailHistory.php` (neu)
4. `app/Tenancy/TenantOfferMailPageData.php` (neu)
5. `app/Tenancy/TenantOfferDelivery.php`
6. `app/Views/offers/send-mail.php`

Kumulative Hashliste: `angebotsversand-backend-upload.json`. Upload startet der Nutzer. Keine Migration oder Aktivierung; nicht als vollständige Formularumschaltung behandeln. Vor Upload die drei geänderten Bestandsdateien sichern. Rückweg: diese drei nach Abgleich zwischenzeitlicher Änderungen gemeinsam zurücknehmen; unbenutzte neue Hilfsklassen können verbleiben. Vorhandene Audit-/Versanddaten erhalten, keine Datenbank-Rücksicherung.
