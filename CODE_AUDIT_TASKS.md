# Taskliste aus dem Code-Audit

Abgeleitet aus `CODE_AUDIT.md` (Stand 2026-07-18). Jede Aufgabe referenziert das zugehörige Finding.
Reihenfolge innerhalb jeder Priorität ist ebenfalls als Umsetzungsempfehlung zu lesen.

## Sofortmaßnahmen

- [ ] **TASK-001: Produktives FTP-Passwort rotieren und aus Git entfernen**
  - **Priorität:** Kritisch
  - **Quelle:** FINDING-002
  - **Bereich:** Sicherheit
  - **Betroffene Dateien:** `.vscode/sftp.json`
  - **Ziel:** Kein gültiges Produktiv-Credential mehr im Repository oder in dessen Historie; Deployment ohne Klartext-Secret im Arbeitsverzeichnis.
  - **Umsetzung:**
    1. FTP-Passwort beim Hoster sofort rotieren (unabhängig vom Code-Fix).
    2. `.vscode/sftp.json` aus dem Arbeitsverzeichnis löschen (`git rm --cached .vscode/sftp.json`, dann lokal löschen oder durch Platzhalter ersetzen).
    3. Historie bereinigen (`git filter-repo --path .vscode/sftp.json --invert-paths`), nach Absprache mit allen Beteiligten (schreibt Historie um, erfordert Re-Klon).
    4. `.vscode/sftp.json.example` mit Platzhalterwerten anlegen; sicherstellen, dass `.gitignore` künftige Neuanlagen verhindert (bereits vorhanden, prüfen).
  - **Akzeptanzkriterien:**
    - `git log --all -- .vscode/sftp.json` liefert nach Bereinigung keine Treffer mit echtem Passwort mehr.
    - Altes FTP-Passwort ist beim Hoster ungültig.
    - Deployment funktioniert mit neuem, nicht versioniertem Credential.
  - **Testanforderungen:** Manueller Deploy-Testlauf nach Rotation.
  - **Abhängigkeiten:** Keine; blockiert nichts, ist von nichts abhängig.
  - **Geschätzter Aufwand:** S
  - **Risiko der Änderung:** Mittel (Historienbereinigung erfordert Team-Koordination und Re-Klon aller lokalen Kopien).

- [ ] **TASK-002: Root-`.htaccess` gegen Zugriff auf `.env` und Projektverzeichnisse absichern**
  - **Priorität:** Kritisch
  - **Quelle:** FINDING-003
  - **Bereich:** Sicherheit / Betrieb
  - **Betroffene Dateien:** `.htaccess` (Projektroot)
  - **Ziel:** Direkter HTTP-Zugriff auf `.env`, `.git`, `_database`, `_docs`, `_readme`, `app`, `tools`, `storage`, `vendor`, `import` liefert 403/404, unabhängig von der Document-Root-Konfiguration.
  - **Umsetzung:**
    1. [x] Deny-Regel analog zu `public/.htaccess` in die Root-`.htaccess` ergänzen (siehe Beispielcode in FINDING-003).
    2. [ ] Unabhängig davon serverseitig verifizieren, dass der produktive vHost-Document-Root tatsächlich auf `public/` zeigt.
    3. [x] Prüf-URLs aus `_docs/security-risiken.md` Punkt 14 nach Umsetzung testen.
  - **Akzeptanzkriterien:**
    - `GET /.env`, `GET /_database/migrations/001_core.sql`, `GET /app/bootstrap.php` liefern 403 oder 404.
    - Normale Anwendungsroute (`/admin`) funktioniert unverändert.
  - **Testanforderungen:** Manueller HTTP-Test der genannten Prüf-URLs gegen Staging/Produktion.
  - **Testnachweis Produktion (18.07.2026):** `/.env` → 404, `/_database/migrations/001_core.sql` → 404, `/app/bootstrap.php` → 404; `/admin` leitet erwartungsgemäß auf `/admin/login/` weiter und liefert final 200. Zusätzlich geprüft: `/_docs/changelogs.md` → 404.
  - **Offen:** Den produktiven Document-Root administrativ in Plesk bzw. anhand der Apache-vHost-Konfiguration als `/httpdocs/public` bestätigen.
  - **Abhängigkeiten:** Keine.
  - **Geschätzter Aufwand:** XS
  - **Risiko der Änderung:** Niedrig (rein additive Regel).

- [ ] **TASK-003: `editorjs_html()`-Sanitizer gegen attributbasiertes Stored-XSS härten**
  - **Priorität:** Kritisch
  - **Quelle:** FINDING-001
  - **Bereich:** Sicherheit
  - **Betroffene Dateien:** `app/Helpers/helpers.php` (Funktion `editorjs_html()`, Zeile 243–348)
  - **Ziel:** Kein per Rich-Text-Editor eingegebener Inhalt kann HTML-Attribute (insbesondere Event-Handler) in die gerenderte Ausgabe einschleusen — weder in HTML-Ansichten noch in ausgehenden E-Mails.
  - **Umsetzung:**
    1. [x] `html_entity_decode()`-Schritt vor der Tag-Filterung entfernen oder durch eine sichere Reihenfolge ersetzen.
    2. [x] `strip_tags()`-Allow-List durch eine attributsensitive Bereinigung ersetzen (DOM-basiert, alle Attribute auf erlaubten Tags entfernen — siehe Beispielcode in FINDING-001) oder durch eine etablierte Sanitizer-Bibliothek.
    3. [ ] Alle Verwendungsstellen (Leads, Angebotskommentare, Ausschreibungstexte, Kontaktnotizen, Angebots-Blocktexte, HTML-Mails) regressionsartig durchtesten.
  - **Akzeptanzkriterien:**
    - Payload `<b onmouseover="...">` wird beim Rendern ohne `on*`-Attribut ausgegeben.
    - Legitime Formatierung (fett, kursiv, unterstrichen, Zeilenumbruch) bleibt funktional erhalten.
    - Alle in FINDING-001 genannten Ausgabestellen wurden manuell nachgeprüft.
  - **Testanforderungen:** Neuer automatisierter Test (siehe `CODE_AUDIT.md` Abschnitt 18, erste Zeile der Testtabelle); manuelle Prüfung aller Ausgabestellen inkl. E-Mail-Versand.
  - **Testnachweis lokal (18.07.2026):** `tests/editorjs_html_security_test.php` prüft Event-Attribute, Entity-kodierte Payloads, unbekannte Tags, gefährliche URLs sowie Fett/Kursiv/Unterstrichen/Zeilenumbrüche erfolgreich. Alle acht direkten Aufrufer wurden über den Codegraphen auf die zentrale Sanitizer-Nutzung geprüft.
  - **Offen:** Manuelle UI-Prüfung der genannten Fachbereiche und kontrollierter Testversand an einen definierten internen Testempfänger; TASK-006 separat umsetzen.
  - **Abhängigkeiten:** Sollte im selben Arbeitsschritt wie TASK-006 (fehlende Berechtigung für Lead-Einträge) erledigt werden, da beide zusammen den realistischsten Angriffspfad bilden.
  - **Geschätzter Aufwand:** M
  - **Risiko der Änderung:** Mittel (zu aggressive Bereinigung kann legitime Formatierung zerstören — sorgfältiges Testen nötig).

## Hohe Priorität

