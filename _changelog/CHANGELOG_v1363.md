# v1363 – Microsoft-Verbindung mit minimalen Berechtigungen erneuern

## Behoben

- „Verbindung erneuern“ leitete das OAuth-Profil bisher aus historisch gespeicherten Scopes ab.
- Wenn in älteren Tokens versehentlich `Mail.Read.Shared` oder `Mail.Send.Shared` enthalten war, wurden diese Rechte bei einer normalen persönlichen Mailbox erneut angefordert.
- Dadurch konnte Microsoft unnötig „Genehmigung erforderlich“ anzeigen.

## Neue Logik

- Neue OAuth-Betriebsart `renew` für bestehende Verbindungen.
- Die bei einer Erneuerung angeforderten Scopes werden aus den tatsächlich konfigurierten Funktionen berechnet:
  - Kalenderrechte nur bei einem als Kalenderkonto verwendeten Konto.
  - `Mail.Read` nur bei aktivem Lesezugriff.
  - `Mail.Send` nur bei aktivem Versand über das persönliche Konto oder eine Shared Mailbox.
  - `Mail.Read.Shared` nur bei mindestens einer aktiv konfigurierten lesbaren Shared Mailbox.
  - `Mail.Send.Shared` nur bei mindestens einer aktiv konfigurierten Shared Mailbox als Absender.
- Historische Scope-Einträge allein aktivieren keine Shared-Mailbox-Berechtigungen mehr.
- Beim Erneuern wird geprüft, dass tatsächlich dasselbe Microsoft-Konto ausgewählt wurde.
- Bei Kalenderkonten wird die bestehende Kalenderverbindung weiterhin synchron aktualisiert.

## Datenbank

- Keine neue Migration erforderlich.
