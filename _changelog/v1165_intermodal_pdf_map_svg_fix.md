# v1165 · Intermodal-Karte im PDF

## Behoben
- Im PDF fehlte die Karte des Bausteins „Intermodale Zustellung“.
- Ursache: Die Browserkarte basiert auf Leaflet/JavaScript und kann im PDF nicht ausgeführt werden. Zusätzlich war die bisherige statische SVG-Karte nur als Data-URI-Bild eingebettet, was je nach PDF-Engine nicht zuverlässig gerendert wird.

## Geändert
- PDF-Ausgabe verwendet jetzt eine direkt eingebettete, PDF-sichere SVG-Karte.
- Keine JavaScript-/Leaflet-Abhängigkeit im PDF.
- Zusätzlich wird ein HTML-Fallback mit Route/Legende ausgegeben, falls die PDF-Engine SVG nicht darstellen kann.
- Straßen- und Schienenabschnitte bleiben farblich getrennt.

## Betroffen
- `public/index.php`
