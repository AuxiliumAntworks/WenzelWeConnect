# NIS2-Prüfung WeConnect – technische Bestandsaufnahme

Stand: 10.10.2026 · Grundlage: Richtlinie (EU) 2022/2555, Art. 20, 21 und 23; Projektvorgabe „Globale NIS2-Vorgabe“ in `AGENTS.md`.

## Einordnung und Grenzen

- **Keine Konformitätsaussage.** Geprüft wurde der Quellcode im Projektordner und die Betriebsdokumentation unter `_manual/`. Server-, Plesk-, PHP-, Datenbank-, Microsoft-365-/Entra- und Cloudflare-Konfiguration wurden nicht eingesehen. Kein Penetrationstest, keine Abhängigkeitsprüfung gegen Schwachstellendatenbanken (nicht ohne externen Dienst möglich).
- **Rechtliche Betroffenheit offen.** Ob der Betreiber bzw. einzelne Mandanten unter das österreichische NISG 2026 fallen (Sektor, Größe, Einstufung), ist organisatorisch/rechtlich zu klären. Auch ohne direkte Betroffenheit können NIS2-pflichtige Kunden Anforderungen über die Lieferkette (Art. 21 Abs. 2 lit. d) weitergeben.
- Organisatorische Pflichten (Leitungsverantwortung und Schulung nach Art. 20, Risikomanagement, Meldewege nach Art. 23) lassen sich durch Code nicht erfüllen und sind unten nur als offene Punkte geführt.

## Ergebnis im Überblick

| Bereich (Art. 21 Abs. 2) | Bewertung | Kurzbegründung |
|---|---|---|
| a) Risikoanalyse, Sicherheitskonzepte | teilweise | Schutzprinzipien in `_manual/07`; kein dokumentiertes Risikoregister |
| b) Bewältigung von Sicherheitsvorfällen | teilweise | Vorfallabläufe dokumentiert; keine aktive Alarmierung, kein Meldeprozess nach Art. 23 |
| c) Betriebskontinuität, Backup | teilweise | tägliche Backups mit Prüfsummen und Aufbewahrungsstufen; unverschlüsselt, keine regelmäßige Wiederherstellungsprobe dokumentiert |
| d) Lieferkette | offen | externe Dienste dokumentiert (`_docs/externe-quellen.md`), keine Lieferantenbewertung |
| e) Sichere Entwicklung, Schwachstellen | teilweise | umfangreiche Regressionstests, isolierte Entwicklung; kein Abhängigkeits-Audit, kein SBOM |
| f) Wirksamkeitsbewertung | teilweise | Prüfnachweise je Arbeitspaket; keine periodische Sicherheitsprüfung |
| g) Cyberhygiene, Schulung | offen | organisatorisch |
| h) Kryptografie | gut, mit Lücken | AES-256-GCM, HSTS; einzelne Secrets unverschlüsselt, Backups unverschlüsselt |
| i) Zugriffskontrolle, Personal | gut | Rollen/Rechte, Live-Prüfung Sysadmin, Mandantentrennung im Aufbau |
| j) MFA | teilweise | WebAuthn-Geräteprüfung nur außerhalb vertrauenswürdiger Netze, Ausnahmen je Benutzer möglich |

## Vorhandene Maßnahmen (Nachweise im Code)

- **Authentifizierung:** `password_verify` mit Dummy-Hash gegen Benutzer-Enumeration (`public/admin/_direct_bootstrap.php`), netzbezogene Login-Sperre `App\Auth\PasswordLoginThrottle` (5 Versuche, bis 900 s), `TwoFactorSessionThrottle`, Session-ID-Neuvergabe (`App\Auth\Auth`), WebAuthn-Gerätebindung mit Widerruf.
- **Client-IP:** `TrustedNetworkService::resolveClientIp()` übernimmt `CF-Connecting-IP` nur bei Absender aus Cloudflare-Netzen.
- **CSRF:** zentral `verify_csrf()` im Frontcontroller (`public/index.php`) über `App\Security\Csrf`.
- **SQL:** Prepared Statements, `ATTR_EMULATE_PREPARES=false`; Stichprobe ohne Einbau von Request-Werten in SQL.
- **Kryptografie:** durchgängig `aes-256-gcm` für gespeicherte Secrets (TOTP, Mail-OAuth, SMS, KI, Ausschreibungsportale).
- **Webserver:** Webroot `public/`, Schutzregeln auch für Fehlkonfiguration des Projektroots, Sicherheitsheader inkl. HSTS, CSP-Grundrichtlinie, Sperre versteckter Dateien und alter Diagnoseskripte; SVG-Bereinigung und Sandbox-CSP.
- **Protokollierung:** Audit-Ereignisse für Login (Passwort, Microsoft, Gerät, Netzwerk-Bypass), Geräte, Rollen und Benutzer in `audit_logs`; Fehlerreferenzen statt Details auf Auth-Seiten.
- **Cron:** Schlüsselvergleich mit `hash_equals` (`SystemCronController`).
- **Backup:** `tools/backup-to-onedrive.sh` mit SHA-256-Liste, Aufbewahrung 14 d/56 d/370 d/10 J, Berichtsendpunkt; Wiederherstellungsablauf in `_manual/04`.
- **Abhängigkeiten:** schlanker Composer-Bestand (mPDF 8.3.1, FPDI 2.6.8, OTPHP 11.5.0, endroid/qr-code 6.1.3), PHP 8.5 vorgegeben.

