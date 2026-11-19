# Preiserhöhung je Angebot (Pakete 1–3, Gültigkeit)

Nutzerauftrag 11.11.2026, Konzept und Entscheidungen: `_docs/preiserhoehungstool-konzept.md`.
Platzierung vom Nutzer mit „Umsetzen“ freigegeben: Button „Preise erhöhen“ in der Angebotsansicht (Bereich „Bearbeitung & Freigabe“,
nur bei bearbeitbarem Angebot und Recht „Bearbeiten“), eigene Seite `/system/offers/price-increase?id=…`.

## Ablauf

1. Prozentsatz je Art eingeben (nur Arten, die im Angebot erhöhbare Preise haben), „Vorschau berechnen“.
2. Vorschau je Art: Baustein, Position, bisheriger und neuer Preis; Frachtmatrizen als Matrix je Frachtmatrix (Zeilen = Preiszeilen,
   Spalten = Zonen, je Zelle „Bisher“ grau und „Neu“ rot; mobil waagerecht scrollbar im Tabellenrahmen, Nutzerwunsch 11.11.2026) (neu fett im Projekt-Rot, Klasse `wc-text--changed`). Unveränderte Positionen mit Grund
   („Prozentangabe“, „auf Anfrage“, „kein Preis“).
3. „Erhöhung übernehmen“ schreibt genau die angezeigten Werte. Hat sich Angebot oder Katalog seit der Vorschau geändert, wird abgelehnt.
4. „Bisherige Erhöhungen“: jede Erhöhung einzeln rückgängig, nur von der neuesten zur ältesten, Ergebnis exakt der vorherige Stand.
   Wurde ein betroffener Baustein oder eine Frachtmatrix danach bearbeitet, ist Rückgängig gesperrt (Hinweis mit Bausteinname).

## Regeln (Nutzerentscheidungen 11.11.2026)

- Arten in Paket 1: Frachtmatrizen (`offer_freight_tariff_lines.net_price`, `net_total` = Menge × Preis), Tauschgebühren (Zeilen),
  Zusatzleistungen und Zuschläge (`service_options[].price_value`), Laufzeiten (weitere Laufzeiten, `additional_transit_options[].price_value`).
- Kaufmännisch auf 2 Nachkommastellen (ganzzahlig gerechnet), auch bei bisher dreistelligen Tauschgebühren.
- %-Angaben werden nie verändert; „auf Anfrage“ und Preis 0 bleiben. €-Mindestwerte werden erhöht, auch bei Prozent-Leistungen
  (Nutzerentscheidung 11.11.2026, eigene Vorschauzeile „… – Mindestwert“).
- Nur in nicht gesperrten Angeboten: Status, Versandsperre (`OfferEditLockService::isLocked`) und Freigabe angefragt/erteilt; im
  Mandantenbetrieb über `TenantOfferAccess::editable` mit Mandantenaktion „Bearbeiten“. Prüfung in der Schreibtransaktion mit Sperre
  des Angebots. Gilt ebenso für Rückgängig. Im Ansichtswechsel/Impersonation gesperrt.
- Zusatzleistungen, die noch live aus dem Katalog lesen, und nicht gespeicherte weitere Laufzeiten werden mit der Erhöhung als
  Angebotskopie gespeichert (Hinweis in der Vorschau). Tauschgebühren-Altbestand wird über die Texterkennung übernommen (Hinweis).
- Protokoll: `offer_price_increase_runs` / `_items` mit vollständigem Vorher-Stand und Hash des Nachher-Stands; Audit
  `offer.price_increase.applied` / `.undone`.
- Frachtmatrix-PDF-Stand wird wie im bestehenden Zonenwerkzeug nach dem Speichern abgeglichen (`OfferFreightMatrixService::syncSnapshot`).

## Paket 2: Beträge in Textzellen (11.11.2026)

