# Angebotsstatus „Vorbereitet“ (prepared) und einstellbare Bearbeitungssperre

Nutzerauftrag 12.11.2026: neuer Angebotsstatus `prepared` (Sortierung 11). Das Angebot bleibt bearbeitbar, der Status dient nur der Übersicht. Zusätzlich lässt sich unter `/system/settings/offer-statuses` je Status einstellen, ob er die Bearbeitung des Angebots sperrt.

## Entscheidungen (12.11.2026)

| Frage | Entscheidung |
| --- | --- |
| Bedeutung der „11“, Bezeichnung | Sortierung 11 (zwischen Entwurf 10 und Angelegt 20). Standardbezeichnung „Vorbereitet“; die produktiv bereits angelegte Zeile heißt „In Vorbereitung“ und bleibt unverändert. |
| Mandanten | Alle Mandanten (gemeinsame Tabelle `offer_statuses`), Wenzel- und Mandantenpfad; im Mandantenpfad in die vorbereitende Statusauswahl aufgenommen. |
| Fachverhalten | Wie „Angelegt“: Freigabe anforderbar, direkt versendbar (Mandantenversand), Freigaben bleiben unberührt. |
| Dashboard „offene Angebote“ | Wird mitgezählt (wie Entwurf; „Angelegt“ bleibt ausgenommen). |
| Standardfarbe | Hellgrau `#d1d5db` (Standard für nicht zugeordnete Status, keine Codeänderung). |
| Sperrschalter: Startwerte | Bisheriges Verhalten: Entwurf, Vorbereitet, Kalkulation, In Prüfung nicht gesperrt; alle übrigen gesperrt. |
| Sperrschalter: Spalte | „Gesperrt“ nach „Final“; Hinweistext ergänzt um „Gesperrte Stati verhindern die Bearbeitung des Angebots.“ |
| Versandsperre | Bleibt unabhängig vom Schalter: übermittelte Angebote bleiben bis zur bisherigen Entsperrung gesperrt. Wechsel von gesperrtem zu ungesperrtem Status setzt die Freigabe wie bisher zurück (jetzt nach Einstellung). |
| Sperrschalter: Mandanten | Eine Einstellung je Status für alle Mandanten. |

## Befund vor der Umsetzung (produktiv, lesend 12.11.2026)

- `offer_statuses` enthielt bereits `prepared` / „In Vorbereitung“ / Sortierung 11 (angelegt 12:24:23 über die Einstellungsseite).
- Die Spalte `offers.status` ist ein ENUM ohne `prepared`; der Server läuft ohne Strict-Mode. Ein Statuswechsel auf „In Vorbereitung“ speicherte deshalb einen **leeren Status** und sperrte das Angebot (Audit: Angebot 862, 12:24–12:29, Benutzer 15). Angebot 862 wurde danach auf „Entwurf“ zurückgesetzt; zum Prüfzeitpunkt hatte kein Angebot einen leeren Status.
- Gleiches gilt für jeden in den Einstellungen neu angelegten Status außerhalb des ENUM (produktiv z. B. `not_offered` „Nicht angeboten“). Nicht Teil dieses Auftrags – offen, siehe unten.

## Umsetzung

- Migration `504_offer_status_prepared_edit_lock.sql`: ENUM um `prepared` (am Ende, INSTANT), Spalte `offer_statuses.is_edit_locked TINYINT(1) NULL` (NULL = bisheriges Verhalten), Statuszeile `prepared` nur falls fehlend. Keine Bestandszeile wird geändert.
- `OfferStatusService::isEditLocked()` liest die Sperrwerte einmal je Request und Verbindung (eine Abfrage) aus `offer_statuses`; ohne Migration oder ohne gespeicherten Wert gilt die bisherige feste Liste plus `prepared`. Ohne übergebene Verbindung nur eine bereits geöffnete gemeinsame Verbindung (`Database::currentPdo()`), kein Verbindungsaufbau. Die Statuswechsel (Wenzel- und Mandantenpfad) lesen die Werte vor der Schreibtransaktion.
- Einstellungsseite: Spalte „Gesperrt“ erscheint erst nach Migration 504; Speichern schreibt den Schalter nur mit Formularkennung `is_edit_locked_present` (ältere offene Formulare lassen Werte unverändert). Neue Statuszeilen sind standardmäßig gesperrt (wie bisher für unbekannte Status).
- `prepared` ergänzt in: Freigabeanforderung (`OfferApprovalService`), Mandantenversand und Kundenlink (`TenantOfferDelivery`, `TenantOfferPublicLinkDelivery`), Dashboard „offene Angebote“, Angebotsstatistik (Bucket „offen“), vorbereitende Statusauswahl im Mandantenpfad (`TenantOfferStatus`, Bezeichnung jetzt aus den Statuseinstellungen), Standardstatus und Schlüsselzuordnung.
- Sperrgrund-Text benennt auch Status außerhalb der bisherigen Liste mit ihrer Standardbezeichnung.

## Prüfungen (lokal, Arbeitskopie)

- Neuer Test `tests/offer_status_edit_lock_mariadb_test.php` (isolierte MariaDB, produktiver sql_mode und Produktivschema): Reproduktion des Leerstatus vor Migration, Migration zweifach, vorhandene Zeile unverändert, Defaults, Speichern/Cache-Invalidierung, Formular ohne Schalter, Sperrgrund, eine Abfrage je Verbindung.
- `MigrationRunner::migrateSelected` mit 3000 synthetischen Angeboten: Dry-Run, Lauf 94 ms, zweiter Lauf leer, direkte Wiederholung, Bestand unverändert, beide ALTER mit `ALGORITHM=INSTANT` möglich (`nachweise/angebotsstatus-vorbereitet-20261112/migration-runner.txt`).
- 24 betroffene Bestandstests gegen Ausgangsstand verglichen: identische Ergebnisse; zwei Tests bewusst angepasst (16 statt 15 Standardstatus; Testtabelle mit `label`). Im Ausgangsstand bereits rot: `offer_accepted_resend_view`, `offer_status_workflows`, `tenant_lookup_reporting_mariadb`, `monolith_growth_guard`, `router_declarative_permissions`, `tenant_route_policy` (`tests.txt`).
- Einstellungsansicht mit echter View und Layout-CSS gerendert, Desktop 1440 und Mobil 390 vor/nach (Screenshots im Nachweisordner). Vor Migration Markup identisch zum Bestand. Kein horizontales Scrollen der Seite. Bestandsmangel unverändert: mobil brechen die Spaltenköpfe buchstabenweise um, die Tabelle scrollt im Rahmen.

## Nicht geprüft / offen

- Keine Prüfung über die vollständige lokale Webanwendung (Login, Layout-Navigation); Darstellung nur über die gerenderte View.
- Produktive Abnahme nach Upload und Migration offen.
- Produktiv sind nur 16 Einträge in `schema_migrations`: `php tools/migrate.php migrate` würde zahlreiche ältere Dateien als offen ansehen. Vor `migrate` den Dry-Run prüfen.
- Offen (nicht beauftragt): In den Einstellungen neu angelegte Status ohne passenden ENUM-Wert (z. B. `not_offered`) erzeugen beim Statuswechsel weiterhin einen leeren Status. Lösungsvorschlag gesondert abstimmen.
