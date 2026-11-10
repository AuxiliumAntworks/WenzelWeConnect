# Benutzerliste: Spalte „Mandant“

Nutzerauftrag 10.11.2026. Die Benutzerliste `/system/users` zeigt jetzt den zugeordneten Mandanten in einer eigenen Spalte nach „Benutzer“.

## Entscheidungen (10.11.2026)

- Eigene, sortierbare Spalte „Mandant“ nach „Benutzer“.
- Inhalt: aktiver Mandant und darunter die Rolle in diesem Mandanten (Mandantenrolle, nicht die globalen Rollen der Spalte „Rollen“).
- Sonderfälle: Benutzer ohne aktiven Mandanten erhalten das gelbe Badge „Kein Mandant“. Globale Sysadmins (Rollencode `sysadmin`) erhalten „Alle Mandanten (Sysadmin)“ und, falls gespeichert, „Standard: <Mandant>“ (Login-Standard aus `user_tenant_preferences`).

## Technik

- `App\Services\UserTenantFilter::assignments()` lädt alle aktiven Mitgliedschaften mit Mandantenrollen in einer Abfrage und die Login-Standards in einer zweiten, nicht pro Zeile. Rollen anderer Mandanten werden über `r.tenant_id = m.tenant_id` ausgeschlossen. Gesperrte Mitgliedschaften erscheinen nicht.
- Die Spalte erscheint nur, wenn die Mandantentabellen vorhanden sind (gleiche Bedingung wie der Filter „Mandant“). Ohne Rollen-/Präferenztabellen nur der Mandantenname.
- Ausführungsplan auf Produktion (lesend, 10.11.2026): Indexzugriffe (`idx_membership_tenant`, `PRIMARY`), `app_tenants` mit 3 Zeilen vollständig gelesen; 27 Ergebniszeilen.
- Keine Migration, keine `.env`-Änderung, keine Rechteänderung. Sichtbarkeit der Liste weiterhin `users.manage`.

## Prüfungen

- `php tests/user_list_tenant_filter_test.php` (erweitert: Rollen, fremde Mandantenrolle, gesperrte Mitgliedschaft, Login-Standard, fehlende Tabellen), `php tests/user_administration_services_test.php`, `composer check`, `php -l`: bestanden.
- `php tests/monolith_growth_guard_test.php`: rot wegen `app/Views/offers/pdf/styles.php` – bekannter Ausgangszustand, unabhängig von dieser Änderung.
- Browser (isolierte Kopie mit synthetischen Mandantendaten, Port 8089, danach entfernt): Desktop 1440 px und Mobil 390 px; langer Mandantenname bricht um, mehrere Mandantenrollen, „Kein Mandant“, Sysadmin mit Standard, Sortierung der Spalte, kein Seitenüberlauf. Vergleich mit dem Stand ohne Spalte: Mobil bleibt die Tabelle wie bisher innerhalb der Karte waagerecht scrollbar (bestehende Darstellung, nicht als Karten – Abweichung zu `_docs/grafik-und-designregeln.md` „Tabellen und Listen“ bestand schon vorher und ist nicht Teil dieses Auftrags).

## Stand

Die Dateien waren am 10.11.2026 zwischen 07:08 und 07:14 UTC bereits auf dem Server (Hash = lokaler Stand, Server-mtime = Speicherzeit), ohne Upload durch den Agenten – erneut die ungeklärte automatische Synchronisierung. Zwischen 07:08 und 07:14 UTC liefen kurz Zwischenstände (Controller/Service neu, Ansicht noch alt bzw. mit vorläufigem Sortierwert); beide waren syntaktisch gültig. Produktive Sichtabnahme durch den Nutzer offen.

Sicherung: `../WeConnect-Sicherungen/20261110-benutzerliste-mandant/` (SHA256SUMS, README mit Rücksicherung).
