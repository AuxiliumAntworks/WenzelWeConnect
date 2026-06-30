# Update v1063

1. Paket einspielen.
2. Migration `database/migrations/124_warehouse_logistics_offer_parent_fix.sql` ausführen.
3. Betroffenes Angebot einmal öffnen. Die automatische Strukturprüfung berechnet Parent, Reihenfolge und Nummerierung neu.

Erwartete Darstellung:

- 1 Logistik-Leistungen
- 1.1 Destinationen
- 1.2 Frachtkosten
- 1.3 Laufzeiten
- 1.4 Zusatzleistungen
- 1.5 Lagerlogistik
