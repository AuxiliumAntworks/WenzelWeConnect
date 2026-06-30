# v474 – Gesamtkontaktbaustein

Umgesetzt:

- Neuer Hauptbaustein **Kontakt** (`wenzel.contact_group`).
- Der Baustein ist im Angebot steuerbar.
- Unterbausteine werden wie bei den Fracht-/Logistikleistungen zusammengefasst:
  - `x.1` Unternehmen
  - `x.2` Ansprechpartner
  - `x.3` Auftragskontakt
- Auswahl der bestehenden Kontaktbausteine erfolgt im Editor des Gesamtbausteins.
- PDF-Ausgabe rendert die ausgewählten Kontakt-Unterbausteine gemeinsam unter dem Hauptpunkt.
- Nummerierung und „Nummerierung setzen“ berücksichtigen die Kontakt-Unterbausteine.

Hinweis:

Die Inhalte der einzelnen Kontaktbausteine bleiben weiterhin zentral in den Einstellungen wartbar.
