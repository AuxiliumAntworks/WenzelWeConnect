# Angebotsvorlagen je Mandant freischalten

Stand 26.11.2026 – lokal geprüft und im Projektordner bereitgestellt; nicht hochgeladen, Migration 551 nicht
ausgeführt, nicht produktiv abgenommen.

## Auftrag und Entscheidungen (26.11.2026)

In jeder Angebotsvorlage (`/system/settings/block-templates`) wird eingestellt, bei welchen Mandanten sie
ausgewählt werden kann.

| Punkt | Entscheidung |
| --- | --- |
| Mandantenumfang | gemeinsame Technik für alle Mandanten (generisch, kein mandantenspezifischer Code) |
| Bestand nach Migration | alle Vorlagen „Für alle Mandanten“ – Verhalten unverändert |
| Mechanik | Schalter „Für alle Mandanten (auch künftige)“; ist er aus, Einzelauswahl per Checkbox |
| Pflege | nur aktive globale Sysadmins (`SysadminAccess`, live in der Speichertransaktion); andere sehen die Freigabe nur lesend |
| Darstellung | Bereich „Freigegeben für Mandanten“ unter „Beschreibung“; in „Bestehende Vorlagen“ Zusatz „alle Mandanten“ bzw. „N Mandanten“ |
| Sysadmin im Angebot von Mandant X | sieht nur die für X freigegebenen Vorlagen (fachliche Eigenschaft, keine Berechtigung) |

## Technik

- Migration `551_offer_block_template_tenant_release.sql`: Spalte `offer_block_template_sets.all_tenants`
  (Standard 1) und Tabelle `offer_block_template_tenants (template_id, tenant_id)`. Additiv, wiederholbar,
  Bestandswerte unverändert.
- `App\Services\OfferBlockTemplateTenantRelease`: Prüfung, Listenfilter (eine Abfrage), Speichern mit
  Sysadmin-Prüfung und Mandantenprüfung. Vor Migration 551 gilt das bisherige Verhalten.
- Wirkung an allen Auswahl- und Anwendestellen:
  - Angebotsdetail „Vorlage laden“: bisheriger Weg (Bestandsmandant) und Mandantenpfad (`TenantOfferShowOverview`),
  - Anwenden ohne Leistungsgruppen (`OfferBlockActionService`) und mit Leistungsgruppen (`OfferServiceGroupService::loadTemplate`),
  - „Angebot aus Mail“: Vorlagenliste und Übernahme (`MailOfferTemplateService`, `MailOfferController`, `MailOfferDraftService`).
- Bereits in Angebote übernommene Vorlagen bleiben unverändert.
- Ältere offene Formulare ohne Freigabefeld lassen die Freigabe unverändert. Bearbeiter ohne Sysadmin-Rolle
  speichern Vorlagen wie bisher; eingeschleuste Freigabefelder werden abgelehnt.
- Leere Einzelauswahl: Feldfehler am Bereich (roter Rahmen, Meldung, Fokus auf den ersten Schalter), Eingaben bleiben erhalten.
- Änderungen der Freigabe werden als `offer.block_template.tenant_release_changed` protokolliert (vorher/nachher).
- Die Tabelle `tenant_offer_resource_grants` und `TenantOfferResources::GLOBAL_KINDS` sind unverändert; die neue
  Freigabe wirkt zusätzlich.

## Prüfungen (lokal, isolierte MariaDB)

- `tests/offer_block_template_tenant_release_mariadb_test.php`: 19 Prüfgruppen, bestanden. Abgedeckt sind die
  zweimal ausgeführte Migration, der Bestand „alle“, Sysadmin/Bearbeiter/inaktiver Sysadmin, Validierung,
  Filter, künftige Mandanten, Rollback, Löschen eines Mandanten, Mailkatalog, Angebotsdetail sowie über HTTP
  das Formular (Sysadmin, Fehler, alte Formulare, lesende Anzeige, eingeschleuste Felder, neue Vorlage).
- Bestandsregressionen bestanden: `offer_block_template_field_errors_mariadb_test`, `offer_block_template_*` (5),
  `offer_block_actions_new_structure_test`, `offer_service_groups_mariadb_test`, `mail_offer_definitions_test`,
  `tenant_offer_service_group_controller_test`, `tenant_offer_workflow_mariadb_test`, `composer check`.
- Sichtprüfung Desktop 1440 px und Mobil 390 px (Playwright): Zustände „alle“, Einzelauswahl, Fehler, eingeschränkte
  Vorlage mit langem Mandantennamen; kein horizontaler Überlauf; Fokus nach Fehler auf dem Schalter; Markierung
  verschwindet nach Korrektur. Bilder: `nachweise/vorlagen-mandantenfreigabe-20261126/`.

Nicht durchgeführt bzw. bereits ohne diese Änderung rot:
- `mail_offer_workflow_test`, `mail_offer_draft_mariadb_test`, `tenant_mail_offer_draft_mariadb_test` brauchen die
  Standardinstanz `/private/tmp/weconnect-mariadb-<UID>`; deren Datenverzeichnis ist beschädigt (Systemtabellen fehlen).
  Die Mail-Auswahl ist im neuen Test abgedeckt.
- `tenant_offer_show_overview_mariadb_test`, `tenant_offer_show_service_groups_mariadb_test`,
  `tenant_offer_service_groups_mariadb_test`: Der Test-Stub von `Database` kennt `currentPdo()` nicht
  (`OfferStatusService`, Stand 12.11.). Das gilt unabhängig von dieser Änderung.
- `monolith_growth_guard_test`: schon vorher rot (OfferStatusService, PDF-Views, Intermodal-Diagnose). Keine neue
  Route, keine Änderung an `public/index.php`.
- Zielsystemprüfung nach Upload offen.

## Upload

Manifest `vorlagen-mandantenfreigabe-upload.json`. Reihenfolge: Migration 551 einzeln ausführen (additiv, alter Code
ignoriert sie), dann Dateien hochladen. Umgekehrt ist es ebenfalls sicher: Ohne Migration verhält sich der neue
Code wie bisher, nur die Freigabefelder fehlen.
Sicherung: `../WeConnect-Sicherungen/20261126-vorlagen-mandantenfreigabe/`.

Abnahme nach Upload: `/system/settings/block-templates?edit=<id>` als Sysadmin öffnen, eine Vorlage auf einen
Mandanten einschränken, im Angebot eines anderen Mandanten prüfen, dass sie unter „Vorlage laden“ fehlt, und danach
wieder „Für alle Mandanten“ setzen. Das geht ohne Änderung an operativen Angeboten.
