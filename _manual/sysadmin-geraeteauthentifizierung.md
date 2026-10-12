# Sysadmin-Geräteauthentifizierung – 10.10.2026

Nutzerauftrag: Sysadmins immer mit Geräteauthentifizierung; ausdrücklich in den Einstellungen ein- und ausschaltbar. Die globale Einstellung steht unter **Einstellungen → Wenzel Standort-IP-Adressen → Sysadmin-Geräteauthentifizierung** (`/system/settings/trusted-networks`). Nur aktive globale Sysadmins in ihrer eigenen Rollenansicht können speichern. Andere Benutzer mit dem bestehenden Netzwerkverwaltungsrecht sehen den Wert schreibgeschützt. Navigation und bestehende Standort-/Geräteverwaltung bleiben erhalten.

## Verhalten und Betrieb

- **Aktiviert (Standard):** Alle aktiven Sysadmins benötigen ihr eigenes, weiterhin gültiges registriertes Gerät, auch innerhalb vertrauenswürdiger Standortnetze. Benutzerspezifische Geräteausnahmen und Browser-Testzugänge ersetzen diese Prüfung nicht. Rollenansicht und Impersonation verwenden die Gerätepflicht des tatsächlich angemeldeten Ursprungsbenutzers.
- **Deaktiviert:** Die bisherigen Benutzerausnahmen, Standortregeln und zeitlich begrenzten Browser-Testzugänge gelten wieder. Dies deaktiviert nicht automatisch sämtliche Geräteprüfungen; außerhalb des Standorts ist weiterhin die individuelle Benutzereinstellung maßgeblich.
- Gespeichert wird `auth_sysadmin_device_required` im vorhandenen globalen `offer_settings`-Speicher. Nur der aktive Wert `0` schaltet aus. Fehlende, leere, ungültige oder nicht lesbare Einstellungen erzwingen die Pflicht für Sysadmins. Keine Mandanteneinstellung, kein Sitzungs-Cache, keine neue Migration oder Abhängigkeit.
- Login (Microsoft und bestehender Passwortadapter) und jeder geschützte Sitzungsaufruf prüfen dieselbe Regel. Rollenänderung, Kontosperre und Gerätewiderruf werden erneut geprüft. Bestehende Sitzungen ohne Gerätebeleg müssen bei aktivierter Pflicht beim nächsten geschützten Zugriff neu angemeldet werden. Es gibt keine pauschale Abmeldung anderer Benutzer.
- Einschalten kann auch die eigene bisher nur über Standort oder Browser-Testzugang erlaubte Sitzung betreffen. Vor Upload bzw. Aktivierung verfügbare registrierte Sysadmin-Geräte sicherstellen und offene Arbeiten speichern. Bei fehlendem Gerät bestehenden Registrierungslink über einen anderen legitim angemeldeten Sysadmin verwenden; keine automatische Gerätefreigabe oder erzeugte Hilfsberechtigung.
- Änderungen speichern Wert und Ereignis `settings.sysadmin_device_authentication.changed` mit tatsächlichem Akteur und Vorher-/Nachherwert atomar. Bei Protokollierungsfehler wird die Einstellung nicht geändert. Veraltete Formulare, ungültige Werte, CSRF, gesperrte Konten, Rollenentzug, Superadmins, normale Benutzer, Rollenansicht und Impersonation sind abgesichert.

## Bereitstellung zum Nutzerupload

Acht zusammengehörige Laufzeitdateien, in dieser Reihenfolge neue Abhängigkeiten zuerst:

1. `app/Services/SysadminDeviceAuthenticationPolicy.php`
2. `app/Http/Controller/SysadminDevicePolicyController.php`
3. `app/Views/system/sysadmin-device-policy.php`
4. `app/Services/LoginSessionService.php`
5. `app/Auth/Auth.php`
6. `app/Services/BrowserTestAccessService.php`
7. `app/Http/Controller/SystemAdministrationController.php`
8. `app/Views/system/trusted-networks.php`

Die Dateien liegen nach Abschluss der lokalen Prüfungen im normalen Projektordner. `sysadmin-geraeteauthentifizierung-upload.json` enthält die Hashes sowie die getrennten Dokumentations-/Prüfdateien. Keine SQL-Migration, kein manueller Cache-Hard-Reload und keine geänderten CSS-/JavaScript-Dateien. Dateien vollständig temporär übertragen und atomar ersetzen. Da der Standard aktiv ist, wirkt die Pflicht mit den neuen Prüfpfaden unmittelbar; sie wird nicht erst durch ein erstmaliges Speichern eingeschaltet.

Vorbereitender und abschließender ausschließlich lesender SFTP-Abgleich der fünf geänderten Bestandsdateien sowie `SysadminAccess`: Serverstand gegen lokalen Ausgangsstand abgeglichen. Isolierte Arbeitskopie, Ausgangssicherung und Serverlesekopien: `/private/tmp/weconnect-sysadmin-device-20261010`. Keine produktiven Daten, Einstellungen, Geräte oder Sitzungen zur Prüfung geändert, keine Nachrichten versendet. Upload führt der Nutzer aus.

