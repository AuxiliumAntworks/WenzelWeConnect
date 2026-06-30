# v1314 – SPOT-PDF modernisiert

## Geändert

### Frachtkosten SPOT / Tagespreis im PDF

- PDF-Ausgabe des SPOT-Bausteins neu aufgebaut.
- Leistungszeitraum und Regellaufzeit erscheinen jetzt als ruhige Infoleiste.
- Relation wird als hervorgehobene Tagespreis-Zeile dargestellt.
- Positionen werden mit mehr Weißraum und klarerer Spaltenhierarchie ausgegeben.
- Hinweise ADR/B2B/Aviso/Ladebordwand bleiben zeilenweise und werden nicht mehrfach ausgegeben.
- Gesamtpreis Tagespreis SPOT wird als klare Abschlussbox dargestellt.
- Bestehende Logik bleibt erhalten: Preis = Positionspreis, Anzahl der Lademittel multipliziert den Preis nicht.
- Seitenumbruch nach einleitendem Text vor der Matrix bleibt weiterhin unterstützt.

## Technisch

- Geändert: `public/index.php`
- Funktion: `offer_freight_spot_html()`
- Keine Datenbankmigration erforderlich.
