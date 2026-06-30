# v598 - Lead-PDF mit Briefpapier

- Der PDF-Bericht eines Leads verwendet nun dasselbe zentral hinterlegte Briefpapier-PDF wie die Angebots-PDFs.
- Verwendetes Branding-Asset: `offer_letterhead_pdf`.
- Die Einstellung `pdf_use_letterhead` steuert nun auch den Leadbericht.
- Zentrale PDF-Ränder, PDF-Schriftart und Basis-Schriftgröße werden aus den Design-/PDF-Einstellungen übernommen.
- Kann das Briefpapier technisch nicht importiert werden, wird der Bericht weiterhin erzeugt und der Fehler im PHP-Log protokolliert.
