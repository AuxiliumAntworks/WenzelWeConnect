# v1353 – Terminmails nur bei tatsächlicher Änderung

- Outlook-Termine mit Kunden/Teilnehmern werden bei einer normalen Lead-Speicherung nicht mehr pauschal erneut aktualisiert.
- Vor und nach dem Speichern wird ein terminrelevanter Snapshot verglichen.
- Eine Outlook-Aktualisierung mit möglicher Teilnehmer-Mail erfolgt nur bei tatsächlicher Änderung von Terminart, Kunde, Angebot, Verantwortlichem, Betreff, Ort, Teams-Status, Beschreibung, Beginn, Ende oder Teilnehmern.
- Änderungen an Status, Ergebnis, Wiedervorlage und anderen internen Lead-Daten lösen keine erneute Terminmail aus.
- Neue Termine werden weiterhin angelegt und die eingetragenen Teilnehmer erhalten die reguläre Termineinladung.
- Outlook-Erinnerungen sind für Kundentermine verbindlich deaktiviert (`isReminderOn=false`, `reminderMinutesBeforeStart=0`).
- Interne Wiedervorlagen und Erinnerungen für andere Leadarten bleiben unverändert.
- Audit-Eintrag `lead.outlook.appointment_unchanged_skipped` dokumentiert übersprungene, unveränderte Termine.
- Keine Datenbankmigration erforderlich.
- Massen-Synchronisationen und normale manuelle Sync-Aufrufe schreiben bestehende Kundentermine nicht neu und lösen dadurch keine Teilnehmer-Mails aus.
- Die bewusste Einzelaktion „Outlook-Termin neu erstellen“ bleibt als explizite Ausnahme erhalten und kann eine neue Termineinladung senden.
