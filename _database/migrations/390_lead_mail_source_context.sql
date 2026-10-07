-- Preserve existing imports in partition 0; account-bound imports use an immutable source binding.
SET SESSION lock_wait_timeout=5;
ALTER TABLE lead_email_imports ADD COLUMN IF NOT EXISTS source_binding_id BIGINT UNSIGNED NOT NULL DEFAULT 0, ALGORITHM=INSTANT;
ALTER TABLE lead_email_imports DROP INDEX IF EXISTS uq_lead_email_imports_lead_graph, ADD UNIQUE INDEX IF NOT EXISTS uq_lead_email_imports_source_graph(lead_id,source_binding_id,graph_message_id), ALGORITHM=INPLACE, LOCK=NONE;
