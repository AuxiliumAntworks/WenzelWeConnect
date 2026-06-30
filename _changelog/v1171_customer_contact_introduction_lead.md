# v1171 Kundenkontakt Vorstellungsmail / Leadtyp Vorstellung

## Neu

- Neuer Leadtyp `introduction` / `Vorstellung`.
- Ansprechpartnerliste `/admin/customer-contacts` erhält eine Aktion zum Senden einer Vorstellungsmail an den Kundenkontakt.
- Versand läuft über eine eigene Prüf-/Vorschauseite `/admin/customer-contact/introduction?id=...`.
- Mailtext und Betreff sind unter `Einstellungen → Mailvorlagen → Leads → Vorstellung an Kundenkontakt` wartbar.
- Beim Versand wird automatisch ein Lead vom Typ `Vorstellung` angelegt und als erledigt protokolliert.
- Der Versand wird im Lead-Verlauf und in `lead_mail_log` dokumentiert.

## Variablen

- `{contact.salutation_formal}`
- `{contact.name}`
- `{contact.email}`
- `{customer.name}`
- `{customer.number}`
- `{user.name}`
- `{user.email}`
