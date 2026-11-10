-- Nutzerauftrag 09.11.2026: optionale Spalte „Hinweis“ je Preiszeile der Frachtmatrix
-- (z. B. „1/4 LKW“, „Komplett LKW“). Eigenes Feld, getrennt vom bestehenden Feld „Info“
-- (info_text, enthält automatische Importtexte). Import, Matrixbearbeitung und
-- Angebotsstand übernehmen den Hinweis; das Angebots-PDF zeigt ihn als letzte Spalte,
-- nur wenn die Frachttabelle mindestens einen Hinweis enthält.
-- Auswirkung auf Bestandsdaten: rein additiv, zwei NULL-Spalten am Tabellenende
-- (MariaDB 10.11: INSTANT-ADD, keine Tabellenkopie). Bestehende Matrizen, Angebote und
-- PDFs bleiben unverändert. Wiederholbar.

ALTER TABLE freight_tariff_price_rows ADD COLUMN IF NOT EXISTS hint_text VARCHAR(500) NULL;
ALTER TABLE offer_freight_matrix_rows ADD COLUMN IF NOT EXISTS hint_text VARCHAR(500) NULL;
