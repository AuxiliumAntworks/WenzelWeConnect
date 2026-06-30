# v1216 – Block-Edit: ModSecurity Response-Size-Fix

## Problem

Auf `/admin/offers/block-edit/` konnte ModSecurity die Antwort blockieren:

```text
ModSecurity: Output filter: Response body too large (over limit of 1048576)
```

Auslöser war vor allem die Bearbeitungsmaske für Leistungen/Zusatzleistungen: pro Leistung wurde bisher eine komplette Länder-Checkboxliste gerendert. Bei vielen Leistungen oder kopierten Angebotsleistungen wurde die HTML-Antwort dadurch zu groß.

## Änderung

- Länder-Gültigkeit in der Angebots-Bearbeitungsmaske für Leistungen/Zusatzleistungen wird kompakt als Eingabefeld gespeichert.
- Eingabeformat: ISO-Ländercodes kommasepariert, z. B. `AT, DE, IT`.
- Leeres Feld bedeutet weiterhin: gilt für alle Länder.
- Speichern akzeptiert weiterhin die bisherige Checkbox-Struktur und zusätzlich das neue Textfeld.
- Vorschautexte zentraler Zusatzleistungen wurden auf eine kompakte Länge gekürzt.

## Nicht geändert

- Keine Änderung an ModSecurity.
- Keine globale Deaktivierung von Sicherheitsfiltern.
- Keine Änderung an Frachtmatrix/Preislogik.
- Keine Änderung an Header/Logo.
