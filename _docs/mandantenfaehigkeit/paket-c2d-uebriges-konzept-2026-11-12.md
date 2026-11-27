# Paket C-II-d „Übriges“ – Bestandsaufnahme und Konzept (12.11.2026)

Grundlage: Aufteilung C-II (Nutzerentscheidung 05.11.2026, `wenzel-umstellung-bestandsaufnahme-2026-11-04.md`), C4/C5/C7/C14 (`paket-c-angebote-konzept-2026-11-03.md`), C-II-b2 (`paket-c2b-spezialfunktionen-konzept-2026-11-05.md:100`). Ziel laut Reihenfolge vom 04.11.2026: C-II-d ist die letzte Voraussetzung vor Schritt 3 „Wenzel-Angebote umschalten“.

Status: **Teilpaket d1 (D9, D11, D12) und D8 am 12.11.2026 lokal geprüft und bereitgestellt (`_manual/angebote-c2d1.md`, `_manual/angebote-c2d-d8.md`; d1 lesend auf dem Server bestätigt, Abnahme offen); übrige Teile Konzept.** D1, D6, D9, D11, D12 entschieden (12.11.2026); D4 und D8 entschieden; D2 bis Konzept Grundmandant zurückgestellt; D3 gesondertes Projekt „globale Wartungen“; D5, D7 und D10 offen.


**Fortschreibung 25.11.2026:** D7 und D10 entschieden (Empfehlung), D5 entfallen. Ist-Stand live: Angebote zusätzlich für Global Mind freigegeben (16.11.2026); `TENANT_OFFER_DELIVERY=1` und `TENANT_PUBLIC_OFFER_LINKS=1` live und lokal; 19 `/system/offers*`-Deklarationen ohne `tenantReady`. **Nutzerentscheidung Reihenfolge 25.11.2026:** zuerst Konzept „Grundmandant“, danach C-II-d vollständig (d2, d3, d4, d5). Offen bleibt nur D2 (hängt am Grundmandant-Konzept).

## 1. Ist-Stand (geprüft 12.11.2026)

Geprüft am lokalen Code und lesend am Server (Hashabgleich `prod-read.py`, lesende SQL-/Schalterabfrage). Changelog und Paketdokumente wurden nicht als Nachweis verwendet.

- **Code:** Alle in diesem Konzept genannten Laufzeitdateien sind am Server hashgleich mit dem lokalen Stand (22 Dateien, darunter `routes.php`, `TenantOfferRouteBoundary.php`, `TenantAreaBoundary.php`, `TenantAreaReleases.php`, `OfferPriceAdjustmentSettingsService.php`).
- **Schalter (live = lokal):**
  - `TENANT_OFFER_READS=1` und `TENANT_OFFER_TRASH=1`.
  - `TENANT_OFFER_DELIVERY`, `TENANT_OFFER_STATUS_WRITES` und `TENANT_OFFER_COMMENTS` sind nicht gesetzt.
- **Freigaben live (`tenant_area_releases`):**

  | Mandant | Arbeitsbereich | Kunden | Angebote | Ausschreibungen |
  | --- | --- | --- | --- | --- |
  | Wenzel | frei | — | — | frei |
  | Global Mind | frei | frei (09.11.) | — | frei |
  | WeCombi | frei | frei (09.11.) | **frei (09.11.2026, 12:39)** | frei |

- **Angebote live:**
  - Wenzel: 947 Angebote, davon 916 sichtbar.
  - WeCombi: 20 Angebote, das erste am 09.11.2026 um 13:45 angelegt.
  - Global Mind: 0 Angebote.
- **Preiswartung:** `price_adjustment_runs` ist leer. Ein Lauf wurde produktiv nie ausgeführt.
- **Wenzel-Sperre:** `TenantAreaReleases::LEGACY_OWNER_PENDING = ['customers','offers']` ist live wirksam. Angebote sind für Wenzel nicht freischaltbar.
- **Abweichung zur Dokumentation:**
  - Der Projektauftrag (Kopf vom 02.11.) meldet „kein Angebots-Mandantenpfad produktiv aktiviert“. Tatsächlich ist WeCombi produktiv im neuen Angebotspfad.
  - T3 ist entgegen `_manual/CHANGELOG.md` (Eintrag 06.11.) hochgeladen und angewendet.
  - Beide Stellen werden korrigiert.

