-- Complete instruction version histories exceed the 65,535-byte TEXT limit.
-- Widen only; retain all existing values, including damaged values for recovery.
ALTER TABLE offer_settings MODIFY COLUMN setting_value LONGTEXT NULL;
