-- Additive and repeatable. Existing articles and open old forms retain their data.
SET @news_link_lock_wait_timeout = @@SESSION.lock_wait_timeout;
SET SESSION lock_wait_timeout = 5;
ALTER TABLE system_news
    ADD COLUMN IF NOT EXISTS link_url VARCHAR(2048) NULL,
    ALGORITHM=INSTANT;
SET SESSION lock_wait_timeout = @news_link_lock_wait_timeout;