## 2. Wie die Sperre wirkt

- `Router` prüft zuerst `TenantAreaBoundary::enforce`, danach `TenantOfferRouteBoundary::enforce` (`app/Http/Router.php:85-86`).
- **`TenantOfferRouteBoundary.php:27`:** Ist der Angebotsmodus aktiv (`OfferReadMode`: Schalter und Freigabe `offers` des Arbeitsmandanten), liefert jede Route unter `/system/offers*` ohne `tenantReady` den Status 403. **Das gilt ohne Unterschied für den Bestandsmandanten (Wenzel) und weitere Mandanten.**
- **`TenantAreaBoundary`:**
  - Der Bestandsmandant passiert immer.
  - Für weitere Mandanten öffnen sich nur `tenantReady`-Routen eines freigegebenen Bereichs.
  - Die Einstellungsseiten `/system/settings/block-groups|services|fuel-surcharges|tariff-countries|price-adjustments|block-templates` gehören keinem Bereich an. Für Wenzel sind sie offen, für weitere Mandanten immer gesperrt.
- **Einen Mechanismus „nur für den Bestandsmandanten“ gibt es auf Routenebene nicht.** Bisheriges Muster: Die Route wird `tenantReady`, der Controller verzweigt mit `TenantOfferTemplateMaintenance::furtherTenant()`. Beispiel `/system/offers/blocks` (C-II-c2b).

## 3. Bestand je Funktion

22 Routendeklarationen unter `/system/offers*` sind nicht `tenantReady`. Dazu kommt „Meine Freigaben“.

### 3.1 Gemeinsame Kataloge (12 Deklarationen)

| Route | Inhalt | Tabellen | Erreichbar über |
| --- | --- | --- | --- |
| `/system/offers/block-groups` | Bausteinkategorien | `offer_block_groups` (global); Code-Umbenennung ändert `offer_block_instances.group_code` **in allen Angeboten** | Einstellungen (Karte auf `/system/settings/block-groups`) |
| `/system/offers/services` | zentraler Leistungskatalog | `offer_service_options` (global, C11/C14) | Einstellungen; **Bausteineditor `central-additional-form.php` ohne Sperrprüfung** |
| `/system/offers/svs-insurance` | SVS-Preisstaffel | `offer_svs_insurance_scale` (global) | Bausteineditor `block-edit.php:657` (mit Schloss für weitere Mandanten); **keine `/system/settings`-Variante** |
| `/system/offers/surcharges` | Übersicht Zuschläge (nur lesend) | `offer_surcharge_types`, `offer_blocks` | Einstellungen „Zuschläge“ |
| `/system/offers/tariff-countries` | Länderstamm | `freight_countries` (global, auch vom Mandanten-PDF gelesen) | Einstellungen „Länder“ |
| `/system/offers/block-templates` | Vorlagensets | `offer_block_template_sets/_items` (global) | Angebotsdetail „Vorlagen administrieren“ (mit Schloss) |

### 3.2 Preiswartung (2 Deklarationen)

- `/system/offers/price-adjustments` (Recht `offers.price_adjustments`) erhöht oder senkt Preise prozentual.
- Beim Anwenden (`OfferPriceAdjustmentSettingsService.php:36-40`) gibt es **keinen Mandanten- und keinen Sperrfilter**:
  - `freight_tariff_prices` aller Tarifsätze, auch mandanteneigener;
  - `offer_block_instances.data_json` **aller Angebote**;
  - `offer_freight_tariff_lines` **aller Angebote** (`UPDATE` ohne `WHERE`);
  - SVS-Staffel und Leistungskatalog.
- Seit WeCombi Angebote führt, würde ein Lauf auch WeCombi-Angebote ändern, einschließlich versendeter.

