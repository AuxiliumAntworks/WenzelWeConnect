# v1154 – Frachtkosten PDF: Gewicht/Höhe aus Angebotsmatrix

- PDF-Ausgabe der Frachtkostenmatrix lädt Gewicht von/bis und Palettenhöhe jetzt zusätzlich aus der angebotsspezifischen Matrixschicht `offer_freight_matrices`.
- Quelle bleibt angebotsspezifisch: Baustein-`data_json` zuerst, danach `offer_freight_matrices` derselben `offer_id` und `block_instance_id`.
- Kein Fallback auf Stammmatrix-/Tarifdaten für Gewicht und Höhe.
- Betrifft normale Frachtkostenmatrix, nicht SPOT.
