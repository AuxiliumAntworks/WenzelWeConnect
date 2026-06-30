-- v1334: Eigener Kunden-Adresstyp Niederlassung
-- Lager und Niederlassung bleiben fachlich getrennt filter- und auswählbar.

ALTER TABLE customer_addresses
  MODIFY address_type ENUM('main','billing','shipping','loading','delivery','warehouse','branch','other')
  NOT NULL DEFAULT 'main';
