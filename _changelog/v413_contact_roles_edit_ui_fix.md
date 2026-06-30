# v413 – Ansprechpartner Rollen bearbeitbar

## Korrektur
- Ansprechpartnerverwaltung `/admin/offers/contacts`: Rollen sind jetzt über eine explizite Tabelle mit Button **Bearbeiten** editierbar.
- Bearbeitungsmodus für Rollen zeigt klar **Rolle bearbeiten** statt generischem Formular.
- Eigener Anker `#roles` ergänzt; Speichern einer Rolle springt zurück zum Rollenbereich.
- Abteilungen/Bereiche analog mit explizitem Bearbeiten-Button und Anker `#areas` stabilisiert.

## Ursache
Die Rollen wurden bisher nur als Label-Link im Strukturblock ausgegeben. Das war optisch nicht eindeutig und führte in der Praxis dazu, dass die Rollenverwaltung nicht sauber als bearbeitbar erkennbar bzw. bedienbar war.
