# Passwortanmeldung bei aktivem Microsoft-365-Login sperren (23.11.2026)

**Status:** bereitgestellt im Projektordner, lokal geprüft. Nicht hochgeladen, nicht produktiv geprüft.
**Umfang:** systemweit (Einstellung `auth_m365_enabled`, alle Mandanten/Domains). **Entscheidung:** sperren, Notzugang nur aktive globale Sysadmins (Nutzer, 23.11.2026).

## Befund (live geprüft 23.11.2026)
`auth_m365_enabled=1`, trotzdem nahm `/system/login` bzw. `/system/login/password` Passwortanmeldungen für alle aktiven Konten an (alle 34 aktiven Benutzer haben ein Passwort). Die Einstellung blendete nur das Formular aus.

## Änderung
- Neu `app/Auth/PasswordLoginPolicy`: bei aktivem M365-Login nur aktive globale Sysadmins (live `SysadminAccess`, mit Zeilensperre).
- `public/admin/_direct_bootstrap.php`: Aufruf nach erfolgreicher Passwortprüfung innerhalb der bestehenden Login-Transaktion; abgewiesene Anmeldung → allgemeine Fehlermeldung, Audit `login.password_blocked_m365`, kein Fehlversuchszähler. Keine Fachlogik im Bootstrap, keine Änderung an Seiten, Texten oder Formularen.
- Betriebshandbuch `07-sicherheit-und-notfall.md`, Abschnitt „Passwortanmeldung bei aktivem Microsoft-365-Login“.

## Prüfungen (lokal)
- `tests/password_login_m365_policy_mariadb_test.php` (neu): Struktur (Regel zwischen Passwortprüfung und Rückgabe), M365 nicht eingerichtet/aus/an/inaktiv, Sysadmin, Superadmin, normaler Benutzer, gesperrter Sysadmin, Rollenentzug.
- `password_login_race_test.php`, `password_login_throttle_test.php`: grün. Regressionsvergleich über 17 Login-/Router-Tests: identisch (7 im Ausgangsstand rote Tests unverändert). `composer check` grün.
- Nicht durchgeführt: Ende-zu-Ende-Anmeldung über HTTP am lokalen Testserver.

## Offen / Hinweise
- Aus den Protokollen ist nicht sicher erkennbar, ob Nicht-Sysadmins derzeit per Passwort statt Microsoft anmelden; sie müssten künftig Microsoft verwenden.
- Notzugang: Stand 23.11.2026 genau 1 aktiver Sysadmin mit Passwort; Geräteregistrierung nicht geprüft.

## Upload
`app/Auth/PasswordLoginPolicy.php` zuerst, danach `public/admin/_direct_bootstrap.php`, dazu `_manual/07-sicherheit-und-notfall.md`. Sicherung: `../WeConnect-Sicherungen/20261123-passwort-login-m365-sperre/`.
