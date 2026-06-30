# v1263_user_reply_to_send_as

## Neu

- Benutzer erhalten eine eigene Mailidentität:
  - Reply-To / Antwortadresse
  - optionale Microsoft-365-Absenderadresse für „Senden als / im Namen von“
  - optionaler Absendername
- Angebotsmails, Kundenvorstellungs-Mails und Tender-Preisanfragen verwenden die benutzerbezogene Reply-To-Adresse.
- Bei Microsoft-Graph-Versand kann optional eine abweichende `from`-Adresse gesetzt werden.

## Wichtig

- „Senden als / im Namen von“ funktioniert nur, wenn Microsoft 365 die nötigen Exchange-Rechte hat:
  - Send As
  - oder Send on behalf
- Der Graph-OAuth-Scope wurde um `Mail.Send.Shared` erweitert. Nach dem Einspielen ist eine erneute Microsoft-365-Verbindung sinnvoll, damit der neue Scope consented ist.

## Technik

- Neue Migration: `_database/migrations/149_user_mail_identity_reply_to_send_as.sql`
- Runtime-Schema-Ensure: `wenzel_user_mail_schema_ensure()`
- Build-ID: `v1263_user_reply_to_send_as`
