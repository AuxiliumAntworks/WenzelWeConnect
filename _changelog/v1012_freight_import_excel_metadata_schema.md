# v1012 – Frachtimport aus Excel mit Metadaten

- Neues Excel-Zwischenablageformat unterstützt: Land, LM/Lademittel, Höhe, Gewicht und Preis.
- Tabellenkopf `Paletten | Zone 1 | Zone 2 ...` wird automatisch erkannt.
- Palettenwerte wie `1,00 PAL` bis `10,00 PAL` werden korrekt normalisiert.
- Preise mit Dezimalkomma, Tausenderpunkt und Euro-Zeichen werden korrekt gelesen.
- Das bisherige Importformat `Zonen | Land | ...` mit FP/VP/WP bleibt kompatibel.
- Metadaten werden in der Importvorschau angezeigt.
- Excel-Zwischenablage unter macOS und Windows wird unterstützt.
