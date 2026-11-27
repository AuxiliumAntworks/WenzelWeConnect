# Kundenansichten Teilpaket 1 – Angebote (26.11.2026)

Status: hochgeladen (26.11.2026 per Hash bestätigt), Migration 557 wirksam (Tabelle und 12 Startrechte). `app/Views/customers/tenant-offers.php` liegt noch am Server und kann gelöscht werden. Nicht produktiv abgenommen.

Konzept und Entscheidungen: `_docs/mandantenfaehigkeit/paket-b2b-kundenansichten-konzept-2026-11-26.md` (E1, E2, A1, A2).

## Umfang (alle Mandanten im Mandantenweg; Wenzel-Bestandsweg unverändert)

- **Kunde → Reiter „Angebote & Ausschreibungen“, Teil Angebote:** gleiche Darstellung wie im Bestandsweg.
  - Bedienelemente: Livesuche, Filter Status und anbietendes Unternehmen, „Zurücksetzen“, „In Angebotsliste öffnen“, „Angebot anlegen“ und „Auswertung“.
  - Reihenfolge: zuletzt geändert zuerst.
  - Die eigene Mandanten-Kurzliste (`tenant-offers.php`) entfällt.
  - „Angebot anlegen“ erscheint nur mit dem Mandantenrecht „Angebot neu anlegen“, „Auswertung“ nur mit „Auswertungen ansehen“ (zusätzlich globales `offers.analytics` wie bisher).
- **Angebotslisten (`/system/offers` und Kundenbereich) im Mandantenweg:**
  - Je Zeile PDF, Bearbeiten und Freigabe nach Mandantenrecht und Objektbereich des Benutzers.
  - Status mit Freigabe- und Downloadangaben, Widerrufsvermerk und Umsatzpotenzial wie im Bestandsweg.
  - Feste Spaltenliste ohne große Textspalten.
- **Kunden-Angebotsauswertung** (`/system/customers/offer-analysis`, jetzt `tenantReady`): Im Mandantenweg zählen nur Angebote des Arbeitsmandanten im Rahmen der Leserechte.
- **Umsatzpotenzial im Mandantenweg:**
  - Neue Mandanten-Aktionsrechte „Umsatzpotenzial ansehen“ und „Umsatzpotenzial bearbeiten“. Sie gelten für Liste, Angebotsseite und Bearbeitungsseite; bisher galt dort das globale Recht `offers.sales_potential`.
  - Die Pflege erfolgt unter Rechteverwaltung → Angebotsrechte im neuen Abschnitt „2 Umsatzpotenzialfunktionen“, mit eigener Änderungshistorie.
  - Die Route `/system/offers/sales-potential` verlangt nur noch `offers.view` und `offers.edit`. Der Bestandsweg prüft `offers.sales_potential` weiterhin im Dienst, bei Anzeige und Speichern.

## Gesonderte Korrektur im Wenzel-Bestandsweg (Nutzerentscheidung 26.11.2026)

- **Befund (live geprüft 26.11.2026):** Die Kundenseite zeigte im Bestandsweg Angebote aller Mandanten, weil die Abfrage nicht nach Mandant filterte. Betroffen waren 22 Angebote (GlobalMind 3, WeCombi 19) bei 20 Kunden.
- **Korrektur:** Reiter „Angebote“, Zähler und Kunden-Angebotsauswertung zeigen und zählen im Bestandsweg nur noch Angebote des Bestandsmandanten; Angebote ohne Mandant gelten wie bisher als Bestandsmandant (live: keine). Darstellung und Bedienung bleiben unverändert.
- Sichtbare Wirkung für Wenzel-Benutzer: Bei diesen 20 Kunden verschwinden die fremden Angebote, und Angebotszähler, Reiter-Zahl und Auswertung sinken entsprechend.
- **Geprüft:** Testfall mit Angeboten zweier Mandanten beim selben Kunden (Liste, Zähler, Auswertung). Ohne Korrektur schlägt er fehl. Browser Desktop und Mobil: Bestandsweg vorher 4 Angebote, nachher nur das Wenzel-Angebot („1 von 1“), Darstellung gleich.

### Nachtrag Ausschreibungen (Nutzerentscheidung 26.11.2026, eigenes Paket `kundenseite-ausschreibungen-upload.json`)

