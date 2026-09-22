-- Existing service catalog belongs to Wenzel; other tenants need explicit grants.
INSERT INTO tenant_offer_resources(resource_kind,resource_id,owner_tenant_id)
SELECT 'service',s.id,t.id FROM offer_service_options s JOIN app_tenants t ON t.code='wenzel';
