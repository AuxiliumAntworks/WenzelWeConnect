# Adresspool Paket 2 – Shipping.net-Adressen als Systemadressen

Stand 23.11.2026: bereitgestellt im Projektordner, lokal geprüft, nicht produktiv geprüft. Konzept `_docs/adresspool-konzept.md`. Alle Mandanten.

**Achtung, Serverstand:** Nach der Ergänzung „Verknüpfungen abbilden“ (siehe unten) weichen am Server ab: `CustomerSourceLinks.php`, `CustomerSourcePool.php` und die beiden Tests. Alle übrigen Dateien sind inhaltsgleich online. Ursprünglich lagen 15 der 17 Dateien liegen seit 23.11.2026, 09:26–09:31 Uhr, bereits inhaltsgleich am Server (paralleler Upload von Zwischenständen). Abweichend sind nur `app/Views/customers/source-addresses.php` (dort noch Paket-3-Stand) und der neue Test. Migration 533 ist nicht angewendet. Bis dahin bleibt die Shipping.net-Übernahme untätig. Der schreibende SN-Abgleich ist online damit schon abgeschaltet; er ist nie gelaufen.

## Nutzerentscheidungen 23.11.2026

- Umfang ab 2022: nur Zeilen mit `HasSalesVolumeSince2022 = true`. Eine Datei ohne diese Spalte wird abgelehnt.
- „Übernehmen“ öffnet das vorbefüllte Formular wie in Paket 3; es gibt keine Kopie mit einem Klick.
- Übernahme automatisch: Jede neue CSV im Shipping.net-Eingang wird gelesen.
- Der bisherige Shipping.net-Abgleich schreibt nicht mehr. Seite und Protokolle bleiben.
- Mandant über die neue Einstellung „Mandant der Systemadressen“, Startwert Wenzel (Migration 533).

## Ergänzung 23.11.2026: alle Verknüpfungen über Systemadressen abbilden

Nutzerentscheidung:
- Jede bestehende Verknüpfung (`customer_external_ids`, Translogica und Shipping.net) erscheint als Systemadresse „Übernommen“ mit genau der verknüpften WeConnect-Adresse. Eine Verknüpfung ohne Adresse zeigt auf die Hauptadresse.
- Rangfolge: manuelle Entscheidung > bestehende Verknüpfung > automatische Verknüpfung (UID und gleiche Adresse).
- Verknüpfte Shipping.net-Zeilen kommen immer in den Pool, auch ohne Umsatz seit 2022 oder mit Ausschlusspräfix.

Technik und Ablauf:
- `CustomerSourceLinks::linkFromMappings()` läuft am Anfang jeder automatischen Verknüpfung und setzt `link_source = 'mapping'`.
- Ältere Verknüpfungen ohne Quell-ID werden über die Quellnummer gefunden, aber nur, wenn genau eine Systemadresse des Unternehmens im selben Mandanten diese Nummer hat.
- Entfällt die Verknüpfung oder gehört ihre Adresse nicht mehr zum Unternehmen, wird die Abbildung gelöst; danach gilt wieder die automatische Regel.
- Stamm und `customer_external_ids` bleiben unverändert.

Online-Bestand (lesend geprüft): Translogica 3.893 aktive Verknüpfungen (616 an Niederlassungen), Shipping.net 347 (146 an Niederlassungen). Der nächste TL-Pool-Lauf nach dem Upload bildet die TL-Verknüpfungen einmalig ab (Zähler `links_mapping`).

## Was sich ändert

- **Übernahme in den Pool:** Der minütliche Translogica-Worker übernimmt jede CSV-Datei im Eingang `import/import_sn/adresses`, sobald sie mindestens 60 s alt ist.
  - Es wird nur in `customer_source_addresses` geschrieben (Quelle `shippingnet`).
  - Danach wird die Datei nach `success/pool-<Lauf>-<Name>` verschoben, fehlerhafte Dateien nach `error/`.
  - Protokoll: `customer_source_pool_runs` (source = `shippingnet`) und Cronstatus `customer_source_pool_shippingnet`.
- **Zuordnung zum Unternehmen**, in dieser Reihenfolge:
  1. manuelle Zuordnung
  2. bestehende SN-Verknüpfung (`customer_external_ids` über die SN-ID; ältere Verknüpfungen ohne ID über die SN-Nummer)
  3. gleiche UID bei genau einem Unternehmen

  Ohne Treffer bleibt der Eintrag ohne Unternehmen (unbekannte UID, ohne UID oder mehrdeutig; Neuanlage folgt mit Paket 4). `DebitorAccountNumber` wird nicht verwendet (Entscheidung 17).
