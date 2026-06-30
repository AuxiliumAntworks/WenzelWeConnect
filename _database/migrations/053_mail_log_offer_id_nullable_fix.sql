-- v207 / Robustere Korrektur fuer Testmail-Protokollierung ohne Angebotsbezug
-- Falls Migration 052 wegen Foreign-Key-Beschraenkung nicht erfolgreich war:
-- offer_mail_log.offer_id muss NULL erlauben, damit Testmails protokolliert werden koennen.

SET FOREIGN_KEY_CHECKS=0;

ALTER TABLE offer_mail_log
    MODIFY offer_id INT UNSIGNED NULL;

SET FOREIGN_KEY_CHECKS=1;
