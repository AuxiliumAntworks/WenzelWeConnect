# Mandantenfreigaben (Paket A1–A3)

Stand 02.11.2026, abends. **Vom Nutzer hochgeladen, Migrationen 477/478 vom Nutzer eingespielt.**
- **Lesende Nachprüfung (vom Nutzer ausgeführt):** alle 21 Laufzeitdateien hashgleich mit dem Manifest; Migrationsdaten wie erwartet; `weconnect.global-mind.at` liefert 503; Wenzel-Login liefert 200; keine Ausschreibung ohne Mandant.
- **Seite im Live-System:** auf dem Desktop durch ein Nutzer-Bildschirmfoto bestätigt.
- **Abnahme:** Am 02.11.2026 hat der Nutzer die Mobilansicht im Live-System und eine Funktionsprüfung von Ausschreibungs- und Angebotsablauf ohne Schreibaktion bestätigt. **Paket A ist damit produktiv abgenommen.**
- **Nachweise:** `nachweise/mandantenfreigaben-20261102/produktiv-*`. Konzept und Nutzerentscheidungen 1–14: `_docs/mandantenfaehigkeit/mandantenfreigaben-konzept-2026-11-02.md`.

## Zweck

Ein Mandant soll unabhängig von der Anzahl der Mandanten über Daten und protokollierte Freigaben betriebsbereit werden, ohne mandantenspezifischen Code. Das Paket schafft dafür die gemeinsame Grundlage:

- **A1 – Freigaben verwalten:** Neue Einstellungsseite „Mandantenfreigaben“ (`/system/settings/tenant-releases`), nur für aktive globale Sysadmins.
  - Inhalt je Mandant: Arbeitsbereich sowie Kundendaten, Angebote und Ausschreibungen.
  - Bei jedem Bereich stehen die erfüllten und fehlenden Voraussetzungen.
  - Freischalten und Sperren nur nach Bestätigung mit Pflichtbegründung. Das Protokoll wird im selben Schritt geschrieben, Sysadmin-Status und Version werden in der Transaktion erneut geprüft.
  - Sperrreihenfolge: Der Arbeitsbereich lässt sich erst sperren, wenn die Fachbereiche gesperrt sind; Kundendaten erst, wenn Angebote gesperrt sind.
- **A2 – Domains aus Daten:** Die bisher im Code festgelegten Zuordnungen von `wemail.wenzel-logistics.com`, `wemail.global-mind.at` und `weconnect.global-mind.at` stehen jetzt in der Tabelle `tenant_domains`, mit unverändertem Verhalten.
  - Eine eigene Domain mit dem Merkmal „erst mit Arbeitsbereich“ liefert für jeden Mandanten 503, bis sein Arbeitsbereich freigeschaltet ist.
  - Das Anmeldedesign auf der WeMail-Domain wird ebenfalls als Daten gesteuert.
- **A3 – Wirkung je Anfrage:**
  - Für den Bestandsmandanten (`tenant_operation_primary`, heute Wenzel) bleibt alles wie bisher.
  - Für jeden anderen Arbeitsmandanten gilt die Grundregel (Entscheidung 13): Erreichbar sind nur freigeschaltete Fachbereiche über ausdrücklich mandantenfähige Routen sowie die Grundfunktionen.
  - Grundfunktionen: Mandanten-Startseite und -wechsel, Abmelden, Profil, Ansichtseinstellungen, Gerätefreigabe, „Verbesserung vorschlagen“ (seit 25.11.2026; nur Anlage, die Verwaltung bleibt beim Bestandsmandanten), System-News lesen (seit 25.11.2026; Spalte auf der Mandanten-Startseite, `/system/news`, die Pflege bleibt beim Bestandsmandanten).
  - Alles andere zeigt eine Hinweisseite (403) im gemeinsamen Layout mit Rücksprung zur Mandanten-Startseite. `/system` führt zur Mandanten-Startseite.
  - `OfferReadMode` und `TenantTenderMode` werten die Freigaben des aktuellen Mandanten aus. `TENANT_OFFER_READS` und `TENANT_TENDER_WORKFLOWS` bleiben globale Notabschaltungen (Entscheidung 9).
  - Der bisherige Anlageweg für Ausschreibungen setzt den Bestandsmandanten, denn eine Ausschreibung ohne Mandant wie Nr. 196 darf nicht mehr entstehen.

