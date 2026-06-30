# v1353 – Terminbenachrichtigungen

## Verhalten

- Neuer Termin mit Teilnehmern: Outlook sendet die reguläre Termineinladung.
- Terminrelevante Änderung gespeichert: Outlook aktualisiert den Termin und kann eine Änderungsnachricht an Teilnehmer senden.
- Nur Status, Ergebnis, Wiedervorlage oder interne Daten geändert: kein Outlook-PATCH, keine neue Teilnehmer-Mail.
- Kundentermine enthalten keine Outlook-Erinnerung.

## Terminrelevante Felder

- Terminart
- Kunde / Angebot
- verantwortlicher Benutzer
- Betreff
- Ort / Teams-Besprechung
- öffentliche Beschreibung
- Beginn und Ende
- Teilnehmer

Keine Datenbankmigration erforderlich.

## Wartungsaktionen

Massen-Sync und allgemeiner manueller Sync ändern bestehende Kundentermine nicht. Soll ein Termin bewusst neu angelegt werden, ist am einzelnen Lead die Aktion „Outlook-Termin neu erstellen“ zu verwenden; diese Aktion kann eine neue Einladung an Teilnehmer auslösen.
