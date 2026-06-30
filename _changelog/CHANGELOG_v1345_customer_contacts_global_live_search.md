# v1345 – Globale Livesuche für Kunden-Ansprechpartner

## Behoben

- Die Livesuche unter `/admin/customer-contacts/` filtert nicht mehr nur die Datensätze der aktuell geladenen Seite.
- Suchbegriff und Statusfilter werden nun serverseitig auf den gesamten Ansprechpartnerbestand angewendet.
- Die Pagination erfolgt erst nach der globalen Filterung.

## Technische Umsetzung

- Neuer JSON-Endpunkt: `/admin/customer-contacts/search`
- Suche über Name, Titel, Position, Abteilung, E-Mail, Telefon, Mobilnummer, Notiz, Unternehmen, Kundennummer und Ort
- Mehrere Suchbegriffe werden miteinander kombiniert.
- Statusfilter `Aktiv`, `Inaktiv` und `Archiviert` arbeiten ebenfalls über den Gesamtbestand.
- Eigene AJAX-Pagination für Suchergebnisse mit 25, 50 oder 100 Einträgen pro Seite
- Beim Leeren der Suche wird die ursprünglich geöffnete Listenseite wiederhergestellt.
- Fehler werden mit einer eindeutigen Referenz im PHP-Error-Log protokolliert.

## Datenbank

Keine Migration erforderlich.

Build-ID: `v1345_customer_contacts_global_live_search`
