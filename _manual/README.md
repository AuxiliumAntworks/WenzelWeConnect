# Wenzel WeConnect – technisches Betriebshandbuch

Stand: 20.08.2026

Dieses Verzeichnis ist die erste Anlaufstelle für eine technische Übernahme ohne persönliche Übergabe. Es beschreibt den aktuellen Quellcode; produktive Zugangsdaten, Tenant-IDs, Postfachnamen und Kennwörter stehen bewusst nicht im Repository.

## Lesereihenfolge für einen neuen Admin

1. [Systemüberblick](01-systemueberblick.md)
2. [Webserver, Installation und Konfiguration](02-webserver-installation.md)
3. [Microsoft 365 / Office 365](03-microsoft-365.md)
4. [Betrieb, Cronjobs und Backups](04-betrieb-und-backup.md)
5. [Deployment, Migrationen und Tests](05-deployment-und-updates.md)
6. [Externe Integrationen und Datenimporte](06-integrationen.md)
7. [Sicherheit, Notfälle und Störungsbehebung](07-sicherheit-und-notfall.md)
8. [Umgebungsvariablen-Vorlage](env.example)
9. [Änderungsprotokoll dieses Handbuchs](CHANGELOG.md)
10. [Shipping.net-Unternehmensabgleich](21-shippingnet-unternehmen.md)
11. [Neuer Shipping.net-Umsatzimport – Format noch offen](22-shippingnet-umsaetze.md)
12. [Unternehmensadressen verwalten und löschen](24-unternehmensadressen.md)
13. [Öffentliche Signatur-Kontaktseite](25-signatur-kontaktseite.md)
14. [Mandantenfähigkeit – Bestandsaufnahme und Übergabe](28-mandantenfaehigkeit-bestandsaufnahme.md)
15. [Zentrales Mail-Log – Inhalte, Empfänger und Versandstatus](40-mail-log.md)
16. [Mailvorlagen je Mandant – Upload und Aktivierung](41-mandanten-mailvorlagen.md)

## Übernahme-Checkliste

- Einen persönlichen `sysadmin`-Zugang einrichten; keine Konten teilen.
- Lokales Kennwort, TOTP und gegebenenfalls WebAuthn testen.
- Verantwortliche und Wiederherstellungsmöglichkeit für DNS, TLS, Hosting/Plesk, Datenbank, Git-Remote, Microsoft Entra, Exchange Online und OneDrive festhalten.
- Im Adminbereich `/admin/system/compatibility`, `/admin/system`, `/admin/system/cron-jobs` und `/admin/settings/backups` prüfen.
- Sicherstellen, dass `.env`, `.backup.env`, `rclone.conf` und Microsoft-Secrets nicht im Git-Repository liegen.
- `APP_KEY`, optional `TOTP_ENCRYPTION_KEY` und `CUSTOMER_DOCUMENT_PDF_PASSWORD_KEY` sicher hinterlegen. `APP_KEY` nicht leichtfertig ändern: daran hängen verschlüsselte Microsoft-Tokens und weitere Anwendungsgeheimnisse.
- `php tools/migrate.php status --check` ausführen.
- Eine Testmail über `/admin/settings/mail` senden.
- Microsoft-Login, ein persönliches Mailkonto, Kalenderabgleich und gegebenenfalls Shared-Mailbox-Zugriff testen.
- Einen Backup-Lauf und eine isolierte Wiederherstellung prüfen. Ein grüner Upload allein ist kein Restore-Test.
- Cronstatus und letzte Importläufe kontrollieren.
- Freien Speicher, PHP-/Webserver-Fehlerprotokolle und Datenbankwachstum kontrollieren. Besonders `change_logs`, `audit_logs`, PDF-Archive und Uploadverzeichnisse können groß werden.

## Wo Konfiguration liegt

| Bereich | Ablage |
| --- | --- |
| Datenbank, Basis-URL, Schlüssel | `.env` |
| Fach- und UI-Einstellungen | Tabelle `offer_settings` und weitere Einstelltabellen |
| Rollen und Rechte | `roles`, `permissions`, `role_permissions`, `user_roles` |
| Persönliche Microsoft-Verbindungen | `user_m365_connections`, `user_m365_mailboxes`, Kalender-Kompatibilitätstabellen |
| Dateien, Briefpapier, Uploads | `storage/` |
| Importeingang | standardmäßig `import/import_sn/` und `import/import_adressen/` |
| Backup | `.backup.env`, geschützte `rclone.conf`, `tools/backup-to-onedrive.sh` |
| Datenbankschema | `_database/migrations/` und `schema_migrations` |

- [23 – Globale 500-Fehlerberichte](23-globale-fehlerberichte.md)

## Pflegepflicht

Dieses Handbuch gehört zum System. Eine Änderung muss im selben Arbeitspaket dokumentiert werden, wenn sie mindestens einen der folgenden Punkte betrifft:

- Serverpakete, PHP-Erweiterungen, Webserver, Dateirechte oder Verzeichnisstruktur
- `.env`-Schlüssel, Secrets, Verschlüsselung oder Authentifizierung
- Microsoft Entra, Graph, Exchange, Shared Mailboxes, Kalender oder OneDrive
- Cronjobs, Webhooks, Backups, Wiederherstellung oder Monitoring
- Deployment, Migrationen, Datenimporte oder externe Dienste
- neue Adminbereiche, Rollen, kritische Betriebsabläufe oder Notfallmaßnahmen

Dabei sind die betroffenen Kapitel und [CHANGELOG.md](CHANGELOG.md) zu aktualisieren. Keine echten Secrets, Tokens, personenbezogenen Zugangsdaten oder produktiven Kennwörter dokumentieren.

- [Transportverwaltung und Trailerauslastung](18-transportverwaltung-trailerauslastung.md)

- [26 – Angebote nach Typ und Erfolgsbilanz](26-angebote-nach-typ.md)

- [Ausschreibungskategorien und Excel-Auswertung](27-ausschreibungskategorien.md)
- [Interne Transportanfragen und Bearbeiterzuordnung](30-interne-transportanfragen.md)
- [Globale Firmenauswahl](31-globale-firmenauswahl.md)

- [29 – Lokaler WeConnect-Testserver](29-lokaler-testserver.md): MariaDB-Socket, isolierte Webkopie, Aufbau/Refresh, synthetische Daten und Prüfgrenzen.

- [33 – Persönlicher Schreibtisch, Schnellsuche und Heute dran](33-persoenlicher-schreibtisch.md)

### Einstellungen öffnen

Das Zahnrad rechts in der Navbar öffnet das gruppierte Einstellungsmenü samt Einstellungsübersicht. Es bleibt auch mobil sichtbar; zusätzlich enthält das mobile Menü einen eigenen Einstellungsbereich. Im Usermenü befindet sich der Einstellungslink nicht mehr. Sichtbarkeit folgt weiterhin dem Administrationsrecht `offers.templates` (auch bei Rollenansicht); die einzelnen Zielseiten behalten ihre Zugriffsregeln.

- [34 – Anwendungsadressen unter /system](34-system-adressen.md)

- [Mandantenverwaltung im Produktivbetrieb](35-mandantenverwaltung-produktiv.md)
- [Lead-Auswertung nach Zeitraum, Art und Mitarbeiter](36-lead-auswertung.md)

- [Globale Fußzeilen für Mailvorlagen](globale-mailfusszeilen.md) – gemeinsamer Editor.js-Katalog, Vorlagenauswahl, Mandantenvariablen und Migration 375.
