-- 526_customer_type_intercompany.sql
-- Nutzerauftrag 19.11.2026 (Translogica-Import): Translogica unterscheidet bei Adressen Firma, Intercompany und
-- Privatperson (Address.AccountAllocationType 0/1/2). Intercompany (eigene Gruppengesellschaften) wird in WeConnect als
-- eigene Kundenart „Intercompany“ erfasst. Gilt für alle Mandanten (gemeinsamer Kundenstamm).
-- Auswirkung auf Bestandsdaten: keine. Nur ein neuer Eintrag in customer_types; bestehende Kunden behalten ihre Kundenart.
-- Wiederholbar (INSERT IGNORE), überschreibt eine bereits manuell angelegte Kundenart mit diesem Code nicht.
INSERT IGNORE INTO customer_types (code, name, sort_order, is_active) VALUES
('intercompany', 'Intercompany', 40, 1);
