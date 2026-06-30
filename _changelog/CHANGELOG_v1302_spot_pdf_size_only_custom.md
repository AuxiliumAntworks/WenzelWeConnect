# v1302 – Frachtkosten SPOT: PDF-Größe nur bei Sonderformat

## Änderungen

- SPOT-PDF-Ausgabe angepasst: technische Abmessungen/Größe aus `dimensions` werden nur noch ausgegeben, wenn das Lademittel ein Sonderformat ist.
- Erkennung Sonderformat über Code/Bezeichnung, u. a. `CUSTOM`, `Sonderformat`.
- Normale Lademittel wie Europalette/Einwegpalette erhalten keine zusätzliche Größenzeile aus dem Abmessungsfeld.
- PDF-Tabellenkopf von „Lademittel / Größe“ auf „Lademittel“ bereinigt.
- Zweite Zeile bei Sonderformat wird mit normaler PDF-Schriftgröße ausgegeben, nicht mehr als kleiner Zusatztext.

## Fachliche Wirkung

- Beispiel normales Lademittel:
  - `Europalette 80 x 60 cm`
  - keine zusätzliche Zeile `800 × 600 cm`

- Beispiel Sonderformat:
  - `Sonderformat`
  - `800 × 600 cm`

## Prüfung

- Alle PHP-Dateien mit `php -l` geprüft: keine Syntaxfehler.
- ZIP-Integritätsprüfung durchgeführt.
