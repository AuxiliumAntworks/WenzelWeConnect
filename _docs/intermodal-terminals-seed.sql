-- Testdaten für die 3 statisch hinterlegten Bahnlinien
-- (Duisburg-Wels, Poznań-Zduńska Wola-Wien-Wels, Belgrad-Graz-Wels),
-- siehe app/data/intermodal-rail-lines.json.
--
-- Direkt gegen die Produktions-/Test-Datenbank ausführen, z.B.:
--   mysql -h <host> -u <user> -p wenzel_db < _docs/intermodal-terminals-seed.sql
--
-- Hinweis: Das Admin-Formular (Einstellungen -> Intermodal-Umschlagplätze)
-- bietet aktuell nur DE/AT/PL/RS im Länder-Dropdown an. Die Stationen in
-- Tschechien, Kroatien und Slowenien sind trotzdem funktionsfähig (das
-- Zuordnen zur Bahnlinie erfolgt rein über Latitude/Longitude), zeigen im
-- Formular beim Bearbeiten aber ggf. kein passendes Länder-Dropdown-Feld an.

INSERT INTO offer_intermodal_terminals
  (code, name, direction, street, zip, city, country_code, latitude, longitude, notes, sort_order, is_active, created_at, updated_at)
VALUES
  -- Linie: Duisburg - Wels
  ('duisburg_hbf',      'Duisburg Hbf',              'both', NULL, NULL, 'Duisburg',   'DE', 51.4344000,  6.7623000, 'Linie Duisburg-Wels', 100, 1, NOW(), NOW()),
  ('koeln_hbf',         'Köln Hbf',                  'both', NULL, NULL, 'Köln',       'DE', 50.9413000,  6.9583000, 'Linie Duisburg-Wels', 110, 1, NOW(), NOW()),
  ('frankfurt_hbf',     'Frankfurt(Main) Hbf',       'both', NULL, NULL, 'Frankfurt am Main', 'DE', 50.1072000,  8.6633000, 'Linie Duisburg-Wels', 120, 1, NOW(), NOW()),
  ('nuernberg_hbf',     'Nürnberg Hbf',              'both', NULL, NULL, 'Nürnberg',   'DE', 49.4453000, 11.0824000, 'Linie Duisburg-Wels', 130, 1, NOW(), NOW()),
  ('regensburg_hbf',    'Regensburg Hbf',            'both', NULL, NULL, 'Regensburg', 'DE', 49.0134000, 12.1016000, 'Linie Duisburg-Wels', 140, 1, NOW(), NOW()),
  ('passau_hbf',        'Passau Hbf',                'both', NULL, NULL, 'Passau',     'DE', 48.5763000, 13.4526000, 'Linie Duisburg-Wels', 150, 1, NOW(), NOW()),

  -- Gemeinsamer Endpunkt aller 3 Linien
  ('linz_hbf',          'Linz Hbf',                  'both', NULL, NULL, 'Linz',       'AT', 48.2900000, 14.2923000, 'Gemeinsam: alle 3 Linien', 160, 1, NOW(), NOW()),
  ('wels_hbf',           'Wels Hbf',                 'both', NULL, NULL, 'Wels',       'AT', 48.1567000, 14.0304000, 'Zielpunkt: alle 3 Linien', 170, 1, NOW(), NOW()),

  -- Linie: Poznań - Zduńska Wola - Wien - Wels
  ('poznan_glowny',     'Poznań Główny',             'both', NULL, NULL, 'Poznań',     'PL', 52.4010000, 16.9019000, 'Linie Poznań-Wels', 200, 1, NOW(), NOW()),
  ('zdunska_wola',      'Zduńska Wola',              'both', NULL, NULL, 'Zduńska Wola', 'PL', 51.5975000, 18.9494000, 'Linie Poznań-Wels', 210, 1, NOW(), NOW()),
  ('czestochowa',       'Częstochowa',               'both', NULL, NULL, 'Częstochowa', 'PL', 50.8118000, 19.1203000, 'Linie Poznań-Wels', 220, 1, NOW(), NOW()),
  ('katowice',          'Katowice',                  'both', NULL, NULL, 'Katowice',   'PL', 50.2591000, 19.0215000, 'Linie Poznań-Wels', 230, 1, NOW(), NOW()),
  ('ostrava_hbf',       'Ostrava hl.n.',             'both', NULL, NULL, 'Ostrava',    'CZ', 49.8365000, 18.2929000, 'Linie Poznań-Wels', 240, 1, NOW(), NOW()),
  ('breclav',           'Břeclav',                   'both', NULL, NULL, 'Břeclav',    'CZ', 48.7593000, 16.8823000, 'Linie Poznań-Wels', 250, 1, NOW(), NOW()),
  ('wien_hbf',          'Wien Hbf',                  'both', NULL, NULL, 'Wien',       'AT', 48.1856000, 16.3919000, 'Linie Poznań-Wels', 260, 1, NOW(), NOW()),

  -- Linie: Belgrad - Graz - Wels
  ('beograd_centar',    'Beograd Centar',            'both', NULL, NULL, 'Beograd',    'RS', 44.8025000, 20.4497000, 'Linie Belgrad-Wels', 300, 1, NOW(), NOW()),
  ('novi_sad',          'Novi Sad',                  'both', NULL, NULL, 'Novi Sad',   'RS', 45.2551000, 19.8452000, 'Linie Belgrad-Wels', 310, 1, NOW(), NOW()),
  ('vinkovci',          'Vinkovci',                  'both', NULL, NULL, 'Vinkovci',   'HR', 45.2872000, 18.8058000, 'Linie Belgrad-Wels', 320, 1, NOW(), NOW()),
  ('zagreb_glavni',     'Zagreb Glavni kolodvor',    'both', NULL, NULL, 'Zagreb',     'HR', 45.8006000, 15.9773000, 'Linie Belgrad-Wels', 330, 1, NOW(), NOW()),
  ('maribor',           'Maribor',                   'both', NULL, NULL, 'Maribor',    'SI', 46.5547000, 15.6459000, 'Linie Belgrad-Wels', 340, 1, NOW(), NOW()),
  ('graz_hbf',          'Graz Hbf',                  'both', NULL, NULL, 'Graz',       'AT', 47.0708000, 15.4189000, 'Linie Belgrad-Wels', 350, 1, NOW(), NOW()),
  ('bruck_an_der_mur',  'Bruck an der Mur',          'both', NULL, NULL, 'Bruck an der Mur', 'AT', 47.4108000, 15.2686000, 'Linie Belgrad-Wels', 360, 1, NOW(), NOW()),
  ('selzthal',          'Selzthal',                  'both', NULL, NULL, 'Selzthal',   'AT', 47.5461000, 14.6636000, 'Linie Belgrad-Wels', 370, 1, NOW(), NOW())
ON DUPLICATE KEY UPDATE
  name = VALUES(name), direction = VALUES(direction), city = VALUES(city), country_code = VALUES(country_code),
  latitude = VALUES(latitude), longitude = VALUES(longitude), notes = VALUES(notes), sort_order = VALUES(sort_order),
  updated_at = NOW();