### 3.3 Zonen-PLZ-Abgleich (1 Deklaration)

- `POST /system/offers/freight/zone-plz-sync` übernimmt die PLZ-Bereiche des gemeinsamen Zonenmodells in den Tarifsatz **eines** Angebotsbausteins.
- Der Tarifsatz darf nur von diesem Baustein verwendet werden.
- Nur aktive globale Sysadmins, nur offene Angebote.
- Eine Eigentumsprüfung des Tarifsatzes (`LegacyOfferTenantGate::tariff`) fehlt.
- Der Button (`zone-model.php:41-48`) erscheint, sobald `TenantAreaBoundary::opens()` zustimmt. Für Wenzel ist das immer der Fall, auch im Angebotsmodus, wo der POST 403 liefern würde.

### 3.4 Angebot aus Mail (2 Deklarationen)

- WeMail-Leser → KI-Auswertung → Vorlagenwahl → Formular → Angebotsentwurf.
- Die Originalmail wird als EML abgelegt.
- Die Kette ist vollständig global: `MailOfferDraftService` hat keinen Mandantenbezug.
- Der Controller sperrt sich im Angebotsmodus selbst (`LegacyOfferAccess::requireLegacy`).
- Der Button im WeMail-Leser ist im Angebotsmodus ausgeblendet (`mail/inbox.php:110`).
- Wiederverwendbar sind:
  - Originalmail-Mandantenweg: `TenantOfferSourceMailImport`, Route `source-mail-attach` (`tenantReady`);
  - `TenantOfferWriter::save`;
  - Mandantenkontakte.

### 3.5 Statusauswertung (1 Deklaration)

- `/system/offers/analysis` zählt Angebote je Status, Monat und Kunde.
- Kein Mandantenfilter.
- Der Kundenbetreuer-Filter liest `customers.default_sales_contact_id`.
- Vorbild ist `OfferTypeStatisticsController::tenantAccess` mit `TenantOfferReportScope` („Angebote nach Typ“ ist `tenantReady`).
- In der Mandantenliste sind beide Buttons ausgeblendet (`offers/index.php:37-40`).
- Die Statistikseite verlinkt „Statusauswertung“ ohne Prüfung (`reports/offer-types.php:19`). Bei WeCombi führt der Link auf 403.

### 3.6 Standard-Kundenbetreuer gesammelt übernehmen (1 Deklaration)

- `POST /system/offers/assign-default-sales` ordnet allen Angeboten ohne Kundenbetreuer den Standard-Kundenbetreuer des Kunden zu.
- Die Aktion gilt **für alle Angebote aller Mandanten** (`OfferSalesAssignmentService.php:22-31`).
- In der Mandantenliste ist die Aktion ausgeblendet.
- Mandantenwerte liegen in `customer_tenant_relations.default_sales_contact_id`.
- Der Aktionsschlüssel `sales_defaults.apply` steht im Rollenkatalog, wird aber nirgends geprüft.

### 3.7 Dokumente (1 Deklaration)

- `/system/offers/documents` liest den Angebotskopf und die Lead-Dokumente ohne Mandantenfilter.
- In der Mandanten-Detailansicht ist der Button mit Schloss deaktiviert.
- Fertig, aber nicht angeschlossen: `TenantOfferDocumentPage`. Es arbeitet mit einem lesenden Snapshot, nutzt `TenantOfferAccess` und dieselben Variablen wie die View (`_manual/angebotsdokumente-lesemodell.md`).
- **Sackgassen schon heute:** Vier `tenantReady`-Aktionen leiten nach dem Speichern auf `/system/offers/documents?tenant=…` um, was 403 liefert:
  - Originalmail anhängen;
  - Adresskarte;
  - verknüpftes Dokument entfernen;
  - Kundendokument mit Rücksprung zum Angebot.

### 3.8 Frachtmatrix-PDF-Prüfung (2 Deklarationen)

