# Installation v1438

1. Paket vollständig in das Document-Root einspielen.
2. PHP-/OPcache leeren oder PHP-FPM/FastCGI neu laden.
3. Folgende Seite öffnen:
   `/admin/offers/block-edit/?offer_id=41&id=965`
4. Im Response-Header prüfen:
   `X-Wenzel-Build: v1438_block_edit_colored_actions`
5. Reihenfolge und Farbgebung der fünf Aktionen prüfen.

## Erwartete Reihenfolge

1. Schließen
2. Baustein speichern
3. Speichern und zur Übersicht
4. Speichern und weiter
5. Fertig, Speichern und weiter

## Erwartete Farben

- Schließen: Rot
- Baustein speichern: Blau
- Speichern und zur Übersicht: Orange
- Speichern und weiter: Dunkelblau
- Fertig, Speichern und weiter: Wenzel-Grün

Keine Datenbankmigration erforderlich.
