# WeCombi: Angebotsstatus ändern im Mandantenbetrieb (10.11.2026)

## Fehlerbild und festgestellte Ursache
In WeCombi (Mandant 3, Bereich „Angebote“ freigegeben, `TENANT_OFFER_READS=1`) endete „Status ändern“ auf der Angebotsdetailseite mit 403 „Mandantenbezogene Statusänderungen sind nicht freigegeben.“
- Die Detailseite (`app/Views/offers/show.php`) sendet das bestehende Formular (`offer_id`, `status`, ggf. `rejection_reason_id`/`rejection_note`) an `/system/offers/status-update`.
- Im Mandantenbetrieb verarbeitete `TenantOfferStatusController` dort nur das signierte Pilotformular und verlangte `TENANT_OFFER_STATUS_WRITES=1` (Server: nicht gesetzt). Das Setzen des Schalters hätte nicht geholfen: der Pilotweg lehnt `offer_id` ab und kennt nur Entwurf/Angelegt/In Prüfung.
- Wenzel ist nicht betroffen (keine Bereichsfreigabe „Angebote“ → bisheriger Ablauf).

## Umsetzung (Nutzerentscheidung 10.11.2026: „Status voll anschließen“)
- Neu `App\Tenancy\TenantOfferStatusTransition`: fachlich identisch mit `OfferStatusTransitionService` (alle aktiven Status des gemeinsamen Katalogs, Ablehnungsgrund Pflicht/aktiv, Notiz max. 4000 Zeichen, Ablehnungsfelder leeren, Freigabe-Reset beim Wiederöffnen inkl. `offer_approvals` dieses Angebots, PDF-Originalstand bei erstmals „Gesendet“, Audit `offer.status.changed`).
- Zusätzlich: Mandanten-/Objekt-/Aktionsrecht `view` + `status.change` (inkl. Sysadmin-Regel, Kontoaktivität, Mitgliedschaft, Arbeitsbereichsfreigabe) in der SERIALIZABLE-Schreibtransaktion; Update nur mit `tenant_id`, nicht ausgeblendet und unveränderter `tenant_status_revision`; Zeile in `tenant_offer_status_audit` atomar. PDF-Archiv über `TenantOfferPdfOutput` (Recht `pdf.open`) und `TenantOfferArchiveWriter`; Archivfehler lassen den Statuswechsel bestehen und zeigen den bestehenden Hinweis (wie bisher).
- `TenantOfferStatusController`: Formulare mit `offer_id` → neuer Ablauf (wie bisher `offers.edit` erforderlich, CSRF, kein Ansichtswechsel, nur bekannte Felder). Signiertes Pilotformular und Schalter `TENANT_OFFER_STATUS_WRITES` unverändert. Außerhalb des Mandantenbetriebs weiter `OfferController::statusUpdate()`.
- Keine Oberflächen-, Text- oder Layoutänderung; Hinweise/Rücksprünge (`status_saved`, `status_error`, Ablehnungs-Modal, `pdf_archived`/`pdf_archive_error`) wie bisher, mit `tenant=`-Parameter.
- Keine Migration, keine `.env`-Änderung. Benötigte Spalten auf dem Server lesend geprüft (16/16 vorhanden, Migration 014 aktiv).

## Prüfungen (lokal)
- `php tests/tenant_offer_full_status_mariadb_test.php` (isolierte MariaDB): Gleichheit mit dem bisherigen Ablauf für Gesendet/Archiv, Wiederöffnen/Freigabe-Reset, Ablehnung; Katalog; Mandanten-/Objekt-/Aktionsrechte, gesperrtes Konto, Mitgliedschaft, Rollenentzug, Arbeitsbereich; Sysadmin ohne Mitgliedschaft; Archivfehler; Audit-Rollback – bestanden.
- `php tests/tenant_offer_status_controller_test.php` – bestanden.
- Bestanden: `tenant_offer_workflow_mariadb_test.php`, `tenant_offer_status_mariadb_test.php`, `tenant_offer_operational_*`, `composer check`.
- Bereits im Ausgangsstand rot, unabhängig von dieser Änderung: `monolith_growth_guard_test.php` (`app/Views/offers/pdf/styles.php`), `router_declarative_permissions_test.php` und `tenant_route_policy_test.php` (DB-Verbindung beim Laden von `routes.php:613`), `offer_status_workflows_test.php` (Einstellungsteil vor dem Statusteil).
- Nicht durchgeführt: Browserlauf in der lokalen Webkopie (läuft derzeit im bisherigen Modus und wird parallel genutzt).

## Stand
Beide Dateien waren durch die ungeklärte automatische Synchronisierung bereits wenige Sekunden nach dem Speichern auf dem Server (hashgleich mit dem Endstand). Nicht durch den Agenten hochgeladen. Produktive Abnahme offen: Statuswechsel an einem WeCombi-Angebot durch den Nutzer.

## Rückweg
Sicherung `/Users/wernermoritz/WeConnect-Sicherungen/wecombi-angebotsstatus-20261110/`: Controller zurückspielen; die neue Klasse wird dann nicht mehr aufgerufen. Durchgeführte Statuswechsel/Archiv-PDFs bleiben gültig.
