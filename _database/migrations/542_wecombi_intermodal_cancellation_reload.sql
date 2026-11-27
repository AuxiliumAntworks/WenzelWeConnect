-- Migration 542: Stornogebühren Intermodal in allen WeCombi-Angeboten aus dem Baustein neu laden
-- Nutzerauftrag 25.11.2026: „Bei allen Offerten WeCombi die Intermodal-Stornobedingungen aus dem Baustein
-- neu laden“. Nutzerentscheidungen 25.11.2026: alle WeCombi-Angebote (auch freigegeben und Papierkorb),
-- jede Instanz vollständig mit der aktuellen Vorbelegung (auch Instanzen, die bisher nur einen Teil
-- enthielten), ausgeschaltete Instanzen ebenfalls.
-- Zweck: Wie „Bausteinvorlage neu laden“ in der Bausteinbearbeitung – Titel und Inhalt der Instanzen des
-- Bausteins intermodal.cancellation_fees werden aus der aktuellen Bausteinvorbelegung übernommen und als
-- neu geladen gekennzeichnet. Seitenumbruch, Struktur, Sortierung und Ausrichtung entsprachen am 25.11.2026
-- bereits der Vorbelegung und bleiben unverändert.
-- Auswirkung auf Bestandsdaten: Nur Instanzen dieses Bausteins in Angeboten des Mandanten mit Code
-- „wecombi“ (Stand 25.11.2026: 26 Instanzen in 21 Angeboten). Andere Mandanten, andere Bausteine,
-- Angebotsstatus, Freigaben, versendete PDFs und Archive bleiben unverändert. Der Inhalt wird zum
-- Ausführungszeitpunkt aus der dann gültigen Bausteinvorbelegung gelesen.
-- Wiederholbar: Instanzen, deren Inhalt bereits der Vorbelegung entspricht, werden nicht erneut geändert.
-- Sicherung der betroffenen Datensätze: außerhalb des Projektordners (siehe _manual/wecombi-storno-neu-laden.md).
SET @wc_storno_reload_lock_wait=@@SESSION.lock_wait_timeout;
SET SESSION lock_wait_timeout=5;

UPDATE offer_block_instances i
JOIN offer_blocks b ON b.id=i.block_id AND b.code='intermodal.cancellation_fees'
JOIN offers o ON o.id=i.offer_id
JOIN app_tenants t ON t.id=o.tenant_id AND t.code='wecombi'
SET i.title=COALESCE(NULLIF(TRIM(b.default_title),''),b.name),
    i.content=b.default_content,
    i.data_json=JSON_SET(IF(JSON_VALID(i.data_json),i.data_json,'{}'),
        '$.editor','free_text',
        '$.loaded_from_block',JSON_EXTRACT('true','$'),
        '$.template_reloaded_at',DATE_FORMAT(NOW(),'%Y-%m-%dT%H:%i:%s'),
        '$.template_reloaded_by',NULL,
        '$.template_reloaded_source','migration_542'),
    i.updated_at=NOW()
WHERE NOT (i.content <=> b.default_content);

SET SESSION lock_wait_timeout=@wc_storno_reload_lock_wait;
