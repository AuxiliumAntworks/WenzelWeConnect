# v1267_offer_comment_editorjs_render_fix

## Fix
- Lead-Kommentare im Bereich „Kommentare / Leads zum Angebot“ werden nicht mehr als Editor.js-Roh-JSON angezeigt.
- Angebotsnotizen werden ebenfalls über denselben Renderer sauber ausgegeben.
- Neue Angebotskommentare/-notizen werden beim Speichern auf lesbaren Klartext normalisiert, falls ein Editor.js-Wert ankommt.
- Das Kommentar-/Notiz-Textarea ist explizit als Klartextfeld markiert (`data-editorjs="off"`, `data-plain-text="1"`).

## Technisch
- Neue Hilfsfunktionen:
  - `wenzel_offer_comment_plain_text()`
  - `wenzel_offer_comment_html()`
- Keine Datenbankänderung.
