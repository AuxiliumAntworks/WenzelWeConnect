# v1134 – Lead-Verantwortlichen-Benachrichtigung

## Neu

- Wenn ein Lead von einem anderen User als dem verantwortlichen User bearbeitet wird, wird der Verantwortliche automatisch per E-Mail informiert.
- Der Nachrichtentext ist unter **Einstellungen → Mailvorlagen → Leads → Verantwortlichen bei Lead-Neuerung informieren** wartbar.

## Auslöser

- Lead-Stammdaten gespeichert/geändert
- Lead durch anderen User angelegt und zugewiesen
- Neuer Verlaufseintrag
- Kommentar zu Verlaufseintrag
- Verlaufseintrag bearbeitet
- Verlaufseintrag gelöscht
- Dokumente ergänzt
- Dokument gelöscht

## Schutzlogik

- Keine Mail, wenn Bearbeiter und Verantwortlicher identisch sind.
- Keine Mail, wenn kein verantwortlicher User oder keine gültige E-Mail-Adresse vorhanden ist.
- Mailfehler blockieren den Lead-Speichervorgang nicht.
- Versand/Fehler wird im Audit-Log und in `lead_mail_log` protokolliert.

## Variablen

- `{responsible.name}`
- `{responsible.email}`
- `{lead.subject}`
- `{lead.type}`
- `{lead.status}`
- `{lead.change}`
- `{lead.url}`
- `{customer.name}`
- `{offer.number}`
- `{user.name}`
- `{user.email}`
