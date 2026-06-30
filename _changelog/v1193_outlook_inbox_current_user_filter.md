# v1193 – Outlook-Eingang auf angemeldeten Benutzer filtern

## Änderung

Die Seite `/admin/leads/outlook-inbox` zeigt jetzt ausschließlich Einträge aus `lead_outlook_inbox`, deren `user_id` dem aktuell angemeldeten Benutzer entspricht.

## Details

- Liste filtert auf `i.user_id = current_user_id()`.
- Manuelles Abrufen synchronisiert nur noch das Microsoft-/Outlook-Konto des angemeldeten Users.
- Automatischer Kurzabgleich beim Seitenaufruf prüft nur noch den angemeldeten User.
- Detail-/Bearbeiten-Seite erlaubt nur Einträge des angemeldeten Users.
- Ignorieren ist nur für eigene Outlook-Inbox-Einträge möglich.
- Tabellenüberschrift und Hinweistexte wurden auf „Meine Outlook-Termine“ angepasst.
- Die redundante Spalte „Benutzer“ wurde entfernt.

## Keine Datenbankänderung

Es ist keine Migration notwendig.
