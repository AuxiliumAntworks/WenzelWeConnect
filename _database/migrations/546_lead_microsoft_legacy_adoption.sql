-- Migration 546: Wenzel-Microsoft-Altquellen aus Partition 0 der geprüften Wenzel-Kalenderzuordnung zuordnen
-- Nutzerauftrag 25.11.2026 (_manual/leads-globalmind-aktivierungspruefung.md): Leads möglichst schnell aktivieren.
-- Mit TENANT_LEAD_WORKFLOWS=1 verlangt jeder bestehende Outlook-Termin eine Kontozuordnung (LeadCalendarContext);
-- Altbestand liegt seit Migration 389/390 in Partition 0 (binding_id 0).
-- Nutzerentscheidung 25.11.2026: Übernahme per Migration statt Einzelwerkzeug. Regel wie
-- App\Services\LeadLegacyMicrosoftAdoption: gespeicherte Kalender-ID exakt (binär) gleich der Quelle einer aktiven
-- Wenzel-Zuordnung (app_tenants.code='wenzel') der passenden Art; Inbox/Sync-Zustand/Subscription zusätzlich
-- gleicher Benutzer; Mailimport über Verbindung + Postfach; nur Wenzel-Leads; nur bei genau einem Treffer.
--   lead         → leads.outlook_binding_id          (Art appointments oder leads, Outlook-Termin vorhanden)
--   follow_up    → lead_follow_up_outlook_events      (Art leads, Termin-ID vorhanden)
--   inbox        → lead_outlook_inbox (+ tenant_id)   (Art appointments, Termin-ID vorhanden)
--   cursor       → lead_calendar_sync_states          (Art appointments)
--   subscription → lead_calendar_subscriptions        (Art appointments)
--   mail         → lead_email_imports.source_binding_id (Art mailbox)
-- Auswirkung auf Bestandsdaten: nur Zuordnungsspalten (binding_id bzw. outlook_binding_id 0 → Zuordnung, Inbox
-- zusätzlich tenant_id NULL → Wenzel). Inhalte, Termine, Zeitstempel (updated_at bleibt) unverändert. Nicht
-- eindeutig zuordenbare Zeilen bleiben in Partition 0. Zeilen, deren Übernahme einen eindeutigen Schlüssel
-- verletzen würde, bleiben unverändert. Stand 25.11.2026 (lesend): 881 Leads, 52 Wiedervorlagen, 31 Inbox,
-- 3 Sync-Zustände, 1 Subscription, 0 Mailimporte. Kein Protokolleintrag in tenant_lead_microsoft_audit (kein
-- handelnder Benutzer); Vorher-Stand gesichert (siehe Handbuch). Verträglich mit dem laufenden Code bei
-- ausgeschaltetem Schalter (Altabläufe lesen Partition 0 nicht über binding_id). Wiederholbar.
SET @wc_lead_adopt_lock_wait=@@SESSION.lock_wait_timeout;
SET SESSION lock_wait_timeout=5;

UPDATE leads l
JOIN (
    SELECT l2.id AS row_id, MIN(b.id) AS binding_id
    FROM leads l2
    JOIN app_tenants t ON t.id=l2.tenant_id AND t.code='wenzel'
    JOIN tenant_lead_microsoft_bindings b ON b.tenant_id=t.id AND b.is_enabled=1 AND b.source_kind IN ('appointments','leads')
        AND CONVERT(b.source_id USING utf8mb4) COLLATE utf8mb4_bin=CONVERT(l2.outlook_calendar_id USING utf8mb4) COLLATE utf8mb4_bin
    WHERE l2.outlook_binding_id=0 AND COALESCE(l2.outlook_event_id,'')<>''
    GROUP BY l2.id HAVING COUNT(*)=1
) x ON x.row_id=l.id
SET l.outlook_binding_id=x.binding_id, l.updated_at=l.updated_at
WHERE l.outlook_binding_id=0;

UPDATE lead_follow_up_outlook_events f
JOIN (
    SELECT f2.id AS row_id, MIN(b.id) AS binding_id
    FROM lead_follow_up_outlook_events f2
    JOIN leads l ON l.id=f2.lead_id
    JOIN app_tenants t ON t.id=l.tenant_id AND t.code='wenzel'
    JOIN tenant_lead_microsoft_bindings b ON b.tenant_id=t.id AND b.is_enabled=1 AND b.source_kind='leads'
        AND CONVERT(b.source_id USING utf8mb4) COLLATE utf8mb4_bin=CONVERT(f2.calendar_id USING utf8mb4) COLLATE utf8mb4_bin
    WHERE f2.binding_id=0 AND COALESCE(f2.outlook_event_id,'')<>''
    GROUP BY f2.id HAVING COUNT(*)=1
) x ON x.row_id=f.id
SET f.binding_id=x.binding_id, f.updated_at=f.updated_at
WHERE f.binding_id=0;

