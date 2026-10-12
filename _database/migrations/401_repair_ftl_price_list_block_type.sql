-- Repair the invalid ENUM value written by the original migration 400.
-- Only this catalog entry is affected; offer instances, prices and content remain unchanged.
-- Repeatable, including when 400 has not yet created the entry.
UPDATE offer_blocks
SET block_type = 'freight_table', updated_at = NOW()
WHERE code = 'freight.ftl_price_list'
  AND (block_type = '' OR block_type = 'freight');
