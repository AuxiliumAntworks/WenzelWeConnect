# v1324 – Tools-Submenü breiter

## Geändert

- Das Desktop-Submenü **Tools** besitzt jetzt eine eigene Breite von 330 px.
- Der Eintrag **Entfernungsberechnung** wird vollständig und einzeilig dargestellt.
- Der horizontale Scrollbalken im Tools-Dropdown wurde entfernt.
- Vertikales Scrollen bleibt bei geringer verfügbarer Bildschirmhöhe erhalten.
- Andere Haupt- und Submenüs werden durch die Änderung nicht beeinflusst.

## Technik

- Eigene CSS-Klasse `w-tools-navbar-dropdown` am Tools-Menü.
- Stylesheet-Cache-Version auf `admin-pro.css?v=1324` erhöht.
- Keine Datenbankmigration erforderlich.
- Build-ID: `v1324_tools_dropdown_width_fix`