- `/system/offers/freight-pdf-check` ist eine Diagnoseseite. Sie zeigt eine HTML-Vorschau der Fracht-PDF-Tabelle. Der POST aktiviert einen deaktivierten Frachtbaustein wieder.
- Ohne Mandantenfilter.
- Die Schreibaktion liegt nur hinter `offers.view`.
- Kein Link in der Oberfläche; Aufruf nur per direkter URL.

### 3.9 „Meine Freigaben“

- Im Mandantenmodus wird der Filter abgewiesen (`OfferListPageService.php:26`, Antwort 422 als Text).
- Der Button in der Liste ist ausgeblendet.
- **Der Eintrag im Mega-Menü (`NavigationCatalog.php:94`) bleibt laut Code sichtbar**, weil `TenantNavigationFilter` den Query-Teil abschneidet. Zur Laufzeit ist das nicht geprüft.
- Wiederverwendbar sind `TenantOfferApproverIdentity`, `TenantOfferApprovalReadService` und `OfferReadFilter`. Vorbild bei Ausschreibungen: `TenantTenderApprovalInbox`.

## 4. Befunde mit Wirkung schon heute (WeCombi, live)

1. Der Link auf den zentralen Leistungskatalog im Bausteineditor liefert 403 (Fehlerseite statt Schloss).
2. Die Statistikseite verlinkt die Statusauswertung, die 403 liefert.
3. Nach Originalmail, Adresskarte oder Dokument-Entfernen landet der Benutzer auf 403.
4. Der Menüeintrag „Meine Freigaben“ führt laut Code auf die 422-Textantwort (Laufzeit ungeprüft).
5. Die Preiswartung würde WeCombi-Angebote mitändern; produktiv wurde sie bisher nie ausgeführt.
6. „Standard-Kundenbetreuer übernehmen“ (Wenzel-Liste) würde auch WeCombi-Angebote zuordnen, und zwar mit Wenzel-Stammwerten aus `customers`.

## 5. Offene Entscheidungen

Jede Entscheidung nennt Empfehlung und Alternative. Grundsatz unverändert: gemeinsamer Code für N Mandanten, keine `'wenzel'`-Codezweige. Wenzel unterscheidet sich nur als Bestandsmandant bzw. Eigentümer der gemeinsamen Kataloge.

- **D1 – Mandantenumfang – entschieden (Nutzer, 12.11.2026):** Die Umsetzung gilt generisch für alle Mandanten mit freigegebenem Angebotsbereich (derzeit WeCombi, später Global Mind und Wenzel). Gemeinsame Kataloge pflegt nur der Bestandsmandant (C5/C14). Keine mandantenspezifischen Codezweige.

- **D2 – Katalogseiten im Angebotsmodus – zurückgestellt (Nutzer, 12.11.2026):** zunächst bestätigt, dann bis zum Konzept „Grundmandant“ zurückgestellt (Kataloge könnten dem neutralen Grundmandanten gehören). d3 startet erst danach. Bisheriger Vorschlag (3.1):
  - *Empfehlung:* Die Routen werden `tenantReady`.
    - Im Arbeitsbereich des Bestandsmandanten bleiben sie unverändert pflegbar.
    - Für weitere Mandanten bleiben sie gesperrt, und zwar sowohl per direktem Aufruf als auch per POST (C5). Links erscheinen dort mit Schloss und dem bekannten Tooltip (C4) statt als Fehlerseite.
  - *Alternative A:* Weitere Mandanten erhalten eine reine Leseansicht (neue Ansichten, mehr Aufwand).
  - *Alternative B:* Die Seiten bleiben gesperrt. Folge: Wenzel verliert bei seiner Umschaltung SVS-Staffel und `/system/offers/*`-Aliase.

