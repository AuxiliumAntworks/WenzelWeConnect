# Global-Mind-Login auf der WeMail-Domain

Stand 16.10.2026: lokal geprüft und im Projektordner bereitgestellt. Noch nicht hochgeladen oder produktiv abgenommen.

## Anlass und Umfang

Der anonyme Browseraufruf von `https://wemail.global-mind.at/system/login` zeigte Wenzel-Logo, Wenzel-Hintergrund und „Wenzel Angebots- und Kalkulationstool“. `Layout::authBrand()` und `BrandAssetService::loginLogo()` verwendeten ein festes Wenzel-Logo; beide physischen Loginseiten enthielten den festen Untertitel.

Der neue Präsentationsservice `App\Services\LoginBranding` bindet auf genau dieser Domain die bestehenden Global-Mind-Designparameter aus `tenant_design_parameter_profiles` einschließlich Grundwertvererbung ein. Die Zuordnung verwendet den vorhandenen Mandanten-Code `globalmind`, keine feste Datensatz-ID. Titel, Untertitel, Logo, Login-Hintergrund, Favicon und die ausgewählten bestehenden Login-Markenwerte bleiben über die vorhandenen Designeinstellungen wartbar. Geerbte Werte werden weiterhin geerbt; ausdrücklich gespeicherte Werte haben Vorrang. Dieses Paket ändert keine gespeicherten Einstellungen und aktiviert keinen operativen Mandantenbereich.

Die öffentliche Medienausgabe liest ausschließlich die aktuellen Profilreferenzen für Logo, Login-Hintergrund und Favicon. Queryparameter, Sitzungsmandant und Forwarded-Host wählen kein anderes Profil. Fehlende Medien liefern 404 statt eines Wenzel-Ersatzes; bei fehlenden/ungültigen Profildaten erscheint eine neutrale Global-Mind-Bezeichnung ohne Fehlerdetails. Medienintegrität und vorhandene getrennte Medienspeicherung bleiben wirksam. Logo wird mit seinem gespeicherten ViewBox ausgegeben, ohne Wenzel-spezifischen Zuschnitt. Inhaltsabhängige URLs für alle drei Medien verhindern alte Wenzel-Cachetreffer bei normalem Neuladen; die hostabhängigen Antworten verwenden `private, no-store`.

Wenzel-Domains behalten ihre bisherige Darstellung. Die Einrichtungssperre von `weconnect.global-mind.at`, Microsoft-Konfiguration/Callbacks, Anmeldung, MFA, Geräteprüfung, Konto-/Mitgliedschaftsprüfung und Sysadmin-Regel werden nicht geändert. Das Paket behebt Branding; ein vollständiger Microsoft-/Geräte-Anmeldedurchlauf auf der WeMail-Domain wurde nicht durchgeführt und wird damit nicht zugesichert.

## Upload und Rückweg

Genau fünf Laufzeitdateien in der Reihenfolge aus [globalmind-login-upload.json](globalmind-login-upload.json) hochladen: zuerst `app/Services/LoginBranding.php`, danach `app/Services/BrandAssetService.php`, `app/Admin/Layout.php`, `public/admin/login/index.php`, `public/admin/login/password/index.php`. Keine Migration, keine CSS-/JS-Dateien, keine Umgebungsänderung. Tests und lokale Fixture nicht hochladen.

Die vier bestehenden Dateien wurden am 16.10.2026 lesend per SFTP heruntergeladen und entsprachen der lokalen Ausgangsbasis. Nach zunächst unterbrochenen Übertragungen wurde der Vergleich vollständig abgeschlossen. Vor der Übernahme in den Projektordner wurde die lokale Ausgangsbasis nochmals gegen diese Serverkopien abgeglichen; parallele Änderungen an anderen Dateien blieben erhalten. Der Nutzer startet den Upload. Bei einem späteren Upload zwischenzeitliche Serveränderungen erneut abgleichen; Sicherung der vier bisherigen Dateien erhalten. Bei Rücknahme nur diese vier abgeglichenen Dateien zurückspielen, den neuen Service erst danach entfernen. Keine Datenbank zurückspielen.

## Prüfnachweise

