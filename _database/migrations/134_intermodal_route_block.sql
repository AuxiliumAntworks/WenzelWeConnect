-- v1161: Intermodaler Logistik-Baustein mit zentralen Umschlagplätzen

CREATE TABLE IF NOT EXISTS offer_intermodal_terminals (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(80) NULL UNIQUE,
  name VARCHAR(190) NOT NULL,
  direction VARCHAR(40) NOT NULL DEFAULT 'both',
  street VARCHAR(190) NULL,
  zip VARCHAR(30) NULL,
  city VARCHAR(120) NULL,
  country_code VARCHAR(5) NULL,
  latitude DECIMAL(10,7) NULL,
  longitude DECIMAL(10,7) NULL,
  notes TEXT NULL,
  sort_order INT NOT NULL DEFAULT 100,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NULL,
  updated_at DATETIME NULL,
  INDEX idx_intermodal_terminals_direction (direction),
  INDEX idx_intermodal_terminals_active (is_active, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO offer_structure_rules (area_key,label,parent_key,sort_order,numbering_enabled,is_superblock,is_active,created_at,updated_at)
VALUES ('intermodal_delivery','Intermodale Zustellung','logistics_container',155,1,0,1,NOW(),NOW())
ON DUPLICATE KEY UPDATE
  label=VALUES(label),
  parent_key=VALUES(parent_key),
  sort_order=VALUES(sort_order),
  numbering_enabled=1,
  is_superblock=0,
  is_active=1,
  updated_at=NOW();
