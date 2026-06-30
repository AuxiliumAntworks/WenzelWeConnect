# Installation v1382

1. Paket vollständig über den bestehenden Programmstand kopieren.
2. Migration `_database/migrations/170_translogica_revenue_import_profile.sql` ausführen.
3. Unter **Umsätze → Importprofile** prüfen, ob das Profil **Translogica Umsatzexport (Header-CSV)** aktiv ist.
4. Unter **Umsätze → Datei testen** die Datei `Translogica_Umsaetze_2010-2025.csv` hochladen. Das Profil muss automatisch erkannt werden.
5. Erst nach erfolgreichem Testlauf die Datei in den produktiven Importordner legen beziehungsweise den Import starten.

Die Migration ist idempotent und kann bei Bedarf erneut ausgeführt werden.
