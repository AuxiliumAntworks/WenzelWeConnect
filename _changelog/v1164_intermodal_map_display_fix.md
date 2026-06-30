# v1164 – Intermodal-Karte Darstellungsfix

## Behoben

- Die Leaflet-Kartenvorschau konnte durch literal ausgegebene `\\n`-Sequenzen im Inline-JavaScript komplett ausfallen.
- Diese Sequenzen wurden aus der Kartenvorschau entfernt, damit der Browser das JavaScript korrekt parsen kann.
- Leaflet-Ladevorgang robuster gemacht: Wenn ein Leaflet-Script bereits im DOM ist, wartet die Karte jetzt aktiv auf `window.L`, statt nur einmal nach kurzer Zeit zu initialisieren.
- Fallback-Anzeige bleibt bestehen, wenn Leaflet/CDN nicht geladen werden kann.

## Prüfung

- PHP-Syntaxprüfung: `public/index.php`
