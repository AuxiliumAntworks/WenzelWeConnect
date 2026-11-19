# Angebote C-II-d D8: „Kundenbetreuer übernehmen“ je Mandant

Stand 12.11.2026: **lokal geprüft und im Projektordner bereitgestellt.** Produktiv abgenommen ist noch nichts.
Grundlage: Konzept `_docs/mandantenfaehigkeit/paket-c2d-uebriges-konzept-2026-11-12.md`, Entscheidungen D1 und D8 (Nutzer, 12.11.2026).

## Ausgangslage (lesend geprüft am 12.11.2026)

Die Aktion „Kundenbetreuer übernehmen“ in der Wenzel-Angebotsliste unter „Verwalten“ ordnete **allen** Angeboten ohne aktiven Kundenbetreuer den Standard-Kundenbetreuer aus `customers` zu, über alle Mandanten hinweg.

Produktiv waren davon 189 Wenzel-Angebote und alle 20 WeCombi-Angebote betroffen.

## Wirkung

- **Wenzel-Weg (ohne Angebotsmodus):** Die Aktion wirkt nur noch auf Angebote des Bestandsmandanten. Sie bleibt dabei unverändert: gleiche Quelle (`customers.default_sales_contact_id`), gleiche Prüfungen, gleiche Meldung.
- **Mandantenpfad (Angebotsmodus):** Die Aktion wirkt auf Angebote des Arbeitsmandanten, die der Benutzer mit der Aktion „Standard-Kundenbetreuer gesammelt zuordnen“ (`sales_defaults.apply`) bearbeiten darf.
  - **Quelle des Kundenbetreuers:** Für den Bestandsmandanten bleibt es `customers`, für weitere Mandanten ist es die eigene Kundenbeziehung (`customer_tenant_relations`).
  - Zugeordnet werden nur aktive Kundenbetreuer, die für den Mandanten freigegeben sind; alle anderen zählen als „ohne gültigen Standard“.
  - Die Zuordnung pflegt auch den Lesefilter (`tenant_offer_assignments`) und schreibt je Angebot einen Eintrag in `tenant_offer_workflow_audit` (`sales_defaults`).
  - Konto, Mandantenzugang, Sysadmin-Regel und Aktionsrecht werden in der Schreibtransaktion geprüft.
- **Mandantenliste:** „Verwalten“ mit „Kundenbetreuer übernehmen“ erscheint nur, wenn beides vorliegt: das bisherige Zuordnungsrecht (`SalesAssignmentPolicy`) und das Mandanten-Aktionsrecht. „Papierkorb“, „Einstellungen“ und „Änderungsanforderungen“ erscheinen dort weiterhin nicht. Die Erfolgsmeldung wird auch im Mandantenpfad angezeigt.

## Prüfung (lokal, isolierte Arbeitskopie, synthetische Daten)

- **Neuer Test `tests/tenant_offer_sales_defaults_mariadb_test.php`:** im Ausgangsstand rot, im neuen Stand grün. Er läuft in einer eigenen Datenbank der isolierten MariaDB und deckt ab:
  - ohne Aktionsrecht keine Schreibvorgänge;
  - Wenzel nur im eigenen Objektumfang;
  - bereits vorhandener Kundenbetreuer bleibt;
  - weiterer Mandant mit eigenem Standardwert, nie mit dem Wenzel-Wert;
  - zweiter Lauf ohne Wirkung;
  - Kontakt eines anderen Mandanten wird nicht zugeordnet;
  - Sysadmin ohne Mitgliedschaft erlaubt, gesperrtes Konto abgewiesen;
  - Wenzel-Weg nur für Wenzel-Angebote.
- **Regression:** 22 betroffene Tests liefen in beiden Ständen. Die Ergebnisse sind gleich, bis auf `offer_default_sales_backfill_test.php`: Dessen Quelltexterwartung an die Route wurde an die neue Struktur angepasst, danach ist er grün. Bereits im Ausgangsstand rot: `mobile_offer_customer_lists_test` und `tenant_offer_approval_read_controller_test`.
- **Darstellung:** Die Angebotsliste wurde für Wenzel alt und neu mit gleichen Daten gerendert; sie ist bis auf Sicherheitstokens und Uhrzeit identisch. WeCombi wurde mit und ohne Aktionsrecht geprüft. Sichtprüfung bei 1440 px und 390 px, ohne Querscrollen.
- **Bestehende Abweichung (nicht geändert):** Auf Mobilgeräten bricht „Kundenbetreuer übernehmen“ im Wort um. Das ist im Wenzel-Ausgangsstand genauso.

## Upload und Rückweg

- **Umfang:** 7 Laufzeitdateien laut `angebote-c2d-d8-upload.json`, davon 2 neu. Neue Dateien zuerst, `routes.php` zuletzt.
- Keine Migration, keine `.env`-Änderung.
- **Sicherung:** `../WeConnect-Sicherungen/20261112-c2d-d8-kundenbetreuer/` mit Rückweg-README.
- Nach dem Kopieren in den Projektordner sind Dateien bisher ohne Upload auf dem Server angekommen (siehe d1); den Serverstand vor einer Aussage deshalb per Hash prüfen.

## Sicherheit (NIS2-Bezug)

- Die Aktion ist auf den Mandanten begrenzt.
- Rechte und Konto werden aktuell in der Schreibtransaktion geprüft.
- Je Angebot gibt es ein atomares Protokoll; der allgemeine Audit-Eintrag folgt wie bisher.
- Keine neuen externen Aufrufe oder Secrets.
- Eine NIS2-Konformität wird damit nicht behauptet.
