ALTER TABLE `leads`
    ADD COLUMN IF NOT EXISTS `is_teams_meeting` TINYINT(1) NOT NULL DEFAULT 0 AFTER `location`,
    ADD COLUMN IF NOT EXISTS `teams_join_url` TEXT NULL AFTER `is_teams_meeting`,
    ADD COLUMN IF NOT EXISTS `teams_online_meeting_id` VARCHAR(255) NULL AFTER `teams_join_url`;
