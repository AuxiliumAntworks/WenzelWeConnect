# v510 – Leistungen: % der Frachtkostentabelle + Mindestwert

## Neue Kostenart

Im Baustein Leistungen gibt es eine neue Aufpreis-Art:

**% der Frachtkostentabelle**

## Neues Feld

Zusätzlich gibt es:

**Mindestwert**

## Beispielausgabe

```text
8,50 % der Frachtkostentabelle, mind. € 25,00
```

## Betroffene Bereiche

- Zentrale Leistungen
- Manuelle Leistungs-/Laufzeiten-Erfassung
- Zusatzleistungen-Ausgabe
- Preislabel in Admin/PDF

## Datenbank

Neue Spalte:

```sql
offer_service_options.minimum_value DECIMAL(12,2) NULL
```

## Preisarten

- `absolute` = Absolut je Sendung
- `percent` = Prozentual je Sendung / Frachtaufschlag
- `percent_freight` = % der Frachtkostentabelle mit optionalem Mindestwert
- `on_request` = auf Anfrage möglich

## Hinweis

Die konkrete Berechnung wird bewusst noch nicht automatisch auf eine Frachtkostensumme angewendet. Die Ausgabe ist zunächst sauber fachlich als Kostenangabe im Angebot sichtbar.