## Befunde und Empfehlungen

### Hoch

**H1 – Datenbankpasswort im Stacktrace.** `App\Core\AuditedPDO::__construct()` kennzeichnet `$password` nicht mit `#[\SensitiveParameter]`. Schlägt der Verbindungsaufbau fehl, enthält der ungefangene Stacktrace das DB-Passwort im Klartext (Fehlerlog, bei aktivierter Fehleranzeige auch Browser). Lokal bei einem Verbindungsversuch am 10.10.2026 reproduziert.
*Empfehlung:* Attribut ergänzen (eine Zeile, keine Verhaltensänderung); auf dem Server `zend.exception_ignore_args=On` und `display_errors=Off` prüfen; Fehlerlogs nach vorhandenen Passwortvorkommen durchsuchen und bei Fund das Passwort rotieren. Weitere Funktionen mit Secret-Parametern bei Gelegenheit ebenso kennzeichnen.

**H2 – Unverschlüsselte Backups mit allen Secrets.** Das Dateiarchiv enthält `.env` (u. a. `APP_KEY`, DB-Zugang, OAuth-Secrets) und wird unverschlüsselt nach OneDrive übertragen. Ein Zugriff auf OneDrive genügt damit für Zugangsdaten und – über `APP_KEY` – für sämtliche verschlüsselten Felder. Zudem liegen Identität (Entra) und einzige Offsite-Kopie beim selben Anbieter/Mandanten; eine unveränderbare oder getrennte Kopie ist nicht dokumentiert.
*Empfehlung:* Archive vor Upload verschlüsseln (z. B. `rclone crypt` oder `age`), Schlüssel getrennt und offline verwahren; zusätzliche, vom Microsoft-Mandanten unabhängige oder unveränderbare Kopie; Wiederherstellungsprobe mit Datum und Ergebnis mindestens halbjährlich dokumentieren.

**H3 – MFA nicht durchgängig.** Der zweite Faktor (WebAuthn-Geräteprüfung) greift nur außerhalb hinterlegter vertrauenswürdiger Netze; im Firmennetz genügt das Passwort. Zusätzlich kann die Geräteprüfung je Benutzer abgeschaltet werden. Für Microsoft-Login hängt MFA von Entra-Richtlinien ab, die nicht geprüft wurden.
*Empfehlung:* Risikoentscheidung dokumentieren (Art. 21 Abs. 2 lit. j „gegebenenfalls“); mindestens für Sysadmin/Superadmin und Benutzerverwaltung MFA unabhängig vom Netz erwägen; Ausnahmen regelmäßig überprüfen (Anzahl ist in der Benutzerübersicht sichtbar); Entra Conditional Access mit MFA belegen. Umsetzung wäre eine Änderung des Anmeldeablaufs und bedarf einer ausdrücklichen Entscheidung.

### Mittel

**M1 – Cron-Schlüssel in der URL.** Webbasierte Cronaufrufe übergeben den Schlüssel als `?key=…`; er landet in Zugriffslogs von Webserver und ggf. Cloudflare. *Empfehlung:* Cronjobs per CLI (bereits unterstützt) oder mit Schlüssel im Header aufrufen; Logs auf alte Schlüssel prüfen und Schlüssel rotieren.

