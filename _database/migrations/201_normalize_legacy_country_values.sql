-- Alte MSSQL-/CAS-Länderwerte wurden teilweise als "Ö" statt als ISO-Code
-- übernommen. WeConnect speichert Länder intern als ISO-3166-Alpha-2-Code;
-- die Oberfläche zeigt AT anschließend als "Österreich" an.

UPDATE customers
SET country_code = 'AT',
    updated_at = NOW()
WHERE UPPER(TRIM(country_code)) IN ('Ö', 'O', 'OE', 'A');

UPDATE customer_addresses
SET country_code = 'AT',
    updated_at = NOW()
WHERE UPPER(TRIM(country_code)) IN ('Ö', 'O', 'OE', 'A');
