# v1248 – Tender-Chatantworten mit Dokumentenupload

## Neu
- Chatantworten in Ausschreibungs-Preisanfragen können jetzt Dokumente/Anhänge enthalten.
- Umsetzung in der internen Admin-Ansicht und im öffentlichen Anfrage-Link.
- Antworten können nur Text, nur Dokumente oder Text + Dokumente enthalten.
- Anhänge werden direkt beim jeweiligen Chatbeitrag angezeigt und können dort heruntergeladen werden.

## Technik
- Neue Tabelle: `tender_price_request_message_attachments`.
- Neue Admin-Downloadroute: `/admin/tenders/message-attachment-download`.
- Neue öffentliche Downloadroute: `/tender/request-attachment`.
- Uploadspeicher: `storage/tender_message_attachments/{tender_id}/{request_id}/`.
- Runtime-Schema-Ensure ergänzt die Tabelle/Spalten defensiv.

## Sicherheit
- Öffentliche Downloads sind nur über gültigen Anfrage-Token möglich.
- Admin-Downloads prüfen die zugehörige Ausschreibung.
- Upload-Typen eingeschränkt auf PDF, Bilder, Office, CSV, TXT und ZIP.
- Maximalgröße je Datei: 25 MB.
