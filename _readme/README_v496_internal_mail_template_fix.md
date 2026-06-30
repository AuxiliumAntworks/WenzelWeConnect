# v496 – Interne Angebotsmail übernimmt Mailvorlage

## Problem
Die Seite `/admin/offers/send-internal-mail?id=...` verwendete einen hart codierten Standardtext und ignorierte die Mailvorlagen aus den Maileinstellungen.

## Lösung
- Neue Mailvorlage **Intern senden** auf der Seite **Einstellungen → Mailvorlagen**.
- Interner Versand nutzt jetzt:
  - `offer_mail_internal_subject`
  - `offer_mail_internal_body`
- Bestehende Variablenauflösung bleibt aktiv.
- Interner Versand bleibt HTML-Mail mit PDF-Anhang.

## Variablen
Unterstützt werden u. a.:

- `{offer.number}`
- `{offer.title}`
- `{offer.admin_url}`
- `{customer.name}`
- `{customer.salutation_formal}`
- `{{customer_salutation_formal}}`
- `{user.name}`
- `{user.email}`