- Arten: SVS-Versicherung, LVS-Versicherung, Mehrkosten, Übermaße und Gewichtsüberschreitungen (`scale_rows` bzw. `table_rows`).
- Erkennung (`OfferPriceIncreaseText`): „€ 122,22“, „EUR 122,22“, „122,22 €“, „122,22 EUR“, „31,20 Pauschal €“, Kurzformen „€ 65,-“/„€ 1.000,--“.
  Zahlen ohne €/EUR (Längen, Stunden) und %-Angaben bleiben unverändert.
- Grenzwerte bleiben unverändert (Nutzerentscheidung): Beträge nach „bis/über/ab/von/unter“, Bereichsanfänge („€ 0,-- bis …“) und Beträge in
  Spalten „Warenwert“/„Versicherungssumme“/„… bis …“, außer direkt nach „pro …“/„je …“. Vorschau: grau „unverändert (Grenzwert)“ bzw.
  „Grenzwerte unverändert“; in gemischten Zellen ist nur der geänderte Betrag rot.
- Ergebnis immer mit Cent („€ 65,-“ → „€ 66,95“); Währungszeichen und Position bleiben.
- Staffeln, die noch aus dem Bausteinstandard lesen, werden mit der Erhöhung im Angebot gespeichert; Spaltenköpfe bleiben. Verbotskunden
  (SVS/LVS) bleiben unberührt. Test belegt: PDF-Staffel unterscheidet sich nur in den Beträgen.
- Bestand 11.11.2026 (produktiv gelesen): u. a. 198× „jede weitere Stunde € 65,-“, ca. 70× „… Pauschal € / Sendung“, 28× gemischte SVS-Zellen.
- Gewählte Laufzeiten: im Katalog derzeit keine Staffelpreise, daher kein Bestandteil.

## Paket 3: Tagespreise (11.11.2026)

- Art „Stückgut/Teil-/Komplettladung“ (ein Satz für alle Positionen im Tagespreis-Baustein, auch „Sonstige“) und eigene Art
  „Maut (Tagespreise)“ für die Mautkosten je Relation (`relation_toll`).
- Positionspreise (`spot_rows[].price`) werden erhöht. Bei „Gesamtpreis je Relation“ wird der Gesamtpreis (`relation_total_price`)
  erhöht und gerundet; die Einzelpreise werden im gleichen Verhältnis neu abgeleitet (6 Nachkommastellen wie bisher).
- Vorschau je Relation (Gesamtpreis und Maut einmal je Relation). Touren haben keine Preise.

## Gültigkeit +1 Jahr (11.11.2026)

- Häkchen „Gültigkeit um 1 Jahr verlängern“, standardmäßig an. Verschiebt „Gültig von“ und „Gültig bis“ des Angebots (nur gesetzte Werte)
  und die Gültigkeit der Frachtmatrizen (`freight_matrix_basis_valid_from/_to`, danach PDF-Abgleich der Matrix). Hat eine Matrix keine
  eigene Gültigkeit, wird die geerbte des Tarifsatzes +1 Jahr als eigene Gültigkeit im Angebot gespeichert (Nutzerentscheidung
  11.11.2026; Tarifsatz bleibt unverändert; Hinweis in der Vorschau). Angebotsdatum bleibt. 29.02. → 28.02.
- Vorschau-Bereich „Gültigkeit +1 Jahr“; Verlauf zeigt „Gültigkeit +1 Jahr“. Rückgängig setzt die Daten zurück; wurde die Gültigkeit
  danach geändert, ist Rückgängig gesperrt („Angebot (Gültigkeit)“).
- Protokoll ohne Schemaänderung: Zeile `target_type='block'` ohne Baustein-ID mit Kennzeichen `target: offer` im Vorher-Stand
  (eine ENUM-Erweiterung wurde verworfen, weil MariaDB im produktiven nicht-strikten Modus unbekannte Werte still als leer speichert).
- Eine Erhöhung braucht weiterhin mindestens einen Prozentsatz.

