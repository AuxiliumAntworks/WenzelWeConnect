# Budget: Einladung per Mail an alle Budget-Bearbeiter (18.11.2026)

Nutzerauftrag 18.11.2026: Die Budget-Benutzer sollen über das Newsletter-System per Mail eingeladen werden, die Budgetplanung zu beginnen. Der Link zur Budgetplanung steht dabei als Variable zur Verfügung.

## Entscheidungen (Nutzer, 18.11.2026)

| Thema | Entscheidung |
| --- | --- |
| Mandanten | Gemeinsamer Code für alle Mandanten mit freigeschalteter Budgetplanung (`budget_settings.is_enabled`). Jeder Mandant sieht nur seine eigenen Bearbeiter. Derzeit ist nur Wenzel freigeschaltet. |
| Empfängerquelle | Neue **dynamische** Empfängerliste „Budget-Bearbeiter“ (`source_type = budget_editors`). Sie wird beim Einreihen einer Kampagne aus den aktuellen Zuordnungen neu aufgebaut. |
| Empfänger | (1) aktive Benutzer, die einer aktiven Budget-Abteilung zugeordnet sind, (2) aktive Benutzer, deren Rolle das Recht `budget.manage` ausdrücklich enthält und die eine aktive Mitgliedschaft im Mandanten haben (Superadmin/Sysadmin nur mit ausdrücklichem Rollenrecht), (3) die Budget-Benachrichtigungsadresse aus den Budget-Einstellungen, einmal als eigener Empfänger. Jede Adresse erhält die Mail nur einmal. |
| Mailtyp | Info-Mail (ohne Abmeldelink) |
| Wer darf senden | Benutzer mit `newsletters.manage` im Newsletter-Tool und zusätzlich Benutzer mit `budget.manage` über den Button „Mail an Bearbeiter“ in der Budget-Übersicht |
| Absender | wie bei jeder Kampagne wählbar (angemeldeter Benutzer, Ansprechpartner, WeConnect) |
| Link-Variable | `{budget_link}` führt auf die Budget-Übersicht `/system/controlling/budget` (ohne Planjahr, für alle gleich). Gedacht als Zieladresse im Baustein „Button“ (Links in Mails als Buttons). Im Fließtext erscheint nur die Adresse als Text. |

## Bedienung

- **Newsletter-Tool** (`newsletters.manage`): In der Kampagne „Definierte Kunden-/Excel-Liste“ wählen, dann die Liste „Budget-Bearbeiter“. Mailtyp „Info-Mail“. Den Baustein „Button“ hinzufügen, z. B. mit der Beschriftung „Budgetplanung öffnen“ und der Zieladresse `{budget_link}`. Weitere Variablen: `{vorname}`, `{nachname}`, `{abteilung}` (Budget-Abteilungen des Empfängers), `{email}`.
- **Budget-Übersicht** (`budget.manage`): Der Button „Mail an Bearbeiter“ öffnet den bestehenden Kampagnen-Editor im Budget-Modus. Mailtyp (Info-Mail) und Empfängerliste („Budget-Bearbeiter“) sind fest vorgegeben. Ausgeblendet sind Vorlagen, globale Anhänge, das Ausblenden von Bildern, Rückmeldungen und die übrigen Empfängerquellen. Testmail, Vorschau, eigene Anhänge, Bilder hochladen, Einplanen und Abbrechen funktionieren wie gewohnt. Gibt es einen offenen Entwurf an diese Liste, öffnet der Button diesen Entwurf, sonst einen neuen. „Zur Übersicht“ führt zurück zur Budgetplanung.
- Die Newsletter-Übersicht zeigt die Liste mit der Quelle „Budget-Bearbeiter“. Die Listenansicht zeigt die aktuellen Empfänger mit der Datenquelle „Budget-Benutzer“. Wer nicht mehr zugeordnet ist, aber schon eine Mail erhalten hat, erscheint dort als „Nicht mehr zugeordnet“.

## Technik

- Migration `512_newsletter_budget_editor_list.sql`: ergänzt `newsletter_recipient_lists.source_type` um `budget_editors` und `newsletter_recipients.source` um `budget_user`. Die ENUM-Werte werden am Ende angehängt; das ist in MariaDB eine reine Metadatenänderung ohne Tabellenkopie. Bestehende Daten bleiben unverändert, die Migration ist wiederholbar.
- `App\Services\BudgetNewsletterRecipients`: ermittelt die Empfänger und den Link. Das Linkziel ist die Einstiegsdomain des Mandanten (`app_tenants.entry_domain`). Fehlt sie, wird die Newsletter-Basisadresse verwendet.
- `NewsletterService::budgetEditorList()`: legt die Liste beim ersten Aufruf an und gleicht sie ab. Das passiert beim Öffnen der Newsletter-Übersicht, des Kampagnen-Editors, der Listenansicht und beim Button „Mail an Bearbeiter“. Der Abgleich ist mit einer Datenbanksperre je Mandant geschützt und schreibt nur bei Änderungen.
- `queueCampaign()` baut die Liste innerhalb der Versandtransaktion neu auf. Damit gilt der Zuordnungsstand zum Zeitpunkt des Einreihens.
- Nicht mehr zugeordnete Empfänger werden nur gelöscht, wenn sie noch keine Zustellung haben. Sonst werden sie auf `invalid` gesetzt und nicht mehr eingereiht. Grund: Produktiv löscht der Fremdschlüssel `fk_newsletter_delivery_recipient` die Zustellhistorie mit (`ON DELETE CASCADE`), da Migration 283 dort nicht wirksam wurde.
- **Budget-Modus** (`NewsletterController::authorizeBudgetMode()`): gilt für Benutzer ohne `newsletters.manage` und wird bei jedem Aufruf neu geprüft.
  - Voraussetzungen: `budget.manage` im aktuellen Budget-Mandanten (`BudgetAccess`) und ein Newsletter-Modul ohne Mandantenbindung (Altmodus, produktiv der Fall).
  - Erlaubte Pfade: Kampagne bearbeiten, Vorschau, Fortschritt, Testmail, Einplanen, Abbrechen, Entwurf löschen, Bild hochladen.
  - Jede angesprochene Kampagne muss eine Info-Mail an die Liste „Budget-Bearbeiter“ des Mandanten sein.
  - Gespeicherte Formulare werden serverseitig auf Info-Mail und diese Liste festgelegt.
  - Beim Einreihen werden innerhalb der Transaktion erneut geprüft: aktives Konto, `budget.manage`, freigeschaltete Budgetplanung und Budget-Kampagne.
