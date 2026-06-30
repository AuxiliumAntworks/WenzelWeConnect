# v1204 – Fehlerseiten im Paket unter `_error`

## Änderung

Die Fehlerseiten werden im Paket nicht mehr unter `error_docs/` abgelegt, sondern unter:

```text
_error/
```

Enthalten:

```text
_error/500.html
_error/internal_server_error.html
_error/maintenance.html
```

## Pfade

Die `.htaccess`-ErrorDocument-Verweise zeigen jetzt auf:

```text
/_error/500.html
```

Die PHP-Fallbacks suchen zuerst unter `_error/` und danach weiterhin unter `error_docs/`, damit bestehende Installationen nicht hart brechen.

## Logo/Grafiken

Die Fehlerseiten verwenden weiterhin den öffentlichen Storage-Pfad:

```text
/storage/branding/logos/wenzel-logo-dark.svg
```
