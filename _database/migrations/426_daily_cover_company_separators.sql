-- Correct only the exact previous Wenzel daily-cover text. Preserve custom values.
-- Apply after migration 425. Repeat-safe; no historical PDF or offer changes.
UPDATE offer_templates t
JOIN tenant_offer_resources r ON r.resource_kind = 'template' AND r.resource_id = t.id
JOIN app_tenants a ON a.id = r.owner_tenant_id AND a.code = 'wenzel'
SET t.pdf_cover_layout_json = JSON_SET(t.pdf_cover_layout_json,
    '$.company_line_3', 'Umsatzsteuernummer: ATU 46153102 | Firmenbuch: FN 169060v | Gericht: LG für ZRS Graz'),
    t.updated_at = CURRENT_TIMESTAMP
WHERE t.pdf_layout_key = 'daily'
  AND JSON_VALID(t.pdf_cover_layout_json)
  AND BINARY JSON_UNQUOTE(JSON_EXTRACT(
      CASE WHEN JSON_VALID(t.pdf_cover_layout_json) THEN t.pdf_cover_layout_json ELSE '{}' END,
      '$.company_line_3')) = BINARY 'Umsatzsteuernummer: ATU 46153102 Firmenbuch: FN 169060v Gericht: LG für ZRS Graz';
