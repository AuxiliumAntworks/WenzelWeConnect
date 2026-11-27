# Ausschreibungen: Freigabe-Mail an die Prüfer (27.11.2026)

## Anlass

Bei Ausschreibung 317 (Mandant 1) wurde am 27.11.2026 eine Freigaberunde (Nr. 145, Prüfer Michael Pink) angelegt. Eine Mail ging nicht hinaus. Ursache (geprüft): Der Mandanten-Freigabeweg hat Runden angelegt, aber bewusst keine Benachrichtigung verschickt. Die Runde war nur im Freigabe-Eingang `/system/tenders/approvals` sichtbar. Der alte Wenzel-Weg hatte eine Mail „Ausschreibung zur Freigabe: …“ verschickt.

## Verhalten neu (alle Mandanten)

- Beim Anlegen einer Freigaberunde mit Prüfern bekommt jeder gewählte Prüfer eine Mail.
- Absender ist die Systemadresse des Mandanten (Mandanten-Mailversand, wie bei anderen Mandantenmails). Es gibt keinen Rückfall auf globale Absender.
- Der Text ist eine pflegbare Mailvorlage je Mandant: Einstellungen → Mailvorlagen → Reiter „Preisanfragen & Ausschreibungen“ → „Freigabeanforderung Ausschreibung“ (Betreff, Nachricht mit Editor und Variablen, Fußzeilenauswahl).
- Grundwert (gilt, bis Grundwerte oder Mandant eigene Werte speichern):
  - Betreff: `Freigabe erforderlich: Ausschreibung {tender.title}`
  - Nachricht: Anrede an den Prüfer, Kunde, Abgabefrist, Freigaberegel, „Angefordert von“, Link, Gruß mit `{mandant.name}`.
- `{approval.url}` erscheint in der Mail als Button „Freigabe prüfen“ und führt zu Schritt 6 (Freigabe) der Ausschreibung auf der Einstiegsdomain des Mandanten.
- Weitere Variablen: `{tender.title}`, `{tender.deadline}`, `{customer.name}`, `{approval.rule}`, `{approval.recipient.name|email}`, `{approval.requester.name|email}`, Unternehmens- und Mandantenvariablen.
- Die persönliche Einstellung „Ausschreibungen: Freigabeanforderungen“ wird beachtet. Ausgeschaltet heißt: keine Mail, Status „Übersprungen“.
- Im Freigabeschritt zeigt die Prüfertabelle die Spalte „Benachrichtigung“: Gesendet am …, Ausstehend, Übersprungen, Fehlgeschlagen, Versand unklar, jeweils mit Grund. Runden ohne Benachrichtigungen (alle Runden vor dem Upload) sehen unverändert aus.
- Bereits angelegte Runden werden nicht nachträglich benachrichtigt.

## Technik

- Tabelle `tenant_tender_approval_notifications` (Migration 565): ein Eintrag je Runde und Prüfer. Er wird in derselben Transaktion wie die Runde angelegt und nach dem Commit versendet.
- Ein Eintrag im Status „sending“ wird nie erneut versendet. Bei Transportfehlern nach der Übergabe steht der Status auf „Versand unklar“. Dann bitte im Postfach prüfen und nicht einfach neu anfordern.
- Vor dem Versand wird erneut geprüft: Runde und Entscheidung noch offen, Benutzer aktiv, unveränderte Adresse, aktuelle Freigabe- und Dokumentleseberechtigung, persönliche Einstellung.
- Ohne Migration (Code zuerst hochgeladen) läuft die Freigabe wie bisher ohne Mail weiter.
- Bleibt ein Eintrag nach einem Abbruch zwischen Speichern und Versand auf „Ausstehend“, sendet ihn kein Hintergrundjob nach (offener Punkt).

## Ausspielung

Siehe `_manual/ausschreibung-freigabe-mail-upload.json`:

1. Migration 565 einzeln ausführen (nicht `tools/migrate.php migrate`).
2. 9 Dateien hochladen.
3. Mit einem konkret festgelegten Testprüfer eine Runde anlegen und Eingang sowie Statusspalte prüfen.

Sicherung der überschriebenen Dateien: `../_sicherungen/ausschreibung-freigabe-mail-20261127/` (außerhalb des Projektordners). Nachweise: `_manual/nachweise/ausschreibung-freigabe-mail-20261127/`.
