# v1233 – Kundenspezifische Standard-Zuständigkeit für Angebote

## Neu
- Im Kundenstamm können Innendienst und Außendienst als Standard-Zuständigkeit für Angebote hinterlegt werden.
- Kundendetailseite: neue Karte „Zuständigkeit Angebote“ inklusive Direkt-Speichern.
- Kundenbearbeitung: Felder „Innendienst Standard“ und „Außendienst Standard“ ergänzt.
- Angebotsanlage: Neue Angebote übernehmen die beim Kunden hinterlegten Standardkontakte automatisch.
- Beim Kundenwechsel in der Angebotsanlage werden die kundenspezifischen Standardkontakte live übernommen.

## Technik
- Neue Kundenspalten: `default_processor_contact_id`, `default_sales_contact_id`.
- Neue Migration: `_database/migrations/144_customer_default_offer_contacts.sql`.
- Zusätzliche robuste Helper für Wenzel-Kontakte nach Angebotsrolle.
- Build-ID: `v1233_customer_default_offer_contacts`.
