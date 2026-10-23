# Lokaler/Online-Dateiabgleich vom 22.10.2026

Stand: vollständig lesender Dateivergleich des konfigurierten Projektverzeichnisses; zwei belegte leere Bibliotheksdateien lokal aus dem aktuellen Serverstand wiederhergestellt. Keine Online-Schreibzugriffe, Löschungen, Migrationen oder Aktivierungen. Keine vollständige Gleichheit aller Dateien behauptet.

## Ergebnis

| Umfang | Ergebnis |
|---|---:|
| Lokale reguläre Dateien vor Berichtserstellung | 14.966 |
| Online reguläre Dateien | 14.184 |
| Beidseitig vorhanden und vollständig mit SHA-256 verglichen | 9.110 |
| Vor Wiederherstellung bytegleich / unterschiedlich | 9.091 / 19 |
| Nach lokaler Wiederherstellung bytegleich / unterschiedlich | 9.093 / 17 |
| Nur lokal | 5.856 |
| Nur online | 5.074 |
| Lese-/Inventurfehler, instabile Einzeldatei-Hashlesungen | 0 |

Alle versteckten Dateien und alle Unterverzeichnisse eingeschlossen; keine Auslassungen nach SFTP- oder Git-Ignore. Verzeichnisse zusätzlich inventarisiert; keine Symlinks oder Spezialdateien gefunden. Die gemeinsamen Dateien wurden in Blöcken von höchstens 1 MiB gelesen, serverseitig mit reduzierter Prozesspriorität. Nur Prüfsummen/Metadaten übertragen; ausgewählte Unterschiede separat in die lokale Prüfkopie gelesen. Einseitige Dateien wurden inventarisiert, mangels Gegenstück nicht inhaltlich verglichen.

`.env` ist bytegleich. Sämtliche beidseitig vorhandenen Anwendungsdateien unter `app/` und alle gemeinsamen PHP-/CSS-/JavaScript-Dateien unter `public/` sind bytegleich. `composer.json`, `composer.lock` und die gemeinsamen Composer-Autoloaddateien sind ebenfalls bytegleich. Das belegt Dateiinhalte, keine produktive Fachabnahme.

## Zwei lokale Wiederherstellungen

- `vendor/psr/clock/src/ClockInterface.php`: lokal 0 Bytes, online 206 Bytes. Der lokale Composer-Autoloader konnte das Interface nicht laden; `OTPHP\TOTP::create()` scheiterte reproduzierbar mit `Interface "Psr\Clock\ClockInterface" not found`. Kette: Composer-PSR-4-Auflösung → `TOTP::create()`/Konstruktor → `InternalClock implements ClockInterface`. Aktuelle Serverfassung isoliert geprüft und danach unverändert lokal übernommen. Keine Änderung an Anmelderegeln, MFA-Bedingungen, Berechtigungen oder Geschäftslogik. Herkunft der leeren lokalen Datei ungeklärt; auch der lokale Git-HEAD enthält sie leer. Kein Nachweis eines entsprechenden Produktivfehlers.
- `vendor/paragonie/random_compat/psalm.xml`: lokal 0 Bytes, online 596 Bytes. XML-Prüfkonfiguration unverändert aus dem Serverstand wiederhergestellt; XML erfolgreich geparst. Diese Datei ist keine fachliche Laufzeitänderung. Auch hier ist Git-HEAD leer.

Beide Online-Quellen unmittelbar vor der Übernahme erneut gehasht; lokale leere Ausgangsdateien gesichert und vor dem Schreiben auf zwischenzeitliche Änderungen geprüft. Nach Übernahme bytegleich mit den erneut geprüften Online-Quellen. Sicherungen: `/private/tmp/weconnect-file-audit-20261022/before-restoration/`.

Prüfung zuerst isoliert mit vorgeschaltetem Interface aus der Prüfkopie, danach gegen den endgültigen lokalen Composer-Autoloader: sechs öffentliche RFC-6238-SHA-1-Testvektoren, Annahme richtiger und Ablehnung falscher Codes, Standarduhr/Interfacevertrag und XML-Laden bestanden. PHP-Syntaxprüfung bestanden. Ausschließlich synthetischer öffentlicher Testschlüssel, keine `.env`-Ausführung, Datenbank, operativen Konten oder Anmeldung berührt. Nachweisprogramm: `nachweise/dateiabgleich-20261022/verify_clock.php`; lokale Ausführung mit Argument `final`. Kein neuer produktiver Testendpunkt.

## Verbleibende 17 Inhaltsunterschiede

| Kategorie | Anzahl | Behandlung |
|---|---:|---|
| `.DS_Store` | 8 | Dateisystem-Metadaten beibehalten |
| `.vscode/sftp.json` | 1 | Lokale Zugangskonfiguration beibehalten; abweichende Schlüssel `username`, `password`, `ignore`, `port`, `remotePath`, `protocol`; keine Werte ausgegeben |
| Tests / lokale Test-SQL | 4 | Unterschiedliche Prüfstände dokumentiert; keine Fassung ohne Fachprüfung überschrieben |
| Generierter mPDF-Schriftcache | 4 | Umgebungseigene Cachedateien beibehalten |

Die vier Prüfstandunterschiede:

- `tests/contact_settings_tabs_browser_test.js`: unterschiedliche erwartete Feldgruppierung.
- `tests/offer_sales_sent_notification_delivery_test.php`: online zusätzlicher Parameter und Prüfung des Mailhintergrunds im Test-Doppel.
- `tests/tenant_lookup_reporting_mariadb_test.php`: online zusätzliches Laden von `support/tenant_administration_global_roles.php`.
- `tools/local-test/tenant-operation-settings.sql`: online explizites `utf8mb4`/`utf8mb4_general_ci` an sechs Tabellen.

