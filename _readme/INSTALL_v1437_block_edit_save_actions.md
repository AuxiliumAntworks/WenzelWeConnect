# Installation v1437

1. Paket vollständig in das Document-Root einspielen.
2. PHP-/OPcache leeren oder PHP-FPM/FastCGI neu laden.
3. Folgende Seite öffnen:
   `/admin/offers/block-edit/?offer_id=41&id=965`
4. Im Response-Header prüfen:
   `X-Wenzel-Build: v1437_block_edit_save_actions`
5. Alle vier Speicheraktionen testen.

## Erwartetes Verhalten

- **Baustein speichern:** aktuelle Seite mit `saved=1`
- **Speichern und zur Übersicht:** `/admin/offers/show?id=41&saved=1&block_saved=1`
- **Speichern und weiter:** nächster aktiver Baustein
- **Fertig, speichern und weiter:** Status `complete`, danach nächster aktiver Baustein

Keine Datenbankmigration erforderlich.
