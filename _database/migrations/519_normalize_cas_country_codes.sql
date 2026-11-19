-- 519_normalize_cas_country_codes.sql
-- Nutzerauftrag 18.11.2026: Länder werden als ISO-3166-Alpha-2-Code gespeichert (Vorgabe aus Migration 201,
-- AGENTS.md „Globale Länderanzeige in Adressen“). Migration 201 korrigierte nur die Österreich-Schreibweisen.
-- Beim CAS-Import vom 09.07.2026 kamen weitere Altkürzel in customers.country_code (D, I, B, F, S, SC, SL, NI, UN, GL, PO).
-- Zuordnung je Datensatz belegt (produktiv lesend am 18.11.2026): UID-Präfix und, wo vorhanden, Translogica-Land
-- (Address → Place → Country.ISOCode). Sonderfälle: GL mit UID AT und Translogica AT → AT; PO (Łódź, NIP) → PL;
-- D mit österreichischer UID, Translogica und Adresse in Deutschland (89359 Kötz) → DE.
-- Zusätzlich 4 Niederlassungen ohne Land, die mit einer Translogica-Adresse verknüpft sind (PLZ/Ort identisch).
-- Die übrigen 56 Niederlassungen ohne Land bleiben unverändert (kein Beleg).
-- Auswirkung auf Bestandsdaten: 95 Unternehmen und 4 Niederlassungen erhalten den ISO-Code; nur Datensätze mit dem
-- belegten Altwert bzw. leerem Land werden geändert (wiederholbar, parallel geänderte Werte bleiben erhalten).
-- Sicherung der Vorher-Werte: ../WeConnect-Sicherungen/20261118-laender-iso-korrektur/.
-- D → DE: 75 Unternehmen
UPDATE customers SET country_code = 'DE', updated_at = NOW()
WHERE country_code = 'D' AND id IN (1093, 1225, 1344, 1372, 1397, 3754, 5893, 5900, 5917, 5918, 5974, 6002, 6016, 6054, 6114, 6180, 6214, 6373, 6380, 6987, 7050, 7186, 7515, 7528, 7695, 7704, 7806, 8051, 8376, 8377, 8426, 8478, 8512, 8824, 9138, 9363, 9473, 9674, 9766, 10107, 10179, 10752, 11107, 11178, 11324, 11465, 11962, 12325, 12440, 12567, 12683, 12822, 12931, 12953, 12987, 13217, 13453, 13834, 13961, 14014, 14282, 14317, 14334, 14388, 14510, 14745, 14935, 14937, 14939, 14951, 14983, 15013, 15059, 15238, 15326);
-- I → IT: 5 Unternehmen
UPDATE customers SET country_code = 'IT', updated_at = NOW()
WHERE country_code = 'I' AND id IN (7271, 9836, 13677, 14410, 15182);
-- SC → CH: 4 Unternehmen
UPDATE customers SET country_code = 'CH', updated_at = NOW()
WHERE country_code = 'SC' AND id IN (557, 606, 640, 764);
-- SL → SI: 3 Unternehmen
UPDATE customers SET country_code = 'SI', updated_at = NOW()
WHERE country_code = 'SL' AND id IN (431, 947, 5936);
-- B → BE: 2 Unternehmen
UPDATE customers SET country_code = 'BE', updated_at = NOW()
WHERE country_code = 'B' AND id IN (14945, 15581);
-- F → FR: 1 Unternehmen
UPDATE customers SET country_code = 'FR', updated_at = NOW()
WHERE country_code = 'F' AND id IN (10041);
-- GL → AT: 1 Unternehmen
UPDATE customers SET country_code = 'AT', updated_at = NOW()
WHERE country_code = 'GL' AND id IN (773);
-- NI → NL: 1 Unternehmen
UPDATE customers SET country_code = 'NL', updated_at = NOW()
WHERE country_code = 'NI' AND id IN (453);
-- PO → PL: 1 Unternehmen
UPDATE customers SET country_code = 'PL', updated_at = NOW()
WHERE country_code = 'PO' AND id IN (819);
-- S → SE: 1 Unternehmen
UPDATE customers SET country_code = 'SE', updated_at = NOW()
WHERE country_code = 'S' AND id IN (14520);
-- UN → HU: 1 Unternehmen
UPDATE customers SET country_code = 'HU', updated_at = NOW()
WHERE country_code = 'UN' AND id IN (989);
-- Niederlassungen ohne Land mit Translogica-Verknüpfung (PLZ/Ort stimmen überein)
UPDATE customer_addresses SET country_code = 'DK', updated_at = NOW() WHERE id = 1257 AND (country_code IS NULL OR country_code = '');
UPDATE customer_addresses SET country_code = 'BE', updated_at = NOW() WHERE id = 1261 AND (country_code IS NULL OR country_code = '');
UPDATE customer_addresses SET country_code = 'RO', updated_at = NOW() WHERE id = 1272 AND (country_code IS NULL OR country_code = '');
UPDATE customer_addresses SET country_code = 'HU', updated_at = NOW() WHERE id = 1310 AND (country_code IS NULL OR country_code = '');
