# v511 – Versandbuttons nach Entsperren korrekt freischalten

## Problem

Nach Klick auf **Trotzdem bearbeiten** wurde die Entsperrung zwar gespeichert, aber die Buttons

- PDF senden
- Link senden

blieben auf der Angebotsseite gesperrt.

## Ursache

Auf der Angebotsseite wurde das Angebot vor der Runtime-Schema-Prüfung und vor der Entsperrung geladen.
Dadurch fehlten im bereits vorhandenen Offer-Array die Felder:

- `sent_edit_unlocked_at`
- `sent_edit_unlocked_by`

Die zentrale Prüfung `wenzel_offer_customer_send_allowed()` konnte deshalb nicht erkennen, dass die Bearbeitung entsperrt wurde.

## Lösung

Nach:

- `wenzel_sent_offer_edit_schema_ensure()`
- `wenzel_handle_sent_edit_unlock_param()`

wird das Angebot auf der Angebotsseite neu geladen.

## Ergebnis

Die Buttons werden jetzt korrekt freigeschaltet, wenn:

1. die Freigabe vorhanden ist
2. und die Bearbeitungssperre aufgehoben wurde

Fehlt die Freigabe, bleiben die Buttons weiterhin gesperrt.
