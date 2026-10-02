-- Optional tenant offer pilot only. Run separately after backing up the outbox.
-- Existing recipients and audit rows are not rewritten. Safe to repeat.
SET SESSION lock_wait_timeout=5;
SET SESSION innodb_lock_wait_timeout=5;
ALTER TABLE tenant_offer_approval_notifications
 MODIFY recipient_user_id INT UNSIGNED NULL,
 ADD COLUMN IF NOT EXISTS recipient_contact_id INT UNSIGNED NULL,
 ADD COLUMN IF NOT EXISTS approval_entry_id BIGINT UNSIGNED NULL,
 ADD UNIQUE INDEX IF NOT EXISTS uq_offer_approval_contact_notification (tenant_id,workflow_request_key,event_type,recipient_contact_id), ALGORITHM=INPLACE, LOCK=NONE;
-- Contact/approval ids identify the historical selection. No FK to mutable
-- approval rows or tenant contact mappings: these may be removed on a new round
-- or revocation. Dispatch rechecks all three relations within its transaction.
