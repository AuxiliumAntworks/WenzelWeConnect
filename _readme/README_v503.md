# v503 – Bearbeitungssperre dauerhaft aufheben bis zum erneuten Kundenversand

## Ziel

Wenn ein Angebot bereits an den Kunden gesendet wurde, erscheint weiterhin die Warnung.
Klickt der User auf **Trotzdem bearbeiten**, wird die Sperre aber nicht nur für diese URL aufgehoben, sondern am Angebot gespeichert.

## Neues Verhalten

1. Angebot wurde an Kunden gesendet.
2. Bearbeitung ist gesperrt.
3. User klickt **Trotzdem bearbeiten**.
4. System speichert:
   - `sent_edit_unlocked_at`
   - `sent_edit_unlocked_by`
5. Angebot und Bausteine bleiben bearbeitbar.
6. Sobald das Angebot erneut an den Kunden gesendet wird, liegt ein neuer Versandzeitpunkt nach `sent_edit_unlocked_at` vor.
7. Die Sperre greift automatisch wieder.

## Datenbank

Neue Felder in `offers`:

- `sent_edit_unlocked_at`
- `sent_edit_unlocked_by`

Die Spalten werden zusätzlich per Runtime-Ensure angelegt, damit bestehende Installationen stabil bleiben.

## Betroffene Bereiche

- Angebotsbearbeitung
- Bausteinbearbeitung
- Frachtmatrix-Bearbeitung im Angebot
- Bausteine laden / entfernen / nummerieren
- „Trotzdem bearbeiten“-Button

## Wichtig

Die Empfehlung bleibt bestehen:
- neue Version anlegen
- Angebot duplizieren

Die bewusste Ausnahme wird aber sauber gespeichert und protokolliert.
