# v1294 – Tagespreis/SPOT PDF-Ausgabe bereinigt

## Fachliche Änderungen

- PDF-Ausgabe des Bausteins **Frachtkosten SPOT / Tagespreis** überarbeitet.
- Disponenten-Kommentar wird nicht mehr in die Angebots-/PDF-Zeilen übernommen.
- Bereits bestehende übernommene Zeilen werden in der PDF-Ausgabe defensiv bereinigt: Zeilen mit `Dispo:` werden nicht mehr angedruckt.
- Einzelpreise werden im PDF nicht mehr je Position angedruckt.
- Es wird nur noch ein Gesamtpreis unterhalb der kompletten Aufstellung angezeigt.
- Absender-/Empfängerrelation wird nur noch einmal als Gruppenüberschrift ausgegeben.
- Doppelte Angaben wie `LTL Tagespreis` + dieselbe Relation in der Positionsbeschreibung werden unterdrückt.
- Technische Beschreibung `Übernommen aus Tagespreis-Preisanfrage #...` wird im PDF nicht mehr als Kundenbeschreibung angezeigt.

## Technische Änderungen

- `wenzel_spot_price_request_to_spot_rows()` schreibt keine Dispo-Kommentare und keine redundante Relation mehr in die Positionsbeschreibung.
- Neue Helferfunktionen:
  - `offer_freight_spot_clean_description_lines()`
  - `offer_freight_spot_pdf_heading()`
- `offer_freight_spot_html()` rendert SPOT-Positionen gruppiert nach Relation ohne Preis-Spalten und mit Gesamtpreis-Summe.
- `offer_freight_spot_plain()` wurde an dieselbe Ausgabelogik angepasst.

## Prüfung

- `php -l public/index.php`: OK
