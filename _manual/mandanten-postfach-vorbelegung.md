# Mandantenbezogene Absender-Vorbelegung

Nutzerauftrag und Prioritätsentscheidung vom 09.10.2026. Lokal geprüft und zum Nutzerupload bereitgestellt; noch nicht hochgeladen oder produktiv abgenommen.

## Regel und Geltungsbereich

Die automatische Microsoft-Absenderauswahl bevorzugt innerhalb der bereits zulässigen Postfächer:

1. Persönliches Postfach mit passender Mandanten-Maildomain.
2. Exakte System-Absenderadresse des Mandanten.
3. Anderes passendes Mandantenpostfach.
4. Bisherige zulässige Auswahl, wenn kein passendes Postfach vorhanden ist.

Innerhalb derselben Priorität bleibt die vorhandene zuletzt-/Standard-/erste-Auswahl erhalten. Eine ausdrücklich gewählte zulässige Adresse hat für den Versand weiterhin Vorrang, auch aus einem schon geöffneten Formular. Sie verdrängt beim nächsten automatischen Vorschlag kein besser passendes Mandantenpostfach. Die bestehende globale Letztverwendung wird nicht migriert.

`TenantSenderPreference` wird von `M365SenderService`, `LeadMailSenderService` und `TenantOfferMailParties` verwendet. Der klassische Angebotsdialog übergibt zusätzlich den Mandanten des Angebots. Expliziter Datensatzmandant geht vor dem bestehenden Mailvorgangskontext; Legacy-Vorgänge behalten ihren bisherigen Eigentümer. Ein offener anderer Arbeitsbereich ordnet sie nicht um. Die Auswahl eines gelesenen Outlook-Postfachs und fest konfigurierte Systemtransporte bleiben unverändert.

## Konfiguration und Rechte

Identität: `tenant_mail_settings.values_json.from_email` sowie die Domain der Unternehmens-Zentraladresse aus `tenant_company_contacts.central_json.email`. Vor Aktivierung der Mailprofile kann nur deren bisheriger Eigentümer seine globale Einstellung `offer_mail_from_email` verwenden. Ohne zuordenbare Konfiguration bleibt die bestehende zulässige Auswahl erhalten. Domains werden exakt und ohne Beachtung der Groß-/Kleinschreibung verglichen; Microsoft-Anmeldename, Teilstrings und ähnliche Domains sind kein Mandantennachweis.

Die Regel erteilt keine Postfachrechte. Kontostatus, eigene Microsoft-Verbindung, Mail.Send/Shared-Rechte, Mandantenfreigaben und die bestehende Sysadmin-Ausnahme bleiben wirksam. Bereits gespeicherte Versandnachweise und E-Mails werden nicht umgeschrieben; die dortige GlobalMind-Adresse bleibt als tatsächlicher damaliger Absender erhalten.

## Bereitstellung und Rückweg

Genau die fünf Laufzeitdateien aus `mandanten-postfach-vorbelegung-upload.json` hochladen, zuerst die neue Klasse `app/Services/TenantSenderPreference.php`, dann ihre vier Aufrufer. Die übrigen parallelen Projektänderungen gehören nicht zu diesem Paket. Keine Migration, Datenkorrektur, neue Einstellung, Composer-Aktualisierung oder Aktivierung eines bisher abgeschalteten Mandantenablaufs erforderlich. Keine CSS-/JavaScript-Änderung und keine neue Asset-Version nötig. Normales Neuladen eines Versanddialogs übernimmt die Vorbelegung; offene Formulare behalten ihre explizite Auswahl.

Vor dem Upload die vier alten Serverdateien sichern. Der lesende Vergleich vor Bereitstellung bestätigte ihre Gleichheit mit der Entwicklungsbasis; die neue Klasse war noch nicht vorhanden. Für einen Rückweg nur diese vier gesicherten Dateien wiederherstellen; die unbenutzte Hilfsklasse kann liegen bleiben. Keine Datenbank zurückspielen und keine Versandhistorie löschen.

## Prüfungen und offene Abnahme

- SQLite: Mandantenwechsel, persönliche/System-/Shared-Priorität, explizite Auswahl, Rechte/Scopes, fremde Eigentümer, exakte Domains, fehlende/Legacy-Konfiguration, Vorgangskontext und Gleichstand.
- Native isolierte MariaDB 10.11: `tenant_offer_mail_parties_mariadb_test.php` einschließlich Angebotsworkflow und persönlichem Versand; `tenant_customer_leads_mariadb_test.php` einschließlich Lead-/Newslettertransport. Synthetische Daten und abgefangene Transporte; keine echten Nachrichten. Normale Benutzer, Sysadmin ohne Einzelgrant, Kontosperre, Rollen-/Freigabeentzug, fremde Postfächer, read-only Formularaufbereitung und unveränderte Empfänger/PDF-/Archivregeln bestanden.
- Bestehende Tests `m365_mailbox_selection_test.php`, `offer_mail_delivery_workflow_test.php`, `offer_mail_new_structure_test.php`, `tenant_offer_mail_form_view_test.php`, Klassenimporte und PHP-Syntax bestanden.
- Unveränderte gemeinsame Komponente `M365MailboxRenderer::senderSelect()` in der bestehenden Angebotsview: lokale Desktop-/390-px-Mobilprüfung, ganze Formularfläche, lange Bezeichnung, persönliche/System-/leere Auswahl und manuelle Auswahl. Feldgeometrie vor/nach identisch; kein View-/CSS-/JavaScript-Umbau. Lokale Vorschau mit synthetischem Konto ohne echtes Firmenlogo/Schreibtischdaten. Der bestehende Dialog hat keine zusätzliche Kopf-Rücksprungaktion; „Abbrechen“ bleibt als Formularaktion erhalten. Das begründet keine pauschale Designabnahme anderer Seiten.
- Offen bis nach Nutzerupload: normal neu geladenen Versanddialog im Zielsystem lesend auf passende persönliche Adresse bzw. Systemfallback prüfen. Kein produktiver Versandtest autorisiert oder ausgelöst. Produktive Abnahme separat im Projektauftrag geführt.

Reproduzierbare lokale Auswahlprüfung: `php tests/tenant_sender_preference_test.php`. Die Browserfixture `tests/support/tenant_sender_preference_preview.php` ist ausschließlich für einen localhost-PHP-Testserver und keine Uploaddatei.
