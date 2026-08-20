# Microsoft 365 / Office 365

## Überblick: drei getrennte Integrationen

„Office 365“ ist nicht eine einzige Verbindung. WeConnect verwendet drei getrennte technische Pfade:

| Pfad | Zweck | Konfiguration/Token |
| --- | --- | --- |
| Microsoft Login und persönliche Graph-Verbindungen | Login, Profil, Kalender, Kontakte, Mailimport und benutzerbezogener Versand | zentrale Entra-App unter `/admin/system/oauth-login`; persönliche Tokens in M365-Tabellen |
| Systemmail über Graph | automatische Systemmails und zentraler technischer Absender | separate Einstellungen unter `/admin/settings/mail` |
| OneDrive-Backup | Datei-/Datenbankbackups | `rclone` und geschützte `rclone.conf`, unabhängig von Graph-Code der Anwendung |

Die Verbindungen dürfen bei Fehlersuche nicht verwechselt werden. Ein funktionierender Microsoft-Login sagt nichts über Systemmail oder OneDrive aus.

## A. Microsoft Login und persönliche Verbindungen

### Entra-App

Unter Microsoft Entra ID eine App-Registrierung als Web-Anwendung verwenden. In WeConnect werden Client ID, Client Secret **Value**, Tenant ID und erlaubte Maildomains unter:

```text
/admin/system/oauth-login
```

gespeichert. Zwei Web Redirect URIs sind erforderlich:

```text
https://<weconnect-domain>/admin/login/microsoft/callback
https://<weconnect-domain>/admin/leads/microsoft/callback
```

Keinen Slash anhängen. `APP_URL` und die in den Einstellungen gespeicherte `app_url` müssen zur öffentlich erreichbaren HTTPS-Domain passen.

### Login

Login-Scopes:

```text
openid email profile User.Read
```

Microsoft-Login legt keinen Benutzer automatisch an. Die Microsoft-Adresse muss einem aktiven bestehenden WeConnect-Benutzer entsprechen; optional werden erlaubte Domains eingeschränkt. Einen lokalen Notfalllogin beibehalten.

### Persönlicher Kalender

Jeder Benutzer verbindet sein eigenes Microsoft-Konto. WeConnect verwaltet die Kalender „Wenzel WeConnect“ für Termine und „Wenzel WeLead“ für andere aktivierte Leadarten.

Das Standardprofil enthält derzeit:

```text
openid profile email offline_access User.Read Mail.Read Calendars.ReadWrite MailboxSettings.ReadWrite
```

Der UI-Hinweis nennt teilweise eine reduzierte Kalenderliste; maßgeblich ist der tatsächlich in `wenzel_lead_m365_scope_standard()` erzeugte Scope. Änderungen an Scopes müssen in Entra, Anwendung und diesem Handbuch gemeinsam nachvollzogen werden.

Der Cronjob `lead-calendar-sync` erneuert Subscriptions, führt Delta-/Vollabgleiche aus und dient als Sicherheitsnetz für Webhooks. Öffentlicher Webhook:

```text
https://<weconnect-domain>/webhooks/microsoft/lead-calendar
```

### Persönliche Mailkonten

Unter `Leads → Microsoft-Mailkonten` kann ein Benutzer mehrere Konten verbinden. Das Profil für ein zusätzliches persönliches Mailkonto fordert gezielt:

```text
openid profile email offline_access User.Read Mail.Read Mail.Send
```

Mailkonto, lesbares Postfach, Ordner und Versandabsender sind getrennte Auswahlen. Ein Konto kann lesen, senden oder beides, abhängig von den tatsächlich gewährten Scopes.

### Shared Mailboxes

Microsoft Graph liefert keine vollständige Liste aller delegierten Postfächer. Shared Mailboxes werden deshalb manuell unter `Leads → Microsoft-Mailkonten` eingetragen.

Nur die ausdrückliche Freigabe der Shared-Mailbox-Funktionen fordert zusätzlich:

```text
Mail.Read.Shared Mail.Send.Shared
```

Zusätzlich zu Graph-Consent benötigt das verbundene Benutzerkonto in Exchange Online:

- `Full Access` für Lesezugriff
- `Send As` oder `Send on behalf` für Versand

WeConnect prüft Lesezugriff beim Einrichten. Die Sendeberechtigung wird letztlich von Exchange beim echten Versand bestätigt. Änderungen in Exchange können Replikationszeit benötigen. Shared Mailbox und persönliches Konto müssen zum ausgewählten Tenant passen.

### Kontakt-/Adressbuch-Synchronisierung

Für den bewussten Kontaktabgleich wird `Contacts.ReadWrite` ergänzt. Die Queue läuft über `customer-contact-address-book-sync` minütlich. Nicht pauschal allen Benutzern zusätzliche Scopes erteilen.

### Tokenverwaltung

