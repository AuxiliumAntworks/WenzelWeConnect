-- Nutzerauftrag 12.11.2026: Spalte „Hinweis“ einer Angebotsmatrix nachträglich ergänzen und je Zeile
-- bearbeiten (/system/offers/freight). Der Hinweis gehört zum Angebot, nicht zur Stammmatrix, weil
-- Stammmatrizen (freight_tariff_price_rows) teils von mehreren Angeboten genutzt werden.
-- Zweck: angebotsbezogener Hinweis je Matrixzeile in offer_freight_tariff_lines (wie die angebotsbezogene
-- Zeilenbezeichnung from_text). NULL = kein angebotseigener Wert, es gilt wie bisher der Hinweis der
-- Stammzeile (Migration 491); Leertext = im Angebot bewusst entfernt.
-- Auswirkung auf Bestandsdaten: rein additiv, eine NULL-Spalte am Tabellenende (MariaDB 10.11:
-- INSTANT-ADD, keine Tabellenkopie). Keine bestehende Zeile wird geändert; Angebote, Angebotsstände
-- und PDFs bleiben unverändert, bis ein Hinweis im Angebot gespeichert wird. Verträglich mit dem
-- bisherigen Code (alle INSERTs nennen ihre Spalten). Wiederholbar.

ALTER TABLE offer_freight_tariff_lines ADD COLUMN IF NOT EXISTS hint_text VARCHAR(500) NULL;
