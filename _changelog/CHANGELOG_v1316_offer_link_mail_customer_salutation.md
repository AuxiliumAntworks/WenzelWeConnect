# v1316 – Link-Mail: Kundenansprechpartner-Anrede und Grußzeile

## Behoben

### Direkte Anrede in Link-Mail

Die Versandseite für Angebotslink-Mails lädt jetzt die vollständigen Daten des hinterlegten Kunden-Ansprechpartners:

- Anrede (`salutation`)
- Titel (`title`)
- Vorname
- Nachname
- E-Mail

Dadurch wird `{{customer_salutation_formal}}` korrekt aus dem im Angebot hinterlegten Ansprechpartner erzeugt, z. B.:

- `Sehr geehrter Herr Mustermann`
- `Sehr geehrte Frau Musterfrau`

Wenn kein Ansprechpartner oder keine verwertbare Anrede hinterlegt ist, bleibt der Fallback:

- `Sehr geehrte Damen und Herren`

### Grußformel / User-Name

Mailvorlagen werden jetzt defensiv normalisiert, wenn ein Signatur-/User-Platzhalter direkt an die Grußformel anschließt.

Aus:

```text
Freundliche Grüße{user.name}
```

wird beim Rendern korrekt:

```text
Freundliche Grüße
Werner Moritz
```

Gilt auch für:

- `Mit freundlichen Grüßen{user.name}`
- `{user.signature}`
- Wenzel-Signaturvariablen

## Ergänzt

Weitere doppelte Platzhaltervarianten werden im Mailkontext unterstützt:

- `{{customer_salutation_formal}}`
- `{{customer.salutation_formal}}`
- `{{offer.portal_url}}`
- `{{offer_portal_url}}`
- `{{user.name}}`
- `{{user_name}}`

## Standardvorlage Link-Mail

Die Default-Link-Mail verwendet künftig die direkte Anrede:

```text
{{customer_salutation_formal}},

unter folgendem Link können Sie unser Angebot {offer.number} - {offer.title} im Kundenportal abrufen, herunterladen und direkt darauf rückmelden.

Angebot aufrufen unter {offer.portal_url}

Für Rückfragen stehen wir gerne zur Verfügung.

Freundliche Grüße
{user.name}
```

## Technische Prüfung

- `php -l public/index.php`: keine Syntaxfehler
