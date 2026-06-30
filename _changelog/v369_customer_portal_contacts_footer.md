# v369 - Kundenportal Ansprechpartner & Footer

## Kundenportal
- Innendienst und Außendienst werden im öffentlichen Kundenportal nicht mehr als getrennte Karten ausgegeben.
- Beide Kontakte erscheinen gesammelt unter der neutralen Überschrift „Ansprechpartner“.
- Doppelte Kontakte werden automatisch zusammengeführt, falls Innen- und Außendienst dieselbe Person sind.
- Die Card „Kundenportal-Ausbau“ wurde entfernt.

## Kundenportal-Einstellungen
- Die Fußzeile des Kundenportals ist unter `/admin/settings/customer-portal` wartbar.
- Administrierbar sind:
  - Footer-Bezeichnung
  - Footer-Text
  - Linktext und URL für Webseite
  - Linktext und URL für Impressum
- Die öffentliche Kundenportal-Seite rendert diese Footer-Daten automatisch.

## Migration
- Neue Migration: `091_customer_portal_footer_settings.sql`
