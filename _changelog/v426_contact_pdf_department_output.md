# v426 – Ansprechpartner im PDF nach Abteilungen

- Ansprechpartner-Platzhalter im Angebots-PDF gibt Kontakte jetzt sauber gruppiert nach Abteilungen aus.
- Berücksichtigt die PDF-Auswahl aus dem Angebot (`offer_contact_assignments.show_on_pdf`) statt pauschal alle aktiven Ansprechpartner zu drucken.
- Fallback auf zentrale PDF-Grundeinstellung (`wenzel_contacts.show_on_pdf_default`), wenn im Angebot keine Ansprechpartnerzuordnung vorhanden ist.
- Sortierung stabil nach Abteilung, Bereich, Rolle, Sortierung, Name und ID.
- Doppelte Ansprechpartner werden innerhalb einer Abteilung nur einmal ausgegeben.
- Rollen-/Funktionsdaten werden über die bestehende Signaturzeilenlogik ausgegeben; Abteilungsüberschriften stehen separat darüber.
