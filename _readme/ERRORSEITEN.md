# Fehlerseiten

Die Fehlerseiten liegen im Paket unter `_error/`.

Wichtig: Dieser Paketstand basiert wieder vollständig auf v1204. Die unvollständigen Overlay-Pakete v1205 bis v1207 wurden nicht als Basis verwendet.

## Logo

Alle Fehlerseiten verwenden das Logo über:

```text
/storage/branding/logos/wenzel-logo-dark.svg
```

Die Größe ist bewusst an v1204 angelehnt und nur moderat erhöht:

```text
Desktop: 300 × 70 px maximal
Mobil:   245 × 54 px maximal
```

## Enthaltene Statuscodes

400, 401, 403, 405, 406, 407, 412, 414, 415, 500, 501, 502, 503 und 504.

Hinweis: Für HTTP 404 wird bewusst keine eigene `_error`-Seite gesetzt. Dadurch verwendet der Webserver/Hoster seine Server-Fehlerseite für nicht gefundene Seiten.
