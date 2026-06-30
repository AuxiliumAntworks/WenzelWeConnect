# v1429 – Einzelpreise für FTL im Tagespreis-PDF

- Der vorhandene Schalter im Baustein **„Frachtkosten Tagespreise / Frachtkosten SPOT“** wurde erweitert:
  - neu: **„Einzelpreise für Stückgut / LTL / FTL im PDF andrucken“**
- Bei aktiviertem Schalter erhalten jetzt auch FTL-Relationen im PDF die Spalte **„Einzelpreis“**.
- Der in der FTL-Relation erfasste Positionspreis wird formatiert als EUR-Betrag ausgegeben.
- Leere FTL-Einzelpreise werden wie bisher mit einem Gedankenstrich dargestellt.
- Der Gesamtpreis bleibt unverändert separat unter der gesamten Tagespreis-Aufstellung stehen.
- Freie sonstige Tagespreiszeilen erhalten weiterhin keine Einzelpreisspalte.
- Bestehende Angebote bleiben kompatibel: Es wird derselbe Datenwert `spot_show_unit_prices_pdf` verwendet.
- Keine Datenbankmigration erforderlich.
