-- User 15.10.2026: line 02 for block headings in every PDF offer template.
-- Runtime first; no archived document/snapshot is rewritten. Existing geometry/metadata keys stay intact.
UPDATE offer_templates
SET pdf_cover_layout_json=JSON_SET(COALESCE(NULLIF(pdf_cover_layout_json,''),'{}'),'$.block_line_style','02'), updated_at=CURRENT_TIMESTAMP
WHERE pdf_layout_key IS NOT NULL
AND JSON_VALID(COALESCE(NULLIF(pdf_cover_layout_json,''),'{}'))
AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(COALESCE(NULLIF(pdf_cover_layout_json,''),'{}'),'$.block_line_style')),'')<>'02';
