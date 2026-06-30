# v1213 – Frachtkosten: zonenweise Preiserhöhung in % oder EUR

## Neu
- In der kundenspezifischen Frachtmatrix kann die zonenweise Preiserhöhung wahlweise als Prozentwert oder als fixer EUR-Betrag je Preisfeld angewendet werden.
- Die Stammmatrix bleibt unverändert; geändert werden nur die Angebotsdaten.

## Technisch
- Action `apply_offer_matrix_zone_adjustment` unterstützt `zone_adjustment_mode=percent|amount`.
- Fixbetrag wird mit `net_price + amount` berechnet und gegen negative Preise abgesichert.
- Historie `offer_freight_price_adjustments` erhält `amount_value`.