- Isolierte Kopie `/private/tmp/weconnect-globalmind-login-20261016`, ohne produktive `.env`; synthetische SQLite-Datenbank im Speicher und Loopback-Vorschau. Keine operativen Daten verändert, keine Anmeldung, keine Nachricht ausgelöst.
- PHP-Syntax aller fünf Laufzeitdateien bestanden.
- `tests/login_branding_test.php`: exakte Domain einschließlich zulässiger Schreibweisen; fremde/gefälschte Hosts; unveränderter Sitzungsinhalt und andere Domains; Vererbung; echte Layoutanbindung; read-only Datenbank; aktuelle öffentliche Medien; Ablehnung privater Medien und beschädigter Inhalte; neutrale Fehlerdarstellung; Cache-Versionierung.
- `tests/login_branding_http_test.py`: echte Microsoft- und Passwort-Loginseiten, maskierte Fehlermeldungen, CSRF-Feld, unverändertes Anmeldeziel, Medienheaders, fehlender Hintergrund ohne Fremdmarken-Rückfall und versionierte Asset-URLs. Bestanden.
- Bestehende `tenant_domain_test.php`, `tenant_login_access_test.php` und `login_debug_output_test.php` bestanden. Keine vollständige Testsuite.
- Gemeinsame Muster `Layout::authBrand()`, `w-auth-brand`, `w-auth-shell` und `w-auth-card` erhalten. Keine CSS-/Layoutänderung. Rücksprungprüfung: Beide Loginseiten haben im Bestand keine Rücksprungaktion; keine ergänzt oder verschoben.
- Browserprüfung lokal: vollständige Microsoft- und Passwort-Ansichten bei 1200 px und 390 px; leere und mit langem synthetischem Benutzernamen befüllte Passwortfelder. Kein horizontaler Seitenüberlauf; Feldkanten gleich, Eingaben jeweils 288 px bei 390 px Viewport. Bestehende mobile Markenfläche bleibt groß; keine zusätzliche Layoutkorrektur beauftragt. Normales Neuladen liefert die versionierte Logo-/Hintergrundadresse. HTTP bestätigt auch die Favicon-Versionierung.
- Strenger Designaudit gegen dieselben Bestandsdateien verglichen: identische vorhandene Befunde, keine neuen Befunde. Bestehende Inline-Stile/Farbwerte in der gemeinsamen Layoutklasse wurden nicht pauschal umgebaut.

## Offene Abnahme

Nach Nutzerupload normalen Reload auf beiden Loginwegen durchführen; tatsächlich gespeicherte Global-Mind-Texte, Original-Logo, Hintergrund und Favicon sowie Desktop/Mobil prüfen. Der authentifizierte Zugriff auf die produktiven Designeinstellungen war nicht verfügbar; deshalb wurden deren aktuelle Werte nicht ausgelesen. Die lokale Sichtprüfung verwendete ausdrücklich synthetisches Logo und synthetische Texte, kein Original-Markenabnahmebeleg. Die Fixture hat keinen gespeicherten Hintergrund und keine Geräteantragsfreigabe; diese produktiven Zustände sowie lange originale Markenbezeichnungen bleiben offen. Fehlen eigene Global-Mind-Werte, müssen sie in den vorhandenen Einstellungen bewusst gepflegt werden; der Patch schreibt keine Markenwerte eigenmächtig um. Abschlusskriterium: ausgelieferte Original-Markenwerte korrekt auf Desktop/Mobil, normales Neuladen ohne Wenzel-Cachetreffer; Anmeldefunktionen unverändert verfügbar.

## Sicherheit und Betrieb / NIS2

Im Umfang berücksichtigt: sichere Wartung, strikte Hostzuordnung, begrenzte öffentliche Medien, Integritätsprüfung, maskierte Fehler, Cachetrennung, unveränderte Authentifizierung und rücknehmbare Dateibereitstellung. Keine neuen Abhängigkeiten, Secrets oder Berechtigungen. Wirksamkeitsnachweise stehen oben. Betrieb und Sicherheitsverantwortliche behalten die Zuständigkeiten für Vorfallbewertung, Meldungen, Backup und Wiederherstellung aus [07-sicherheit-und-notfall.md](07-sicherheit-und-notfall.md); durch dieses reine Präsentationspaket entstehen keine neuen Meldeabläufe.

Offizielle Quellen am 16.10.2026 geprüft: [Bundesamt für Cybersicherheit – Gesetzgebung](https://www.bundesamt-cybersicherheit.gv.at/faq/gesetzgebung.html) nennt vollständiges Inkrafttreten des NISG 2026 und Erfüllung der Vorgaben ab 01.10.2026. [NIS2-Richtlinie](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de), insbesondere Artikel 20, 21 und 23, bleibt die Projektgrundlage; direkter Abruf diesmal durch JavaScript-Prüfung eingeschränkt. Rechtliche/organisatorische Betroffenheit bleibt betreiberbezogen offen und ist keine durch diese Brandingkorrektur getroffene Rechtsentscheidung. Keine NIS2-Konformitätsbehauptung.
