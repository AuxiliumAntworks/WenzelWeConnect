# v1162 Intermodal-Kartenvorschau korrigiert

## Problem
Die Kartenvorschau des Bausteins „Intermodale Zustellung“ verwendete bei fehlenden Koordinaten Länder-Fallbackpunkte. Dadurch konnte die Strecke fachlich falsch dargestellt werden.

## Lösung
- Backend-Vorschau nutzt jetzt Leaflet/OpenStreetMap mit echten Latitude-/Longitude-Werten.
- Keine geschätzten Länderpositionen mehr.
- Fehlende Koordinaten werden klar angezeigt.
- Ladestelle und Abladeort können per Button „Koordinaten ermitteln“ aus der Adresse geokodiert werden.
- Intermodal-Umschlagplätze in den Einstellungen können ebenfalls per Button geokodiert werden.
- PDF-Fallback nutzt nur echte Koordinaten und zeigt bei fehlenden Koordinaten einen Hinweis statt einer falschen Karte.
- Geocode-Cache ergänzt, damit Adressen nicht unnötig mehrfach abgefragt werden.
