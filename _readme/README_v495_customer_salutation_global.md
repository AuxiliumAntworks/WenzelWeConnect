# v495 – Globale Briefanrede aus Kunden-Ansprechpartner

## Ziel
Die formelle Briefanrede des Kunden wird zentral aus dem beim Angebot gewählten Kunden-Ansprechpartner erzeugt.

## Neue Variablen

### Ohne Komma
- `{{customer_salutation_formal}}`
- `{customer.salutation_formal}`

Beispiele:
- `Sehr geehrter Herr Mustermann`
- `Sehr geehrte Frau Hofer`

### Mit Komma
- `{{customer_salutation_formal_comma}}`
- `{customer.salutation_formal_comma}`

Beispiele:
- `Sehr geehrter Herr Mustermann,`
- `Sehr geehrte Frau Hofer,`

### Weitere Variablen
- `{{customer_salutation_short}}`
- `{customer.salutation_short}`
- `{{customer_lastname}}`
- `{customer.lastname}`

## Bestehende Kompatibilität
`{{customer_salutation}}` und `{{kunde_anrede}}` bleiben unverändert und liefern weiterhin die Anrede mit Komma.

## Fallback
Wenn kein passender Ansprechpartner oder keine eindeutige Anrede vorhanden ist:

- ohne Komma: `Sehr geehrte Damen und Herren`
- mit Komma: `Sehr geehrte Damen und Herren,`

## Einsatzbereiche
Die Variablen sind in Textbausteinen, PDF-Einleitungen und Mailvorlagen verfügbar.
