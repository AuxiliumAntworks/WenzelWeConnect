# v1375 – Persistente Filtereinstellungen

## Neu
- Zentrale serverseitige Filter-Memory für Admin-Übersichten.
- Filter, Suchbegriffe, Sortierung, Pagination, alphabetischer Index und Listen-Scope bleiben je Übersicht in der Benutzersession erhalten.
- Beim Wechsel in Detailansichten, Bearbeiten, Speichern und anschließender Rückkehr wird der zuletzt verwendete Listenstand automatisch wiederhergestellt.
- Nicht filterbezogene Statusparameter wie `saved=1` bleiben bei der Wiederherstellung erhalten.
- Bewusstes Zurücksetzen über den einheitlichen Parameter `_filter_reset=1`.
- Zentrale Unterstützung für Kunden, Leads, Angebote samt Papierkorb, Preisanfragen, Ausschreibungen, Umsätze, Benutzer sowie relevante Einstellungslisten.
- Clientseitige Livesuchen aktualisieren den gespeicherten Filterzustand bereits während der Eingabe.
- Scrollposition einer gefilterten Liste wird im Browser-Tab wiederhergestellt.

## Verhalten
- Hauptnavigation öffnet die zuletzt verwendete Filteransicht.
- „Zurücksetzen“, „Alle Leads“ und „Alle Angebote“ löschen den gespeicherten Filterzustand bewusst.
- Die Speicherung ist sitzungsbezogen und erzeugt keine zusätzlichen Datenbanktabellen.
