-- v1163: Intermodal-Karte Leaflet/OpenStreetMap, kontrollierte Nominatim-Suche und OSRM-Straßenrouting
CREATE TABLE IF NOT EXISTS offer_intermodal_geocode_cache (
    cache_key CHAR(40) NOT NULL PRIMARY KEY,
    query_text VARCHAR(500) NOT NULL,
    country_codes VARCHAR(40) NULL,
    latitude DECIMAL(10,7) NULL,
    longitude DECIMAL(10,7) NULL,
    display_name VARCHAR(500) NULL,
    raw_json LONGTEXT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS offer_intermodal_place_search_cache (
    cache_key CHAR(40) NOT NULL PRIMARY KEY,
    query_text VARCHAR(500) NOT NULL,
    country_codes VARCHAR(40) NULL,
    raw_json LONGTEXT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