- [x] **TASK-004: Fehlende Berechtigungsprüfung auf `/admin/offers/customer-internal-note` ergänzen**
  - **Priorität:** Hoch
  - **Quelle:** FINDING-004
  - **Bereich:** Sicherheit
  - **Betroffene Dateien:** `public/index.php` (Zeile 26620–26650)
  - **Ziel:** Nur Nutzer mit passender Berechtigung (`customers.view` oder `offers.view`) können interne Kundennotizen auslesen.
  - **Umsetzung:** `Auth::requirePermission('customers.view');` direkt nach `require_admin();` ergänzen, analog zu den Nachbarrouten `/admin/offers/customer-search` etc.
  - **Akzeptanzkriterien:**
    - Nutzer ohne `customers.view` erhält HTTP 403/Fehlermeldung statt der Notiz.
    - Nutzer mit `customers.view` erhält weiterhin korrekte Daten.
  - **Testanforderungen:** Test wie in `CODE_AUDIT.md` Abschnitt 18 vorgeschlagen.
  - **Testnachweis lokal (18.07.2026):** `tests/customer_internal_note_permission_test.php` bestätigt, dass `customers.view` nach dem Login-Guard und vor Response-Ausgabe sowie Datenbankzugriff geprüft wird. `Auth::requirePermission()` liefert bei fehlender Berechtigung zentral HTTP 403; berechtigte Nutzer durchlaufen die Route unverändert.
  - **Abhängigkeiten:** Keine.
  - **Geschätzter Aufwand:** XS
  - **Risiko der Änderung:** Niedrig.

- [ ] **TASK-005: `SignatureSettingsController` mit Berechtigungsprüfung versehen**
  - **Priorität:** Hoch
  - **Quelle:** FINDING-006
  - **Bereich:** Sicherheit
  - **Betroffene Dateien:** `app/Http/Controller/SignatureSettingsController.php` (Zeile 12–64)
  - **Ziel:** Nur berechtigte Nutzer können globale Signatureinstellungen ändern oder AD-Writeback-Anfragen anderer Nutzer genehmigen.
  - **Umsetzung:**
    1. [x] Neue Permission `settings.signatures` in der Rollenverwaltung anlegen (Migration erforderlich).
    2. [x] Bestehenden Admin-Rollen die neue Permission zuweisen.
    3. [x] `Auth::requirePermission('settings.signatures')` am Anfang von `index()` ergänzen.
  - **Akzeptanzkriterien:**
    - Nutzer ohne `settings.signatures` erhält 403 bei `POST /admin/settings/signatures`.
    - Aktuell berechtigte Admin-Rollen behalten nach Rollout Zugriff (vorher geprüft).
  - **Testanforderungen:** Test wie in `CODE_AUDIT.md` Abschnitt 18 vorgeschlagen; manuelle Prüfung des AD-Writeback-Genehmigungsflows.
  - **Testnachweis lokal (18.07.2026):** `tests/signature_settings_permission_test.php` bestätigt den Guard vor Schema-/Datenbankzugriff sowie die idempotente Rollenzuweisung für `admin`, `superadmin` und `sysadmin` in Migration 231.
  - **Offen:** Migration vor dem Code ausrollen und den AD-Writeback-Genehmigungsflow anschließend mit einer berechtigten Admin-Rolle manuell prüfen; erst danach TASK-005 vollständig abhaken.
  - **Abhängigkeiten:** Neue Migration für die Permission muss vor dem Code-Deploy laufen.
  - **Geschätzter Aufwand:** S
  - **Risiko der Änderung:** Mittel (falsch zugewiesene Permission kann berechtigte Nutzer aussperren — vor Rollout Rollenliste prüfen).

- [x] **TASK-006: Berechtigungsprüfung für Lead-Eintrag-Erstellung/-Kommentierung ergänzen**
  - **Priorität:** Hoch
  - **Quelle:** FINDING-005
  - **Bereich:** Sicherheit
  - **Betroffene Dateien:** `app/Http/Controller/LeadController.php` (Zeile 544–611)
  - **Ziel:** Nur Nutzer mit Bearbeitungsrecht können Lead-Einträge/-Kommentare anlegen — schließt zugleich den in FINDING-001 beschriebenen Einschleusungsweg für nicht-schreibberechtigte Nutzer.
  - **Umsetzung:**
    1. [x] Bestehende Fachlogik geprüft: Schreibende Lead-Aktionen verwenden konsistent `customers.edit`; keine neue Permission erforderlich.
    2. [x] `Auth::requirePermission('customers.edit')` in beiden betroffenen Verzweigungen (`isEntryCreateRequest`, `isEntryCommentRequest`) ergänzt.
    3. [x] `/admin/leads/entry-create` ist bereits in der `$isEdit`-Pfadliste enthalten und wird im Regressionstest abgesichert.
  - **Akzeptanzkriterien:**
    - Nutzer mit nur `customers.view` kann keine Lead-Einträge/-Kommentare mehr anlegen.
    - Nutzer mit der gewählten Permission kann weiterhin normal arbeiten.
  - **Testanforderungen:** Test wie in `CODE_AUDIT.md` Abschnitt 18 vorgeschlagen.
  - **Testnachweis lokal (18.07.2026):** `tests/lead_entry_permission_test.php` bestätigt beide branch-spezifischen Guards vor CSRF-/Schreiboperationen und die Edit-Klassifizierung von `/admin/leads/entry-create`. Der zentrale XSS-Sanitizer-Test aus TASK-003 besteht ebenfalls.
  - **Abhängigkeiten:** Sollte gemeinsam mit TASK-003 (XSS-Sanitizer) ausgerollt werden.
  - **Geschätzter Aufwand:** S
  - **Risiko der Änderung:** Niedrig-Mittel (fachliche Rückfrage nötig, ob aktuell produktiv genutzte Rollen davon betroffen wären).

- [ ] **TASK-007: `DashboardGreetingController` mit Berechtigungsprüfung versehen**
  - **Priorität:** Hoch
  - **Quelle:** FINDING-015
  - **Bereich:** Sicherheit
  - **Betroffene Dateien:** `app/Http/Controller/DashboardGreetingController.php` (Zeile 12–15)
  - **Ziel:** Nur berechtigte Nutzer können Dashboard-Begrüßungen und KI-Einstellungen (inkl. API-Key) ändern.
  - **Umsetzung:** `Auth::requirePermission('settings.dashboard')` (oder passende bestehende Permission) ergänzen.
  - **Akzeptanzkriterien:** Nutzer ohne passende Permission erhält 403 bei Schreibzugriff.
  - **Testanforderungen:** Manueller Funktionstest nach Rollout.
  - **Umsetzungsstand (18.07.2026):** Guard ergänzt; Migration 232 legt `settings.dashboard` idempotent an und weist sie `admin`, `superadmin` und `sysadmin` zu.
  - **Testnachweis lokal:** `tests/dashboard_greeting_permission_test.php` bestätigt den Guard vor Schema-/Datenbankzugriff und die Rollenzuweisung der Migration.
  - **Offen:** Migration vor dem Code ausrollen und den GET-/POST-Funktionstest mit einer berechtigten sowie einer unberechtigten Rolle durchführen; erst danach TASK-007 abhaken.
  - **Abhängigkeiten:** Keine.
  - **Geschätzter Aufwand:** XS
  - **Risiko der Änderung:** Niedrig.

