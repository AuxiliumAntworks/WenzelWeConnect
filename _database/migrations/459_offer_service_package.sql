-- Append only: preserve existing ENUM indexes and prices. Repeatable online DDL.
SET @service_package_lock_wait_timeout = @@SESSION.lock_wait_timeout;
SET SESSION lock_wait_timeout = 5;
ALTER TABLE offer_service_options
    MODIFY price_mode ENUM('absolute','percent','percent_freight','man_15','man_30','man_hour','on_request','per_booking','per_aviso','per_time_slot_booking','percent_freight_surcharge','per_sms','percent_collection','absolute_collection','percent_goods_value','per_package') NOT NULL DEFAULT 'absolute',
    ALGORITHM=INPLACE, LOCK=NONE;
SET SESSION lock_wait_timeout = @service_package_lock_wait_timeout;
