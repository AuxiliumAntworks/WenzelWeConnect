# Installation v1374

1. Paketdateien bereitstellen.
2. Datenbankmigration ausführen:

```sql
_database/migrations/167_shippingnet_customer_number_primary.sql
```

Die Migration entfernt keine Nummern. Sie baut ausschließlich die bestehenden **Shipping.net-Umsatzzuordnungen** neu auf:

- Schlüssel: SN-Kundennummer
- SN-Adressnummer: nur Information, kein Zuordnungsschlüssel und keine Eindeutigkeitsbasis
- doppelte SN-Kundennummern: keine automatische Zuordnung

3. In der Kundenakte unter **Adressen** prüfen:

- Hauptadresse: Bearbeitung über **Kunde bearbeiten → Shipping.net · Hauptadresse**
- Projekt-/Subadresse: Bearbeitung direkt über **Adresse bearbeiten → Shipping.net**

4. Danach unter **Umsätze → Zuordnungen** kontrollieren, ob doppelte oder fehlende SN-Kundennummern offen sind.