## Migration

`_database/migrations/501_offer_price_increase_runs.sql` (zwei neue Tabellen, keine Bestandsänderung). Ohne Migration zeigt die Seite
„noch nicht eingerichtet“; der Button erscheint trotzdem. Reihenfolge: Migration vor oder zusammen mit den Dateien ausführen.

## Prüfungen (lokal, Arbeitskopie)

- `php tests/offer_price_increase_test.php` – Rechenregeln, Rundung, Prozent-/Anfragepreise, Fracht mit Menge, Tauschgebühren inkl. Altbestand.
- `php tests/offer_price_increase_mariadb_test.php` – isolierte MariaDB, AuditedPDO, native Prepares, produktiver sql_mode, Migration
  zweimal: Übernehmen, veraltete Vorschau abgelehnt, zweimal übernehmen abgelehnt, Rückgängig nur rückwärts und exakt, Sperre nach
  Bearbeitung, gesperrtes Angebot (Status, Freigabe angefragt).
- `node tests/offer_price_increase_browser_test.js` (Server `php -S 127.0.0.1:8472 -t public tests/support/offer_price_increase_page.php`):
  Desktop 1280 px und Mobil 390 px, Vorschau rot, kein Überlaufen, gesperrt ohne Aktionen, Rückgängig gesperrt mit Hinweis.
- Bestehende Tests: 186 betroffene Tests im Ausgangsstand und neu einzeln ausgeführt, Unterschiede nur bei den neuen Tests.
  `tenant_route_policy_test` grün (mit lokaler DB-Verbindung); `router_declarative_permissions_test` und
  `monolith_growth_guard_test` in beiden Ständen mit identischen vorbestehenden Meldungen.
- Nicht geprüft: Mandantenpfad mit echter Mandanten-/Rechtekonfiguration, Frachtmatrix-PDF-Abgleich gegen vollständige Tariftabellen,
  Seite im echten Layout (Testseite mit vereinfachtem Seitenkopf), Zielsystem.

Nachweise: `_manual/nachweise/preiserhoehung-20261111/`.

## Offen

- Produktive Abnahme aller Pakete.

## Nachtrag 11.11.2026 (Nutzerentscheidungen)

- Mindestwerte (€) von Prozent-Leistungen werden mit erhöht.
- Rot an das Projekt angeglichen: neue Design-System-Klasse `wc-text--changed` (Token `--wc-color-danger`, fett) in
  `wc-design-system.css`, Katalogeintrag „Geänderte Werte“ (`/system/settings/design-system#geaenderte-werte`), Regel in
  `_docs/grafik-und-designregeln.md` (Farben). Browsertest prüft `rgb(180, 35, 24)`. Katalogseite selbst nicht im Browser geprüft.

## Archivstand vor der Preiserhöhung (13.11.2026)

Nutzerauftrag 13.11.2026: Vor der Preiserhöhung wird das Angebot als unveränderbare Version unter „Dokumente“ abgelegt.
Dafür wird die vorhandene PDF-Archivfunktion verwendet (`offer_documents`, `is_immutable=1`, SHA-256, Datei schreibgeschützt 0440).

Entscheidungen 13.11.2026:

- Gilt für alle Mandanten, also für den bisherigen Wenzel-Weg und den Mandantenpfad. Gemeinsamer Code, kein Schalter.
- Kann das PDF nicht erzeugt oder abgelegt werden, oder hat sich das Angebot währenddessen geändert, wird die Erhöhung **nicht** übernommen.
  Die Meldung erscheint auf der Preiserhöhungsseite: „Der aktuelle Angebotsstand konnte nicht als PDF unter „Dokumente“ abgelegt werden … Die
  Preiserhöhung wurde nicht übernommen.“
- Vor „Rückgängig“ wird kein zusätzlicher Stand archiviert.
- Sichtbar ist der Stand nur unter „Dokumente“ (Angebotsdokumente bzw. PDF-Archiv, Anlass „Vor Preiserhöhung“). Die Preiserhöhungsseite
  ist unverändert, es gibt keine Designänderung.

