# Installation v1429

Paket vollständig über den bestehenden Stand kopieren. Es ist keine Datenbankmigration erforderlich.

## Funktionsprüfung

1. Einen Angebotsbaustein **„Frachtkosten Tagespreise / Frachtkosten SPOT“** öffnen.
2. Mindestens eine FTL-Relation mit Positionspreis erfassen oder aus einer beantworteten Schnell-Preisanfrage übernehmen.
3. Den Schalter **„Einzelpreise für Stückgut / LTL / FTL im PDF andrucken“** aktivieren.
4. Baustein speichern und PDF neu erzeugen.
5. Die FTL-Tabelle muss rechts die Spalte **„Einzelpreis“** mit dem Relationspreis zeigen.
6. Der Gesamtpreis muss zusätzlich weiterhin unter allen Tagespreispositionen erscheinen.
7. Schalter deaktivieren und erneut prüfen: Die Einzelpreisspalte darf dann bei Stückgut, LTL und FTL nicht angezeigt werden.