- [ ] **TASK-008: Passwort-Hash-Leck im Audit-/Change-Log schließen**
  - **Priorität:** Hoch
  - **Quelle:** FINDING-007, FINDING-018
  - **Bereich:** Sicherheit
  - **Betroffene Dateien:** `app/Core/Audit.php` (Zeile 577–590, 695–704, 731–741)
  - **Ziel:** Keine Passwort-Hashes oder andere sensible Werte landen unredigiert im `technical_bulk_change`-Fallback des Audit-Logs; gleichzeitig wird die Record-ID-Erkennung verallgemeinert, damit mehr Tabellen ein korrektes Feld-Diff statt des Fallbacks erhalten.
  - **Umsetzung:**
    1. [x] `extractRecordId()` verallgemeinern (jeden `:xxx_id`/`:id`-Parameter erkennen statt fester Liste).
    2. [x] `sanitizeAuditParams()` spaltenbewusst machen: Parameter auf UPDATE-/INSERT-Spalten zurückführen und `isMeaningfulAuditField()` anwenden.
    3. [ ] Bestehende `change_logs`-Einträge mit sensiblen Werten identifizieren und ggf. nachträglich redigieren (einmaliges Datenbereinigungsskript, in Absprache mit Datenschutzverantwortlichem).
  - **Akzeptanzkriterien:**
    - Test: UPDATE mit `:hash`-Parameter (Passwort) erzeugt einen Log-Eintrag ohne den Klartext-/Hash-Wert.
    - Test: UPDATE mit `:lead_id` erzeugt ein korrektes Feld-Diff statt eines `technical_bulk_change`-Eintrags.
    - Bestehende Rollback-Funktion (`Audit::restore()`) funktioniert für die neu abgedeckten Tabellen.
  - **Testanforderungen:** Test wie in `CODE_AUDIT.md` Abschnitt 18 vorgeschlagen; Regressionstest der Logging-Oberfläche (`/admin/settings/logging`).
  - **Testnachweis lokal (18.07.2026):** `tests/audit_sensitive_params_test.php` prüft Hash-Redaction bei benannten und neutralen Platzhaltern, INSERT-/UPDATE-Spaltenmapping, allgemeine `*_id`-Erkennung sowie sichere Restore-Snapshots. Alle bestehende Sicherheitstests bestehen weiterhin.
  - **Bestandsprüfung Produktion (18.07.2026):** Read-only Scanner `tools/audit-sensitive-change-log-scan.php` ausgeführt. Betroffene Bestandsfelder wurden bestätigt, insbesondere `access_token`, `refresh_token`, `password_hash` und `two_factor_secret_encrypted` in Vorher-/Nachher-Snapshots (u. a. Log-IDs 156 und 41447). Es wurden keine Werte ausgegeben und keine Daten verändert. Eine nachträgliche Redaktion bleibt bis zur Freigabe durch Datenschutz-/Systemverantwortliche offen.
  - **Abhängigkeiten:** Datenbereinigungsskript für Bestandsdaten ist optional, aber empfohlen — separat planen.
  - **Geschätzter Aufwand:** M
  - **Risiko der Änderung:** Mittel (betrifft zentrale, viel genutzte Logging-Infrastruktur — sorgfältiger Test über mehrere Tabellen nötig).

- [ ] **TASK-009: Brute-Force-Schutz für Passwort-Login implementieren**
  - **Priorität:** Hoch
  - **Quelle:** FINDING-008
  - **Bereich:** Sicherheit
  - **Betroffene Dateien:** `public/admin/login/index.php`, `public/admin/login/password/index.php`, `public/admin/_direct_bootstrap.php`
  - **Ziel:** Wiederholte Fehlversuche führen zu temporärer Sperre/Verzögerung statt unbegrenzter Online-Brute-Force-Möglichkeit.
  - **Umsetzung:**
    1. [x] `failed_login_count` bei jedem Fehlversuch inkrementieren und bei vollständig erfolgreichem Login zurücksetzen.
    2. [x] `locked_until` ab fünf Fehlversuchen exponentiell setzen: 30, 60, 120, 240, 480 Sekunden, danach maximal 15 Minuten.
    3. [x] Vor `password_verify()` prüfen, ob `locked_until` in der Zukunft liegt, und ggf. verweigern.
    4. [x] IP-/Enumeration-Schutz bewertet: identischer Fehlerpfad, Dummy-Hash-Prüfung und zusätzliche zufällige Verzögerung für unbekannte, deaktivierte, gesperrte und fehlerhafte Anmeldungen; keine dauerhafte IP-/Fremdkontosperre, um gezielten DoS zu vermeiden.
  - **Akzeptanzkriterien:**
    - Nach konfigurierter Anzahl Fehlversuche wird der Account temporär gesperrt.
    - Erfolgreicher Login setzt den Zähler zurück.
    - Legitime Nutzer werden nicht durch normale Tippfehler dauerhaft ausgesperrt.
  - **Testanforderungen:** Test wie in `CODE_AUDIT.md` Abschnitt 18 vorgeschlagen (10 Fehlversuche → Sperre).
  - **Testnachweis lokal (18.07.2026):** `tests/password_login_throttle_test.php` prüft alle Eskalationsstufen, zehn Fehlversuche, Ablauf der temporären Sperre, Erfolgsrücksetzung und die verpflichtende Nutzung des gemeinsamen geschützten Loginpfads durch beide Passwortseiten.
  - **Offen:** Manueller Test mit einem dedizierten Testkonto nach Rollout; TASK-010 für den getrennten 2FA-Schritt umsetzen. Erst danach TASK-009 vollständig abhaken.
  - **Abhängigkeiten:** Sollte zusammen mit TASK-010 (2FA-Rate-Limit) umgesetzt werden.
  - **Geschätzter Aufwand:** S
  - **Risiko der Änderung:** Mittel (Fehlkonfiguration kann legitime Nutzer aussperren oder Denial-of-Service durch gezielte Fremdsperrung ermöglichen — sorgfältige Schwellwertwahl).

- [ ] **TASK-010: Rate-Limit für TOTP-2FA-Code-Eingabe implementieren**
  - **Priorität:** Hoch
  - **Quelle:** FINDING-009
  - **Bereich:** Sicherheit
  - **Betroffene Dateien:** `public/admin/2fa/index.php` (Zeile 26–39)
  - **Ziel:** TOTP-Zweitfaktor kann nicht mehr unbegrenzt online brute-forced werden.
  - **Umsetzung:** Session-basierten Fehlversuchszähler einführen; nach 5–10 Fehlversuchen `pre_2fa_user_id` verwerfen und erneute Passworteingabe verlangen (siehe Beispielcode FINDING-009).
  - **Akzeptanzkriterien:** Nach Schwellwert wird die 2FA-Session invalidiert und der Nutzer muss sich erneut mit Passwort anmelden.
  - **Testanforderungen:** Test wie in `CODE_AUDIT.md` Abschnitt 18 vorgeschlagen.
  - **Umgesetzt (18.07.2026):** Jede neue Passwortanmeldung startet einen eigenen Session-Zähler. Nach acht ungültigen TOTP-Codes werden `pre_2fa_user_id` und Zähler gelöscht, `login.2fa_locked` protokolliert und eine erneute Passworteingabe verlangt. Erfolg und sonstige Login-Abschlüsse bereinigen den Zähler ebenfalls; eine kurze zufällige Verzögerung bremst einzelne Versuche zusätzlich.
  - **Testnachweis lokal (18.07.2026):** `tests/two_factor_rate_limit_test.php` prüft Zählung, exakten Schwellwert, Deckelung, Initialisierung in beiden Passwort-Loginrouten sowie die verpflichtende Session-Invalidierung und Umleitung.
  - **Offen:** Manueller HTTP-Test des vollständigen Passwort-/TOTP-Flows mit einem dedizierten Testkonto nach Rollout; anschließend TASK-009 und TASK-010 abhaken.
  - **Abhängigkeiten:** TASK-009 (gleicher Login-Flow).
  - **Geschätzter Aufwand:** XS
  - **Risiko der Änderung:** Niedrig.

