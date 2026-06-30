# v1106 – Kunden-Submenü und zentrale Ansprechpartner-Maske

## Navigation
- Hauptpunkt „Kunden“ als Dropdown/Submenü umgesetzt.
- Unterpunkt „Unternehmen“ verweist auf die bestehende Kundenliste `/admin/customers/`.
- Neuer Unterpunkt „Ansprechpartner“ verweist auf `/admin/customer-contacts`.
- Mobile Offcanvas-Navigation entsprechend ergänzt.

## Ansprechpartner
- Neue zentrale Maske für Ansprechpartner mit Livesuche.
- Suche über Name, Unternehmen, Kundennummer, E-Mail, Telefon, Position und Abteilung.
- Neue Ansprechpartner können direkt aus der Maske angelegt und einem Unternehmen zugeordnet werden.
- Bearbeiten bestehender Ansprechpartner verweist weiterhin auf die bestehende Detailmaske.

## Technisch
- Keine Datenbankänderung.
- Neue physische Fallback-Route `public/admin/customer-contacts/index.php` ergänzt.
