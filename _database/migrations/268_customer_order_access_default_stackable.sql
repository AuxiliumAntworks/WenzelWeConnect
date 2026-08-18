ALTER TABLE customer_request_access_tokens
    ADD COLUMN IF NOT EXISTS default_stackable VARCHAR(20) NULL AFTER allow_dangerous_goods;
