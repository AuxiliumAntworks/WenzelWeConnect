-- Separate editable introduction content for each PDF template.
-- NULL retains the existing library default until a template is edited.
ALTER TABLE offer_templates
    ADD COLUMN IF NOT EXISTS pdf_intro_content MEDIUMTEXT NULL, ALGORITHM=INPLACE, LOCK=NONE;
