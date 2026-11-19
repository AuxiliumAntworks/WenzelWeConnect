-- Nutzerauftrag 17.11.2026: Angebot 794 (und weitere Altbestände) lässt sich nicht duplizieren; Variante 1 = Daten reparieren.
-- Ursache (geprüft am Produktivbestand): Zwischen 07.10. und 28.10.2026 schrieb die Matrix-Übernahme in
-- offer_freight_matrix_cells.offer_matrix_row_id statt der ID der neuen Angebotsmatrixzeile die ID des
-- zugehörigen change_logs-Eintrags (AuditedPDO + lastInsertId()). Im Code seit 02.11.2026 behoben
-- (OfferFreightMatrixService, lastInsertIdForTable). Die verwaisten Verweise lassen die Kopierfunktion
-- (OfferFreightCloneService::mapped) abbrechen.
-- Zweck: Jede verwaiste Zelle wird auf die Matrixzeile gesetzt, die genau ihr change_logs-Eintrag
-- (table_name='offer_freight_matrix_rows', record_id) als angelegte Zeile ausweist.
-- Schutzbedingungen: nur Zellen, deren bisheriger Verweis auf keine Zeile derselben Matrix zeigt; Zielzeile
-- gehört zur selben Matrix; die Quellfrachtzeile der Zelle gehört zum selben Angebot/Baustein, hat dieselbe
-- Tarifzeile wie die Zielzeile und denselben Preis. Preise, Zonen, Zeilen und alle übrigen Spalten bleiben unverändert.
-- Auswirkung auf Bestandsdaten: ändert ausschließlich offer_freight_matrix_cells.offer_matrix_row_id der
-- betroffenen Zellen (Produktivstand 17.11.2026: 3.377 Zellen in 52 Matrizen, 20 Wenzel-Angebote).
-- updated_at bleibt unverändert. Wiederholbar: nach dem Lauf trifft keine Zelle mehr die Bedingung.
SET @cell_relink_lock_wait = @@SESSION.lock_wait_timeout;
SET SESSION lock_wait_timeout = 5;
UPDATE offer_freight_matrix_cells c
JOIN offer_freight_matrices m ON m.id = c.offer_matrix_id
JOIN change_logs cl ON cl.id = c.offer_matrix_row_id AND cl.table_name = 'offer_freight_matrix_rows'
JOIN offer_freight_matrix_rows r ON r.id = CAST(cl.record_id AS UNSIGNED) AND r.offer_matrix_id = c.offer_matrix_id
JOIN offer_freight_tariff_lines l ON l.id = c.source_offer_line_id
    AND l.offer_id = m.offer_id
    AND COALESCE(l.block_instance_id, 0) = COALESCE(m.block_instance_id, 0)
    AND COALESCE(l.price_row_id, 0) = COALESCE(r.source_price_row_id, 0)
    AND ROUND(l.net_price, 2) = ROUND(c.price, 2)
LEFT JOIN offer_freight_matrix_rows cur ON cur.id = c.offer_matrix_row_id AND cur.offer_matrix_id = c.offer_matrix_id
SET c.offer_matrix_row_id = r.id
WHERE c.offer_matrix_row_id > 0 AND cur.id IS NULL;
SET SESSION lock_wait_timeout = @cell_relink_lock_wait;
