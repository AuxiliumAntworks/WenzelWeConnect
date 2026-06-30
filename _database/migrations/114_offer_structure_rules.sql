-- v525: Wartungsmodul Angebotsstruktur
-- Strukturregeln für Reihenfolge, Überbausteine und Nummerierung.

CREATE TABLE IF NOT EXISTS offer_structure_rules (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    area_key VARCHAR(80) NOT NULL UNIQUE,
    label VARCHAR(180) NOT NULL,
    parent_key VARCHAR(80) NULL,
    sort_order INT NOT NULL DEFAULT 100,
    numbering_enabled TINYINT(1) NOT NULL DEFAULT 1,
    is_superblock TINYINT(1) NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO offer_structure_rules (area_key,label,parent_key,sort_order,numbering_enabled,is_superblock,is_active,created_at,updated_at) VALUES
('front','Deckblatt / Einleitung',NULL,0,0,0,1,NOW(),NOW()),
('logistics_container','Logistik-Bausteine',NULL,100,1,1,1,NOW(),NOW()),
('road_destination','Destinationen','logistics_container',110,1,0,1,NOW(),NOW()),
('road_freight','Frachtkosten','logistics_container',120,1,0,1,NOW(),NOW()),
('road_transit','Laufzeiten','logistics_container',130,1,0,1,NOW(),NOW()),
('road_additional','Zusatzleistungen','logistics_container',140,1,0,1,NOW(),NOW()),
('rail','Schiene','logistics_container',150,1,0,1,NOW(),NOW()),
('sea','Seefracht','logistics_container',160,1,0,1,NOW(),NOW()),
('air','Luftfracht','logistics_container',170,1,0,1,NOW(),NOW()),
('charges_container','Zuschläge & Mehrkosten',NULL,200,1,1,1,NOW(),NOW()),
('charges_extra','Mehrkosten','charges_container',210,1,0,1,NOW(),NOW()),
('charges_surcharge','Zuschläge','charges_container',220,1,0,1,NOW(),NOW()),
('charges_insurance','Versicherung','charges_container',230,1,0,1,NOW(),NOW()),
('contact_container','Kontakt',NULL,950,1,1,1,NOW(),NOW()),
('contact_company','Unternehmen','contact_container',960,1,0,1,NOW(),NOW()),
('contact_persons','Ansprechpartner','contact_container',970,1,0,1,NOW(),NOW()),
('contact_booking','Auftragskontakt', 'contact_container',980,1,0,1,NOW(),NOW()),
('general','Allgemein / Sonstige Bausteine',NULL,700,1,0,1,NOW(),NOW()),
('terms','Bedingungen',NULL,800,1,0,1,NOW(),NOW())
ON DUPLICATE KEY UPDATE
    label=VALUES(label),
    parent_key=VALUES(parent_key),
    sort_order=VALUES(sort_order),
    numbering_enabled=VALUES(numbering_enabled),
    is_superblock=VALUES(is_superblock),
    is_active=VALUES(is_active),
    updated_at=NOW();