- **D3 – Preiswartung – aus C-II-d herausgenommen (Nutzer, 12.11.2026):** Die Preiswartung erfolgt auf Angebotsebene („Preise erhöhen“, `/system/offers/price-increase`, bereits mandantenfähig) und bleibt so. Globale Wartungen sind ein gesondertes Projekt; die globale Seite bleibt bis dahin unverändert. Bekanntes Risiko für dieses Projekt: Lauf wirkt weiter auf alle Mandanten (produktiv nie ausgeführt, `price_adjustment_runs` leer am 12.11.2026). Bisheriger Vorschlag (3.2):
  - *Empfehlung:* Die Wirkung wird auf den Bestandsmandanten begrenzt:
    - Angebote mit dessen `tenant_id`;
    - dessen Tarifsätze;
    - die gemeinsamen Kataloge.
  - Die Seite ist nur im Arbeitsbereich des Bestandsmandanten nutzbar.
  - Bestehendes Wenzel-Verhalten bleibt gleich, auch die Änderung versendeter Angebote.
  - *Alternative A:* Jeder Mandant führt einen eigenen Lauf nur auf seinen Angeboten und Tarifsätzen aus. Gemeinsame Kataloge ändert nur der Bestandsmandant.
  - *Alternative B:* unverändert global.

- **D4 – Preiswartung und versendete/gesperrte Angebote – entschieden (Nutzer, 12.11.2026): unverändert lassen, nur dokumentiert; gehört zum gesonderten Projekt globale Wartungen.**
  - *Empfehlung:* Für Wenzel unverändert lassen (Bestandsschutz). Die bestehende Änderung versendeter Angebote wird nur dokumentiert.
  - *Alternative:* Gesperrte oder versendete Angebote ausnehmen. Das ist eine fachliche Änderung des Wenzel-Ablaufs.

- **D5 – Zonen-PLZ-Abgleich – entfallen (Stand 25.11.2026):** Route und `OfferFreightZoneSyncController` sind mit dem Paket „Frachtmatrix nur im Angebot“ (23.11.2026) lokal entfernt; der Server-`routes.php` (hashgleich mit lokal) registriert sie nicht mehr. Die Controllerdatei liegt am Server noch (unerreichbar). Bisheriger Vorschlag (3.3):
  - *Empfehlung:* `tenantReady` mit zusätzlicher Prüfung, dass Angebot und Tarifsatz zum Arbeitsmandanten gehören. Weiterhin nur aktive globale Sysadmins.
  - *Alternative:* Der Abgleich bleibt nur auf dem bisherigen Weg. Der Button wird im Angebotsmodus mit Schloss angezeigt.

- **D6 – Angebot aus Mail – entschieden (Nutzer, 12.11.2026: Empfehlung einschließlich Postfachregel bestätigt)** (3.4):
  - *Empfehlung:* Mandantenweg für alle freigegebenen Mandanten mit unveränderter Bedienung.
    - Das neue Angebot gehört dem Arbeitsmandanten.
    - Vorlagen, Kontakte und Kundenbetreuer kommen aus dessen Daten.
    - Die Originalmail wird über den bestehenden Mandanten-Originalmailweg abgelegt.
    - Die KI-Auswertung bleibt gemeinsam.
    - Die Preisanfrage-Vorbelegung erfolgt über den C-II-b2-Weg.
  - Offen innerhalb D6: Welche Postfächer ein Mandant für „Angebot aus Mail“ nutzen darf. *Empfehlung:* die für ihn bereits zulässigen WeMail-Postfächer, keine Erweiterung.

- **D7 – Statusauswertung – entschieden (Nutzer, 25.11.2026: Empfehlung, Mandantenweg)** (3.5):
  - *Empfehlung:* `tenantReady` mit `TenantOfferReportScope` wie „Angebote nach Typ“. Der Kundenbetreuer-Filter liest aus `customer_tenant_relations` (Bestandsmandant weiterhin `customers`).
  - In der Mandantenliste erscheinen die Buttons „Auswertung“ und „Angebote nach Typ“ wie bei Wenzel. Das ist eine sichtbare Änderung nur für weitere Mandanten.
  - *Alternative:* Die Buttons bleiben ausgeblendet; nur die Sackgasse auf der Statistikseite wird mit Schloss behoben.

