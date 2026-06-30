-- v1374 Shipping.net: SN-Kundennummer ist der alleinige Umsatz-Primärschlüssel.
-- Die SN-Adressnummer bleibt als Informationswert je interner Adresse gespeichert.

-- Projektadressen als eigenständigen Adresstyp unterstützen.
ALTER TABLE customer_addresses
    MODIFY address_type ENUM('main','project','billing','shipping','loading','delivery','warehouse','branch','other') NOT NULL DEFAULT 'main';

-- Die SN-Adressnummer ist kein Schlüssel mehr und darf deshalb keine globale
-- Eindeutigkeitsprüfung erzwingen. Für Translogica bleibt die Eindeutigkeit
-- zusätzlich in der Service-Logik abgesichert; der Index dient nur der Suche.
DROP INDEX IF EXISTS uq_customer_external_source_address ON customer_external_ids;
ALTER TABLE customer_external_ids
    ADD INDEX IF NOT EXISTS idx_customer_external_source_address (source, external_address_id);

-- Noch ausschließlich im Altbestand gespeicherte SN-Kundennummern als Hauptadress-Zuordnung übernehmen.
INSERT INTO customer_external_ids (
    source,external_address_id,customer_id,customer_address_id,source_customer_number,source_customer_name,
    is_active,created_by,updated_by,created_at,updated_at
)
SELECT
    'shippingnet',NULL,csn.customer_id,NULL,TRIM(csn.customer_number),c.name,
    1,csn.created_by,csn.updated_by,COALESCE(csn.created_at,NOW()),COALESCE(csn.updated_at,NOW())
FROM customer_system_numbers csn
JOIN customers c ON c.id=csn.customer_id
WHERE UPPER(csn.system_code)='SN'
  AND TRIM(csn.customer_number)<>''
  AND NOT EXISTS (
      SELECT 1 FROM customer_external_ids cei
      WHERE cei.source='shippingnet'
        AND cei.customer_id=csn.customer_id
        AND cei.customer_address_id IS NULL
        AND cei.is_active=1
  );

-- Pro interner Adresse nur den zuletzt gespeicherten aktiven Shipping.net-Datensatz behalten.
-- Das bereinigt mögliche Alt-Dubletten aus früheren Verwaltungsständen.
UPDATE customer_external_ids old_mapping
JOIN customer_external_ids newer_mapping
  ON newer_mapping.source = old_mapping.source
 AND newer_mapping.customer_id = old_mapping.customer_id
 AND newer_mapping.customer_address_id <=> old_mapping.customer_address_id
 AND newer_mapping.is_active = 1
 AND newer_mapping.id > old_mapping.id
SET old_mapping.is_active = 0,
    old_mapping.updated_at = NOW()
WHERE old_mapping.source = 'shippingnet'
  AND old_mapping.is_active = 1;

-- Historische Shipping.net-Zuordnungen vollständig neu aufbauen.
-- Es wird bewusst NICHT über external_address_id zugeordnet.
UPDATE revenue_facts
SET customer_external_id = NULL,
    customer_id = NULL,
    customer_address_id = NULL,
    updated_at = NOW()
WHERE source = 'shippingnet';

-- Nur eindeutig hinterlegte aktive SN-Kundennummern werden automatisch zugeordnet.
-- Doppelte Kundennummern bleiben offen und müssen in der Adresspflege bereinigt werden.
UPDATE revenue_facts rf
JOIN (
    SELECT
        UPPER(REPLACE(TRIM(source_customer_number), ' ', '')) AS customer_key,
        MIN(id) AS mapping_id,
        MIN(customer_id) AS customer_id,
        MIN(customer_address_id) AS customer_address_id
    FROM customer_external_ids
    WHERE source = 'shippingnet'
      AND is_active = 1
      AND source_customer_number IS NOT NULL
      AND TRIM(source_customer_number) <> ''
    GROUP BY UPPER(REPLACE(TRIM(source_customer_number), ' ', ''))
    HAVING COUNT(*) = 1
) mapping
  ON mapping.customer_key = UPPER(REPLACE(TRIM(rf.source_customer_number), ' ', ''))
SET rf.customer_external_id = mapping.mapping_id,
    rf.customer_id = mapping.customer_id,
    rf.customer_address_id = mapping.customer_address_id,
    rf.updated_at = NOW()
WHERE rf.source = 'shippingnet'
  AND rf.source_customer_number IS NOT NULL
  AND TRIM(rf.source_customer_number) <> '';
