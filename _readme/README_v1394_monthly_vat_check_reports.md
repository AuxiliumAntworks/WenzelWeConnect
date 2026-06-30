# Installation v1394

1. Paket über den bestehenden Programmstand kopieren.
2. `_database/migrations/173_monthly_vat_check_reports.sql` ausführen.
3. Als Superadmin `Einstellungen → Monatliche UID-Prüfung` öffnen.
4. Prüfung aktivieren, Prüfungstag und Berichtsempfänger festlegen.
5. Den angezeigten Cron-Endpunkt täglich aufrufen.

Der Cron darf täglich ausgeführt werden. WeConnect prüft intern, ob der konfigurierte Tag erreicht wurde und im aktuellen Monat bereits ein erfolgreicher automatischer Lauf vorhanden ist.

CLI-Beispiel:

`php public/cron/monthly-vat-check/index.php CRON_KEY`

HTTP-Beispiel:

`/cron/monthly-vat-check?key=CRON_KEY`
