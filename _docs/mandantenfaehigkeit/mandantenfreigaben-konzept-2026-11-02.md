# Mandantenfreigaben – technisches Konzept (Paket A)

Stand 02.11.2026. Konzept vor Umsetzung; keine Code-, Schema- oder Produktivänderung. Grundlage: lokaler Code (Zeilenangaben unten) und Nutzerentscheidungen 1–7 vom 02.11.2026 in `../projektauftrag-mandantenfaehigkeit.md`. Produktivwerte stammen aus `_manual/globalmind-live-test.md` (lesend erhoben 06.10.2026) und sind nicht neu geprüft.

## 1. Ist-Stand der Freigabekette (direkt gelesen)

| Ebene | Mechanismus | Reichweite | Fundstelle |
| --- | --- | --- | --- |
| Mandant zugänglich | `app_tenants.access_enabled` | je Mandant (DB) | `_database/migrations/340_tenant_administration.sql:3-12`, `app/Tenancy/TenantAccess.php:16-17` |
| Arbeitsbereich | `tenant_workspace_releases.is_ready` | je Mandant (DB) | `app/Tenancy/TenantWorkspace.php:27,56` |
| Arbeitsbereich-Oberfläche | `TENANT_WORKSPACE_UI=1` | **global (.env)** | `TenantWorkspace.php:21` |
| Domain → Mandant | `app_tenants.entry_domain` **plus fest codierte** `DEDICATED_TENANTS` | gemischt | `app/Tenancy/TenantDomain.php:9-13,48-55` |
| Domainsperre Global Mind | fest codiert in PHP und `.htaccess` | **nur globalmind** | `TenantDomain.php:69-80`, `public/.htaccess:19-22` |
| Anmeldung | verfügbarer Arbeitsbereich auf der Domain (Sysadmin auf Verwaltungsdomain ausgenommen) | je Mandant | `app/Tenancy/TenantLoginAccess.php:12-24` |
| Bereichsrechte | `tenant_permission_scopes.is_enabled` je Scope (`tenders.*`, `offers`, `customers` …) + Rollenstufen | je Mandant (DB) | `app/Tenancy/TenantScopeReadFilter.php:11-19` |
| Angebots-/Kundenpfad | `OfferReadMode`: `APP_ENV=local` **und** `TENANT_OFFER_READS=1` | **global (.env), nur lokal** | `app/Tenancy/OfferReadMode.php:10`; ~40 Verwender |
| Ausschreibungspfad | `TENANT_TENDER_WORKFLOWS=1` | **global (.env)** | `app/Tenancy/TenantTenderMode.php:13`, `app/Http/TenantTenderRouteBoundary.php` |
| Aktivierungswerkzeug | `TenantTenderActivation` | **nur Primärmandant mit Wenzel-Domain und Alleinbesitz aller Ausschreibungen** | `TenantTenderActivation.php:93-97` |
| Bestandsmandant | `tenant_operation_primary` (genau eine Zeile) | DB, generisch | `_database/staged/tenant-offer-foundations/offer_foundations_01_schema.sql:99-103` |

Folgen:
- Mandanten-Zugang und Arbeitsbereich sind bereits je Mandant datengetrieben. Es fehlt nur der Schreibweg (keine Oberfläche, nur das Wenzel-Werkzeug).
- Der Angebots-/Kundenpfad ist global und produktiv nicht einschaltbar. Ein globales Einschalten würde Wenzel mit umschalten und Bausteinwege sperren.
- Domainsperre und Domainzuordnung sind teilweise fest auf Global Mind codiert und widersprechen der Vorgabe „unabhängig von der Anzahl der Mandanten“.

### 1.1 Produktivstand, lesend geprüft am 02.11.2026 um 15:04

Grundlage: eine schreibgeschützte Datenbanktransaktion und gefilterte `.env`-Schalter. Der Nutzer hat das Prüfskript selbst per SSH ausgeführt. Nachweis: `_manual/nachweise/mandantenfreigaben-produktivstand-20261102/` (Ergebnis und Prüfskript; keine Secrets).

