# Dokumentprüfung: dauerhafte Prüferbenachrichtigung

Stand 16.10.2026: lokal geprüft; drei PHP-Dateien und die additive Migration 454 im normalen Projektordner zum Nutzerupload bereitgestellt. Kein Agenten-Upload, keine produktive Migration, Nachricht oder Aktivierung. Der bestehende Wenzel-HTTP-Ablauf bleibt unverändert. Die gesamte Mandantenumstellung ist weiterhin nicht produktionsbereit.

## Verhalten und Bestandsvergleich

`TenantOfferCustomerDocumentActions::requestReview()` speichert jetzt die Prüfanforderung und ihren vollständigen Benachrichtigungsplan gemeinsam mit Prüferzeilen, Dokumentstatus, Ereignis und Audit. Scheitert die Planung oder fehlt Migration 454, wird alles zurückgerollt. Die bisherigen Regeln für `draft`/`rejected`, `all`/`any`, zulässige Prüfer und eigene Dokumentrechte bleiben erhalten. Wiederholte Formularaufträge erzeugen keinen neuen Prüfstart und keine zweite Planung. Historische Anforderungen ohne Versandplan werden nicht nachträglich versendet.

`TenantCustomerDocumentReviewNotification::dispatchReview()` ist der anschließende, ausdrücklich aufgerufene Dienst nach dem Commit. Er erhält aktuellen Akteur, Mandant, Angebot, Dokument und die gespeicherte `review_event_id`. Er führt keinen Prüfstart aus. Es wurde weder ein Cronjob noch ein automatischer Worker oder HTTP-Anschluss eingerichtet.

Der tatsächliche Serverzweig ist die Referenz für Betreff, Nachricht, sämtliche Freigabedetails, Dokumentnummer und Linkziel. Eine Nachricht je ausgewähltem Benutzer bleibt erhalten, auch wenn zwei Benutzer dieselbe E-Mail-Adresse haben. Ungültige Adressen werden wie bisher übersprungen; die Auswahl verlangt deshalb keine neue E-Mail-Pflicht. Der gemeinsame Systemmail-Rahmen, dessen Konfigurierbarkeit sowie Inline-Bilder und das bisherige Multipart-Format bleiben erhalten. Keine neue Benachrichtigungspräferenz und kein zusätzliches Entscheidungsrecht für die Empfängerauswahl.

Absender und Systemmail-Rahmen stammen aus dem konkreten Mandanten über `TenantMailDelivery`, `TenantMailTemplateStore::within()` und `SystemMailTemplateService`. Aktive mandantenbezogene Mailkonfiguration und Vorlagenbindung sind Voraussetzung; kein stiller Rückfall auf globale oder fremde Werte. Fehlende Mailtransportkonfiguration verhindert die Transportübergabe. Diese Systemnachricht verwendet kein persönliches Microsoft-Postfach. Interne Prüfermails haben wie bisher weder CC noch Archiv-BCC; eine konfigurierte Archivadresse wird hier nicht zusätzlich angeschrieben. Eine leere Antwortadresse verwendet wie bisher die Absenderadresse.

Einzige Darstellungsänderung ist der global bereits beauftragte Mailbutton „Dokument im System öffnen“. Gemeinsames Muster: `SpotPriceRequestRenderer::emailButton()`, Primärfarbe aus dem bestehenden Systemmailprofil, unveränderte Detailtabelle. Grundlage: `_docs/grafik-und-designregeln.md`, „Links in E-Mails“. Keine Webseite, Rücksprungnavigation, Formularanordnung, PDF oder Asset-Version geändert.

## Versandgrenze und Wiederholungen

Jede Nachricht ist an Mandant, Angebot, Dokument, Prüfereignis und konkrete Prüferzeile gebunden. Vor einer Transportübergabe werden Konto, aktuelles eigenes Anforderungsrecht des aufrufenden Akteurs, Angebotszugriff des Empfängers, offene Prüferzeile und aktuelle Prüfrunde erneut geprüft. Aktive globale Sysadmins benötigen keine Mitgliedschaft/Einzelzuordnung; Kontosperre und Rollenentzug bleiben wirksam. Ein Sysadmin darf keine fremde Empfängerberechtigung ersetzen.

Empfänger, Betreff und vollständiger gerenderter Inhalt sind gespeichert und durch einen gemeinsamen Hash gebunden. Geänderte Empfängeradresse, Dokumentdetails oder Mailvorlage führen vor dem Transport zu `failed/message_changed`; es wird nicht still eine andere Nachricht verschickt. Eine erledigte oder durch eine neue Runde ersetzte Prüfung wird übersprungen.

