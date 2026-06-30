# v1100 – Lead intern senden: PDF-Anlage abwählbar

## Änderung
- Checkbox „PDF-Bericht des Leads“ auf `/admin/leads/send-internal` ist nicht mehr deaktiviert.
- Der PDF-Bericht wird nur noch angehängt, wenn `attach_pdf` im Formular gesetzt ist.
- Wenn der PDF-Bericht abgewählt wird, wird auch keine PDF-Datei erzeugt.
- Manuelle und aus Ansprechpartnern gewählte Empfänger bleiben unverändert.
- Lead-Dokumente können weiterhin separat ausgewählt werden.

## Technik
- Keine Datenbankänderung.
- Keine Änderung an Routing, PDF-Bericht oder Lead-Stammdaten.
- Anpassung ausschließlich im internen Lead-Mailversand.