- Gleiches Muster bei Ausschreibungen: Live erschien 1 WeCombi-Ausschreibung bei 1 Kunden auf der Wenzel-Kundenseite. Liste und Zähler zeigen im Bestandsweg jetzt nur Ausschreibungen des Bestandsmandanten (ohne Mandant = Bestandsmandant; live keine).
- Geprüft: Testfall mit Ausschreibungen zweier Mandanten und ohne Mandant (ohne Korrektur rot). Browser Desktop und Mobil: vorher 2 Ausschreibungen (inkl. WeCombi), nachher nur die Wenzel-Ausschreibung, Layout gleich.
- Upload: in Teilpaket 2 enthalten (`kundenansichten-ausschreibungen-upload.json`); das Einzelpaket `kundenseite-ausschreibungen-upload.json` ist ersetzt und nicht separat hochzuladen.

## Migration 557

- Legt `tenant_sales_potential_action_permission_audit` an.
- Startwert: In allen Mandanten mit Angebotsrichtlinie erhalten die Rollen „Administrator“ (`admin`) und „Kundenbetreuer“ (`sales_external`) beide Rechte, nur wo noch kein Wert besteht (`INSERT IGNORE`).
- Lokal geprüft: zweimal auf dem Live-Schema-Abbild (nur DDL) mit synthetischen Rollen; im MariaDB-Test wiederholbar, bestehende Verweigerung bleibt erhalten.
- Live-Stand 26.11.2026: Alle drei Mandanten haben die Rollencodes `admin` und `sales_external` sowie eine Angebotsrichtlinie.

## Prüfungen (lokal)

- Neuer Test `tests/tenant_customer_offer_views_mariadb_test.php`:
  - Startwerte der Migration und Wiederholbarkeit.
  - Zeilenaktionen gleich der Objektberechtigung je Angebot, für Mitglied, persönliche Verweigerung und Sysadmin; fremder Mandant ausgeschlossen.
  - Feste Spaltenliste.
  - Potenzialspalte mit und ohne Recht.
  - Auswertungsfilter.
  - Rechteverwaltung: Laden, Speichern mit Protokoll, fremde Rolle abgewiesen.
- `tenant_offer_sales_potential_mariadb_test`: auf Mandantenrechte umgestellt. Mit dem alten Code schlägt der Test fehl.
- Angepasst an die neuen Regeln: `offer_lists_shared_table_test`, `customer_offer_analysis_test`, `offer_sales_potential_locked_test`, `tenant_offer_detail_action_routes_test`.
- Unverändert grün gegenüber der Basis: Workflow-, Rechte-, Scope-, Freigabe-, Sysadmin-, Rollenstandard- und Widerrufstests; `composer check`.
- In der Basis bereits rot, unverändert: `monolith_growth_guard`, `router_declarative_permissions`, `mobile_offer_customer_lists`, `tenant_price_request_access_web`, `tenant_area_releases_mariadb`.
- Browser (Testdatenbank aus Live-Schema plus synthetischen Daten, Desktop 1440 und Mobil 390):
  - Bei WeCombi entspricht der Angebotsteil des Kunden-Reiters dem Wenzel-Bestandsweg; mit altem Code fehlten Filter, Buttons und Zeilenaktionen.
  - `/system/offers` bei WeCombi zeigt jetzt PDF und Bearbeiten.
  - Die Auswertung zählt nur WeCombi-Angebote.
  - Der Rechteabschnitt wurde auf Desktop und Mobil geprüft und über das echte Formular gespeichert (zwei Protokolleinträge).
  - Nachweise: `/private/tmp/wc-gm1-web/cap/` (flüchtig).
- Leistung: Im Mandantenweg kommen je Listenseite 2 Rechteabfragen (Potenzial) und 3 gebündelte Aktionsabfragen dazu, unabhängig von der Zeilenzahl. Die Anreicherungen laufen je höchstens einmal und nur bei passenden Zeilen. Eine Messung unter Last ist nicht erfolgt.

## Offen

