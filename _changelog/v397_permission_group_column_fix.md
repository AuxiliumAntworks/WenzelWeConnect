# v397 Permission-Spalten-Fix

## Fehler behoben

- Migration `096_change_logging_before_save_refactor.sql` verwendete fälschlich `permission_group`.
- Live-Schema verwendet `permissions.category`.
- Der Permission-Seed für `logging.view` und `logging.revert` ist jetzt kompatibel mit dem bestehenden Rollen-/Rechtesystem.

## Betroffen

- Protokollierung
- Rollen & Berechtigungen
- Datenbankmigrationen
