-- v397: Protokollierung ohne separaten System-Snapshot
-- Kompatibilitätsfix: Die bestehende permissions-Tabelle verwendet category, nicht permission_group.
-- Der Stand vor dem Speichern wird direkt in change_logs.before_data abgelegt.
-- Bereits vorhandene Tabellen bleiben unangetastet; diese Migration ist bewusst nicht destruktiv.

INSERT INTO permissions (code, name, description, category, created_at, updated_at)
VALUES ('logging.view','Protokollierung ansehen','Änderungsprotokolle und Systemaktivitäten ansehen.','system',NOW(),NOW()),
       ('logging.revert','Änderungen rückgängig machen','Unterstützte Änderungen anhand des Vorher-Standes wiederherstellen.','system',NOW(),NOW())
ON DUPLICATE KEY UPDATE
  name = VALUES(name),
  description = VALUES(description),
  category = VALUES(category),
  updated_at = NOW();

-- Das frühere Recht logging.snapshot wird nicht mehr benötigt.
UPDATE permissions
SET description = 'Veraltet: System-Snapshots werden nicht mehr verwendet; Vorher-Stände werden direkt im Änderungsprotokoll gespeichert.',
    category = 'system',
    updated_at = NOW()
WHERE code = 'logging.snapshot';