- Das Angebotsformular im Mandantenweg zeigt und speichert das Umsatzpotenzial weiterhin nicht (`TenantOfferWriter`). Das gehört zur Angebots-Umschaltung.
- Papierkorb-Link in `/system/offers` im Mandantenweg: lokal ausgeblendet (lokaler Schalter); nicht Teil des Pakets.
- Nach dem Upload: als WeCombi- bzw. GlobalMind-Benutzer Kunde → Angebote, `/system/offers`, Auswertung und Rechteverwaltung prüfen (Desktop/Mobil, normales Neuladen).

## Rückweg

Sicherung `../WeConnect-Sicherungen/20261126-kundenansichten-angebote/` (15 Dateien inkl. `tenant-offers.php`, SHA256SUMS, LIESMICH.md mit SQL für die Rechte-Rücknahme).

## Teilpaket 2 – Ausschreibungen (26.11.2026, bereitgestellt)

Status: hochgeladen (26.11.2026 per Hash bestätigt); `app/Views/customers/tenant-tenders.php` am Server noch löschen.

- **Kunde → Reiter „Angebote & Ausschreibungen“, Teil Ausschreibungen:** gleiche Darstellung im Bestands- und Mandantenweg.
  - Kopf mit „In Ausschreibungsliste öffnen“ und „Ausschreibung anlegen“.
  - Zählerzeile.
  - Tabelle mit Verantwortlich (Bearbeiter oder Inhaber), Priorität, Einreichfrist (rot, wenn überfällig; orange innerhalb von 7 Tagen), Status, „Details“ und Bearbeiten.
  - Leerzustand mit „Ausschreibung anlegen“.
  - Reihenfolge nach Einreichfrist und letzter Änderung.
  - Die eigene Mandanten-Kurzliste (`tenant-tenders.php`) entfällt.
- **Rechte im Mandantenweg:** wie in der Ausschreibungsliste des Mandantenwegs.
  - Anlegen und Bearbeiten: globales `tenders.edit` plus Schreibstufe „Ausschreibungen“ im Mandanten, nicht im Ansichtswechsel.
  - Liste: nur Ausschreibungen des Mandanten im Rahmen der Leserechte und der Kundenbeziehung.
  - Ist der Bereich nicht freigegeben, erscheinen die Buttons gesperrt mit Tooltip.
  - Detail- und Bearbeiten-Links tragen den Mandanten.
- **Wenzel-Bestandsweg:** nur der Mandantenfilter aus der gesonderten Korrektur. Text, Buttons und Links sind vorher und nachher gleich, das Desktop-Bild ist pixelgleich.
- **Geprüft:**
  - Testfälle für Mandantenzeilen: nur eigener Mandant, Priorität, Verantwortliche, Reihenfolge, Schreibstufe je Mandant.
  - `tenant_customer_tenders_mariadb_test`: 22 Teilprüfungen wie in der Basis (lokal mit `memory_limit=1G`, die Basis bricht ohne ebenso ab).
  - Browser WeCombi, Desktop und Mobil: alter Stand nur Titel/Status/Frist, neuer Stand voller Umfang. Alle Linkziele öffnen im Mandantenweg (Detail, Bearbeiten, Liste mit Kundenfilter, Anlage mit Kunde; lokal mit `TENANT_TENDER_WORKFLOWS=1` wie live).
- **Upload:** 3 Dateien, `app/Views/customers/tenant-tenders.php` am Server löschen, keine Migration. Sicherung `../WeConnect-Sicherungen/20261126-kundenansichten-ausschreibungen/`.

## Teilpaket 3 – Leads (26.11.2026, bereitgestellt)

Status: hochgeladen (`show.php` 26.11.2026 per Hash bestätigt); `app/Views/customers/tenant-leads.php` am Server noch löschen.

- **Kunde → Reiter „Leads“:** gleiche Darstellung im Bestands- und Mandantenweg.
  - Erklärtext, „Alle öffnen“, „Lead erfassen“.
  - Schnellfilter sowie Filter Art, Status und Verantwortlich, „Zurücksetzen“, Zähler.
  - Tabelle mit Datum, Art, Betreff, Angebot, Verantwortlich, Status.
  - Die eigene Mandantenansicht (`tenant-leads.php`) entfällt.
