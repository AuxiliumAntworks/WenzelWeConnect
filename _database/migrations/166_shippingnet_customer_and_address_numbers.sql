-- v1373 Shipping.net-/Translogica-Kundennummer und Adressnummer getrennt je Kundenadresse
-- Diese Schemaänderung trennt Kundennummer und Adressnummer. Die fachliche Shipping.net-Zuordnung wird abschließend in Migration 167 festgelegt.

ALTER TABLE customer_external_ids
    MODIFY external_address_id VARCHAR(190) NULL;

-- Der bisherige eindeutige Schlüssel bleibt in diesem Zwischenschritt bestehen.
-- Migration 167 entfernt die Eindeutigkeit für Shipping.net fachgerecht, weil die
-- SN-Adressnummer dort ausschließlich ein Informationswert ist.