- **Vollständiger Stand:** Jede Datei gilt als vollständiger Stand. Shipping.net-Einträge, die in einer Datei fehlen, erhalten „Entfernt“, auch Zeilen, die inzwischen `false` sind.
- **Gespiegelte Werte:**
  - Nummer = `BusinessPartnerNumber`
  - Name 1/2, Straße, PLZ, Ort, Land, UID
  - interner Name als Matchcode
  - Zahlungsbedingung `DebitorPaymentTerms`

  Ausschlusspräfixe aus den SN-Einstellungen gelten weiter (z. B. „WENZEL ILV“).
- **Automatische Verknüpfung** wie in Paket 3: gleiche UID und Adresse → Haupt- bzw. Niederlassungsadresse. Es wird nur verknüpft, nichts geändert.
- **Unternehmensseite, Block „Systemadressen“:**
  - Badge „Shipping.net“, Untertitel „Aus Translogica und Shipping.net“.
  - Rolle und Umsatz bei Shipping.net-Zeilen „—“, weil Shipping.net weder Rollen noch Umsätze liefert.
  - Status „Geändert“ bzw. „Entfernt“ nennt die Quelle.
  - „Übernehmen“ und „Zuordnen“ wie bei Translogica.
- **Seite Shipping.net-Unternehmensabgleich:**
  - Hinweis, dass der Abgleich abgeschaltet ist, und neues Feld „Mandant der Systemadressen“ in den Einstellungen.
  - Abgewiesen werden mit Meldung: „Abgleich starten“, Einzelentscheidungen, Feldübernahmen und der automatische Abgleich (`ShippingnetAddressWriteGate`).
  - Testläufe bleiben möglich, finden aber meist keine Datei mehr, weil der Pool-Lauf den Eingang leert.

## Technik

- Neu:
  - `App\Services\ShippingnetPoolSource` (Eingang lesen, archivieren)
  - `App\Services\ShippingnetAddressWriteGate` (Abschaltung; im Betrieb immer aus, nur Tests des alten Abgleichs schalten sie ein)
  - `CustomerSourcePool::runShippingnet()`/`syncShippingnet()`
- `CustomerSourceLinks`: Systemadressen beider Quellen. Systemansprechpartner bleiben Translogica, Shipping.net liefert keine.
- Migration 533: Einstellungszeile `shippingnet_pool_tenant_id` (Mandant `wenzel`), nur wenn sie fehlt.

## Prüfungen (lokal)

- `tests/customer_source_shippingnet_mariadb_test.php` (neu), Pool- und Links-Tests, 22 bisherige Shipping.net-Tests, Translogica-Tests, `tenant_route_policy_test`, `composer check`.
- Migration 533 mit dem Migrationsrunner in einer Wegwerf-Datenbank, zweimal ausgeführt; der Trockenlauf danach meldet 0 offene Migrationen.
- Leistung, synthetisch: 4.448 Zeilen, 3.528 Unternehmen.
  - Erstlauf: 324 ms, 1.330 Abfragen (347 Verknüpfungen und 938 automatische Verknüpfungen, je eine Abfrage).
  - Folgelauf: 138 ms, 32 Abfragen.
  - Nicht gemessen: der TL-Erstlauf online mit voraussichtlich bis zu ca. 3.900 einmaligen Einzel-Updates.
  - Spitzenspeicher: ca. 28 MB.
- Ansicht Desktop und Mobil: `_manual/nachweise/adresspool-paket-2-20261123/`, kein horizontaler Überlauf.
- Basis rot und unverändert: `monolith_growth_guard_test` (Angebotsstatus-Dienste) und `router_declarative_permissions_test` (`/system/login/device-request`, schon in HEAD).

## Upload

Siehe `adresspool-paket-2-upload.json`.
1. Die abweichenden Dateien hochladen (siehe Manifest).
2. Migration 533 einzeln ausführen.
3. SN-Datei in den Eingang legen.

Sicherung des Stands davor: `../WeConnect-Sicherungen/20261123-adresspool-paket-2/`.

## Offen

- Produktive Abnahme nach dem ersten echten Lauf: Zahlen gegen die Testdatei (1.598 true) prüfen.
- Ob Shipping.net Dateien selbst in den Eingang liefert, ist nicht geprüft. Bisher hat der Nutzer sie manuell abgelegt.