- **Mandantenweg:**
  - Daten wie bisher: mit freigegebenem Leads-Bereich die Bestandsabfrage mit Mandanten-Lesefilter und geschützter Angebotsnummer; sonst die Leseliste mit Art, Zeiten und Verantwortlichen (Angebot leer).
  - Links tragen den Mandanten.
  - „Lead erfassen“ erscheint nach dem Mandanten-Schreibrecht (`TenantLeadWriter::allowed`); bei nicht freigegebenem Bereich gesperrt mit Tooltip.
- **„Vorstellung senden“ (Nutzerentscheidung 26.11.2026):** Mandantenfähig wird sie über ein eigenes Paket „Newsletter-Mandantenmodus“. Bis dahin ist der Button bei weiteren Mandanten gesperrt mit Tooltip. Er wird aktiv, sobald die Vorstellungsroute im Mandanten freigegeben ist (`TenantAreaBoundary::opens`).
- **Wenzel-Bestandsweg:** unverändert. Text, Buttons und Links sind gleich, das Desktop-Bild ist pixelgleich.
- **Geprüft:**
  - `tenant_customer_leads_mariadb_test`: 17 Teilprüfungen wie in der Basis.
  - Neuer Quelltest `customer_tenant_leads_view_test`.
  - Ausschnitt für den Transportpreis-Test: neue Startmarke, PHP gültig.
  - Browser WeCombi, Desktop und Mobil: voller Umfang; Liste und Anlage öffnen.
- **Befund außerhalb des Pakets:** Die Lead-Detailseite (`LeadController.php:810`, `campaignForSystemLead`) scheitert bei weiteren Mandanten ohne Newsletter-Mandantenmodus mit „Dieser Versandbereich ist noch nicht freigegeben“. Das gilt auch im unveränderten Code. Live ist noch kein Lead von GlobalMind oder WeCombi vorhanden. **Nutzerentscheidung 26.11.2026: beheben.** Die Kampagne wird nur abgefragt, wenn der Newsletter im Mandanten verfügbar ist (`NewsletterTenantScope::menuTypes()`). Bereitgestellt als `_manual/lead-detail-newsletter-upload.json` (1 Datei). Geprüft: WeCombi-Lead-Detail lädt; Wenzel-Lead-Detail vorher und nachher gleich; 56 Lead-Tests mit gleichem Ergebnis wie die Basis.
- **Befund Darstellung (unverändert, Bestand):** Auf Mobil ist die Lead-Tabelle eng und horizontal scrollbar, in beiden Wegen gleich.
- **Upload:** 2 Dateien, `app/Views/customers/tenant-leads.php` am Server löschen, keine Migration. `public/assets/admin/customer-tenant-leads.js` wird nicht mehr eingebunden (am Server unschädlich). Sicherung `../WeConnect-Sicherungen/20261126-kundenansichten-leads/`.

## Teilpaket 4 – Zuständigkeit (26.11.2026, bereitgestellt)

Status: hochgeladen und Migration 559 ausgeführt (26.11.2026 per Hash und Spaltenprüfung bestätigt).

- **Z1 – Direktpflege im Mandantenweg:** Der Block „Zuständigkeit Angebote“ zeigt wie bei Wenzel die Auswahl „Innendienst Standard“ und „Kundenbetreuer Standard“ mit „Zuständigkeit speichern“.
  - Neuer Dienst `TenantCustomerOfferContacts`: ändert nur diese zwei Felder in `customer_tenant_relations` des Arbeitsmandanten.
  - Auswahl nur aus Ansprechpartnern des Mandanten.
  - Mandantenrecht „Mandantenwerte bearbeiten“ (`action.customers.edit`), Mandantenzugriff, freigegebener Arbeitsbereich, Audit in `customer_tenant_audit`.
  - Kundenbetreuer wie bisher: nur mit Zuordnungsrecht oder wenn leer (füllen, nicht ersetzen).
  - Gleicher Einstieg `POST /system/customers/default-offer-contacts`, jetzt `tenantReady`; der Bestandsweg bleibt unverändert.
  - „Ansprechpartner verwalten“: gesperrt mit Tooltip, wo die Seite im Mandanten nicht freigegeben ist (bisher Link auf eine Sperrseite).
