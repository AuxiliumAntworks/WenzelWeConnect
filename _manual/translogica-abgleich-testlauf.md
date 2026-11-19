# Translogica-Abgleich – Testlauf in den Einstellungen

**Stand 18.11.2026:** lokal geprüft und im Projektordner bereitgestellt. Noch nicht hochgeladen, Migration 518 nicht ausgeführt, Plesk-Aufgabe nicht angelegt, nicht produktiv abgenommen.

## Auftrag und Entscheidungen

Laut Nutzer (18.11.2026) soll eine Prüfansicht in den Einstellungen den Abgleich Translogica ↔ WeConnect zeigen. Fachregeln und Entscheidungen 1–19 stehen in `_docs/translogica-datenmodell.md`.

- **Zugriff und Geltung:** nur aktive globale Sysadmins (`current_user_is_sysadmin()` bei Anzeige, Start und Status). Die Seite ist global, die Ergebnisse werden je Mandant gezeigt. Es gibt keine mandantenspezifischen Codezweige; welche Translogica-Firma zu welchem Mandanten gehört, steht in der Tabelle `translogica_company_tenants`.
- **Layout:** Entwurf mit Mandantenreitern, vom Nutzer freigegeben.
  - Seitenkopf mit „Testlauf starten“. Den Rücksprung „Zurück zu den Einstellungen“ setzt das Layout zentral.
  - Karten „Verbindung“ und „Letzter Testlauf“.
  - Mandantenreiter (`wc-tenant-switcher`).
  - Filterfläche mit Kategorien und Suche.
  - Paginierung (`PaginationRenderer`).
  - Tabelle `wc-table--responsive`, mobil als Karten.
- **Zahlungsbedingungen:** Verglichen werden die Zahlenwerte aus Translogica. Diese Fälle kommen auf die Prüfliste:
  - Monatsende, Folgemonat oder Netto-Monate,
  - Titel, die den Zahlenwerten widersprechen.
- **Ansprechpartner:** Angezeigt werden nur die fehlenden. Zugeordnet wird über die E-Mail, ohne E-Mail über den Namen.
- **Ablauf:** Warteschlange mit minütlichem Worker.

## Abweichungen vom freigegebenen Entwurf

1. **Kategorie „Kein Import“ fehlt.** Der Testlauf liest nur TL-Nummern, unter denen seit 2022 verrechnet wurde. Unverrechnete Hauptadressen werden nach Entscheidung 13 trotzdem importiert. Damit gibt es nach den geltenden Regeln keinen Fall „Kein Import“. Die Kategorie wurde deshalb nicht angezeigt. **Vom Nutzer am 18.11.2026 bestätigt.**
2. **Bereich „Wochenreport“:** Er ist mit dem Folgepaket umgesetzt (siehe unten).

## Ablauf und Technik

1. „Testlauf starten“ legt einen Auftrag in `translogica_sync_runs` an. Läuft bereits einer oder wartet einer, wird dieser angezeigt.
2. Die Plesk-Aufgabe ruft jede Minute `public/cron/translogica-sync-worker/index.php` auf. Der Worker führt höchstens einen Lauf aus und sperrt sich gegen parallele Aufrufe (`GET_LOCK`).
3. `TranslogicaSyncSource` liest Translogica nur lesend: `ApplicationIntent=ReadOnly`, READ UNCOMMITTED, Sperr-Timeout 5 s, Abfrage-Timeout 120 s. Der Umfang sind die Kundenadressen aller TL-Nummern je Firma, unter denen seit dem 01.01.2022 eine Kundenrechnung gebucht wurde, sowie deren aktive Ansprechpartner.
4. `TranslogicaSyncWeConnectData` lädt den WeConnect-Stand mit acht gebündelten Abfragen, nie mit Abfragen je Datensatz. Optionale Spalten werden über `DatabaseSchema` geprüft.
5. `TranslogicaSyncComparison` bestimmt Hauptadresse und Niederlassungen, die Zuordnung (TL-Nummer, sonst UID), die Abweichungen und die Prüffälle. Die Logik arbeitet ohne Datenbank.
6. Die Ergebnisse werden in Blöcken zu je 300 Zeilen in `translogica_sync_run_rows` gespeichert; aufbewahrt werden die letzten fünf abgeschlossenen Läufe.

