# Preisanfragen im Mandantenweg (Paket C-II-b2)

Stand 06.11.2026: lokal isoliert geprüft, am 06.11.2026 hochgeladen, Migration 487 einzeln eingespielt, lesend nachgeprüft (24/24 Dateien und Migration hashgleich, Spalte/Index/Audittabelle vorhanden, 8 Bestandsanfragen unverändert, 20 Rechte) und vom Nutzer an Wenzels Preisanfragen abgenommen; Server-Syntax und Fehlerlog ohne Befund. Konzept, Entscheidungen W1 und W5–W7, Umsetzung und Prüfstand: `_docs/mandantenfaehigkeit/paket-c2b-spezialfunktionen-konzept-2026-11-05.md`.

## Wirkung

- **Weitere Mandanten** (nach Freischaltung ihrer Angebote): Tagespreis- und SPOT-Preisanfragen werden nutzbar. Jede Anfrage gehört einem Mandanten. Auswählbar und Empfänger sind nur Mitglieder des Mandanten mit der Mandantenrolle „Disponent“. Mails gehen über den Mailversand des Mandanten.
- **Rechte:** neue, separat vergebene Angebotsrechte „Preisanfragen ansehen“, „Preisanfrage stellen“, „Preisanfrage beantworten/ablehnen“. Pflege unter Mandanten & Rechte → Angebotsrechte, eigener Abschnitt „Preisanfragefunktionen“ mit Änderungshistorie. Rollenstandard: Administrator alles; Innendienst und Kundenbetreuer ansehen und stellen; Disponent ansehen und beantworten; Lesender Zugriff ansehen. Aktive globale Sysadmins haben immer Zugriff.
- **Wenzel (bisheriger Weg):** keine sichtbare Änderung. Preisanfragen anderer Mandanten sind in Wenzels Liste, Suche und Detailansicht nicht sichtbar. Bestehende Anfragen bleiben unverändert und gelten als Wenzel-Anfragen.

## Upload und Aktivierung

1. Uploadliste mit SHA-256: `angebote-preisanfragen-c2b2-upload.json`. Reihenfolge laut Liste (neue Klassen zuerst, `app/Http/routes.php` zuletzt).
2. Danach Migration **487** `_database/migrations/487_tenant_price_request_rights.sql` **einzeln** einspielen (Inhalt der Datei, z. B. über phpMyAdmin). **Nicht** `php tools/migrate.php migrate` verwenden: Die produktive `schema_migrations` führt nur Migrationen bis 180 (lesend geprüft 05.11.2026, prod-probe34); der Runner würde alle späteren erneut ausführen.
3. Die Migration ist additiv und wiederholbar: neue Spalte `spot_price_requests.tenant_id` (leer = Bestandsanfrage; produktiv 8 Anfragen, deren Inhalt unverändert bleibt), neue Audittabelle, Rollenstandards für bestehende Mandantenrollen (`INSERT IGNORE`; produktiv je 5 Rollen von Global Mind und Wenzel mit Angebots-Aktionsrichtlinie, 20 neue Einträge, bisher 0 Preisanfragerechte). Keine bestehenden Rechte oder Anfragen werden geändert.
4. Ohne Migration bleibt der bisherige Weg unverändert funktionsfähig; der Mandantenweg meldet „Preisanfragen sind im Mandantenbetrieb noch nicht eingerichtet“.

Rückweg: Dateien aus der Sicherung zurückspielen (`../WeConnect-Sicherungen/20261105-angebote-preisanfragen-c2b2/LIESMICH.md`). Spalte, Tabelle und eingetragene Rechte können bestehen bleiben; der bisherige Code ignoriert sie.

## Offene Punkte

- „Angebot aus Mail“ mit Preisanfrage-Vorbelegung bleibt im Mandantenweg gesperrt (folgt mit C-II-d).
- Arbeitsbereich-Verknüpfungen zeigen Preisanfragen weiterer Mandanten noch nicht an.
- Menüeintrag „Preisanfragen“ ist nicht an das Recht gebunden; ohne Recht antwortet die Seite mit „nicht freigegeben“.
- Zwei bestehende Browsertests (`price_request_conversation_list_browser_test.js`, `price_request_mail_format_browser_test.js`) sind bereits im Ausgangsstand rot.
