# Installation v1373

1. Paketdateien bereitstellen.
2. Datenbankmigration ausführen:

```sql
_database/migrations/166_shippingnet_customer_and_address_numbers.sql
```

Die Migration macht `customer_external_ids.external_address_id` optional. Der vorhandene eindeutige Index bleibt bestehen: echte Adressnummern sind weiterhin je Quelle eindeutig, mehrere Zuordnungen ohne Adressnummer sind zulässig.

3. Unter **Kundenakte → Umsätze → Externe Nummern** prüfen:
   - Kundennummer: ergänzende Information/Plausibilitätsprüfung
   - Adressnummer: primärer Umsatzabgleich mit `S_ID_SHIPPINGNET_ADR` bzw. der Translogica-Adress-ID

Es werden keine bestehenden Umsatzbuchungen verändert. Bestehende Zuordnungen mit Adressnummer bleiben unverändert wirksam.