- **Schalter:** `APP_ENV=production`, `TENANT_WORKSPACE_UI=1`, `TENANT_TENDER_WORKFLOWS=1`, `TENANT_OPERATION_UI=1`, `TENANT_PERMISSION_UI=1`, `OFFER_SERVICE_GROUPS=1`. `TENANT_OFFER_READS` ist nicht gesetzt.
- **Mandanten:**
  - 1 wenzel: Zugang frei, Domain `weconnect.wenzel-logistics.com`, Primärmandant, Arbeitsbereich bereit.
  - 2 globalmind: Zugang gesperrt, Domain `weconnect.global-mind.at`, kein Arbeitsbereich.
  - 3 wecombi: Zugang gesperrt, **Domain `weconnect.wenzel-logistics.com` (gemeinsam mit Wenzel)**, kein Arbeitsbereich.
- **Bereichsfreigaben:**
  - Wenzel: `customers`, `documents`, `offers`, `offers.delivery.reconcile` sowie alle elf `tenders*` aktiv, **einschließlich `tenders.delivery` und `tenders.delivery.reconcile`**.
  - Global Mind und WeCombi: jeweils nur `offers.delivery.reconcile` aktiv.
- **Rollen und Mitgliedschaften:**
  - Rollen gibt es nur für Wenzel: 5 Rollen mit Rechten für Ausschreibungen (55), Kunden (5), Dokumente (5) und Angebote (5).
  - Mitgliedschaften: Wenzel 23 aktive von 24 mit 24 Rollenzuordnungen; Global Mind 4 aktive von 5, ohne Rollen; WeCombi keine.
- **Kundendaten:** `customer_tenant_relations` **ist vorhanden** und enthält 775 Wenzel-Zeilen bei 775 Kunden. Der Zahlungs-Rollout ist aktiv (`enabled=1`). Die Angabe „Tabellen fehlen produktiv“ aus `_manual/globalmind-live-test.md` (06.10.) ist damit überholt.
- **Datenbesitz:**
  - Angebote: 864, alle bei Mandant 1.
  - Ausschreibungen: 226 bei Mandant 1, **1 ohne Mandant (`tenant_id` NULL)**. Herkunft ungeklärt.
- **Migrationsprotokoll:**
  - `schema_migrations` endet bei `396` (10.10.2026). Für 397–476 gibt es keinen Eintrag.
  - Trotzdem existieren Tabellen späterer Migrationen, etwa `tenant_address_map_write_receipts` aus 462. Ein Teil der späteren Migrationen wurde also offenbar außerhalb des Migrationsprogramms ausgeführt.
  - Welche Migrationen nach 396 tatsächlich angewendet sind, ist **ungeklärt** und muss vor jeder neuen Migration geklärt werden. `php tools/migrate.php status` würde sie als ausstehend melden.
- **Dateiabgleich:** Alle 20 für Paket A relevanten Serverdateien sind mit dem lokalen Stand gleich, darunter `TenantDomain`, `TenantWorkspace`, `OfferReadMode`, `routes.php`, `SettingsNavigationCatalog` und beide `.htaccess`.

### 1.2 Zweite lesende Prüfung am 02.11.2026 um 15:10 (vom Nutzer ausgeführt)

