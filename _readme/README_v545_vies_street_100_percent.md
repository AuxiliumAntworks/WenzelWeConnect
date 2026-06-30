# v545 – VIES-Adressvergleich: Straßen-Schreibweisen = 100 %

## Änderung

Folgende Schreibweisen werden beim VIES-Adressvergleich exakt gleich normalisiert:

- `Str`
- `Str.`
- `Strasse`
- `Straße`
- `STR`
- `STR.`
- `STRASSE`
- `STRAẞE`

Alle Varianten werden intern auf denselben Token normalisiert:

```text
STRASSE
```

## Wirkung

Diese Unterschiede ergeben im Vergleich keinen Abzug mehr, sondern gelten als identisch.

Beispiele mit 100 %:

```text
Grazer Str. 54
Grazer Straße 54
Grazer Strasse 54
GRAZER STR 54
```

Zusätzlich werden zusammengezogene Schreibweisen berücksichtigt:

```text
Grazerstrasse 54
Grazer Straße 54
```