UPDATE lead_outlook_inbox i
JOIN (
    SELECT i2.id AS row_id, MIN(b.id) AS binding_id, MIN(t.id) AS tenant_id
    FROM lead_outlook_inbox i2
    JOIN app_tenants t ON t.code='wenzel'
    JOIN tenant_lead_microsoft_bindings b ON b.tenant_id=t.id AND b.is_enabled=1 AND b.source_kind='appointments' AND b.user_id=i2.user_id
        AND CONVERT(b.source_id USING utf8mb4) COLLATE utf8mb4_bin=CONVERT(i2.calendar_id USING utf8mb4) COLLATE utf8mb4_bin
    LEFT JOIN leads cl ON cl.id=i2.converted_lead_id
    WHERE i2.binding_id=0 AND (i2.tenant_id IS NULL OR i2.tenant_id=t.id) AND COALESCE(i2.outlook_event_id,'')<>''
        AND (i2.converted_lead_id IS NULL OR cl.tenant_id=t.id)
    GROUP BY i2.id HAVING COUNT(*)=1
) x ON x.row_id=i.id
LEFT JOIN lead_outlook_inbox dup ON dup.user_id=i.user_id AND dup.binding_id=x.binding_id AND dup.calendar_id=i.calendar_id AND dup.outlook_event_id=i.outlook_event_id
SET i.binding_id=x.binding_id, i.tenant_id=x.tenant_id, i.updated_at=i.updated_at
WHERE i.binding_id=0 AND dup.id IS NULL;

UPDATE lead_calendar_sync_states s
JOIN (
    SELECT s2.id AS row_id, MIN(b.id) AS binding_id
    FROM lead_calendar_sync_states s2
    JOIN app_tenants t ON t.code='wenzel'
    JOIN tenant_lead_microsoft_bindings b ON b.tenant_id=t.id AND b.is_enabled=1 AND b.source_kind='appointments' AND b.user_id=s2.user_id
        AND CONVERT(b.source_id USING utf8mb4) COLLATE utf8mb4_bin=CONVERT(s2.calendar_id USING utf8mb4) COLLATE utf8mb4_bin
    WHERE s2.binding_id=0
    GROUP BY s2.id HAVING COUNT(*)=1
) x ON x.row_id=s.id
LEFT JOIN lead_calendar_sync_states dup ON dup.user_id=s.user_id AND dup.binding_id=x.binding_id
SET s.binding_id=x.binding_id, s.updated_at=s.updated_at
WHERE s.binding_id=0 AND dup.id IS NULL;

UPDATE lead_calendar_subscriptions s
JOIN (
    SELECT s2.id AS row_id, MIN(b.id) AS binding_id
    FROM lead_calendar_subscriptions s2
    JOIN app_tenants t ON t.code='wenzel'
    JOIN tenant_lead_microsoft_bindings b ON b.tenant_id=t.id AND b.is_enabled=1 AND b.source_kind='appointments' AND b.user_id=s2.user_id
        AND CONVERT(b.source_id USING utf8mb4) COLLATE utf8mb4_bin=CONVERT(s2.calendar_id USING utf8mb4) COLLATE utf8mb4_bin
    WHERE s2.binding_id=0
    GROUP BY s2.id HAVING COUNT(*)=1
) x ON x.row_id=s.id
LEFT JOIN lead_calendar_subscriptions dup ON dup.user_id=s.user_id AND dup.binding_id=x.binding_id
SET s.binding_id=x.binding_id, s.updated_at=s.updated_at
WHERE s.binding_id=0 AND dup.id IS NULL;

UPDATE lead_email_imports e
JOIN (
    SELECT e2.id AS row_id, MIN(b.id) AS binding_id
    FROM lead_email_imports e2
    JOIN leads l ON l.id=e2.lead_id
    JOIN app_tenants t ON t.id=l.tenant_id AND t.code='wenzel'
    JOIN tenant_lead_microsoft_bindings b ON b.tenant_id=t.id AND b.is_enabled=1 AND b.source_kind='mailbox'
        AND b.connection_id=e2.source_connection_id AND b.mailbox_id=e2.source_mailbox_id
    WHERE e2.source_binding_id=0
    GROUP BY e2.id HAVING COUNT(*)=1
) x ON x.row_id=e.id
LEFT JOIN lead_email_imports dup ON dup.lead_id=e.lead_id AND dup.source_binding_id=x.binding_id AND dup.graph_message_id=e.graph_message_id
SET e.source_binding_id=x.binding_id
WHERE e.source_binding_id=0 AND dup.id IS NULL;

SET SESSION lock_wait_timeout=@wc_lead_adopt_lock_wait;
