# v361 – Kunden-Angebotsseite / Portal-Einstieg

## Neu
- Öffentliche Angebotsseite unter `/angebot?token=...` für konkrete Angebote ohne Login.
- PDF-Download über `/angebot/download?token=...`.
- Kundenaktionen:
  - Angebot annehmen
  - Angebot ablehnen mit Grund
  - Änderungen anfordern mit Nachricht
- Automatische E-Mail-Information an zugeordneten Innendienst und Außendienst.
- Aktionsprotokoll in `offer_customer_actions`.
- Portal-Basis-Tabelle `customer_portal_users` für späteren Ausbau mit Kundenlogin.
- Kundenlink-Button in der Angebotsdetailseite im Adminbereich.

## Datenbank
Neue Migration:
- `database/migrations/086_customer_offer_portal.sql`

## Hinweise
- Der Direktlink ist tokenbasiert und nur für das konkrete Angebot gültig.
- Die Token werden beim ersten Aufruf/Anzeigen des Kundenlinks automatisch je Angebot erzeugt.
- Bei Annahme wird der Angebotsstatus auf `accepted` gesetzt.
- Bei Ablehnung wird der Angebotsstatus auf `rejected` gesetzt.
- Bei Änderungswunsch wird der Angebotsstatus auf `review` gesetzt.