- [ ] **TASK-011: Debug-Ausgabe auf der Login-Seite entfernen**
  - **Priorität:** Hoch
  - **Quelle:** FINDING-010
  - **Bereich:** Sicherheit
  - **Betroffene Dateien:** `public/admin/login/password/index.php` (Zeile 15–58)
  - **Ziel:** Keine Exception-Details/Dateipfade werden an unauthentifizierte Besucher ausgegeben.
  - **Umsetzung:** `$debugMessage`-Ausgabe im Response entfernen; Exception-Details ausschließlich per `error_log()` serverseitig protokollieren.
  - **Akzeptanzkriterien:** Bei simuliertem DB-Fehler zeigt die Login-Seite nur eine generische Fehlermeldung, keine Datei-/Zeilenangaben.
  - **Testanforderungen:** Manueller Test mit absichtlich fehlerhafter DB-Verbindung (Staging).
  - **Abhängigkeiten:** Keine.
  - **Geschätzter Aufwand:** XS
  - **Risiko der Änderung:** Niedrig.

- [ ] **TASK-012: SVG-Branding-Uploads bereinigen (Stored-XSS-Risiko schließen)**
  - **Priorität:** Hoch
  - **Quelle:** FINDING-011
  - **Bereich:** Sicherheit
  - **Betroffene Dateien:** `public/index.php` (Upload 57540–57606, Serving 7313–7360)
  - **Ziel:** Hochgeladene SVG-Dateien können keinen Skriptcode mehr ausführen, wenn sie direkt (nicht als `<img>`) aufgerufen werden.
  - **Umsetzung:**
    1. Zentrale SVG-Sanitizing-Funktion einführen (siehe Beispielcode FINDING-011: `<script>`-Tags und `on*`-Attribute per DOM entfernen).
    2. Auf alle Branding-Upload-Stellen anwenden (Logo, Favicon, Login-Hintergrund, Zielort-Icons).
    3. Alternativ/ergänzend: `X-Content-Type-Options: nosniff` global auf `/asset/*`-Routen setzen (siehe TASK-018).
  - **Akzeptanzkriterien:** Hochgeladenes SVG mit `<script>`/`onload`-Payload wird beim Ausliefern ohne Skriptinhalt zurückgegeben; normale SVG-Logos werden weiterhin korrekt dargestellt.
  - **Testanforderungen:** Test mit präpariertem SVG-Payload gegen alle vier Upload-Stellen.
  - **Abhängigkeiten:** Keine.
  - **Geschätzter Aufwand:** M
  - **Risiko der Änderung:** Niedrig-Mittel (Sanitizing könnte in seltenen Fällen legitime, komplexe SVGs beschädigen — Testabdeckung mit echten Logo-Dateien empfohlen).

## Mittlere Priorität

- [ ] **TASK-013: TOTP-Secrets verschlüsselt speichern**
  - **Priorität:** Mittel
  - **Quelle:** FINDING-012
  - **Bereich:** Sicherheit
  - **Betroffene Dateien:** `app/Auth/Totp.php`, `public/index.php` (Zeile 56672–56729), `public/admin/2fa/index.php`
  - **Ziel:** TOTP-Secrets sind bei Datenbank-Kompromittierung nicht mehr direkt nutzbar.
  - **Umsetzung:** AES-256-GCM-Verschlüsselung analog zum bestehenden Muster für den KI-API-Key (`wenzel_dashboard_greeting_ai_encrypt/_decrypt`) auf `two_factor_secret_encrypted` anwenden; einmaliges Migrationsskript für bestehende Klartext-Secrets.
  - **Akzeptanzkriterien:** Neue und migrierte Secrets liegen verschlüsselt in der DB; TOTP-Verifizierung funktioniert unverändert für bestehende Nutzer nach Migration.
  - **Testanforderungen:** Test: Login mit bestehendem 2FA-Nutzer nach Migration funktioniert weiterhin.
  - **Abhängigkeiten:** Schlüsselverwaltung/-rotation als Betriebsprozess muss vorher geklärt sein.
  - **Geschätzter Aufwand:** M
  - **Risiko der Änderung:** Mittel (Migration bestehender Secrets — bei Fehler Aussperrung von 2FA-Nutzern möglich, vorher Backup/Rollback-Plan).

- [x] **TASK-014: `external_access_allowed`-Flag entfernen**
  - **Priorität:** Mittel
  - **Quelle:** FINDING-013
  - **Bereich:** Sicherheit
  - **Betroffene Dateien:** `public/index.php` (Schreibpfade 56535 ff.), `app/Services/TrustedNetworkService.php`
  - **Ziel:** Kein irreführender, wirkungsloser Sicherheitsschalter mehr in der UI.
  - **Umsetzung:** Fachliche Entscheidung: Das wirkungslose Flag wird entfernt, da die Geräteauthentifizierung den benötigten zusätzlichen Schutz übernimmt. UI-, Formular- und Schreibpfade wurden bereinigt; Migration `233_remove_external_access_allowed.sql` entfernt die Bestandsspalte idempotent, und das Basisschema legt sie bei Neuinstallationen nicht mehr an.
  - **Akzeptanzkriterien:** Das irreführende UI-Element und sämtliche Anwendungsschreibpfade sind entfernt; `device_pairing_required` und der WebAuthn-Flow bleiben erhalten.
  - **Testanforderungen:** `tests/external_access_allowed_removal_test.php` prüft Anwendungscode, Neuinstallationsschema, Bestandsmigration und den Erhalt der Geräteauthentifizierung.
  - **Testnachweis lokal (18.07.2026):** Entfernungstest, PHP-Syntaxprüfung und vollständige Sicherheitstestsammlung erfolgreich.
  - **Abhängigkeiten:** Migration 233 muss beim Rollout vor beziehungsweise zusammen mit dem Anwendungscode ausgeführt werden.
  - **Geschätzter Aufwand:** S
  - **Risiko der Änderung:** Niedrig.

- [ ] **TASK-015: TOTP-2FA-Durchsetzung im M365-SSO-Login-Pfad klären und ggf. ergänzen**
  - **Priorität:** Mittel
  - **Quelle:** FINDING-014
  - **Bereich:** Sicherheit
  - **Betroffene Dateien:** `public/index.php` (Zeile 7541–7626)
  - **Ziel:** Konsistente 2FA-Durchsetzung unabhängig vom gewählten Login-Weg, oder dokumentierte, bewusste Ausnahme.
  - **Umsetzung:** Mit IT-/Sicherheitsverantwortlichem klären, ob Conditional-Access-MFA im M365-Tenant tatsächlich aktiv ist; falls nein, denselben TOTP-Check wie im Passwort-Flow in `wenzel_auth_m365_complete_login()` ergänzen.
  - **Akzeptanzkriterien:** Für Nutzer mit `two_factor_enabled=1` wird 2FA über jeden Login-Weg durchgesetzt, oder die Ausnahme ist explizit dokumentiert und organisatorisch abgesichert.
  - **Testanforderungen:** Test: M365-SSO-Login eines Nutzers mit aktivierter 2FA verlangt (falls Entscheidung "durchsetzen") den TOTP-Schritt.
  - **Abhängigkeiten:** Organisatorische Klärung vor technischer Umsetzung.
  - **Geschätzter Aufwand:** S
  - **Risiko der Änderung:** Niedrig-Mittel.

- [ ] **TASK-016: Autorisierung für `/admin/dashboard/monthly-vat-progress` klären**
  - **Priorität:** Mittel
  - **Quelle:** FINDING-016
  - **Bereich:** Sicherheit
  - **Betroffene Dateien:** `public/index.php` (Zeile 8493–8541)
  - **Ziel:** Konsistente Berechtigungsprüfung entsprechend fachlicher Vorgabe.
  - **Umsetzung:** Mit Fachverantwortlichem klären, ob Sichtbarkeit für alle eingeloggten Nutzer beabsichtigt ist; falls nein, `Auth::requirePermission(...)` ergänzen.
  - **Akzeptanzkriterien:** Zugriff entspricht der fachlich festgelegten Erwartung.
  - **Testanforderungen:** Manueller Test nach Entscheidung.
  - **Abhängigkeiten:** Fachliche Klärung.
  - **Geschätzter Aufwand:** XS
  - **Risiko der Änderung:** Niedrig.

