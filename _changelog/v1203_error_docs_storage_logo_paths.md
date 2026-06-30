# v1203 Fehlerseiten: Plesk error_docs + Storage-Logo

## Änderung
- 500-Fehlerseite zusätzlich nach `error_docs/500.html` gelegt.
- Plesk-kompatibler Alias `error_docs/internal_server_error.html` ergänzt.
- Logo wird nicht mehr Base64 eingebettet, sondern aus `/storage/branding/logos/wenzel-logo-dark.svg` geladen.
- `ErrorDocument 500/502/503/504` zeigt jetzt auf `/error_docs/500.html`.
- PHP-Fallbacks suchen zuerst im Hosting-Ordner `root/error_docs/` und fallen danach auf die alte `public/errors/500.html` zurück.

## Hintergrund
Auf dem Host liegen Grafiken unter `root/httpdocs/public/storage/`, Fehlerseiten unter `root/error_docs/`.
