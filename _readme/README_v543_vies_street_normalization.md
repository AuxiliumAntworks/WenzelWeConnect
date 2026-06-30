# v543 – VIES-Vergleich: Straßen-Schreibweisen normalisiert

## Änderung

Beim Vergleich der Adresse zwischen Kundendaten und VIES werden folgende Schreibweisen gleich behandelt:

- `str`
- `str.`
- `strasse`
- `straße`
- `STR`
- `STR.`
- `STRASSE`
- `STRAẞE`

Alle Varianten werden intern auf `STRASSE` normalisiert.

## Wirkung

Beispiele ohne Abweichung:

```text
Grazer Str. 54
Grazer Straße 54
Grazer Strasse 54
GRAZER STR 54
```

Diese Unterschiede erzeugen keine Warnung mehr im VIES-Adressvergleich.
