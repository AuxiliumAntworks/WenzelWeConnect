# Update v1062

1. Paket vollständig einspielen.
2. Migration `database/migrations/123_warehouse_logistics_canonical_structure.sql` ausführen.
3. Betroffenes Angebot einmal öffnen oder speichern, damit die zentrale Nummerierung neu berechnet wird.

Danach gilt ausschließlich:

- Struktur: `warehouse_logistics`
- Parent: `logistics_container`
- Bausteincode: `warehouse.logistics`

Der alte Strukturschlüssel `lagerlogistik` wird entfernt.
