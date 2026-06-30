# Installation v1381

1. Paket vollständig über den aktuellen Stand einspielen.
2. Migration `_database/migrations/169_customer_create_shippingnet_schema_hardening.sql` ausführen.
3. Kundenanlage testen: Unternehmen ohne SN-Nummern sowie Unternehmen mit SN-Kundennummer und leerer SN-Adressnummer speichern.
4. Bei einem Fehler die angezeigte Referenz `CUSTOMER-...` im PHP-Error-Log suchen.

Die Anwendung versucht die kleine Schemahärtung zusätzlich zur Laufzeit. Die Migration bleibt der verbindliche Deploy-Weg.