- **D8 – Standard-Kundenbetreuer übernehmen – entschieden (Nutzer, 12.11.2026: Empfehlung, nur eigener Mandant, auch in der Mandantenliste)** (3.6):
  - *Empfehlung:* Die Aktion wirkt nur auf die Angebote des Arbeitsmandanten. Die Werte kommen aus dessen Kundenbeziehung (Bestandsmandant `customers`).
  - Recht: bestehendes `SalesAssignmentPolicy::canManage()` **und** der Aktionsschlüssel `sales_defaults.apply` des Mandanten (Sysadmin immer).
  - Die Aktion wird in der Mandantenliste unter „Verwalten“ angezeigt.
  - *Alternative:* nur auf dem Wenzel-Weg, dort aber auf Wenzel-Angebote begrenzt. Diese Begrenzung ist in jedem Fall nötig, siehe Befund 6.

- **D9 – Dokumente – entschieden (Nutzer, 12.11.2026: Empfehlung bestätigt)** (3.7):
  - *Empfehlung:* `TenantOfferDocumentPage` wird an die Route angeschlossen. Das Schloss in der Detailansicht entfällt, und die vier Sackgassen sind damit geschlossen.
  - Vor dem Anschluss wird geprüft, ob der Kartenzugriff (`AddressMapController`) mandantengebunden ist (offener Punkt aus dem Projektauftrag, Stand 02.11.).

- **D10 – Frachtmatrix-PDF-Prüfung – entschieden (Nutzer, 25.11.2026: Empfehlung, Anzeige mit Leserecht, Wiederaktivieren mit Bausteinbearbeitungsrecht, auch für Wenzel)** (3.8):
  - *Empfehlung:* `tenantReady` mit `TenantOfferAccess`: Anzeigen mit Leserecht, Wiederaktivieren mit Bearbeitungsrecht für Bausteine.
  - Damit wird die Schreibaktion auch für Wenzel strenger als heute (`offers.view`). Das ist eine fachliche Änderung und muss ausdrücklich bestätigt werden.
  - *Alternative A:* gleiche Rechte wie heute (`offers.view` plus Mandantenzugriff).
  - *Alternative B:* nur für aktive globale Sysadmins.

- **D11 – „Meine Freigaben“ – entschieden (Nutzer, 12.11.2026: Empfehlung, Mandantenweg umsetzen)** (3.9):
  - *Empfehlung:* Mandantenweg über `TenantOfferApproverIdentity` (offene Prüfaufträge der eigenen internen Kontakte des Arbeitsmandanten). Button in der Mandantenliste und Menüeintrag funktionieren dann wie bei Wenzel.
  - *Alternative:* Menüeintrag im Mandantenmodus ausblenden, bis der Filter umgesetzt ist.

- **D12 – Gesperrte Links – entschieden (Nutzer, 12.11.2026: Empfehlung bestätigt):** Wo eine Funktion für einen Mandanten nicht verfügbar ist, wird sie mit Schloss und Tooltip angezeigt (C4), nie als Fehlerseite.
  - Betroffen: Leistungskatalog-Link im Bausteineditor, Statusauswertung auf der Statistikseite, SVS-Link und Zonenabgleich-Button.
  - Die Sichtbarkeitsprüfung berücksichtigt künftig beide Grenzen (`TenantAreaBoundary` und `TenantOfferRouteBoundary`).

## 6. Vorgeschlagene Teilpakete (Reihenfolge zu bestätigen)

1. **d1 – Sackgassen und laufender WeCombi-Betrieb:** D9 (Dokumente), D12 (Schlösser), D11 („Meine Freigaben“), Begrenzung von D3 und D8 auf den jeweiligen Mandanten. Grund: Diese Punkte wirken bereits heute produktiv.
2. **d2 – Auswertung:** D7.
3. **d3 – Kataloge im Angebotsmodus:** D2, D5.
4. **d4 – Angebot aus Mail:** D6.
5. **d5 – Frachtmatrix-PDF-Prüfung:** D10.

Danach ist kein `/system/offers*`-Pfad mehr ohne `tenantReady`. Für Schritt 3 (Wenzel-Umschaltung) bleiben dann aus der Bestandsaufnahme vom 04.11.:
- Übernahmeprüfung der Wenzel-Angebote;
- Mandanten-PDF und Nummerierung ohne Wenzel-Sonderweg (`offer_settings`);
- KV-Einleitung;
- Versandschalter `TENANT_OFFER_DELIVERY`;
- Aufhebung von `LEGACY_OWNER_PENDING` für `offers`.

