# v551 – PDF-Fehler: fehlende Strukturprofil-Funktion

## Problem

PDF-Erzeugung brach ab mit:

```text
mPDF-Ausgabe fehlgeschlagen.
Call to undefined function offer_structure_profiles_for_offer()
```

## Ursache

Die mPDF-Formatierung ruft für den Ansprechpartner-Baustein eine Profilfunktion auf, damit Ansprechpartner abhängig vom Angebotsbereich gefiltert werden können.

Diese Funktion war im Paket nicht definiert.

## Lösung

Folgende Kompatibilitätsfunktionen wurden ergänzt:

```php
offer_structure_profiles_for_offer()
offer_structure_contact_matches_profiles()
```

## Wirkung

- mPDF-Ausgabe läuft wieder
- ursprüngliche PDF-Formatierung bleibt erhalten
- Ansprechpartner können weiterhin abhängig von Straße/Schiene/Seefracht/Luftfracht gefiltert werden
- Allgemeine Kontakte bleiben sichtbar
