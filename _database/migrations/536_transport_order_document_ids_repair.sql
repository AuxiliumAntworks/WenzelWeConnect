-- Nutzerauftrag 23.11.2026 (Gesamtprüfung, Paket 1, alle Mandanten): Dokumentverweise der Kunden-Transportaufträge reparieren.
-- Ursache (am Produktivbestand geprüft): TransportOrderSubmission::store() las die Dokument-ID mit lastInsertId();
-- hinter AuditedPDO lieferte das die ID des change_logs-Eintrags statt der lead_documents-ID. Dadurch zeigten
-- public_transport_order_parts.order_document_id und .delivery_document_id auf nicht existierende Dokumente
-- (Stand 23.11.2026: 21 von 21 Teilen). Code-Ursache zentral behoben: AuditedPDO::lastInsertId() liefert die Fach-ID.
-- Zweck: Jeder verwaiste Verweis wird auf das Dokument gesetzt, das genau sein change_logs-Eintrag
-- (table_name='lead_documents', event_type='db.insert', record_id) als angelegtes Dokument ausweist.
-- Schutzbedingungen: Nur Verweise, die auf kein Dokument des Anfrage-Leads zeigen; Zieldokument gehört zum Lead
-- der Transportanfrage; technischer Dateiname passt zur Art (…-order.pdf bzw. …-delivery.pdf).
-- Auswirkung auf Bestandsdaten: ändert ausschließlich die beiden Dokumentverweis-Spalten betroffener Teile;
-- Dokumente, Dateien, Anfragen und Leads bleiben unverändert. Sicherung der Altwerte und Zuordnung:
-- ~/.claude/weconnect-backups/transport-order-doc-ids-20261123/ (außerhalb des Projektordners).
-- Voraussetzung: Die change_logs-Einträge der betroffenen Dokumente existieren noch (Bereinigung nach 30 Tagen).
-- Wiederholbar: Nach dem Lauf erfüllt kein Teil mehr die Bedingung. Kurze Sperrzeit (wenige Zeilen, Primärschlüssel).
SET @transport_doc_repair_lock_wait = @@SESSION.lock_wait_timeout;
SET SESSION lock_wait_timeout = 5;
UPDATE public_transport_order_parts x
JOIN public_lead_requests r ON r.id = x.request_id
JOIN change_logs cl ON cl.id = x.order_document_id AND cl.table_name = 'lead_documents' AND cl.event_type = 'db.insert'
JOIN lead_documents d ON d.id = CAST(cl.record_id AS UNSIGNED) AND d.lead_id = r.lead_id AND d.stored_name LIKE '%-order.pdf'
LEFT JOIN lead_documents cur ON cur.id = x.order_document_id AND cur.lead_id = r.lead_id
SET x.order_document_id = d.id
WHERE cur.id IS NULL;
UPDATE public_transport_order_parts x
JOIN public_lead_requests r ON r.id = x.request_id
JOIN change_logs cl ON cl.id = x.delivery_document_id AND cl.table_name = 'lead_documents' AND cl.event_type = 'db.insert'
JOIN lead_documents d ON d.id = CAST(cl.record_id AS UNSIGNED) AND d.lead_id = r.lead_id AND d.stored_name LIKE '%-delivery.pdf'
LEFT JOIN lead_documents cur ON cur.id = x.delivery_document_id AND cur.lead_id = r.lead_id
SET x.delivery_document_id = d.id
WHERE cur.id IS NULL;
SET SESSION lock_wait_timeout = @transport_doc_repair_lock_wait;
