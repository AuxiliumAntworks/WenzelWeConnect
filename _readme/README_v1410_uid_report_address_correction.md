# Installation v1410

1. Programmdateien einspielen.
2. Migration `_database/migrations/175_monthly_vat_address_corrections.sql` ausführen.
3. Unter **Einstellungen → Monatliche UID-Prüfung** einen bestehenden Bericht öffnen oder eine neue Prüfung starten.
4. Die eigenständige Berichtsübersicht befindet sich unter `/admin/vat-checks`.

Die Korrektur ist nur für Superadmins verfügbar. Vor der Übernahme wird die bisherige Hauptadresse wahlweise als Projektadresse oder Niederlassungsadresse gesichert.
