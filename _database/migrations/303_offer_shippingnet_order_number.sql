-- Operative externe Auftragsnummer des aus einem Angebot entstandenen Shipping.net-Auftrags.
ALTER TABLE offers
    ADD COLUMN shippingnet_order_number VARCHAR(100) NULL AFTER spot_dispatcher_user_id,
    ADD KEY idx_offers_shippingnet_order_number (shippingnet_order_number);
