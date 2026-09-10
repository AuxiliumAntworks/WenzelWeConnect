-- Follow-up to 315: the observed Hafenstrasse record uses a different Wien-Sued
-- coordinate pair, so the exact guard in 315 intentionally did not match it.
-- Confirmed terminal: https://www.wiencont.com/downloads/SEB_DE.pdf
-- Correct only this observed code/address/coordinate combination. Other manual
-- positions and existing offer snapshots are deliberately left untouched.
START TRANSACTION;
UPDATE offer_intermodal_rail_segments
SET status = 'unreviewed', is_verified = 0, revision = revision + 1, updated_at = NOW()
WHERE from_terminal_id IN (
    SELECT id FROM offer_intermodal_terminals
    WHERE code = 'aut_wiencont' AND country_code = 'AT'
      AND TRIM(street) = 'Hafenstraße 8/10'
      AND ABS(latitude - 48.1369980) < 0.000001
      AND ABS(longitude - 16.3687256) < 0.000001
) OR to_terminal_id IN (
    SELECT id FROM offer_intermodal_terminals
    WHERE code = 'aut_wiencont' AND country_code = 'AT'
      AND TRIM(street) = 'Hafenstraße 8/10'
      AND ABS(latitude - 48.1369980) < 0.000001
      AND ABS(longitude - 16.3687256) < 0.000001
);
UPDATE offer_intermodal_terminals
SET latitude = 48.1813370, longitude = 16.4671820, updated_at = NOW()
WHERE code = 'aut_wiencont' AND country_code = 'AT'
  AND TRIM(street) = 'Hafenstraße 8/10'
  AND ABS(latitude - 48.1369980) < 0.000001
  AND ABS(longitude - 16.3687256) < 0.000001;
COMMIT;
