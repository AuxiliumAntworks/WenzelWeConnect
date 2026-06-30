# v1276 – Spot-Preisanfragen: LTL-Layout, Länder-Livesuche, Disponenten-Rolle

## Änderungen
- LTL-Daten und LTL-Relation/Länderbereich optisch ruhiger und besser bearbeitbar aufgebaut.
- Länder in LTL-/FTL-Relationen werden jetzt über die Länder-Stammdaten mit Livesuche ausgewählt, nicht mehr als freies Kommafeld gepflegt.
- Je Relation gibt es ein Absenderland und ein Empfängerland; für weitere Länderbereiche wird die ganze Relation dupliziert.
- Die bestehende LTL-Positionslogik mit mehreren Lademitteln je Relation bleibt erhalten.
- Disponenten-Auswahl zeigt ausschließlich User mit Rolle `Disponent` / `dispatcher`.
- Serverseitig werden nur User mit der Rolle `Disponent` als Empfänger akzeptiert.
- `freight.spot` verwendet dieselben Relation-/LTL-Felder und bleibt für die spätere Übernahme kompatibel.

## Technisch
- Keine neue Migration.
- CSS-Cache-Busting auf `admin-pro.css?v=1276` erhöht.
- Build-ID: `v1276_spot_ltl_layout_dispatcher_country_search`.
