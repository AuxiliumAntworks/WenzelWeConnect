# v1250_tender_kpi_badge_equal_height

## Änderung
- KPI-/Badge-Karten auf der Ausschreibungsdetailseite optisch vereinheitlicht.
- Betroffene Karten: Ampel, Abgabefrist, Offene Preisanfragen, Fortschritt.
- Karten erhalten gleiche Höhe und einheitliche vertikale Ausrichtung.
- Fortschrittsbalken bleibt unten ausgerichtet, damit die Karte nicht höher wirkt als die anderen.

## Technik
- CSS-Klassen `w-tender-kpi-grid` und `w-tender-kpi-card` ergänzt.
- Markup der vier KPI-Karten mit den neuen Layoutklassen versehen.
- Keine Datenbankänderung.

## Build
- `WENZEL_BUILD_ID`: `v1250_tender_kpi_badge_equal_height`
