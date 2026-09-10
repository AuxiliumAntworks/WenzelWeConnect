-- Correct only the confirmed erroneous Wiencont position; preserve later manual corrections.
-- Source: https://www.wiencont.com/downloads/SEB_DE.pdf (GPS 48.181337, 16.467182).
-- Existing offer snapshots are intentionally not rewritten.
START TRANSACTION;
UPDATE offer_intermodal_rail_segments
SET is_verified = 0, revision = revision + 1, updated_at = NOW()
WHERE from_terminal_id IN (SELECT id FROM offer_intermodal_terminals WHERE code = 'aut_wiencont' AND country_code = 'AT' AND ABS(latitude - 48.1331812) < 0.000001 AND ABS(longitude - 16.3681598) < 0.000001)
   OR to_terminal_id IN (SELECT id FROM offer_intermodal_terminals WHERE code = 'aut_wiencont' AND country_code = 'AT' AND ABS(latitude - 48.1331812) < 0.000001 AND ABS(longitude - 16.3681598) < 0.000001);
UPDATE offer_intermodal_terminals
SET latitude = 48.1813370, longitude = 16.4671820, updated_at = NOW()
WHERE code = 'aut_wiencont' AND country_code = 'AT' AND ABS(latitude - 48.1331812) < 0.000001 AND ABS(longitude - 16.3681598) < 0.000001;
COMMIT;
