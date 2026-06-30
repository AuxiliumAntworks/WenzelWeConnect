# v470 - PDF senden / Link senden / HTML-Mails

Umgesetzt:
- Button "Angebot senden" auf der Angebotsseite in "PDF senden" umbenannt.
- Neuer Button "Link senden" auf der Angebotsseite.
- Separater Versandablauf fuer Kundenportal-Link ohne PDF-Anhang.
- Separat wartbare Mailvorlage fuer "PDF senden" und "Link senden" in den Maileinstellungen.
- Angebotsmails werden als HTML-Mails versendet.
- Editor.js-Mailvorlagen werden fuer den Versand in HTML umgewandelt.
- Variablen fuer Portal-/Angebotslink ergaenzt: {offer.portal_url}, {offer.url}, {offer.admin_url}.

Hinweis:
- Der Linkversand benoetigt die Kundenportal-Spalten/Migration mit public_access_token.
