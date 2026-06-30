# v520 – Frachtkosten Spot als Logistik-Subbaustein

## Änderung

Der Baustein **Frachtkosten Spot** kann jetzt dem Logistik-Überbaustein zugeordnet werden.

## Betroffen

- Auswahl der Logistik-Subbausteine
- automatische Logistik-Zuordnung
- PDF-Ausgabe im Logistikblock
- automatische Angebotsstruktur / Nummerierung

## Neue Erkennung

Neue Funktion:

```php
offer_is_freight_spot_pdf_block()
```

Diese erkennt Spot-Fracht über:

- Blockcode `freight.spot`
- Blockcode `freight_costs.spot`
- Gruppe `freight_spot`
- Editor-Typ `freight_spot`

## Verhalten

Frachtkosten Spot wird im Logistikblock unter dem Abschnitt **Frachtkosten** geführt.

Beispiel:

```text
1 Logistik-Leistungen
1.1 Destinationen
1.2 Frachtkosten
    - Frachtkosten-Tabelle oder Frachtkosten Spot
1.3 Laufzeiten
1.4 Zusatzleistungen
```

## Keine Änderung

- keine Datenbankänderung
- keine Preislogikänderung
- keine Änderung am Spot-Editor