- **Z2 – Kundenbetreuer-Änderungsanfragen mandantenfähig:**
  - Migration 559: `tenant_id`; bestehende Anfragen erhalten den Bestandsmandanten. Live 26.11.2026: 4 offene Kundenanfragen; deren Vorwert `NULL` ist in der Sicherung beschrieben.
  - Anlage im Arbeitsmandanten: bisheriger Wert und Auswahl stammen aus dem Mandanten.
  - Genehmigung: Bei weiteren Mandanten wird nur der Mandantenwert geschrieben, mit Audit; beim Bestandsmandanten bleibt der bisherige Weg (`customers` + Spiegel).
  - Prüfliste und Entscheidung nur für Mandanten mit Zugriff (Sysadmin: alle). Live-Prüfer Benutzer 1 und 3 sind Wenzel-Mitglieder und verlieren keine Sicht.
  - Benachrichtigung nur, wenn der Empfänger Zugriff auf den Mandanten hat.
  - Prüfseite zeigt „Mandant: …“; „Kunde / Angebot öffnen“ öffnet den Kunden im Mandanten.
  - Routen `tenantReady`, Bereich Kunden.
  - Ohne Migration (Spalte fehlt) arbeitet der Ablauf wie bisher.
- **Wenzel-Bestandsweg:** Der Block ist pixelgleich (Desktop/Mobil).
- **Geprüft:**
  - Neuer MariaDB-Test `tenant_customer_responsibility_mariadb_test`:
    - Direktpflege: nur Mandantenwerte, fremder Kontakt, Kundenbetreuer-Regel, ohne Recht, ohne Beziehung, Audit.
    - Anfragen: Migration wiederholbar, Mandantenwerte und -auswahl, Prüfer ohne Zugriff, Genehmigung nur im Mandanten.
  - Migration 559 zweimal auf dem Live-Schema-Abbild.
  - Sales-Assignment-, Struktur- und Routentests wie in der Basis; `composer check`.
  - Browser WeCombi:
    - Block alt (nur „Betreuung bearbeiten“) gegen neu (Auswahl).
    - Speichern über das Formular schreibt nur die WeCombi-Werte.
    - Anfrageseite mit WeCombi-Auswahl; Prüfseite mit „Mandant: WeCombi“, Desktop und Mobil.
  - Projektstand in frischer Kopie getestet: parallele Routen erhalten, Migration wegen paralleler 558 als 559 nummeriert.
- **Upload:** Migration 559 einzeln, 8 App-Dateien. Sicherung `../WeConnect-Sicherungen/20261126-kundenansichten-zustaendigkeit/`.

## Teilpaket 5a – Dokumente (26.11.2026, bereitgestellt)

Status: lokal geprüft und im Projektordner bereitgestellt (`_manual/kundenansichten-dokumente-upload.json`). Nicht hochgeladen.

- **Befund:** Live ist der Dokumentmodus aktiv; alle Dokumentrouten sind `tenantReady`. `/system/documents` war in `TenantAreaBoundary` aber keinem Fachbereich zugeordnet. Bei GlobalMind und WeCombi führten „Alle Dokumente“, „Neues Anschreiben“, Upload und Detail daher auf „Bereich nicht freigegeben“.
- **Änderung (D1):**
  - `/system/documents` gehört zum Bereich „Kunden“.
  - Auf der Kundenseite erscheinen „Alle Dokumente“ und „Neues Anschreiben“ gesperrt mit Tooltip, wo der Bereich nicht freigegeben ist.
  - Rechte unverändert: Dokumentrechte je Mandant (`documents.edit`, `documents.upload`, `documents.download`).
  - Auch die Navigationseinträge zu Dokumenten öffnen damit bei Mandanten mit freigegebenem Kundenbereich.
- **Geprüft:**
  - Bereichs-, Routen- und Dokumenttests wie in der Basis; `customer_document_unavailable_view_test` um die Mandantenhilfen ergänzt.
  - Browser WeCombi: Dokumentliste und „Anschreiben erstellen“ öffnen (vorher 403); Upload über den Kunden-Reiter speichert mit Mandant WeCombi.
  - Wenzel-Reiter pixelgleich (Desktop/Mobil).
- **Upload:** zusammen mit 5b (siehe unten), 7 Dateien, keine Migration.