- [ ] **TASK-017: `require_admin()` umbenennen und/oder zentrale Permission-Durchsetzung einführen**
  - **Priorität:** Mittel
  - **Quelle:** FINDING-017
  - **Bereich:** Architektur / Sicherheit
  - **Betroffene Dateien:** `public/index.php` (Definition Zeile 5754, ~79 Aufrufstellen), `app/Http/Controller/AbstractController.php`, `app/Http/Router.php`, `app/Http/routes.php`
  - **Ziel:** Neue Routen können nicht mehr versehentlich ohne Berechtigungsprüfung entstehen; bestehende Aufrufstellen sind eindeutig benannt.
  - **Umsetzung:**
    1. Kurzfristig: `require_admin()` in `require_login()` umbenennen (IDE-weite Umbenennung, jede der ~79 Aufrufstellen einzeln auf tatsächlich fehlende Berechtigungsprüfung sichten — nicht blind suchen/ersetzen).
    2. Mittelfristig: deklarative Permission-Angabe in `routes.php` einführen, die `Router::dispatch()` zentral erzwingt.
    3. Für den Legacy-Teil ein Lint-Skript erstellen, das `if ($path === ...)`-Blöcke auf fehlende `Auth::requirePermission()`-Aufrufe nach `require_admin()`/`require_login()` prüft.
  - **Akzeptanzkriterien:** Lint-Skript findet keine unbeabsichtigt ungeschützten Routen mehr (bekannte, bewusste Ausnahmen dokumentiert).
  - **Testanforderungen:** Regressionstest aller migrierten Controller-Routen nach Umbenennung.
  - **Abhängigkeiten:** Sollte nach TASK-004 bis 007, 016 (den bereits bekannten Einzelfällen) erfolgen, da das Lint-Skript diese sonst erneut anzeigt.
  - **Geschätzter Aufwand:** L
  - **Risiko der Änderung:** Mittel (große Anzahl Aufrufstellen, Umbenennung kann bei Copy-Paste-Fehlern neue Lücken verdecken statt aufdecken — sorgfältiges Review pro Datei).

- [ ] **TASK-018: Zentrale Security-Header einführen**
  - **Priorität:** Mittel
  - **Quelle:** FINDING-021
  - **Bereich:** Sicherheit
  - **Betroffene Dateien:** `public/index.php` (Anfang des Requests), `app/Admin/Layout.php`, `public/admin/_direct_bootstrap.php`
  - **Ziel:** Alle HTML-/Asset-Antworten enthalten konsistent `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`, `Permissions-Policy`, bei aktivem HTTPS zusätzlich `Strict-Transport-Security`.
  - **Umsetzung:** Header zentral vor jeder Ausgabe setzen (siehe Beispielcode FINDING-021); CSP zunächst als `Content-Security-Policy-Report-Only` einführen, nach Beobachtungsphase in erzwingenden Modus wechseln.
  - **Akzeptanzkriterien:** Alle Admin-HTML-Antworten enthalten die genannten Header (Stichprobe über mehrere Routen).
  - **Testanforderungen:** Automatisierter oder manueller Header-Check gegen mehrere Routen.
  - **Abhängigkeiten:** CSP-Einführung sollte nach TASK-003 (XSS-Fix) erfolgen, damit Report-Only-Daten nicht durch die bekannte Lücke verzerrt werden.
  - **Geschätzter Aufwand:** S
  - **Risiko der Änderung:** Niedrig (CSP kann bei zu strikter Policy legitime Inline-Skripte/Styles brechen — Report-Only-Phase einplanen).

- [x] **TASK-019: `composer.lock` erzeugen und versionieren**
  - **Priorität:** Mittel
  - **Quelle:** FINDING-019
  - **Bereich:** Wartbarkeit / Sicherheit
  - **Betroffene Dateien:** `composer.json`, neu: `composer.lock`
  - **Ziel:** Reproduzierbare Abhängigkeitsversionen bei jeder Installation.
  - **Umsetzung:** `composer.lock` mit Composer 2.10.2 aus dem aktuellen Abhängigkeitsstand erzeugt. `vendor/` bleibt vorerst bewusst versioniert, weil der bestehende Deployment-Prozess die Abhängigkeiten aus dem Repository ausliefert; bei jeder künftigen Abhängigkeitsänderung müssen `composer.lock` und `vendor/` gemeinsam aktualisiert und geprüft werden. Eine spätere Umstellung auf `composer install` im Deployment wird als eigener Infrastruktur-Schritt behandelt.
  - **Akzeptanzkriterien:** `composer.lock` existiert und ist versioniert; `composer install` liefert reproduzierbar dieselben Versionen wie `vendor/`.
  - **Testanforderungen:** `composer install --dry-run` gegen die bestehende `vendor/`-Version vergleichen.
  - **Testnachweis lokal (18.07.2026):** `composer validate --strict` erfolgreich (nur Hinweis auf fehlendes optionales Lizenzfeld); `composer install --dry-run` meldet „Nothing to install, update or remove“. Ein zusätzlicher vollständiger Vergleich bestätigt identische Namen und Versionen aller 15 Pakete in `composer.lock` und `vendor/composer/installed.json`.
  - **Abhängigkeiten:** Keine.
  - **Geschätzter Aufwand:** XS
  - **Risiko der Änderung:** Niedrig.

- [ ] **TASK-020: MSSQL-TLS-Zertifikatsprüfung standardmäßig aktivieren**
  - **Priorität:** Mittel
  - **Quelle:** FINDING-020
  - **Bereich:** Sicherheit
  - **Betroffene Dateien:** `app/External/MssqlContacts.php` (Zeile 34, 56), `.env`
  - **Ziel:** MSSQL-Verbindung zum externen CRM prüft standardmäßig die Serverzertifikats-Identität.
  - **Umsetzung:** Code-Default von `TRUST_SERVER_CERTIFICATE` auf `'no'` ändern; MSSQL-Serverzertifikat/CA korrekt im System-Trust-Store hinterlegen; `.env` entsprechend anpassen und Verbindung testen.
  - **Akzeptanzkriterien:** Verbindung mit falschem/nicht vertrauenswürdigem Zertifikat schlägt fehl; produktive Verbindung mit korrektem Zertifikat funktioniert weiterhin.
  - **Testanforderungen:** Test wie in `CODE_AUDIT.md` Abschnitt 18 vorgeschlagen.
  - **Abhängigkeiten:** Erfordert Koordination mit dem Betreiber des externen MSSQL-Systems (Zertifikatsbereitstellung).
  - **Geschätzter Aufwand:** S (Code) + Koordinationsaufwand extern
  - **Risiko der Änderung:** Mittel (kann bei fehlerhafter Zertifikatskette den produktiven Kontaktabgleich unterbrechen — vorher in Staging testen).

- [ ] **TASK-021: Referenzielle Integrität durch `FOREIGN KEY`-Constraints verbessern**
  - **Priorität:** Mittel
  - **Quelle:** FINDING-022
  - **Bereich:** Datenintegrität
  - **Betroffene Dateien:** neue Migrationen unter `_database/migrations/`
  - **Ziel:** Zentrale Beziehungen (customer_id, offer_id, user_id etc.) werden datenbankseitig abgesichert, beginnend mit den am häufigsten referenzierten Tabellen.
  - **Umsetzung:**
    1. Für neue Tabellen `FOREIGN KEY` verbindlich machen (Code-Review-Kriterium/Vorlage).
    2. Für Bestandstabellen: Skript zur Identifikation verwaister Datensätze je Kandidat-Beziehung erstellen.
    3. Nach Bereinigung schrittweise, pro Beziehung einzeln, `FOREIGN KEY`-Migrationen ergänzen (nicht pauschal in einem Schritt).
  - **Akzeptanzkriterien:** Definierte Kern-Beziehungen (z. B. `offers.customer_id → customers.id`) sind mit `FOREIGN KEY` abgesichert; keine verwaisten Datensätze mehr für diese Beziehungen.
  - **Testanforderungen:** Vorher/Nachher-Zählung verwaister Datensätze je Beziehung.
  - **Abhängigkeiten:** Sollte nach Einführung eines Migration-Runners (TASK-025) erfolgen, um kontrollierte Ausführung sicherzustellen.
  - **Geschätzter Aufwand:** L (iterativ, mehrere Migrationsschritte)
  - **Risiko der Änderung:** Hoch (bei unentdeckten verwaisten Datensätzen können Migrationen fehlschlagen oder Daten blockieren — nur nach sorgfältiger Vorabprüfung je Tabelle).