- **Migrationen 397–476:** Alle 47 Migrationen mit erkennbarer Schemaänderung sind angewendet, darunter 461 und 462. Die 36 reinen Datenmigrationen (z. B. 475/476) lassen sich am Schema nicht prüfen; ihr Stand ist offen. Die Migrationen wurden laut Nutzer manuell über phpMyAdmin eingespielt. `schema_migrations` ist deshalb kein verlässlicher Nachweis für den Stand ab 397.
- **Ausschreibung 196 ohne Mandant:** „3rd party trucking Tender 2026/2027“, Kunde 33, angelegt von Benutzer 5 am 22.10.2026 um 11:15:30. Keine Einträge in `audit_logs`.
- **Code-Befund (lokal gelesen, servergleich laut 1.1):** `TenantTenderController::dispatch()` fällt bei `TENANT_TENDER_WORKFLOWS≠1` auf `TenderController` zurück (`app/Http/Controller/TenantTenderController.php:22-24`). Dessen `TenderWriteService::create()` speichert ohne `tenant_id` und ohne Mandanten-Schreibprotokoll (`app/Services/TenderWriteService.php:57`). Der Mandantenweg setzt dagegen immer `tenant_id` (`TenantTenderWorkspace.php:120`). Für den 22.10. ist eine produktiv veränderte `.env` dokumentiert (fehlendes `OFFER_SERVICE_GROUPS`, `APP_ENV=local`; korrigiert ab 13:14, `_manual/wenzel-produktionsmodus-bestellmail.md`). Ob `TENANT_TENDER_WORKFLOWS` um 11:15 fehlte, ist **nicht belegt**. Der Rückfallweg ist ein möglicher Entstehungsweg, keine festgestellte Ursache.
- **Folgerung für das Zielmodell:** Der Rückfall auf den bisherigen Weg (2.2 Fall 2 und Notabschaltung nach Entscheidung 9) darf keine Datensätze ohne Mandanten erzeugen. Bisherige Schreibwege müssen beim Anlegen den Bestandsmandanten setzen. Diese Lücke wird in A3 geschlossen und getestet.

## 2. Zielmodell

### 2.1 Fachbereichsfreigabe je Mandant

Neue additive Tabelle `tenant_area_releases(tenant_id, area, is_released, revision, updated_by, updated_at)` mit `area ∈ {customers, offers, tenders}`, dazu ein Protokoll `tenant_area_release_audit(tenant_id, area, actor_id, action, reason, before_json, after_json, occurred_at)`.

Gründe für eine eigene Tabelle statt `tenant_permission_scopes`: Scopes bleiben die feinere Rechtesteuerung, z. B. `tenders.delivery` aus, bis Mail bereit ist. Ein Fachbereichsschalter darf diese Einzelentscheidungen nicht überschreiben.

### 2.2 Entscheidung je Anfrage statt globalem Modus

`OfferReadMode::enabled()` (global) wird durch eine Prüfung **je Anfrage und aktuellem Arbeitsmandanten** ersetzt:

1. Fachbereich für den aktuellen Arbeitsmandanten freigegeben → Mandantenweg.
2. Nicht freigegeben und Arbeitsmandant = Bestandsmandant (`tenant_operation_primary`) → bisheriger Weg (heutiges Verhalten).
3. Sonst → gesperrt mit klarer Meldung. Ein anderer Mandant darf nie auf den bisherigen, nicht mandantengetrennten Weg fallen.

Damit bleibt Wenzel unverändert, solange Wenzel keine eigene Freigabe hat (Entscheidung 1). Kein Code verzweigt nach einem bestimmten Mandanten; der Bestandsmandant ist ein Datenwert.

### 2.3 Domains generisch

- Feste Zuordnung `DEDICATED_TENANTS` wird durch Daten ersetzt: `entry_domain` sowie eine Kennzeichnung „exklusive Domain“ je Mandant.
- Die feste Global-Mind-Sperre wird durch eine generische Sperre ersetzt: Eine exklusive Domain eines Mandanten ohne freigegebenen Arbeitsbereich liefert 503.
- Die statische `.htaccess`-Regel schützt heute auch statische Dateien und direkte PHP-Einstiege. Ihre Ablösung ist eine Betriebsentscheidung (siehe 5).

### 2.4 Einrichtung je Mandant

Die heutigen Installer setzen Primärmandant, Wenzel-Domain und Alleinbesitz voraus. Sie werden um einen mandantenneutralen Einrichtungsdienst ergänzt:

