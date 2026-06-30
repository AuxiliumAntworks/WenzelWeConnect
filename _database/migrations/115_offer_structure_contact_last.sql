-- v528: Kontakt als letzte Hauptgruppe
-- Korrigiert bestehende Installationen.

UPDATE offer_structure_rules SET sort_order = 700, updated_at = NOW()
WHERE area_key = 'general';

UPDATE offer_structure_rules SET sort_order = 800, updated_at = NOW()
WHERE area_key = 'terms';

UPDATE offer_structure_rules SET sort_order = 950, updated_at = NOW()
WHERE area_key = 'contact_container';

UPDATE offer_structure_rules SET sort_order = 960, updated_at = NOW()
WHERE area_key = 'contact_company';

UPDATE offer_structure_rules SET sort_order = 970, updated_at = NOW()
WHERE area_key = 'contact_persons';

UPDATE offer_structure_rules SET sort_order = 980, updated_at = NOW()
WHERE area_key = 'contact_booking';
