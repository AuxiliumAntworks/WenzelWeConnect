# v509 – Auftragskontakt: Editor.js-Ausgabe korrigiert

## Problem

Im PDF-Baustein Auftragskontakt wurden wartbare Texte roh als Editor.js-JSON ausgegeben, z. B.:

```json
{"time":1780477866098,"blocks":[...],"version":"2.31.6"}
```

## Ursache

Die Felder wurden im Auftragskontakt direkt escaped/ausgegeben, statt durch den Editor.js-Renderer bzw. Plain-Text-Renderer zu laufen.

## Lösung

Neue Helper:

- `wenzel_booking_contact_text_html()`
- `wenzel_booking_contact_text_plain()`

Diese erkennen Editor.js-JSON und rendern:

- Absätze korrekt
- Zeilenumbrüche korrekt
- keine rohe JSON-Ausgabe
- HTML-Fallback bleibt möglich

## Betroffene Felder

- Introtext des Auftragskontakts
- Hinweis-/Notiztext je Auftragskontakt
- Footertext des Auftragskontakts

## Keine Änderung

- keine Layoutänderung
- keine Kontaktlogikänderung
- keine Datenbankänderung
