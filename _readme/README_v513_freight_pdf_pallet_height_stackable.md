# v513 – Frachtkosten-PDF: Palettenhöhe und stapelbar

## Änderungen

Im Frachtkostenbaustein wurden die Grunddaten erweitert bzw. für die PDF-Ausgabe ergänzt:

- **Palettenhöhe cm**
- **Paletten stapelbar: ja/nein**

## PDF-Ausgabe

Die Angaben werden in der Metazeile der Frachtkostentabelle ausgegeben, z. B.:

```text
Europalette · Palettenhöhe: 180 cm · Paletten stapelbar: nein · 0–800 kg
```

## Datenquellen

### Palettenhöhe

Die Palettenhöhe wird bevorzugt aus den Angebots-Grunddaten gelesen:

- `freight_matrix_basis_pallet_height_cm`

Fallback:

- `freight_tariff_sets.pallet_height_cm`

### Paletten stapelbar

Die Angabe wird im Angebotsbaustein gespeichert:

- `freight_matrix_basis_stackable`

Werte:

- `ja`
- `nein`
- leer = keine Ausgabe

## Keine Änderung

- keine Preislogikänderung
- keine Matrix-Neuberechnung
- keine Veränderung bestehender Frachtzeilen