- legt Scopes deaktiviert an;
- legt Rollenstandards aus den vorhandenen Katalogen an (`TenantTenderRoleStandardCatalog` sowie die Angebots- und Kundenkataloge);
- erzeugt keine Mitgliedschaften und keine Datenzuordnung;
- ist idempotent und protokolliert.

Die bestehenden Wenzel-Werkzeuge bleiben unverändert, denn sie sind bereits ausgeführt.

### 2.5 Bestand beim Einführen

Die Migration legt für jeden Mandanten mit `access_enabled=1` und mindestens einem aktivierten `tenders*`-Scope die Freigabe `tenders` als freigegeben an. Das entspricht dem heutigen Produktivverhalten für Wenzel. `customers` und `offers` starten für alle Mandanten gesperrt; Wenzel nutzt dafür weiter den Bestandsweg nach 2.2, Fall 2.

## 3. Voraussetzungen je Freigabe (generisch, aus Code abgeleitet)

| Freigabe | Voraussetzungen |
| --- | --- |
| Arbeitsbereich | Stammdaten mit Kürzel und Name; mindestens eine aktive Mitgliedschaft; Einstiegsdomain hinterlegt (DNS/Zertifikat außerhalb der Anwendung, wird nur angezeigt) |
| Kundendaten | Arbeitsbereich frei; Tabellen aus Migration 396 vorhanden (`DatabaseSchema`); Rollenstandards für Kundenrechte vorhanden; bei Bestandsmandant: Übernahme der Kundenbeziehungswerte abgeschlossen |
| Angebote | Kundendaten frei; Nummernkreis `offers` eingerichtet; Rollen-/Aktionsrechte vorhanden; alle Angebotsrouten mit Mandantenweg (Paket C – bis dahin systemseitig gesperrt); bei Bestandsmandant: Übergänge OP-005 abgeschlossen |
| Ausschreibungen | Arbeitsbereich frei; Scopes `tenders*` und Rollenstandards vorhanden; Mail-Scopes bleiben bis zu einem gültigen Mailprofil gesperrt |

Die genauen technischen Prüfungen werden je Paket festgelegt und getestet. Fehlende Voraussetzungen werden auf der Seite einzeln benannt.

## 4. Sicherheit, Performance, Rückweg

- **Schreiben:** nur aktive globale Sysadmins (`SysadminAccess`, erneut in der Transaktion), signiertes Formular, CSRF und Versionsprüfung; Begründung ist Pflicht. Protokoll im selben Commit.
- **Lesen:** die Prüfung je Anfrage wird einmal je Request ermittelt. Kein requestübergreifender Cache, damit eine Sperre sofort wirkt.
- **Schema:** ausschließlich additive Migration; Schemaprüfungen nur über `DatabaseSchema`.
- **Rückweg:** Sperren über dieselbe Seite. Die Daten bleiben erhalten (Entscheidung 7).
- **Tests:** Sysadmin ohne Mitgliedschaft, normaler Benutzer, gesperrtes Konto, Rollenentzug, zwei Mandanten parallel, Bestandsmandant unverändert, fremder Mandant nie auf dem Bestandsweg.

## 5. Offene Nutzerentscheidungen

Beantwortet am 02.11.2026:

8. **Domainzugang „beides möglich“, je Mandant einstellbar:** Ein Mandant kann eine eigene exklusive Domain haben, auf der nur er erscheint. Diese Domain ist automatisch gesperrt, bis sein Arbeitsbereich freigeschaltet ist. Zusätzlich oder stattdessen kann er auf einer gemeinsamen Domain über den Kopfzeilenumschalter wählbar sein. Umsetzung: Domainzuordnungen je Mandant als Daten (mehrere Domains je Mandant, Kennzeichen exklusiv/gemeinsam). `entry_domain` bleibt die kanonische Domain für erzeugte Links. Die festen Einträge in `TenantDomain::DEDICATED_TENANTS`/`enforceSetupLock()` werden durch diese Daten ersetzt. Die statische `.htaccess`-Sperre bleibt bis zur Freischaltung des betroffenen Arbeitsbereichs bestehen; ihre Entfernung ist ein gesondert abzustimmender Uploadschritt.
9. **Globale .env-Schalter bleiben als Notabschaltung:** `TENANT_WORKSPACE_UI`, `TENANT_TENDER_WORKFLOWS` und `TENANT_OFFER_READS` schalten einen Bereich für alle Mandanten aus; der Bestandsmandant fällt dann auf den bisherigen Weg zurück. Im Normalbetrieb steuern die Mandantenfreigaben. Die Bindung an `APP_ENV=local` entfällt.

