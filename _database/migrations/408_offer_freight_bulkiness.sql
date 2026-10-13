    -- Additive offer-owned notes; historical matrices and open forms remain unchanged.
    ALTER TABLE offer_freight_matrices ADD COLUMN IF NOT EXISTS bulkiness_rules_json LONGTEXT NULL, ALGORITHM=INSTANT;