Technik:

- Beim Klick auf „Erhöhung übernehmen“ wird zuerst das PDF des aktuellen Stands außerhalb der Schreibtransaktion erzeugt. Im Mandantenpfad
  geschieht das mit `TenantOfferPdfOutput::create(…, 'pdf.open')`, im bisherigen Weg mit `OfferPdfAttachmentService::create`, jeweils über die
  bestehende PDF-Erzeugung. Danach wird in der Schreibtransaktion geprüft, ob der Inhalts-Snapshot (`TenantOfferContentSnapshot`) noch dem PDF
  entspricht. Erst dann wird über `TenantOfferArchiveWriter` mit Anlass `price_increase` abgelegt und die Erhöhung geschrieben. Bei Abbruch wird
  die neu angelegte Datei wieder entfernt.
- Der Lauf vermerkt die Dokument-ID in `offer_price_increase_runs.summary_json.archive_document_id` und im Audit `offer.price_increase.applied`.
- Keine Migration: `archive_event` ist `VARCHAR(30)`.
- Recht: Im Mandantenpfad braucht die erhöhende Person zusätzlich zur Aktion „Bearbeiten“ die Aktion „PDF öffnen“ (`pdf.open`). Das ist dieselbe
  Aktion wie beim Archivstand „Versand“. Fehlt sie, wird die Erhöhung mit Meldung blockiert.
- Laufzeit: „Übernehmen“ dauert um die PDF-Erzeugung länger. Lokal dauerte ein synthetisches Angebot mit einem Baustein 1,8 s für den gesamten
  `apply()`-Aufruf. Große Angebote sind nicht gemessen.

Prüfungen (lokal, Arbeitskopie, isolierte MariaDB):

- `php tests/offer_price_increase_mariadb_test.php` (erweitert) prüft: genau ein Archivstand je Erhöhung, unveränderbar, Pfad/Prüfsumme/Rechte 0440,
  Verweis im Lauf und Anlassbezeichnung. Bei PDF-Fehler und ungültigem PDF wird die Erhöhung blockiert und weder Lauf noch Dokument noch Änderung
  geschrieben. Bei einer Änderung zwischen PDF-Erzeugung und Übernahme wird blockiert und keine verwaiste Datei bleibt zurück. Rückgängig legt
  keinen Stand an. Für gesperrte Angebote entsteht kein Stand.
- Echte mPDF-Erzeugung im bisherigen Weg auf einer Kopie des Produktivschemas mit synthetischem Angebot
  (`nachweise/preiserhoehung-archiv-20261113/real_pdf_check.php`): Das archivierte PDF zeigt den Vorher-Preis „€ 2,06“, das Angebot danach 2,11.
  Download über den bestehenden Archivweg und die Archivliste funktionieren.
- 12 betroffene Bestandstests im Ausgangsstand und neu: gleiche Ergebnisse. `monolith_growth_guard_test`, `router_declarative_permissions_test` und
  `tenant_route_policy_test` sind in beiden Ständen mit identischer Meldung rot (Umgebung). Die Importprüfung (`composer check:imports`) ist grün.
- **Nicht geprüft:** Mandantenpfad mit echter PDF-Erzeugung und Mandanten-/Rechtekonfiguration (z. B. WeCombi), große Angebote mit Frachtmatrizen,
  Browserablauf im Zielsystem.

Nachweise: `_manual/nachweise/preiserhoehung-archiv-20261113/`. Upload: `_manual/preiserhoehung-archiv-upload.json`.
Sicherung: `../WeConnect-Sicherungen/20261113-preiserhoehung-archiv/`.

### Korrektur 13.11.2026: Fehlmeldung „während der PDF-Erstellung geändert“

