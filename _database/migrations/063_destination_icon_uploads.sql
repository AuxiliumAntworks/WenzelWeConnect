-- v263: Destinationen-Icons werden als lokale Uploads in branding_assets gespeichert.
-- Alte Google-/Material-Iconnamen bleiben in offer_settings historisch erhalten, werden aber nicht mehr verwendet.
UPDATE offer_settings
SET is_active = 0, updated_at = NOW()
WHERE setting_key IN ('pdf_destination_pickup_icon', 'pdf_destination_delivery_icon');
