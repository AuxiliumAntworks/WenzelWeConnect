-- v206 / Testmail-Tool für KAL-017 Maileinstellungen
-- Ermöglicht Protokollierung von Testmails ohne Angebotsbezug.

ALTER TABLE offer_mail_log
    MODIFY offer_id INT UNSIGNED NULL;
