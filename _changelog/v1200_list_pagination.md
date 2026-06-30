# v1200 – Seitenpaginierung für Listen

## Neu

- Wiederverwendbare Admin-Paginierung für Listenansichten.
- Auswahl Einträge pro Seite: 25, 50, 100.
- Seitennavigation mit Zurück/Weiter und Seitenzahlen.
- Bestehende Filter, Suche, Sortierung und Scope-Parameter bleiben in den Links erhalten.

## Umgesetzt für

- Leads
- Kunden
- Kunden-Ansprechpartner
- Angebote

## Technisch

- zentrale Helper für Pagination-State, Query-URLs und Rendering.
- SQL-Abfragen auf COUNT + LIMIT/OFFSET umgestellt.
- Standardwert: 25 Einträge pro Seite.

## Prüfung

- public/index.php: PHP-Syntaxprüfung erfolgreich.
