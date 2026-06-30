-- v286: Kontakt-Prüfung bereinigen
-- Der alte Freitext-Baustein custom.text.kontaktdaten darf nicht parallel zum neuen
-- gesperrten Kontakt-Platzhalter als eigener Kontakt in Prüfung/Pickern auftauchen.

-- Kontakt-Platzhalter als einzigen prüfrelevanten Kontakt-Baustein sicherstellen.
UPDATE offer_block_groups
SET name='Kontakt', is_active=1, is_validation_relevant=1, is_required_offer=0, is_required_pdf=0, updated_at=NOW()
WHERE code='contact';

-- Alte Firmenkontakt-/Kontaktdaten-Gruppe aus der Angebotsprüfung nehmen.
UPDATE offer_block_groups
SET name='Firmenkontakt', is_validation_relevant=0, is_required_offer=0, is_required_pdf=0, updated_at=NOW()
WHERE code='corporate_contact';

-- Alten Freitext-Kontakt in der Bausteinbibliothek deaktivieren, damit er nicht mehr auswählbar ist.
UPDATE offer_blocks
SET is_active=0, is_required=0, updated_at=NOW()
WHERE code='custom.text.kontaktdaten';

-- Bereits eingefügte alte Kontaktdaten-Bausteine in Angeboten auf den neuen Platzhalter migrieren.
UPDATE offer_block_instances obi
JOIN offer_blocks nb ON nb.code='wenzel.contact_placeholder'
SET
    obi.block_id = nb.id,
    obi.block_code = nb.code,
    obi.group_code = 'contact',
    obi.title = COALESCE(NULLIF(obi.title,''), nb.default_title, nb.name),
    obi.content = '',
    obi.data_json = JSON_OBJECT(
        'editor','contact_placeholder',
        'is_locked',true,
        'placeholder_source','offer_contacts',
        'loaded_from_block',true,
        'legacy_converted_from','custom.text.kontaktdaten'
    ),
    obi.updated_at = NOW()
WHERE obi.block_code='custom.text.kontaktdaten'
   OR obi.group_code='corporate_contact';
