# v1280_spot_block_price_request_logic

## Baustein Frachtkosten SPOT an neue Preisabfrage-Logik angepasst

- Baustein `freight.spot` zeigt jetzt nur noch zwei fachliche Wege:
  - direkte Eingabe der Tagespreis-Werte in die Spot-Matrix
  - Übernahme aus beantworteter Schnell-Preisanfrage
- Neue Preisanfragen werden im Baustein nicht mehr angeboten oder ausgelöst.
- Übernahmebereich zeigt nur noch beantwortete Preisanfragen mit eingetragenem Dispo-Preis.
- Übernahmebereich wurde von Select-Liste auf klare Auswahlkarten umgestellt:
  - ID / Art LTL oder FTL
  - Route / Länderbereich
  - Dispo-Preis
  - Kunde
  - Antwortdatum
  - Anzahl der daraus entstehenden Spot-Zeilen
  - Dispo-Kommentar
- Serverroute `/admin/offers/price-requests/apply-to-spot-block` blockiert Übernahmen, wenn die Preisanfrage noch nicht beantwortet ist oder kein Preis vorhanden ist.
- Bei erfolgreicher Übernahme werden mehrere LTL-/FTL-Relationen und LTL-Positionen weiterhin automatisch in Spot-Zeilen umgewandelt.
- Bestehende manuelle Spot-Zeilen bleiben bei der Übernahme erhalten.
- Keine Datenbankänderung.
