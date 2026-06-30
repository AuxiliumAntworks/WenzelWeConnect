-- v318: offer_settings.setting_type kompatibel für Mail/OAuth-Settings machen
-- Hintergrund: ältere Installationen haben setting_type als ENUM mit sehr wenigen Werten.
-- UI-Typen wie email/select/password/textarea/boolean dürfen dadurch keine Speicherung blockieren.

ALTER TABLE offer_settings
    MODIFY setting_type VARCHAR(50) NOT NULL DEFAULT 'text';

UPDATE offer_settings SET setting_type='bool' WHERE setting_type='boolean';
UPDATE offer_settings SET setting_type='text' WHERE setting_type IN ('email','select','password','textarea');