**Was sich im Live-System für Wenzel ändert:** fachlich nichts.
- Migration 477 übernimmt den bestehenden Ausschreibungsbetrieb (Arbeitsbereich bereit, Scope `tenders` aktiv) als freigegeben.
- `TENANT_OFFER_READS` ist produktiv nicht gesetzt (lesend geprüft am 02.11.2026), Angebote und Kunden laufen weiter auf dem bisherigen Weg.
- Kundendaten und Angebote lassen sich auf der Seite noch nicht freischalten, weil die Voraussetzung „Mandantenweg für alle Funktionen umgesetzt“ bis zu den Paketen B und C bewusst nicht erfüllt ist.
- **Nachtrag 04.11.2026 (Paket C-I, siehe `angebote-mandanten-c1.md`):** Für weitere Mandanten ist der Angebotsweg bis PDF und Freigabe umgesetzt. Neue Freigabevoraussetzungen für Angebote: anbietendes Unternehmen und Angebotsvorlage für den Mandanten, Mandantendesign eingerichtet. Die Grundausstattung ergänzt Bereich/Richtlinie Angebote, Angebots-Rollenstandards und einen leeren Lagerlogistik-Katalog (nur fehlende Zeilen). Für Wenzel bleiben Kundendaten und Angebote gesperrt (`LEGACY_OWNER_PENDING`). Versand (PDF-/Link-/interne Mail, Kooperationsmail) bleibt für weitere Mandanten hinter dem neuen, standardmäßig ausgeschalteten Schalter `TENANT_OFFER_DELIVERY` gesperrt.

## Upload und Reihenfolge

Uploadliste mit SHA-256: [`mandantenfreigaben-upload.json`](mandantenfreigaben-upload.json).

1. **Sicherung:** Der Agent hat sie bereits angelegt, außerhalb des Projektordners unter `../WeConnect-Sicherungen/20261102-mandantenfreigaben/`. Sie enthält die 15 überschriebenen Dateien mit SHA-256 und Anleitung (`LIESMICH.md`). Herkunft ist Commit `cc1759be`; der lesende Serverabgleich vom 02.11.2026 hat bestätigt, dass alle 15 Dateien diesem Stand entsprechen (`nachweise/mandantenfreigaben-20261102/server-vergleich.txt`). Der Nutzer muss nichts sichern.
2. **Hochladen:** zuerst die sechs neuen Laufzeitdateien, dann die 15 geänderten. Der Code ist ohne die Migrationen sicher:
   - Fehlt `tenant_area_releases`, gibt es keinen Anfragekontext. Das Verhalten bleibt wie bisher, und die Seite meldet „Migration 477 fehlt“.
   - Fehlt `tenant_domains`, gelten die bisherigen festen Zuordnungen weiter (Übergangsbrücke in `TenantDomain`).
3. **Migration 477** (`_database/migrations/477_tenant_area_releases.sql`) und danach **Migration 478** (`478_tenant_domains.sql`) per phpMyAdmin einzeln einspielen. Beide sind ergänzend und wiederholbar. Prüfabfragen danach:
   ```sql
   SELECT tenant_id, area, is_released FROM tenant_area_releases;              -- erwartet: 1 / tenders / 1
   SELECT tenant_id, area, action FROM tenant_area_release_audit;              -- erwartet: 1 / tenders / migration
   SELECT domain, tenant_id, is_exclusive, requires_workspace, login_branding FROM tenant_domains ORDER BY domain;
   -- erwartet: weconnect.global-mind.at 2 1 1 0 · wemail.global-mind.at 2 1 0 1 · wemail.wenzel-logistics.com 1 1 0 0
   ```
4. **Danach prüfen:**
   - Seite normal neu laden und die Karte „Mandantenfreigaben“ in Einstellungen → Mandanten & Rechte öffnen, in Übersicht und Menü, auf Desktop und Mobil.
   - Bei Wenzel muss „Ausschreibungen: Freigeschaltet“ und „Kundendaten/Angebote: Bisheriger Weg“ stehen.
   - Den gewohnten Ausschreibungs- und Angebotsablauf öffnen, ohne Schreibtest.
   - `weconnect.global-mind.at` muss weiter 503 liefern.

Keine Freischaltung eines weiteren Mandanten ohne gesonderte ausdrückliche Freigabe.

## Rückweg