## Teilpaket 5b – Adresskarten-Werkzeug (26.11.2026, bereitgestellt, gemeinsames Upload-Paket mit 5a)

- **Ausgangslage:** Die Mandanten-Kartendienste (Leser, Schreiber mit signierten Formularen, Versionsprüfung und Wiederholschutz, PDF-Kontext, Dateiablage, Aktionsrechte) sind seit 20.10.2026 vorhanden. Sie waren aber nicht an das Werkzeug angeschlossen.
- **Änderung (D2):**
  - `AddressMapController` erhält einen Mandantenzweig für Seite, Vorbereiten (Kundenadressen), Liste/Laden, Speichern, Löschen und PDF.
  - Die Routen sind `tenantReady`; `/system/tools/address-map` gehört zum Bereich „Kunden“.
  - Liste und Laden liefern ein signiertes Speicherformular, das `address-map.js` mitsendet. Ein unsigniertes, abgelaufenes oder fremdes Formular wird nie ausgeführt; der Server antwortet mit 409 und einem frischen Formular („Bitte erneut speichern“).
  - Im Kunden-Reiter erhält jede Karte ein signiertes Löschformular (aktueller Stand, Recht „Karten löschen“).
  - Rechte: `customers.edit` sowie die Mandantenrechte „Karten verwenden/speichern/löschen/PDF“.
  - „Lead zuordnen“ bleibt im Mandantenweg gesperrt; die Lead-Zuordnung aus dem Werkzeug ist ein eigener Bestandsablauf.
- **Geprüft:**
  - Browser WeCombi, Testdatenbank mit lokaler Testkachel statt externem Kartendienst: Werkzeug öffnet; Liste mit Formular; unsigniert → 409 mit Formular; signiert speichern (neu und Aktualisierung); Laden; PDF; Löschen aus dem Kunden-Reiter. Alles mit Mandant WeCombi und Wiederholschutz-Beleg.
  - Wenzel: Kunden-Reiter pixelgleich, Werkzeug inhaltlich gleich.
  - Karten- und Dokumenttests (auch MariaDB) wie in der Basis.
  - Nicht geprüft: Speichern per Klick im Werkzeug mit echter Geokodierung (lokal kein Geodienst); geprüft wurde der Server-Ablauf per Formularaufruf, der Client nur per Syntaxprüfung.
- **Befund (Entscheidung offen):**
  - Live hat GlobalMind ein eigenes Kartenbriefpapier.
  - WeCombi hat keins und erbt den Grundwert; der ist dieselbe Datei wie Wenzels Angebotsbriefpapier. Karten-PDFs von WeCombi tragen damit Wenzels Briefpapier.
  - Das gilt schon heute für Karten-PDFs in WeCombi-Angeboten, ist also nicht neu durch dieses Paket.
  - **Nutzerentscheidung 26.11.2026:** WeCombi erhält ein eigenes Kartenbriefpapier. Keine Codeänderung: Einstellungen → Design im Mandanten WeCombi, „Briefpapier für Angebote“ als eigenen Wert hochladen. Der Mandantenweg verwendet diesen Wert für Karten-PDFs; das Briefpapier der Angebots-PDFs kommt weiterhin vom anbietenden Unternehmen.
- **Upload:** 7 Dateien laut `_manual/kundenansichten-dokumente-upload.json`, keine Migration. Sicherung `../WeConnect-Sicherungen/20261126-kundenansichten-dokumente/`.

## Teilpaket 6 – Umsätze (26.11.2026, bereitgestellt)

- **Entscheidungen:** E3 (voller Umfang, nur Umsätze des Mandanten, Konzern gemeinsam) sowie U1–U3 vom 26.11.2026:
  - U1: ein Block je Währung, keine Summen über Währungen hinweg; bei einer Währung entspricht der Reiter dem Bestandsweg.
  - U2: „Externe Nummern“ und „Umsätze einlesen“ auch im Mandantenweg, nur mit dem globalen Recht revenue.manage.
  - U3: Die Jahresauswahl wird je Unternehmen in der Sitzung gemerkt (bisher wirkungslos, weil der Sitzungsstand nicht übergeben wurde). Gilt für beide Wege, im Mandantenweg je Mandant getrennt.