Das neue Mehrkontenmodell speichert Access-/Refresh-Tokens AES-256-GCM-verschlüsselt in `user_m365_connections`. Der Schlüssel wird aus dauerhaftem Anwendungsschlüsselmaterial abgeleitet. Refresh-Anfragen senden absichtlich keinen neuen Scope und können Rechte dadurch nicht still erweitern.

Die ältere Kompatibilitätstabelle `user_m365_calendar_connections` besitzt historische Tokenfelder. Altbestände können dort unverschlüsselt liegen. Datenbank- und Backupzugriff daher streng beschränken; mittelfristig sollten alle aktiven Verbindungen im verschlüsselten Mehrkontenmodell liegen.

## B. Systemmail über Microsoft Graph

Unter `/admin/settings/mail` wird als Versandart `Microsoft Graph OAuth / Systemmail-Adresse` gewählt. Diese Verbindung ist unabhängig von persönlichen Benutzerpostfächern.

Redirect URI:

```text
https://<weconnect-domain>/admin/settings/mail/oauth/callback
```

Der Code fordert derzeit:

```text
openid email offline_access User.Read Mail.Send Mail.Send.Shared
```

Die verbundene Microsoft-Adresse muss zur technischen Absenderadresse passen. Ein frei abweichender From-Header führt bei Microsoft typischerweise zu `SendAsDenied`.

Client Secret, Tenant-Hinweis und Konto werden unter `/admin/settings/mail` gepflegt. Das Systemmail-Client-Secret wird in der aktuellen Implementierung AES-256-GCM-verschlüsselt gespeichert; das Werkzeug `tools/migrate-offer-mail-m365-secret.php` migriert einen historischen Klartextwert. Vor Nutzung auf Altinstallationen den Migrationsstatus prüfen.

Alternativen zum Graph-Systemmail:

- SMTP, typischerweise `smtp.office365.com:587` mit STARTTLS und tenant-/postfachseitig erlaubtem SMTP AUTH
- PHP `mail()`, nur wenn der Host einen zuverlässig konfigurierten Mail Transfer Agent besitzt

Graph ist für Microsoft 365 im Regelfall vorzuziehen. Testmail und Protokoll befinden sich auf derselben Einstellungsseite.

## C. OneDrive-Backup

Das Backup nutzt nicht Microsoft Graph aus PHP, sondern `rclone`. Die Anmeldung und Tokens liegen in einer separaten `rclone.conf`, idealerweise außerhalb von `httpdocs`, Modus 600 und unter demselben Betriebssystembenutzer wie der Backup-Cronjob.

Die OneDrive-Verbindung wird mit `rclone config` beziehungsweise bei einem Server ohne Browser mit `rclone authorize "onedrive"` auf einem Browser-Rechner eingerichtet. Details stehen in `04-betrieb-und-backup.md`.

## Entra-/Exchange-Übergabedaten außerhalb des Repositories

Im Passwortmanager oder Betriebsregister müssen mindestens dokumentiert sein:

- Tenant-Name und Tenant-ID
- App-Registrierungsname(n), Application/Client IDs und Eigentümer
- Ablaufdatum der Client Secrets und Rotationsverantwortlicher
- exakte Redirect URIs
- delegierte API-Berechtigungen und Admin-Consent-Status
- Systemmail-Adresse
- Shared Mailboxes und zugeordnete `Full Access`-/`Send As`-/`Send on behalf`-Rechte
- OneDrive-Konto/Remote und dessen Wiederherstellungsverantwortlicher

Keine Secret Values in dieses Handbuch schreiben.

## Typische Fehler

| Symptom | Prüfung |
| --- | --- |
| `redirect_uri_mismatch` | URI in Entra exakt mit WeConnect vergleichen; HTTPS, Host, Pfad und fehlenden Endslash prüfen |
| `invalid_client` | Client ID, Secret **Value**, Ablaufdatum und Tenant prüfen |
| `consent_required` / fehlender Scope | Verbindung über den passenden Modus erneuern; gegebenenfalls Admin Consent |
| falsches Konto beim Erneuern | exakt dasselbe Microsoft-Konto auswählen; WeConnect verhindert Überschreiben durch anderes Konto |
| Shared Mailbox gefunden, Store nicht lesbar | Exchange `Full Access`, replizierte Rechte, Mailboxbereitstellung und verbundenes Konto prüfen |
| `SendAsDenied` | technische From-Adresse, verbundenes Konto und Exchange-Sendeberechtigung prüfen |
| Token nach Serverwechsel ungültig | vollständige Datenbank plus unveränderten `APP_KEY` wiederherstellen; sonst Konten neu verbinden |
| Kalender läuft nur manuell | Cron `lead-calendar-sync`, System-Cron-Schlüssel, Webhook-Erreichbarkeit und letzte Fehler prüfen |
| Systemmail geht, Benutzerpostfach nicht | getrennte Verbindung; unter `Leads → Microsoft-Mailkonten` prüfen |
| OneDrive-Backup fehlschlägt | `rclone.conf`, Remote, Hostbenutzer, CA-Zertifikate und `.backup.env` prüfen |
