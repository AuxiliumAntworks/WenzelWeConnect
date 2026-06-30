# v492 – Freigabemail-Versand

## Problem
Beim Anfordern einer Angebotsfreigabe wurde keine E-Mail an den Freigabeverantwortlichen versendet.

## Änderung
- Beim Klick auf **Freigabe anfordern** wird jetzt eine HTML-Mail an den gewählten Freigabeverantwortlichen gesendet.
- Absender und Empfänger dürfen identisch sein. Es gibt keine Self-Send-Sperre.
- Versandfehler werden im Freigabeprotokoll und, sofern vorhanden, im Mailprotokoll sichtbar protokolliert.
- Die Freigabeseite zeigt an, ob die Freigabemail versendet wurde oder ob ein Fehler aufgetreten ist.

## Platzhalter
Die Freigabemail unterstützt zusätzlich:

- `{approval.url}`
- `{approval.note}`
- `{approval.responsible.name}`
- `{approval.responsible.email}`

Die Standardwerte können über `offer_settings` überschrieben werden:

- `offer_approval_request_subject`
- `offer_approval_request_body`
