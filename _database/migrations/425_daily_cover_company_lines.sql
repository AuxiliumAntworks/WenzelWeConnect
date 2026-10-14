    -- Add only the requested Wenzel daily-template data; preserve explicit values and other templates.
    -- No DDL. Repeat-safe; existing open forms are protected by the template revision.
    UPDATE offer_templates t
    JOIN tenant_offer_resources r ON r.resource_kind = 'template' AND r.resource_id = t.id
    JOIN app_tenants a ON a.id = r.owner_tenant_id AND a.code = 'wenzel'
    SET t.pdf_cover_layout_json = JSON_SET(
        COALESCE(NULLIF(t.pdf_cover_layout_json, ''), '{}'),
        '$.company_line_1', 'Wenzel Logistics GmbH',
        '$.company_line_2', 'Am Terminal 5A, 8402 Werndorf, Österreich | +43 3136 60 60 - 0 | office@wenzel-logistics.com | wenzel-logistics.com',
        '$.company_line_3', 'Umsatzsteuernummer: ATU 46153102 Firmenbuch: FN 169060v Gericht: LG für ZRS Graz',
        '$.company_font_size_pt', 8,
        '$.company_bottom_mm', 18
    ), t.updated_at = CURRENT_TIMESTAMP
    WHERE t.pdf_layout_key = 'daily'
    AND JSON_VALID(COALESCE(NULLIF(t.pdf_cover_layout_json, ''), '{}'))
    AND JSON_CONTAINS_PATH(COALESCE(NULLIF(t.pdf_cover_layout_json, ''), '{}'), 'one',
        '$.company_line_1', '$.company_line_2', '$.company_line_3', '$.company_font_size_pt', '$.company_bottom_mm') = 0;
