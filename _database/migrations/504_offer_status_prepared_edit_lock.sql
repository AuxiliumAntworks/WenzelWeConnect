-- Nutzerauftrag 12.11.2026: neuer Angebotsstatus „prepared“ (Sortierung 11, bearbeitbar, dient der
-- Übersicht; fachlich wie „Angelegt“) und je Status in /system/settings/offer-statuses einstellbar,
-- ob das Angebot zur Bearbeitung gesperrt ist (Spalte „Gesperrt“, gilt für alle Mandanten).
-- Zweck:
--   1. ENUM offers.status um 'prepared' ergänzen (am Ende angehängt: bestehende Werte und deren
--      Reihenfolge bleiben unverändert). Ohne diesen Wert speichert MariaDB ohne Strict-Mode beim
--      Statuswechsel auf „prepared“ einen leeren Status.
--   2. offer_statuses.is_edit_locked (NULL = bisheriges Verhalten: nur Entwurf, Vorbereitet,
--      Kalkulation und In Prüfung bearbeitbar; 0/1 = in den Einstellungen gespeicherter Wert).
--   3. Statuszeile 'prepared' anlegen, falls sie noch fehlt (Bezeichnung „Vorbereitet“, Sortierung 11).
-- Auswirkung auf Bestandsdaten: rein additiv. Keine bestehende Zeile wird geändert; eine bereits
-- vorhandene Statuszeile 'prepared' (Bezeichnung, Sortierung, Schalter) bleibt unverändert.
-- Bestehende Sperrwirkung bleibt gleich, bis in den Einstellungen gespeichert wird.
-- Verträglich mit dem bisherigen Code (kennt die Spalte nicht, liest SELECT * ohne Abhängigkeit). Wiederholbar.

ALTER TABLE offers
    MODIFY COLUMN status ENUM(
        'draft',
        'created',
        'calculation',
        'review',
        'approval_pending',
        'approved',
        'sent',
        'delivered',
        'downloaded',
        'viewed',
        'change_requested',
        'accepted',
        'rejected',
        'expired',
        'cancelled',
        'archived',
        'prepared'
    ) NOT NULL DEFAULT 'draft';

ALTER TABLE offer_statuses
    ADD COLUMN IF NOT EXISTS is_edit_locked TINYINT(1) NULL DEFAULT NULL AFTER is_final;

INSERT INTO offer_statuses (
    status_key,label,sort_order,is_active,is_final,
    reminder_customer_enabled,reminder_sales_enabled,created_at,updated_at
) VALUES (
    'prepared','Vorbereitet',11,1,0,0,0,NOW(),NOW()
)
ON DUPLICATE KEY UPDATE status_key=status_key;
