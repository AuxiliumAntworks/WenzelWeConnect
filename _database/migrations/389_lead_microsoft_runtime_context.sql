-- Additive ownership context. Existing state remains in binding 0 until verified adoption.
SET SESSION lock_wait_timeout=5;
ALTER TABLE leads ADD COLUMN IF NOT EXISTS outlook_binding_id BIGINT UNSIGNED NOT NULL DEFAULT 0, ALGORITHM=INSTANT;
ALTER TABLE lead_outlook_inbox ADD COLUMN IF NOT EXISTS binding_id BIGINT UNSIGNED NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS tenant_id INT UNSIGNED NULL, ALGORITHM=INSTANT;
ALTER TABLE lead_outlook_inbox DROP INDEX IF EXISTS uq_lead_outlook_inbox_event, ADD UNIQUE INDEX IF NOT EXISTS uq_lead_outlook_inbox_binding_event(user_id,binding_id,calendar_id,outlook_event_id), ALGORITHM=INPLACE, LOCK=NONE;
ALTER TABLE lead_follow_up_outlook_events ADD COLUMN IF NOT EXISTS binding_id BIGINT UNSIGNED NOT NULL DEFAULT 0, ALGORITHM=INSTANT;
ALTER TABLE lead_calendar_sync_states ADD COLUMN IF NOT EXISTS binding_id BIGINT UNSIGNED NOT NULL DEFAULT 0, ALGORITHM=INSTANT;
ALTER TABLE lead_calendar_sync_states DROP INDEX IF EXISTS uq_lead_calendar_sync_state_user, ADD UNIQUE INDEX IF NOT EXISTS uq_lead_calendar_sync_state_binding(user_id,binding_id), ALGORITHM=INPLACE, LOCK=NONE;
ALTER TABLE lead_calendar_subscriptions ADD COLUMN IF NOT EXISTS binding_id BIGINT UNSIGNED NOT NULL DEFAULT 0, ALGORITHM=INSTANT;
ALTER TABLE lead_calendar_subscriptions DROP INDEX IF EXISTS uq_lead_calendar_subscription_user, ADD UNIQUE INDEX IF NOT EXISTS uq_lead_calendar_subscription_binding(user_id,binding_id), ALGORITHM=INPLACE, LOCK=NONE;
