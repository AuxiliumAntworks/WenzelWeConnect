# v1166 – Intermodal: PDF-Karte als PNG-Fallback

## Problem
Im PDF-Angebot wurde die Intermodal-Karte trotz SVG-Fallback nicht sichtbar. mPDF rendert Inline-SVG und Browser-/Leaflet-Logik nicht zuverlässig.

## Lösung
- Für die PDF-Ausgabe wird nun serverseitig eine statische PNG-Kartengrafik erzeugt.
- Die PNG-Datei wird lokal unter `storage/generated/intermodal-maps/` gecacht.
- Einbindung erfolgt als lokales `<img>` in mPDF.
- Die Karte enthält Marker 1–4 sowie farbliche Segmenttrennung Straße/Schiene.
- Die tabellarische Routenübersicht bleibt als zusätzlicher Fallback erhalten.

## Hinweis
Die Backend-Vorschau bleibt Leaflet/OSM-basiert. Das PDF verwendet bewusst eine PDF-kompatible statische Grafik ohne JavaScript.
