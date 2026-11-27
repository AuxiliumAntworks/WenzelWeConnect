# Dokument intern senden – eigener Versanddialog (Paket 2, 26.11.2026)

## Auftrag und Entscheidungen (Nutzer, 26.11.2026)

„Dokument intern senden“ erhält den Funktionsumfang von „Angebot intern senden“ (Wenzel-Mail-Dialog). Gilt für alle Mandanten (gemeinsamer Code, Mandantenweg der Kundendokumente).

- Eigene Versandseite `/system/documents/send-internal?id=…&tenant=…`.
- Absender: freigegebenes Microsoft-Postfach (Postfachfreigabe je Mandant, Sysadmin eigene Postfächer), sonst Systemadresse des Mandanten.
- An, CC und BCC über die gemeinsame Livesuche (`company-picker.js`), je Liste mehrere Personen. Auswählbar sind nur aktive Mandantenmitglieder, die das Dokument sehen **und** herunterladen dürfen. Keine freien Adressen.
- Reply-To änderbar. Archiv-BCC und „Kopie an mich“ kommen aus den Angebots-Maileinstellungen des Mandanten (`offer_mail_archive_bcc`, `offer_mail_user_copy_enabled`, `offer_mail_user_copy_subject_prefix`, persönliche Einstellung „Kopie von Angebotsmails“).
- Eine Mail an alle Empfänger. Inhalt: Nachricht, Button „Dokument im System öffnen“ und als Anhang das Anschreiben als PDF bzw. bei Uploads die Originaldatei.
- Vorbelegung fest wie bisher: Betreff des Dokuments und „Dokument zur internen Information.“. Es gibt keine neue Mailvorlage.
- Absender braucht „Kundendokument intern senden“ **und** „Kundendokument herunterladen“, sonst erscheint kein Button.
- Auf der Dokument-Detailseite ersetzt der Button „Intern senden“ das bisherige Formular in der Seitenspalte. Der Button „Intern senden“ auf der Bearbeitungsseite (Paket 1) speichert und öffnet jetzt diese Seite.

## Technik

- `App\Tenancy\TenantCustomerDocumentInternalMail`: Seitendaten in einer Lesemomentaufnahme und der Versand. Wiederverwendet werden `TenantOfferPersonalSender` und `TenantM365SenderAccess` (Absender), `TenantMailDelivery` (Systemadresse inkl. Archiv-BCC), `TenantCustomerDocumentOutput::internal()` (gleiche Datei wie beim Download) und der bestehende Mailtext der Dokumente (`TenantCustomerDocumentDelivery::body()`, jetzt öffentlich).
- Ablauf: signiertes Formular → Prüfung von Rechten, Empfängern und Dokumentstand in einer Transaktion → ein Versandbeleg mit Status `sending` in `tenant_document_deliveries` → Transport → `sent` bzw. `uncertain`. Es gibt keine automatische Wiederholung. Ein ungeklärter Versuch sperrt den nächsten internen Versand dieses Dokuments, bis er unter „Versandklärung“ geklärt ist. Ein wiederholter Abschick desselben Formulars sendet nicht erneut.
- Bei Microsoft-Versand (persönliches Postfach oder Mandanten-Graph-Absender) sind Anhänge auf 3 MB begrenzt. Größere Dateien bekommen vor dem Versand eine Fehlermeldung.
- Route: `app/Http/routes.php` (Mandantenblock der Dokumente), Controller `TenantCustomerDocumentInternalMailController`, View `app/Views/documents/send-internal.php`, Assets `public/assets/admin/document-internal-mail.{js,css}`.
- Migration `558_document_internal_mail_envelope.sql`: `recipient` wird auf 4000 Zeichen verlängert. Neue NULL-fähige Spalten für CC, BCC, Reply-To, Empfänger-IDs, Absenderpostfach, Absenderadresse, Anhangname und Anhang-SHA-256. Bestehende Werte bleiben unverändert.
- Alter Weg: Bereits geöffnete alte Formulare in der Seitenspalte werden weiterhin angenommen (Bestätigung über die vorhandene Wiederherstellung). Im Wenzel-Altpfad (Dokument-Mandantenweg nicht aktiviert) bleibt das alte Formular unverändert.

## Prüfungen (lokal, isolierte Arbeitskopie und eigene MariaDB)

- `tests/tenant_customer_document_completion_mariadb_test.php`: 194 Prüfungen grün, davon 20 neue (`tests/support/tenant_customer_document_internal_mail_cases.php`). Geprüft werden unter anderem: eine Mail mit An/CC, Reply-To, Archiv-BCC, Anhang mit exakten Bytes, Belegprüfsumme, Ereignis, Kopie an mich ohne CC/BCC, keine Doppelsendung, abgelehnte Empfänger und Absender ohne Download-Recht, gefälschte Formulare, geänderter Dokumentstand, ungeklärter Versand und Klärung, sowie kein Versand ohne gespeicherten Beleg.
- Mit `DOCUMENT_COMPLETION_HTTP=1`: 125 HTTP-Prüfungen über die echten Routen grün. Dazu gehören die neue Seite, Pflichtfeldfehler am Feld, die lokale Versandsperre (Eingaben bleiben erhalten), ein manipuliertes Formular (403), die Rechte, der Button auf der Detail- und Bearbeitungsseite und alte offene Formulare.
- Migration 558 läuft zweimal gegen die nachgebildete Produktivtabelle, die Bestandszeilen bleiben bitgleich. `php tools/migrate.php migrate --dry-run` erkennt sie.
- Statische Tests und Routentests liefern vorher und nachher identische Ergebnisse. Bereits vorher rot sind: `customer_document_tool_test`, `customer_document_send_action_test`, `monolith_growth_guard_test` und ein `device-request`-Befund in `router_declarative_permissions_test`.
- Sichtprüfung bei 1440 und 390 px (echter HTTP-Server): kein seitlicher Überlauf, Abschnitte als `wc-section`, Felder in `wc-form-grid`, Rücksprung „Zurück zum Dokument“ im Kopf, Hinzufügen und Entfernen weiterer Personen, Livesuche und Pflichtfeldfehler mit roter Markierung und Fokus. Nachweise: `_manual/nachweise/dokument-intern-senden-dialog-20261126/`.

## Offen / Grenzen

- Echter Versand (SMTP/Microsoft) ist lokal gesperrt und wurde nur mit einer Test-Attrappe geprüft. Die Abnahme im Zielsystem steht aus.
- Die 3-MB-Grenze für Microsoft-Versand ist nicht durchgängig getestet, weil lokal kein Graph-Transport verfügbar ist.
- Beim Fehlerfokus auf „An“ öffnet die gemeinsame Livesuche ihre Trefferliste. Die Meldung am Feld wird dadurch kurz überdeckt, ist aber auch oben auf der Seite sichtbar.
- Der Seitenkopf zeigt die Dachzeile „Angebote“. Das ist die bestehende zentrale Zuordnung für `/system/documents` und unverändert.
