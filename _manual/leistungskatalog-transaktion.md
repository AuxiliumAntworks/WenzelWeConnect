# Fehlerkorrektur 12.11.2026 – „Baustein Laufzeiten einfügen“ meldet Fehler

## Fehlerbild (produktiv, Angebot 826)
`/system/offers/service-groups` meldete beim Einfügen des Bausteins „Laufzeiten“ in die Leistungsgruppe „Fracht Deutschland“:
„Die Änderung konnte nicht gespeichert werden. Bitte erneut versuchen. Die vorhandenen Bausteine wurden nicht verändert.“
Tatsächlich wurde der Baustein trotzdem gespeichert: zwei Versuche ergaben die Instanzen 13440 (09:46:02) und 13441 (09:46:15)
mit Ereignissen `load_block` 759/760 (lesend geprüft).

## Ursache (belegt)
Seit dem Paket „Leistungskatalog im Angebot“ (11.11.2026, Server-mtime 15:21 UTC) kopiert `OfferBlockInstanceService::create()`
über `OfferServiceCatalogSnapshot::withSnapshot()` den Leistungskatalog in den neuen Baustein. Der Katalogleser
`OfferServiceCatalogService::centralServices()` ruft `schemaEnsure()` auf, das bei jedem Aufruf
`ALTER TABLE offer_service_options MODIFY price_mode …` ausführt. Innerhalb der Leistungsgruppen-Transaktion
beendet diese DDL die Transaktion in MariaDB implizit (COMMIT). Alle weiteren Schreibschritte liefen dadurch ohne
Transaktion und wurden sofort gespeichert; die Prüfung „Transaktion unerwartet beendet“ warf anschließend eine
Ausnahme → generische Fehlermeldung. Lokal mit isolierter MariaDB reproduziert.

Betroffen sind alle Schreibwege, die Laufzeiten-/Zusatzleistungs-Bausteine in einer Transaktion anlegen
(Baustein einfügen, Vorlage laden, Leistungsgruppe kopieren).

## Korrektur
`OfferServiceCatalogService::schemaEnsure()` und `categoriesSchemaEnsure()` führen bei laufender Transaktion keine DDL aus
(gleiches Muster wie `OfferCompanyService::ensureSchema()`). Außerhalb von Transaktionen unverändert. Katalogkopie,
Anzeige, PDF und Rechte unverändert. Keine Migration.

## Prüfungen (lokal)
- `tests/offer_service_catalog_transaction_mariadb_test.php` (neu): vor der Korrektur rot (Transaktion beendet), danach grün;
  prüft Katalogkopie in Transaktion, Rollback, keine DDL in Transaktion, bisherige Schemapflege außerhalb.
- Grün: `offer_service_catalog_snapshot_test.php`, `offer_service_catalog_takeover_test.php`,
  `offer_service_groups_mariadb_test.php`, `database_schema_request_cache_test.php`.

## Upload
Siehe `leistungskatalog-transaktion-upload.json`. Sicherung des Serverstands: `../WeConnect-Sicherungen/20261112-leistungskatalog-transaktion/`.

## Offene Punkte
- Angebot 826 enthält zwei zusätzliche „Laufzeiten“-Bausteine (13440, 13441) in „Fracht Deutschland“. Der Agent ändert keine
  operativen Daten; überzählige Bausteine bitte in der Angebotsansicht entfernen.
- Vorlage laden auf Angebot 486 (11.11.2026 17:01) lief über denselben Weg; ob dort eine Fehlermeldung erschien, ist nicht feststellbar.
  Daten sind vollständig gespeichert (ein Ereignis, keine Doppelung).
- Das bei jedem Katalogaufruf ausgeführte `ALTER TABLE` ist zusätzlich ein Performancepunkt; Umbau auf Migration nicht beauftragt.

Hinweis: Laut Hashabgleich (12.11.2026) ist die korrigierte Datei bereits auf dem Server (Server-mtime 2026-11-12T08:50:06Z); der Agent hat nicht hochgeladen. Produktive Abnahme offen.
