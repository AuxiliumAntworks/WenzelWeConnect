-- Migration 547: Zusatztext je Mandant für die Zahlungsbedingungen in der Einleitung (Jahresofferte)
-- Nutzerauftrag 25.11.2026: vordefinierter Text je Mandant unter „Fakturenlauf“, gepflegt bei Zahlungsziel und
-- Fakturenlauf (Grundeinstellungen → Unternehmen). Feld für alle Mandanten, unabhängig von „Grundwert verwenden“;
-- nur WeCombi vorbelegt mit „Rechnungsversand: ausschließlich elektronisch per Mail“. Kein Grundwert.
-- Zweck: 1. Spalte tenant_customer_defaults.intro_payment_note (NULL = keine Zusatzzeile).
--        2. WeCombi vorbelegen. Fehlt die Mandantenzeile, wird sie mit use_base=1 angelegt (Grundwert bleibt
--           wirksam, Zahlenwerte = aktueller Grundwert wie beim Speichern mit „Grundwert verwenden“).
-- Auswirkung auf Bestandsdaten: Zahlungsziel, Fakturenlauf und Vererbung bleiben unverändert; ein bereits
-- gesetzter Zusatztext wird nicht überschrieben. Bereits erzeugte PDF-Stände bleiben unverändert.
-- Wiederholbar. Kurze Sperrwartezeit.
SET @wc_intro_payment_note_lock_wait=@@SESSION.lock_wait_timeout;
SET SESSION lock_wait_timeout=5;

ALTER TABLE tenant_customer_defaults ADD COLUMN IF NOT EXISTS intro_payment_note VARCHAR(255) NULL;

INSERT INTO tenant_customer_defaults (tenant_id,payment_terms_days,invoice_cycle_days,revision,use_base,intro_payment_note)
SELECT t.id,b.payment_terms_days,b.invoice_cycle_days,1,1,'Rechnungsversand: ausschließlich elektronisch per Mail'
FROM app_tenants t JOIN customer_default_base b ON b.id=1
WHERE t.code='wecombi'
ON DUPLICATE KEY UPDATE
  revision=IF(tenant_customer_defaults.intro_payment_note IS NULL,tenant_customer_defaults.revision+1,tenant_customer_defaults.revision),
  intro_payment_note=COALESCE(tenant_customer_defaults.intro_payment_note,VALUES(intro_payment_note));

SET SESSION lock_wait_timeout=@wc_intro_payment_note_lock_wait;
