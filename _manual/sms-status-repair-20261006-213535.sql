-- Einmalige Nachpflege des nachgewiesenen SMS-Falls, KEIN Versand und KEINE Migration.
-- Nur in der zuvor geprüften WeConnect-Datenbank verwenden. Vorher SMS-Zeile 5
-- und Audit-Zeilen 15/16 sichern. Die Originalprotokolle bleiben unverändert.
DELIMITER $$
BEGIN NOT ATOMIC
    DECLARE current_status VARCHAR(20) DEFAULT NULL;
    DECLARE current_code INT DEFAULT NULL;
    DECLARE evidence_count INT DEFAULT 0;
    DECLARE repair_count INT DEFAULT 0;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;
    START TRANSACTION;
    SELECT status,provider_code INTO current_status,current_code
    FROM tenant_sms_messages
    WHERE id=5 AND tenant_id=1 AND actor_id=15
      AND request_id='747c4df7ad7bf64d0e65a096f87cc1f4'
      AND created_at='2026-10-06 21:35:35' AND test_mode=0
      AND transfer_id IS NULL
    FOR UPDATE;
    SELECT COUNT(*) INTO evidence_count FROM tenant_sms_audit
    WHERE tenant_id=1 AND actor_id=15 AND subject_id=3248817
      AND ((id=15 AND action='send_prepared' AND created_at='2026-10-06 21:35:35'
             AND details='{"test_mode":false}')
        OR (id=16 AND action='send_result' AND created_at='2026-10-06 21:35:36'
             AND details='{"status":"rejected","provider_code":4003}'));
    SELECT COUNT(*) INTO repair_count FROM tenant_sms_audit
    WHERE tenant_id=1 AND subject_id=5 AND action='result_reconciled'
      AND details='{"source_audit_id":16,"old_subject_id":3248817,"status":"rejected","provider_code":4003,"reason":"sms_insert_id_audit_collision_20261006"}';
    IF current_status='rejected' AND current_code=4003 AND repair_count=1 THEN
        COMMIT;
        DO 0;
    ELSEIF current_status='uncertain' AND current_code IS NULL
       AND evidence_count=2 AND repair_count=0 THEN
        UPDATE tenant_sms_messages
        SET status='rejected',provider_code=4003,updated_at=CONVERT_TZ(UTC_TIMESTAMP(),'+00:00','+02:00')
        WHERE id=5 AND tenant_id=1 AND status='uncertain' AND provider_code IS NULL;
        IF ROW_COUNT()<>1 THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='SMS repair: unexpected row count';
        END IF;
        INSERT INTO tenant_sms_audit(tenant_id,actor_id,action,subject_id,details,created_at)
        VALUES(1,15,'result_reconciled',5,'{"source_audit_id":16,"old_subject_id":3248817,"status":"rejected","provider_code":4003,"reason":"sms_insert_id_audit_collision_20261006"}',CONVERT_TZ(UTC_TIMESTAMP(),'+00:00','+02:00'));
        COMMIT;
        DO 0;
    ELSE
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='SMS repair: evidence or current state differs; no change';
    END IF;
END$$
DELIMITER ;
