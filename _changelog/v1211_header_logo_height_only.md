# v1211 Header-Logo nur über Höhe steuern

## Änderung
- v1210-Breitenlogik vollständig zurückgenommen.
- Keine Einstellung und keine CSS-Logik für eine maximale Logo-Breite.
- Keine `max-height`-Begrenzung für das Header-Logo.
- Header-Logo wird ausschließlich über `header_logo_height` gesteuert.
- CSS-Altregeln für mobile Logo-Maximalbreiten entfernt.
- `overflow:hidden` auf Logo-/Brand-Containern entfernt, damit die eingestellte Größe sichtbar bleibt.
- Zulässiger Wertebereich für `header_logo_height` erweitert: 10–240 px.
- CSS-Cache-Version auf `admin-pro.css?v=1211` erhöht.

## Nicht verändert
- Login-Logo.
- Fehlerseiten.
- Navigation/Inhalte.
- Listen/Paginierung.