- Nach dem Upload (12:11 Wiener Zeit) wurde im bisherigen Wenzel-Weg jede Erhöhung mit dieser Meldung blockiert, obwohl nichts geändert
  wurde. Ursache belegt: Die bestehende PDF-Erzeugung (`OfferPdfDataService::rows`) ruft `OfferContactBlockService::ensureChildren()`
  auf. Diese Funktion schreibt den Baustein „Kontakt“ bei jedem Aufruf mit `updated_at=NOW()` neu. Produktiv belegt bei Angebot 486,
  Baustein 13403, 12:17:54, ohne Audit-Eintrag. Davon betroffen sind alle Angebote mit Kontaktbaustein (69 offene Wenzel-Angebote).
  Lokal reproduziert. Der Mandantenpfad ist nicht betroffen, weil die Vorbereitung dort ohne Reparatur liest.
- Korrektur in `OfferPriceIncreaseService`: Im bisherigen Weg wird die Kontakt-Absicherung vor dem Abgleich einmal selbst ausgeführt.
  Das ist derselbe Schritt, den die PDF-Erzeugung danach ohnehin macht. Im Prüfwert wird nur der reine Zeitstempel `updated_at` der
  Bausteine ausgeklammert (`contentHash`). Inhalt, Daten, Bearbeiter und Aktivierung zählen weiter, echte Änderungen blockieren also weiter.
  Der Mandantenpfad vergleicht weiterhin vollständig.
- Geprüft: Echte mPDF-Erzeugung mit Kontaktbaustein (vorher Fehler reproduziert, nachher übernommen und archiviert). Der MariaDB-Test
  belegt, dass der Zeitstempel ignoriert wird, Inhalt/Daten/Bearbeiter/Aktivierung/Angebotskopf aber erkannt werden. Regressionen sind unverändert.
- Upload: nur `app/Services/OfferPriceIncreaseService.php` (siehe `correction` im Manifest). Sicherung des hochgeladenen Stands:
  `../WeConnect-Sicherungen/20261113-preiserhoehung-archiv/stand-2-hochgeladen/`.

### Dateiname wie gesendete Angebote (13.11.2026)

- Nutzerauftrag: Der Dateiname des Stands vor Preiserhöhung beginnt wie bei gesendeten Angeboten mit der Angebotsnummer:
  `<Angebotsnummer>_price_increase_<YYYY-MM-DD_HH-MM-SS>_<Prüfsumme 12>_<Zufall 6>.pdf`, z. B.
  `WEL26-00759_price_increase_2026-11-13_14-05-10_1a2b3c4d5e6f_a1b2c3.pdf`. Gilt für alle Mandanten (`TenantOfferArchiveWriter`).
  Das Schema „Annahme durch Kunden“ bleibt unverändert, andere Anlässe im Mandantenpfad ebenso.
- Bereits angelegte Stände (produktiv Dokument 1532, Angebot 486) behalten ihren Namen, denn unveränderbare Archive werden nicht umbenannt.
- Die Korrektur „während der PDF-Erstellung geändert“ ist hochgeladen (Hashabgleich). Produktiv ist der erste Stand am 13.11.2026 um 12:24 angelegt worden.


## Vorher Ausgangsangebot duplizieren (16.11.2026)

Nutzerauftrag 16.11.2026: Vor der Preiserhöhung wird das Ausgangsangebot dupliziert; der Ist-Stand als PDF unter „Dokumente“ war bereits vorhanden.
Entscheidungen 16.11.2026 (alle Mandanten, Wenzel- und Mandantenpfad, kein Schalter):

- Die Erhöhung wird in der **Kopie** gespeichert, das Ausgangsangebot bleibt unverändert. Kopieart wie „Duplizieren“ (neues Angebot, neue
  Angebotsnummer, Titel „ · Kopie“, Angebotsdatum heute, Status Entwurf, Zahlungsbedingungs-Übersteuerung wird nicht übernommen).