Zum Ende jedes Laufs schreibt der Worker seinen Status `cron_status_translogica_sync_worker`. Leerläufe werden nicht protokolliert.

## Upload und Aktivierung (Reihenfolge)

1. Migration `518_translogica_sync_preview.sql` hochladen und **einzeln ausführen**, nicht mit `tools/migrate.php migrate`. Sie ist additiv. Kontrolle: `SELECT * FROM translogica_company_tenants` liefert 3 Zeilen.
2. Die Dateien aus `translogica-abgleich-testlauf-upload.json` hochladen.
3. In Plesk eine geplante Aufgabe anlegen:
   - Typ „PHP-Skript ausführen“,
   - Skript `httpdocs/public/cron/translogica-sync-worker/index.php`,
   - Argument `--key=<System-Cron-Schlüssel>`,
   - **PHP-Version 8.5**,
   - Zeitplan `* * * * *`.
4. Abnahme:
   - Die Einstellungsübersicht und beide Menüs zeigen „Translogica-Abgleich“.
   - „Testlauf starten“ reiht einen Lauf ein; innerhalb von etwa einer Minute wechselt der Status auf „abgeschlossen“.
   - Die Reiter Wenzel, Global Mind und WeCombi zeigen Ergebnisse.

## Prüfungen (lokal, isolierte Arbeitskopie)

- `tests/translogica_sync_comparison_test.php` ist grün. Geprüft sind:
  - Hauptadresse und Niederlassungen, auch eine unverrechnete Hauptadresse und eine unklare Hauptadresse,
  - Zuordnung über TL-Nummer und UID,
  - alle Kategorien,
  - Zahlungsbedingungen je Mandant, Monatsende und Titelwiderspruch,
  - fehlende UID und Privatpersonen,
  - fehlende Ansprechpartner.
- `tests/translogica_sync_run_mariadb_test.php` ist grün: isolierte MariaDB, AuditedPDO, native Prepares, produktiver `sql_mode`, Migration 518 zweimal ausgeführt. Geprüft sind:
  - Doppelstart und Sperre,
  - Speicherung und Zusammenfassung,
  - Seiten, Kategorien und Suche einschließlich maskierter Platzhalter,
  - Fehlerfall und Abbruch hängender Läufe,
  - Aufräumen.
- **Echte Daten (nur lesend), lokal ausgewertet:** 3.820 Gruppen in 0,13 s bei 68 MB Spitzenspeicher.

  | Mandant | Neu | Ändern | Prüffall |
  |---|---:|---:|---:|
  | Wenzel | 3.065 | 366 | 22 |
  | Global Mind | 289 | 44 | 3 |
  | WeCombi | 13 | 12 | 6 |

  Zugeordnet wurden 318 Gruppen über die TL-Nummer und 127 über die UID; 3.375 haben keinen Treffer.
- Pflichttests: Arbeitskopie und Ausgangsstand liefern dasselbe Ergebnis.
  - **Grün:** `tenant_route_policy`, `settings_navigation`, `settings_tenant_navigation`, `submenu_navigation`, `recent_navigation`, `database_schema_request_cache`.
  - **Rot mit identischer Meldung, bekannte Fehler des Ausgangsstands:** `monolith_growth_guard`, `router_declarative_permissions` (device-request), `system_cron_key` (cron-jobs-Invariante), `monolith_completion` (settings/blocks).
  - `composer check` OK.
- **Visuell (eigene lokale Instanz mit synthetischen Daten):** Desktop 1440 px und Mobil 390 px, Kategorie „Ändern“ mit aufgeklappten Details. Kein horizontaler Überlauf, genau ein Rücksprung im Kopf, Eintrag in Übersicht und Menüs vorhanden. Nachweise: `_manual/nachweise/translogica-abgleich-20261118/`.
- **Nicht geprüft:**
  - echter Worker-Lauf gegen Translogica, denn Translogica ist nur vom Server erreichbar,
  - Darstellung im Zielsystem.

