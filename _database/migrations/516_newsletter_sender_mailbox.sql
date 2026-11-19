-- 516_newsletter_sender_mailbox.sql
-- Nutzerauftrag 18.11.2026: Im Newsletter-Kampagnen-Editor kann der angemeldete Benutzer neben seinem
-- automatisch gewählten Postfach auch seine weiteren versandfähigen Microsoft-Postfächer (eigene und Shared
-- Mailboxes aus user_m365_mailboxes) als Absender wählen. Die Auswahl wird je Kampagne gespeichert und beim
-- Versand unverändert verwendet; ist das Postfach dann nicht mehr versandfähig, schlägt der Versand mit Meldung fehl.
-- Auswirkung auf Bestandsdaten: keine. Neue, leere Spalte; NULL bedeutet wie bisher automatische Postfachwahl.
-- Bewusst ohne Fremdschlüssel: ein gelöschtes Postfach darf nicht stillschweigend auf die Automatik zurückfallen.
-- Wiederholbar (IF NOT EXISTS); additive Spalte am Tabellenende, ohne Tabellenkopie (ALGORITHM=INSTANT).
ALTER TABLE newsletter_campaigns
    ADD COLUMN IF NOT EXISTS sender_mailbox_id BIGINT UNSIGNED NULL;
