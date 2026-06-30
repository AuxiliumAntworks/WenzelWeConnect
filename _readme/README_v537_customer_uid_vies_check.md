# v537 – UID-Nummer-Prüfung über EU-VIES

## Neue Funktion

Auf der Kundenanlage/-bearbeitung gibt es neben dem UID-Feld einen Button:

```text
UID prüfen
```

Betroffene Seite:

```text
/admin/customers/edit/
/admin/customers/create/
```

## Technischer Ablauf

Die Prüfung läuft serverseitig über:

```text
/admin/customers/check-vat
```

Methode:

```text
POST
```

Parameter:

- `_csrf`
- `uid_number`
- `country_code`
- `customer_id`

## VIES-Anbindung

Die Prüfung erfolgt gegen den offiziellen EU-VIES SOAP-Service:

```text
https://ec.europa.eu/taxation_customs/vies/services/checkVatService
```

Die UID wird normalisiert:

```text
ATU12345678
```

Falls kein Länderkennzeichen in der UID steht, wird das Kundenland als Fallback verwendet.

## Ergebnisanzeige

Im Kundenformular wird angezeigt:

- gültig / ungültig
- geprüfte UID
- Name laut VIES, falls geliefert
- Adresse laut VIES, falls geliefert
- Prüfdatum, falls geliefert

## Fehlerbehandlung

Wenn VIES nicht erreichbar ist oder temporär nicht antwortet, wird eine klare Warnung angezeigt.
Das Kundenformular bleibt weiterhin nutzbar.

## Logging

Die Prüfung wird über Audit protokolliert:

```text
customer.vat_checked
```

Gespeichert werden:

- UID
- gültig ja/nein
- ok ja/nein
- Meldung
