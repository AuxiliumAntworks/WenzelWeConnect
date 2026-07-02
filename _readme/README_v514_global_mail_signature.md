# v514 – Allgemeine E-Mail-Signatur

## Ziel

In den Maileinstellungen gibt es eine zentrale Signatur für alle Systemmails.

## Neue Einstellungen

Unter:

`Einstellungen → System → Mail`

neuer Bereich:

**Allgemeine E-Mail-Signatur**

Felder:

- Signatur aktiv
- Signatur-Text
- Logo-URL
- Logo-Höhe in px
- Vorschau

## Wirkung

Die Signatur wird automatisch an alle HTML-Mails angehängt:

- PDF senden
- Link senden
- intern senden
- User-Kopie
- Testmail aus Maileinstellungen

## Umsetzung

Die Signatur wird zentral über `wenzel_offer_mail_template_html()` angehängt.
Dadurch muss sie nicht in jeder Mailvorlage einzeln gepflegt werden.

## Logo

Das Logo wird als absolute öffentliche URL eingebunden, z. B.:

```text
https://weconnect.wenzel-logistics.com/path/logo.png
```

## Platzhalter im Signaturtext

Der Signaturtext unterstützt die bestehenden Mailplatzhalter, z. B.:

- `{user.name}`
- `{user.email}`
- `{offer.number}`
- `{customer.name}`

## Neue Funktionen

- `wenzel_mail_signature_html()`
- `wenzel_mail_apply_global_signature()`

## Keine Änderung

- keine Änderung an Freigabelogik
- keine Änderung an SMTP/Graph-Transport
- keine Änderung an einzelnen Mailvorlagen
