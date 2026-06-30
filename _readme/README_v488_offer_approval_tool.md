# v488 – Angebotsfreigabe / Freigabetool

## Ziel
Angebote dürfen erst nach interner Freigabe an Kunden gesendet werden.

## Workflow
1. Angebot wird erstellt/bearbeitet.
2. Auf der Angebotsseite wird ein Freigabeverantwortlicher aus den Wenzel-Ansprechpartnern gewählt.
3. Freigabe wird angefordert.
4. Freigabeverantwortlicher kann freigeben oder ablehnen.
5. Erst bei Status **Freigegeben** werden die Buttons **PDF senden** und **Link senden** für Kunden aktiv.
6. **Intern senden** bleibt jederzeit möglich und setzt das Angebot nicht auf „gesendet“.

## Status auf der Angebotsseite
Die Angebotsseite zeigt:

- Freigabestatus
- Freigabeverantwortlichen
- Freigabe-/Ablehnungsnotiz
- Aktionen: Freigabe anfordern, freigeben, ablehnen

## Bearbeitung nach Kundenversand
Wurde ein Angebot bereits an den Kunden versendet oder zugestellt, wird beim Bearbeiten eine Warnseite angezeigt.

Der User kann dann wählen:

- neue Version anlegen
- Angebot duplizieren
- trotzdem bearbeiten

## Datenbank
Neue Spalten in `offers`:

- `approval_status`
- `approval_responsible_contact_id`
- `approval_requested_by`
- `approval_requested_at`
- `approval_decided_by`
- `approval_decided_at`
- `approval_note`

Neue Tabelle:

- `offer_approval_log`
