# v1136 – Frachtkosten im Angebot neu aufsetzen

## Schwerpunkt
- Frachtkosten-Bearbeitung stärker als Angebotsmatrix statt Stammmatrix-Bearbeitung umgesetzt.
- Grunddaten der Matrix werden robust als Baustein-/Angebotsdaten gespeichert.
- Zeilenbezeichnungen werden nicht mehr in der Stammmatrix geändert, sondern nur in den Angebotszeilen.
- Zonenweise Preiserhöhung für Angebotsmatrix ergänzt.

## Details
- Neue Aktion `apply_offer_matrix_zone_adjustment` im Frachtkostenbaustein.
- UI-Block „Zonenweise Preiserhöhung“ in Schritt 3 ergänzt.
- Ausgewählte Zonen können prozentual erhöht werden, ohne die Stammmatrix zu verändern.
- Matrixzeilen-Löschung bleibt angebotsbezogen.
- Grunddaten-Speicherung funktioniert auch, wenn keine Stammmatrix-ID sauber übergeben wurde.

## Hinweis
Die vollständige neue KAL-200-Architektur mit separaten Tabellen für `offer_freight_matrices` und flexible Matrixzellen ist damit vorbereitet, aber noch nicht als große Datenbankmigration erzwungen. Der Patch stabilisiert den bestehenden Datenbestand ohne riskanten Umbau bestehender Live-Tabellen.
