# v1349 – Design-Richtlinien für Header, Aktions-Badges, Pagination und Toasts

## Neu

- Verbindliche globale Seiten-Header-Komponente mit klarer Titelhierarchie und optionalem Aktionsbereich.
- Globale Aktionsfarben als Design-Tokens `--wc-action-positive`, `--wc-action-review` und `--wc-action-negative`.
- Neue PHP-Komponente `Ui::actionBadge()` für Annehmen, Änderung/Prüfung und Ablehnen.
- Aktionsfarben samt aktuellem Farbwert und Anwendungsbeispielen im Design-Katalog.
- Zentral gestaltete Pagination ohne seitenlokale Inline-CSS-Regeln.
- Vereinheitlichte Toast-Komponente mit maximal vier Meldungen, 44-px-Schließen-Aktion und Pause bei Hover/Fokus.
- Interaktive Beispiele und verbindliche Richtlinien im UI-Katalog.

## Integration

- Bestehende Seiten-Header verwenden zusätzlich die neuen `wc-page-header*`-Klassen.
- Bestehende `w-pagination*`- und `w-toast*`-Elemente bleiben über Kompatibilitätsklassen funktionsfähig.
- Build-ID und Asset-Versionen auf v1349 aktualisiert.

## Datenbank

Keine Datenbankmigration erforderlich. Die vorhandenen globalen Aktionsfarben werden weiter aus `offer_settings` gelesen.