- **Änderung:**
  - Der Umsatz-Reiter ist in die gemeinsame Ansicht `app/Views/customers/revenue.php` ausgelagert; beide Wege verwenden sie. `tenant-revenue.php` entfällt.
  - Die Mandanten-Eingrenzung (`TenantCustomerRevenue::scope()`) gilt für Unternehmen, Konzern, Jahre und Zähler: Bereich „Umsätze“ freigeschaltet, Mandanten-Leserecht, nur Buchungen des Mandanten mit stimmiger Adresse und externer Nummer.
  - `RevenueReportingService` hat einen zusätzlichen Währungsfilter.
  - `revenue-charts.js` übernimmt die Währung aus der Diagrammkonfiguration (Standard EUR, für EUR unverändert). Auf der Kundenseite wird das Skript mit einer Inhaltsversion geladen statt mit festem `?v=1385`.
- **Geprüft (lokal, Testdatenbank mit Live-Schema und synthetischen Daten):**
  - Wenzel im Bestandsweg: Reiter desktop und mobil byte-identisch zur Basis.
  - WeCombi im Mandantenweg: Blöcke CHF und EUR getrennt, Achsen und Legenden in der jeweiligen Währung. Eine GlobalMind-Buchung für dasselbe Unternehmen erscheint nicht.
  - Jahresauswahl: 2025 und „Gesamt“ bleiben gemerkt; ein ungültiges Jahr fällt auf die gemerkte Auswahl zurück.
  - Tests: Ansichtstest neu; die MariaDB-Tests zur Umsatz-Mandantenfähigkeit laufen wie in der Basis.
- **Hinweis:**
  - Live ist der Bereich „Umsätze“ bei keinem Mandanten freigeschaltet. Der Mandantenweg zeigt erst nach der Freischaltung durch den Sysadmin Umsätze.
  - Mobil brechen schmale Tabellenspalten wie im Bestandsweg um; bei Fremdwährungen steht dort der Code statt „€“.
- **Upload:** 7 Dateien laut `_manual/kundenansichten-umsaetze-upload.json`, keine Migration. Auf dem Server `app/Views/customers/tenant-revenue.php` löschen. Sicherung `../WeConnect-Sicherungen/20261126-kundenansichten-umsaetze/`.

## Lead-Zuordnung aus dem Kartenwerkzeug (26.11.2026, bereitgestellt)

- **Änderung:**
  - Die Auswahlseite `/system/tools/address-map/lead` ist `tenantReady`.
  - `LeadAddressMapService::selection()` akzeptiert nur Karten des eigenen Mandanten (gleiche Regel wie `assign()`).
  - Der Knopf „Lead zuordnen“ im Kunden-Reiter erscheint nur, wenn Auswahlseite und Speicherweg (Bereich Leads) offen sind.
- **Behobener Fehler:** Die Lead-Zuordnung lehnte Mandanten-Karten ab, weil ihre Bilddatei unter `tenants/<Mandant>/` liegt („Ungültige Kartendatei.“). Das betraf auch den bereits freigegebenen Weg über die Lead-Detailseite. Mandanten-Karten werden jetzt wie bei der Angebotszuordnung über `TenantAddressMapFiles` geprüft; Karten ohne Mandant laufen wie bisher (live: 2 Karten, beide ohne Mandant).
- **Geprüft (lokal, synthetisch):**
  - WeCombi: Karte im Werkzeug angelegt; die Auswahl zeigt nur die WeCombi-Leads des Kunden. Die Zuordnung wird gespeichert und erscheint im Lead unter „Dokumente“ mit Öffnen/PDF/Entfernen.
  - Eine unbekannte Karte wird mit 422 abgewiesen.
  - Der neue Testteil (fremde Mandanten-Karte in der Auswahl) scheitert mit dem alten Code und besteht mit dem neuen. Die übrigen Karten-Tests laufen wie in der Basis.
- **Hinweis (Bestand, nicht geändert):** Die Auswahlseite hat ihren Rücksprung in einer eigenen Aktionsleiste statt über `page_back_action()`.
- **Upload:** 3 Dateien laut `_manual/lead-kartenzuordnung-upload.json`, keine Migration.

