# v1215 – Frachtmatrix: Zonen-Preisänderung HY093-Fix und negative Werte

## Fehlerbehebung
- SQLSTATE[HY093] bei der zonenweisen Preisänderung in der Angebots-Frachtmatrix behoben.
- Ursache: derselbe named PDO-Parameter wurde in einer UPDATE-Abfrage mehrfach verwendet (`:amount` bzw. `:factor`).
- Fix: getrennte Parameter für Preis- und Summenberechnung (`:amount_price`, `:amount_total`, `:factor_price`, `:factor_total`).

## Funktional
- Zonenweise Preisänderung kann positiv oder negativ sein.
- Negative Prozentwerte und negative EUR-Fixbeträge sind erlaubt.
- Endpreise werden weiterhin nicht unter 0,00 EUR gesetzt.
- UI-Texte von „Preiserhöhung“ auf „Preisänderung“ angepasst.

## Nicht verändert
- Stammmatrix bleibt unverändert.
- Angebotsliste/Freigaben bleiben unverändert.
- Header-/Logo-Logik bleibt unverändert.
- Fehlerseiten bleiben unverändert.