**M2 – Keine aktive Alarmierung.** Sicherheitsereignisse werden protokolliert, aber nicht ausgewertet oder gemeldet (z. B. Häufung fehlgeschlagener Logins, Netzwerk-Bypass, neue Geräte, Rollenänderungen an Sysadmins). `ServerErrorMonitor` versendet bewusst keine Mails. Ohne Erkennung ist die 24-h-Frühwarnung nach Art. 23 nicht einhaltbar. *Empfehlung:* täglicher Bericht bzw. Schwellwertalarm für definierte Ereignisse an eine zuständige Stelle.

**M3 – Schwachstellenmanagement der Abhängigkeiten.** Kein automatisiertes `composer audit`, kein SBOM; die eingebetteten Browserbibliotheken unter `public/vendor/` (Jodit, Editor.js, Leaflet, UIkit 3.25.16) haben keine Versionsliste. *Empfehlung:* Versionsliste/SBOM führen, `composer audit` regelmäßig (z. B. monatlich und vor Releases) ausführen, Sicherheitsmeldungen der Bibliotheken abonnieren.

**M4 – XSS-Schutz durch CSP nur beobachtend.** Skriptrichtlinie mit `'unsafe-inline'` ist Report-Only, ohne Report-Empfänger (bereits in `_manual/07` dokumentiert). *Empfehlung:* schrittweise Umstellung auf externe Skripte/Nonces in einem eigenen Arbeitspaket.

**M5 – Einzelne Secrets unverschlüsselt.** `auth_m365_client_secret` und Altbestände von Kalendertokens liegen nicht verschlüsselt in der Datenbank (bereits in `_manual/07` dokumentiert). *Empfehlung:* in das bestehende AES-256-GCM-Schema überführen.

**M6 – Produktionsbezug in lokaler Entwicklungsumgebung.** Die lokale `.env` enthält eine entfernte Datenbankadresse. *Empfehlung:* klären, ob der Produktions-DB-Port öffentlich erreichbar ist (sollte nur lokal/über Tunnel erreichbar sein) und ob Entwicklungsrechner produktive Zugangsdaten benötigen; Entwicklung grundsätzlich mit getrennten Zugangsdaten.

### Niedrig

**N1 – Aufbewahrung der Protokolle.** `audit_logs` hat keine Löschfrist, `change_logs` werden nach 30 Tagen gelöscht. *Empfehlung:* Aufbewahrungsfristen festlegen, die Forensik (Vorfälle werden oft spät entdeckt) und Datenschutz (Speicherbegrenzung) abwägen.

**N2 – Fest hinterlegte Cloudflare-Netze.** Veraltete Bereiche würden die Client-IP-Erkennung und damit Login-Sperre und Netzprüfung beeinträchtigen. *Empfehlung:* Pflegeprozess bzw. regelmäßiger Abgleich mit der offiziellen Liste.

**N3 – Manueller Deploy-Weg.** Bereitstellung per SFTP-Upload durch den Nutzer; Uploadlisten mit SHA-256 sind vorhanden. *Empfehlung:* Hashabgleich nach Upload als festen Schritt aufnehmen; Zugänge mit MFA/Schlüssel absichern.

## Organisatorische Punkte (außerhalb des Codes)

1. Betroffenheit nach NISG 2026 klären und ggf. Registrierung vornehmen.
2. Verantwortliche benennen; Leitungsorgane schulen (Art. 20).
3. Risikoregister mit Bewertung und Maßnahmenentscheidungen führen, u. a. zu H3.
4. Meldeprozess nach Art. 23 festlegen: Erkennung, Bewertung „erheblicher Vorfall“, Frühwarnung binnen 24 h, Meldung binnen 72 h, Abschlussbericht binnen eines Monats; Kontaktstelle und Vertretung.
5. Lieferkette bewerten: Hosting/Plesk, Microsoft 365/Entra, Cloudflare, Karten-/KI-/SMS- und sonstige externe Dienste gemäß `_docs/externe-quellen.md`.
6. Notfall- und Wiederanlaufplan mit Zielzeiten (RTO/RPO) und jährlicher Übung.

## Empfohlene Reihenfolge

1. H1 (geringer Aufwand, sofort umsetzbar), anschließend Logs prüfen.
2. H2 Backup-Verschlüsselung und unabhängige Kopie.
3. M1 Cron-Schlüssel, M2 Alarmierung, M3 Abhängigkeitsprüfung.
4. H3 nach dokumentierter Risikoentscheidung.
5. Organisatorische Punkte 1–4 parallel.

Keine Laufzeitänderung durch diese Prüfung.