- [x] **TASK-022: Zentrale CRLF-Bereinigung in der Mail-Header-Konstruktion ergänzen**
  - **Priorität:** Mittel
  - **Quelle:** FINDING-023
  - **Bereich:** Sicherheit
  - **Betroffene Dateien:** `public/index.php` (Funktion `wenzel_mail_build_multi_mime`, Zeile 1842–1846)
  - **Ziel:** Mail-Header-Injection ist unabhängig von der Disziplin aufrufender Stellen ausgeschlossen (Defense in Depth).
  - **Umsetzung:** CR/LF-Filterung zentral in `wenzel_mail_build_multi_mime()` für `replyTo`, `cc`, `bcc`, `fromName`, `subject` ergänzen (siehe Beispielcode FINDING-023).
  - **Akzeptanzkriterien:** Test mit `\r\nBcc:`-Injection-Payload in einem der Felder wird neutralisiert, kein zusätzlicher Header erscheint in der ausgehenden Mail.
  - **Testanforderungen:** Test wie in `_docs/security-risiken.md` Punkt 12 beschrieben.
  - **Umgesetzt (18.07.2026):** `MailHeaderSanitizer` entfernt CR/LF zentral. MIME-Builder und gemeinsamer Versandweg bereinigen `replyTo`, `cc`, `bcc`, `fromName`, `subject` sowie zusätzlich `to` und `fromEmail`; damit wird auch der separat an PHP `mail()` übergebene Betreff geschützt.
  - **Testnachweis lokal (18.07.2026):** `tests/mail_header_injection_test.php` injiziert `\r\nBcc:` einzeln in alle geforderten Felder und bestätigt, dass kein zusätzlicher Header entsteht. Vollständige Sicherheitstestsammlung, PHP-Syntaxprüfung und `git diff --check` erfolgreich.
  - **Abhängigkeiten:** Keine.
  - **Geschätzter Aufwand:** XS
  - **Risiko der Änderung:** Niedrig.

- [ ] **TASK-023: `APP_DEBUG` tatsächlich auswerten und Fehlerausgabe global konsistent steuern**
  - **Priorität:** Mittel
  - **Quelle:** FINDING-024
  - **Bereich:** Sicherheit / Konfiguration
  - **Betroffene Dateien:** `public/index.php` (Anfang des Requests), `.env`
  - **Ziel:** `display_errors`/`error_reporting` werden konsistent und explizit von der Anwendung gesteuert, nicht implizit vom Hosting-`php.ini`.
  - **Umsetzung:** `APP_DEBUG` aus `Env` lesen und am Anfang von `public/index.php` global `ini_set('display_errors', APP_DEBUG ? '1' : '0')` setzen, analog zum bestehenden Muster in `_direct_bootstrap.php`.
  - **Akzeptanzkriterien:** Mit `APP_DEBUG=false` erscheinen bei simulierten Fehlern keine PHP-Stacktraces im Response, unabhängig vom Server-`php.ini`.
  - **Testanforderungen:** Test mit `APP_DEBUG=false`/`true` gegen einen absichtlich ausgelösten Fehler.
  - **Abhängigkeiten:** Keine.
  - **Geschätzter Aufwand:** XS
  - **Risiko der Änderung:** Niedrig.

- [ ] **TASK-024: CLI-Schutz für verbleibende `tools/*.php`-Diagnoseskripte ergänzen**
  - **Priorität:** Mittel
  - **Quelle:** FINDING-025
  - **Bereich:** Sicherheit
  - **Betroffene Dateien:** `tools/design-system-audit.php`, `tools/graphics-guidelines-check.php`, `tools/phase2-structure-check.php`
  - **Ziel:** Konsistenter Schutz aller Diagnoseskripte gegen versehentliche HTTP-Erreichbarkeit.
  - **Umsetzung:** `if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }` an den Anfang aller drei Dateien kopieren (Muster aus `tools/check-mssql-drivers.php`).
  - **Akzeptanzkriterien:** Aufruf der drei Skripte über HTTP liefert 403.
  - **Testanforderungen:** Manueller HTTP-Test gegen alle drei Skripte.
  - **Abhängigkeiten:** Keine.
  - **Geschätzter Aufwand:** XS
  - **Risiko der Änderung:** Niedrig.

- [ ] **TASK-025: Migration-Runner einführen**
  - **Priorität:** Mittel
  - **Quelle:** `_docs/security-risiken.md` Punkt 11, `_docs/struktur-roadmap.md` Phase 9
  - **Bereich:** Betrieb / Datenintegrität
  - **Betroffene Dateien:** neu, z. B. `tools/migrate.php`, neue Tabelle `schema_migrations`
  - **Ziel:** Nachvollziehbare, kontrollierte Ausführung von Schemaänderungen statt Laufzeit-Selbstheilung im Request-Pfad.
  - **Umsetzung:** Siehe `_docs/struktur-roadmap.md` Phase 9 (Tabelle `schema_migrations`, CLI-Runner der offene Migrationen auflistet/ausführt/protokolliert).
  - **Akzeptanzkriterien:** Alle 239 bestehenden Migrationen sind als "ausgeführt" erfasst; neue Migrationen werden ausschließlich über den Runner angewendet, nicht mehr im Request-Pfad.
  - **Testanforderungen:** Testlauf gegen eine Kopie der Produktions-DB.
  - **Abhängigkeiten:** Sollte vor TASK-021 (FK-Einführung) und TASK-028 (Migrationsnummern konsolidieren) erfolgen.
  - **Geschätzter Aufwand:** L
  - **Risiko der Änderung:** Mittel (Umstellung eines etablierten, wenn auch riskanten, Mechanismus — sorgfältige Migration des bestehenden Zustands nötig).

## Niedrige Priorität

- [ ] **TASK-026: Session-ID nach 2FA-/Geräteverifizierung erneut regenerieren**
  - **Priorität:** Niedrig
  - **Quelle:** FINDING (Auth-Agent, Punkt 7 im Originalbericht — Session-Fixation-Härtung)
  - **Bereich:** Sicherheit
  - **Betroffene Dateien:** `public/admin/_direct_bootstrap.php` (Funktion `direct_grant_session`)
  - **Ziel:** Session-ID wird bei jedem Privilegien-Übergang (nicht nur nach Passwort) neu vergeben.
  - **Umsetzung:** `session_regenerate_id(true)` zusätzlich in `direct_grant_session()` ergänzen.
  - **Akzeptanzkriterien:** Session-ID unterscheidet sich vor/nach abgeschlossener 2FA-/Geräteverifizierung.
  - **Testanforderungen:** Manueller Session-ID-Vergleich im Login-Flow.
  - **Abhängigkeiten:** Keine.
  - **Geschätzter Aufwand:** XS
  - **Risiko der Änderung:** Niedrig.

