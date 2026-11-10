# Microsoft-Login auf Mandantendomains (09.11.2026)

## Befund
Login auf `weconnect.wecombi-intermodal.com` endete mit „OAuth-State ist ungültig“. `MicrosoftLoginConfig::redirectUri()`
verwendete fest `APP_URL` (`https://weconnect.wenzel-logistics.com`). Der State liegt in der Sitzung der Startdomain; das
Sitzungscookie ist hostgebunden (`public/index.php`, kein `SESSION_COOKIE_DOMAIN`). Der Rücksprung auf die Wenzel-Domain
fand daher keinen State.

## Änderung
- `app/Services/MicrosoftLoginConfig.php`: Ist der (normalisierte) Anfragehost eine `app_tenants.entry_domain` oder eine
  `tenant_domains.domain`, lautet die Redirect-URI `<Schema aus APP_URL>://<Host>/admin/login/microsoft/callback`.
  Alle anderen Hosts, fehlende Tabellen oder Datenbank: unverändert `APP_URL`. Kein Übernehmen beliebiger Host-Header.
- Start (`MicrosoftLoginFlowService::start`) und Codeaustausch (`MicrosoftLoginService::exchangeCode`) verwenden dieselbe
  Funktion, daher dieselbe URI. Eine Abfrage (UNION, `LIMIT 1`) je Login-Start/-Rückkehr; Schemaprüfung über `DatabaseSchema`.
- Nutzerentscheidung 09.11.2026: „Ja, umsetzen“.

## Entra
In derselben App-Registrierung (Client-ID aus den Login-Einstellungen) unter Authentifizierung → Plattform „Web“ ergänzen:
- `https://weconnect.wecombi-intermodal.com/admin/login/microsoft/callback`
- optional `https://weconnect.global-mind.at/admin/login/microsoft/callback` (und `wemail.*`, falls dort angemeldet wird)

## Nachweis / Status
Lokal geprüft (siehe Uploadliste), bereitgestellt, nicht hochgeladen, nicht produktiv abgenommen. Ein echter
Microsoft-Login wurde lokal nicht durchgeführt (keine Entra-Anbindung lokal).
Sicherung: `../WeConnect-Sicherungen/20261109-microsoft-login-mandantendomain/` (Serverstand = lokaler Stand per Hash).