## 7. Prüfvorgaben je Teilpaket

- Lokal in der isolierten Arbeitskopie mit isolierter MariaDB. Keine produktiven Schreib- oder Versandtests.
- Für jede Route Fälle für:
  - Bestandsmandant, weiterer Mandant, Sysadmin ohne Mitgliedschaft;
  - Benutzer ohne Recht, gesperrtes Konto, Rollenentzug;
  - Anzeige, direkter Aufruf und POST nach derselben Regel.
- Wenzel-Bestandsweg vorher/nachher gleich (Angebotsmodus aus): Ansichten, Ergebnisse, Abfragezahl.
- Desktop und Mobil für jede sichtbare Änderung (Schlösser, Buttons in der Mandantenliste).
- Bei D3 und D8: Nachweis, dass Angebote anderer Mandanten unverändert bleiben.
- Vor Bereitstellung den Serverstand erneut per Hash abgleichen; Sicherung außerhalb des Projektordners.

## 8. Prüfgrenzen dieses Konzepts

- Laufzeitverhalten des Menüeintrags „Meine Freigaben“ für WeCombi nicht im Browser geprüft (aus Code abgeleitet).
- Ob die Mandanten-PDF-Matrixklassen eine Frachtmatrix-Prüfansicht tragen, ist nicht geprüft.
- Kartenzugriff (`AddressMapController`) für D9 noch nicht geprüft.
- Eigentum der Tarifsätze (`tenant_offer_resources`) produktiv nicht abgefragt.

## Umsetzungsstand 26.11.2026

- d3 (Kataloge, D2) mit Grundmandant GM-1 erledigt und hochgeladen (Server-Hash gleich).
- d2 (D7), d4 (D6), d5 (D10) lokal geprüft und im Projektordner bereitgestellt: `_manual/angebote-c2d-rest.md`, Manifest `_manual/angebote-c2d-rest-upload.json`. Hochgeladen (Hash geprüft 27.11.2026).
- Verbleibend ohne `tenantReady`: nur `/system/offers/price-adjustments` (D3, gesondertes Projekt). Vor Schritt 3 „Wenzel-Angebote umschalten“ zu entscheiden, wie die Preiswartung für Wenzel im Angebotsmodus erreichbar bleibt.
- d4-Grenze: WeMail (`/mail`) ist für weitere Mandanten nicht freigegeben; „Angebot aus Mail“ wirkt dort erst nach einer WeMail-Freigabe.

## Nutzerentscheidungen 26.11.2026

- **D3 neu – Globale Preiswartung:** wird in der definierten Form nicht mehr gebraucht; Preise werden direkt in den Angeboten erhöht („Preise erhöhen“). **Komplett entfernen:** Routen `/system/settings/price-adjustments` und `/system/offers/price-adjustments`, Seite, Menüeintrag „Preiswartung“, Buttons auf Bausteine/Leistungen. Tabellen bleiben unverändert (keine Datenbankänderung; `price_adjustment_runs` live leer).
- **WeMail für weitere Mandanten:** freigeben als **Grundfunktion** in allen Mandanten (wie die eigenen Microsoft-Mailkonten; Routenrechte bleiben). **Folgeaktionen je Fachbereich:** aktiv, wenn ihr Fachbereich im Mandanten freigegeben und sie mandantenfähig sind, sonst Schloss mit Tooltip (D12). Mandantenumfang: alle Mandanten, gemeinsamer Code; Wenzel unverändert.
- Umsetzung 26.11.2026: bereitgestellt mit `_manual/wemail-mandanten-preiswartung-upload.json` (hochgeladen, Hash geprüft 27.11.2026; die 2 Löschungen der Preiswartung sind offen, OP-016). Damit hat jeder `/system/offers*`-Pfad einen Mandantenweg; C-II-d ist vollständig.
