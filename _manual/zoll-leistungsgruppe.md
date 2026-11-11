# Angebotsprüfung: Zollbaustein je Leistungsgruppe und Prüfpunkt-Aktionen (10.11.2026)

## Anlass

In der Angebotsprüfung fügte „Baustein hinzufügen“ bei „Zollbaustein fehlt“ keinen Baustein ein.

**Ursache (belegt):** Produktiv ist `OFFER_SERVICE_GROUPS=1`. Die Prüfpunkt-Aktion sendete an
`/system/offers/load-block-group/`. Dieser alte Ladeweg leitet im Leistungsgruppenmodus ohne Änderung zurück
(`OfferBlockActionService::loadGroup`, Hinweis „Die Bausteinverwaltung wurde aktualisiert …“). Betroffen waren
alle Prüfpunkt-Aktionen „Baustein hinzufügen“ (Zoll, Pflichtkategorien, Tagespreisbedingungen, Kontaktbausteine).

## Nutzerentscheidungen 10.11.2026

- Alle Prüfpunkt-Aktionen werden behoben, nicht nur Zoll.
- Zoll wird je Leistungsgruppe geprüft: Jede Gruppe mit einer Relation außerhalb der EU braucht einen eigenen Zollbaustein.
  Der Zollbaustein darf deshalb mehrfach im Angebot vorkommen.
- Zielgruppe: Ist sie eindeutig, wird direkt eingefügt, sonst erscheint eine Auswahl.
- Katalogbaustein `customs.services` wird per Migration wiederholbar.

## Verhalten

- **Ohne Leistungsgruppen** (Bestandsangebote, Schalter aus): unverändert. Die Zollprüfung bleibt angebotsweit, und der alte Ladeweg wird weiter verwendet.
- **Mit Leistungsgruppen:**
  - Zoll: Je Gruppe mit Nicht-EU-Land (aus Destinationen, Tagespreiszeilen oder der Komplettladungs-Preisliste dieser Gruppe)
    ohne eigenen Zollbaustein erscheint ein blockierender Punkt „Zollbaustein fehlt: <Gruppe>“. Ein Klick fügt den Baustein
    direkt in diese Gruppe ein. Nicht-EU-Länder ohne Gruppenbezug (z. B. Angebotsorte) bleiben angebotsweit geprüft;
    dort erscheint eine Gruppenauswahl.
  - Andere Prüfpunkte: Angebotsweite (Basis-)Bausteine werden ohne Gruppe eingefügt. Gruppenpflichtige Bausteine gehen
    direkt in die einzige zulässige Gruppe. Gibt es mehrere, erscheint eine Auswahl. Ohne zulässige Gruppe verweist die
    Aktion auf den bestehenden Dialog „Leistungsgruppe anlegen“.
  - Schreibweg: `/system/offers/service-groups`, `action=load_block`, wie die Bausteinauswahl. Damit gelten dieselbe Angebotsversion,
    im Mandantenpfad der signierte Formularbezug, CSRF, Rechte, Sperre und Zuordnungsprüfung.
  - Pflichtfeldfehler der Gruppenauswahl laufen über die gemeinsame Fehlerbehandlung `offer-block-group-validation.js`
    (roter Rand, `aria-invalid`, Meldung am Feld, Fokus, auf derselben Seite).
- Kontaktbausteine: Wie bei der Bausteinauswahl im Leistungsgruppenmodus wird nur der angeforderte Baustein eingefügt.
  Die Kontakt-Unterbausteine legt dieser Weg nicht automatisch an; die Prüfung meldet sie anschließend einzeln.

## Dateien

`app/Services/OfferCustomsGroupCheck.php` (neu), `app/Services/OfferValidationService.php`,
`app/Views/OfferValidationGroupAction.php` (neu), `app/Views/offers/validation-panel.php`,
`public/assets/admin/offer-block-group-validation.js`, `public/assets/admin/admin-pro.css`,
`_database/migrations/497_customs_block_repeatable.sql`. Uploadliste: `zoll-leistungsgruppe-upload.json`.

## Prüfungen (lokal)

- `php tests/offer_customs_service_group_test.php`: Gruppenzuordnung der Nicht-EU-Länder, Zoll je Gruppe, angebotsweite Länder,
  Bestandsweg ohne Gruppen, deaktivierte Bausteine, Formular-Ausgabe (direkt, Auswahl, Basis, keine Gruppe), Kandidatenangaben, Migration.
- `php tests/offer_service_groups_mariadb_test.php` (isolierte MariaDB): zwei Zollbausteine in zwei Gruppen über `load_block`;
  ohne Gruppe abgelehnt. Die bestehenden Fälle sind unverändert grün.
- Migration 497 zweimal gegen die isolierte MariaDB ausgeführt: Nur `customs.services` wurde geändert. `tools/migrate.php --dry-run` wurde
  nicht ausgeführt, weil der Runner fest die Projekt-`.env` (Produktivzugang) lädt.
- `node tests/offer_validation_panel_browser_test.js` (Desktop 1280 px, Mobil 390 px): Formziel, Version, direkte Gruppe,
  Auswahl, Basis ohne Gruppe, kein Überlauf, 44-px-Ziele, Pflichtfeldfehler und das Entfernen der Markierung. Screenshots liegen unter
  `nachweise/zoll-leistungsgruppe-20261110/`.
- Regression: `offer_destination_group_choice_view_test`, `tenant_offer_service_group_controller_test`, `offer_service_group_markers_test`,
  `tenant_offer_workflow_mariadb_test`, `tenant_offer_service_group_form_mariadb_test` und `composer check` sind grün.
  `monolith_growth_guard_test` (styles.php), `router_declarative_permissions_test`/`tenant_route_policy_test` (keine DB) und
  `tenant_offer_show_service_groups_mariadb_test` sind im unveränderten HEAD-Stand gleich rot.

## Serverstand

Alle Dateien dieses Pakets lagen am 10.11.2026 zwischen 10:08 und 10:16 UTC hashgleich auf dem Server, ohne Upload durch den Agenten.
Auch die Wirkung von Migration 497 ist produktiv vorhanden (ID 43 `is_repeatable=1`, `updated_at` 10:15:42). Ein Eintrag in
`schema_migrations` fehlt. Die Herkunft ist ungeklärt (gleiches Muster wie frühere Synchronisierungen). Die Laufzeit auf Produktion ist nicht geprüft;
der Agent kann dort nur lesen. **Offen:** produktive Abnahme an einem Angebot mit Leistungsgruppen und Nicht-EU-Relation;
`php tools/migrate.php migrate` zum Nachtragen des Protokolleintrags (497 ist idempotent).