Die Diffs sind abgelegt. Welche Fassung fachlich maßgeblich ist, wurde mit diesem Dateivergleich nicht entschieden; dafür wären die jeweiligen Testabläufe zu prüfen. Keine Testdateien oder SQL-Einstellungen automatisch ersetzt.

## Nur auf einer Seite vorhandene Dateien

Von 5.856 lokalen Einzeldateien gehören 5.337 zur lokalen Git-Historie. Weitere größere Gruppen: 187 Datenbankskripte/-dateien (davon 185 Migrationen), 262 Dateien unter `_readme/`, Metadaten und generierte Schriftcaches. Ein nicht online vorhandenes Migrationsskript beweist keine fehlende Datenbankmigration. `public/signatur/.htaccess` existiert nur lokal; serverseitig liegen in diesem Bereich auch Umgebungskonfigurationen. Kein pauschaler Upload oder Konfigurationsaustausch vorgenommen.

Von 5.074 nur online vorhandenen Dateien liegen 4.903 in `storage/`. Darüber hinaus u. a. 50 unter `import/`, 55 unter `addon/`, 19 unter `app/` und 22 unter `public/`. Das sind zusätzliche Bestände, keine automatisch festgestellten Fehler. Hervorzuheben:

- Add-in-Dateien unter `addon/` und `public/addon/`.
- `admin/.htaccess`, zusätzliche Server-/Zertifikatskonfigurationen.
- `app/Views/offers/price-request-edit-footer.php` und `public/assets/admin/mobile-entity-lists.js`; die zusätzliche View bzw. das zusätzliche JS wurden gelesen, aus dem lokalen Referenzsuchlauf ergab sich kein Aufruf dieser exakten Dateinamen. Keine abschließende Aussage über ihre produktive Nutzung.
- Mehrere `*.sidebar-e1fd8be13e15.*`-Dateien, Sicherungsdateien, Diagnose-/Backupwerkzeuge und Bereitstellungsarchive.
- Drei zusätzliche `schema.sql` unter `_database/staged/` sowie eine Metadatendatei.

Keiner dieser Bestände wurde gelöscht oder in aktive lokale Pfade übernommen. Die Ursache und beabsichtigte Verwendung sämtlicher einseitiger Dateien ist durch Inventur allein nicht geklärt. Ein Spiegelupload mit Löschfunktion würde diese Online-Bestände gefährden und ist kein Ergebnis dieses Auftrags.

## Während des Vergleichs beobachtete Änderungen

Zwischen erster Online-Inventur und Kontrollinventur änderten sich Metadaten von 142 Dateien: 105 Größen und Zeitstempel, 37 nur Zeitstempel. Darunter waren 96 zunächst mit 0 Bytes inventarisierte Dateien später nicht leer, 71 davon unter `app/` oder `public/`. Verursachender Prozess und Entstehungsweg wurden nicht ermittelt. Diese Beobachtung wird daher nicht als Beweis für einen konkreten Uploadfehler oder Produktivvorfall ausgegeben.

Die vollständigen Hashlesungen fanden nach den beobachteten Änderungen statt: Alle 9.110 Dateien waren während ihrer jeweiligen Hashlesung stabil, und ihre Größe sowie ihr Änderungszeitstempel stimmen mit der Kontrollinventur vom 22.10.2026 um 13:59 Europe/Vienna überein. Lokal änderte sich zwischen beiden Inventuren nichts. Der Vergleich ist dennoch kein atomarer Gesamtsnapshot und garantiert keine Unverändertheit nach dem Prüfzeitpunkt.

## Nachweise, Übergabe und Grenzen

- Maschinenlesbare Zusammenfassung: `nachweise/dateiabgleich-20261022/ergebnis.json`.
- Abweichungs-/Einzeldateiliste für Projekt-, Konfigurations- und Nachweisdateien: `nachweise/dateiabgleich-20261022/abweichungen.tsv`. Keine Konfigurationswerte; Hashes sensibler Konfigurationen unterdrückt.
- Vollständige Inventuren, Hashmanifeste und vollständige Pfadliste einschließlich Git-/Laufzeit-/Importdateien bleiben in der isolierten lokalen Prüfablage `/private/tmp/weconnect-file-audit-20261022/`; vollständige Liste `dateiabgleich-vollstaendig.tsv`. Private Laufzeitdateinamen wurden nicht in den uploadfähigen Bericht übernommen.
- Die zwei wiederhergestellten Bibliotheksdateien liegen an ihren vorgesehenen lokalen Pfaden. Online sind genau diese Inhalte bereits vorhanden; dafür ist kein Upload nötig. Keine Migration oder Aktivierung erforderlich.
- Neue Berichtdateien und der Changelog-Eintrag entstanden nach der Inventur und zählen nicht zu deren Zahlen. Sie sind lokale Dokumentation, keine erforderlichen Produktivdateien.
- Kein Datenbank-/Schemaabgleich, keine Job-/OPcache-Prüfung und keine produktive Funktions-, Login- oder Oberflächenabnahme. Design und Bedienung wurden nicht bearbeitet. Dateigleichheit verhindert nicht jede Fehlerart.
- Sicherheits-/Betriebsumfang: authentifizierter lesender SSH-Zugriff mit strikter Hostschlüsselprüfung; keine Zugangsdaten ausgegeben, keine Online-Schreib-/Versandaktionen. Bibliotheksintegrität lokal wiederhergestellt und mit synthetischen Tests belegt. Bestehende betriebliche Zuständigkeiten und Notfallprozesse unverändert; keine neue rechtliche Betroffenheits- oder NIS2-Konformitätsfeststellung.
