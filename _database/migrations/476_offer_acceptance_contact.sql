-- Follow-up to 475: optional acceptance is the last contact subsection.
-- Catalog/structure only; saved offers, frozen snapshots and archives are not rewritten.
START TRANSACTION;
INSERT INTO offer_structure_rules
    (area_key,label,parent_key,sort_order,numbering_enabled,is_superblock,is_active,created_at,updated_at)
SELECT 'contact_acceptance','Schriftliche Angebotsannahme','contact_container',
       COALESCE((SELECT MAX(sort_order)+10 FROM offer_structure_rules
                 WHERE parent_key='contact_container'),990),1,0,1,NOW(),NOW()
WHERE NOT EXISTS (SELECT 1 FROM offer_structure_rules WHERE area_key='contact_acceptance');

INSERT INTO offer_block_groups
    (code,name,description,default_number_prefix,sort_order,is_active,created_at,updated_at)
SELECT 'acceptance_signature','Schriftliche Angebotsannahme',
       'Unterschriftenblock am Ende des Kontaktbereichs.','',264,1,NOW(),NOW()
WHERE NOT EXISTS (SELECT 1 FROM offer_block_groups WHERE code='acceptance_signature');

UPDATE offer_blocks b
SET b.structure_area_key='contact_acceptance', b.group_code='acceptance_signature',
    b.category_id=COALESCE((SELECT c.id FROM offer_block_categories c WHERE c.code='contact' LIMIT 1),b.category_id),
    b.updated_at=NOW()
WHERE JSON_VALID(b.config_json)
  AND JSON_UNQUOTE(JSON_EXTRACT(b.config_json,'$.editor'))='acceptance_signature'
  AND (COALESCE(b.structure_area_key,'')<>'contact_acceptance'
       OR COALESCE(b.group_code,'')<>'acceptance_signature');
COMMIT;
