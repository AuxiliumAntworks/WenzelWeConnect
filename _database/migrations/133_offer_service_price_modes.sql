-- v1155: Zusätzliche Leistungsparameter für Aufpreise je Lieferung und Mann-/Zeit-Sätze.
-- Idempotent: erweitert das ENUM auf alle aktuell unterstützten Werte.
ALTER TABLE offer_service_options
  MODIFY price_mode ENUM(
    'absolute',
    'percent',
    'percent_freight',
    'man_15',
    'man_30',
    'man_hour',
    'on_request'
  ) NOT NULL DEFAULT 'absolute';
