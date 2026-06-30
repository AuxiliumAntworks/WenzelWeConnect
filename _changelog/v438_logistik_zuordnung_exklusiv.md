# v438 – Logistik-Leistungen: exklusive Zuordnung von Subbausteinen

## Änderung
- Subbausteine der Typen Destination, Frachtkosten, Laufzeiten und Zusatzleistungen, die bereits in einem anderen Logistik-Leistungen-Baustein zugeordnet sind, werden in der Zuordnungsliste nicht mehr angezeigt.
- Der aktuell bearbeitete Logistik-Leistungen-Baustein behält seine eigenen gespeicherten Zuordnungen sichtbar.
- Beim Speichern werden versehentlich/manipulativ übermittelte bereits fremd zugeordnete Subbausteine zusätzlich serverseitig herausgefiltert.

## Ziel
Mehrere Logistik-Leistungen-Bausteine in einem Angebot können sauber nebeneinander verwendet werden, ohne dass derselbe Subbaustein doppelt gruppiert wird.
