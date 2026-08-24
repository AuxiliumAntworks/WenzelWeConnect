-- Kategorien für Newsletter-Vorlagen und begrenzte Auswahl im Vorstellungsablauf.

ALTER TABLE newsletter_campaign_templates
    ADD COLUMN IF NOT EXISTS category VARCHAR(40) NOT NULL DEFAULT 'general' AFTER description;

UPDATE newsletter_campaign_templates
SET category='newsletter'
WHERE name='Standard-Newsletter' AND category='general';

UPDATE newsletter_campaign_templates
SET category='presentation'
WHERE name='Firmenvorstellung';
