# v1153 – Frachtkosten PDF: Gewicht/Höhe nur aus Angebots-Grunddaten

## Änderung

Die PDF-Ausgabe der normalen Frachtkostenmatrix zeigt Gewicht und Palettenhöhe nur noch aus den angebotsspezifischen Grunddaten der eingefügten Matrix an.

## Hintergrund

Gewicht und Höhe dürfen nicht aus Stammmatrix- oder Tarif-Fallbackdaten ergänzt werden, da diese Werte im Angebot individuell angepasst werden können.

## Betroffen

- `public/index.php`
- mPDF-Ausgabe
- SimplePdf-Fallback

## Verhalten

- Gewicht kommt aus `freight_matrix_basis_weight_from` / `freight_matrix_basis_weight_to`.
- Palettenhöhe kommt aus `freight_matrix_basis_pallet_height_cm`.
- Kein Fallback auf `freight_tariff_sets.max_weight_*` oder `freight_tariff_sets.pallet_height_cm`.
