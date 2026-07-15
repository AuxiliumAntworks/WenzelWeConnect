ALTER TABLE dashboard_greeting_quotes
    ADD COLUMN IF NOT EXISTS weekday_scope VARCHAR(20) NOT NULL DEFAULT 'all' AFTER time_scope,
    ADD COLUMN IF NOT EXISTS month_scope VARCHAR(20) NOT NULL DEFAULT 'all' AFTER weekday_scope,
    ADD COLUMN IF NOT EXISTS season_scope VARCHAR(20) NOT NULL DEFAULT 'all' AFTER month_scope;

ALTER TABLE dashboard_greeting_quotes
    DROP INDEX uq_dashboard_greeting_quote_scope,
    ADD UNIQUE KEY uq_dashboard_greeting_triggers (
        quote_text(191),
        time_scope,
        weekday_scope,
        month_scope,
        season_scope
    ),
    ADD KEY idx_dashboard_greeting_triggers_active (
        is_active,
        time_scope,
        weekday_scope,
        month_scope,
        season_scope
    );