- „Gültig von/bis“ der Kopie = Werte des Ausgangsangebots; danach wie bisher +1 Jahr per Häkchen. „Rückgängig“ setzt auf die Werte des Ausgangsangebots zurück.
- Das Ist-Stand-PDF des Ausgangsangebots wird unveränderbar unter „Dokumente“ der **Kopie** abgelegt (Anlass „Vor Preiserhöhung“, Dateiname mit der Nummer der Kopie).
- Auch gesperrte Angebote (Versand, Status, Freigabe) dürfen Ausgangsangebot sein. Recht: „Duplizieren“ (Mandantenaktion `duplicate` + `create`,
  in der Kopie `edit`; bisheriger Weg `offers.edit`). Button „Preise erhöhen“ bei gesperrten Angeboten nach „Gesperrt“, sonst wie bisher nach „Bearbeiten“.
- Nach „Erhöhung übernehmen“ öffnet sich die Preiserhöhungsseite der Kopie mit „Kopie <Nr.> angelegt, Preiserhöhung übernommen.“ Dort stehen Verlauf und Rückgängig.
- „Rückgängig“ setzt nur die Preise der Kopie zurück; die Kopie bleibt bestehen. Verlauf und Rückgängig früherer, direkt im Angebot übernommener Erhöhungen bleiben
  am jeweiligen Angebot (Rückgängig nur, wenn es bearbeitbar ist).
- Seitentexte: Hinweis „Die Erhöhung wird in einer Kopie dieses Angebots gespeichert (neue Angebotsnummer). Dieses Angebot bleibt unverändert.“, Rückfrage
  „Kopie anlegen und Erhöhung dort übernehmen? Dieses Angebot bleibt unverändert.“, Sperrhinweis „… gesperrt. Rückgängig ist hier nicht möglich.“

Ablauf (`OfferPriceIncreaseService::apply`): Vorschau-Prüfwert → PDF des Ausgangsangebots (außerhalb der Transaktion) → Kopie nur, wenn das Ausgangsangebot
noch genau dem PDF-Stand entspricht (Mandantenpfad: `TenantOfferClone` mit dem PDF-Prüfwert als erwarteter Version; bisheriger Weg: Sperre des Angebots,
Abgleich PDF-Prüfwert und Vorschau, `OfferCloneService::create` in derselben Transaktion, Kundenbenachrichtigung wie „Duplizieren“ nach dem Commit) →
in einer zweiten Transaktion Gültigkeit setzen, Vorschau der Kopie berechnen und mit der bestätigten Vorschau vergleichen (ohne IDs), Archiv-PDF ablegen, Preise schreiben.
Protokoll `offer_price_increase_runs.offer_id` = Kopie, `summary_json.source_offer_id` = Ausgangsangebot; Audit `offer.duplicated` und `offer.price_increase.applied` (mit `source_offer_id`).

Grenzfall: Scheitert die zweite Transaktion (z. B. die Kopie weicht von der Vorschau ab), bleibt die Kopie wie nach „Duplizieren“ bestehen, ohne Erhöhung und
ohne Archiv-PDF; Meldung „Die Kopie <Nr.> wurde angelegt, die Preiserhöhung aber nicht übernommen …“. Das Ausgangsangebot ist in jedem Fall unverändert.

Keine Migration. Prüfungen (lokal, Arbeitskopie):
- `php tests/offer_price_increase_mariadb_test.php` (angepasst): Kopie, Original unverändert (Inhalts-Snapshot), Archiv in der Kopie mit Ist-Stand des Originals,
  Gültigkeit = Original (+1 Jahr), PDF-Fehler/Änderung während PDF → keine Kopie, abweichende Kopie → Kopie ohne Lauf/Archiv, gesperrtes Original, Rückgängig.
- Durchgehender Test des bisherigen Wegs mit echtem `OfferCloneService` gegen das Produktivschema (nur Struktur, 422 Tabellen, lesend abgerufen 16.11.2026),
  synthetische Daten: 24 Prüfpunkte grün (Nachweis `_manual/nachweise/preiserhoehung-kopie-20261116/`).