Rückweg: Zuerst über die Einstellung bewusst auf die bisherigen Regeln zurückschalten. Bei technisch nötigem Dateirückbau das zusammengehörige vorab gesicherte Paket unter Erhalt zwischenzeitlicher Änderungen verwenden. Einstellungen, Geräte und Auditdaten erhalten; kein Datenbank-Restore. Ein Dateirückbau entfernt die zusätzliche Sysadmin-Pflicht und muss betrieblich bewertet werden.

## Prüfungen und Grenzen

- SQLite- und native MariaDB-Regression `tests/sysadmin_device_policy_test.php` (`--mariadb` für die socketgebundene synthetische Instanz): Standardwert, ungültiger/fehlender Speicher, globale Rollen nach Code/Name, Konto-/Rollenentzug, Ein-/Ausschalten, normale Benutzer und Superadmins, Standort-/Benutzerausnahmen, eigene/fremde/widerrufene Geräte, laufende Sitzungen, Impersonation, Browser-Testtoken, veraltete Formulare sowie atomarer Rücklauf bei Auditfehler.
- Echte lokale HTTP-Controllerprüfung `tests/sysadmin_device_policy_http_test.php`: Speichern und erneutes Laden beider Werte, CSRF, direkte unerlaubte POSTs, ungültige Eingaben, veraltete Formulare, Rollenansicht und Auditanzahl. Ausschließlich Loopback und separate synthetische Datenbank; Setup/Router unter `tests/support/sysadmin_device_preview*.php`.
- Bestehende Login-, Geräte-Sitzungs-, WebAuthn-Registrierungs-, Benutzerverwaltungs-, Geräteantrags-Login-, Mandantenlogin- und CSRF-Regressionen bestanden. Die zwei Tests der bisherigen Geräteausnahmen setzen die neue globale Zusatzpflicht ausdrücklich auf aus; deren aktivierter Zustand wird separat getestet. Die Geräteantrags-Loginfixture enthält nun die real vorhandenen Rollentabellen.
- Syntax aller 15 betroffenen PHP-Dateien und App-Klassenimportprüfung bestanden. Strenger Designcheck der neuen View bestanden. Die Bestandsseite meldet weiterhin ausschließlich ihren vorhandenen Inline-Stil am Kopierfeld des Browser-Testlinks; dieser unbeteiligte Stil wurde nicht geändert.
- Produktive Bestandsansicht lesend erfasst. Neue Fläche lokal bei 1440, 390 und 320 px visuell geprüft, einschließlich aktiviert/deaktiviert, schreibgeschützter Ansicht und vollständigem Bereich bis zum Speicherbutton. Gemeinsames `wc-form-grid`/`wc-field`, Desktop zwei gleich hohe Spalten, mobil eine Spalte. Desktop-Feldpositionen im Browser verglichen. Bestehender globaler Einstellungsrücksprung über `SettingsNavigation::backButton()` im gemeinsamen Kopf bleibt genau einmal vorhanden; keine zusätzliche `page_back_action()`-Duplizierung. Keine neuen Styles oder Designänderungen an anderen Bereichen.
- Prüfung der vollständigen produktiven Oberfläche und echter Microsoft-/WebAuthn-Anmeldung mit den neuen Dateien steht nach Nutzerupload noch aus. Die lokale Vorschau verwendet die echte View, das gemeinsame Header-Markup und die vorhandenen CSS-Dateien, aber synthetische Daten und keine vollständige produktive Shell. Keine produktive mobile Abnahme oder vollständige Testsuite behauptet. Unveränderte große Verbindungstabellen und das Standortformular sind nicht Gegenstand einer Neugestaltung.

## Sicherheits- und NIS2-Einordnung

Anforderung im betroffenen Umfang: Schutz privilegierter Anmeldungen, sichere Konfigurationsänderungen, Zugriffstrennung, aktuelle Rollen-/Geräteprüfung und nachvollziehbare Protokollierung. Maßnahmen und Wirksamkeitsnachweise sind oben aufgeführt. Vorhandene Kryptografie/WebAuthn, Secret-Schutz, Microsoft- und Mandantenprüfungen bleiben wirksam. Keine neue Laufzeitquelle, Bibliothek, Secret, Job oder Migration. Wiederherstellung und Verfügbarkeit werden durch den dokumentierten Gerätezugang und abgegrenzten Dateirückweg berücksichtigt.

Offizielle Grundlagen am 10.10.2026 gelesen: [NIS2, insbesondere Art. 20, 21 und 23](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de) und [österreichisches NISG 2026 einschließlich § 51](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065). § 51 enthält das gestaffelte Inkrafttreten und besondere Übergänge. Die konkrete rechtliche Einordnung des Betreibers nach Tätigkeiten, Größe und Zuständigkeit bleibt betrieblich offen; sie ist keine Voraussetzung für die ausdrücklich beauftragte technische Gerätepflicht. Keine NIS2-Konformitätsbehauptung. Abschaltungen sind durch die Sicherheitsverantwortlichen risikogerecht zu bewerten; Vorfallbewertung und erforderliche Meldungen bleiben organisatorische Aufgaben nach `_manual/07-sicherheit-und-notfall.md`.
