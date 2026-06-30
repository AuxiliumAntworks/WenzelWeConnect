-- Repariert bestehende Angebotsbausteine, deren Bausteinart leer ist oder nicht mehr existiert.
-- Die Bausteinart wird aus der zugrunde liegenden Bausteinvorlage nachgezogen.
UPDATE offer_block_instances obi
JOIN offer_blocks ob ON ob.id = obi.block_id
LEFT JOIN offer_block_groups gi ON gi.code = obi.group_code
LEFT JOIN offer_block_groups gb ON gb.code = ob.group_code
SET obi.group_code = ob.group_code,
    obi.updated_at = NOW()
WHERE ob.group_code IS NOT NULL
  AND ob.group_code <> ''
  AND gb.code IS NOT NULL
  AND (
        obi.group_code IS NULL
        OR obi.group_code = ''
        OR gi.code IS NULL
      );
