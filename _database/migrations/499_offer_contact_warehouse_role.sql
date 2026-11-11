-- Nutzerauftrag 10.11.2026: Neue interne Ansprechpartner-Kategorie „Lagerverwaltung“ im Angebot
-- (wie Innendienst, Kundenbetreuer, Disponent) und Ausgabe im PDF-Kontaktbaustein.
-- Zweck: 1. Zuordnungsrolle „warehouse“ als zusätzlicher ENUM-Wert von offer_contact_assignments.assignment_role
--           (am Ende angehängt; bestehende Werte, Reihenfolge und Vorgabe unverändert).
--        2. Ansprechpartner-Rolle „Lagerverwaltung“ (Code warehouse) in wenzel_contact_roles, auswählbar im
--           Feld „Rolle“ der Ansprechpartner-Einstellungen.
-- Reihenfolge ist verbindlich: Der Code schaltet die Kategorie erst frei, wenn die Rolle existiert; die
-- Rolle entsteht erst nach der ENUM-Erweiterung.
-- Auswirkung auf Bestandsdaten: keine Änderung bestehender Zeilen. Bestehende Zuordnungen, Rollen
-- (auch die inaktive Rolle „Disposition Lagerlogistik“), Angebote, PDFs und Archive bleiben unverändert.
-- Wiederholbar: MODIFY mit identischer Definition ist ohne Wirkung, INSERT IGNORE über uq_wenzel_contact_roles_code.
ALTER TABLE offer_contact_assignments
    MODIFY COLUMN assignment_role ENUM('processor','sales','contact','signature','dispatcher','area_lead','mailbox','warehouse') NOT NULL DEFAULT 'contact';

INSERT IGNORE INTO wenzel_contact_roles (code, name, sort_order, is_active, created_at, updated_at)
VALUES ('warehouse', 'Lagerverwaltung', 60, 1, NOW(), NOW());