Die 15 Dateien aus `../WeConnect-Sicherungen/20261102-mandantenfreigaben/dateien/` gemeinsam hochladen und die 6 neuen Dateien entfernen. Die genauen Schritte stehen in der `LIESMICH.md` der Sicherung. Die neuen Tabellen können bleiben; der bisherige Code liest sie nicht. Es ist keine Datenbankrücksicherung nötig.

Wurde zwischenzeitlich ein Bereich gesperrt oder freigeschaltet, steht das im Protokoll `tenant_area_release_audit`. Die Werte in `app_tenants`/`tenant_workspace_releases` (Arbeitsbereich) wirken auch nach dem Rückweg weiter und sind dann über die Mandantenpflege bzw. per Protokoll nachvollziehbar.

## Bootstrap-Ausnahme

Die datengetriebene Domainsperre läuft in den vier Einstiegen, die `.env` laden: `public/index.php`, `public/admin/_direct_bootstrap.php`, `public/signatur/index.php` und `public/admin/bootstrap-test/index.php`. Sie steht jeweils direkt nach `Env::load()`.

Das ist eine technisch notwendige Änderung am frühen Bootstrap ohne Fachlogik, eine Zeile je Einstieg: In `app/bootstrap.php` ist die Datenbank noch nicht verfügbar. Die frühe, datenbankfreie Sperre von `weconnect.global-mind.at` in `app/bootstrap.php` und die `.htaccess`-Regel bleiben bis zur Freischaltung von Global Mind unverändert (Entscheidung 8).

## Prüfungen (lokal, isoliert)

- **Neue Tests (alle bestanden):**
  - `tenant_area_releases_mariadb_test.php`: Migration 477, Rechte, Rollenentzug in der Transaktion, Reihenfolge, Bestandsprüfungen, Protokoll, konstante Abfragezahl bei +2000 Datensätzen.
  - `tenant_domains_migration_mariadb_test.php`, `tenant_domain_data_test.php`: Übergangsbrücke, Sperre auf allen Ports, Freigabewirkung.
  - `tenant_area_boundary_test.php`: Grundregel, Hinweisseite, Weiterleitung, Notabschaltungen, lokaler Pilot.
  - `tender_legacy_create_tenant_test.php`.
  - `tenant_area_releases_browser_test.js`: 1440/390 px, Kopf mit genau einem Rücksprung, Reiter, Fehler am Feld mit `aria-invalid`, Speichern und Protokoll, kein seitlicher Überlauf, Karte in der Einstellungsübersicht, Hinweisseite, Mandantenwechsel zurück.
- **Bestandstests:** 185 Tests mit Bezug zu Router, Modi oder Anlageweg sowie 17 Domain-/Login-/Arbeitsbereichstests zeigen vorher und nachher denselben Exit-Code. Drei Testvorbereitungen haben nur Ladelisten und Fixture-Spalten ergänzt bekommen.
- **Schon vorher rot und unverändert:** `monolith_growth_guard_test.php` (PDF-Template-Regel in `styles.php`) und `router_declarative_permissions_test.php` (`/system/login/device-request`).
- **Statische Prüfungen:** `composer check` (Importe und PHP-Laufzeitrichtlinie) bestanden; Syntax aller Dateien geprüft.
- **Performance:** Abfrageprotokoll der lokalen MariaDB, angemeldeter Wenzel-Aufruf, je zwei Läufe:

  | Seite | Vorher | Nachher |
  |---|---|---|
  | `/system/customers` | 101 | 106 |
  | `/system/settings/offers` | 95 | 101 |
  | `/system/tenders` | 21 | 25 |

  Das sind +5 kleine Abfragen über Primärschlüssel bzw. Indizes (Benutzer, zwei innerhalb der Anfrage zwischengespeicherte Schema-Prüfungen, Arbeitsbereich, Freigaben). Die Seite „Mandantenfreigaben“ selbst hat eine feste Abfragezahl unabhängig von der Datenmenge.
- **Sichtprüfung:** Desktop und Mobil. Nachweise in `nachweise/mandantenfreigaben-20261102/`.

## Sicherheit / NIS2

