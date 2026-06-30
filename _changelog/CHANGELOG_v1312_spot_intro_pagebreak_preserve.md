# v1312 – SPOT-Einleitung vor Seitenumbruch erhalten

## Behoben

- Der einleitende Text vor der SPOT-Matrix bleibt erhalten, wenn `{{pdf_pagebreak}}` am Ende der SPOT-Beschreibung steht.
- Der Seitenumbruch wird nicht mehr innerhalb der SPOT-Meta-Tabelle gerendert.
- Ablauf im PDF: Einleitung / Leistungszeitraum / Regellaufzeit / Beschreibung → Seitenumbruch → SPOT-Matrix.
- Falls nach dem Seitenumbruch-Platzhalter noch weiterer Beschreibungstext steht, wird dieser auf der neuen Seite vor der Matrix ausgegeben.
- Plaintext-/Fallback-Ausgabe entfernt den Seitenumbruch-Platzhalter weiterhin unsichtbar.

## Technisch

- `offer_freight_spot_html()` trennt `spot_service_description` an `{{pdf_pagebreak}}` vor dem Aufbau der Meta-Tabelle.
- mPDF bekommt keine Pagebreak-Marker innerhalb von Tabellenzellen.
- Build-ID: `v1312_spot_intro_pagebreak_preserve`.
