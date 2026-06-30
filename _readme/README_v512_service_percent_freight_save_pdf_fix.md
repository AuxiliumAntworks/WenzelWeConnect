# v512 – Leistungen: Aufpreisart und Mindestwert korrekt speichern/ausgeben

## Problem

Bei Leistungen wurde die neue Aufpreisart nicht korrekt gespeichert.
Im PDF fehlte dadurch auch die Ausgabe des Mindestwertes.

## Ursache

Die Tabelle `offer_service_options.price_mode` war als ENUM definiert und erlaubte bisher nur:

- `absolute`
- `percent`
- `on_request`

Der neue Wert `percent_freight` war dadurch in bestehenden Datenbanken nicht erlaubt.

## Lösung

Die Runtime-Schema-Prüfung und die Migration erweitern das ENUM auf:

- `absolute`
- `percent`
- `percent_freight`
- `on_request`

Zusätzlich bleibt die Spalte `minimum_value` erhalten bzw. wird bei Bedarf angelegt.

## Ergebnis

Die Ausgabe funktioniert jetzt:

```text
8,50 % der Frachtkostentabelle, mind. € 25,00
```

## Betroffen

- Speichern zentraler Leistungen
- Laden zentraler Leistungen
- Admin-Übersicht Leistungen
- PDF-Ausgabe Zusatzleistungen/Leistungen