- Routen: Die acht oben genannten Newsletter-Pfade stehen jetzt auf `Router::LOGIN`. Die Rechteprüfung (`newsletters.manage` oder Budget-Modus) erfolgt unverändert zuerst in `NewsletterController::authorize()`. Neu ist `GET /system/controlling/budget/mail` (`BudgetNewsletterController::start`).
- Ist das Newsletter-Modul an Mandanten gebunden (`tenant_newsletter_binding` aktiv), steht der Budget-Modus nicht zur Verfügung. Der Button meldet dann, dass der Versand noch nicht freigegeben ist. Die Liste selbst funktioniert dort auch für `newsletters.manage`.

## NIS2 / Sicherheit

- Zugriffsschutz: Ein eng begrenzter Budget-Modus ersetzt eine pauschale Freigabe des Newsletter-Bereichs. Fremde Kampagnen, Listen, Vorlagen, globale Anhänge und Einstellungen bleiben für reine Budget-Verwalter gesperrt (Browsertest: Antwort 403).
- Live-Prüfung von Konto, Recht und Mandant bei jedem Aufruf und erneut beim Einreihen innerhalb der Transaktion. CSRF bleibt aktiv.
- Protokollierung: `budget.newsletter_opened` (Audit) sowie die bestehenden Newsletter-Ereignisse (`newsletter.campaign_saved`, `newsletter.campaign_queued`, …).
- Datenschutz: Die Liste enthält nur interne Benutzeradressen des Mandanten und die eingestellte Budget-Adresse.

## Prüfungen (lokal, 18.11.2026)

- `tests/budget_newsletter_list_mariadb_test.php` (isolierte MariaDB, echtes Newsletter-Schema aus den Migrationen 276–298 mit produktivem Fremdschlüsselstand) prüft:
  - Meldung ohne Migration 512, Migration doppelt ausgeführt
  - Empfängerregeln (gesperrtes Konto, inaktive Abteilung, fremder Mandant, deaktivierte Mitgliedschaft und Sysadmin ohne Rollenrecht werden ausgeschlossen)
  - Namen, Abteilungen, Linkvariable, stabile IDs, Personalisierungsfelder
  - Vorschau mit Button-Link und ohne Abmeldelink
  - Neuaufbau beim Einreihen
  - Erhalt der Zustellhistorie (`invalid` statt Löschen), Reaktivierung, ausgeschaltete Budgetplanung
- `tests/budget_newsletter_browser_test.cjs` (lokale Webinstanz, synthetische Daten, Desktop 1440 px und Mobil 390 px) prüft:
  - Budget-Verwalter: Button, Editor im Budget-Modus, Entwurf speichern, Vorschau, manipulierter POST, 403 auf Newsletter-Übersicht, Vorlagen, Listen und fremde Kampagne, Wiederöffnen des Entwurfs, Einreihen mit 4 Empfängern
  - Newsletter-Verwalter: Liste in der Übersicht und in der Listenansicht
  - Budget-Leser: kein Button, 403
- Bestehende Regressionen in Arbeitskopie und Ausgangsstand verglichen. Gleiches Ergebnis: Newsletter-, Lead-Newsletter- und Budget-Tests grün, `tenant_route_policy_test` grün, `composer check` grün. Schon im Ausgangsstand rot sind `monolith_growth_guard_test`, `router_declarative_permissions_test` (bricht bei `/system/login/device-request` ab), `newsletter_template_categories_test`, `tenant_newsletter_mail_test` und die beiden `tenant_newsletter_*_mariadb_test`.
- Nachweise: `_manual/nachweise/budget-mail-bearbeiter-20261118/`.

## Offene Punkte

- Die Beschriftung der Empfängerquelle lautet unverändert „Definierte Kunden-/Excel-Liste“, der Untertitel der Listenübersicht „Gespeicherte Momentaufnahmen aus Kundendaten und Excel-Importen“. Beides passt nicht genau zur dynamischen Liste. Eine Textänderung ist eine Designänderung und wurde nicht ohne Freigabe umgesetzt.
- Budget-Modus bei mandantengebundenem Newsletter-Modul: nicht umgesetzt (produktiv nicht aktiv).
- Produktiv weder hochgeladen noch ausgeführt noch abgenommen.
