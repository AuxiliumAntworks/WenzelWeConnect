# v1240 – Ausschreibungen: Editor.js-Darstellung korrigiert

## Fehlerbehebung

- Preisanfrage-Beschreibungen wurden teilweise als rohes Editor.js-JSON angezeigt.
- Betroffen waren insbesondere Ausschreibungsdetailseite und öffentliche Anfrageansicht.

## Umsetzung

- Neuer Helper `wenzel_tender_rich_html()` rendert Tender-/Preisanfrage-Texte robust:
  - Editor.js-JSON wird als lesbarer Inhalt ausgegeben.
  - Klartext bleibt als Klartext mit Zeilenumbrüchen erhalten.
  - Leere Inhalte werden sauber abgefangen.
- Neuer Helper `wenzel_tender_rich_text()` für Formularwerte.
- Anzeige korrigiert für:
  - Ausschreibungsbeschreibung
  - Preisanfrage-Beschreibung
  - Chatnachrichten intern
  - Chatnachrichten öffentlich
  - Mailtext der Preisanfrage
- Tender-Textareas werden explizit als Klartextfelder markiert (`data-editorjs="off"`), damit neue Inhalte nicht unbeabsichtigt als Editor.js-JSON gespeichert werden.

## Build

- Build-ID: `v1240_tender_editorjs_display_fix`
