# v1209 – 404 Server-Fehlerseite verwenden

## Änderung

- `ErrorDocument 404 /_error/404.html` wurde aus `.htaccess` entfernt.
- `ErrorDocument 404 /_error/404.html` wurde aus `public/.htaccess` entfernt.
- Die eigenen 404-Dateien `_error/404.html` und `_error/not_found.html` wurden aus dem Paket entfernt, damit 404 nicht versehentlich als Custom-Errorseite ausgeliefert wird.

## Ergebnis

Für HTTP 404 greift wieder die Server-/Hoster-Fehlerseite.
Die übrigen Custom-Fehlerseiten unter `_error/` bleiben unverändert aktiv.
