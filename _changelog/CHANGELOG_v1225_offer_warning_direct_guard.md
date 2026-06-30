# v1225 – Angebotsseite: direkte Guards gegen PHP-Warnungen

## Behoben
- `Undefined array key "email"` und `Undefined array key "phone"` in der Angebotsanzeige behoben.
- `Undefined variable $sentEditOverride` in der Baustein-/Vorlagen-Ausgabe zusätzlich abgesichert.

## Technische Änderung
- Angebotsdaten werden nach dem Refresh-SELECT mit Default-Werten per `array_replace()` normalisiert.
- Keine direkten Zugriffe mehr auf optionale Kundenfelder ohne `??`-Fallback.
- `$sentEditOverride` und `$sentEditQuerySuffix` werden direkt im Show-Kontext und unmittelbar vor der Baustein-Ausgabe initialisiert.