- `node tests/offer_price_increase_browser_test.js`: Desktop 1280 px / Mobil 390 px, Hinweis, Rückfrage, Meldung, gesperrt mit Formular ohne Rückgängig, kein Überlaufen.
- 45 betroffene Bestandstests in Ausgangsstand und neuem Stand: identische Ergebnisse (9 bereits im Ausgangsstand rot, umgebungsbedingt).
- Nicht geprüft: Mandantenpfad (WeCombi) durchgehend mit echter Kopie und PDF; echte PDF-Erzeugung; Zielsystem.

## Kopie in der Maske wählbar (18.11.2026)

Nutzerauftrag 18.11.2026: In der Maske mit den Prozentsätzen wird festgelegt, ob vorher dupliziert wird. Ersetzt „immer Kopie“ vom 16.11.2026.
Entscheidungen 18.11.2026 (alle Mandanten, Wenzel- und Mandantenpfad, kein Schalter):

- Neues Häkchen „Vorher Kopie anlegen (neues Angebot)“ unter „Gültigkeit um 1 Jahr verlängern“, **standardmäßig nicht gesetzt**, damit nicht versehentlich dupliziert wird.
- Häkchen gesetzt: gelber Hinweis (`uk-alert-warning`) direkt darunter und oben am Ende der Vorschau („… in einer **Kopie** mit neuer Angebotsnummer …“),
  Button „Kopie anlegen und Erhöhung übernehmen“, Rückfrage „Wirklich eine KOPIE dieses Angebots anlegen (neue Angebotsnummer) und die Erhöhung dort übernehmen?
  Dieses Angebot bleibt unverändert.“ Ablauf wie seit 16.11.2026 (siehe oben).
- Häkchen nicht gesetzt: Button „Erhöhung übernehmen“, Rückfrage „Erhöhung direkt in diesem Angebot übernehmen? Es wird keine Kopie angelegt.“ Ablauf wie vor dem
  16.11.2026: Ist-Stand-PDF unter „Dokumente“ des Angebots selbst, Erhöhung direkt im Angebot, Meldung „Die Preiserhöhung wurde übernommen.“, Rückgängig wie bisher.
  Bearbeitbarkeit und Bearbeitungsrecht werden in der Schreibtransaktion geprüft (`editableOffer`).
- Gesperrte Angebote (Versand, Status, Freigabe): nur mit Kopie. Das Häkchen ist gesetzt und nicht abwählbar, mit dem Hinweis „Gesperrte Angebote können nur in einer
  Kopie erhöht werden.“ Serverseitig erzwingt der Controller bei gesperrten Angeboten die Kopie. Ein direkter Versuch würde ohnehin an der Sperrprüfung scheitern.
- Wird das Häkchen nach der Vorschau umgestellt, passen Hinweis, Buttontext, Rückfrage und gesendeter Wert sofort dazu (kleines Seitenskript). Die Vorschau muss dafür nicht neu berechnet werden.
- Zugriff auf die Seite und Button „Preise erhöhen“ in der Angebotsansicht bleiben unverändert.

Technik: `OfferPriceIncreaseService::apply(..., bool $copy = false)` verzweigt in `applyDirect` (wiederhergestellter Weg vom 13.11.2026 inkl. `archiveBeforeIncrease`)
oder `applyInCopy` (Weg vom 16.11.2026). Beide liefern `run_id`, `offer_id`, `offer_number`. Formularfeld `copy` (GET-Vorschau und POST-Übernahme). Keine Migration.

Prüfungen (lokal, isolierte MariaDB/Testseite):
- `php tests/offer_price_increase_mariadb_test.php`: Kopie-Fälle unverändert grün. Neu: direkt im Angebot (keine Kopie, Archiv im Angebot mit Ist-Stand, Lauf ohne
  `source_offer_id`, Rückgängig), gesperrt ohne Kopie wird abgelehnt (nichts angelegt), Änderung während der PDF-Erstellung blockiert auch den direkten Weg.