Die SERIALIZABLE-Transaktion hält die Berechtigungslesungen bis zum gespeicherten Versandbeginn. Danach erfolgt der externe Transport außerhalb der Datenbanktransaktion. Das ist keine atomare Transaktion mit Microsoft/SMTP: Ein Entzug nach diesem verbindlichen Versandbeginn kann eine bereits gestartete externe Übergabe nicht zurücknehmen.

| Zustand | Bedeutung und Wiederholung |
| --- | --- |
| `pending` | Geplant, noch keine Transportübergabe begonnen. |
| `skipped` | Ungültige Adresse, entzogener Zugriff oder nicht mehr offene Prüfung; kein automatischer Neuversand. |
| `failed` | Vor Transport gesperrt, z. B. geänderter Inhalt oder fehlender Absender; Grund separat gespeichert. |
| `sending` | Versandbeginn dauerhaft gespeichert. Bei Absturz oder verlorenem Abschlussbeleg klärungsbedürftig; niemals automatisch erneut senden. |
| `sent` | Der Transport hat die Übergabe bestätigt; kein Nachweis des Eingangs/Lesens beim Empfänger. Wiederholung sendet nicht erneut. |
| `uncertain` | Transport liefert Fehler/keine Bestätigung oder Abschlussnachweis fehlt. Er könnte die Nachricht trotzdem angenommen haben; kein automatischer Neuversand. |
| Rückgabe `blocked` | Lokaler Dienst ohne ausdrücklich eingesetzten Testtransport: keinerlei Netzwerkaufruf und kein Versandbeginn; gespeicherter Zustand bleibt `pending`. |

Die Verarbeitung stoppt wie der bisherige Versand bei einem Fehler. Bereits bestätigte Empfänger bleiben bestätigt; spätere Empfänger bleiben ausstehend. Ein unklarer Versuch wird bei Wiederholung nicht übersprungen, um unbemerkt weitere Nachrichten zu verschicken. Zustandswechsel und zentraler Audit sind gemeinsam gespeichert. Schlägt der Abschluss-Audit nach erfolgreichem Transport fehl, bleibt der durable Zustand `sending`; kein zweiter Versand.

Unklare Fälle müssen später durch die verantwortliche Administration anhand des Transportprotokolls und dieser Kennungen geklärt werden. Kein pauschales Zurücksetzen auf `pending`, Löschen der Nachweise oder erneuter Versand nur wegen einer Fehlermeldung. Eine dafür geeignete sichtbare Rückmeldung/Klärungsfunktion gehört zum noch offenen HTTP-Anschluss; dieses Paket liefert sie noch nicht.

## Prüfnachweise

Unter `_docs/pruefnachweise/angebots-dokumentprueferbenachrichtigung/`:

- 128 neue native MariaDB-Prüfungen: Bestandsinhalt einschließlich Systemmail-Rahmen, beide Dokumenttypen/Regeln, Empfängerparität, zwei Mandanten, Vorlagenbindung, Absender, leere Antwortadresse, Inline-Logo und tatsächlicher MIME-Builder; Konto-/Rollen-/Objektentzug, Sysadmin/Superadmin, falsche Bezüge, spätere Prüfrunden, fehlende Migration und atomare Planungs-/Auditfehler.
- Zwei Verbindungen: zweiter Dispatcher während des Transports sieht den gespeicherten Versandbeginn und sendet nicht; konkurrierender Kontoentzug wartet bis zum Commit, vorheriger Entzug verhindert die Nachricht. Transportfehler, Teilversand, verlorener Abschlussnachweis und wiederholte Aufträge sind geprüft.
- 538 bestehende native Prüfungen: Prüfanforderung 132, Seitenkontext 123, Aktionsvorbereitung 30 und Freigabe/Ablehnung/Freigabe/Widerruf 253; zusammen 666. Ausschließlich markierte lokale synthetische MariaDB, keine echten Empfänger oder Nachrichten.
- 24 Browserfälle auf 1440/390 px: innerer Inhalt und vollständiger Systemmail-Rahmen, beide Freigaberegeln, normale/leere/lange Inhalte. Text, Detailtabelle und Ziel unverändert; Buttonhöhe mindestens 44 px, keine zusätzliche Überbreite. 24 vollständige Vorher-/Nachher-Screenshots. Externe Bildabrufe im Browser gesperrt; produktive Logo-Erreichbarkeit und reale Mailclients nicht geprüft. Inline-Bilder separat bis zum MIME-Builder geprüft.
- Acht PHP-Syntaxprüfungen. Der strenge allgemeine Webdesign-Scanner meldet neun Stellen im unverändert übernommenen HTML-Mail-Markup (Inline-Stile, Schrift und Tabellenfarben). Diese sind dokumentierte Bestands-Mailgestaltung; kein behaupteter grüner Webdesign-Scan und kein Umbau in ungeeignete externe CSS-Klassen. Der neue Link nutzt die gemeinsame Mailkomponente.
- 23 bestehende Serverreferenzen abschließend ausschließlich lesend projektgleich; drei neue Zielpfade waren nicht vorhanden. Neun Kernreferenzen auch vor Beginn verglichen. Keine Änderungen an den gemeinsam wiederverwendeten Diensten.

