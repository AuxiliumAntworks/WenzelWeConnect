-- Nutzerauftrag 10.11.2026: „Schriftliche Angebotsannahme“ ist komplett optional und darf nicht in der Angebotsprüfung auftauchen.
-- Ursache: Migration 476 hat die Kategorie acceptance_signature ohne Angabe von is_validation_relevant angelegt;
-- der Spaltenstandard 1 machte sie prüfrelevant („Prüfrelevante Kategorie fehlt: Schriftliche Angebotsannahme“
-- bei Angeboten mit regulärer Fracht).
-- Zweck: Kategorie weder Pflicht (Angebot/PDF) noch prüfrelevant, analog zur Kategorie „Zoll“ (Migration 076).
-- Auswirkung auf Bestandsdaten: ändert ausschließlich die Kategorieeinstellung acceptance_signature.
-- Angebote, Bausteine, Snapshots, PDFs und Archive bleiben unverändert. Wiederholbar (gleiche Zielwerte).
UPDATE offer_block_groups
SET is_required_offer=0, is_required_pdf=0, is_validation_relevant=0, updated_at=NOW()
WHERE code='acceptance_signature'
  AND (is_required_offer<>0 OR is_required_pdf<>0 OR is_validation_relevant<>0);
