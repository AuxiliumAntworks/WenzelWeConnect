-- Zuständiger Disponent für Tagespreis-Angebote.
-- Die Detailquelle bleibt zusätzlich im Frachtkosten-SPOT-Baustein erhalten.

ALTER TABLE offers
    ADD COLUMN spot_dispatcher_user_id INT UNSIGNED NULL,
    ADD KEY idx_offers_spot_dispatcher_user (spot_dispatcher_user_id);

-- Bereits mit einem Angebot verknüpfte Preisanfragen nachziehen. Der tatsächliche
-- Bearbeiter der jüngsten Preisantwort ist führend; sonst gilt der erste zugeordnete Disponent.
UPDATE offers o
SET o.spot_dispatcher_user_id = (
    SELECT COALESCE(
        NULLIF(spr.responded_by, 0),
        (SELECT MIN(sprd.user_id)
         FROM spot_price_request_dispatchers sprd
         WHERE sprd.request_id=spr.id)
    )
    FROM spot_price_requests spr
    WHERE spr.offer_id=o.id
      AND spr.status_code='answered'
    ORDER BY spr.responded_at DESC, spr.updated_at DESC, spr.id DESC
    LIMIT 1
)
WHERE o.spot_dispatcher_user_id IS NULL
  AND EXISTS (
      SELECT 1
      FROM spot_price_requests spr_exists
      WHERE spr_exists.offer_id=o.id
        AND spr_exists.status_code='answered'
  );
