# v1167 – Intermodal-Karte im PDF sichtbar machen

## Fehler
Die Karte des Bausteins „Intermodale Zustellung“ wurde im PDF weiterhin nicht angezeigt.

## Ursache
Die PDF-Ausgabe war noch von lokalen PNG-Dateipfaden bzw. erzeugten Dateien abhängig. Je nach Server-/mPDF-Konfiguration konnten diese Dateien beim Rendering nicht gelesen werden oder wurden durch Pfad-/Rechte-/open_basedir-Einschränkungen nicht eingebettet.

## Korrektur
- PDF-Karte wird jetzt als echte PNG-Grafik direkt im Speicher erzeugt.
- Die PNG-Grafik wird als `data:image/png;base64,...` direkt in das PDF-HTML eingebettet.
- Keine Abhängigkeit mehr von Leaflet, JavaScript, externen Tiles oder lokal lesbaren Bildpfaden im PDF.
- Wenn Koordinaten fehlen, wird trotzdem eine schematische Karte mit Marker 1–4 erzeugt.
- Straße bleibt grün, Schiene dunkel/gestrichelt.
- Routen-Fallback-Tabelle bleibt zusätzlich erhalten.

## Dateien
- `public/index.php`
