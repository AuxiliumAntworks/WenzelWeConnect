# v1201 HTML-Fehlerseite 500

## Neu

- Statische HTML-Fehlerseite für HTTP 500 unter `public/errors/500.html`.
- Zusätzlich Alias `public/error-500.html`.
- Logo aus `storage/branding/logos/wenzel-logo-dark.svg` wurde direkt in die Fehlerseite eingebettet, damit die Seite auch bei PHP-/Routingfehlern ohne weitere Asset-Route funktioniert.

## Serverintegration

- `ErrorDocument 500`, `502`, `503`, `504` in `public/.htaccess` ergänzt.
- Fallback für Projekt-Root-Webroot in `.htaccess` ergänzt.
- Admin-Fatal-Error-Fallback rendert jetzt die neutrale 500-Fehlerseite statt technischer Fehlermeldung.
- Globaler PHP-Fatal-Shutdown-Fallback in `public/index.php` ergänzt.

## Sicherheit

- Keine technischen Details auf der Fehlerseite.
- Fehlerdetails werden serverseitig ins Error-Log geschrieben.
- `X-Robots-Tag: noindex, nofollow, noarchive, nosnippet` bleibt aktiv.