Zwei zunächst fehlgeschlagene Testläufe betrafen ausschließlich das Testgerüst: eine unzulässige SELECT-Verwendung in `PDO::exec()` und einen synthetischen Titel oberhalb der vorhandenen Spaltenlänge. Korrigiert und vollständige betroffene Serie bestanden; identifizierte eigene zurückgelassene Testdatenbank entfernt. Keine Produktivdaten beteiligt.

## Konkreter Upload und Migration

Vier Dateien, in dieser Reihenfolge; SHA-256 im Begleitmanifest `angebotsdetail-dokumentprueferbenachrichtigung-upload.json`:

1. `_database/migrations/454_customer_document_review_notifications.sql`
2. `app/Views/CustomerDocumentReviewMail.php`
3. `app/Tenancy/TenantCustomerDocumentReviewNotification.php`
4. `app/Tenancy/TenantOfferCustomerDocumentActions.php`

Migration 454 über den bestehenden Migrationsweg ausführen, bevor der neue Prüfanforderungsdienst verwendet wird. Sie legt nur die neue InnoDB-Tabelle samt Indizes an, verändert keine bestehenden Dokumente/Prüfer/Ereignisse und ist wiederholbar. Keine Bestandsdatenübernahme, kein neuer Job, keine Freischaltung und keine neuen externen Runtime-URLs. Die bereits vorhandenen Mailvorlagen-/Konfigurationsbindungen (373/380) müssen für einen späteren Mandantenaufruf eingerichtet und freigegeben sein; dieses Paket aktiviert sie nicht.

Kein pauschaler Ordnerupload. Bei späterem Upload Serverstand erneut vergleichen, ersetzte Aktionsklasse sichern und zusammengehörige Dateien vollständig übertragen. Der Nutzer startet den Upload. Bereitstellung im Projektordner, tatsächlicher Upload und produktive Abnahme sind getrennte Stufen.

Vor HTTP-Anschluss kann die Aktionsklasse auf ihren gesicherten bisherigen Stand zurückgenommen werden. Neue Tabelle und Versandbelege erhalten; kein DROP und keine Datenbankrücksicherung. Nach einem späteren HTTP-Anschluss muss dessen Rückweg zusätzlich offene Formulare, bereits geplante Nachrichten und gestartete Versuche erhalten. Ein alter Datenbankdienst allein ist dann kein vollständiger Rückweg.

## Offener Abschluss und Betrieb

Nächster Schritt ist der Anschluss dieser Rückgaben und Versandzustände an den bestehenden Formularablauf, einschließlich sichtbarer Teil-/Fehler-/Unklarheitsrückmeldung und kontrollierter Klärung. Vollständiger Mandanten-HTTP-Anschluss, Bearbeiten/Wiederherstellen, externer/interner Dokumentversand, öffentliche Datei-/PDF-Integrität sowie zusammenhängende Desktop-/Mobil- und Zielsystemabnahme bleiben offen. Die bestehende mobile Prüfertabelle aus dem Editorpaket bleibt separat dokumentiert. Keine Aktivierung der Produktionssperre oder allgemeine Mandantenumschaltung.

Betrieblich sind neue Versandbelege mit Dokumentereignissen/Audit zu sichern und beim Wiederherstellen gemeinsam zu erhalten. Gespeicherte Empfängeradressen und Nachrichteninhalte unterliegen denselben beschränkten Betriebszugriffen und Aufbewahrungsregeln wie die zugehörigen Dokumente; keine Secrets/Transportfehlermeldungen im Audit. Bereits bestätigte oder unklare Übergaben dürfen durch einen Restore nicht wieder versendbar werden. Zuständigkeiten, Vorfälle und Meldeprozesse gemäß `07-sicherheit-und-notfall.md`; organisatorische Pflichten bleiben gesondert. NIS2-/RIS-Quellenstand vom 16.10.2026 siehe `angebotsdetail-dokumentfreigabe-widerruf.md`. Hier geprüft: Zugriffsschutz, Mandantentrennung, Inhaltsbindung, Audit, Parallelität und Rollback. Keine neue rechtliche Einstufung oder Konformitätsbehauptung.
