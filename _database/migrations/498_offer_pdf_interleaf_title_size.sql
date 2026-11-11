-- Nutzerauftrag 10.11.2026: neuer Angebotsbaustein „Zwischenblatt“ (eigene PDF-Seite,
-- große Überschrift ohne Nummerierung, Freitext). Die Schriftgröße der Überschrift ist
-- je PDF-Vorlage einstellbar (Bausteinverwaltung → Zwischenblatt → Vorlagen-Reiter).
-- Auswirkung auf Bestandsdaten: keine. Die Spalte ist additiv und NULL; NULL bedeutet
-- Startwert 28 pt. Bestehende Vorlagen, Angebote und erzeugte PDFs bleiben unverändert.
ALTER TABLE offer_templates
    ADD COLUMN IF NOT EXISTS pdf_interleaf_title_size_pt DECIMAL(4,1) NULL, ALGORITHM=INPLACE, LOCK=NONE;
