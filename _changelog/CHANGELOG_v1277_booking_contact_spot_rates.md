# v1277_booking_contact_spot_rates

## Änderung

- In den Einstellungen der allgemeinen Auftragsbuchungskontakte wurde ein eigener Kontaktbereich **Tagespreise** ergänzt.
- Titel-Vorgabe: **Auftragsbuchungen Tagespreise**.
- Der Auftragskontakt-Baustein kann diese Adresse gezielt für Angebote mit dem Baustein **Frachtkosten SPOT / freight.spot** ausgeben.
- Die Profilerkennung erkennt Spot-/Tagespreis-Angebote jetzt explizit über `freight.spot`, `freight_spot`, `spot` und Tagespreis-Bezeichnungen.
- QR-/Mailto-Betreff für Tagespreis-Auftragsbuchungen lautet nun **Auftragsbuchung Tagespreise**.

## Datenbank

- Keine Migration notwendig.
- Die Speicherung erfolgt weiterhin in `offer_settings.wenzel_booking_contacts_json`.

## Build

- Build-ID: `v1277_booking_contact_spot_rates`.
