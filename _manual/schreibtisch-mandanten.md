# „Mein Schreibtisch“ in jedem Mandanten und Schalter für Kundendaten/Angebote (09.11.2026)

## Ausgangslage (lesend belegt)

- `weconnect.wecombi-intermodal.com/system/offers` zeigte „Bereich nicht freigegeben“. In `tenant_area_releases` war für WeCombi (3) und GlobalMind (2) nur `tenders` freigegeben. Für Kundendaten und Angebote fehlten auf der Seite „Mandantenfreigaben“ nur die globalen Schalter `TENANT_CUSTOMER_READS` und `TENANT_OFFER_READS`; beide waren auf dem Server nicht gesetzt.
- Bei Wenzel zeigt dieselbe Seite „Mandantenweg für alle Funktionen umgesetzt: Fehlt“. Das ist beabsichtigt, weil der Bestandsmandant bei Kundendaten und Angeboten auf dem bisherigen Weg bleibt (`TenantAreaReleases::LEGACY_OWNER_PENDING`). Die Bereichsgrenze erfasst den Bestandsmandanten nicht.
- „Mein Schreibtisch“ meldete außerhalb von Wenzel „Sitzung abgelaufen oder Antwort nicht verfügbar“. Ursache im Code: `/system/workspace/{search,pins,today}` gehörte weder zu den Grundfunktionen noch zu einem Bereich. `TenantAreaBoundary` lieferte deshalb die HTML-Sperrseite statt JSON. Der Serverstand der beteiligten Dateien war hashgleich mit dem lokalen Stand.

## Online-Änderung `.env` (Nutzerfreigabe 09.11.2026)

- Auf dem Server sind `TENANT_CUSTOMER_READS=1` und `TENANT_OFFER_READS=1` direkt nach `TENANT_TENDER_WORKFLOWS` gesetzt.
- Ablauf:
  - Zuerst ein Prüflauf (beide Schlüssel fehlten).
  - Dann ein atomarer Austausch mit Vergleich des SHA-256-Werts vorher.
  - Rechte 644 und Eigentümer bleiben erhalten.
- SHA-256: vorher `c296a507…`, nachher `7febe1cf…`.
- Sicherung auf dem Server: `../private/tenant-reads-activation-20261109T113756Z/env.before` (0600, Ordner 0700, mit README).
- Lokal wurde dieselbe Änderung vorgenommen. Die lokale `.env` ist danach bytegleich mit der Serverdatei (SHA-256 identisch).
- Wirkung:
  - Beide Schalter wirken nur zusammen mit einer Bereichsfreigabe des aktuellen Mandanten (`CustomerReadMode`, `OfferReadMode`).
  - Wenzel und GlobalMind bleiben unverändert, solange dort keine Freigabe erteilt wird.
  - Freigeschaltet wird über `/system/settings/tenant-releases` (Sysadmin), zuerst Kundendaten, dann Angebote.
- Rückweg: Beide Zeilen entfernen oder die Sicherung atomar zurückkopieren. Bereits erteilte Freigaben vorher in der Freigabeseite sperren (zuerst Angebote, dann Kundendaten).

## Codeänderung (bereitgestellt, nicht hochgeladen)

- `TenantAreaBoundary::PERSONAL_WORKSPACE` macht die drei Schreibtisch-Pfade zur Grundfunktion in jedem Mandanten. Die Routen bleiben reine Login-Routen.
- `WorkspaceController` fragt außerhalb des Bestandsmandanten nur Eintragstypen ab, deren Zielseite im aktuellen Mandanten offen ist (`TenantAreaBoundary::opens`). Er zeigt nur solche Einträge und Pins und lässt nur solche anpinnen. Gesperrte Typen verursachen keine Abfrage.
- Folge bei WeCombi, solange Kundendaten gesperrt sind: Ausschreibungen erscheinen nicht in Suche und Pins, weil ihr Ziel im Mandanten die Kundenseite ist. In „Heute“ bleiben Preisabfragen und Ausschreibungsfreigaben sichtbar. Leads bleiben in weiteren Mandanten ausgeblendet.
- Für Wenzel ändert sich nichts, weil `opens()` beim Bestandsmandanten immer zutrifft. Design und JavaScript bleiben unverändert.

## Prüfungen

- Grün:
  - `php tests/workspace_controller_test.php`, um einen Mandantenfall erweitert (gesperrt, freigegeben, Bestandsmandant; Pins; keine Abfragen gesperrter Typen);
  - `php tests/workspace_price_request_test.php`;
  - `APP_ENV=local TENANT_OFFER_READS=1 php tests/tenant_area_boundary_test.php`. Die Umgebungsvariablen sind nötig, damit `routes.php` ohne lokale Datenbank lädt. Der Test wurde an die Nutzerentscheidung angepasst: `/system/workspace/search` ist jetzt erreichbar, und die Schreibtisch-Pfade sind als Login-Routen registriert.
- Wie im Ausgangsstand rot (unverändert, nicht durch diese Änderung verursacht):
  - `router_declarative_permissions_test` (`/system/login/device-request`);
  - `monolith_growth_guard_test` (`offers/pdf/styles.php`);
  - `tenant_route_policy_test` (lokale Datenbank beim Laden der Routen).
- Nicht durchgeführt: Browserprüfung mit echter Mandanten-Webkopie. Die vorhandenen Panel-Browsertests fangen die API ab, das JavaScript ist unverändert.
- Offen nach dem Upload:
  - Bei WeCombi das Panel öffnen; es soll ohne Fehlermeldung laden.
  - Desktop und Mobil prüfen.
  - Nach der Freischaltung der Bereiche die Angebotsliste prüfen.

## Sicherung

`../WeConnect-Sicherungen/20261109-schreibtisch-mandant/server/` enthält die Serverstände beider Dateien (lesend geholt; SHA-256 in `SHA256SUMS.txt`). Rücksicherung: beide Dateien an ihre relativen Pfade hochladen.
