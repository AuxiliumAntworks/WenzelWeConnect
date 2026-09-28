-- Zusatzleistungen: fester EUR-Aufpreis je Buchung, z. B. Zeitfenster-Buchung.
-- Idempotent; bestehende ENUM-Werte und ihre Reihenfolge bleiben erhalten.
ALTER TABLE offer_service_options
  MODIFY price_mode ENUM(
    'absolute',
    'percent',
    'percent_freight',
    'man_15',
    'man_30',
    'man_hour',
    'on_request',
    'per_booking'
  ) NOT NULL DEFAULT 'absolute';
