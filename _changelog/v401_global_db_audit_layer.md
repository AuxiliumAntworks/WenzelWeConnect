# v401 – Globale DB-Protokollierung

## Ziel
Jede Änderung im System muss zentral protokolliert werden – unabhängig davon, ob sie aus Angeboten, Kunden, Einstellungen, Rollen, Bausteinen oder anderen Adminbereichen kommt.

## Umsetzung
- Neuer `AuditedPDO` als globaler Datenbank-Layer.
- Neuer `AuditedPDOStatement` für `prepare()->execute()`.
- `Database::pdo()` liefert jetzt den auditfähigen PDO-Wrapper.
- Jede `INSERT`-, `UPDATE`- und `DELETE`-Operation wird zentral geprüft.
- `change_logs` wird nicht rekursiv selbst protokolliert.
- `audit_logs` wird ebenfalls ausgeschlossen, damit keine Endlosschleifen entstehen.

## Protokolliert wird
- Wer: `user_id` aus Session
- Wann: `created_at`
- Wo: URL, Methode, Tabelle, Datensatz-ID
- Was: Operation `db.insert`, `db.update`, `db.delete`
- Wie: Vorher-/Nachher-Daten und Feld-Diff, sofern Datensatz-ID ermittelbar
- Fallback: SQL-Änderung ohne eindeutige ID wird dennoch als technischer Änderungsnachweis protokolliert

## Rückgängig
- Für Updates/Deletes mit eindeutiger Datensatz-ID bleibt Rückgängig über `before_data` möglich.
- Komplexe SQL-Änderungen ohne eindeutige ID werden protokolliert, sind aber nicht automatisch rückgängig machbar.

## Migration
- `database/migrations/098_global_db_audit_layer.sql`
