-- Offer-wide person PDF visibility; NULL keeps historical block/assignment settings.
SET @contact_pdf_ddl = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='offers' AND COLUMN_NAME='contact_pdf_roles_json')=0,
 'ALTER TABLE offers ADD COLUMN contact_pdf_roles_json LONGTEXT NULL', 'SELECT 1');
PREPARE contact_pdf_stmt FROM @contact_pdf_ddl;
EXECUTE contact_pdf_stmt;
DEALLOCATE PREPARE contact_pdf_stmt;
