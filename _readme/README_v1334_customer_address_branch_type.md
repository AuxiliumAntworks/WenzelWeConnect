# Installation v1334

1. Paket vollständig über den bestehenden Programmstand kopieren.
2. Regulär die Migration ausführen:

```bash
mysql -u wenzel_u -p wenzel_db < _database/migrations/156_customer_address_branch_type.sql
```

Alternativ ergänzt die Anwendung den ENUM-Wert `branch` beim ersten Aufruf der Kundenadressverwaltung defensiv selbst, sofern der Datenbankbenutzer `ALTER TABLE` ausführen darf.

## Prüfung

- `/admin/customer-address/edit?customer_id=91` öffnen.
- Im Feld **Adresstyp** muss **Niederlassung** auswählbar sein.
- Adresse speichern und anschließend die Kundenansicht prüfen.