Weitere Entscheidungen vom 02.11.2026:

10. **Domainpflege:** Die heutigen festen Domainzuordnungen werden per Migration als Daten übernommen. Eine Pflegeoberfläche entsteht erst, wenn ein Mandant eine neue Domain braucht.
11. **Fest codierte Mandanten-Kürzel** werden je Paket verallgemeinert. Das Inventar steht in `fest-codierte-mandanten-2026-11-02.md`.
12. **Auslieferung:** A1 bis A3 werden gemeinsam als ein geprüftes Paket ausgeliefert.

Technische Folgerung aus dem Code: Die Domainsperre läuft heute in `app/bootstrap.php`, bevor `.env` und Datenbank verfügbar sind. Die datengetriebene Sperre läuft deshalb in `public/index.php` direkt nach `Env::load()`. Das ist eine zulässige technische Bootstrap-Ausnahme ohne Fachlogik und wird im CHANGELOG begründet. Der einzige PHP-Einstieg ist `public/index.php`; das Wurzel-`index.php` bindet ihn nur ein.

13. **Grundregel für Mandanten außer dem Bestandsmandanten:** Standardmäßig ist alles gesperrt. Erreichbar sind nur:
    - freigeschaltete Fachbereiche über ausdrücklich als mandantenfähig eingestufte Routen;
    - Grundfunktionen: Anmeldung, Zwei-Faktor, Profil, Mandantenwechsel, Mandanten-Startseite.

    Alle übrigen, nicht nach Mandanten getrennten Bereiche (Kunden, Leads, Umsatz, Dashboard, WeMail, Einstellungen …) sind gesperrt. Jede künftige Route muss ausdrücklich eingestuft werden. Für den Bestandsmandanten bleibt alles unverändert.
14. **Hinweis bei gesperrten Bereichen:** Eine normale Seite im gemeinsamen Layout. Sie hat Seitenkopf, Rücksprung über `page_back_action()` zur Mandanten-Startseite, einen Hinweis über `Ui::alert` und Status 403. Es entsteht keine neue Gestaltung.

**Sperrreihenfolge (abgeleitet aus Entscheidung 6):** Der Arbeitsbereich lässt sich erst sperren, wenn alle davon abhängigen Fachbereiche gesperrt sind. Kundendaten lassen sich erst sperren, wenn Angebote gesperrt sind.

## 6. Umsetzungsschritte

- **A1 – Freigaben verwalten (ohne Wirkung auf Abläufe):** additive Migration (Fachbereichsfreigaben, Protokoll, Domainzuordnungen), Freigabedienst mit Voraussetzungsprüfung, Einstellungsseite „Mandantenfreigaben“ samt Navigation; Übernahme des bestehenden Ausschreibungs- und Arbeitsbereichsstands. Routing und Domains bleiben unverändert.
- **A2 – Domains generisch:** `TenantDomain`/`TenantWorkspace`/`TenantLoginAccess` lesen die Domainzuordnungen; generische Sperre exklusiver Domains.
- **A3 – Wirkung je Anfrage:** `OfferReadMode`/`TenantTenderMode` werden durch die Prüfung nach 2.2 ersetzt (Notabschaltung nach 9). Mandantenneutraler Einrichtungsdienst (2.4).

Jeder Schritt wird lokal isoliert geprüft und zum Nutzerupload bereitgestellt; keine Freischaltung ohne ausdrückliche Freigabe.
