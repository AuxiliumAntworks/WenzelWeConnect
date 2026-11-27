-- Migration 548: „Zuständige Kontaktperson für dieses Angebot“ → „Kontaktperson für dieses Angebot“
-- Nutzerauftrag 25.11.2026: Umbenennung an beiden Stellen (Einleitung der Jahresofferte im Code, Innendienst-
-- Bezeichnung im Ansprechpartner-Baustein als Vorlagenwert), alle Mandanten.
-- Zweck: processor_label der PDF-Vorlagen umstellen, aber nur dort, wo exakt noch der bisherige Text steht.
-- Auswirkung auf Bestandsdaten: andere/eigene Beschriftungen bleiben unverändert. Gespeicherte Angebote,
-- erfasste PDF-Stände und versendete PDFs werden nicht verändert.
-- Wiederholbar. Kurze Sperrwartezeit.
SET @wc_processor_label_lock_wait=@@SESSION.lock_wait_timeout;
SET SESSION lock_wait_timeout=5;

UPDATE offer_templates
SET pdf_contact_defaults_json=JSON_SET(pdf_contact_defaults_json,'$.processor_label','Kontaktperson für dieses Angebot'),
    updated_at=CURRENT_TIMESTAMP
WHERE pdf_contact_defaults_json IS NOT NULL
  AND JSON_VALID(pdf_contact_defaults_json)
  AND JSON_UNQUOTE(JSON_EXTRACT(pdf_contact_defaults_json,'$.processor_label'))='Zuständige Kontaktperson für dieses Angebot';

SET SESSION lock_wait_timeout=@wc_processor_label_lock_wait;
