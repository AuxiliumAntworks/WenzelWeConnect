# v1168 Intermodal PDF-Karte robust sichtbar

## Problem
Die Karte des Bausteins "Intermodale Zustellung" wurde im PDF weiterhin nicht angezeigt. Ursache ist eine zu starke Abhängigkeit von Bild-/SVG-Einbettung, die je nach mPDF-/Serverkonfiguration verworfen werden kann.

## Lösung
Die PDF-Ausgabe rendert jetzt zuerst eine mPDF-sichere HTML-/Tabellenkarte mit:

- Marker 1-4
- Straße grün
- Schiene dunkel/gestrichelt
- Stationsbezeichnungen
- Legende

Diese Darstellung benötigt keine Leaflet-/JavaScript-/SVG-/Data-URI-Unterstützung und ist daher im PDF sichtbar.

Zusätzlich bleibt ein optionales PNG als Datei-URI erhalten, falls mPDF es unterstützt. Die HTML-Karte ist aber der primäre PDF-Andruck.
