    -- Vertikalen Zeilenabstand der Frachtmatrix im Angebots-PDF zentral wartbar machen.

    INSERT INTO offer_settings
        (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at)
    VALUES
        ('pdf_freight_matrix_row_padding_mm', '2', 'number', 'PDF-Zeilenabstand Frachtmatrix', 'Vertikaler Innenabstand ober- und unterhalb des Inhalts jeder Frachtmatrix-Zelle in Millimetern.', 1, NOW(), NOW())
    ON DUPLICATE KEY UPDATE
        setting_type='number',
        label=VALUES(label),
        description=VALUES(description),
        is_active=1,
        updated_at=NOW();