- [ ] **TASK-027: `revenue_import_cron_key` automatisch generieren**
  - **Priorität:** Niedrig
  - **Quelle:** FINDING-033
  - **Bereich:** Sicherheit / Betrieb
  - **Betroffene Dateien:** `app/Admin/RevenueModule.php` (nahe Zeile 373)
  - **Ziel:** Konsistentes Sicherheitsniveau mit allen übrigen Cron-Keys.
  - **Umsetzung:** `bin2hex(random_bytes(20))`-Generierung beim ersten Rendern der Einstellungsseite ergänzen, analog zu `monthly_vat_check_cron_key`.
  - **Akzeptanzkriterien:** Neu angelegte Installationen erhalten automatisch einen zufälligen Key ohne manuelles Eintragen.
  - **Testanforderungen:** Manueller Test mit leerem Setting.
  - **Abhängigkeiten:** Keine.
  - **Geschätzter Aufwand:** XS
  - **Risiko der Änderung:** Niedrig.

- [ ] **TASK-028: Doppelte Migrationsnummern konsolidieren**
  - **Priorität:** Niedrig
  - **Quelle:** FINDING-028
  - **Bereich:** Wartbarkeit / Betrieb
  - **Betroffene Dateien:** `_database/migrations/019_*`, `064_*`, `094_*`–`099_*`, `110_*`, `181_*`
  - **Ziel:** Eindeutige, monoton wachsende Migrationsnummerierung.
  - **Umsetzung:** Betroffene Dateien umbenennen/neu nummerieren, Reihenfolge anhand Git-Historie (Commit-Datum) rekonstruieren.
  - **Akzeptanzkriterien:** Keine doppelten Nummernpräfixe mehr im Verzeichnis.
  - **Testanforderungen:** Vollständiger Migrationslauf gegen eine leere Test-DB nach Umbenennung.
  - **Abhängigkeiten:** Sollte vor oder zusammen mit TASK-025 (Migration-Runner) erfolgen.
  - **Geschätzter Aufwand:** S
  - **Risiko der Änderung:** Niedrig (reine Umbenennung, kein DDL-Inhalt ändert sich).

- [ ] **TASK-029: `Env::get()`-Operator-Präzedenz für leere String-Werte korrigieren**
  - **Priorität:** Niedrig
  - **Quelle:** FINDING-027
  - **Bereich:** Logik
  - **Betroffene Dateien:** `app/Core/Env.php` (Zeile 29)
  - **Ziel:** Bewusst leer gesetzte Env-Werte werden nicht mehr fälschlich durch den Default ersetzt.
  - **Umsetzung:** Siehe Beispielcode FINDING-027.
  - **Akzeptanzkriterien:** `SOME_KEY=` in `.env` liefert `Env::get('SOME_KEY', 'default')` → `''`, nicht `'default'`.
  - **Testanforderungen:** Unit-Test mit leerem Env-Wert.
  - **Abhängigkeiten:** Keine.
  - **Geschätzter Aufwand:** XS
  - **Risiko der Änderung:** Niedrig.

- [ ] **TASK-030: SQL-String-Literale von doppelten auf einfache Anführungszeichen umstellen**
  - **Priorität:** Niedrig
  - **Quelle:** FINDING-030
  - **Bereich:** Codequalität
  - **Betroffene Dateien:** `app/Auth/Auth.php` (Zeile 146, 169–170) und weitere Stellen mit demselben Muster
  - **Ziel:** Portabilität gegenüber `ANSI_QUOTES`-SQL-Modus.
  - **Umsetzung:** Projektweite Suchen/Ersetzen-Aktion mit Review pro Treffer (kein blindes Skript, da SQL-Strings teils dynamisch zusammengesetzt sind).
  - **Akzeptanzkriterien:** Keine doppelten Anführungszeichen als SQL-String-Literale mehr in geprüften Kernauth-Dateien.
  - **Testanforderungen:** Regressionstest der betroffenen Auth-Funktionen.
  - **Abhängigkeiten:** Keine.
  - **Geschätzter Aufwand:** M (projektweit, aber pro Datei trivial)
  - **Risiko der Änderung:** Niedrig.

- [ ] **TASK-031: Retry/Backoff für fehlgeschlagene MSSQL-Adressabgleich-Jobs ergänzen**
  - **Priorität:** Niedrig
  - **Quelle:** FINDING-026
  - **Bereich:** Logik / Betrieb
  - **Betroffene Dateien:** `app/Services/MssqlAddressJobService.php`
  - **Ziel:** Transiente MSSQL-Ausfälle führen nicht zu dauerhaft manuell nachzubearbeitenden Jobs.
  - **Umsetzung:** Begrenzte automatische Retry-Anzahl mit Backoff für `status='failed'`-Jobs ergänzen, oder zumindest prominente Sichtbarkeit fehlgeschlagener Jobs im Dashboard.
  - **Akzeptanzkriterien:** Ein simulierter transienter Fehler führt zu automatischem Retry statt dauerhaftem `failed`-Status.
  - **Testanforderungen:** Test mit simuliertem, einmaligem Verbindungsfehler.
  - **Abhängigkeiten:** Keine.
  - **Geschätzter Aufwand:** S
  - **Risiko der Änderung:** Niedrig.

- [ ] **TASK-032: Berechtigungsgate für read-only Tool-Endpunkte ergänzen**
  - **Priorität:** Niedrig
  - **Quelle:** FINDING (Controller-Agent, Punkt 5 im Originalbericht)
  - **Bereich:** Sicherheit
  - **Betroffene Dateien:** `app/Http/Controller/ReferenceDataToolsController.php`, `app/Http/Controller/StructureCheckController.php`
  - **Ziel:** Konsistentes Berechtigungsmodell auch für weniger sensible, aber intern gedachte Endpunkte.
  - **Umsetzung:** Passende (ggf. neue, breite) Permission ergänzen, konsistent zum übrigen Berechtigungsmodell.
  - **Akzeptanzkriterien:** Zugriff entspricht der fachlich gewünschten Sichtbarkeit.
  - **Testanforderungen:** Manueller Test nach Entscheidung.
  - **Abhängigkeiten:** Fachliche Klärung, ob Einschränkung gewünscht ist.
  - **Geschätzter Aufwand:** XS
  - **Risiko der Änderung:** Niedrig.

- [ ] **TASK-033: Tote/duplizierte Legacy-Routenblöcke nach Migration entfernen**
  - **Priorität:** Niedrig
  - **Quelle:** FINDING-029
  - **Bereich:** Wartbarkeit
  - **Betroffene Dateien:** `public/index.php` (u. a. Zeile 16571–16689, `/admin/customer-contacts*`)
  - **Ziel:** Keine doppelt gepflegte Logik zwischen Legacy-Monolith und neuen Controllern mehr.
  - **Umsetzung:**
    1. Für jede bereits migrierte Route (per `app/Http/routes.php` erkennbar) den entsprechenden Legacy-Block in `public/index.php` identifizieren und entfernen.
    2. Optional: CI-Skript, das `$path ===`-Blöcke gegen registrierte Phase-3-Routen abgleicht und verbleibende Duplikate meldet.
  - **Akzeptanzkriterien:** Betroffene Routen funktionieren unverändert; Legacy-Duplikat ist entfernt.
  - **Testanforderungen:** Regressionstest jeder bereinigten Route.
  - **Abhängigkeiten:** Sollte im Rahmen der laufenden Strukturmigration (`_docs/struktur-roadmap.md`) schrittweise erfolgen, nicht als Einzelaktion.
  - **Geschätzter Aufwand:** M (verteilt über viele kleine Einzelschritte)
  - **Risiko der Änderung:** Niedrig pro Einzelschritt, da nur bereits ersetzte, nicht mehr erreichte Blöcke entfernt werden.

## Langfristige Verbesserungen

