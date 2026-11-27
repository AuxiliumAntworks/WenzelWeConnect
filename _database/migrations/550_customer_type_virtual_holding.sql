-- 550_customer_type_virtual_holding.sql
-- Nutzerauftrag 26.11.2026: neue Kundenart „Virtuelle Holding“ für alle Mandanten (gemeinsamer Kundenstamm).
-- Fester Code `virtual_holding`, weil die Anwendung daran festmacht: keine UID/Firmenbuchnummer (UID-Ausnahmegrund
-- „Virtuelle Holding“) und keine eigene Muttergesellschaft (nur als Muttergesellschaft wählbar).
-- Auswirkung auf Bestandsdaten: Ein bereits über die Einstellungen angelegter Eintrag „Virtuelle Holding“ mit
-- generiertem Code (type_…) wird auf `virtual_holding` umgestellt, aber nur solange kein Kunde ihn verwendet
-- (Nutzerentscheidung 26.11.2026). Bezeichnung, Sortierung und Aktiv-Status bleiben erhalten. Fehlt der Eintrag, wird er
-- neu angelegt. Andere Kundenarten und Kunden bleiben unverändert.
-- Wiederholbar: UPDATE IGNORE greift nur einmal (danach existiert kein passender type_-Eintrag mehr bzw. der Zielcode
-- ist vergeben), INSERT IGNORE überschreibt keinen vorhandenen Eintrag.
UPDATE IGNORE customer_types
SET code = 'virtual_holding'
WHERE name = 'Virtuelle Holding'
  AND code LIKE 'type\_%'
  AND NOT EXISTS (SELECT 1 FROM customers c WHERE c.customer_type_code = customer_types.code)
LIMIT 1;

INSERT IGNORE INTO customer_types (code, name, sort_order, is_active) VALUES
('virtual_holding', 'Virtuelle Holding', 50, 1);
