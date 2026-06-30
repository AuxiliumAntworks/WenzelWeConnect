ALTER TABLE wenzel_contacts
    ADD COLUMN IF NOT EXISTS photo_path VARCHAR(500) NULL AFTER signature_text,
    ADD COLUMN IF NOT EXISTS signature_svg_path VARCHAR(500) NULL AFTER photo_path;