## Befund nebenbei

`customers.country_code` enthält Altkürzel (`D` 75, `I` 5, `SC` 4 u. a.). Der Abgleich zeigt sie als Abweichung. Siehe `_docs/translogica-datenmodell.md`, „Befund Länderkürzel“. Eine Korrektur ist nicht Teil dieses Pakets.

## Sicherung

`../WeConnect-Sicherungen/20261118-translogica-abgleich-testlauf/` enthält die sechs Codedateien, die per Hashabgleich dem Serverstand entsprechen, und drei Handbuchdateien, dazu `SHA256SUMS` und `LIESMICH.md`.

## Wochenreport (Folgepaket 18.11.2026)

Entscheidungen des Nutzers vom 18.11.2026: den Wochenreport jetzt bauen, Absender wie besprochen.

- **Inhalt:** alle Prüffälle des aktuellen Testlaufs, je Mandant mit TL-Nr., Unternehmen und Grund. Je Mandant werden höchstens 100 Zeilen gezeigt, dazu der Hinweis „… und N weitere“. Der Link „Prüffälle in WeConnect öffnen“ steht als Button im gemeinsamen Mailstil.
- **Empfänger:** alle aktiven globalen Sysadmins mit gültiger E-Mail (`ImprovementSuggestionNotificationService::sysadminRecipients`).
- **Absender:** Der angemeldete Sysadmin wählt auf der Seite im Bereich „Wochenreport“ eines seiner eigenen versandfähigen Microsoft-Postfächer (`TenantM365SenderAccess`). Beim Versand werden geprüft:
  - ist der Absender noch aktiver Sysadmin,
  - ist das Postfach noch verbunden, aktiviert und hat Senderechte.

  Versendet wird über Graph (`MailDeliveryService` mit Absenderpostfach, Mail-Log automatisch). Ohne Absender wird nicht versendet; die Seite zeigt das an.
- **Zeitpunkt:** montags ab 7:00 Uhr im Translogica-Worker. Dafür ist keine zusätzliche Plesk-Aufgabe nötig.
  1. Ist noch kein Testlauf von diesem Montag abgeschlossen, reiht der Worker einen ein.
  2. Ist er abgeschlossen, wird versendet, aber nur wenn es Prüffälle gibt.
  3. Höchstens ein Versand je Kalenderwoche (`translogica_report_state` in offer_settings, unter der Worker-Sperre).
  4. Ein fehlgeschlagener Versand wird bis zu dreimal minütlich wiederholt; danach gilt die Woche als abgeschlossen mit dem Status „fehlgeschlagen“.
- **Status auf der Seite:** Absender (versandbereit ja/nein), Zahl der Empfänger, letzter Lauf mit Status, Kalenderwoche und Meldung.
- **Prüfungen:**
  - `tests/translogica_sync_report_mariadb_test.php` ist grün. Geprüft sind:
    - Fälligkeit und frischer Testlauf;
    - Absender: Rechte, Entfernen, Rechteentzug;
    - Empfänger: nur aktive Sysadmins;
    - Inhalt: escaped, Button-Link, Grund;
    - kein Doppelversand, Wiederholungen und fehlgeschlagener Testlauf.
  - Die Regressionstests liefern dasselbe Ergebnis wie der Ausgangsstand.
  - Visuell geprüft auf Desktop 1440 px und Mobil 390 px, ebenso die Formularaktionen „Testlauf starten“ und „Absender speichern“.
  - **Nicht geprüft:** echter Graph-Versand. Lokal gibt es keine Microsoft-Verbindung.
- **Abnahme nach dem Upload:**
  1. Als Sysadmin den Absender speichern; „versandbereit“ muss erscheinen.
  2. Den ersten Montagsversand abwarten oder im Mail-Log prüfen.
