# Newsletter: weitere Postfächer des angemeldeten Benutzers als Absender (18.11.2026)

Nutzerauftrag 18.11.2026: Im Kampagnen-Editor (`/system/newsletters/campaigns/edit`) soll der angemeldete Benutzer auch seine weiteren Postfächer als Absender wählen können, wenn das Postfach für den Versand aktiviert ist.

## Entscheidungen (Nutzer, 18.11.2026)

| Thema | Entscheidung |
| --- | --- |
| Mandanten | Alle Mandanten, gemeinsamer Code. Im Altmodus (produktiv Wenzel) gelten die eigenen versandfähigen Postfächer. Bei mandantengebundenem Newsletter gilt zusätzlich die Postfachfreigabe des Mandanten (`/system/settings/mail-senders`). |
| Darstellung | Die Karte „Angemeldeter Benutzer“ bleibt. Ist sie gewählt, erscheint darunter das Feld „Postfach“, wenn mehr als ein Postfach versandfähig ist. Ist es genau eines, wird es ohne sichtbares Feld gespeichert. |
| Vorauswahl | Die bisherige Automatik (`TenantSenderPreference`: passend zum Mandanten, sonst Standard- bzw. zuletzt verwendetes Absenderpostfach). Die Auswahl wird mit der Kampagne gespeichert und beim Versand unverändert verwendet. Bestehende Entwürfe ohne gespeichertes Postfach versenden weiter über die Automatik, bis sie neu gespeichert werden. |
| Budget-Modus | Gilt auch dort („Mail an Bearbeiter“). |

## Was „für den Versand aktiviert“ bedeutet

Es zählen die Postfächer aus „Mail-Konten“ (`/system/leads/mail-accounts`, Tabelle `user_m365_mailboxes`), deren Microsoft-Verbindung verbunden ist und bei denen „aktiv“ und „Versand erlaubt“ (`is_enabled = 1`, `can_send = 1`) gesetzt sind. Zusätzlich muss die Verbindung das Recht Mail.Send haben, bei Shared Mailboxes auch Mail.Send.Shared. Es gibt nur eigene Postfächer, also keine Postfächer anderer Benutzer. Die Liste kommt aus den bestehenden gemeinsamen Funktionen, die auch Angebots- und Lead-Mails verwenden (`M365SenderService::options`, im Mandantenmodus `TenantM365SenderAccess::options`).

## Technik

- Migration `516_newsletter_sender_mailbox.sql`: neue Spalte `newsletter_campaigns.sender_mailbox_id`, Standardwert NULL, ohne Fremdschlüssel. NULL bedeutet automatische Wahl wie bisher. Bestehende Daten bleiben unverändert, die Migration ist wiederholbar.
- Speichern (`NewsletterService::saveCampaign`): Eine Postfach-ID wird nur beim Absender „Angemeldeter Benutzer“ übernommen und nur, wenn sie in der aktuellen Liste des speichernden Benutzers steht. Sonst gibt es die Meldung „Das gewählte Postfach ist für Sie nicht zum Versand freigegeben.“ Bei anderen Absendern wird die Spalte geleert.
- Versand im Altmodus: `deliveryMailSenderContext()` übergibt die gespeicherte ID an `M365SenderService::context()`. Ist das Postfach dann nicht mehr versandfähig, schlägt die Zustellung mit Meldung fehl; es wird nicht stillschweigend ein anderes Postfach verwendet. Shared Mailboxes laufen über die bestehende Graph-Logik (`GraphMailTransport`, From = Shared-Adresse).
- Versand im Mandantenmodus: `TenantNewsletterMail::identity()` verwendet bei gespeicherter ID `requireSender()` (Eigentum, Mandantenfreigabe, Versandrechte), sonst wie bisher das erste freigegebene Postfach. Ist die Postfachfreigabe des Mandanten nicht eingerichtet, bleibt die Liste leer.
- In die Ansicht gehen nur Anzeigedaten (ID, Name, Adresse, Typ), keine Verbindungs- oder Tokendaten.
- Wird eine Kampagne dupliziert oder als Vorlage übernommen, wird die Postfachwahl nicht kopiert. Beim Öffnen steht dann wieder die Automatik als Vorauswahl.

## NIS2 / Sicherheit

- Es gibt nur eigene Postfächer. Die Auswahl wird beim Speichern serverseitig gegen die aktuelle Liste geprüft (ein manipuliertes Formular wurde im Browsertest abgewiesen) und beim Versand erneut über die bestehenden Senderprüfungen. Microsoft-Senderechte, Kontoaktivität und Mandantenfreigabe bleiben maßgeblich.
- Es gibt keinen stillen Rückfall auf ein anderes Postfach, wenn das gewählte nicht mehr versandfähig ist.

## Prüfungen (lokal, 18.11.2026)

- `tests/newsletter_sender_mailbox_browser_test.cjs` (lokale Webinstanz, synthetische Daten, Budget-Verwalter mit persönlichem Postfach, versandfähiger Shared Mailbox und Shared Mailbox ohne Versandrecht) prüft:
  - Nur die zwei versandfähigen Postfächer erscheinen, die Automatik ist vorausgewählt.
  - Das Feld ist bei anderen Absendern ausgeblendet.
  - Die Auswahl wird gespeichert und wieder angezeigt.
  - Ein manipulierter POST mit dem nicht versandfähigen Postfach wird abgewiesen.
  - Beim Absender WeConnect ist die gespeicherte Wahl leer.
  - Mobil 390 px ohne horizontales Scrollen.
- Regressionen: Arbeitskopie und Ausgangsstand liefern dasselbe Ergebnis (Newsletter-, Lead-Newsletter-, Budget-Tests). Die Mandantenmodus-Tests `tenant_newsletter_runtime_mariadb_test` und `tenant_newsletter_policy_mariadb_test` laufen gegen eine eigene isolierte MariaDB-Zusatzinstanz grün. Dabei kam ein Fehler ans Licht und ist behoben: Ohne eingerichtete Postfachfreigabe des Mandanten brach die neue Liste ab. `composer check` grün.
- Nicht geprüft: ein echter Versand über Microsoft Graph. Lokal ist jeder externe Versand gesperrt. Die Weitergabe der Postfach-ID nutzt den bestehenden Weg, den Angebots- und Lead-Mails mit ausdrücklich gewähltem Postfach schon verwenden.
- Nachweise: `_manual/nachweise/newsletter-absender-postfach-20261118/`.
