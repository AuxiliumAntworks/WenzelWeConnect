-- Nutzerauftrag 16.11.2026: Ein Lead kann mehrere Kunden-Ansprechpartner haben (alle Mandanten).
-- Zweck: Zuordnungstabelle für die weiteren Ansprechpartner eines Leads. Der Hauptansprechpartner
-- bleibt unverändert in leads.customer_contact_id; Kundenmail, Unternehmenspräsentation,
-- „Angebot anlegen“, Kalender und automatisch erzeugte Leads nutzen weiterhin nur diesen.
-- Die Tabelle enthält nur zusätzliche Ansprechpartner (nie den Hauptansprechpartner); sort_order
-- hält die gewählte Reihenfolge. Mandant ergibt sich aus dem Lead.
-- Auswirkung auf Bestandsdaten: rein additiv, keine bestehende Zeile wird geändert.
-- Verträglich mit dem bisherigen Code (kennt die Tabelle nicht). Wiederholbar (IF NOT EXISTS).

CREATE TABLE IF NOT EXISTS lead_contacts (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    lead_id BIGINT UNSIGNED NOT NULL,
    customer_contact_id INT UNSIGNED NOT NULL,
    sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_lead_contacts_lead_contact (lead_id, customer_contact_id),
    KEY idx_lead_contacts_contact (customer_contact_id),
    CONSTRAINT fk_lead_contacts_lead FOREIGN KEY (lead_id) REFERENCES leads (id) ON DELETE CASCADE,
    CONSTRAINT fk_lead_contacts_contact FOREIGN KEY (customer_contact_id) REFERENCES customer_contacts (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
