# GlobalMind-Domain freigeben (16.11.2026)

## Auftrag

Nutzerentscheidung 16.11.2026 (Variante 1): Die feste Einrichtungssperre der Domain
`weconnect.global-mind.at` wird entfernt. Anlass: Die Kontoverknüpfung Wenzel → GlobalMind endete auf der
Bestätigungsseite mit „WeConnect ist derzeit nicht verfügbar“ (HTTP 503). Betrifft ausschließlich den Mandanten
GlobalMind; Wenzel und WeCombi unverändert.

## Befund (Ist-Zustand, lesend geprüft 16.11.2026)

- `public/.htaccess` beantwortete jede Anfrage an `weconnect.global-mind.at` mit 503 (`/_error/503.html`), zusätzlich
  `TenantDomain::enforceSetupLock()` im `app/bootstrap.php`. Server = lokaler Stand (prod-read hash).
- Datenbank produktiv: GlobalMind `access_enabled=1`, Arbeitsbereich freigegeben (`tenant_workspace_releases.is_ready=1`),
  `tenant_domains.requires_workspace=1` für `weconnect.global-mind.at`.

## Änderung

- Feste Hostsperre aus `public/.htaccess` und `app/bootstrap.php` entfernt, Methode `TenantDomain::enforceSetupLock()` entfernt.
- Unverändert wirksam: datengesteuerte Sperre `TenantDomain::enforceWorkspaceLock()` an allen Einstiegspunkten
  (`public/index.php`, `public/signatur/index.php`, `public/admin/_direct_bootstrap.php`). Wird die Arbeitsbereichsfreigabe
  oder `access_enabled` von GlobalMind entzogen, antwortet die Domain wieder mit 503 (Klartext „GlobalMind WeConnect wird eingerichtet …“).
- Keine Migration, keine `.env`-Änderung, keine Designänderung.

## Upload

Siehe `globalmind-domain-freigabe-upload.json`. Rückweg: Sicherung
`../WeConnect-Sicherungen/20261116-globalmind-domain-freigabe/` (LIESMICH.md) zurück hochladen.

## Prüfungen

- Lokal grün: `tenant_domain_test` (angepasst: keine feste Hostsperre mehr, Bootstrap für GlobalMind-Host erreichbar),
  `tenant_domain_data_test` (datengesteuerte Sperre freigegeben/nicht freigegeben, jeder Port), `login_branding_test`,
  `microsoft_login_redirect_uri_test`, `composer check`, `php -l`.
- Vorher und nachher rot, nicht durch diese Änderung: `tenant_offer_url_test` (auch in HEAD), `monolith_growth_guard_test`
  (fremde lokale Änderung an `OfferEditLockService`).
- Nicht lokal prüfbar: Apache-Auswertung der `.htaccess` (kein lokaler Apache; nur Textprüfung).

## Offen

- Microsoft-Anmeldung auf `weconnect.global-mind.at`: Die Rückleitungsadresse dieser Domain muss in Microsoft Entra registriert
  sein (`MicrosoftLoginConfig::redirectUri`). Nicht prüfbar durch den Agenten.
- Eine mögliche zusätzliche Sperre im nginx-vHost (siehe Projektauftrag 21.09.2026) liegt außerhalb des Projektordners
  und ist ungeprüft.
- `_manual/globalmind-live-test.md` (06.10.2026) nennt weitere offene Punkte des GlobalMind-Betriebs (OP-010). Die
  Domainfreigabe schließt diese nicht ab; die Funktionen im GlobalMind-Kontext sind produktiv nicht abgenommen.
- Produktive Abnahme: Login auf der GlobalMind-Domain, Kontoverknüpfung bestätigen, Wechsel-Icon in beide Richtungen.
