-- Vorherige Seite zusätzlich zur Seite erfassen, auf der das Formular geöffnet wurde.
-- Browser können den Referrer aus Datenschutzgründen leer lassen.

ALTER TABLE improvement_suggestions
    ADD COLUMN referrer_url VARCHAR(2000) NULL AFTER page_path,
    ADD COLUMN referrer_path VARCHAR(1000) NULL AFTER referrer_url;

