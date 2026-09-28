ALTER TABLE tenant_offer_deliveries
 MODIFY status ENUM('sending','sent','uncertain','failed') NOT NULL,
 ADD reconciled_by INT UNSIGNED NULL AFTER completed_at,
 ADD reconciliation ENUM('confirmed_sent','confirmed_failed') NULL AFTER reconciled_by,
 ADD reconciliation_reason VARCHAR(1000) NULL AFTER reconciliation,
 ADD reconciliation_request_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL AFTER reconciliation_reason,
 ADD reconciliation_payload_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL AFTER reconciliation_request_key,
 ADD reconciled_at DATETIME(6) NULL AFTER reconciliation_payload_hash,
 ADD UNIQUE KEY uq_tenant_offer_delivery_reconciliation(tenant_id,reconciled_by,reconciliation_request_key),
 ADD CONSTRAINT fk_tenant_offer_delivery_reconciled_by FOREIGN KEY(reconciled_by) REFERENCES users(id) ON DELETE RESTRICT;

INSERT INTO tenant_permission_scopes(tenant_id,scope_code,is_enabled)
 SELECT id,'offers.delivery.reconcile',1 FROM app_tenants
 WHERE NOT EXISTS(
  SELECT 1 FROM tenant_permission_scopes s
  WHERE s.tenant_id=app_tenants.id AND s.scope_code='offers.delivery.reconcile'
 );
