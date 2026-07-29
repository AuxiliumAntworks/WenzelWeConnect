-- Mehrere eigenständige Logistik-Leistungen müssen in einem Angebot möglich sein.
-- Die Zuordnungs-, Nummerierungs- und PDF-Logik arbeitet bereits instanzbezogen;
-- nur die Bibliotheksdefinition hatte den Überbaustein noch als einmalig markiert.
UPDATE offer_blocks
SET is_repeatable = 1,
    updated_at = NOW()
WHERE code = 'logistics.services';
