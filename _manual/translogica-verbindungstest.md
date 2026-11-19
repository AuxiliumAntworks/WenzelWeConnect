# Translogica – Verbindungstest (16.11.2026)

Nutzerauftrag 16.11.2026: Testskript für die Datenbankverbindung zu Translogica. Ausführung auf dem WeConnect-Host (Variante 1: Datei unter `tools/`, Upload und Aufruf durch den Nutzer).

- Ziel: MS SQL Server `80.122.187.250\TL`, Port 51170, Datenbank `master`, Benutzer `tl_reader`. Das Kennwort steht nicht im Projekt.
- Datei: `tools/translogica-connection-test.php` (neu). Mandantenumfang: keiner, reines Betriebswerkzeug.
- Aufruf auf dem Server im Webroot: `/opt/plesk/php/8.5/bin/php tools/translogica-connection-test.php`
- Bedienung und Exit-Codes: `_manual/06-integrationen.md`, Abschnitt „Translogica (MSSQL) – Verbindungstest“.

## Geprüft (16.11.2026)

- Vom WeConnect-Host lesend geprüft, ohne Anmeldung: TCP zu 80.122.187.250:51170 erreichbar (12 ms). `sqlsrv`/`pdo_sqlsrv` nur in `/opt/plesk/php/8.5/bin/php`, das SSH-Standard-`php` 8.3.6 hat keinen SQL-Server-Treiber.
- Lokal: `php -l` ohne Fehler. Lokal ist der Port nicht erreichbar (Exit 2, saubere Meldung). Der Anmelde-Fehlerpfad gegen einen Schein-Port endet mit Exit 4 und Treibermeldung. Ein Aufruf außerhalb der CLI (`php-cgi`) bricht ohne Ausgabe ab.

## Serverlauf (16.11.2026)

- Datei vom Nutzer hochgeladen; der Hashabgleich zeigt denselben Stand wie lokal.
- Lauf durch den Nutzer um 15:05: Anmeldung als `tl_reader` erfolgreich. Server `SASQLWLG001\TL`, SQL Server 15.0.2000.5 (2019), Standard Edition 64-bit.
- Für `tl_reader` sichtbare Datenbanken: `master`, `model`, `msdb`, `tempdb`, `TL_Cube`, `TL_DBAdmin`, `TL_Geonames`, `TL_Translation`, `TL_WEU`, `TL_WEU_Archive_LogData`, `TL_WEU_Archive_LogData_20220812` sowie Dotiga-Datenbanken (`DotigaGMG*`, `DotigaWCU*`, `DotigaWEU*`, `DotigaMasterDataIndex`, `DotigaModel`, `DotigaWorkflowInstanceStore`).
- Lokale `.env` am 16.11.2026 vom Nutzer umgestellt: `MSSQL_CONTACTS_*` zeigt auf `\TL`, Port 51170, `master`, `tl_reader`. Der alte Block `\CAS_CRM` ist entfernt.
- 18.11.2026: Schlüssel lokal in `TRANSLOGICA_*` umbenannt, Datenbank `TL_WEU` (Nutzerauftrag). Die Server-`.env` stellt der Nutzer um.

## Offen
- Erledigt 18.11.2026: Die CAS-CRM-Anbindung `MSSQL_CONTACTS_*` wird entfernt, siehe [cas-crm-mssql-entfernung.md](cas-crm-mssql-entfernung.md).
