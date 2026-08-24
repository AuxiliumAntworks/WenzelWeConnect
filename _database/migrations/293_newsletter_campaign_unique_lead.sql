-- Pro Lead genau eine Kampagne für die Unternehmensvorstellung zulassen.

CREATE TEMPORARY TABLE newsletter_campaign_lead_keeper
SELECT system_lead_id,MAX(id) campaign_id
FROM newsletter_campaigns
WHERE system_lead_id IS NOT NULL
GROUP BY system_lead_id
HAVING COUNT(*)>1;

UPDATE newsletter_campaigns c
INNER JOIN newsletter_campaign_lead_keeper keeper ON keeper.system_lead_id=c.system_lead_id
SET c.system_lead_id=NULL
WHERE c.id<>keeper.campaign_id;

DROP TEMPORARY TABLE newsletter_campaign_lead_keeper;

ALTER TABLE newsletter_campaigns
    ADD UNIQUE KEY uq_newsletter_campaign_system_lead (system_lead_id);
