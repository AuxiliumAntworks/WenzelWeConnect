-- 558_document_internal_mail_envelope.sql
-- Nutzerauftrag 26.11.2026 („Dokument intern senden – Funktionalität wie Angebot intern senden“):
-- Der interne Dokumentversand erhält eine eigene Versandseite mit Absenderpostfach, An/CC/BCC (nur berechtigte
-- Mandantenmitglieder), Reply-To, Archiv-BCC, Kopie an mich und Dokument als Anhang. Ein Versand ist eine Mail
-- an alle Empfänger und wird als ein Versandbeleg in tenant_document_deliveries gespeichert.
-- Zweck: Empfängerliste (An) kann mehrere Adressen enthalten; Umschlag, Absender und Anhangprüfsumme werden
-- für Nachweis und Versandklärung gespeichert.
-- Auswirkung auf Bestandsdaten: keine. Bestehende Belege behalten ihre Werte (neue Spalten NULL);
-- recipient wird nur verlängert (254 → 4000 Zeichen). Wiederholbar.
ALTER TABLE tenant_document_deliveries
    MODIFY recipient VARCHAR(4000) NOT NULL,
    ADD COLUMN IF NOT EXISTS cc_recipients TEXT NULL AFTER recipient,
    ADD COLUMN IF NOT EXISTS bcc_recipients TEXT NULL AFTER cc_recipients,
    ADD COLUMN IF NOT EXISTS reply_to VARCHAR(254) NULL AFTER bcc_recipients,
    ADD COLUMN IF NOT EXISTS recipient_user_ids TEXT NULL AFTER reply_to,
    ADD COLUMN IF NOT EXISTS sender_mailbox_id BIGINT UNSIGNED NULL AFTER recipient_user_ids,
    ADD COLUMN IF NOT EXISTS from_email VARCHAR(254) NULL AFTER sender_mailbox_id,
    ADD COLUMN IF NOT EXISTS attachment_name VARCHAR(255) NULL AFTER from_email,
    ADD COLUMN IF NOT EXISTS attachment_sha256 CHAR(64) NULL AFTER attachment_name;
