# Translogica-Import: mehrere Läufe einreihen (20.11.2026)

Nutzerauftrag „Mehrere Importe starten können?“, Entscheidungen 20.11.2026:

- **Warteschlange:** Trockenläufe, Importe und „Sofort importieren“ lassen sich jederzeit einreihen, beliebig viele, auch mehrere je Mandant. Der bestehende Worker (minütlicher Cron, MariaDB-Sperre) arbeitet je Aufruf genau einen Lauf in Anlagereihenfolge ab; nie parallel. Jeder Lauf liest Translogica und WeConnect erst beim Start, sieht also die Ergebnisse der Läufe davor.
- **Rücknahme:** nur einreihbar, wenn für den Mandanten des zurückzunehmenden Laufs kein Lauf wartet oder läuft. Der Button „Zurücknehmen“ ist dann gesperrt (Tooltip), der Server prüft dasselbe.
- **Anzeige:** Die Buttons „Trockenlauf“, „Import starten“ und „Sofort importieren“ bleiben bei offenen Läufen aktiv. Die Seite verfolgt den ältesten offenen Lauf und lädt nach dessen Ende neu. Die Erfolgsmeldung nennt die Zahl der davor wartenden Läufe.
- Durchsatz: höchstens ein Lauf je Minute (ein Lauf je Cron-Aufruf); längere Läufe verzögern die folgenden entsprechend.

Keine Migration. Dateien und Hashes: `translogica-import-warteschlange-upload.json`. Sicherung des Ausgangsstands: `../WeConnect-Sicherungen/20261120-translogica-import-warteschlange/`.

Prüfung: `tests/translogica_import_mariadb_test.php` (drei Läufe, zwei Mandanten, Reihenfolge, nichts gespeichert, Rücknahmesperre je Mandant), `tests/translogica_import_change_mariadb_test.php`, Syntax, Render-Prüfung des Importbereichs. Nicht durchgeführt: Browser-Sichtprüfung Desktop/Mobil, produktive Abnahme.
