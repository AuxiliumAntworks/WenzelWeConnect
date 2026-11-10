# Baustein laden in bisherige Logistikgruppe

Stand: 09.11.2026.

## Fehler

Angebot 658: Die Gruppe „Logistik-Leistungen“ ließ sich unter „Baustein laden → Leistungsgruppe“ nicht auswählen. Ursache (Produktivdaten lesend geprüft): Instanz 9019 ist eine bisherige Überschrift `logistics.services` ohne Leistungsart (`service_group_kind = NULL`). Die Auswahl und der Server (`loadBlock`) akzeptierten nur benannte Leistungsgruppen. Beim Ziehen und bei „Gruppe zuordnen“ ist die bisherige Gruppe seit 08.10.2026 als Ziel erlaubt (Nutzerentscheidung, `angebotsbausteine-in-bestandsgruppe-ziehen.md`).

## Änderung

Nutzerentscheidung 09.11.2026: gilt für beide Auswahlen.

- „Baustein laden → Leistungsgruppe“ und der Dialog „Destinationen hinzufügen → Bestehende Leistungsgruppe“ bieten aktive bisherige Logistikgruppen an, vor den benannten Gruppen (wie im Dokument).
- Server: gleiche Zielregel wie „Gruppe zuordnen“ (`OfferServiceGroupPolicy::assertTargetAssignment`). Benannte Gruppen weiter mit Leistungsartprüfung; bisherige Gruppen für alle Bausteine außer Basis und Gruppen. Normale Bausteine oder fremde IDs als Ziel werden abgelehnt.
- Die bisherige Gruppe bleibt unverändert (keine Leistungsart, Titel, Text, Kinder). Der neue Baustein erhält dieselbe ausdrückliche Zuordnung wie beim Ziehen.
- Keine Layout-, Beschriftungs- oder Ablaufänderung. Nur der Inhalt der vorhandenen Auswahllisten ändert sich. JS-Version über den bestehenden `hash_file`-Mechanismus.

## Dateien

Siehe `leistungsgruppe-altgruppe-laden-upload.json`. Keine Migration, kein Flag.

## Prüfungen (lokal, synthetisch)

- `offer_service_groups_mariadb_test.php` und `offer_destination_group_choice_mariadb_test.php` mit neuen Fällen: Zielliste, Laden in Altgruppe, unveränderte Bestandszeilen, Ablehnung von Gruppenbaustein/normalem Baustein/fremder ID, Benutzer ohne Recht und gesperrtes Konto ohne Schreibwirkung; Destination wiederholt in Altgruppe mit Auswahl „bestehend“, unpassende benannte Gruppe abgelehnt. Gegenprobe: der alte Servercode scheitert mit „Leistungsgruppe nicht gefunden.“
- Weiter grün: Destinationen-View, Gruppenkürzel, Strukturreihenfolge, Gruppen-PDF, Mandanten-Controller/-Übergang/-Formular/-Altgruppenentfernung, Angebotslisten, Altgruppen-Ziehen (PHP und JS).
- Browser (lokale Vorschau, Chrome): Auswahl, Speichern, Neuladen bei 1440 und 390 px; Darstellung unverändert.
- Nicht grün, unabhängig von diesem Paket: `monolith_growth_guard_test.php` (meldet `app/Views/offers/pdf/styles.php`), `tenant_offer_service_group_legacy_view_test.php` (benötigt Baseline-Pfad).
- Testfixture `tests/support/offer_legacy_group_drag_page.php` um die inzwischen von `show.php` benötigten Variablen ergänzt (nur Test).

## Bereitstellung

Die Dateien waren um 08:33–08:34 UTC ohne Agentenupload bereits auf dem Server (Hash gleich lokal). Ursache der Synchronisierung ungeklärt. Produktive Abnahme in Angebot 658 offen; keine Schreibtests auf operativen Angeboten. Sicherung und Rückweg: `../WeConnect-Sicherungen/20261109-leistungsgruppe-altgruppe-laden/`.