- **Zugriffsschutz:** Sysadmin-Live-Prüfung (`SysadminAccess`) beim Lesen und erneut gesperrt in der Schreibtransaktion. Ansichtswechsel und Impersonation sind gesperrt.
- **Formularschutz:** CSRF, signiertes Formular mit Akteur/Mandant/Ziel/Version (1 h), Ablehnung nicht unterstützter Felder.
- **Protokollierung:** Ein Protokolleintrag mit Begründung im selben Commit.
- **Mandantentrennung:** Für andere Mandanten ist standardmäßig alles geschlossen. Neue Routen müssen ausdrücklich eingestuft werden.
- **Grenze:** Keine Konformitätsaussage zu NIS2; die betrieblichen Pflichten bleiben im Betriebshandbuch.

## Bekannte Grenzen und offene Punkte

- **Kunden und Angebote:** Weitere Mandanten können Angebote seit Paket C-I nutzen (bis PDF und Freigabe; Versand folgt). Für Wenzel bleiben beide Fachbereiche bis zur Wenzel-Umschaltung auf dem bisherigen Weg. Rollenstandards für weitere Mandanten legt der mandantenneutrale Einrichtungsdienst an; er ist noch offen.
- **Domainsperre für Global Mind:** Die feste Sperre (`bootstrap.php`, `.htaccess`) wird erst beim ausdrücklich freigegebenen Freischaltschritt von Global Mind entfernt. Eine Pflegeoberfläche für Domains entsteht erst bei Bedarf (Entscheidung 10).
- **Anmeldedesign im Fehlerfall:** Kann das Mandanten-Designprofil nicht geladen werden, zeigt die Anmeldeseite auf `wemail.global-mind.at` jetzt den hinterlegten Mandantennamen „GlobalMind“ statt des bisher fest codierten „Global Mind“. Im Normalbetrieb gibt es keinen Unterschied.
- **Lokale Logo-Darstellung:** Lokal fehlt im Global-Mind-Kontext das Logo, auch auf der unveränderten Mandanten-Startseite. Ursache ist der synthetische Bestand ohne Global-Mind-Design; das ist kein Teil dieses Pakets.
- **Ausschreibung 196:** Sie gehört Wenzel, ohne Protokolleintrag zur Zuordnung. Auf Nutzerentscheidung vom 02.11.2026 ist der Punkt erledigt; die Herkunft wird nicht weiter geklärt.
- **Fest codierte Mandanten-Kürzel:** Das Inventar steht in `_docs/mandantenfaehigkeit/fest-codierte-mandanten-2026-11-02.md` und wird je Paket abgearbeitet.
- **Produktive Abnahme:** Sie ist nach dem Upload offen.

## Gemeinsame Kataloge (Grundmandant GM-1, 25.11.2026)

- Gemeinsame Kataloge (u. a. Bausteine, Leistungen, Länder, Lademittel, Angebots-/Ausschreibungsstatus, Kundenarten, Leadstatus) sind in jedem Mandanten pflegbar, in dem der zugehörige Fachbereich freigegeben ist; Voraussetzung bleibt das bestehende globale Katalogrecht (z. B. `offers.blocks`, `offers.tariffs`). Liste und Zuordnung: `App\Tenancy\TenantBaseCatalog`.
- Änderungen wirken für alle Mandanten; die Seiten zeigen den Hinweis „Gemeinsamer Katalog“. Wer Katalogrechte vergibt, vergibt damit die Pflege für alle Mandanten.
- Abteilungen und Kontaktrollen bleiben für weitere Mandanten gesperrt (gemeinsame Seite mit der Ansprechpartnerverwaltung).
- Details: `_manual/grundmandant-gm1.md`.

## WeMail in allen Mandanten (26.11.2026)

- WeMail ist Grundfunktion in jedem Mandanten (eigene Microsoft-Postfächer). Folgeaktionen nur bei freigegebenem Fachbereich und aktivem Mandantenweg (`App\Tenancy\TenantWeMail`), sonst mit Schloss. Details: `_manual/wemail-mandanten-preiswartung.md`.

## Startwerte vom Grundmandanten (26.11.2026)

- Startwerte neuer Mandanten (und „Startwerte übernehmen“) kommen aus dem Grundmandanten (`tenant_base_values`, Migration 552): Angebotsvorlagen, Textvorlagen, Lagerlogistik, KV-Einleitung. Mailvorlagen und PDF-Design werden geerbt. Einrichtungsvorlage „Wenzel–Grundkonfiguration“ wird nicht mehr angeboten. Details: `_manual/grundmandant-gm2.md`.
