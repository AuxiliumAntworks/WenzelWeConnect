-- Paket C-II-c2a (decision T2, 06.11.2026): every tenant may own its annual/daily PDF template. The layout key is no
-- longer unique system-wide; uniqueness per owning tenant is kept by the application (TenantPdfTemplates). Index change
-- only: no row is changed. Repeatable.
ALTER TABLE offer_templates ADD INDEX IF NOT EXISTS idx_offer_pdf_layout_key (pdf_layout_key);
ALTER TABLE offer_templates DROP INDEX IF EXISTS uq_offer_pdf_layout_key;
