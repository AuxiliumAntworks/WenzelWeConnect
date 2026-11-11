-- Nutzerauftrag 10.11.2026: Der Zollbaustein kann mehrmals im Angebot vorkommen, wenn in mehreren
-- Leistungsgruppen Relationen außerhalb der EU angeboten werden (Prüfung „Zollbaustein fehlt“ je Leistungsgruppe).
-- Zweck: Katalogbaustein customs.services als wiederholbar kennzeichnen, damit alle Ladewege einen weiteren
-- Zollbaustein zulassen.
-- Auswirkung auf Bestandsdaten: ändert ausschließlich offer_blocks.is_repeatable des Katalogbausteins
-- customs.services (produktiv ID 43, vorher 0). Angebote, Bausteininstanzen, Snapshots, PDFs und Archive
-- bleiben unverändert. Wiederholbar (gleicher Zielwert).
UPDATE offer_blocks
SET is_repeatable=1, updated_at=NOW()
WHERE code='customs.services'
  AND COALESCE(is_repeatable,0)<>1;
