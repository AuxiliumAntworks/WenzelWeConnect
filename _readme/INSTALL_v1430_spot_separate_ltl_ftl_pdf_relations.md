# Installation v1430

Das Paket vollständig über den bestehenden Stand kopieren. Es ist keine Datenbankmigration erforderlich.

## Funktionsprüfung – getrennte Schalter

1. Einen Angebotsbaustein **„Frachtkosten Tagespreise / Frachtkosten SPOT“** öffnen.
2. Im Bereich **„PDF-Preisausgabe“** prüfen, dass zwei getrennte Optionen vorhanden sind:
   - **Einzelpreise für Stückgut / LTL im PDF andrucken**
   - **Einzelpreise für FTL im PDF andrucken**
3. Nur LTL aktivieren, Baustein speichern und PDF erzeugen:
   - Stückgut/LTL zeigt die Spalte **„Einzelpreis“**.
   - FTL zeigt keine Spalte **„Relationspreis“**.
4. Nur FTL aktivieren, Baustein speichern und PDF erzeugen:
   - Stückgut/LTL zeigt keine Einzelpreisspalte.
   - FTL zeigt die Spalte **„Relationspreis“**.
5. Beide aktivieren und danach beide deaktivieren; die Ausgaben müssen jeweils unabhängig reagieren.
6. Der Gesamtpreis muss in allen Varianten separat unter allen Relationen erscheinen.

## Funktionsprüfung – Relationen

1. Mindestens zwei unterschiedliche LTL-/Stückgut-Relationen und zwei FTL-Relationen erfassen.
2. Optional zwei FTL-Relationen mit derselben Abgangs-/Zielstrecke, aber unterschiedlichem Trailer oder Preis anlegen.
3. PDF erzeugen und prüfen:
   - fortlaufende Bezeichnungen **Relation 01, Relation 02, ...**
   - eindeutige Blöcke **Abgang / Abholung** und **Ziel / Zustellung**
   - jede FTL-Relation bleibt ein eigener Block
   - FTL zeigt **Fahrzeug / Trailer**, **Beladungsart** und **Leistungsmerkmale**
   - freie Hinweise werden nicht mit der strukturierten Beladungsart doppelt ausgegeben

## Kompatibilitätshinweis

Bei einem bestehenden Datenstand aus v1429 wird ein aktivierter gemeinsamer Alt-Schalter zunächst für beide neuen Optionen übernommen. Nach dem ersten Speichern des Bausteins werden LTL und FTL getrennt gespeichert und können unabhängig eingestellt werden.
