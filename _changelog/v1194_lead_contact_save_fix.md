# v1194 – Lead-Bearbeitung: Ansprechpartner speichern

## Problem
Unter `/admin/leads/edit` konnte ein Ansprechpartner in der Livesuche sichtbar ausgewählt bzw. eingetragen sein, wurde beim Speichern aber nicht zuverlässig in `leads.customer_contact_id` übernommen.

## Ursache
Die Livesuche setzt den technischen Wert über einen versteckten Select. Wenn ein User den Treffer nur per Eingabe/Enter/Tab stehen ließ oder der Browser die Auswahl nicht sauber in den Select übernahm, wurde nur der Text angezeigt, aber keine Kontakt-ID gepostet.

## Lösung
- Das sichtbare Ansprechpartner-Suchfeld wird jetzt zusätzlich als `customer_contact_lookup` gepostet.
- Beim Speichern wird serverseitig aus dem Suchtext eine eindeutige Kontakt-ID aufgelöst.
- Wird ein Ansprechpartner gefunden, wird dessen Unternehmen verbindlich als Lead-Kunde gesetzt.
- Beim Formular-Submit versucht JavaScript zusätzlich, einen exakt/passend geschriebenen Suchtext in den technischen Select-Wert zu übernehmen.
- Bestehende Auswahl per Klick bleibt unverändert.

## Geändert
- `public/index.php`