- `node tests/offer_price_increase_browser_test.js` (Desktop 1280 px / Mobil 390 px): Standard aus, kein gelber Hinweis, Buttontext und Rückfrage direkt; Häkchen
  setzen → gelber Hinweis an beiden Stellen, Buttontext, Rückfrage und gesendeter Wert Kopie; abwählen → zurück; gesperrt fest gesetzt; Meldungen beider Wege; kein Überlaufen.
- `php tests/offer_price_increase_test.php`, `composer check` grün. `tests/monolith_growth_guard_test.php` ist rot wegen `OfferEditLockService`/Statusdiensten,
  die dieses Paket nicht berührt (Ausgangsstand).
- Nachweise: `_manual/nachweise/preiserhoehung-kopie-wahl-20261118/`. Sicherung des Serverstands: `../WeConnect-Sicherungen/20261118-preiserhoehung-kopie-wahl/`.
- Nicht geprüft: Mandantenpfad (WeCombi) durchgehend mit echter PDF-Erzeugung; Zielsystem.

## Lagerlogistik erhöhbar (18.11.2026)

Anlass: Angebot WEL26-00964 (ID 1010) zeigte „In diesem Angebot sind keine erhöhbaren Preise gespeichert.“ Ursache (Serverdaten lesend geprüft): Die einzigen Preise
stehen im Baustein „Lagerlogistik“ (`warehouse.logistics`, `warehouse_modules[].price_value`), den das Tool nicht kannte. Entscheidungen 18.11.2026:

- Eigenes Feld „Lagerlogistik (%)“ mit eigener Gruppe in Vorschau und Verlauf. Alle Mandanten, kein Schalter.
- Erhöht wird jede Lagerlogistik-Position mit Preis, unabhängig vom Typ (Lagerkosten, Ein-/Auslagerung, Handling, Sonderleistungen …). Leere Preise bleiben leer,
  nicht aktive Positionen werden mit erhöht und in der Vorschau als „Position nicht aktiv“ gekennzeichnet.
- Rundung kaufmännisch mit den bisherigen Nachkommastellen, mindestens 2 (2,947 → 3,035; 1,75 → 1,80; 75 → 77,25). Das gilt nur für die Lagerlogistik.
- Gespeichert im deutschen Format (Komma, Tausenderpunkt), weil das Feld als Text im PDF erscheint („EUR 1,80“). „€“/„EUR“ im Feld wird erkannt und entfernt
  („15,00€“ → „15,45“).
- Wirksam ist die erste Quelle mit Positionen (`OfferWarehouseService::effectiveData`); gleichlautende Kopien im Container `warehouse` werden mitgeführt.
  Bei Altformat-Bausteinen ohne Positionen werden die Kostenfelder `warehouse_cost_value`, `warehouse_inbound_cost_value` und `warehouse_outbound_cost_value` direkt erhöht.
- Rückgängig, Kopie oder direkt, Archiv-PDF und Rechte: wie bei den übrigen Arten.

Prüfungen: `php tests/offer_price_increase_test.php` (Rundung, €-Werte, Tausender, Container, inaktive Position, Altformat, Wirksamkeit für PDF/Editor).
Probelauf lokal mit den Daten aller 35 aktiven Lagerlogistik-Bausteine (lesend vom Server, 18.11.2026): 160 Preise erkannt und erhöht, keiner ausgelassen, Struktur
außer `price_value` unverändert. Browsertest mit Lagerlogistik-Gruppe auf Desktop und Mobil. Zusätzliche Upload-Datei: `app/Services/OfferPriceIncreasePlan.php`.
Nicht geprüft: echte PDF-Erzeugung nach der Erhöhung, Zielsystem.
