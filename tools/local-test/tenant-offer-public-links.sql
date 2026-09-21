CREATE TABLE tenant_offer_public_links (
 token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
 tenant_id INT UNSIGNED NOT NULL,
 offer_id INT UNSIGNED NOT NULL,
 is_enabled TINYINT UNSIGNED NOT NULL DEFAULT 0 CHECK(is_enabled IN(0,1)),
 created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 FOREIGN KEY(tenant_id,offer_id) REFERENCES offers(tenant_id,id) ON DELETE RESTRICT,
 INDEX(tenant_id,offer_id)
) ENGINE=InnoDB;
