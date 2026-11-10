# Angebotsprüfung: fehlender Kunden-Ansprechpartner als Hinweis (10.11.2026)

## Auftrag

Nutzerauftrag 10.11.2026: Ist bei WeCombi „Kein Ansprechpartner“ angehakt, darf „Kunden-Ansprechpartner fehlt“ nur ein Hinweis sein, kein blockierender Punkt.

## Umsetzung

- Generisch je Mandant über die bestehende Einstellung „Angebote ohne Ansprechpartner erlauben“ (`offer_contact_optional`, Einstellungen → Nummernkreise/Startwerte). Kein Mandanten-Sondercode.
- Ist die Einstellung des Angebotsmandanten aktiv und das Angebot ohne Kunden-Ansprechpartner gespeichert, erscheint der Punkt gelb mit dem Text „Das Angebot ist ohne Ansprechpartner beim Kunden gespeichert.“ Aktion „Ansprechpartner wählen“ bleibt.
- Ohne Einstellung unverändert: Regelstufe aus den Prüfregeln (Standard rot).
- Mandantenpfad: `TenantOfferChecklist` liest die Einstellung des Mandanten und übergibt sie im Prüf-Snapshot. Altpfad (Wenzel ohne Mandantenlesemodus): Wert aus `offer_settings`.
- Produktiver Stand (lesend geprüft 10.11.2026): WeCombi `offer_contact_optional = 1`, Wenzel `0`.

## Prüfungen (lokal, isolierte Arbeitskopie und MariaDB)

- `tests/tenant_offer_checklist_mariadb_test.php`: 23 unveränderte Referenzvergleiche (ohne Einstellung identisch zum bisherigen Verhalten) plus neue Fälle: Snapshot strikt/optional, Zähler, Aktion, Altpfad ein/aus, Mandantenadapter ein/aus, keine globale PDO-Nutzung.
  - Hinweis: Die Testkette ist im unveränderten Basisstand bereits rot („Existing overview contract differs“, „Catalog projection differs“). Für den Nachweis wurden diese beiden vorbestehenden Assertions nur in den Arbeitskopien (Basis und Änderung) übersprungen; nicht Teil des Pakets.
- Weitere Angebotsansicht-/Guard-Tests, `composer check`, Grafik- und Designsystem-Prüfung: Ergebnis identisch zum Basisstand.

## Upload

Siehe `angebotspruefung-ansprechpartner-hinweis-upload.json` (3 Dateien, keine Migration, keine `.env`-Änderung). Sicherung: `../WeConnect-Sicherungen/20261110-angebotspruefung-ansprechpartner-hinweis/`.

## Offen

- Produktive Abnahme: WeCombi-Angebot ohne Ansprechpartner öffnen → Angebotsprüfung gelb, „0 blockierend“.
- Die neue Gestaltung der Angebotsprüfung ist ein eigenes Paket: `angebotspruefung-gestaltung.md`.
