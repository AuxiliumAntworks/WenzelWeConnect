-- Zusatzleistungen: eigener prozentualer Aufschlag auf die Frachtkosten.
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
    'per_booking',
    'per_aviso',
    'per_time_slot_booking',
    'percent_freight_surcharge'
  ) NOT NULL DEFAULT 'absolute', ALGORITHM=INPLACE, LOCK=NONE;
