# v1018 – Excel-Metadaten für kundenspezifische Frachtmatrix

Unter `/admin/offers/freight/` wird bei einem Excel-Import die erkannte Höhe aus einer Metazeile wie

```text
Höhe\t50\tcm
```

als `freight_matrix_basis_pallet_height_cm` im Datenbestand des geöffneten Frachtkosten-Bausteins gespeichert.

Damit wird die Palettenhöhe im Angebots-PDF aus den kundenspezifischen Matrix-Grunddaten ausgegeben.

Es ist keine Migration notwendig.
