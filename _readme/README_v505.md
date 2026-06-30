# v505 – Migration Doppelspalten-Notice behoben

## Problem

Beim Einspielen kam:

- `Note: #1060 Doppelter Spaltenname: 'sent_edit_unlocked_at'`
- `Note: #1060 Doppelter Spaltenname: 'sent_edit_unlocked_by'`

## Ursache

Die Spalten wurden bereits über die Runtime-Schema-Prüfung angelegt.
Die zusätzliche SQL-Migration hat auf manchen MariaDB/MySQL-Setups trotz `IF NOT EXISTS` eine Notice ausgegeben.

## Lösung

Die Migration `110_sent_offer_edit_unlock_until_next_send.sql` legt die Spalten nicht mehr direkt an.

Die Anlage erfolgt weiterhin sicher über:

`wenzel_sent_offer_edit_schema_ensure()`

Diese Funktion prüft vor jedem `ALTER TABLE`, ob die Spalte bereits vorhanden ist.

## Keine Funktionsänderung

Die Logik bleibt unverändert:

- „Trotzdem bearbeiten“ hebt die Sperre bis zum nächsten Kundenversand auf.
- Frachtkostentabelle bleibt im Angebot gespeichert.
