ALTER TABLE user_m365_mailboxes
    ADD COLUMN IF NOT EXISTS graph_mailbox_id VARCHAR(190) NULL AFTER mailbox_address;