- [ ] **TASK-034: Automatisiertes Testframework (PHPUnit) einführen**
  - **Priorität:** Niedrig (strategisch hoch)
  - **Quelle:** FINDING-032, `CODE_AUDIT.md` Abschnitt 18
  - **Bereich:** Testbarkeit
  - **Betroffene Dateien:** neu: `composer.json` (`require-dev`), `phpunit.xml`, `tests/`
  - **Ziel:** Regressionsschutz für sicherheitskritische Pfade und künftige Refactorings.
  - **Umsetzung:** PHPUnit als Dev-Abhängigkeit einführen; mit den in `CODE_AUDIT.md` Abschnitt 18 gelisteten Testfällen beginnen (Sanitizer, Auth, Audit-Log, Berechtigungsprüfungen); danach pro migrierter Roadmap-Phase begleitende Tests ergänzen.
  - **Akzeptanzkriterien:** CI führt mindestens die in Abschnitt 18 gelisteten Testfälle automatisiert aus.
  - **Testanforderungen:** (ist selbst die Testinfrastruktur)
  - **Abhängigkeiten:** Keine, sollte aber möglichst parallel zu TASK-003 bis 012 begonnen werden, um deren Fixes sofort regressionsgeschützt abzusichern.
  - **Geschätzter Aufwand:** XL (Einführung S, aber kontinuierlicher Ausbau über viele Sprints)
  - **Risiko der Änderung:** Niedrig (additiv).

- [ ] **TASK-035: CI/CD-Pipeline einführen**
  - **Priorität:** Niedrig (strategisch hoch)
  - **Quelle:** `CODE_AUDIT.md` Abschnitt 20
  - **Bereich:** Betrieb
  - **Betroffene Dateien:** neu, z. B. `.github/workflows/ci.yml`
  - **Ziel:** Automatisierte Ausführung von Tests (TASK-034), statischer Analyse und ggf. Deployment statt manuellem FTP-Prozess.
  - **Umsetzung:** Pipeline aufsetzen, die mindestens PHP-Lint, PHPUnit (nach TASK-034) und die bestehenden Diagnoseskripte (`tools/phase2-structure-check.php`, `tools/graphics-guidelines-check.php`) automatisiert ausführt.
  - **Akzeptanzkriterien:** Jeder Push/PR löst automatisiert Tests/Checks aus.
  - **Testanforderungen:** (ist selbst Testinfrastruktur)
  - **Abhängigkeiten:** TASK-034, TASK-001 (FTP-Ablösung sollte vorher/parallel erfolgen).
  - **Geschätzter Aufwand:** L
  - **Risiko der Änderung:** Niedrig.

- [ ] **TASK-036: Deployment von FTP auf SFTP/SSH umstellen**
  - **Priorität:** Niedrig (strategisch hoch, siehe auch TASK-001)
  - **Quelle:** `_docs/security-risiken.md` Punkt 13, `CODE_AUDIT.md` Abschnitt 20
  - **Bereich:** Betrieb
  - **Betroffene Dateien:** `.vscode/sftp.json` (neu, unversioniert), Hosting-Konfiguration
  - **Ziel:** Verschlüsseltes Deployment statt Klartext-FTP.
  - **Umsetzung:** Mit Hoster SFTP/SSH-Zugang einrichten; VS-Code-Deploy-Konfiguration umstellen; FTP-Zugang deaktivieren, sobald SFTP produktiv läuft.
  - **Akzeptanzkriterien:** Deployment erfolgt ausschließlich über SFTP/SSH; FTP-Port ist beim Hoster deaktiviert.
  - **Testanforderungen:** Test-Deployment über neuen Kanal.
  - **Abhängigkeiten:** TASK-001 (unmittelbar danach sinnvoll).
  - **Geschätzter Aufwand:** S (abhängig von Hoster-Unterstützung)
  - **Risiko der Änderung:** Niedrig.

- [ ] **TASK-037: Aufbewahrungs-/Löschkonzept für `change_logs`/`audit_logs` einführen**
  - **Priorität:** Niedrig (strategisch, datenschutzrechtlich relevant)
  - **Quelle:** `CODE_AUDIT.md` Abschnitt 16
  - **Bereich:** Datenschutz
  - **Betroffene Dateien:** `app/Core/Audit.php`, neue Bereinigungsroutine (Cron)
  - **Ziel:** `change_logs`/`audit_logs` wachsen nicht unbegrenzt und entsprechen einem dokumentierten Aufbewahrungskonzept.
  - **Umsetzung:** Mit Datenschutzverantwortlichem Aufbewahrungsfrist festlegen; automatisierte Archivierungs-/Löschroutine analog zu bestehenden Cron-Jobs implementieren.
  - **Akzeptanzkriterien:** Einträge älter als die festgelegte Frist werden automatisiert archiviert/gelöscht.
  - **Testanforderungen:** Test der Bereinigungsroutine gegen Testdaten unterschiedlichen Alters.
  - **Abhängigkeiten:** Fachliche/rechtliche Klärung der Frist vor technischer Umsetzung.
  - **Geschätzter Aufwand:** M
  - **Risiko der Änderung:** Mittel (unwiderrufliches Löschen von Audit-Daten — sorgfältige Abstimmung mit Compliance-Anforderungen).

- [ ] **TASK-038: Health-Check-Endpunkt einführen**
  - **Priorität:** Niedrig
  - **Quelle:** `CODE_AUDIT.md` Abschnitt 17 (FINDING-031)
  - **Bereich:** Betrieb
  - **Betroffene Dateien:** neu, z. B. `public/health/index.php`
  - **Ziel:** Externes Monitoring kann den Anwendungszustand automatisiert prüfen.
  - **Umsetzung:** Einfachen, unauthentifizierten Endpunkt ergänzen, der DB-Erreichbarkeit prüft und nur `ok`/`error` ohne Detailinformationen zurückgibt.
  - **Akzeptanzkriterien:** Endpunkt liefert `200 ok` im Normalbetrieb, `5xx` bei DB-Ausfall, ohne sensible Details preiszugeben.
  - **Testanforderungen:** Test bei simuliertem DB-Ausfall.
  - **Abhängigkeiten:** Keine.
  - **Geschätzter Aufwand:** XS
  - **Risiko der Änderung:** Niedrig.

- [ ] **TASK-039: Fortsetzung der Strukturmigration gemäß `_docs/struktur-roadmap.md`**
  - **Priorität:** Niedrig (kontinuierlich, strategisch hoch)
  - **Quelle:** `_docs/struktur-roadmap.md` Phasen 5–10
  - **Bereich:** Architektur / Wartbarkeit
  - **Betroffene Dateien:** `public/index.php` (schrittweise Reduktion), neue Controller/Services/Views je Phase
  - **Ziel:** Reduktion des Monolith-Umfangs gemäß bestehender, vom Team selbst definierter Roadmap.
  - **Umsetzung:** Roadmap-Phasen 5 (Angebotsbereich), 6 (Tender/Lead), 7 (Views), 8 (Assets), 9 (Migration-Runner, siehe TASK-025), 10 (Codebase-Index) wie dokumentiert fortsetzen; jede migrierte Route erhält künftig einen begleitenden Test (siehe TASK-034).
  - **Akzeptanzkriterien:** Gemäß Roadmap-eigenen Erfolgskriterien pro Phase.
  - **Testanforderungen:** Pro migrierter Route ein begleitender Test (siehe TASK-034).
  - **Abhängigkeiten:** TASK-017 (zentrale Autorisierung) und TASK-034 (Tests) sollten parallel mitlaufen, um die Migration selbst risikoärmer zu machen.
  - **Geschätzter Aufwand:** XL (mehrere Monate, wie in der Roadmap selbst angelegt)
  - **Risiko der Änderung:** Niedrig pro Einzelschritt (Strangler-Fig-Ansatz ist bewusst risikoarm angelegt).
