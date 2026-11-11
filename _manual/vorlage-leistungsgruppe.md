# Vorlage laden: in vorhandene oder mit neuer Leistungsgruppe

Stand 10.11.2026: in isolierter Arbeitskopie umgesetzt, lokal mit synthetischen Daten geprüft, im Projektordner bereitgestellt. Nicht durch den Agenten hochgeladen, keine produktive Abnahme.

## Funktion (Nutzerentscheidungen 10.11.2026)

- Angebot → Kasten „Vorlage laden“ → „Vorlage einfügen“: Hat das Angebot bereits Leistungsgruppen (auch bisherige Logistikgruppen), öffnet sich der Dialog „Vorlage einfügen“ mit
  - **In vorhandene Leistungsgruppe einfügen** (vorausgewählt) und Auswahl genau einer vorhandenen Leistungsgruppe (Pflichtfeld, Kennzeichen wie in der Übersicht, z. B. „SG1 · Stückgut“). Alle Bausteine der Vorlage kommen in Vorlagenreihenfolge ans Ende dieser Gruppe.
  - **Mit neuer Leistungsgruppe einfügen**: bisheriges Verhalten, je Vorlagengruppe eine neue Leistungsgruppe.
- Vorhandene Bausteine werden nie ersetzt oder geändert. Bausteine, die in der Zielgruppe schon vorhanden sind, werden trotzdem erneut eingefügt (Entscheidung 10.11.2026).
- Passt ein Vorlagenbaustein nicht zur Leistungsart der gewählten Gruppe, wird **nichts** eingefügt; Meldung nennt Baustein und Gruppe.
- Ohne Leistungsgruppen im Angebot bleibt alles wie bisher (Browser-Bestätigung, neue Gruppen). Der Kasten „Vorlage laden“ ist optisch unverändert.
- Gilt für alle Mandanten (Wenzel-Weg und signierter Mandantenweg über `OfferServiceGroupService`).

## Technik

- `OfferServiceGroupService::loadTemplate()` liest `template_group_choice` (`new`/`existing`) und `group_id`. Fehlt die Auswahl (vor dem Update geöffnete Seiten), gilt das bisherige Verhalten. Neu: `loadTemplateIntoGroup()` – Zielprüfung wie „Baustein laden“ (`assertTargetAssignment`, auch Altgruppen), alle Prüfungen vor dem ersten Schreiben, eine Transaktion, ein Ereignis in `offer_service_group_events`. Keine zusätzlichen Abfragen je Baustein gegenüber dem bisherigen Laden.
- Dialog: `app/Views/offers/service-groups/template-choice.php`, `public/assets/admin/offer-template-group-choice.js` (Muster „Destinationen hinzufügen“). Feldfehler über das gemeinsame `offer-block-group-validation.js` (roter Rand, `aria-invalid`, Meldung am Feld, Fokus).
- Mandanten-Entwurf: `TenantOfferServiceGroupDraft` behält `template_group_choice` bei Fehlern.
- Keine Migration, keine `.env`-Änderung, keine Routenänderung.

## Prüfnachweise (lokal, synthetische Daten)

- `tests/offer_service_groups_mariadb_test.php` mit `tests/support/offer_template_into_group_cases.php` (MariaDB 10.11, isolierte Instanz): Einfügen in vorhandene Gruppe und Altgruppe, Reihenfolge, Wiederholung, unpassende/fehlende/fremde Ziele atomar ohne Ereignis, Rechte, „neu“ und alte Formulare unverändert.
- `tests/offer_template_group_choice_view_test.php`: Sichtbarkeit (Wenzel/Mandant/ohne Gruppen/gesperrt), Pflichtfeld, Kennzeichen, Asset-Hash, Kopf-Rücksprung, Entwurf; mit `GROUP_OVERVIEW_BASELINE_ROOT` übriger Markup unverändert.
- `tests/offer_template_group_choice_browser_test.js` (Playwright, 1440 und 390 px): Dialog, Feldfehler, Absenden mit Auswahl, Abbrechen, Mandantensignatur, ohne Gruppen unverändert, kein Überlauf. Screenshots: `_manual/nachweise/vorlage-leistungsgruppe-20261110/`.
- Regression (Basis vs. Arbeitskopie identisch): 28 angrenzende Tests; rot bereits im unveränderten Stand: monolith_growth_guard, router_declarative_permissions/tenant_route_policy (benötigen DB), offer_block_overview, offer_multiple_dispatchers, tenant_offer_group_overview(+browser), tenant_offer_service_group(_recovery)_browser, offer_block_picker_label_browser.

## Upload

Nur gemeinsam mit oder nach dem Paket **„Zwischenblatt“** hochladen: `app/Views/offers/show.php` enthält beide Änderungen (die Zwischenblatt-Prüfsumme in `zwischenblatt-upload.json` ist dadurch überholt; maßgeblich ist `vorlage-leistungsgruppe-upload.json`). Uploadliste und Reihenfolge: `vorlage-leistungsgruppe-upload.json`. Sicherung: `../WeConnect-Sicherungen/20261110-vorlage-leistungsgruppe/`.

## Offene Punkte

- Produktive Abnahme nach Upload (Angebot mit Leistungsgruppen: Dialog, Einfügen in Gruppe, PDF-Reihenfolge).
- Vorauswahl „In vorhandene Leistungsgruppe einfügen“ folgt dem Destinationen-Dialog; bei Wunsch auf keine Vorauswahl umstellbar.
