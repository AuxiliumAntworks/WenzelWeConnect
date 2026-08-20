ALTER TABLE offer_companies
    ADD COLUMN document_letterhead_path VARCHAR(500) NULL AFTER letterhead_path,
    ADD COLUMN document_following_letterhead_path VARCHAR(500) NULL AFTER document_letterhead_path,
    ADD COLUMN document_place VARCHAR(190) NULL AFTER document_following_letterhead_path;

ALTER TABLE customer_documents
    ADD COLUMN offer_company_id INT UNSIGNED NULL AFTER offer_id,
    ADD INDEX idx_customer_documents_offer_company (offer_company_id);

UPDATE customer_documents d
LEFT JOIN offers o ON o.id=d.offer_id
SET d.offer_company_id=COALESCE(
    o.offer_company_id,
    (SELECT id FROM offer_companies ORDER BY is_default DESC,sort_order,id LIMIT 1)
)
WHERE d.offer_company_id IS NULL
  AND d.document_type='letter';
