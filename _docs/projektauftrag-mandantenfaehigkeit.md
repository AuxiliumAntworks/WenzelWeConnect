## 27.11.2026 – Wenzel umgeschaltet (Kunden, Leads, Umsätze, Angebote)

Lesend geprüft am 27.11.2026 (prod-read):
- **Freigaben:**
  - Wenzel (1): Kunden, Leads, Umsätze, Angebote, Ausschreibungen. Kunden, Leads und Umsätze seit 26.11. 17:19–17:20, Angebote seit 27.11. 06:29.
  - GlobalMind (2) und WeCombi (3): Kunden, Leads, Angebote, Ausschreibungen.
  - Umsätze sind nur für Wenzel freigeschaltet.
- **Wenzel-Rechte:** Migration 562 ausgeführt. Kein Rechteverlust gegenüber den globalen Rollen, außer bewusst `customers.delete` (W1); Benutzer 19 ist Administrator (W2).
- **Nummernkreis:** bei der Angebotsfreigabe angeglichen (Protokoll 24): Angebote 1038, KV 5 (W9).
- **Portal-Links:** Migration 564 ausgeführt, 1.060 aktive Wenzel-Links gebunden (W10). Neue Wenzel-Angebote nutzen befristete Kundenlinks (W11).
- **Newsletter-Mandantenmodus:** aktiv (Migration 561); Wenzel alle Versandarten, GM/WeCombi Firmenvorstellung.
- **Kundenansichten (B-II-b, E1–E4):** Teilpakete 1–6, Lead-Kartenzuordnung und Kundenspiegel in beide Richtungen sind umgesetzt.
- **Nach der Angebotsfreischaltung behobene Live-Befunde:**
  - PDF lehnte Bildnamen im Altformat ab.
  - Innendienst wurde beim Neuanlegen nicht vorbelegt.
  - PDF brach bei Tabellenzeilen mit überzähligen Zellen ab.
  - Alle drei Korrekturen sind hochgeladen (Hash gleich).
- **Erledigt 27.11.2026:** Die systematische Suche nach zu strengen Datenprüfungen in der gesamten PDF-Vorbereitungskette ist abgeschlossen; sie fand sechs Altdatenfälle plus die Kindverweise in `TenantOfferCalculationAccess`. Korrigiert und hochgeladen sind außerdem die Destinations-Symbole und das Duplizieren alter Kopien (`_manual/pdf-altdaten-toleranz.md`). Live bestätigt sind 1021, 794 und 605. Noch offen: Live-Abnahme der übrigen Fälle und die Prüfung der Bilddateien (OP-015).
- **28.11.2026 – GM-4 Altdaten:** Migration 566 bereitgestellt. Sie ordnet 1.452 Zeilen ohne Mandant Wenzel zu (Preisanfragen, Newsletter, CAS-/Shipping.net-Nummern, alter Outlook-Eingang, Protokolle), nur Daten. Hochgeladen und ausgeführt, lesend bestätigt (0 Zeilen ohne Mandant). Lesend geprüft: Die Pakete C-II-d-Rest und WeMail/Preiswartung sind hochgeladen (Hash gleich); offen sind nur die 2 Löschungen in OP-016. Details: `../_manual/gm4-altdaten.md`.
- **28.11.2026 – GM-5 Schritt 1 (Fehler zulasten anderer Mandanten):** hochgeladen, Migration 567 ausgeführt und lesend bestätigt. Behoben sind Protokollmandant beim TL-Import (Migration 567 korrigiert 575 Ansprechpartner und 732 Protokollzeilen), TL-Nummer in der Adresspflege und Mandantenfilter der Ausschreibungsauswertung. Bestandsaufnahme und Reihenfolge stehen im Grundmandant-Konzept, Abschnitt 11. Details: `../_manual/gm5-fehler-mandant.md`.
- Dokumente: `mandantenfaehigkeit/wenzel-umschaltung-vorbereitung-2026-11-26.md`, `../_manual/wenzel-umschaltung-kunden.md`, `../_manual/wenzel-umschaltung-angebote.md`, `../_manual/newsletter-mandantenmodus.md`.

## 26.11.2026 – Schritt 3: Kunden-Detailseite zuerst (Nutzerentscheidung)

Lesend geprüft am 26.11.2026:
- Wenzel: Kundenwerte vollständig übernommen (3.532, 0 fehlend, 0 abweichend), 1.057 Angebote mit Mandant Wenzel.
- Mandanten-Nummernkreis Wenzel 608, Bestandsweg 1032: vor der Angebots-Umschaltung angleichen.
- Die Angebots-Freigabe setzt die Kunden-Freigabe voraus. **Nutzerentscheidung:** Die Kunden-Detailseite wird für alle Mandanten generisch auf vollen Umfang ausgebaut. E1: Mandantenrechte. E2: Listenaktionen mit Recht. E3: Umsätze voll je Mandant, je Währung. E4: Reihenfolge Angebote, Ausschreibungen, Leads, Zuständigkeit, Dokumente, Umsätze. Konzept: `mandantenfaehigkeit/paket-b2b-kundenansichten-konzept-2026-11-26.md`.

## 25.11.2026 – Ist-Stand und Konzept „Grundmandant“

**Lesend geprüft am 25.11.2026 (SQL, Schalter, Hash); überholt die Angaben vom 12.11.:**
- Bereichsfreigaben live: Wenzel nur Ausschreibungen (Kunden/Angebote durch `LEGACY_OWNER_PENDING` gesperrt); Global Mind Kunden, Ausschreibungen und **Angebote (seit 16.11.2026)**; WeCombi Kunden, Angebote, Ausschreibungen.
- Schalter live = lokal: `TENANT_OFFER_READS`, `TENANT_OFFER_TRASH`, `TENANT_OFFER_DELIVERY`, `TENANT_PUBLIC_OFFER_LINKS`, `TENANT_CUSTOMER_READS`, `TENANT_DESIGN_PARAMETERS` = 1; `TENANT_OFFER_STATUS_WRITES`, `TENANT_OFFER_COMMENTS` nicht gesetzt.
- Angebote live: Wenzel 1055, Global Mind 3, WeCombi 23. 19 `/system/offers*`-Deklarationen ohne `tenantReady`.
- C-II-d: D7, D10 entschieden, D5 entfallen (25.11.2026). **Nutzerentscheidung Reihenfolge 25.11.2026:** zuerst Konzept Grundmandant, dann C-II-d vollständig.
- Konzept mit Bestandsaufnahme und offenen Entscheidungen G1–G7: `mandantenfaehigkeit/grundmandant-konzept-2026-11-25.md`.

## 12.11.2026 – Ist-Stand Angebote und Konzept C-II-d

**Lesend geprüft am 12.11.2026 (Server-Hash, SQL, Schalter); überholt die Aussagen zum Angebotsbetrieb im Abschnitt 02.11. unten:**
- `TENANT_OFFER_READS=1` live und lokal. Bereichsfreigabe Angebote: **WeCombi seit 09.11.2026 frei (20 Angebote)**, Global Mind und Wenzel nicht. Der Angebots-Mandantenpfad ist damit für WeCombi produktiv aktiv.
- Wenzel: Angebote und Kunden durch `TenantAreaReleases::LEGACY_OWNER_PENDING` nicht freischaltbar (servergleich).
- T3 (Vorlagenkopien) ist hochgeladen und für Global Mind und WeCombi angewendet.
- 22 Routendeklarationen unter `/system/offers*` ohne `tenantReady` (servergleich). Konzept mit offenen Entscheidungen D1–D12: `mandantenfaehigkeit/paket-c2d-uebriges-konzept-2026-11-12.md`. Danach Schritt 3 „Wenzel-Angebote umschalten“.

**Nutzerentscheidungen 12.11.2026 – Grundmandant (globale Regel in `AGENTS.md`, „Globale Grundwerte und Grundmandant“):**
- Die nachträgliche Mandanteneinführung wird so korrigiert, als hätte es immer einen Grundmandanten gegeben, von dem alle Mandanten abgeleitet werden.
- **Der Grundmandant ist ein neutraler, nicht operativer Mandant**, der Grundwerte und gemeinsame Kataloge hält. Wenzel, Global Mind und WeCombi werden gleich behandelt und davon abgeleitet; der Sonderweg „Bestandsmandant“ (`legacy_owner`) entfällt schrittweise. Grundwerte werden nur nach Rückfrage befüllt, welche Werte übernommen werden.
- **Reihenfolge:** C-II-d Teilpaket d1 (D9, D11, D12; behebt Fehler im laufenden WeCombi-Betrieb) fertigstellen, danach eigenes Konzept „Grundmandant“ mit Bestandsaufnahme – vor C-II-d d3 (Kataloge) und vor der Wenzel-Umschaltung.
- **D2** (Katalogpflege nur durch Wenzel) ist bis zu diesem Konzept zurückgestellt.

**Nutzerentscheidung 12.11.2026 – Preiswartung:** Die Preiswartung erfolgt auf Angebotsebene („Preise erhöhen“ je Angebot, mandantenfähig) und bleibt so. **Globale Wartungen sind ein gesondertes Projekt** (offen, nicht beauftragt). Bekanntes Risiko für dieses Projekt: Die globale Seite `/system/settings/price-adjustments` ändert beim Anwenden Angebotsinhalte und Tarifsätze aller Mandanten; produktiv wurde sie bis 12.11.2026 nie ausgeführt (`price_adjustment_runs` leer).

## 02.11.2026 – Projektstatus-Fortschreibung (Wiederaufnahme Mandantenfähigkeit)

Zusammenführung der Arbeitspakete seit der letzten Fortschreibung der Arbeitsliste (12./19.10.2026). **Grundlage ausschließlich die lokalen Paketdokumente, `_manual/CHANGELOG.md`, Uploadmanifeste und der lokale Git-Stand; in dieser Fortschreibung kein Server-, Datenbank- oder Konfigurationszugriff.** Angaben „serverseitig bestätigt“ stammen aus den jeweils genannten früheren lesenden Abgleichen und sind kein aktueller Produktivnachweis.

**Gesamtbild:** Der produktive Angebotsbetrieb läuft weiterhin ausschließlich auf dem bestehenden Wenzel-Weg. Kein Angebots-Mandantenpfad ist produktiv aktiviert; Global Mind/WeCombi bleiben ohne operative Freigabe (OP-010). Seit 19.10. wurden die Bausteine der vollständigen Angebots-Dokumentseite (Quellen, Lesemomentaufnahme, Originalmail, Adresskarten) mandantengebunden vorbereitet und teils hochgeladen; der Seiten-/Routenanschluss und die Aktivierung fehlen weiterhin. Zwischen 21.10. und 30.10. überwiegend fachliche Wenzel-Funktionen (Frachtmatrix/Maut, Transportaufträge/Dokumentbestellungen, Transportpreisliste, Frachtdaten-Konverter, Feiertage), die nicht Teil dieses Projektauftrags sind und hier nicht einzeln geführt werden.

| Paket | Datum | Belegter Stand laut Paketdokument | Offen |
| --- | --- | --- | --- |
| Kundendokumente (Teil von OP-008) | 19.10. | **Produktiv abgenommen** (Dokumentbetrieb, Originalablage, Layoutkorrektur, drei Testmails, öffentliches PDF; Testlink widerrufen). | WeMail-Postfachabweichung als separater ungeklärter Befund. |
| Angebotsdokumente: Quellen/Adresskarten-Regel | 19.10. | 4 Laufzeitdateien bereitgestellt; laut 20.10. serverseitig bestätigt. | Vollständige Dokumentübersicht, Seitenanschluss. `_manual/angebotsdokumente-quellen-adresskarten.md` |
| Angebots-Originalmail (Mandantenweg) | 19./20.10. | 7 Dateien servergleich; genehmigte Mailauswahl im Zielsystem Desktop/Mobil lesend abgenommen. Mandantenweg aus. | Produktive Importabnahme des Mandantenwegs. `_manual/angebots-originalmail-mandanten.md` |
| Angebotsdokumente: gemeinsame Lesemomentaufnahme | 20.10. | 3 Dateien serverseitig bestätigt (06:04 UTC); Panel 1.736 → 67 SQL-Abfragen bei 100 Dokumenten. Nicht an Route angeschlossen. | `AddressMapController` lädt Karten/PDF-Exporte noch nicht mandantengebunden – vor Seitenanschluss absichern. `_manual/angebotsdokumente-lesemodell.md` |
| Adresskarten: Rechte/Lesegrundlage | 20.10. | 3 Klassen serverseitig bestätigt. Produktiv 2 Karten, Mandantenspalte fehlt. | HTTP-Anschluss. `_manual/adresskarten-leseanschluss.md` |
| Adresskarten: Eigentümerschema/Übernahme | 20.10. | Migration 461 + CLI-Werkzeug; 3 Dateien serverseitig bestätigt. **Migration 461 produktiv nicht ausgeführt, keine Zuordnung.** | Migration, Bestandszuordnung mit Altbestandsentscheidung. `_manual/adresskarten-bestandszuordnung.md` |
| Adresskarten: Schreibanschluss | 20.10. | 6 Dateien inkl. Audit-ID-Korrektur serverseitig bestätigt (06:47 UTC). **Migration 462 nicht ausgeführt.** | Rechteverwaltung + Wenzel-Erstbelegung, Controller/Seite/JS, Altformular-Übergang. `_manual/adresskarten-schreibanschluss.md` |
| Adresskarten im Angebots-PDF | 20.10. | 2 Dateien serverseitig bestätigt (07:13 UTC). | Produktive PDF-Abnahme; alter Fehler `tenant_offer_pdf_map_parity_test.php custom long` (auch im Ausgangsstand). `_manual/adresskarten-angebots-pdf.md` |
| Adresskarten: Mandanten-Designbriefpapier | 20.10. | 5 Dateien bereitgestellt; zum letzten Abgleich **noch nicht auf dem Server**. Nicht angeschlossen. | Upload, Anschluss an Kartencontroller/LeadPdfService, Temp-Speicher-Prüfung vor Aktivierung. `_manual/adresskarten-design-pdf.md` |
| Kundenansicht bei gesperrtem Dokumentbetrieb | 22.10. | 2 Dateien bereitgestellt; Mandantenpfad bleibt geschlossen. | Upload, Serverabgleich, Abnahme. `_manual/kundenansicht-dokumentbereich-fehler.md` |
| Angebot 777 / Gruppenbetrieb | 22.10. | `OFFER_SERVICE_GROUPS=1` nach Freigabe produktiv wiederhergestellt, lokal gleich. 4 Laufzeitdateien bereitgestellt, nicht hochgeladen. | Herkunft des entfernten Schalters und zweiter Vorlagenaufruf **ungeklärt**. `_manual/angebot-777-grundbausteine.md` |
| Wenzel-Produktionsmodus | 22.10. | Produktiv `APP_ENV=local` vorgefunden; nach Sicherung `production` wiederhergestellt. | Herkunft ungeklärt. `_manual/wenzel-produktionsmodus-bestellmail.md` |
| Vollständiger Dateiabgleich lokal/online | 22.10. | 9.093 von 9.110 gemeinsamen Dateien bytegleich; `.env` gleich. | Online beobachtete Dateiänderungen, Verursacher ungeklärt. `_manual/dateiabgleich-2026-10-22.md` |
| Schriftliche Angebotsannahme (Grund-/Kontaktpaket) | 02.11. | Migration 475 und Grundpaket laut Paketdokument auf dem Server vorgefunden; Kontaktpaket mit Migration 476 bereitgestellt. | Produktiver DB-Status 475/476 ungeprüft. `_manual/angebotsannahme-unterschriftenblock.md` |
| Annahme ohne Leistungsgruppe / Katalogtyp | 02.11. | Policy-Korrektur ausgeliefert; Nachkorrektur 3 Dateien bereitgestellt (Hashes am 02.11. lokal bestätigt). | Upload, Abnahme; vollständige `tenant_offer_service_groups_mariadb_test.php` durch Testfixtures blockiert. |
| Annahme: Firmenname statt „Mandant“ | 02.11. | 8 Dateien inkl. Mandanten-PDF-Weg bereitgestellt (Hashes lokal bestätigt); Tests am 02.11. erneut bestanden. | **Serverabgleich vor Upload nicht durchgeführt**, Upload, Abnahme. `_manual/angebotsannahme-mandantenname.md` |

**Nutzerziel und -entscheidung 02.11.2026:** Jeder Mandant soll (1) Kundendaten, (2) Angebote und (3) Ausschreibungen in seinem eigenen Kontext bearbeiten können – in dieser Priorität. Die Lösung muss **unabhängig von der Anzahl der Mandanten** funktionieren: keine mandantenspezifischen Sonderwege, Codezweige oder fest hinterlegten Mandanten-IDs (auch nicht für Wenzel, Global Mind oder WeCombi); Werkzeuge wie eine reine Wenzel-Erstaktivierung genügen nicht. Ein weiterer Mandant wird ausschließlich über Einrichtung, Daten und protokollierte Freigaben betriebsbereit. Bestehender Wenzel-Betrieb, Bestandsschutz und Echtbetriebsschutz bleiben unverändert verbindlich.

**Nutzerentscheidungen 02.11.2026 (nach Code-/Dokumentanalyse aller drei Bereiche):**

1. **Aktivierung je Mandant und Bereich:** Produktive Freischaltung von Kunden, Angeboten und Ausschreibungen über eine protokollierte Datenbankfreigabe je Mandant und Bereich, gesetzt durch aktive globale Sysadmins; ersetzt die Bindung an `APP_ENV=local` (`OfferReadMode`) und die Wenzel-gebundenen Aktivierungswerkzeuge. Wenzel bleibt bis zur eigenen, gesondert abgestimmten Umschaltung auf dem bestehenden Weg.
2. **Gemeinsamer Kundenstamm:** Benutzer jedes Mandanten dürfen gemeinsame Stammdaten (Firmenname, UID, Adressen, Kunden-Ansprechpartner) ändern, wenn sie im jeweiligen Mandanten das zugehörige Recht besitzen; Änderungen werden mit Mandant und Benutzer protokolliert. Mandantenwerte (Betreuung, Status, Konditionen, Potential) bleiben getrennt.
3. **Ausschreibungen nur mandanteneigen:** Jede Ausschreibung gehört genau einem Mandanten (bestehender Code). Die in §3.3 beschriebene gemeinsame Ausschreibung mit getrennter Teilnahme wird damit **nicht** umgesetzt; §3.3 gilt insoweit als überholt.
4. **Angebote vollständig anbinden:** Bausteine, Kalkulation, Frachtmatrix, Leistungsgruppen und Preisanfragen erhalten vollständige Mandantenwege, bevor Angebote für weitere Mandanten freigeschaltet werden; keine Teilfreischaltung mit eingeschränkter Bearbeitung.

**Nutzerentscheidungen 02.11.2026 – Verwaltung der Mandantenfreigaben (Paket A):**

5. **Neue Einstellungsseite „Mandantenfreigaben“** statt CLI-Werkzeug; Entwurf ausdrücklich freigegeben: Karte in der Gruppe „Mandanten & Rechte“ (Übersicht und Menü Desktop/Mobil über `SettingsNavigationCatalog`), nur aktive globale Sysadmins; gemeinsamer Seitenkopf mit `page_back_action()`, Mandantenreiter (`wc-tenant-switcher`), Sections „Arbeitsbereich“, „Fachbereiche“ (Tabelle Bereich / Voraussetzungen / Status / Aktion, mobil als Karten) und „Änderungshistorie“ (letzte 20 Einträge); zusätzlicher Button in der Schnellnavigation der Mandantenpflege. Voraussetzungen werden je Mandant generisch geprüft; fehlende Voraussetzungen sperren die Aktion mit Begründung. Für Mandanten mit Altbestand (derzeit Wenzel) gehört die abgeschlossene Bestandsübernahme zu den Voraussetzungen.
6. **Arbeitsbereich ist ein eigener Schritt** vor den Fachbereichen (Mandant auswählbar/Anmeldung möglich); Fachbereiche werden einzeln freigeschaltet.
7. **Sperren erlaubt, mit Begründung:** Freischaltung und Sperre jederzeit möglich, jeweils nach Bestätigung mit Pflicht-Begründung (einzeiliges Textfeld), protokolliert mit Akteur und Zeitpunkt. Sperren beendet nur den Zugriff; Daten bleiben erhalten. Beim Speichern Sysadmin-Status, Version und Voraussetzungen innerhalb der Transaktion erneut prüfen.

**Produktivstand lesend geprüft 02.11.2026, 15:04:** Details und Nachweis siehe `mandantenfaehigkeit/mandantenfreigaben-konzept-2026-11-02.md` Abschnitt 1.1.

Korrekturen gegenüber der obigen Tabelle bzw. älteren Dokumenten:
- `customer_tenant_relations` ist produktiv vorhanden (775 Wenzel-Zeilen), der Zahlungs-Rollout ist aktiv.
- Die Tabelle aus Migration 462 existiert, obwohl die Paketdokumentation vom 20.10. „nicht ausgeführt“ meldet. Ob 461 angewendet ist, wurde nicht geprüft.
- `schema_migrations` verzeichnet nichts nach 396. Welche Migrationen ab 397 tatsächlich angewendet sind, ist **ungeklärt**.
- Bei den Ausschreibungen hat ein Datensatz keinen Mandanten.
- WeCombi teilt die Einstiegsdomain mit Wenzel.
- **Zweite Prüfung, 15:10:**
  - Alle 47 schemaändernden Migrationen von 397 bis 474 sind produktiv angewendet, auch **461/462**. OP-011 ist insoweit überholt; ob die Adresskarten den Mandanten zugeordnet wurden, ist noch ungeprüft.
  - Die Migrationen wurden laut Nutzer manuell über phpMyAdmin eingespielt.
  - Der Stand der reinen Datenmigrationen (u. a. 475/476) ist offen.
  - Ausschreibung **196** (22.10.2026, 11:15:30, Benutzer 5) hat keinen Mandanten. Ein möglicher Entstehungsweg ist der Rückfall auf den bisherigen Schreibweg ohne `TENANT_TENDER_WORKFLOWS=1`; die Ursache ist nicht belegt. Die Zuordnung entscheidet der Nutzer (siehe Konzept 1.2).

**Paket A (A1–A3) – Stand 02.11.2026 abends:**
- **Live-Stand:** vom Nutzer hochgeladen, Migrationen 477/478 eingespielt. Die lesende Nachprüfung ist bestanden (21/21 Dateien, Daten, 503 für Global Mind), die Seite ist auf dem Desktop im Live-System bestätigt. Kein weiterer Mandant ist freigeschaltet.
- **Abnahme:** Mobilansicht und Funktionsprüfung vom Nutzer am 02.11.2026 bestätigt. **Paket A ist produktiv abgenommen.** Details: `_manual/mandantenfreigaben.md`.
- **Ausschreibung 196:** `tenant_id = 1`, aber **ohne** Eintrag in `tenant_tender_write_audit` und mit unverändertem `updated_at`. Das Korrekturskript hat die Zuordnung damit nicht vorgenommen; der Weg bleibt ungeklärt. **Erledigt nach Nutzerentscheidung 02.11.2026:** Die Zuordnung zu Wenzel ist richtig, die Herkunft wird nicht weiter geklärt. Die nicht mehr benötigte Korrekturdatei `_database/operations/20261102_tender_196_wenzel.sql` wurde auf Nutzerwunsch gelöscht.
- **Nächste Schritte:** siehe Paket B-I.

**Paket B-I (Kundendaten für weitere Mandanten) – Stand 03.11.2026:**
- **Stand:** vom Nutzer hochgeladen, Migrationen 479/480 eingespielt. Die lesende Nachprüfung vom 03.11.2026 ist bestanden (33/33 Dateien, Schema wie erwartet, keine Fehlerlogtreffer). Kein Mandant ist freigeschaltet. Sichtprüfung und produktive Abnahme sind offen.
- **Konzept und Entscheidungen B1–B6:** `mandantenfaehigkeit/paket-b-kundendaten-konzept-2026-11-02.md`. Übergabe und Prüfabfragen: `_manual/kundendaten-mandanten.md`. Upload-Liste: `_manual/kundendaten-mandanten-upload.json`.
- **Lokale Prüfung:** 7 neue und 24 geänderte Laufzeitdateien. Die Bestandstests verhalten sich gleich wie im Stand von Paket A, die neuen Tests sind grün, der Ablauftest mit Global Mind lief zweimal grün, die Wenzel-Performance ist unverändert.
- **Serverabgleich und Sicherung:** Der lesende Serverabgleich vom 03.11.2026 entspricht dem Stand von Paket A. Die Sicherung liegt unter `../WeConnect-Sicherungen/20261103-kundendaten-mandanten/`.
- **Nächste Schritte:**
  1. Sichtprüfung und Abnahme durch den Nutzer.
  2. Freischaltung eines Mandanten nur nach gesonderter Freigabe (`TENANT_CUSTOMER_READS=1` live und lokal).
  3. Danach B-II (Wenzel-Umschaltung), Paket Zugänge/Preislisten, Paket C (Angebote) und Paket D (Ausschreibungen).

**Paket B-II-a (Wenzel-Datenbasis, Spiegelbetrieb) – Stand 03.11.2026:**
- **Entscheidungen B7–B9:** `mandantenfaehigkeit/paket-b2-wenzel-umschaltung-konzept-2026-11-03.md`. Übergabe: `_manual/kundendaten-wenzel-spiegel.md`.
- **Stand:** Hochgeladen, Migration 481 eingespielt; die lesende Nachprüfung vom 03.11.2026 ist bestanden. Der Spiegel wirkt live. **Die Übernahme hat der Nutzer am 03.11.2026 um 12:21 ausgeführt; die Seite zeigt 0 offene Kunden.** Die lesende Nachprüfung ist bestanden (0 offen, `revision` unverändert). **B-II-a und B-I sind am 03.11.2026 produktiv abgenommen.**
- **Nächste Schritte:**
  1. B-II-b auf Nutzerentscheidung B12 vom 03.11.2026 zurückgestellt (Bestandsaufnahme und Entscheidungen B10/B11 im Konzept). Weiter mit Paket C (Angebote für weitere Mandanten).

**Paket C-I (Angebote für weitere Mandanten bis PDF und Freigabe) – Stand 04.11.2026:**
- **Entscheidungen C1–C14:** `mandantenfaehigkeit/paket-c-angebote-konzept-2026-11-03.md`. Übergabe: `_manual/angebote-mandanten-c1.md`, Uploadliste `_manual/angebote-mandanten-c1-upload.json` (38 Laufzeitdateien, keine Migration).
- **Stand:** hochgeladen am 04.11.2026 und lesend nachgeprüft (38/38 hashgleich, Schalter aus, keine Fehlerlogtreffer); **nicht aktiviert**; Sichtprüfung Wenzel vom Nutzer am 04.11.2026 bestätigt. Sicherung `../WeConnect-Sicherungen/20261104-angebote-mandanten-c1/`.
- **Nächste Schritte (Nutzerentscheidung 04.11.2026, Bestandsaufnahme `mandantenfaehigkeit/wenzel-umstellung-bestandsaufnahme-2026-11-04.md`):** 1. Startwerte-Paket (C13/C14); 2. C-II fehlende Angebotsfunktionen und Versand; 3. Wenzel-Angebote umschalten; 4. Kunden B-II-b; 5. Ausschreibungs-Rest; 6. Querschnittsmodule. Freischaltung Global Mind gesondert.

**Paket Startwerte (04.11.2026):** Entscheidungen S1–S9 in `mandantenfaehigkeit/paket-startwerte-konzept-2026-11-04.md`. Hochgeladen, Migration 482 eingespielt und lesend nachgeprüft (04.11.2026); Übergabe `_manual/startwerte-mandanten.md`. 05.11.2026: Übernahme Global Mind ausgeführt; Befund Dubletten bei Wenzel (Vorlagen ohne Mandantenfilter), Vorlagenkopien nach Freigabe entfernt; Korrektur `LegacyOfferResourceFilter` und S10 (Vorlagenkopien mit C-II) hochgeladen und abgenommen; Übernahme WeCombi ausgeführt und nachgeprüft. C-II begonnen: Teilpaket (a) Versand/Kundenportal hochgeladen, nachgeprüft und abgenommen (`paket-c2a-versand-konzept-2026-11-05.md`, `_manual/angebote-versand-c2a.md`; Schalter bleiben aus); Teilpaket (b) Spezialfunktionen: Entscheidungen W1–W4 (`paket-c2b-spezialfunktionen-konzept-2026-11-05.md`), C-II-b1 hochgeladen, nachgeprüft und abgenommen (`_manual/angebote-spezialfunktionen-c2b1.md`); C-II-b2 Preisanfragen (W5–W7, Migration 487) hochgeladen, Migration 487 eingespielt, nachgeprüft und abgenommen (`_manual/angebote-preisanfragen-c2b2.md`); C-II (b) damit abgeschlossen; Teilpaket (c) Vorlagenpflege: Entscheidungen T1–T7 (`paket-c2c-vorlagenpflege-konzept-2026-11-06.md`), C-II-c1 hochgeladen, nachgeprüft und abgenommen (`_manual/angebote-vorlagenpflege-c2c1.md`); C-II-c2a (Technik eigene Jahres-/Tagespreisofferte, Migration 488) hochgeladen, eingespielt und nachgeprüft (`_manual/angebote-pdfvorlagen-c2c2a.md`); C-II-c2b (PDF-Layout-Pflege im Mandanten-Arbeitsbereich, T6) hochgeladen, nachgeprüft und abgenommen (`_manual/angebote-pdfpflege-c2c2b.md`); T3 (Schalter, Übernahme) lokal geprüft und bereitgestellt (`startwerte-vorlagenkopien-t3-upload.json`), nicht hochgeladen; danach C-II (b)–(d) (inkl. mandantenbezogener Pflege von Mustertexten/Angebotsvorlagen und Nachholen der Kopien).

**Lokaler Git-Stand 02.11.2026:** letzter Commit `cc1759be Mandant45`; die drei Annahme-Pakete vom 02.11. (16 geänderte, mehrere neue Test-/Nachweisdateien) sind noch nicht committet. Git ist nur lokale Versionierung, kein Bereitstellungsweg.

**Nächster fachlicher Schwerpunkt (aus den offenen Abschlusskriterien abgeleitet, Reihenfolge vom Nutzer zu bestätigen):** (1) Kartenwerkzeug (`AddressMapController`) mandantengebunden absichern und Adresskarten-Rechte samt Wenzel-Erstbelegung anbinden; (2) Migrationen 461/462 und Bestandszuordnung als kontrollierter Schritt; (3) vollständige Angebots-Dokumentseite an Route/Controller anschließen; (4) Angebotsdetail-Gesamtanbindung (OP-008) und Versand-HTTP-Restparität; (5) getrennter Aktivierungsweg und Global-Mind-Live-Test (OP-010).

## 14.10.2026 – Jahresofferte: Kundenfirmenname fett vorbereitet

Ergänzung zum Schriftpaket: Nur der eigentliche Kundenfirmenname auf dem untereinander angeordneten Jahresdeckblatt wird fett ausgegeben. Vorlagenwert und Migration 422; isolierte PDF-/MariaDB-/HTTP-/Desktop-/Mobilprüfung bestanden. Abgegrenztes Paket aus sieben PHP-Dateien und Migration 422 im Projektordner; Migration 421 ist Voraussetzung. Nach Nutzerupload sind tatsächliche Zielansicht und Jahres-/Tages-PDF abzunehmen; kein Upload/keine produktive Migration/Abnahme durch den Agenten. Abschlusskriterium: [`_manual/jahresofferte-firmenname-fett.md`](../_manual/jahresofferte-firmenname-fett.md).

## 14.10.2026 – Jahresofferte: Schriftänderung zum Nutzerupload bereit

Nutzerauftrag für Deckblatt und Einleitungsblatt umgesetzt: „ANGEBOT“ und Nummer in Großbuchstaben, Nummer von 10 auf 12 pt. Bestätigte Begrenzung auf Jahresofferte; wartbare Werte im vorhandenen Vorlagenreiter. Sieben PHP-Dateien und Migration 421 im Projektordner, isolierte PDF-/MariaDB-/HTTP-/Desktop-/Mobilprüfung bestanden. **Offen:** nach Nutzerupload tatsächliche Zielansicht und neu erzeugtes PDF prüfen; kein Upload/keine produktive Migration/Abnahme durch den Agenten. Abschlusskriterium, Paket und Rückweg: [`_manual/jahresofferte-schrift.md`](../_manual/jahresofferte-schrift.md).

## 14.10.2026 – Jahresofferten-Deckblatt: zum Nutzerupload bereit

Genehmigte Layoutausnahme ausschließlich Jahresofferte: 20/15-mm-Ausgangspunkt, Nummer darunter, zwei freie 50-mm-Abstände, Titel/Projekttitel und Logo/Empfängeranschrift. Nur die aufgelisteten Bausteinangaben. Vier Maße/Anordnung im vorhandenen Vorlagenreiter wartbar; übrige Vorlagen und eingefrorene Dateien erhalten. 16 PHP-Dateien und Migration 419 lokal isoliert geprüft und bereitgestellt, zwischenzeitliche Briefpapier-Anbindung erhalten. Näheres: `_manual/jahresofferte-deckblatt-positionen.md`, exakte Uploadliste daneben.

**Offen / Abschlusskriterium:** Nutzerupload und Migration 419, danach tatsächlich ausgelieferte Desktop-/Mobilfelder und konkret autorisierter Jahres-/Tages-PDF-Prüffall mit vorhandenem Briefpapier/Kundenlogo. Kein Agenten-Upload, keine Produktivtests oder Aktivierung weiterer Mandantenpfade. Native Notausgabe bleibt textbasiert ohne Kundenlogo; reguläre mPDF-Ausgabe einschließlich Logo geprüft.

## 06.10.2026 – Persönliches Microsoft-Postfach im Kunden-PDF-Versand

Der vorbereitete Mandanten-PDF-Versand übernimmt jetzt ein ausdrücklich ausgewähltes eigenes Microsoft-Postfach. Gemeinsame Freigabeprüfung, Tokenvorbereitung vor der Transaktion, gesperrte erneute Prüfung nach PDF-Erzeugung und Bindung des Postfachs an den Wiederholungsschutz. Kein Wechsel auf ein anderes Postfach oder Systemkonto bei ungültiger Auswahl. Absender/Antwortadresse, CC/BCC, Mandanten-Archiv-BCC und PDF-Bytes nachgewiesen; gewähltes Postfach und ein tokenfreier Versandvorbereitungsbeleg werden atomar gespeichert. Die bestätigte Sysadmin-Ausnahme gilt nur für eigene Microsoft-Verbindungen.

Sieben Testprogramme erfolgreich, darunter vollständige native Angebotsworkflow-Regression mit abgefangenem Graph-Transport sowie bestehende Postfachfreigabe-Regression. Fünf geänderte/neue PHP-Dateien syntaxgeprüft. Drei produktive Quellcodedateien lesend hashgleich abgeglichen; kein Speichern in Plesk. Zwei Laufzeitänderungen im normalen Projektordner für Nutzerupload bereitgestellt, erforderliche bestehende Postfachprüfung im kumulativen 45-Dateien-Manifest enthalten. Kein Agenten-Upload, keine Schemaausführung, Aktivierung oder Echtmail. Kein Formular, Design, PDF-Layout oder bisheriger Wenzel-Versandweg geändert; keine neue visuelle oder produktive Fachabnahme behauptet.

**Offen:** bisherige vollständige Absenderauswahl/Formulare anbinden, Benutzerkopie, persönliche Absender auch im Link-/Internversand, übrige fachliche Versandparität und autorisierte Zielsystemabnahme. Der bisherige technische Systemabsenderpfad bleibt für Aufrufe ohne Postfachfeld kompatibel; dieses Backendpaket allein setzt die neue Regel noch nicht in allen Angebotsoberflächen durch. Details und Rückweg: `_manual/angebotsversand-persoenliche-absender.md`; Uploadmanifest: `_manual/angebotsversand-backend-upload.json`. Pilot weiterhin nicht aktivieren.

## 06.10.2026 – Persönliche Microsoft-Absender: Verwaltung und Prüfgrundlage

Ausdrückliche Postfachfreigabe/Widerruf je Mandant mit Identitätsbindung, Versionsprüfung und atomarem Protokoll umgesetzt. Nutzerentscheidung festgehalten: aktiver globaler Sysadmin darf eigene Microsoft-Postfächer ohne Zuordnung verwenden; Kontoownership, Microsoft-Senderecht und technische/fachliche Versandprüfungen bleiben erforderlich. Neue Verwaltungsseite über Maileinstellungen, bestehende Formfelder und Versandaktionen erhalten.

Fünf lokale Testprogramme erfolgreich, darunter native MariaDB mit echtem Controller-/Service-/Installerablauf; 12 PHP-Dateien syntaxgeprüft. Desktop/Mobil (390 px), lange Inhalte, leere Liste, Fehler und Leserechte geprüft. Gemeinsame `Ui`, `wc-section`, `wc-stack`, responsive Tabelle und genau ein Header-Rücksprung. Vorher/Nachher: 57 benannte Mailformularfelder unverändert, Buttons 44 px. Drei geänderte Bestandsdateien im Plesk-Editor vollständig lesend hashgleich abgeglichen. Die geprüften Dateien sind im normalen Projektordner für Nutzerupload bereitgestellt; keine automatische Synchronisierung, kein Agenten-Upload, keine produktive Schemaausführung oder Postfachfreigabe.

**Grenze:** Dieses Paket bereitet die Zuordnungen vor; bestehender Angebotsversand verwendet die neue Absenderprüfung noch nicht. Der neue Verwaltungsbereich zeigt diesen Hinweis. Kein Nachweis vollständiger Versandparität. Als Nächstes bestehende Absenderauswahl, gebundenen Versandauftrag, Transport und Benutzerkopien integrieren und abgleichen. Schema-/Uploadablauf, Rückweg und offene Abnahme in `_manual/mandanten-postfachfreigaben.md`; zehn Uploaddateien in `_manual/mandanten-postfachfreigaben-upload.json`.

## 05.10.2026 – Ergänzende Mailzuordnung: lokal geprüft, Nutzerupload bereit

Nutzerentscheidung nach Live-Diagnose: fehlende Originale und geschützter Dokumentstand sollen die Mailzuordnung nicht mehr verhindern. Ergänzungen in geschützten Ständen bleiben dauerhaft außerhalb des Freigabe-/Versandumfangs; vorhandene Pakete, Freigaben und Datensätze bleiben erhalten. Umfang und Rückweg in `_manual/ausschreibungsworkflow.md`, exakt neun PHP-Dateien in `_manual/ausschreibungs-mail-ergaenzung-upload.json`. Vollständige isolierte Regression und lokale Desktop-/Mobilprüfung bestanden; Ausgangsdateien auf dem Server lesend abgeglichen. **Offen:** Nutzerupload und danach Zielsystemprüfung der sichtbaren Auswahl, der geladenen Dateien und eines konkret autorisierten Zuordnungsfalls. Kein Agenten-Upload oder produktiver Schreibtest.

# Projektauftrag: Mandantenfähigkeit von WeConnect

## Verbindliche Priorisierung 01.10.2026 – Angebote im laufenden Betrieb

Der Nutzer priorisiert jetzt die Angebotsumstellung und verlangt ausdrücklich die Übernahme der Erfahrungen aus den Ausschreibungen: **keine Änderungen bestehender Workflows, Designs oder Layouts; paralleler Weiterbetrieb von WeConnect; saubere und effiziente Umsetzung bei engem Zeitplan.** Die verbindlichen Regeln stehen in [AGENTS.md – Echtbetriebsschutz](../AGENTS.md#verbindlicher-echtbetriebsschutz--insbesondere-angebotsumstellung), der konkrete Arbeits- und Prüfumfang in der [operativen Angebotsabnahme](angebot-operative-abnahme.md#verbindlicher-arbeitsauftrag-ab-01102026).

Produktives Verhalten zuerst lesend als Referenz erfassen. Lokal bereits entwickelte neue Abläufe nicht ungeprüft als Zielvorgabe ausrollen. Kleine vollständige, kompatible Arbeitspakete isoliert testen; fachlichen und visuellen Bestand sowie laufende Bearbeitungen erhalten. Keine beiläufigen Umbauten oder wiederholten Entscheidungsrunden. Zurückgestellte Punkte separat führen und unabhängige Angebotsarbeit fortsetzen.

## 06.10.2026 – Vollständiger Global-Mind-Live-Test mit Muster GmbH beauftragt

Nutzerentscheidung: Global Mind im **laufenden WeConnect als globaler Sysadmin grundsätzlich mit allen Funktionen testen**. Testfirma **Muster GmbH**, produktiv eindeutig **K000001 / ID 1**. Die Umfangsfrage ist erledigt; keine erneute pauschale Auswahl zwischen Mail, Angeboten und weiteren Modulen nötig. Bestehende zwei Wenzel-Testausschreibungen dieses gemeinsamen Kunden nicht Global Mind zuordnen. Konkrete Nachrichtenempfänger sind noch nicht festgelegt.

Aktuelle lesende Produktivprüfung: Global Mind ohne operative/Arbeitsbereichsfreigabe; separate Mailfreigabe bereits aktiv. Acht tatsächliche Serverdateien mit Projektstand abgeglichen. Angebotsmodus weiterhin auf lokale Umgebung beschränkt, produktiv `APP_ENV=production`; benötigte `customer_tenant*`-Tabellen fehlen, Mandanten-Versandcontroller verwendet noch die reduzierte Ansicht. Keine Produktivänderung oder Umgehung der Sperren. Befunde und konkrete Abschlusskriterien: [`_manual/globalmind-live-test.md`](../_manual/globalmind-live-test.md).

## Offene Punkte – laufende Arbeitsliste

Stand: 27.11.2026 (OP-015 bis OP-019 ergänzt). Vorher 02.11.2026 (OP-011 bis OP-014 ergänzt; Bestandszeilen OP-001 bis OP-010 inhaltlich unverändert, ihr aktueller Produktivstand nicht neu geprüft; Gesamtübersicht im Abschnitt „02.11.2026 – Projektstatus-Fortschreibung“). Hinweis: Die ID OP-002 ist historisch doppelt vergeben (Ausschreibungen/Angebote); zur Vermeidung gebrochener Verweise nicht umnummeriert. Hier werden aktuell bestätigte offene bzw. bewusst zurückgestellte Aufgaben gesammelt. Historische Zwischenstände weiter unten sind keine zusätzliche aktuelle Aufgabenliste. Erledigung erst mit dokumentiertem Nachweis; eine Terminangabe allein schließt keinen Punkt ab.

| ID | Bereich / Aufgabe | Status | Wiederaufnahme / Abschlusskriterium |
| --- | --- | --- | --- |
| OP-001 | Ausschreibungen: automatische Portal- und Fristerinnerungen im Echtbetrieb abnehmen | **Auf Nutzerwunsch zurückgestellt – später prüfen.** Zeitpläne und Versandfreigabe sind aktiv; Vorschauen bestanden. | Frühestens nach dem regulären Lauf am 02.10.2026 um 08:05 Europe/Vienna prüfbar; konkreter Prüftermin offen. Beide Jobläufe, richtige Empfänger, Transportübergabe, tatsächlichen Maileingang, korrekte Mandanten-/Vorgangslinks und Wiederholschutz nachweisen. |
| OP-002 | Ausschreibungen: pflegbare Anlässe neuer Kundenrunden bereitstellen und produktiv prüfen | **Lokal umgesetzt und geprüft; Deployment durch automatische Freigabeprüfung gestoppt.** Ausdrückliche Produktivfreigabe ausstehend; kein Servereingriff. | Nach Freigabe aktuellen Serverstand erneut vergleichen, sieben geprüfte Dateien mit Sicherung und kompatibler Reihenfolge bereitstellen; Auswahl und Einstellungsbereich nach normalem Neuladen auf Desktop/Mobil abnehmen. Operative Kundenrunde nicht als Test anlegen. Nachweise und Paket: `_manual/ausschreibungsworkflow.md`, `/private/tmp/weconnect-round-reasons/`. |
| OP-002 | Angebote: bestehende Oberfläche und Workflows an Mandantendienste anbinden | Offen; Referenzabgleich erfolgt. Persönliche Freigabeliste und Statusmetadaten isoliert umgesetzt und auf Desktop/Mobil geprüft, noch nicht bereitgestellt. Restliche Listenfunktionen und reduzierte Detail-/Freigabeseiten offen. Nachweis: `mandantenfaehigkeit/angebotsliste-freigaben-2026-10-01.md`. Pilot nicht aktivieren. | Vorhandene Felder, Aktionen, Darstellung und Fachbedingungen erhalten; verbleibende Referenzwege aufnehmen und Vorher-/Nachher-Abnahme durchführen. |
| OP-003 | Angebote: Erstellerzuordnung im laufenden Betrieb fortführen | Anlage, Duplikat und Version lokal fachlich geprüft; alle drei geprüften Laufzeitdateien am 01.10.2026 produktiv hash-/syntaxbestätigt. Angebot 605 aus eindeutigem Versionsprotokoll gesichert und wiederholbar nachgetragen; Angebotsdaten unverändert. | Laufzeitnachweis bei regulärer produktiver Neuanlage/Kopie/Version noch offen. Zehn historische Fälle (600–604, 606–610) bleiben nach Nutzerentscheidung ungeklärt; zeitgleiche Speicherereignisse reichen nicht. Details: `angebot-operative-abnahme.md`. |
| OP-004 | Angebote: Schema und konfigurierbare Aktionsrechte | Schema produktiv 23/23. Bestätigte Standards produktiv inaktiv hinterlegt: fünf bestehende Rollen, fünf Datenstufen, 195 Aktionswerte, fünf Objektumfänge und 16 Auditbelege. Außendienst all_read. Beide Angebotsfreigaben/Pilot aus; Nachprüfung konfliktfrei. | Rechte in die bestehenden Angebotswege einbinden und Benutzer-/Objekt-/Fachpfade abnehmen, ohne Workflow-/Designänderung oder Aktivierung der reduzierten Pilotoberfläche. Nachweis: `mandantenfaehigkeit/rollenuebernahme-angebote-2026-10-01.json`; Rollenmatrix und Betriebshandbuch. |
| OP-005 | Angebote: historisch freigegebene/angeforderte Stände kompatibel weiterführen | Genehmigte Altstände und eindeutige offene all/any-Runden samt Teilentscheidungen am 05.10. lokal geprüft und bereitgestellt. Produktiv nicht registriert/aktiviert; E-Mail-Prüferzuordnung und vollständige PDF-/UI-/Versandparität offen. Keine aktuelle Neuzählung. | Alte Entscheidungen/Archive erhalten; historische Prüferzuordnung, geänderte Bestandsstände und Gesamtparität klären; danach kontrollierte Registrierung/Aktivierung und Zielsystemabnahme. |
| OP-006 | Bereitstellung: Auslöser größerer VS-Code-Uploads klären | Übertragungsweg der drei Angebotsdateien über VS-Code-SFTP nachgewiesen, trotz `uploadOnSave=false`; konkrete Uploadbefehle/Auslöser im Log nicht enthalten. Rückfrage gestellt. | Uploadumfang und Auslöser klären; neue Laufzeitänderungen bis zur autorisierten Bereitstellung außerhalb des uploadfähigen Projektordners halten. Nachweis und Betriebsregel: `_manual/05-deployment-und-updates.md`. |
| OP-007 | Ausschreibungen: persönliche Originaldokumentpflicht ausliefern und produktiv prüfen | **05.10.2026 lokal geprüft und im normalen Projektordner für Nutzerupload bereitgestellt.** Uploadliste `_manual/ausschreibungs-originalpflicht-upload.json`, Migration 376; kein Upload und keine produktive Änderung. FTPS-Serverabgleich wegen Timeout offen, Plesk-Sitzung angefragt. | Serverdateien sichern/abgleichen, abgegrenztes Paket hochladen, additive Migration ausführen, Benutzerformular nach normalem Laden auf Desktop/Mobil prüfen. Standard aktiviert und Speichern/Neuladen einer ausdrücklich autorisierten synthetischen Ausnahme samt Workflow nachweisen; keine operativen Datensätze zu Testzwecken ändern. |
| OP-008 | Angebote: persönliche Microsoft-Absender und vollständige Versandparität | **Aktuell 19.10.2026 – Kundendokument-Teilpaket produktiv abgenommen:** Dokumentbetrieb und Originalablage aktiv; genehmigte Layoutkorrekturen im Zielsystem auf Desktop/Mobil abgenommen. Nutzer bestätigt alle drei Testmails sowie Speichern und Öffnen des öffentlichen PDFs vor Widerruf; Originaldownload bereits separat bestätigt. Testlink bleibt widerrufen, keine weitere Testmail und kein weiterer Laufzeitupload erforderlich. Letzte DB-Bestandskontrolle unverändert 13:14 Uhr. Die WeMail-Postfachabweichung bleibt als separater, ungeklärter Befund offen; übrige Mandanten-Arbeitspakete bleiben eigenständig. **Fortsetzung 19.10.2026:** Quellen-Lesestand und bestätigte Adresskarten-Zuordnung lokal geprüft und in vier Laufzeitdateien bereitgestellt (33/39/16 Prüfungen). Kein Upload/Aktivierung; vollständige Dokumentübersicht und Originalmail-Zuordnung weiterhin offen. Details: `_manual/angebotsdokumente-quellen-adresskarten.md`. **06.10.2026:** Postfachverwaltung, persönliche Kunden-PDF-Absender und Benutzerkopie (Präferenzen, Mandanteneinstellung, Wiederholschutz, getrennte Fehler) lokal geprüft und bereitgestellt. Absender-/Empfängervorbereitung ebenfalls lokal geprüft und bereitgestellt, noch ohne Controlleranschluss. **Vorlagenauswahl 06.10.2026:** Sechs aktive Wenzel-Texte erfasst; lesende mandantenbezogene Auswahl samt bedingtem Kundenlinkrecht lokal geprüft und bereitgestellt. **Signaturen 06.10.2026:** Eigener lesender Baustein lokal geprüft und bereitgestellt: persönliche Werte, explizite Kontakte, Ersteller-/Außendienstrückfall und Klartextausgaben ohne Schema-/Zuordnungs-/Auditschreibvorgänge. Neun produktive Dienste/Renderer identisch lesend verglichen. Vollständige Klartext-Variablenbelegung inzwischen in einem gemeinsamen lesenden Stand angeschlossen und gegen die Serverreferenz lokal geprüft; sieben Laufzeitdateien bereitgestellt. HTML-/Fußzeilenkomposition und HTTP-Anschluss bleiben offen; Details: `_manual/angebotsversand-mailvorbereitung.md`. Details und Abschlusskriterium: `_manual/angebotsversand-vorlagenauswahl.md`. Bestehende Formulare unverändert; keine Aktivierung oder produktive Fachabnahme. **HTML-Vorgaben 06.10.2026:** Vollständige Standardmail einschließlich Signatur/Fußzeile lokal mit 39 bytegleichen Gesamtmailvergleichen und identischen Desktop-/Mobilbildern geprüft; drei Laufzeitdateien bereitgestellt. Parallele Signaturvorschau erhalten und erneut getestet. Bearbeitete Nachrichten, endgültige Versandprüfung und HTTP-Anschluss bleiben offen. Textlink-/Editor-/Logo-Alternativtextabweichungen samt Abschlusskriterien unter `_manual/angebotsversand-html.md` erfasst. **Bearbeitete Mails 06.10.2026:** 27 zusätzliche vollständige Bestandsvergleiche lokal bestanden; ursprüngliche Betreff-/Editor-/Signatursemantik erhalten, ausgeschriebene Kundenlinks und festgeschriebene Widerrufe frisch geprüft. Drei Laufzeitdateien bereitgestellt, parallele Telefonvariablen erhalten. HTTP-Anschluss und endgültige Prüfung an der Transportgrenze bleiben offen; Abschlusskriterium: `_manual/angebotsversand-bearbeitete-nachrichten.md`. | Vollständige Absenderauswahl, Vorlagen/Antwortvorgaben, Benutzerkopie, Link-/Internversand, offene Formulare und Empfang/Archive gegen den Bestand abnehmen. Bestehende Postfachfreigaben separat einrichten/nachweisen. Details: `_manual/angebotsversand-persoenliche-absender.md` und `_manual/angebotsversand-benutzerkopie.md`. Kopiehistorie/-ergebnis in Bestandsformular sowie HTML-, Signatur- und Kundenlinkvariablen vor Umschaltung nachweisen.  **Transportbindung 06.10.2026:** Bearbeitete Kunden-PDF-Mail über separaten Backend-Einstieg bis Transport/Archiv/Audit lokal geprüft und bereitgestellt; frische Rechte-/PDF-/Absenderprüfung und Wiederholschutz, einschließlich konkurrierender Widerrufe und Sysadmin. HTTP-Anschluss sowie Link-/interner Versand bleiben offen. Keine Aktivierung oder produktive Fachabnahme. Details: `_manual/angebotsversand-transportbindung.md`.  **Formularbindung 06.10.2026:** Gemeinsame Formularwerte, signierte Feldübernahme und Historie lokal geprüft/bereitgestellt (66 Mail-, neun Formularvergleiche; normale Desktop-/Mobilbilder pixelgleich). Nutzer genehmigt „ungeklärt“ und Klärungslink. **Konkreter HTTP-Blocker:** Außendienstinformationen im Bestand verwenden aktive zugeordnete Kontakte auch ohne Konto, TO/CC/BCC-Abgleich, Bestandsvorlagen/-absender und Ergebniszähler; vorbereiteter Mandantendienst ist hier nicht gleichwertig. Diese Parität als Nächstes herstellen; kein Controllerwechsel. Details: `_manual/angebotsversand-formularbindung.md`.  **Außendienstvorbereitung 06.10.2026:** Kontakt-/Empfänger-/Vorlagen-/Absenderparität mit 94 bytegleichen Nachrichten sowie Desktop/Mobil lokal nachgewiesen; 14 Serverreferenzen aktuell per SFTP identisch, eine neue Klasse bereitgestellt. Dauerhafte Versandbindung, Transport/Protokoll/Ergebnis und HTTP-Anschluss weiterhin offen. `_manual/angebotsversand-aussendienst-vorbereitung.md`.  **Dauerhafte Außendienstbindung 06.10.2026:** Kontaktplan/Originalnachricht, Versand nach bestätigtem Kundenversand, frische Prüfungen, Historie/Zähler, Konkurrenzschutz und Wiederaufnahme lokal nachgewiesen; sechs Uploaddateien mit additiver Migration 393 bereitgestellt. Keine Aktivierung/Produktivabnahme. Nächster Schritt: bestehendes Kunden-PDF-HTTP-Formular anschließen; Worker-/Unklarheitsbehandlung sowie Link-/Internversand offen. Unveränderte mobile Historienüberbreite als separater Designpunkt geführt. Details und Abschlusskriterien: `_manual/angebotsversand-aussendienst-versand.md`.  **HTTP-Formular 06.10.2026:** Bestehende View im lokalen Modus angeschlossen, signierter POST/gespeicherte Rückmeldungen/Klärungslink geprüft; vier Uploaddateien bereitgestellt. Produktiv aus. Konkrete nächste Aktivierungsblocker: Status/Datums- und Erinnerungsparität, sichtbares Lead-Ereignis/Kalender/Kundenaktivität, getrennte Archiv-/Folgefehler und volle Bestandsdetailansicht. Browser-POST/Editor/Zielabnahme offen. Abschlusskriterien: `_manual/angebotsversand-http-formular.md`. **Status/Erinnerungen 06.10.2026:** Bestandsparität mit 48 nativen Zustandsvergleichen und neuem Wiederholversand/Klärung lokal nachgewiesen. Zusätzlicher belegter Inhaltsnachweis erhält historische PDF-Bindungen bei Terminänderungen; Inhaltsänderungen bleiben gesperrt. Neun Laufzeitdateien zum Nutzerupload, produktiv aus. Nächster Schritt: bestätigten Transport von Folgefehlern trennen und Lead-/Kalenderfolgen vervollständigen. Zielansicht/Browser/Worker/Echtabnahme weiterhin offen. Umfang und Abschlusskriterien: `_manual/angebotsversand-status-erinnerungen.md`. **Versandnachbereitung 06.10.2026:** Bestätigte Transportübergabe vor unabhängigen Status-/Lead-/Archiv-/Protokollschritten gespeichert; Fehler/Replays und Speicherausfall mit bestehenden Rückmeldungen lokal nachgewiesen. Fünf Laufzeitdateien zum Nutzerupload, keine Aktivierung. Nächster Schritt: Lead-/Kundenaktivitäts-/Kalenderparität; volle Ziel-/Klärungsansicht, Kontakt-Worker/Reihenfolge und Echtabnahme offen. Details: `_manual/angebotsversand-nachbereitung.md`. **Lead-Folgeaktionen 06.10.2026:** Bestandsbetreff/-metadaten und Kundenaktivitäts-/Kalenderadapter nach Commit lokal nachgewiesen; sechs Laufzeitdateien zum Nutzerupload, historische Ereignisse unverändert. Keine Aktivierung. Offen: volle Zielansicht/Browser/Echtabnahme, Queue-/Kalender-Cron-Nachholung und Konkurrenz, Kontakt-Worker/Reihenfolge sowie Link-/Internversand. Details: `_manual/angebotsversand-lead-ereignis.md`. **Klärungsrückmeldung 06.10.2026:** Genehmigte bestehende Folge-/Archivwarnungen aus dem gespeicherten Versuch lokal eingebunden, aktuelles Klärungsrecht und ursprünglicher Versender getrennt; Native-/Controller- und Desktop-/Mobilvergleich bestanden. Drei Laufzeitdateien zum Nutzerupload, keine Aktivierung. Volle Angebotsdetailansicht mit automatischer Pflege/Token-/Aktionsanbindung bleibt offen und ist konkret inventarisiert. Details/Abschlusskriterien: `_manual/angebotsversand-klaerungsrueckmeldung.md`. **Einleitungspflege 07.10.2026:** Neuer Backenddienst mit sieben nativen Bestandsvergleichen, eigener/freigegebener Vorlagenwahl, Erhalt manueller Texte bei gleichem Profil und atomarem Rollback lokal geprüft. Einleitungsdienst noch ohne Routenanbindung. Zwei Laufzeitdateien zum Nutzerupload; die bestätigte Vorgabe „Strukturpflege nur mit Bearbeitungsrecht“ ist im bestehenden Detailaufruf umgesetzt und mit 37 Kontrollflussfällen geprüft; volle Detailansicht/automatische Pflege/operative Abnahme bleiben offen. Details: `_manual/angebotsdetail-automatische-einleitung.md`. **Strukturpflege 07.10.2026:** Mandantenbezogener Backenddienst mit neun nativen Bestandsvergleichen und atomarem Parent-/Nummern-/Reihenfolgen-Rollback bereitgestellt, noch nicht angebunden. Kontakt-/Buchungskatalog, volle Datenaufbereitung/Aktionen, Browser-/Parallelbearbeitung und operative Abnahme offen. Details: `_manual/angebotsdetail-automatische-struktur.md`. **Stammdaten 07.10.2026:** Bestehender Angebotskopf, Kundenkontakte und freigegebene Vorversionen mit elf nativen Bestandsvergleichen sowie schreibgeschütztem konsistentem Abruf vorbereitet. Historischer Hauptkontakt ohne Datenbank-Nachtrag angezeigt. Noch ohne Routenanbindung; interne Kontakte, vollständige Bereiche/Aktionen und Zielabnahme offen. Details: `_manual/angebotsdetail-stammdaten.md`. **Interne Kontakte 07.10.2026:** Direkte Rollen-/Abteilungszuordnungen mit sieben nativen Daten-/Kontaktkartenvergleichen vorbereitet. Historischer Disponentenrückfall ohne heutige Mitgliedschaft wartet auf Nutzerentscheidung; anschließend Bestandspriorität testen. Keine Routenanbindung/Gesamtabnahme. Details: `_manual/angebotsdetail-interne-kontakte.md`. **Zähler/Vorlagen 07.10.2026:** Dokument-/Archiv-/Protokollzähler und freigegebene Bausteinvorlagen mit fünf nativen Bestandsvergleichen vorbereitet; getrennte Leserechte und konsistente Paralleländerung geprüft. Keine Routenanbindung/Gesamtabnahme. Weitere Detailbereiche und historische Disponentenentscheidung offen. Details: `_manual/angebotsdetail-zaehler-vorlagen.md`. **Positionen/Fracht 07.10.2026:** Acht native Vergleiche der gespeicherten Positions-/Frachtzeilenprojektion bestanden; historische Werte ohne Matrixreparatur erhalten, Quellenfreigabe und Fremdbezüge abgesichert. Bausteinaufbereitung/global abhängige Vollständigkeitsprüfung noch offen; gleiche Nummerierung/Reihenfolge/Fachhinweise vor Gesamtanbindung nachweisen. Details: `_manual/angebotsdetail-positionen-fracht.md`. **Bausteinanzeige 07.10.2026:** Neun native Daten-/Nummerierungsvergleiche bestanden; explizite Mandantenregeln ohne Katalogschreibwirkung, historische Zuordnungen erhalten. Automatische Pflege nach gemeinsamer Regelaufbereitung unverändert geprüft. Einzelbausteinauswahl, vollständige Checkliste und Gesamtansicht weiter offen; keine Routenanbindung. Details: `_manual/angebotsdetail-bausteinanzeige.md`. **Bausteinauswahl 07.10.2026:** Sechs native Auswahlvergleiche bestanden; gemeinsame Sparten-/Sortierlogik erhalten. Prüfkandidaten vor 50er-Limit und Platzhaltervorrang gefiltert, 106-Kandidaten-Fall und Entzug geprüft. Vollständige Checkliste und Gesamtanbindung weiterhin offen. Details: `_manual/angebotsdetail-bausteinauswahl.md`. **Prüfliste 07.10.2026:** 23 vollständige Serverreferenzvergleiche mit explizitem Snapshot und unverändertem Altaufruf bestanden. Vier Laufzeitdateien vorbereitet, keine Aktivierung. Offen: Umsetzung der am 07.10. bestätigten unmittelbaren Katalognutzung durch alle Mandanten ohne Einzelgrant, vollständiger autorisierter Prüfadapter und Gesamtanbindung. Abschlusskriterium: Entscheidung umgesetzt sowie vollständige Mandanten-/Bestands-/Zielabnahme. Details: `_manual/angebotspruefung-datenstand.md`. **Globale Kataloge 07.10.2026 umgesetzt:** zentrale Verwendung von Leistungen/Bausteinen/Struktur/Bausteinvorlagen ohne Einzelgrant, Übernahmetool ausgenommen; Tarif-/Angebotsgrenzen weiterhin geprüft. Native Gesamtregressionen, 23 Prüflisten- und neun Strukturreferenzen sowie transitive PDF-Tarifsperre bestanden. Zwei Dateien zum Nutzerupload. Offen bleibt der autorisierte Prüfadapter und die Gesamt-/Zielabnahme; siehe `_manual/angebotskataloge-global.md`. **Prüflistenadapter 07.10.2026:** vollständige Prüfliste/Kandidaten mit Angebots-, Aussteller- und Kontaktgrenzen im vorbereiteten Detailkoordinator verbunden; 21 exakte Adapterreferenzen, zwei bestehende Objektsperren und native Rechte-/Parallelitäts-/Fehlerprüfungen bestanden. Zwei Dateien bereitgestellt, keine Aktivierung. Gesamtansicht/Kommentare/Aktionen, historische Disponentenfrage und produktive Desktop-/Mobilabnahme offen. Details: `_manual/angebotspruefung-mandantenzugriff.md`. **Status/Freigabeanzeige 07.10.2026:** bestehender Status-/Ablehnungskatalog und Freigabezeilen im selben Lesesnapshot, getrenntes Freigabeleserecht, keine Nachpflege. Sechs native Referenzen/Grenzen/Parallelität und drei Katalogtests bestanden; vier Dateien bereitgestellt. Offen: Kommentare/Notizen-Rechteentscheidung, Gesamtansicht/Aktionen/Zielabnahme; außerdem vorhandenen Formular-Workflowtest (fehlende Sysadmin-/Benutzer-Testumgebung) reparieren und Entsperr-/Formularweg erneut nachweisen. Details: `_manual/angebotsdetail-status-freigaben.md`. **Preislisten/Kooperation 07.10.2026:** Metadaten über autorisiertes Quellangebot im gemeinsamen Lesesnapshot; Unternehmenskonflikt ohne Teilausgabe, getrenntes Kooperationsleserecht. Vier native Referenzen, Rechte-/Parallelitäts-/Schreibschutzprüfungen und bestehende Angebotskette bestanden. Zwei Dateien bereitgestellt, keine Aktivierung. Gesamtansicht/Aktionen und bereits geführte Entscheidungen/Nachweise bleiben offen; siehe `_manual/angebotsdetail-preislisten-kooperation.md`.  **Fortschreibung 12.10.2026: Nutzerentscheidungen bestätigt und lokal umgesetzt: Kommentare/Notizen gemeinsam über comments.view; historische Tagespreis-Disposition ohne heutige Mitgliedschaft als reine Anzeige erhalten. Beide Datenbereiche im vorbereiteten Detailkoordinator integriert; native Workflow-/Kopf-/Kontakt-/Historienprüfungen und identische Renderer-Ausgabe bestanden. Alter Entsperr-/Formular-Testaufbau repariert. Zwei Laufzeitdateien zum Nutzerupload; keine Route/Aktivierung. Vollständige Seite/Aktionen/Zielabnahme bleiben offen. Zusätzliche Prüflistenregression scheitert auch mit unverändertem Serverkoordinator an fehlendem Lagerlogistik-Testkatalog. Details: `_manual/angebotsdetail-kommentare-disponenten.md`.**  **Fortschreibung 12.10.2026 – Sperranzeige:** Sperrstatus und Sperrgrund im vorbereiteten Detaildatenmodell aus derselben autorisierten Momentaufnahme ergänzt. 33 exakte Bestandsvergleiche für Status, Versand/Download/Antwort und Entsperrzeit bestanden. Lagerlogistik-Testvoraussetzung repariert; die gemeinsame Detailkette einschließlich Prüfliste, Preislisten/Kooperation, Kommentaren und historischer Disposition besteht vollständig. Eine Backenddatei zum Nutzerupload, keine Route/Migration/Aktivierung. Entscheidung zur globalen Kontakt-/Auftragskontakt-Katalogpflege angefragt; vollständige Seite/Aktionen und Zielabnahme bleiben offen. Details: `_manual/angebotsdetail-sperranzeige.md`.  **Katalogpflege 12.10.2026:** Nutzerentscheidung umgesetzt: globale Kontakt-/Auftragskontakt-Katalogpflege als einmalige, transaktionale CLI-Vorbereitung mit Vorschau-Prüfwert und dauerhaftem Vorher-/Nachhernachweis. Detailaufruf entfernt; weitere Initialisierungen erhalten nach erfolgreicher Vorbereitung spätere Katalogänderungen. Automatische Struktur/Einleitung mit Bearbeitungsrecht unverändert. Sechs native Bestandsvergleiche, CLI-/Rollback-/Parallelitätsfälle sowie 35 Kontrollflussfälle und fünf Bestandsregressionen bestanden. Vier Dateien in zwei Stufen zum Nutzerupload; einmaliger Werkzeuglauf zwischen den Stufen erforderlich. Keine Angebots-Mandantenaktivierung oder produktive Abnahme. Details: `_manual/angebotsdetail-katalogvorbereitung.md`.  **Automatische Pflege 12.10.2026:** Automatische Struktur und Einleitung im internen Mandanten-Pflegekoordinator zusammengeführt; Rechte, Sperren, Reihenfolge und unabhängige Fehlerbehandlung erhalten. Aktuelle Serverregeln für Leistungsgruppen übernommen. Sieben kombinierte und sechs Leistungsgruppenvergleiche, bestehende Einleitungs-/Strukturreferenzen, Zwei-Verbindungs-Rechte-/Sperrtests und Kontrollflussprüfungen bestanden. Drei Laufzeitdateien bereitgestellt; keine Route/Aktivierung. Vollständige Seiten-/Aktionsanbindung und Zielabnahme bleiben offen. Details: `_manual/angebotsdetail-automatische-pflege.md`.  **Leistungsgruppen 13.10.2026:** Leistungsgruppendaten in der gemeinsamen autorisierten Detailmomentaufnahme ergänzt: aktive und wiederherstellbare Gruppen, globale Katalogvorgaben, unveränderte Versionskennung und aktueller Bearbeitungs-/Sperrkontext. Acht native Bestandsvergleiche und die vollständige bisherige Detail-/Historienkette bestanden; Mandantengrenzen, Sysadmin, Rechteentzug und parallele Änderungen geprüft. Zwei Laufzeitdateien zum Nutzerupload bereitgestellt, keine Route/Aktivierung. Vollständige Seiten-/Aktionsanbindung einschließlich mandantenbezogener Leistungsgruppenmutationen und produktive Abnahme offen. Details: `_manual/angebotsdetail-leistungsgruppen.md`.  **Gruppen-Schreibdienst 13.10.2026:** Alle acht Leistungsgruppenaktionen erhalten einen ausdrücklichen Mandanteneinstieg mit gemeinsamer Bestandslogik, transaktionaler Zugriffsprüfung und Abschlussprüfung. Neue Kalkulationsbezüge werden vor Commit geprüft; Änderung und Akteursereignis rollen gemeinsam zurück. 14 exakte native Serververgleiche, bestehende Legacy-Gruppen-/Angebotsregressionen sowie Rechte-, Versions-, Rollback- und Zwei-Verbindungs-Prüfungen bestanden. Zwei Laufzeitdateien zum Nutzerupload; keine Route/Aktivierung. HTTP-/Formularanbindung, gesamte Bestandsansicht und produktive Abnahme bleiben offen. Details: `_manual/angebotsdetail-leistungsgruppen-schreiben.md`.  **16.10.2026 – Gemeinsamer Dokumentseitenkontext:** Anzeige, zulässige Personen, Rechte/Sysadmin und signierte Statusaktionen aus einer Lesemomentaufnahme; 119 neue und 331 bestehende native Prüfungen bestanden. Vier Laufzeitdateien bereitgestellt, kein HTTP-/UI-Anschluss oder Aktivierung. Rücksprung-Duplikat entfernen und Angebots-E-Mail-Editor ausdrücklich bestätigt, Umsetzung/visuelle Abnahme noch offen. Abschlusskriterien und Uploadumfang: `_manual/angebotsdetail-dokumentseitenkontext.md`.  **Dokumenteditor 16.10.2026:** Bestätigte Editorwahl und Entfernung des doppelten Rücksprungs lokal umgesetzt/geprüft; drei Dateien bereitgestellt. Textspeicherung und alte offene Formulare kompatibel. Zielabnahme und vollständiger Mandanten-HTTP-Anschluss offen. Bestehende mobile Prüfertabelle beschneidet Spalten; separaten Layoutumfang vor Korrektur genehmigen und danach vollständig abnehmen. `_manual/angebotsdetail-dokumenteditor.md`.  **Prüfanforderung 16.10.2026:** Datenbankphase mit aktueller Prüferberechtigung, atomarem Audit und dauerhafter Anfragebindung lokal geprüft; zwei Dateien bereitgestellt. 508 native Prüfungen bestanden. Benachrichtigung/Versandschutz und tatsächlicher Mandanten-HTTP-Anschluss noch offen; keine Aktivierung. `_manual/angebotsdetail-dokumentpruefung-anfordern.md`. |
| OP-009 | Angebote: bestehendes Kundenportal vor Versandformular-Umschaltung erhalten | **06.10.2026: Aktivierungsblocker im vorbereiteten Mandantenpfad.** Kontaktbilder im vorhandenen HTTP-Pfad mandantengebunden lokal geprüft und bereitgestellt (native MariaDB, Bildbytes, Widerruf und HTTP-Header). Bestehender Token-Download zusätzlich lokal angeschlossen und geprüft (vollständige PDF-Erfassung, realer HTTP-Download, Status/Protokoll/mandantenbezogene Erinnerung, Widerruf und Sperren); bereitgestellt, nicht aktiviert oder produktiv abgenommen. Gemeinsame Entscheidungstransaktion für Kundenrückmeldungen zusätzlich lokal geprüft und bereitgestellt (Bestandsparität, atomare Historie, Wiederholschutz, native Parallelannahme und Widerruf). Reale Annahme-PDF-Archivierung zusätzlich lokal angeschlossen und geprüft (gespeicherter Entscheidungsbeleg, unveränderte Bytes/Archivmetadaten, Fehler-/Widerrufs-/Historienerhalt); vier Laufzeitdateien bereitgestellt. Realer Mailadapter zusätzlich lokal angeschlossen und geprüft (14 Bestandsvergleiche für Text/HTML, Präferenzen, Mandantentransport, Widerruf und vollständige Annahme-/Archiv-/Benachrichtigungskette); fünf Laufzeitdateien des Deltas bereitgestellt. Bestehende vollständige Token-Portalansicht und POST inzwischen im lokalen Pilot angeschlossen und geprüft (16 bytegleiche HTML-Zustände, pixelgleicher Desktop-/Mobilvergleich, tatsächliche HTTP-/CSRF-/Entscheidungs-/PDF-/Archiv-/Mailkette); drei Laufzeitdateien bereitgestellt. Portalvariablen/Vorlagenanschluss und produktive Abnahme bleiben offen. **Linkvariablen – Analyse 06.10.2026:** Gemeinsamer Vorlagendienst wird auch von Signaturen, Freigabemails und Erinnerungen verwendet; die globale Token-Sperre bleibt erhalten. **Nutzerentscheidung 06.10.2026:** Zusätzlich zum jeweiligen Versandrecht ist `customer_link.open` erforderlich, auch für die Offenlegung in der Mailvorbereitung; gemeinsame globale Sysadmin-Regel bleibt wirksam. **Linkvariablen – Umsetzung 06.10.2026:** Ausdrücklicher Vorbereitungskontext lokal geprüft und zwei Laufzeitdateien bereitgestellt; zwölf URL-Aliasse, Text-/HTML-/Editor-Vorlagen, Signaturen, Live-Rechte und Tokenwiderruf geprüft. Serverbasis lesend abgeglichen und vor Bereitstellung erneut unverändert. Kein HTTP-Formularanschluss und keine Aktivierung. **Vorlagenbestand 06.10.2026:** Aktive PDF-Vorlage ohne Kundenlink, Linkvorlage mit Portal-Textvariable und interne Vorlage mit Adminlink erfasst. Diese Portalvariable ist vom Entfernen eingebetteter HTML-Linkziele nicht betroffen. Sechs Texte unverändert in der neuen lesenden Auswahl geprüft; Signatur mit eingebettetem Link und endgültige HTML-/Fußzeilenaufbereitung bleiben vor Umschaltung offen. Lesende Signaturaufbereitung inzwischen in die vollständigen Klartextvorgaben integriert; Vorlagen, Werte und Rechte werden in einem gemeinsamen lesenden Stand erfasst. Bestandsparität lokal nachgewiesen und sieben Laufzeitdateien bereitgestellt. HTML-/Fußzeilenkomposition und HTTP-Anschluss bleiben vor Formularumschaltung offen. Abschlusskriterium unter `_manual/angebotsversand-mailvorbereitung.md`. Keine eigenmächtige Rendereränderung. Details: `_manual/angebotsversand-linkvariablen.md`. Lokale Referenz zeigt unverändert schlechten Kontrast am oberen Downloadbutton sowie ein Ersatzlogo: vor Aktivierung mit dem aktiven Produktivassetkontext abgleichen, keine eigenmächtige Gestaltungskorrektur. Bestehender Produktivweg unverändert. **HTML-Vorgaben 06.10.2026:** Vollständige Standardmail einschließlich Signatur/Fußzeile lokal mit 39 bytegleichen Gesamtmailvergleichen und identischen Desktop-/Mobilbildern geprüft; drei Laufzeitdateien bereitgestellt. Parallele Signaturvorschau erhalten und erneut getestet. Bearbeitete Nachrichten, endgültige Versandprüfung und HTTP-Anschluss bleiben offen. Textlink-/Editor-/Logo-Alternativtextabweichungen samt Abschlusskriterien unter `_manual/angebotsversand-html.md` erfasst. **Bearbeitete Mails 06.10.2026:** 27 zusätzliche vollständige Bestandsvergleiche lokal bestanden; ursprüngliche Betreff-/Editor-/Signatursemantik erhalten, ausgeschriebene Kundenlinks und festgeschriebene Widerrufe frisch geprüft. Drei Laufzeitdateien bereitgestellt, parallele Telefonvariablen erhalten. HTTP-Anschluss und endgültige Prüfung an der Transportgrenze bleiben offen; Abschlusskriterium: `_manual/angebotsversand-bearbeitete-nachrichten.md`. | Bisherigen Portalinhalt, alte Linkziele, Download, Kontaktbilder und Rückmeldungen mandantengebunden ohne Workflow-/Designänderung vollständig nachweisen; erst danach Vorlagen-/Formularanschluss und autorisierte Zielsystemabnahme. Details: `_manual/angebotsversand-formularvorbereitung.md`, `_manual/angebotsportal-kontaktbilder.md` sowie `_manual/angebotsportal-download.md` sowie `_manual/angebotsportal-rueckmeldungen.md` und `_manual/angebotsportal-annahme-archiv.md` sowie `_manual/angebotsportal-benachrichtigungen.md` und `_manual/angebotsportal-bestandsansicht.md`. |
| OP-010 | Global Mind: vollständiger Live-Test als Sysadmin mit Muster GmbH | **06.10.2026 ausdrücklich beauftragt; produktiv lesend geprüft, noch nicht aktiviert.** Testkunde K000001/ID 1. Arbeitsbereich gesperrt, Angebotsmodus lokal begrenzt, Kundenbeziehungstabellen fehlen; vollständiger Formular-/Portalanschluss offen. Mailfreigabe besteht bereits. | Getrennten produktiven Aktivierungsweg mit unverändertem Wenzel-Betrieb, kompatiblen Grundlagen und vollständigen Bestandsabläufen herstellen; anschließend Global-Mind-Kontext und alle Funktionen im Zielsystem mit der festgelegten Testfirma abnehmen. Keine erneute Umfangsentscheidung nötig. Details/Rückweggrenzen: `_manual/globalmind-live-test.md`. |
| OP-011 | Angebote: Adresskarten mandantengebunden (Rechte, Eigentümer, Schreiben, PDF, Briefpapier) | **20.10.2026:** Lese-, Schema-/Übernahme-, Schreib- und Angebots-PDF-Pakete laut Paketdokumenten serverseitig bestätigt; Designbriefpapier-Paket (5 Dateien) bereitgestellt, zum letzten Abgleich nicht auf dem Server. Migrationen 461/462 produktiv nicht ausgeführt, keine Bestandszuordnung, nichts angeschlossen oder aktiviert. Produktiv 2 Karten ohne Mandantenspalte. | Eigene Kartenrechte in Administration samt bestätigter Wenzel-Erstbelegung; Controller-/Seiten-/JS-Anschluss mit Altformular-Übergang; Migration 461/462 und Altbestandszuordnung als kontrollierter Schritt; Briefpapier-Upload/Anschluss; Desktop/Mobil/PDF-Zielabnahme. Details: `_manual/adresskarten-*.md`. |
| OP-012 | Angebote: vollständige Angebots-Dokumentseite | Quellen, gemeinsame Lesemomentaufnahme und Originalmail-Zuordnung serverseitig bestätigt; Mailauswahl im Zielsystem lesend abgenommen. Seitenaufbereitung nicht an Route angeschlossen; Mandantenweg aus. **Konkreter Blocker:** ausgelieferter `AddressMapController` lädt Karten/PDF-Exporte noch über nicht mandantengebundene Aufrufe. | Kartenwerkzeug mit aktuellen Kunden-/Kartenrechten absichern ohne Funktionsverlust; danach Seite anschließen, Bestandsvergleich Desktop/Mobil, produktive Importabnahme eines autorisierten Falls. Details: `_manual/angebotsdokumente-lesemodell.md`, `_manual/angebots-originalmail-mandanten.md`. |
| OP-013 | Angebote: Schriftliche Angebotsannahme (Unterschriftenblock) in Wenzel- und Mandanten-PDF | **02.11.2026:** Grundpaket/Migration 475 laut Paketdokument auf dem Server; Kontaktpaket (Migration 476), Katalogtyp-Nachkorrektur (3 Dateien) und Firmenname statt „Mandant“ (8 Dateien) lokal geprüft und bereitgestellt, Manifest-Hashes am 02.11. lokal bestätigt. Nicht hochgeladen/abgenommen. | Serverabgleich der 8 Dateien vor Upload; Upload beider offener Manifeste; produktiven Status 475/476 lesend prüfen; Einfügen und PDF (Jahres-/Tagespreisofferte) im Zielsystem abnehmen. Details: `_manual/angebotsannahme-unterschriftenblock.md`, `_manual/angebotsannahme-mandantenname.md`. |
| OP-014 | Betrieb: ungeklärte produktive Konfigurations-/Dateiänderungen | **22.10.2026:** `OFFER_SERVICE_GROUPS` fehlte und `APP_ENV=local` war produktiv gesetzt; beides nach Freigabe korrigiert und lokal abgeglichen. Online-Dateiänderungen während der Inventur beobachtet. Verursacher jeweils ungeklärt. | Herkunft anhand autorisierter Plesk-/Admin-Protokolle belegen; bis dahin keine Ursache behaupten. Details: `_manual/angebot-777-grundbausteine.md`, `_manual/wenzel-produktionsmodus-bestellmail.md`, `_manual/dateiabgleich-2026-10-22.md`. |
| OP-015 | Angebote Wenzel: Live-Abnahme der Umschaltung (W8) | **27.11.2026:** freigeschaltet. 5 Live-Befunde behoben (Bildpfade, Vorbelegung, Tabellenzellen, Destinations-Symbole, Kindverweise). Vorabsuche abgeschlossen, 6 Altdatenfälle korrigiert; alles hochgeladen (Hash geprüft). Live bestätigt: 1021, 794, 605. Offen: Live-Prüfung von 1, 112, 132, 227, 1082 und einem Angebot aus 48–116, Duplizieren einer Altkopie, Inhaltsprüfung der Bilddateien (braucht Nutzerfreigabe für eine serverseitige Prüfung). | Abgeschlossen, wenn die genannten Fälle live geprüft sind, die Testangebote (1054, 1092, 1083, 701, 599, 119, 566) im Mandantenweg gleich zum bisherigen PDF sind und keine weiteren Meldungen vorliegen. |
| OP-016 | Betrieb: 7 nicht mehr verwendete Dateien auf dem Server löschen | **27.11.2026:** Liste in `_manual/server-aufraeumen-20261127.md`, Serverfassungen gesichert. | Hashprüfung zeigt alle 7 als „nicht vorhanden“. |
| OP-017 | Wenzel: Design-/PDF-Werte noch aus `offer_settings` (Wenzel-Zweig `TenantOfferPdfSettings`, Transportauftrag, Anfrageformular, Designsystem) | **27.11.2026:** PDF-Teil hochgeladen (Hash geprüft 27.11.2026, `_manual/wenzel-pdf-einstellungen-design-upload.json`): Der Wenzel-Zweig von `TenantOfferPdfSettings` liest die 18 Werte inkl. Rändern aus dem Mandantendesign (Nutzerentscheidung). Live gleiche Werte, PDF unverändert. **Transportauftrag/Anfrageformular:** Beide haben noch keinen Mandantenkontext und lesen Farben, Schrift, Logohöhen aus `design_settings` und das Logo aus `branding_assets`. Live-Vergleich 27.11.2026: alle Werte gleich dem Wenzel-Mandantendesign, Logo inhaltlich identisch (nur bereinigte SVG-Fassung). Nutzerentscheidung 27.11.2026: keine Zwischenlösung, Umstellung mit EF-1/EF-3 (Formular je Mandant, `_docs/mandantenfaehigkeit/paket-externes-formular-konzept-2026-11-09.md`). **Designsystem:** bei aktiven Design-Parametern leitet `/system/settings/design-system` bereits auf die Mandantenseite um; kein offener Punkt. | Wenzel liest aus seinem Mandantendesign; PDF-Vergleich vorher/nachher gleich. |
| OP-018 | Newsletter: Wenzel-Einstellungen in den Mandantenspeicher (GM-3b-1, Newsletter-Teil) | Zurückgestellt (Nutzerentscheidung 26.11.2026). Wenzel liest im Bestandszweig weiter `offer_settings`. | Übernahme per Migration, Ausgabe vorher/nachher gleich. |
| OP-019 | Inhalt: SVS-Baustein in 3 Wenzel-Angeboten (u. a. 1093) – dritter Satz in Zelle ohne Überschrift | Hinweis an Nutzer 27.11.2026; erscheint schon im bisherigen PDF nicht. | Text im Baustein in eine Spalte verschoben oder bewusst belassen. |

Angebote OP-002/OP-004 – Ergänzung 01.10.2026: Historische Freigabedaten und Protokolle mit getrenntem `approval.view`-Recht isoliert geprüft; Bestandsansicht und äußerer HTTP-Lesezugang bleiben anzubinden. Nutzerentscheidung inzwischen bestätigt: globale Sysadmin-Sofortentscheidung ohne Prüferzuordnung; isolierte Entscheidungs-/PDF-/Archiv-/Benachrichtigungstests bestanden. Nachweis: `mandantenfaehigkeit/angebotsfreigabe-sysadmin-2026-10-01.md`. Keine Aktivierung oder Produktivänderung. Nachweis: `mandantenfaehigkeit/angebotsfreigabe-lesezugriff-2026-10-01.md`.

Angebote OP-002/OP-004/OP-005 – Ergänzung 02.10.2026: GET-Leserechte isoliert korrigiert, unveränderte Bestandsansicht mit signierten Einzelaktionen und Sysadmin-Entscheidung vorbereitet (24 alte HTML-Ausgaben bytegleich). **Noch nicht an den Mandantencontroller angeschlossen, nicht bereitgestellt/aktiviert.** Prüferauswahl beim Nutzer angefragt; Re-Anforderung/Zustandsbedingungen, historische Dokumentbindung, neue Protokollereignisse und restliche UI-/HTTP-Abnahme offen. Abschlusskriterien: `mandantenfaehigkeit/angebotsfreigabe-bestandsansicht-2026-10-02.md`. Keine neue pauschale Freigabe- oder Layoutänderung.

Angebote OP-002/OP-004 – Entscheidung und Übergabe 02.10.2026: **Alle bisherigen aktiven internen Kontakte auswählbar; Einschränkung erst später.** Auswahl und Speicherung ohne Benutzer-/Entscheidungsrechtefilter getestet. Fünf zusammengehörige Laufzeitdateien mit Lese-/Sysadmin-Absicherung und acht Tests im normalen Projektordner für den Nutzerupload bereitgestellt; kein Upload oder Aktivieren durch den Agenten. FTPS-Serververgleich wegen Timeout offen. Kontaktbezogene Benachrichtigung, Workflowparität und vollständige Bestandsview bleiben Abschlusskriterien. Uploadliste/Rückweg: `mandantenfaehigkeit/angebotsfreigabe-prueferauswahl-2026-10-02.md`. Keine weitere Auswahlentscheidung erforderlich.

OP-001: Zur späteren Kontrolle die privaten Laufprotokolle `tender-portal-reminders.log` und `tender-deadline-reminders.log`, die Tabelle `tenant_tender_reminder_deliveries` und das zentrale Mailprotokoll abgleichen. Keine erneute Nachricht allein zur Kontrolle auslösen. Wenn kein Portal-Login fällig ist, belegt ein erfolgreicher Leerlauf nur den Jobstart; der Portal-Mailnachweis bleibt bis zu einem geeigneten Fall offen. Der Aufschub betrifft die Abnahme, nicht die bereits eingerichteten automatischen Jobs. Keine automatische Wiedervorlage durch diese Dokumentation eingerichtet.

Nachweise und Betriebsdetails: [Ausschreibungsabnahme](ausschreibungen-endabnahme-mandantenfaehigkeit.md), [Betriebshandbuch – Portal-/Reminder-Erweiterung](../_manual/04-betrieb-und-backup.md#produktiver-stand-der-portal-reminder-erweiterung).

**Stand:** 16.09.2026 · Entwurf 2.7
**Status:** Anforderungen und lokale Umsetzung mit synthetischen Testdaten; keine Produktivumstellung.  
**Mandanten:** Wenzel Logistics GmbH, Global Mind und WeCombi.  
**Auftraggeber, Projektleitung, Budget und Termine:** noch zu benennen bzw. nach Bestandsanalyse festzulegen.

**Arbeitsstand 17.09.2026:** Die statische [Bestandsmatrix mit Codebereichen](mandantenfaehigkeit-bestandsmatrix.md) und das [Auswirkungsregister](mandantenfaehigkeit-auswirkungsregister.md) liegen vor. Sie unterscheiden belegten Quellcodebestand, geplante G/M/F-Zuordnung und offene Betriebs-/Fachnachweise. Der Produktivabgleich und die technische Umsetzung sind damit nicht abgeschlossen. Hinweise zur Betriebsübergabe stehen in [Handbuch Kapitel 28](../_manual/28-mandantenfaehigkeit-bestandsaufnahme.md).

**Arbeitsstand 28.09.2026 – Angebote:** Der lokale Standardablauf umfasst Freigabe, unveränderlichen PDF-Stand, Kunden-/Link-/Internversand, begründete Klärung ungewisser Transporte, automatische Freigabebenachrichtigungen sowie nach bestätigtem PDF-Kundenversand ein mandantenbezogenes Lead-Ereignis und die Information aktueller Außendienstzuordnungen. Folgeaufträge entstehen atomar, Versand erfolgt nach Commit über den Mandanten-Mailtransport und ungewisse Ausgänge werden nicht automatisch wiederholt. Tagespreis-, Stückgut-/LTL-, FTL-, Tour-, Seefracht-, Lagerlogistik- und Intermodalbausteine sowie getrennte Angebotsabschnitte, Positionen und Standorte werden aus dem erfassten PDF-Stand ohne Live-Geschäftsdatenabfragen ausgegeben. Tarifzeilen und Preisänderungen werden eindeutig an die ausgegebene gespeicherte Matrix gebunden und nicht doppelt gedruckt. Der vorhandene Lagerlogistikkatalog ist in der neuen Mandantentabelle ausschließlich Wenzel zugeordnet; weitere Mandanten benötigen eine ausdrückliche Einrichtung. Produktivmigration, reale Mailabnahme und die fachlich geprüfte Übernahme unvollständiger historischer Matrixstände bleiben offen.

## 1. Projektziel

**Lokaler Umsetzungsstand 17.09.2026:** Mandantenregister und Benutzerzugehörigkeiten sind als isolierter Prototyp installiert und mit MariaDB getestet. GlobalMind und WeCombi bleiben deaktiviert; ausschließlich Wenzel ist in der optionalen synthetischen UI-Testfixture freigeschaltet. Rollenstandards und persönliche Ausnahmen werden je Mandant/Datenbereich separat ausgewertet und sind mit MariaDB getestet. Administrative Schreibdienste für Rollenstandards und persönliche Ausnahmen mit Delegationsprüfung und transaktionalem Audit sind ebenfalls lokal getestet. Die lokale Verwaltungsoberfläche für Rollenstandards, persönliche Ausnahmen und Audit ist angebunden und per HTTP geprüft. Delegations-/Rollenzuordnungsabläufe, konkrete produktive Rollenbelegung, gesonderte Aktionsrechte, operative HTTP-Anbindung und Datenzuordnung stehen aus. Betrieb und Prüfungen: [Handbuch Kapitel 29](../_manual/29-lokaler-testserver.md).

WeConnect soll mehrere Firmen in einer gemeinsamen Anwendung betreiben können. Die Firmen nutzen denselben Kundenstamm, bearbeiten ihre Geschäftsbeziehungen und operativen Vorgänge jedoch getrennt. Jede Firma erhält eigene Mitarbeiterzuordnungen, Berechtigungen, Gestaltung, Texte und Einstellungen.

Gemeinsame Ausschreibungen ermöglichen eine voneinander unabhängige Teilnahme der Firmen. Gemeinsame Originalunterlagen sind von firmeninternen Inhalten zu unterscheiden. Zusätzlicher Zugriff auf fremde Ausschreibungsdokumente wird ausdrücklich je Benutzer vergeben.

Das gemeinsame Grundlayout und einheitliche Bedienregeln sollen produktives, fehlerfreies Arbeiten ermöglichen. Die aktive Firma und die Reichweite jeder Einstellung müssen jederzeit eindeutig erkennbar sein.

## 2. Ausgangslage und verbindlicher Bestandsschutz

- Alle bisher vorhandenen operativen Daten gehören zu **Wenzel Logistics GmbH**.
- WeCombi wurde bereits als Firma konfiguriert, bisher ohne Mandantentrennung. Für WeCombi bestehen keine operativen Daten.
- WeCombi und Global Mind starten ohne eigene historische Vorgänge. Die vorhandene WeCombi-Konfiguration wird geprüft und gegebenenfalls übernommen.
- Der gemeinsame Kundenstamm bleibt bestehen. Es werden keine Kundendubletten je Mandant angelegt.
- Die vorhandene Auswahl einer anbietenden Firma ist von der neuen Mandantenzugehörigkeit fachlich zu unterscheiden; sie darf nicht als ungeprüfte Migrationsregel verwendet werden.

**Die Umstellung darf bestehende Angebote, Ausschreibungen, Leads, Dokumente und Funktionen nicht unbeabsichtigt verändern.** Zu erhalten sind insbesondere IDs, Nummern, Inhalte, Status, Beziehungen, Zuständigkeiten, bestehende Arbeitsmöglichkeiten und funktionierende Verweise.

Jede unvermeidbare Auswirkung wird vor Umsetzung in einem Auswirkungsregister beschrieben: betroffene Funktion/Daten, bisheriges Verhalten, zukünftiges Verhalten, Bereinigung, Prüfung und Rückweg. Auswirkungen müssen abgestimmt und notwendige Bereinigungen kontrolliert durchgeführt werden. Ungeklärte Abweichungen verhindern die Freigabe.

Gespeicherte PDFs und versendete Dokumentstände werden nicht überschrieben. Neue Vorlagen, Variablenwerte oder Firmendesigns ändern bestehende Vorgänge nicht automatisch. Für erneute PDF-Erzeugung ist der verfügbare historische Stand zu berücksichtigen. Wo historische Layout-/Textstände fehlen, ist diese Grenze im Auswirkungsregister auszuweisen; nicht rekonstruierbare Angaben dürfen nicht als wiederhergestellt gelten.

### 2.1 Verbindlicher Weiterbetrieb während der Einführung

**Die Kolleginnen und Kollegen müssen während der Einführung weiterarbeiten können.** Ein allgemeiner Wartungsmodus, eine reine Lesephase oder ein planmäßiger Stopp der Wenzel-Bearbeitung sind nicht als regulärer Umstellungsweg vorgesehen. Entwicklung und Probeläufe erfolgen getrennt vom Produktivbetrieb. Die technische Machbarkeit der unterbrechungsfreien Einführung muss vor der Produktivfreigabe auf der tatsächlichen Betriebsumgebung nachgewiesen werden.

- **Schrittweise Erweiterung:** Datenbank und Anwendung zunächst kompatibel erweitern. Bestehende Felder oder Tabellen erst entfernen, wenn kein produktiver Anwendungspfad oder Worker sie mehr benötigt und der vereinbarte Rückweg gesichert ist. Datenbankänderungen werden auf Sperrzeiten und Last geprüft; eine als „online“ bezeichnete Migration gilt nicht automatisch als unterbrechungsfrei.
- **Weiterlaufende Schreibvorgänge:** Neue und geänderte Wenzel-Daten müssen auch während der Bestandszuordnung korrekt gespeichert werden. Die Schreibpfade erhalten zuerst die notwendige Mandantenzuordnung; anschließend erfolgt die Bestandsübernahme in kleinen, fortsetzbaren und wiederholbaren Schritten. Zeitgleich geänderte Datensätze dürfen nicht durch einen älteren Migrationsstand überschrieben werden. Falls alte und neue Datenstrukturen zeitweise parallel gepflegt werden, sind Konsistenz, Fehlerbehandlung und Abschaltung dieser Übergangsphase ausdrücklich zu planen.
- **Laufende Bearbeitungen schützen:** Bereits geöffnete Formulare, Sitzungen und mehrere Browserfenster behalten ihren Wenzel-Bezug. Speichern, Uploads, PDF-Erzeugung, Kundenreaktionen und öffentliche Links müssen über einen Versionswechsel hinweg funktionieren. Ein erzwungenes Neuladen oder Abmelden darf keine ungespeicherten Eingaben vernichten. Alte Formulare werden nur innerhalb einer geprüften Übergangsregel akzeptiert; fehlende Mandantenangaben sind keine allgemeine Zugriffsausnahme.
- **Hintergrundverarbeitung erhalten:** Cronjobs, Queues, Importe und externe Rückmeldungen werden in die Umstellung einbezogen. Bereits laufende und wartende Aufträge behalten ihren eindeutigen Mandanten und werden weder verloren noch doppelt ausgeführt oder versendet. Anwendung und Worker müssen zu den jeweiligen Daten- und Auftragsformaten passen.
- **Kontrollierte Aktivierung:** Wenzel arbeitet zunächst unverändert weiter. Neue Mandanten bleiben bis zur vollständigen Prüfung aller Zugänge, Dokumente, Suche, Exporte und Hintergrundjobs gesperrt. Funktionsschalter dienen der schrittweisen Aktivierung; sie dürfen nach Aktivierung weiterer Mandanten niemals die Zugriffstrennung abschalten. Ein Pilotbetrieb ist erst mit vollständig wirksamer Trennung zulässig.
- **Rückweg ohne Datenverlust:** Zurückgeschaltet wird nur auf eine zuvor geprüfte, mit dem aktuellen Datenbestand kompatible Anwendungsversion. Zwischenzeitlich gespeicherte Vorgänge bleiben erhalten. Ein altes Datenbankbackup zurückzuspielen ist kein regulärer Rückfallweg, weil dadurch neue Arbeit verloren ginge. Nach Anlage von Daten weiterer Mandanten ist ein Rückfall auf die alte Anwendung ohne Mandantentrennung ausgeschlossen; gegebenenfalls werden nur die neuen Funktionen oder betroffenen Mandanten vorübergehend gesperrt.
- **Überwachung und Abbruchkriterien:** Fehlerquote, Antwortzeiten, Datenbanksperren, Queue-Rückstand, Zuordnungsvollständigkeit und Rechteverletzungen werden während jeder Stufe überwacht. Grenzwerte, Verantwortliche und der geprüfte Rückweg werden vorab festgelegt. Bei Abweichungen wird die Einführung angehalten, ohne den bestehenden Wenzel-Betrieb ungeprüft zurückzusetzen.

Falls ein einzelner Schritt auf der vorhandenen Infrastruktur nachweislich eine Unterbrechung erfordert, ist dies eine Abweichung von dieser Anforderung: Betroffene Funktionen, Dauer, Schutz offener Eingaben, Ausweichweg und Zeitpunkt müssen vorab gesondert abgestimmt werden. Eine Unterbrechung ist durch diesen Projektauftrag nicht pauschal genehmigt.

## 3. Fachlicher Projektumfang

### 3.1 Datenaufteilung

| Bereich | Regel |
|---|---|
| Kundenbasis | Firmenname, UID, Adressen und Kunden-Ansprechpartner gemeinsam |
| Kundenbetreuung | Eigener Innen- und Außendienst je Kunde und Mandant |
| Kundenbeziehung | Kundenstatus, Konditionen und Potential ausdrücklich je Kunde und Mandant |
| Leads | Je Mandant getrennt, einschließlich Verlauf, Notizen, Dokumenten und Zuordnungen |
| Angebote | Je Mandant getrennt, einschließlich Kalkulation, Freigaben, Dokumenten und Kundenreaktionen |
| Ausschreibungen | Gemeinsamer Ausschreibungskern; getrennte Teilnahme und Bearbeitung je Firma |
| Ausschreibungsportale | Eigene Portalliste je Mandant, einschließlich Zugangsdaten, Zuständigkeiten und Login-Erinnerungen |
| Dokumente | Gemeinsame Originalunterlagen einer Ausschreibung; sonst ausdrücklich zugeordnete firmeninterne Inhalte |
| Benutzer | Ein Konto je Person; Firmenmitgliedschaften mit jeweils eigenen Rollen und Rechten |
| Gestaltung und Inhalte | Einheitliches Grundlayout; Farben, Logos, Firmenangaben, Briefpapier und Inhalte je Mandant |
| Auswertungen | Firmen- und Benutzerrechte gelten auch für Kennzahlen, Filter und Exporte |

Leads und Angebote übernehmen die Betreuung aus der Kundenbeziehung ihrer eigenen Firma. Änderungen an der Wenzel-Zuordnung verändern keine Zuordnung von Global Mind oder WeCombi. Die bestehenden Regeln für Außendienständerungen und Änderungsanträge werden mandantenbezogen weitergeführt.

**Verbindlich mandantenbezogen:** Kundenstatus, Konditionen und Potential werden je Kunde und Firma unabhängig geführt. Derselbe Kunde kann bei Wenzel einen anderen Status, andere Konditionen und ein anderes Potential als bei Global Mind oder WeCombi besitzen. Änderungen wirken ausschließlich auf die betreffende Firmenbeziehung. Der gemeinsame Kundenstamm gewährt keinen automatischen Zugriff auf diese Angaben anderer Firmen.

Kundenansichten, Vorgänge, Filter, Auswertungen, Exporte und Berechnungen verwenden die Werte des jeweiligen Mandanten. Ein Kundenpotential darf nicht stillschweigend mit dem Potential eines anderen Mandanten oder eines einzelnen Leads vermischt werden. Die bestehenden Begriffe und Berechnungsregeln werden im Inventar erfasst und bleiben im Rahmen des Bestandsschutzes erhalten.

Bisherige Werte für Kundenstatus, Konditionen und Potential werden vollständig der Wenzel-Kundenbeziehung zugeordnet. Für Global Mind und WeCombi erfolgt keine automatische Kopie dieser operativen Werte. Fehlende Angaben und etwaige mandanteneigene Standardwerte werden gesondert definiert; ein fehlendes Potential ist nicht automatisch null Euro.

Externe Systemnummern sowie die Anbindung und Zuordnung von Adress- und Umsatzimporten werden gemäß Abschnitt 3.9 geführt. Bestehende Werte und bestätigte Zuordnungen dürfen dabei nicht verloren gehen.

#### Herkunft der Kontaktanlage

**Verbindlich:** Bei jedem neu angelegten Kunden-Ansprechpartner werden der anlegende Benutzer, der Mandant, in dessen Kontext die Anlage erfolgt, und der Anlagezeitpunkt dokumentiert. Beispiel der Anzeige im Kontaktdetail: „Angelegt von Erika Muster · Global Mind · 16.09.2026, 10:30“. Gemeint ist die anlegende Firma; das Unternehmen, dem der Ansprechpartner zugeordnet ist, bleibt eine separate Angabe.

Diese Herkunft bleibt bei späteren Bearbeitungen, Firmenwechseln oder Änderungen der Benutzer-Mitgliedschaften erhalten. Der Kontakt bleibt gemäß gemeinsamer Kundenbasis mandantenübergreifend nutzbar; die anlegende Firma erhält dadurch keine zusätzlichen Eigentums- oder Zugriffsrechte. Bearbeitungen dürfen die ursprünglichen Anlageangaben nicht überschreiben.

Die Zuordnung erfolgt serverseitig aus dem geprüften Benutzer- und Mandantenkontext des Anlagevorgangs. Bei mehreren offenen Fenstern gilt die Firma des jeweiligen Formulars, nicht eine später in einem anderen Fenster gewählte Firma. Das gilt auch für Anlage aus Texterkennung, Mailzuordnung, Importen und Hintergrundprozessen: Quelle sowie tatsächlich bekannter Benutzer oder Systemprozess werden nachvollziehbar erfasst; unbekannte Ersteller werden nicht erfunden.

Für Bestandskontakte bleibt eine belegte Erstellerinformation erhalten. Der bisherige Anlagekontext wird gemäß Bestandsschutz Wenzel zugeordnet und als nachträgliche Bestandszuordnung nachvollziehbar gekennzeichnet. Nicht belegbare ursprüngliche Benutzer oder Zeitpunkte bleiben ausdrücklich unbekannt; der Migrationsbenutzer und das Migrationsdatum gelten nicht als ursprüngliche Anlageangaben.

### 3.2 Benutzer und Berechtigungen

Eine Person wird nicht mehrfach angelegt. Sie kann mehreren Firmen angehören und innerhalb dieser Firmen unterschiedliche Rollen, Zuständigkeiten und Rechte besitzen. Rechte werden nicht automatisch zwischen Firmen vereinigt.

Firmenabhängige Funktion, Abteilung, Bereichsleitung und Innen-/Außendienstrolle sind zu berücksichtigen. Entfernen einer Firmenmitgliedschaft darf andere Mitgliedschaften und historische Nachweise nicht löschen.

**Kontaktprofil je Benutzer und Mandant:** Eine Person mit mehreren Firmenmitgliedschaften kann je Firma unterschiedliche geschäftliche E-Mail-Adressen, Telefonnummern, Mobilnummern, Durchwahlen, Funktionsbezeichnungen, Signaturen und Dienstanschriften besitzen. Diese Angaben werden bei der jeweiligen Firmenmitgliedschaft gepflegt. Änderungen an einem Kontaktprofil verändern keine Angaben dieser Person bei anderen Mandanten.

**Anschrift:** Jede Firma besitzt ihre eigene Firmenanschrift. Für das Benutzerprofil ist als Bedienung vorgesehen: „Firmenanschrift verwenden“ als Vorgabe oder „Abweichende Dienstanschrift“ mit Straße/Hausnummer, Adresszusatz, PLZ, Ort und Land. Die Oberfläche zeigt die tatsächlich verwendete Anschrift und deren Herkunft. Eine abweichende Dienstanschrift gehört ausschließlich zum betreffenden Benutzer-Mandanten-Profil und verändert weder die Firmenanschrift noch andere Profile. Eine fehlende Anschrift wird niemals aus einer anderen Firma übernommen. Bei Verwendung der Firmenanschrift wirken deren Änderungen auf zukünftige Ausgaben; geschützte historische Dokumentstände bleiben erhalten.

Bereits die erste Verwaltungsoberfläche für Mandanten und Benutzer muss diese getrennten Kontaktprofile einschließlich Anschrift berücksichtigen. In den Usereinstellungen werden sie je Firma klar getrennt dargestellt; ein gemeinsames Kontaktformular für mehrere Firmen ist nicht vorgesehen.

Das zentrale Benutzerkonto für Anmeldung und Identität bleibt einmalig bestehen. Eine mandantenbezogene Kontakt-E-Mail-Adresse ändert nicht automatisch die Anmeldeadresse oder die Zugangsdaten.

**Gemeinsame Microsoft-365-Umgebung:** Die Benutzer von Global Mind sind laut Auftraggeber bereits in derselben Microsoft-365-/Entra-Umgebung wie Wenzel integriert. Für diese Benutzereinbindung ist deshalb keine zusätzliche Microsoft-Organisation vorgesehen; die bestehende Anbindung bildet die Grundlage. Microsoft-Organisation und WeConnect-Mandant sind unterschiedliche Zuordnungen: Eine gemeinsame Anmeldung gewährt keine automatischen Firmenmitgliedschaften oder Zugriffsrechte in WeConnect. Diese werden zusammen mit den jeweiligen Kontaktprofilen ausdrücklich gepflegt. Eine Person behält auch bei mehreren Firmenmitgliedschaften dieselbe Anmeldeidentität. Postfächer, Kalender, Absender und Signaturen werden weiterhin dem passenden Benutzer-/Firmenkontext zugeordnet; die bestehende Microsoft-Berechtigungskonfiguration wird im Integrationstest geprüft.

Ansprechpartnerdarstellungen, Signaturen, Angebote, Leadberichte und andere erzeugte Dokumente verwenden das Kontaktprofil des Mandanten, zu dem der Vorgang gehört. Dies gilt auch bei firmenübergreifender Bearbeitung und in Hintergrundjobs; ein späterer Wechsel im Firmenselektor darf die verwendeten Kontaktdaten nicht verändern. Bestehende versendete Dokumentstände bleiben geschützt.

Eine hinterlegte Kontakt-E-Mail-Adresse ist keine automatische Berechtigung, über dieses Postfach zu senden. Absender-/Postfachzuordnung und tatsächliche Microsoft-365-Senderechte werden gesondert geprüft. Fehlende Kontaktangaben dürfen nicht stillschweigend aus dem Profil einer anderen Firma übernommen werden.

Bestehende geschäftliche Kontaktdaten werden dem Wenzel-Profil zugeordnet und erhalten. Kontaktprofile für Global Mind und WeCombi werden ausdrücklich eingerichtet; es werden keine zusätzlichen Benutzerkonten benötigt.

**Empfängeradresse für Informationsmails:** Maßgeblich ist das Firmenprofil, in dessen Rolle der Benutzer die Information erhält. Wird ein Wenzel-Außendienstmitarbeiter über ein Global-Mind-Angebot informiert, geht die Nachricht an die E-Mail-Adresse seines Wenzel-Profils. Weder der Ursprungsmandant des Vorgangs noch eine zentrale Benutzeradresse oder die aktuell im Browser gewählte Firma ersetzen dieses Empfängerprofil. Fehlt dessen E-Mail-Adresse, gilt der ausdrücklich konfigurierte Ersatzempfänger; kein stillschweigender Wechsel zu einem anderen Firmenprofil.

Firmenübergreifende Ausschreibungsdokumentrechte werden in den **Usereinstellungen** gepflegt. Jede Freigabe benennt Benutzer, Zielmandant und Umfang. Beispiel: Ein Wenzel-Benutzer darf Global-Mind-Ausschreibungsdokumente lesen; daraus entsteht kein Gegenrecht für Global Mind. Ein solches Leserecht erlaubt weder Bearbeiten/Löschen noch Zugriff auf fremde Kalkulationen, Notizen, Leads, Angebote oder Kennzahlen.

Firmenübergreifende Rechte dürfen ausschließlich der Sysadmin und ausdrücklich dafür berechtigte Administratoren vergeben. Die Trennung zwischen zentraler Administration und Firmenadministration wird in einer Berechtigungsmatrix festgelegt. Direkte Dateiabrufe, Sammel-PDFs, Anhänge, Suche und Exporte unterliegen denselben Rechten wie die Oberfläche.

#### Funktionsbezogene Aktionsrechte (Ergänzung 17.09.2026)

Für die Rechtevergabe sind die konkreten Systemfunktionen je Bereich einzeln zu erfassen und getrennt zu vergeben. Bei Angeboten umfasst dies insbesondere Bearbeiten, Link senden, PDF senden, Kundenlink öffnen, PDF öffnen, Herunterladen, Kommentieren, intern senden, neue Version, Duplizieren, Papierkorb und Statusänderung. Dies gilt ebenso für Kunden, Leads, Dokumente, Ausschreibungen, Mail, Newsletter, Umsätze, Einstellungen und Administration.

Der [Funktionskatalog mit fachlichen Regeln](mandantenfaehigkeit/funktionsrechte.md) enthält die Gegenprüfung aller 668 Routenregistrierungen, 463 Controller-Funktionen sowie gesonderter Formular-/Backendaktionen. Datenstufen Info/Lesen/Schreiben und konkrete Aktionsrechte bleiben getrennt: Schreiben erteilt insbesondere kein pauschales Versand-, Export-, Download-, Lösch-, Freigabe- oder Administrationsrecht. Die bisherigen Sammelrechte werden vor produktiver Umstellung gezielt auf die einzelnen Funktionen abgebildet; bestehende Wenzel-Arbeitsmöglichkeiten werden dabei nachvollziehbar geprüft.

#### Rollenstandards und individuelle Übersteuerung

**Verbindliche Ergänzung:** Rollen erhalten administrierbare Standardberechtigungen. Diese werden bei der Rollenzuordnung übernommen und können in den Usereinstellungen für einzelne Benutzer gezielt übersteuert werden. Die Definition erfolgt je betroffenem Mandant, Fachbereich/Datenumfang und gegebenenfalls gesonderter Aktion.

Für die Informations-/Zugriffsstufen stehen als Standard oder individuelle Abweichung zur Verfügung: **kein Zugriff**, **nur Info**, **Leserecht**, **Schreibrecht**. „Rollenstandard verwenden“ ist eine eigene Auswahl und darf nicht mit „kein Zugriff“ verwechselt werden.

Vorgesehene Auswertung:

1. Ohne passende Rollen- oder individuelle Freigabe kein zusätzlicher Zugriff auf firmeninterne Daten.
2. Die zugewiesenen Rollen liefern die Standards innerhalb ihres ausdrücklich definierten Umfangs. Bei mehreren Rollen wird für dieselbe Zugriffsstufe der höchste gewährte Rollenstandard verwendet; getrennte Aktionsrechte bleiben getrennt.
3. Eine ausdrücklich gesetzte individuelle Abweichung ersetzt für genau diesen Umfang den Rollenstandard. Sie kann Rechte erweitern oder einschränken, einschließlich „kein Zugriff“.
4. Schreiben umfasst weiterhin Info und Lesen. Bei wirksamem Schreibrecht werden alle Informationen des berechtigten Umfangs automatisch bereitgestellt. Diese Folgerechte können nicht durch ein widersprüchliches separates Info-Häkchen abgeschaltet werden.
5. Gemeinsame Kundenstammdaten und die vereinbarte Sichtbarkeit von Ausschreibungsteilnahmen bleiben den eigenen gemeinsamen Zugriffsregeln unterworfen.

Die Usereinstellungen zeigen mindestens **Mandant**, **Bereich/Umfang**, **Rollenstandard mit Herkunft**, **individuelle Einstellung** und **wirksame Berechtigung**. Eine Aktion „Rollenstandard wiederherstellen“ entfernt die betreffende Ausnahme. Abweichungen werden optisch gekennzeichnet und Änderungen mit Bearbeiter, Zeitpunkt und vorherigem/neuem Wert protokolliert.

Änderungen an Rollenstandards wirken auf Benutzer, die den Standard erben; ausdrücklich gesetzte individuelle Ausnahmen bleiben erhalten. Bei Rollen-/Firmenwechsel oder Entzug einer Mitgliedschaft sind verbleibende individuelle und firmenübergreifende Freigaben zu prüfen; verwaiste Ausnahmen dürfen keine unbemerkten Zugänge erhalten. Eine Rollenzuordnung für eine Firma erzeugt keine stillschweigenden Rechte für andere Firmen.

Das Übersteuern in den Usereinstellungen ist eine administrative Funktion, keine Selbstfreigabe durch den betroffenen Benutzer. Firmenübergreifende Rollenstandards und individuelle Freigaben dürfen nur der Sysadmin und ausdrücklich dafür berechtigte Administratoren vergeben. Andere Administratoren dürfen Rechte nur innerhalb ihres delegierten Verwaltungsumfangs ändern.

Die konkreten Standardwerte der einzelnen Rollen werden in der Berechtigungsmatrix abgestimmt. Für bestehende Wenzel-Benutzer müssen dabei die bisherigen Arbeitsmöglichkeiten erhalten bleiben; Einführung oder Änderung der Rollenstandards darf keine ungeprüfte Rechtebereinigung auslösen.

### 3.3 Gemeinsame Ausschreibungen

- Jede Firma kann unabhängig festlegen, ob sie teilnimmt.
- Andere Firmen dürfen sehen, **welche Firma teilnimmt**, erhalten dadurch aber keinen Zugriff auf deren interne Inhalte.
- Originalunterlagen werden gemeinsam bereitgestellt. Arbeitsunterlagen, Kalkulationen, interne Notizen und Einreichungen bleiben der jeweiligen Firma zugeordnet.
- Gemeinsame Unterlagen und firmeninterne Dokumente sind beim Hochladen, Anzeigen und Exportieren eindeutig gekennzeichnet.
- Für Originalunterlagen sind Verantwortlichkeit, Änderungs-/Löschrechte, Versionierung und Information über neue Unterlagen oder Fristen festzulegen.
- Die Sichtbarkeit der Teilnahme umfasst nicht automatisch interne Bearbeitungsstände oder Ergebnisse. Ein weitergehender Umfang bedarf einer gesonderten Entscheidung.
- Historische Wenzel-Ausschreibungen samt Originalunterlagen bleiben für Global Mind und WeCombi unsichtbar, bis eine ausdrückliche Freigabe erfolgt. Die neue gemeinsame Ausschreibungsfunktion bewirkt keine rückwirkende Freigabe.

Als fachlicher Vorschlag für den internen Teilnahmeprozess gelten: Entscheidung offen, Teilnahme, keine Teilnahme, eingereicht, gewonnen, verloren. Bezeichnungen und Übergänge sind vor Umsetzung abzustimmen.

#### Portalliste je Mandant

**Verbindliche Ergänzung:** Die Ausschreibungsportale werden je Mandant getrennt geführt. Die Portalliste zeigt ausschließlich Einträge des ausgewählten Mandanten im Rahmen der Benutzerrechte.

- Jeder Portaleintrag gehört eindeutig zu einer Firma. Er umfasst Portalname, URL, Verknüpfung zum gemeinsamen Kundenstamm, Benutzername, Passwort, zuständige Benutzer und Login-Erinnerungen.
- Dasselbe externe Portal kann bei mehreren Mandanten unabhängig mit eigenen Einträgen, Zugangsdaten und Zuständigkeiten geführt werden. Gleiche URL oder gleicher Kunde führt nicht zur Zusammenführung.
- Loginintervalle, letzte Loginbestätigung, nächste Fälligkeit sowie E-Mail- und WeConnect-Erinnerungen werden je Mandant/Portaleintrag verwaltet.
- Zugangsdaten, Portalverwaltung und Erinnerungen werden nicht aufgrund einer gemeinsamen Ausschreibung oder einer Freigabe fremder Ausschreibungsdokumente mitgeteilt. Solche Dokumentrechte gewähren keine Portal- oder Zugangsdatenrechte.
- Eine firmeninterne Verknüpfung zwischen Ausschreibungsbearbeitung und Portal muss zum Mandanten der Teilnahme gehören. Eine gemeinsame Ausschreibungsansicht darf dadurch keine fremden Zugangsdaten offenlegen.
- Bestehende Portaleinträge, Kundenverknüpfungen und Erinnerungen gehören zu Wenzel Logistics GmbH. Sie bleiben bei der Umstellung erhalten; WeCombi und Global Mind erhalten keine automatisch kopierten Portalzugänge.

### 3.4 Firmenselektor und Gestaltung

Der Firmenselektor sitzt dauerhaft im Seitenkopf und zeigt Firmenname und Logo. Er bietet nur zulässige Firmen an. Bei einer einzigen Mitgliedschaft erscheint eine eindeutige Firmenanzeige ohne unnötige Auswahl.

Ein Firmenwechsel steuert die Datenansicht, Berechtigungen, Gestaltung und mandantenbezogenen Einstellungen. Neue Vorgänge werden der aktiven Firma zugeordnet. Bestehende Vorgänge und offene Formulare behalten ihre Firma, auch beim Arbeiten in mehreren Fenstern. Ungespeicherte Eingaben dürfen beim Wechsel nicht unbemerkt verloren gehen.

Das Grundlayout bleibt gemeinsam: Aufbau und Bedienung der Navigation, Formularraster, Feldhöhen, Abstände, Tabellen und Bedienverhalten. Welche Bereiche und Menüpunkte verfügbar sind, wird je Mandant gesteuert. Firmenfarben, Logos und Inhalte variieren. Farbe allein genügt nicht als Firmenkennzeichnung.

Verbindliche Bedienregeln:

- Deutlicher Firmenkopf unmittelbar über mandantenbezogenen Formularen.
- Pro Formular genau eine Firma bearbeiten; keine vermischten Eingabebereiche mehrerer Firmen.
- Eindeutige Aktionen, beispielsweise „Für WeCombi speichern“.
- Klare Gruppierung/Reiter, gleiche Feldhöhen und ausgerichtete Formularzeilen.
- Konsistente Positionen für Speichern, Abbrechen und Navigation; Fehler direkt am betroffenen Feld.
- Globale Einstellungen optisch getrennt und mit **„Gilt für alle Mandanten“** gekennzeichnet.
- Desktop- und Mobilansichten sowie Verwechslungsrisiken sind Teil der Abnahme.

#### Navigation und Funktionsfreischaltung je Mandant

**Verbindliche Ergänzung:** Nicht jeder Mandant muss alle Bereiche der Anwendung verwenden oder in seiner Navigation sehen. Funktionen/Module und die daraus abgeleiteten Navigationsbereiche werden je Mandant konfiguriert.

- Eine zentrale Funktionsübersicht legt je Mandant fest, welche Bereiche und zugehörigen Funktionen freigeschaltet sind. Beispiele sind WeMail, Leads, Angebote, Ausschreibungen, Portale, Auswertungen und Werkzeuge; konkrete Freischaltungen werden separat festgelegt.
- Die tatsächlich sichtbare Navigation ergibt sich aus Mandantenfreischaltung und wirksamen Benutzerrechten (Rollenstandard einschließlich individueller Übersteuerung). Reine Informationsrechte erlauben nicht automatisch das Öffnen einer Vorgangsverwaltung.
- Ein individuelles Benutzerrecht kann keine beim Mandanten deaktivierte Funktion freischalten. Die Funktionsfreigabe selbst benötigt eine entsprechende administrative Berechtigung.
- Deaktivierte Funktionen sind auch über direkte URLs, Schnittstellen, Schnellaktionen und eingebettete Bedienflächen gesperrt. Das Verstecken eines Menüeintrags allein ist keine Funktions- oder Zugriffssperre. Falls zusätzlich rein optische Menüausblendungen vorgesehen werden, müssen diese ausdrücklich von einer Funktionsdeaktivierung unterschieden werden.
- Die Steuerung berücksichtigt Untermenüs, Aktionen in Kundenakten, Dashboards, Suche und kontextbezogene Links. Leere Menügruppen werden ausgeblendet. Bezeichnungen, Anordnungssystem, Feld-/Menügestaltung und Bedienprinzipien bleiben konsistent.
- Abhängigkeiten zwischen Funktionen werden erfasst: Beispielsweise können Ausschreibungen, Portale, Angebote, Dokumente und Erinnerungen miteinander verbunden sein. Bei Änderungen müssen betroffene Funktionen und notwendige Voraussetzungen sichtbar sein; keine unbeabsichtigten Sackgassen in Arbeitsabläufen.
- Vor einer Deaktivierung sind Auswirkungen auf bestehende Vorgänge, offene Aufgaben, Informationsregeln, Integrationen und Hintergrundjobs zu definieren. Deaktivieren löscht keine Daten. Falls ein geregelter Lese-/Archivbetrieb für Bestandsdaten erforderlich ist, wird dieser ausdrücklich festgelegt.
- Bisherige Wenzel-Funktionen und Arbeitsmöglichkeiten bleiben bei der Migration freigeschaltet. Die neue Steuerung darf keine ungeprüfte Einschränkung des Bestands bewirken. Einstellungen für Global Mind und WeCombi werden gezielt eingerichtet.

Die Einstellungsmaske zeigt den betroffenen Mandanten, den Zustand der Funktion, zugehörige Navigationsbereiche und Abhängigkeiten. Eine Vorschau der resultierenden Navigation wird im Designkonzept berücksichtigt. Verwaltung und Änderungshistorie unterliegen den zentralen bzw. ausdrücklich delegierten Administrationsrechten.

### 3.5 Neuer Aufbau der Einstellungen

Bei gewähltem Mandanten werden dessen Einstellungen in einer einheitlichen Maske gepflegt:

| Bereich | Inhalte |
|---|---|
| Erscheinungsbild | Farben, Logo-Varianten, Browser-Icon |
| Firmendaten | Firmenwortlaut, Anschrift, UID, Kontakt- und Geschäftsangaben |
| Dokumente & PDF | Briefpapier, Kopf-/Fußzeilen, Layoutwerte und Dokumentgestaltung |
| Texte & Vorlagen | Textzuordnung, Standardtexte, Mail- und Angebotsvorlagen |
| Kommunikation | Absender, Postfächer, Signaturen und Benachrichtigungsempfänger |
| Mitarbeiter & Rechte | Firmenmitgliedschaften, Kontaktprofile je Mandant, Rollenstandards, individuelle Abweichungen, Abteilungen und Zuständigkeiten |
| Länder & Verfügbarkeit | Zugelassene Länder, Bausteintypen und Vorlagen |
| Funktionen & Navigation | Freigeschaltete Module, zugehörige Menüs, Abhängigkeiten und Auswirkungen von Änderungen |

Gemeinsame Layoutvorgaben, globale Bibliotheken und Freischaltungen werden separat zentral administriert. Zuständigkeiten für jedes Einstellungsfeld sind zu definieren. Länderbeschränkungen betreffen ausschließlich die verfügbaren Transportländer. Sie begrenzen weder die Sichtbarkeit des gemeinsamen Kundenstamms noch unmittelbar die Auswertungen; dort gelten die jeweiligen Firmen- und Benutzerrechte.

### 3.6 Bausteine, Vorlagen und Mandantenvariablen

Die vorgesehene Struktur trennt:

1. **Bausteintyp:** gemeinsame technische Funktion und Eingabestruktur, etwa FTL oder Offertbedingungen.
2. **Inhalt:** gemeinsam gepflegte Textvorlage oder ausdrücklich eigene Mandantenversion.
3. **Angebotsvorlage:** mandantenspezifische Auswahl, Reihenfolge und Voreinstellungen der freigegebenen Bausteine.
4. **Angebotsstand:** übernommener und nachvollziehbarer Inhalt des konkreten Angebots.

Gemeinsame Texte können Mandantenvariablen enthalten, beispielsweise:

> Vertragspartner ist {{mandant.firmenname}}, mit Sitz in {{mandant.anschrift}}, UID {{mandant.uid}}.

Vorgesehene Variablen umfassen Firmenwortlaut, Kurzname, Anschrift, UID, Firmenbuchnummer, Kontaktmail, Auftragsmail und Website. Werte werden je Mandant gepflegt. Die Auflösung richtet sich immer nach dem Eigentümermandanten des Vorgangs, nicht nach der aktuellen Benutzerauswahl.

Der Editor bietet „Variable einfügen“ und eine Mandantenvorschau. Unbekannte Variablen oder fehlende Pflichtwerte verhindern Freigabe/Versand. Gemeinsame Rechtstexte und Mandantenabweichungen werden versioniert und fachlich freigegeben. Es gibt keinen stillen Rückfall auf Texte einer anderen Firma.

Bestehende Angebote behalten ihre Texte und Versionen. Aktualisierungen bestehender Entwürfe erfolgen ausdrücklich. Einschränkungen für neue Bausteine, Vorlagen oder Länder dürfen bestehende Vorgänge nicht unbemerkt unbenutzbar machen; erforderliche Ausnahmen/Bereinigungen werden definiert.

### 3.7 Querschnittsfunktionen

Die Bestandsanalyse erfasst alle betroffenen Zugänge und Abläufe, insbesondere Kundenchronik, Ansprechpartner, Leads, Angebote, Ausschreibungsportale, Dokumente, Adresskarten, Suche, Auswertungen, Excel-/PDF-Exporte, öffentliche Angebotslinks, Kundenreaktionen, E-Mail-Versand, WeMail, Microsoft-365-Kalender, Shipping.net-/Umsatzimporte, Erinnerungen und Hintergrundjobs.

Jeder Ablauf erhält eine eindeutige Regel für Mandant, Datenzugriff, Absender, Gestaltung und Zuständigkeit. Gemeinsame technische Kataloge und Integrationszugänge werden nicht ungeprüft dupliziert. Zusätzliche Dokumentrechte erweitern keine Auswertungsrechte.

### 3.8 Informationsmails und Empfängerregeln

**Ergänzte Anforderung:** Empfänger von Informationsmails müssen nach Ereignis und Mandant definierbar sein. Die Regelung umfasst auch bewusst erlaubte Informationen zwischen Firmen, insbesondere bei gemeinsamen Kunden mit unterschiedlicher Betreuung.

Beispiel: Global Mind legt für Kunde A ein Angebot an. Eine ausdrücklich aktivierte Regel kann den bei Kunde A zugeordneten Wenzel-Außendienst informieren. Es wird das tatsächliche Ereignis „Angebot angelegt“ gemeldet; ein neu angelegter Lead ist ein separates Ereignis.

Vorgesehene Regeldefinition unter **Einstellungen → Benachrichtigungen**:

| Merkmal | Bedeutung / Beispiel |
|---|---|
| Ereignis | Lead angelegt, Angebot angelegt/versendet, Kundenreaktion, Ausschreibungsteilnahme |
| Ursprungsmandant | Firma, zu der das Ereignis gehört, etwa Global Mind |
| Empfängermandant | Firma, deren zuständige Benutzer informiert werden sollen, etwa Wenzel Logistics GmbH |
| Empfängeradresse | E-Mail-Adresse des Benutzerprofils im Empfängermandanten; im Beispiel das Wenzel-Profil |
| Empfänger | Dynamisch zuständiger Innen-/Außendienst des betreffenden Kunden in dieser Firma; ergänzend ausdrücklich ausgewählte Benutzer |
| Bedingung | Beispielsweise: Kunde hat einen zugeordneten Außendienst im Empfängermandanten |
| Informationsumfang | Benutzerstufe: nur Info, Leserecht oder Schreibrecht; jeweils für den ausdrücklich berechtigten Datenumfang |
| Versand | E-Mail; zusätzliche WeConnect-Meldung bzw. Zusammenfassung als noch zu priorisierende Option |
| Ersatzempfänger | Ausdrücklich definierter Benutzer bei fehlender/ausgeschiedener Zuständigkeit; keine automatische Erweiterung auf alle Mitarbeiter |

Die Ereignis-/Empfängermatrix wird nicht ausschließlich auf Angebote beschränkt. In der Detailplanung sind insbesondere folgende Bereiche zu prüfen:

| Bereich | Mögliche Ereignisse | Mögliche zuständige Empfänger |
|---|---|---|
| Leads | Anlage, Zuweisung, Abschluss | Eigene Verantwortliche; zusätzlich freigegebene Kundenbetreuer anderer Firmen |
| Angebote | Anlage, Versand, Annahme, Ablehnung, Änderungswunsch | Eigene Bearbeiter und Betreuer; gegebenenfalls freigegebene Betreuer anderer Firmen |
| Ausschreibungen | Neue Ausschreibung, Teilnahme einer Firma, Friständerung, neue Originalunterlage | Zuständige Benutzer der zugelassenen/beteiligten Firmen entsprechend der Sichtbarkeit |
| Gemeinsame Kundenstammdaten | Änderungen an Firmenangaben, Hauptadresse, UID oder Ansprechpartnern | Zugeordnete Betreuer der betroffenen Firmen |
| Betreuung und Freigaben | Innen-/Außendienständerung, Änderungsantrag, erteilte/entzogene Dokumentfreigabe | Betroffene Zuständige und ausdrücklich bestimmte Entscheider |

**Verbindliche Berechtigungsstufen:** Die wirksamen Rechte ergeben sich aus Rollenstandards und individuellen Übersteuerungen gemäß Abschnitt 3.2. In den Usereinstellungen werden Rechte für den Mandanten, dessen Daten betroffen sind, und den jeweiligen Fachbereich bzw. Datenumfang vergeben. Ohne passende Berechtigung erhält ein Benutzer keine firmeninterne Aktivitätsinformation.

| Stufe | Information | Zugriff |
|---|---|---|
| Nur Info | Berechtigte Aktivitätsmeldung gemäß Empfängerregel, beispielsweise „Global Mind hat für Kunde A ein Angebot angelegt“ | Kein Öffnen des fremden Vorgangs; keine Preise, Texte oder Dokumente |
| Leserecht | Umfasst das Informationsrecht; Zustellung gemäß Empfängerregel | Freigegebene Vorgänge/Inhalte ansehen und berechtigte Dokumente öffnen/herunterladen; keine Bearbeitung |
| Schreibrecht | Umfasst Info und Lesen; alle Informationen innerhalb des berechtigten Bereichs werden automatisch bereitgestellt, ohne zusätzliche Informationsfreigabe oder Empfängereintragung | Bearbeiten innerhalb des ausdrücklich freigegebenen Umfangs; keine automatische Erweiterung auf weitere Firmen oder Fachbereiche |

Die Stufen gelten gerichtet und nur für den vergebenen Umfang. Ein Leserecht auf Global-Mind-Ausschreibungsdokumente erweitert sich nicht auf Global-Mind-Angebote oder Kalkulationen. Das eigene Informationsrecht ist eine ausdrückliche Ausnahme von der sonstigen Geheimhaltung firmeninterner Aktivitäten und gibt ausschließlich die dafür erlaubten Metadaten frei. Die bereits vereinbarte gemeinsame Sichtbarkeit der Ausschreibungsteilnahme bleibt davon unberührt.

Benachrichtigungsregeln bestimmen Ereignisse und zusätzliche Empfänger für Info-/Leseberechtigte; sie vergeben selbst keine Zugriffsrechte. Schreibberechtigte werden für alle Ereignisse ihres berechtigten Datenumfangs automatisch als Informationsempfänger berücksichtigt. Auch bei automatischer Aufnahme gelten Mandantengrenzen, eingeschränkte Zuständigkeiten und Dublettenvermeidung. Es entsteht keine rückwirkende Nachrichtenflut für historische Vorgänge.

Besondere Rechte gehören in die Usereinstellungen und werden durch den Sysadmin oder ausdrücklich dafür berechtigte Administratoren vergeben. Links und Anhänge dürfen nur innerhalb entsprechender Leserechte ausgegeben werden. Reine Informationsrechte schaffen keine Firmenmitgliedschaft. Schreiben umfasst keine zusätzlichen Lösch-, Freigabe- oder Administrationsrechte; solche getrennten Aktionsrechte bleiben ausdrücklich geregelt.

Verbindliche Rahmenbedingungen für das Konzept:

- Freigaben und Empfängerregeln gelten ausschließlich in der ausdrücklich konfigurierten Richtung.
- Bei dynamischen Empfängern zählt die Kundenbetreuung des Empfängermandanten, nicht die Betreuung des Ursprungsmandanten.
- Eine Person mit mehreren Rollen/Mitgliedschaften erhält ein Ereignis nicht mehrfach; Inhalte dürfen durch die Zusammenfassung nicht um fremde Rechte erweitert werden.
- Empfänger und Berechtigungen werden auch bei verzögertem Versand erneut geprüft. Ausgeschiedene Benutzer und entzogene Rechte werden berücksichtigt.
- Fehlende Empfänger und Versandfehler sind nachvollziehbar; Wiederholungen dürfen keine Mehrfachinformation desselben Ereignisses erzeugen.
- Bestehende Wenzel-Informationsmails werden inventarisiert und erhalten. Neue firmenübergreifende Regeln werden ausdrücklich eingerichtet; keine rückwirkenden Informationsmails aufgrund der Migration und keine automatische Freigabe historischer Ausschreibungen.
- Jede Regel muss vor Aktivierung erkennen lassen, welche Benutzer bei einem Beispielereignis informiert würden und welcher Inhalt zulässig wäre. Die konkrete Vorschau-/Prüfoberfläche wird im Designkonzept ausgearbeitet.

### 3.9 Datenherkunft, Adressqualität und externe Systemnummern

#### Quellen und führendes System

**Translogica ist das führende System.** Adressdaten werden von Translogica zu BMD exportiert. WeConnect soll Kunden-/Adressdaten und Umsatzdaten sowohl aus Translogica als auch aus Shipping.net erhalten. Laut Auftraggeber sind die Umsätze beider Quellen vollständig getrennt; sie können nach bestätigter Mandantenzuordnung und einheitlicher Betrags-/Periodendefinition gemeinsam ausgewertet werden.

| System | Zugang / Rolle | Bekannter Stand |
|---|---|---|
| Translogica | Ausschließlich lesender Datenbankzugriff auf vom Hersteller bereitgestellte Views | Details zu Views, Feldern, stabilen Schlüsseln und Aktualisierung folgen; Haupt- und Niederlassungsadressen sollen unterscheidbar sein |
| Shipping.net | CSV-Dateien für Adressen und Umsätze | Adressabgleich grundsätzlich aktiv, Feinschliff ausständig; Umsatzformat und fachliche Buchungsregeln noch zu spezifizieren |
| BMD | Empfänger des Translogica-Adressexports | TL-Nummer entspricht der BMD-Nummer; daraus folgt kein zusätzlicher BMD-Importauftrag |

**Aktuelle Quellenzuordnung je Mandant:**

| Mandant | Translogica | Shipping.net |
|---|---|---|
| Wenzel Logistics GmbH | Ja | Ja |
| Global Mind | Ja, derzeit einzige der beiden Quellen | Nein |
| WeCombi | Ja | Ja |

Wenzel und WeCombi nutzen aktuell Translogica und Shipping.net, Global Mind derzeit nur Translogica. Eine spätere Shipping.net-Nutzung durch Global Mind ist ausdrücklich vorgesehen und muss durch Konfiguration ohne Programmänderung möglich sein. Diese Matrix beschreibt externe Quellen, nicht bereits importierte operative WeConnect-Daten: Die Zuordnung aller bisherigen WeConnect-Bestandsvorgänge zu Wenzel bleibt unverändert.

Die Quellenfreigabe wird je Mandant beziehungsweise Datenanbindung konfiguriert, nicht fest im Programm verankert. Die Pflege erlaubt mehrere Quellen je Mandant und mehrere Mandanten je Quelle. Eine Freischaltung erfordert eine geprüfte Zuordnung der externen Mandantenkennzeichen und passende Importkonfiguration; sie überträgt keine bestehenden fremden Nummern oder Umsätze automatisch. Importzuordnung und Nummernpflege berücksichtigen diese Freigabe. Aktuell darf eine Shipping.net-Nummer nicht Global Mind zugeordnet werden; entsprechende Mandantenwerte in Importen werden zur Klärung angehalten. Für gemeinsame Shipping.net-Zuordnungen kommen nur die ausdrücklich gewählten, freigegebenen Mandanten Wenzel und WeCombi in Betracht. Daraus folgt keine automatische Gleichheit ihrer Geschäftspartnernummern. Die gemeinsame TL-/BMD-Nummer für Wenzel und Global Mind bleibt davon unabhängig. Spätere Änderungen der Quellenfreigabe werden ausdrücklich eingerichtet und protokolliert.

Translogica bleibt im Zugriff schreibgeschützt; WeConnect-Korrekturen werden darüber nicht zurückgeschrieben. Die Importadapter bleiben je Quelle getrennt und verwenden gemeinsame, geprüfte Zuordnungsregeln. Der aktive Shipping.net-Abgleich wird nicht ohne Prüfung durch die neue Konzeption ersetzt. Rohwerte, Quelle, Quellschlüssel, Importlauf und Importzeitpunkt bleiben nachvollziehbar; der Importzeitpunkt ist kein Beleg für den ursprünglichen Anlagezeitpunkt.

#### Hauptadresse, Niederlassung und Lieferadresse

- **Translogica:** Die Unterscheidung Hauptadresse/Niederlassungsadresse wird aus den dokumentierten Feldern und Beziehungen der Herstellerview übernommen. Die konkrete Zuordnung bleibt bis zum Vorliegen der View offen; sie wird nicht aus vermuteten Spalten oder Nummern abgeleitet.
- **Shipping.net:** Innerhalb einer eindeutig bestimmten Kundengruppe ist die Adresse mit der numerisch niedrigsten Geschäftspartnernummer die führende Adresse; weitere Adressen dieser Gruppe sind Lieferadressen. Dies ist keine globale Sortierung über alle Kunden und keine automatische Einstufung als rechtliche Niederlassung. Die UID ist laut Auftraggeber das zuverlässigste und vorrangige Gruppierungsmerkmal. Dafür wird sie einschließlich Länderpräfix normalisiert verglichen. Fehlende, offensichtlich fehlerhafte oder widersprüchlich zugeordnete UIDs führen zur gesonderten Prüfung; ein ähnlicher Firmenname ersetzt keine belastbare Gruppierung. Eine UID-Gruppe ist keine pauschale Freigabe, bereits getrennte WeConnect-Kunden automatisch zusammenzuführen. Die Originalnummer bleibt einschließlich führender Nullen erhalten; ungültige oder nicht eindeutig vergleichbare Werte erfordern Prüfung.
- **Quellenkonflikte:** Die Shipping.net-Hauptadressregel gilt für die Einordnung innerhalb dieser Quelle. Sie überschreibt keine bestätigte Translogica-Hauptadresse. Widersprüche zwischen Quellen werden gegenübergestellt und nachvollziehbar entschieden; bestehende bestätigte Verknüpfungen werden nicht allein wegen einer neu gelieferten kleineren Nummer umgehängt.
- **Datenqualität:** Lieferadressen aus Shipping.net sind häufig unzureichend gepflegt; auch bei Translogica ist die Qualität weiterer Adressen nicht vorauszusetzen. Sie bleiben mit Quelle und Prüfzustand erkennbar, gezielt bearbeitbar und werden nur im benötigten Umfang verwendet. Eine Lieferadresse ersetzt nicht automatisch die geprüfte Hauptadresse. Der Import einer schlechten Zusatzadresse darf den nutzbaren Kundenstamm nicht blockieren.
- **Korrekturen:** Für manuell geprüfte WeConnect-Korrekturen ist eine Regel je Feld vorzusehen: Quellwert, übernommener Wert und bestätigte lokale Abweichung bleiben unterscheidbar. Ein Folgeimport darf eine bestätigte Korrektur nicht unbemerkt zurücksetzen. Konflikte mit dem führenden System werden zur Klärung angezeigt; die konkrete Übernahme-/Freigaberegel ist vor Automatisierung festzulegen.
- **UID:** Bei einem Großteil ist eine UID vorhanden. Private, Kleinunternehmen, Vereine und Institutionen ohne UID werden gesondert behandelt. Aus einer fehlenden UID darf keine dieser Eigenschaften automatisch abgeleitet werden. Diese Fälle benötigen eigene, noch festzulegende Abgleich-/Anlageregeln und erzeugen keine pauschale Ausnahme von bestehenden Prüfungen.

#### Gemeinsame und mandantenspezifische externe Nummern

**Bezeichnungen:** Die Shipping.net-Nummer heißt in der Oberfläche **„Geschäftspartnernummer“**, bei Bedarf mit dem Zusatz „Shipping.net“. Die Translogica-Nummer wird als **„TL-/BMD-Nummer“** bezeichnet; sie entspricht laut Vorgabe der BMD-Nummer. Die Begriffe bezeichnen unterschiedliche Quellsysteme und dürfen nicht allein wegen identischer Zahlen zusammengeführt werden.

Ein gemeinsamer WeConnect-Kunde kann mehrere externe Zuordnungen besitzen. Jede Zuordnung enthält Quellsystem beziehungsweise Datenanbindung, Originalnummer, Zielkunde und gegebenenfalls Zieladresse sowie ihren Geltungsbereich. Nummern werden als Identifikatoren gespeichert, nicht als frei verrechenbare Zahlen.

Vorgesehene Pflege in einer übersichtlichen Liste mit **System**, **Nummer**, **Kunde/Adresse** und Dropdown **Geltung**:

- **Gemeinsam:** Zuordnung für ausdrücklich gewählte Mandanten, zum Beispiel dieselbe TL-/BMD-Nummer für Wenzel Logistics und Global Mind.
- **Mandantenspezifisch:** Zuordnung für genau einen gewählten Mandanten; derselbe Kunde kann in einem anderen Mandanten eine andere externe Nummer besitzen.

Die Geltung wird ausdrücklich gepflegt und nicht aus dem aktuell im Browser gewählten Mandanten geraten. Ein neu angelegter Mandant erhält nicht automatisch alle gemeinsamen Zuordnungen. Widersprüchliche gemeinsame und individuelle Einträge für denselben Anbindungskontext sind vor Nutzung aufzulösen; kein stilles Überschreiben oder Erraten einer Nummer. Identische Nummern können in nachweislich getrennten externen Nummernräumen unterschiedliche Bedeutungen haben. Für denselben externen Schlüssel im selben Geltungsbereich darf dagegen keine mehrdeutige Kunden-/Adresszuordnung entstehen.

Die gemeinsame TL-/BMD-Nummer begründet weder gemeinsame Umsätze noch zusätzliche Zugriffsrechte. Bestehende externe IDs und bestätigte Adresszuordnungen bleiben erhalten und werden kontrolliert in das neue Zuordnungsmodell überführt. Änderungen an Verknüpfungen und deren Geltung werden mit Benutzer, Zeitpunkt und vorherigem/neuem Wert protokolliert.

#### Umsatzzuordnung und Abnahme der Daten

**Noch zu bestätigende Annahme:** Der Auftraggeber geht davon aus, dass die Umsatzdaten mit dem Mandanten gekennzeichnet werden können. Feldname, mögliche Werte und Vollständigkeit sind anhand der tatsächlichen Shipping.net-CSV und Translogica-View zu bestätigen. Die Quellkennzeichen werden ausdrücklich den WeConnect-Mandanten zugeordnet.

Jeder Umsatz benötigt unabhängig von der gemeinsamen Kundennummer einen eindeutig bestimmten Mandanten. Die Zuordnung erfolgt aus einem dokumentierten Mandantenmerkmal der Quelle oder einer ausdrücklich festgelegten, eindeutig getrennten Datenanbindung. Dieselbe TL-/BMD-Nummer bei Wenzel und Global Mind reicht dafür nicht aus. Unklare Datensätze bleiben in der Klärung und fließen nicht in Mandantensummen ein.

**Geklärt:** Translogica und Shipping.net liefern vollständig getrennte Umsätze. In einer gemeinsamen Auswertung werden die freigegebenen Beträge je Mandant, Zeitraum und kompatibler Währungs-/Betragsbasis addiert; die Quelle bleibt für Kontrolle und getrennte Auswertung erhalten. Gleiche Buchungsnummern in verschiedenen Quellen sind keine Umsatzdublette. Die Eindeutigkeit einer Buchung berücksichtigt Quelle, Datenanbindung, externen Mandanten und Buchungsschlüssel gemäß jeweiligem Datenvertrag. Je Quelle sind Buchungsschlüssel, Kunden-/Adressreferenz, Mandantenbezug, Zeitraum/Datumsbasis, Währung, Netto-/Bruttobedeutung, Vorzeichen, Stornos, Korrekturen und Vollbestand versus Änderungen zu definieren. Wiederholte Dateien oder wiederholtes Lesen derselben View dürfen Umsätze nicht vervielfachen. Fehlende Zeilen in einem Teilauszug sind keine automatische Löschanweisung.

Erst der Abgleich mit bestätigten Quellsummen je Mandant und Zeitraum gibt neue Umsatzdaten zur verlässlichen Auswertung frei. Die bestehende Vorgabe bleibt erhalten: Unvollständig oder fehlerhaft importierte Umsätze werden nicht zur Erkennung von Neukunden oder für umsatzbasierte Unternehmensfilter herangezogen. Neue Importquellen führen nicht rückwirkend zu ungeprüften Änderungen an historischen Vorgängen oder Benachrichtigungen.

## 4. Liefergegenstände

- Abgestimmte Daten-, Rechte- und Einstellungsmatrix.
- Bestandsinventar einschließlich WeCombi-Konfiguration und Auswirkungsregister.
- UI-/Designkonzept mit Mandantenselektor, Einstellungsstruktur und Beispieldarstellungen.
- Technisches Umsetzungskonzept mit klarer Mandantenzuordnung und zentraler Zugriffsprüfung.
- Konzept für gemeinsame Ausschreibungen, Teilnahme und gerichtete Dokumentfreigaben.
- Konzept für Textversionen, Variablen und historische Dokumentstände.
- Ereignis-/Empfängermatrix für Informationsmails einschließlich bestehender Benachrichtigungen, firmenübergreifender Regeln und zulässigem Informationsumfang.
- Migrations-, Bereinigungs-, Test-, Betriebs- und Rückfallplan.
- Stufenplan für die Einführung bei laufender Bearbeitung, einschließlich Versionskompatibilität, Schutz offener Formulare, Hintergrundjobs, Last-/Sperrprüfung und datenerhaltendem Rückweg.
- Quellen- und Zuordnungskonzept für Translogica, Shipping.net und die TL-/BMD-Nummer: gemeinsame/mandantenspezifische externe IDs, Adresshierarchie, Qualitäts-/Korrekturregeln und geprüfte Umsatzabgrenzung.
- Nach gesonderter Freigabe: Umsetzung, dokumentierte Migration und Abnahmeprotokoll.

Die bestehende Architekturvorgabe gilt weiter: keine neue Fachlogik im Monolith; Weiterentwicklungen erfolgen in benannten Controllern, Services und Views. Bestehende Übergangsabläufe sind vor ihrer fachlichen Erweiterung auszulagern.

## 5. Vorgehen und Freigabepunkte

| Phase | Ergebnis / Freigabepunkt |
|---|---|
| 1. Anforderungen und Inventar | Offene Entscheidungen, Datenklassifizierung und Auswirkungen abgestimmt |
| 2. Bedienung und Rechte | Designentwürfe, Firmenwechsel und Berechtigungsmatrix abgenommen |
| 3. Technisches Fundament | Mandantenzuordnung und Zugriffstrennung einschließlich gemeinsamer Daten geprüft |
| 4. Fachmodule und Einstellungen | Kundenbetreuung, Leads, Angebote, Texte, Gestaltung und Integrationen umgesetzt |
| 5. Ausschreibungen | Gemeinsame Originale, getrennte Teilnahme und Dokumentausnahmen geprüft |
| 6. Probelauf und Abnahme | Migration auf Testbestand unter gleichzeitiger Bearbeitung, Vorher-/Nachher-Vergleich, Last-/Sperrprüfung, offene Formulare, Worker und datenerhaltender Rückweg geprüft |
| 7. Produktive Einführung in Stufen | Gesondert freigegebene Erweiterung und Bestandszuordnung bei weiterlaufendem Wenzel-Betrieb; anschließend kontrollierte Mandantenaktivierung mit Überwachung und Übergabe |

Termin- und Aufwandsplanung erfolgen nach Phase 1. Dieser Entwurf ist kein Auftrag zur sofortigen Implementierung oder Produktivmigration.

## 6. Abnahmekriterien

- Gemeinsame und mandantenspezifische Systemnummern werden eindeutig gepflegt und aufgelöst; Originalnummern und bestehende Verknüpfungen bleiben erhalten. Eine gemeinsame TL-/BMD-Nummer vermischt weder Mandantenumsätze noch Rechte.
- Quellenfreigaben gelten auch für Import und Nummernpflege: Shipping.net aktuell nur Wenzel/WeCombi, Translogica für alle drei Mandanten. Eine spätere Shipping.net-Freigabe für Global Mind ist ohne Programmänderung möglich. Nicht freigegebene Kombinationen werden nicht stillschweigend zugeordnet; die externe Quellenmatrix verändert keine historischen WeConnect-Mandantenzuordnungen.
- Haupt-, Niederlassungs- und Lieferadressen folgen den bestätigten Quellregeln. Die niedrigste Shipping.net-Geschäftspartnernummer wird nur innerhalb einer eindeutig bestimmten Kundengruppe verwendet. Schlechte Zusatzadressen überschreiben keine geprüfte Hauptadresse oder bestätigte lokale Korrektur.
- Translogica-Zugriffe sind ausschließlich lesend. Wiederholte CSV-/View-Importe sind ohne doppelte Umsätze möglich; Quellsummen, Mandantenbezug und Korrekturen sind vor Freigabe der Umsatzdaten abgeglichen. Die vollständig getrennten Umsatzquellen werden bei gleicher fachlicher Bezugsbasis addiert, ohne gleichlautende Quellnummern fälschlich zusammenzuführen.
- Neue Kontakte dokumentieren anlegenden Benutzer, Anlage-Mandant und Zeitpunkt und zeigen diese Herkunft im Kontaktdetail. Parallele Fenster, alternative Anlagewege und spätere Änderungen verfälschen sie nicht. Bestandszuordnungen und unbekannte historische Angaben sind erkennbar; gemeinsame Kontaktnutzung bleibt erhalten.
- Alle Bestandsvorgänge sind eindeutig Wenzel Logistics GmbH zugeordnet; keine unbeabsichtigte Freigabe an neue Mandanten.
- Bestehende Wenzel-Arbeitsabläufe und Berechtigungen funktionieren nachweislich weiter; vereinbarte Abweichungen sind dokumentiert und bereinigt.
- Wenzel kann während der Einführung weiter anlegen, bearbeiten, speichern und versenden. Versionswechsel werden mit offenen Formularen, parallelen Sitzungen, Uploads, PDFs und Kundenreaktionen geprüft; keine verlorenen Eingaben oder falschen Mandantenzuordnungen.
- Die Bestandszuordnung berücksichtigt gleichzeitig neu angelegte und geänderte Daten, ist fortsetzbar und verursacht keine unvertretbaren Datenbanksperren oder Antwortzeiten. Konkrete Betriebsgrenzen sind vor Produktivfreigabe festgelegt und im Probelauf eingehalten.
- Cronjobs und Queues verarbeiten bestehende und neue Aufträge mit korrektem Mandanten, ohne Verlust oder Doppelversand. Der Rückweg erhält alle seit Beginn der Einführung gespeicherten Änderungen sowie die Zugriffstrennung; dies ist im Probelauf einschließlich Daten neuer Mandanten nachgewiesen.
- Ein Benutzer mit mehreren Firmenmitgliedschaften erhält ausschließlich die im jeweiligen Kontext erlaubten Rechte.
- Wenzel- und Global-Mind-Benutzer verwenden die bestehende gemeinsame Microsoft-365-Anbindung. Dieselbe Identität wird nicht je Firma doppelt angelegt; Anmeldung, Firmenmitgliedschaften und Kontaktprofile bleiben getrennte Zuordnungen. Die gemeinsame Microsoft-Organisation erzeugt keine unbeabsichtigten Firmenrechte.
- Rollenstandards, Vererbung und individuelle Erweiterung/Einschränkung bis „kein Zugriff“ werden korrekt ausgewertet und nachvollziehbar angezeigt. Das Wiederherstellen des Standards, Änderungen am Standard und mehrere Rollen sind geprüft. Benutzer können ihre Rechte nicht selbst erhöhen.
- Innen-/Außendienstzuordnungen desselben Kunden können je Firma unabhängig gepflegt und korrekt übernommen werden.
- Kundenstatus, Konditionen und Potential sind je Kunde und Mandant getrennt. Pflege, Filter, Auswertungen und Exporte verwenden den richtigen Firmenbezug. Bestehende Werte bleiben Wenzel zugeordnet; es gibt keine automatische Übertragung an neue Mandanten.
- Firmenwechsel und parallele Fenster verursachen keine falschen Zuordnungen, Absender oder Designs.
- Navigation und Funktionszugriff entsprechen Mandantenfreischaltung und wirksamen Benutzerrechten. Direkte Aufrufe umgehen keine deaktivierten Funktionen. Abhängigkeiten sind berücksichtigt; bisherige Wenzel-Arbeitsabläufe bleiben erhalten.
- Dieselbe Person kann je Mandant unterschiedliche Kontaktangaben einschließlich Dienstanschrift besitzen. Firmenanschrift und abweichende Dienstanschrift werden korrekt aufgelöst und in der Oberfläche kenntlich gemacht. Dokumente und Kommunikation verwenden das zum Vorgang gehörende Profil; Änderungen wirken nicht auf andere Firmenprofile oder die zentrale Anmeldung. Eine Kontaktadresse allein gewährt keine Sendeberechtigung.
- Teilnahme anderer Firmen ist sichtbar; deren interne Inhalte bleiben gesperrt. Gerichtete Dokumentausnahmen funktionieren ohne Gegenfreigabe.
- Portallisten, Zugangsdaten und Login-Erinnerungen sind mandantenbezogen getrennt. Gleiche externe Portale können unabhängig geführt werden; Dokumentfreigaben erweitern keine Portalrechte. Bestehende Wenzel-Portale und Erinnerungen bleiben erhalten.
- Zugriffsschutz gilt auch für direkte Links, Suchtreffer, Exporte, Sammelberichte, Anhänge und Hintergrundprozesse.
- Variablen verwenden den richtigen Mandanten; bestehende Dokumentstände bleiben erhalten.
- Länderbeschränkungen wirken ausschließlich auf verfügbare Transportländer. Kunden und Ansprechpartner werden dadurch nicht ausgeblendet. Einschränkungen für Bausteine und Vorlagen entsprechen der abgestimmten Regel und umgehen den Bestandsschutz nicht.
- Informationsmails erreichen ausschließlich berechtigte Empfänger gemäß ihrer Stufe. Schreibberechtigte werden innerhalb ihres berechtigten Umfangs automatisch informiert. Empfängerregeln berücksichtigen die richtige Kundenbetreuung und legen keine unzulässigen Inhalte offen. Keine rückwirkenden oder doppelten Migrationsbenachrichtigungen.
- Probelauf und Vorher-/Nachher-Vergleich zeigen keine ungeklärten Datenverluste oder Funktionsabweichungen; ein geprüfter Rückweg liegt vor.
- Handbuch, Zuständigkeiten und Abnahmeprotokoll sind vollständig.

## 7. Klärungen und verbleibende Planungsdetails

Die im Zuge der Zusammenfassung gestellten Fragen wurden wie folgt entschieden:

| Nr. | Entscheidung | Verbindliche Festlegung |
|---|---|---|
| E1 | Historische Ausschreibungen | Historische Wenzel-Ausschreibungen und ihre Originalunterlagen werden für andere Mandanten ausschließlich nach ausdrücklicher Freigabe sichtbar. |
| E2 | Kunden-Ansprechpartner | Gemeinsam gepflegt und genutzt, ebenso wie Firmenname, UID und Adressen. |
| E3 | Länderbeschränkungen | Ausschließlich verfügbare Transportländer. Keine zusätzliche Länderbeschränkung der Kundensichtbarkeit oder Auswertungen. |
| E4 | Vergabe firmenübergreifender Rechte | Sysadmin und ausdrücklich dafür berechtigte Administratoren; Pflege in den Usereinstellungen. |

**E5 entschieden:** Drei Benutzerstufen: nur Info, Leserecht und Schreibrecht. Leserecht umfasst Info; Schreibrecht umfasst beide und führt zur automatischen Bereitstellung aller Informationen im berechtigten Bereich. Die Rechte sind je Mandant/Fachbereich/Datenumfang begrenzt.

**E6 festgelegt:** Pflegbare Standardberechtigungen je Rolle, gezielt übersteuerbar in den Usereinstellungen. Individuelle Abweichungen können den Standard erhöhen oder einschränken; Standard und wirksame Rechte müssen sichtbar sein.

**E7 festgelegt:** Ausschreibungsportallisten werden je Mandant getrennt geführt, einschließlich Zugangsdaten, Zuständigkeiten und Login-Erinnerungen.

**E8 festgelegt:** Ein Benutzerkonto je Person mit unterschiedlichen geschäftlichen Kontaktprofilen einschließlich Dienstanschrift je Mandant. Jede Firma hat ihre eigene Firmenanschrift; die vorgesehene Profilpflege erlaubt deren Verwendung oder eine abweichende Dienstanschrift. Informationsmails gehen an die E-Mail-Adresse des Profils, in dessen Firmenrolle der Benutzer informiert wird: beim Wenzel-Außendienst über ein Global-Mind-Angebot an das Wenzel-Profil.

**E9 festgelegt:** Kundenstatus, Konditionen und Potential sind verbindlich je Kunde und Mandant zu führen.

**E10 festgelegt:** Navigation und zugehörige Funktionen werden je Mandant freigeschaltet; sichtbare Bereiche hängen zusätzlich von den wirksamen Benutzerrechten ab. Einheitliches Grundlayout bleibt erhalten.

**E11 festgelegt:** Die Einführung erfolgt bei weiterlaufender Arbeit der Kolleginnen und Kollegen. Schutz laufender Bearbeitungen, kompatible Zwischenstände und ein datenerhaltender Rückweg sind verbindlich. Etwaige unvermeidbare Unterbrechungen benötigen eine gesonderte Abstimmung und sind nicht pauschal freigegeben.

**E12 festgelegt:** Die Kontaktanlage dokumentiert den ausführenden Benutzer, die Firma des Anlagekontexts und den Zeitpunkt. Die Herkunft bleibt dauerhaft nachvollziehbar, ohne die gemeinsame Nutzung der Kunden-Ansprechpartner einzuschränken.

**E13 festgelegt:** Translogica ist das führende System mit lesendem View-Zugriff; Shipping.net liefert CSV. TL-Nummer entspricht BMD-Nummer, die Shipping.net-Nummer heißt Geschäftspartnernummer. Externe Nummern müssen gemeinsam oder mandantenspezifisch pflegbar sein. Shipping.net: niedrigste Geschäftspartnernummer je eindeutig bestimmter Kundengruppe als Hauptadresse, weitere als Lieferadressen; die UID ist das vorrangige Gruppierungsmerkmal; fehlende oder widersprüchliche UIDs werden gesondert geprüft.

**E14 festgelegt:** Die UID ist das zuverlässigste Gruppierungsmerkmal für Shipping.net-Adressen. Translogica- und Shipping.net-Umsätze sind vollständig getrennt. Eine Mandantenkennzeichnung der Umsatzdaten wird erwartet, ist aber erst anhand der Lieferformate zu bestätigen.

**E15 festgelegt:** Wenzel Logistics und WeCombi nutzen derzeit Translogica und Shipping.net, Global Mind derzeit nur Translogica. Die Zuordnung ist offen konfigurierbar: mehrere Quellen je Mandant, mehrere Mandanten je Quelle. Shipping.net kann später ohne Programmänderung für Global Mind freigeschaltet werden; externe Mandantenkennzeichen und Zuordnungen sind dabei ausdrücklich einzurichten.

**E16 bestätigt:** Global-Mind-Benutzer sind in derselben Microsoft-365-Umgebung wie Wenzel integriert. Die bestehende Anbindung ist Grundlage der Benutzereinbindung; Firmenmitgliedschaften, Rechte und Kontaktprofile werden unabhängig davon in WeConnect gepflegt.

Folgende Details werden in der Anforderungs-/Bestandsanalyse konkretisiert und sind noch keine festgelegten Automatismen:

- Änderungs-, Lösch-, Zusammenführungs- und Versionsrechte für gemeinsame Stammdaten und Originalunterlagen; Zuständigkeit für ausdrückliche historische Ausschreibungsfreigaben.
- Translogica-Views mit Hersteller klären: stabile Schlüssel, Mandantenmerkmal, Haupt-/Niederlassungsbeziehung, Änderungs-/Löschkennzeichen und Umsatzdefinition; konkrete Muster und Zugriffskonfiguration folgen.
- Shipping.net-Umsatz-CSV und Translogica-View: angenommene Mandantenkennzeichnung mit realen Feldern/Werten und Vollständigkeit bestätigen; Perioden-/Betragsdefinitionen und Quellschlüssel dokumentieren. Die Umsatzquellen sind laut Auftraggeber vollständig getrennt. Nummerngleichheit allein begründet weder Kundenzusammenführung noch Umsatzgleichheit.
- Regeln für UID-lose Kunden, lokale Korrekturen gegenüber führenden Quellwerten und verbleibende Kundenbeziehungsfelder konkretisieren. Kundenstatus, Konditionen und Potential sind bereits verbindlich mandantenbezogen festgelegt.
- Nummernkreise, firmenspezifische Absender und verbindliche Firmendaten.
- Projektverantwortlichkeiten, Budget, Termin und Priorisierung des Zusatzumfangs.
- Technische Bereitstellungsstrategie, unterstützte Versionsübergänge, Messgrenzen für Antwortzeiten/Sperren/Queues und Verantwortliche für die überwachte Einführung auf der vorhandenen Infrastruktur.

## 8. Ergänzende Ideen – noch nicht verbindlich beauftragt

Die folgenden Vorschläge sind separat zu priorisieren. Sie gelten nicht automatisch als freigegebener Zusatzumfang:

- Einrichtungsassistent mit Vollständigkeitsprüfung vor Freischaltung eines Mandanten.
- Vorbereitete Design-/Textänderungen mit Vorschau und ausdrücklicher Veröffentlichung.
- Übersicht der tatsächlich wirksamen Rechte („Wer sieht was?“), einschließlich aller Fremdfreigaben.
- Befristete Vertretungen und automatische Beendigung zusätzlicher Rechte.
- Kontrollierte Übernahme/Kopie von Vorgängen oder Vorlagen zwischen Mandanten.
- Schutz vor gleichzeitigem Überschreiben gemeinsamer Kundenstammdaten.
- Kenntnisnahmebestätigung je Firma bei neuen Ausschreibungsunterlagen oder Friständerungen.
- Stilllegung eines Mandanten mit Erhalt historischer Unterlagen und geregeltem Umgang mit offenen Aufgaben.

Die korrekte Firmenbindung in mehreren Fenstern und die richtige Firma auf externen Angebots-/Download-/Bestätigungsseiten sind bereits Teil des Kernumfangs.

### Konkretisierung Rollenstandards: Angebote / Wenzel (17.09.2026)

[39 Angebotsaktionen mit vorgeschlagenen Rollenstandards und Codebefunden](mandantenfaehigkeit/rollenmatrix-angebote-wenzel.md) dokumentiert. Der Live-Abgleich bestätigt sieben Rollen einschließlich Disponent und 80 relevante Rechtezuweisungen. Alle fünf Fachrollen haben im Dialog bestätigte Aktionsstandards. Lokaler Aktionsresolver und 195 Ausgangswerte sind implementiert; Objektzuordnung und operativer Anschluss bleiben offen. Keine automatische Übernahme globaler Superadmin-/Sysadmin-Freigaben. Erst bestätigte Standards lokal implementieren, danach Benutzerrollen und persönliche Ausnahmen anschließen.

### Ergänzung 17.09.2026: Angebotsumfang Außendienst

[Datenumfang und Umsetzungsstand](mandantenfaehigkeit/angebots-datenumfang.md): drei mandantenbezogene Einstellungen für Außendienst; eigene Angebote sind selbst erstellt oder ausdrücklich zugeordnet. Disponent und Lesend sehen alle Wenzel-Angebote entsprechend ihren Aktionsrechten. Lokale Prüfoberfläche umgesetzt, bestehende operative Wege noch nicht angeschlossen.

Fortschritt 17.09.2026: Die bestehenden Angebots-Lesewege sind im explizit aktivierten lokalen Modus angeschlossen: Übersicht mit Suche, Zählern und Auswahlwerten sowie reine Grunddatenansicht. Übrige Aktions-/Datei-/Token-/Jobwege bleiben offen. Details und Grenzen im Dokument „Angebots-Datenumfang“ und Betriebshandbuch Kapitel 29. Keine produktive Aktivierung.

Fortschritt 21.09.2026: Zentrale lokale Oberflächenadministration unter Einstellungen → Mandanten & Rechte, zusätzlich beim Benutzer. 39 Angebotsaktionsrechte je Rolle und persönliche Ausnahmen wirksam administrierbar, getrennt von Entwürfen; versionierter Formularbezug und atomare Änderungshistorie. Datenstufen und Außendienstumfang zentral erreichbar. Weitere Fachbereiche, Rollenzuweisungen und Produktivumstellung bleiben offen. Einzelheiten im Angebots-Datenumfang und Betriebshandbuch 29.


### Umsetzungsstand 21.09.2026: lokale Mandantenpflege

Einstellungen → Mandantenpflege (`/admin/settings/tenants`) bietet Registry-Übersicht, Anlage deaktivierter Mandanten, Namensänderung und Änderungshistorie. Kürzel sind unveränderlich. Separate explizite Registry-Administratorenberechtigung; keine Ableitung aus mandantenbezogenen Angebotsrechten. Neue Struktur: `TenantRegistryController`, `TenantRegistry`, View `tenancy/registry.php`, deklarative GET-/POST-Routen; lokale Migration 009. Revision, CSRF, signierter Kontext und atomarer Audit abgesichert und mit MariaDB-/HTTP-Regression geprüft. Keine automatische operative Datenzuordnung, Mitgliedschaft oder Rolle bei Anlage. Aktivierung weiterer Mandanten, produktive Migration und Mitgliedschaftspflege bleiben offen. Details im Betriebshandbuch Kapitel 29.


### 21.09.2026 – Mandantendesign lokal umgesetzt

Gemeinsames Grunddesign und getrennte Profile mit 22 zulässigen Designwerten. Mandantenreiter, Vererbungskennzeichnung, eigene Werte, unabhängige Gruppenkopie mit ausdrücklich ausgewähltem Logo, Vorschau/Änderungsvergleich, Wiederherstellung und Konfliktschutz. Wenzel-Ausgangswerte aus dem synthetischen lokalen Bestand einmalig gesichert. Separate Design-Lese-/Schreibrechte, Prüfung von Quelle/Ziel, eigene Logo-Inhalte im Profil/Audit, keine globale Rollenabkürzung. Neue Controller-/Service-/View-Struktur und lokale Migration 010, keine Monolitherweiterung. Die neuen Profile wirken derzeit in den Muster-/PDF-Bildschirmvorschauen; operative Darstellung und tatsächliche PDF-Erzeugung bleiben anzubinden. Produktive Wenzel-Daten unverändert. Betriebsdetails und Tests: Kapitel 29.


### 21.09.2026 – Lokale Mailprofile und Nummernkreise je Mandant

Separate Einstellungsoberfläche mit Mandantenreitern, Vorschauvergleich und Audit; Wenzel als expliziter primärer Mandant. Mailkonfiguration kann eigenständig von Wenzel übernommen werden, ohne Kennwörter/OAuth-Verbindungen/Versandfreigaben. Eigene SMTP-Kennwörter mandantengebunden verschlüsselt; Rechte getrennt für Mail und Nummernkreise. Angebote/Kunden/Kooperationen besitzen eigene Präfixe, Formate und Zähler, eindeutige Reservierungen, Altbestandsprüfung und Sperren; Präfixänderung schreibt keine Bestandsnummern um. Lokale Migration 011; Controller und Services außerhalb des Monolithen. Neue explizite APIs für Mailversand und Nummernreservierung vorhanden; Altaufrufer ohne Mandantenbezug, OAuth je Mandant und produktiver Umschaltpunkt bleiben offen. Lokale externe Versandsperre bleibt bestehen. Datenbank-/HTTP-Regression und parallele Reservierung geprüft. Details: Betriebshandbuch Kapitel 29.

## Arbeitsmandant / Kopfzeilenumschalter – lokaler Stand 21.09.2026

Kopfzeile zeigt den aktiven Arbeitsmandanten links vom Benutzermenü; Auswahl nur bei mehreren aktiven, operativ freigegebenen Mitgliedschaften. Administration und Arbeitsmandant bleiben getrennt. Neue Zuordnung: `tenant_workspace_releases` ist mandantenbezogen, `tenant_workspace` in der Sitzung benutzer- und mandantenbezogen; Browser-Revision enthält keine Geschäftsdaten. Neue Routen `/admin/tenant-home` (GET) und `/admin/tenant-switch` (POST), Controller/Service/Renderer `TenantWorkspace*`, eigene Views/Assets, Layout und Angebotslesecontroller betroffen.

Auswirkungen: Signierter Wechsel mit CSRF, erneut geprüfter Mitgliedschaft/Freigabe und Revisionskonflikt; feste Startseite statt alter Objekte, Warnung vor Datenverlust und Bearbeitung in alten Tabs. Sitzungskontext ersetzt keine Objekt-/Aktionsrechte. Nur Wenzel operativ freigegeben; Mehrmandantenwechsel nur in isolierter Regression getestet. Browser-Tab-Sperre ersetzt keine serverseitigen Prüfungen der noch globalen Altwege. Vollständige Isolierung von Schreiben, Dateien/PDF, Suche/Export, öffentlichen Links, Microsoft und Jobs bleibt Voraussetzung für weitere operative Freigaben. Handbuch 29 enthält Installation, Rücknahme und Prüfnachweise.

Kompakte Kopfzeile: Benutzer zeigt die Initialen des ersten und letzten Namensteils; Mandanten verwenden WZ (Wenzel), GM (GlobalMind) und WC (WeCombi), weitere Mandanten die ersten drei Zeichen ihres Codes. Vollständige Namen bleiben im Tooltip, in der barrierefreien Beschriftung und in den geöffneten Menüs erhalten.

### 21.09.2026 – Mitgliedschafts- und Rollenzuordnung lokal

Neue Benutzerzuordnung unter `/admin/settings/tenant-memberships`, verlinkt aus Mandantenpflege und Benutzer. Aktive/gesperrte Mitgliedschaft und vorhandene Rollen je Mandant; nur explizite Registry-Administratoren, keine eigene Zuordnung bearbeitbar. Neue Service-/Controller-/View-Struktur und Migration 013: Mitgliedschaftsrevision sowie mandanten-/benutzerbezogenes Audit. Datenbank-, HTTP- und Designregression geprüft.

Auswirkung: Rollenänderungen greifen in angeschlossenen Mandantenentscheidungen; persönliche Ausnahmen bleiben erhalten und gelten nach Reaktivierung wieder. Mitgliedschaft aktiviert weder Konto, Mandant noch operative Freigabe. Fremde Rollen, veraltete Formulare und globale Rollenübernahme gesperrt. Einrichtung der Rollen weiterer Mandanten sowie vollständige Isolierung der übrigen Datenwege bleiben offen; keine produktive Bereitstellung. Details und Installation in Handbuch 29.

### 21.09.2026 – Erster Angebots-Schreibbaustein

Vorbereitende Status Entwurf/Angelegt/In Prüfung lokal mandantenbezogen änderbar. Neuer `TenantOfferStatus`-Service, Controller und View am vorhandenen Status-POST-Pfad; Migration 014 mit Angebotsrevision und mandantenbezogenem Statusaudit. Aktionsrecht, Objektumfang, aktiver Arbeitsmandant, signierter Versionsbezug und transaktionale Prüfungen; alte oder manipulierte Formulare gesperrt. Versand-/Freigabestände und ausgeblendete Angebote ausgeschlossen, keine PDF-/Mail-/Freigabenebenwirkungen. Statuskatalog bleibt im Wenzel-Pilot gemeinsam. Flag `TENANT_OFFER_STATUS_WRITES`; kein Legacy-Rückfall innerhalb des aktivierten Mandantenpiloten. Prüfungen und Betriebsgrenzen in Handbuch 29. Weitere Datenwege und operative Aktivierung weiterer Mandanten bleiben offen.

### 21.09.2026 – Angebotskommentare lokal schreiben

`action.offers.comment.create` im lokalen Angebotsdetail angeschlossen, zusätzlich Leserecht und eigener/freigegebener Objektumfang. Neue mandantenbezogene Tabellen `tenant_offer_comments` und `tenant_offer_comment_audit` (Migration 015). Signierter Formular-/Arbeitsmandantenbezug, Wiederholungsschutz und atomare Speicherung mit erneuter Rechteprüfung. Klartext wird maskiert angezeigt. Bestehende Lead-Kommentare bleiben über den gefilterten Reader lesbar; neue Kommentare erzeugen keine Leads, Kalenderaktivitäten oder Benachrichtigungen. Diese Folgewege bleiben ausdrücklich offen. Controller/Service/View außerhalb des Monolithen, Flag `TENANT_OFFER_COMMENTS`, bestehender Kommentar-POST ohne globalen Rückfall im Pilot. Datenbank-/HTTP-/Kommentarregression und Design geprüft; Betriebsdetails in Handbuch 29. Keine operative Aktivierung weiterer Mandanten.

### 21.09.2026 – Angebotspapierkorb lokal angeschlossen

Verschieben, Anzeigen/Suchen und Wiederherstellen prüfen nun separate Mandantenaktionen und Objektumfang. Controller/Service/Views am vorhandenen Papierkorbpfad; Migration 016 ergänzt Angebotsrevision und mandantenbezogenes Aktionsaudit. Signierter Angebots-/Aktions-/Arbeitsmandantenbezug, Versionskonflikte und atomare Speicherung. Keine physische Löschung; öffentliche Links, PDFs und übrige Folgewege bleiben gesondert abzusichern. Flag `TENANT_OFFER_TRASH`, lokale Installation und Prüfnachweise in Handbuch 29. Keine operative Aktivierung weiterer Mandanten.


## Ergänzung 21.09.2026: GlobalMind-Domain und öffentliche Angebote

- Eigene GlobalMind-Adresse: `https://weconnect.global-mind.at`, vom Betreiber auf denselben Server und dasselbe `public`-Verzeichnis gelegt. Feste Hostzuordnung und kanonische URL-Basis in `TenantDomain`; keine automatische Berechtigung oder Änderung des globalen `APP_URL`.
- Einrichtungssperre für GlobalMind im Bootstrap und vor der Apache-Dateiauslieferung. nginx-Direktauslieferung benötigt zusätzlich eine vHost-Sperre. Keine Livebereitstellung; operative GlobalMind-Freigabe weiterhin offen.
- Öffentliche Angebotslinks: Migration 017, explizite aktivierte Token-Hash-/Mandanten-/Angebotsbindung, Hostprüfung, aktueller Token, aktive Mandanten-/Arbeitsbereichsfreigabe, gleicher Kundenmandant und Papierkorbausschluss. Lokal nur Wenzel, keine automatische Freigabe alter Links.
- Lokale reine Zuordnungsvorschau unter `/angebot`; öffentliche PDF-/Foto-/Antwortwege und implizite Token-Erzeugung im Pilot gesperrt. Außerhalb des Piloten bleibt der alte Wenzel-Ablauf unverändert und weiter zu isolieren. Wiederherstellen kann einen weiterhin aktiven Kundenlink erneut lesbar machen.
- Betroffen: `TenantDomain`, gemeinsamer Bootstrap, `.htaccess`, `TenantPublicOfferAccess`, `TenantPublicOfferController`, Portal-/Asset-Controller, Token-/Aktionsservice und lokale Installationswerkzeuge. Regressionen mit synthetischen Daten bestanden; HTTP-Fixture wiederhergestellt.
- Betriebsdetails und noch offene Domain-/Session-/Microsoft-/Datei-/Cacheprüfungen: `_manual/32-mandantendomains.md`.


## Ergänzung 21.09.2026: Einstiegsdomain ist Mandanteneinstellung

Die zuvor feste Hostzuordnung wird durch `app_tenants.entry_domain` (Migration 018) ersetzt. Verwaltung unter Einstellungen → Mandanten & Rechte → Mandantenpflege, Feld **Einstiegsdomain**, Anzeige auch in Übersicht und Historie. Vorbelegt: Wenzel und GlobalMind; andere Mandanten ohne Wenzel-Fallback. Eindeutigkeit, Hostvalidierung, zentrale Verwaltungsberechtigung, signierter Formularbezug, Versionsschutz und atomare Auditierung geprüft. Der neue Domainresolver und die öffentliche Pilot-Linkprüfung lesen den gespeicherten Wert. Keine DNS-/Webserveränderung oder automatische Mandantenaktivierung; Anmeldung, Arbeitsmandantenwechsel und weitere URL-Erzeuger bleiben noch umzustellen. Die bisherige GlobalMind-Einrichtungssperre bleibt als Übergangsschutz bestehen. Installation/Betrieb: `_manual/32-mandantendomains.md`.


### Arbeitsmandant und Einstiegsdomain, 21.09.2026

Im lokalen Pilot liest `TenantWorkspace` die gespeicherte Domainzuordnung. Auswahl und Wechsel sind auf deren freigegebenen Mandanten beschränkt; unbekannte Hosts und fehlende Mitgliedschaften gewähren keinen Arbeitsbereich. Host-/Zuordnungswechsel invalidieren den Sitzungs- und Formularkontext. MariaDB-Regressionen mit Mehrfachmitgliedschaften und widerrufener/änderbarer Domain ergänzt; Loopback-Tests bleiben neutral. Anmeldung, Mail-/Joblinks und produktive Freigabe weiterhin offen. Betriebsdetails: `_manual/32-mandantendomains.md`.


### Interne Angebotslinks, 21.09.2026

Neue `TenantOfferUrl`-Klasse und Anbindung von `ApplicationUrlService::offer` im lokalen Pilot. Mandant/Domain aus dem Angebot, explizite Mandantenkennung, gleiche Kundenzuordnung, aktive Freigaben und Papierkorbausschluss. Ohne gültige Domain/Zuordnung kein globaler Fallback. Synthetische Links bleiben lokal. Vorlagen-Aufrufer profitieren von der zentralen Methode; direkt zusammengesetzte URLs, Anmeldung, weitere Module und produktive Aktivierung bleiben offen. Keine E-Mails verschickt. Prüfungen und Betrieb: `_manual/32-mandantendomains.md`.


### Domainbezogene Anmeldung im lokalen Pilot, 21.09.2026

`TenantLoginAccess` prüft gespeicherte Domain, aktives Konto, Mitgliedschaft und operative Freigabe vor der Sitzungsvergabe. Passwort-/2FA-/Geräteabschluss, Microsoft-Anmeldung und Browser-Testzugang verwenden dieselbe Regel; `Auth::check` prüft bestehende Sitzungen erneut. Entzug sperrt weitere Zugriffe und eine erneute Anmeldung. Lokale Loopback-Hosts bleiben neutral, benötigen aber eine freigegebene Mitgliedschaft. Policy-, lokale HTTP-Widerrufs-/Login- und bestehende Auth-Tests bestanden; Testmitgliedschaft wiederhergestellt. Produktive Authentifizierung/Microsoft-Konfiguration und vollständige fachliche Isolation bleiben offen. Details in `_manual/32-mandantendomains.md`.


### Unternehmensakt: verbindliche Zuordnung und erster Datenweg, 21.09.2026

Nutzervorgabe: **Leads, Angebote, Ausschreibungen, Dokumente und Umsätze sind mandantenbezogen.** Auch Zähler, Suche, Detailansichten, Dateien/Downloads und Exporte benötigen dieselbe Begrenzung; der Unternehmensstammsatz ist keine Freigabe für fremde Vorgänge.

Lokal umgesetzt: Angebotsliste über `TenantCustomerOffers` mit bestehendem `OfferReadFilter`, Kunden-/Mandantenbindung, eigener/gesamter Objektsicht und Papierkorbausschluss. Liste und Angebotszähler verwenden denselben Filter; bis 100 geladene Zeilen. Controller bindet an den Arbeitsmandanten, Detailverweise enthalten `tenant`. Pilot-Teilansicht stellt nur Suche und Detailzugriff bereit. Tests für Datenbankgrenzen, widerrufene Rechte, Zähler/Limit, Browsernavigation und Suchanzeige bestanden. Adressen/Routen bleiben zusammengefasst.

Offen: Leads, Ausschreibungen, Dokumente und Umsätze einschließlich des gemeinsamen Angebots-/Ausschreibungszählers, globaler Unternehmensaktionen und aller nachgelagerten Zugriffswege. Keine vollständige Isolation der Unternehmensansicht und keine produktive Freigabe. Betriebsdetails in `_manual/29-lokaler-testserver.md`.


### Ausschreibungsübersicht beim Unternehmen, 21.09.2026

Lokal ergänzt: `tenders.tenant_id` mit überprüfter Wenzel-Erstzuordnung (Migration 019), `TenantCustomerTenders` und separate Übersichtsteilansicht. Liste und Zähler verwenden explizites Mandanten-Leserecht `tenders`, persönliche Ausnahmen, Mitgliedschaft/Freigabe und passenden Kundenmandanten. Keine automatische Übernahme globaler Rollenrechte. Nur Titel, Status und Frist; keine Portalzugänge oder Altpfad-Links. Der gemeinsame Angebots-/Ausschreibungszähler ist nun ebenfalls gefiltert.

Weiterhin offen bleiben die anderen Ausschreibungszugriffe (Details, Schreiben, Dateien, Versand, Portale/Exporte) sowie Leads, Unternehmensdokumente und Umsätze. Die Übersicht ist keine vollständige Mandantenfreigabe des Ausschreibungsmoduls. Tests und Betrieb siehe `_manual/29-lokaler-testserver.md`; keine Produktivbereitstellung.


### Lead-Vorschau beim Unternehmen, 21.09.2026

Migration 020 und `TenantCustomerLeads`: zugeordneter Mandant/Kunde, explizites Leserecht **leads**, persönliche Ausnahmen und Löschstatus begrenzen Liste und Zähler. Angebotsbezüge beachten zusätzlich Angebotsleserecht/Objektumfang/Papierkorb; Ausschreibungsbezüge Leserecht **tenders**. Fremde Kontakt-/Adressbezüge werden ausgeschlossen. Vorschau zeigt nur Datum, Betreff und Status; Suche nur im geladenen Bestand, maximal 100 Zeilen. Keine automatische Bereichs-/Rollenfreigabe oder Übernahme globaler Rechte.

Gemeinsamer `TenantScopeReadFilter` für Leads und Ausschreibungen. Datenbank-, Browser-, Such-/Escaping- und bestehende Strukturprüfungen bestanden. Offen bleiben vollständige Lead-Datenwege und Integrationen, Unternehmensdokumente und Umsätze sowie weitere Ausschreibungszugriffe. Keine Produktivbereitstellung; Details in Handbuch 29.


### Dokumentvorschau beim Unternehmen, 21.09.2026

Migration 021: Dokumente/Adresskarten mit Mandantenzuordnung über verifizierten Wenzel-Kunden. `TenantCustomerDocuments` prüft explizites Leserecht **documents**, persönliche Ausnahmen, aktive Mitgliedschaft/Freigabe, Kunden-/Kontaktbezüge und Angebotsobjektrecht. Liste/Zähler umfassen nur zulässige Metadaten; widerrufene Dokumente bleiben ausgeblendet. Keine automatische Rechtevergabe. Titel/Art/Datum, keine Dateipfade, Tokens, Inhalte, Koordinaten oder Downloadprotokolle; keine Altpfad-Aktionen in der Vorschau.

Offen bleiben sämtliche direkten Datei-/Download-/öffentlichen Dokumentzugriffe, Schreib-/Freigabeabläufe, Angebotskarten-Verknüpfungen und Exporte sowie Unternehmensumsätze. Keine physische Dateitrennung oder vollständige Dokumentmodulfreigabe. Datenbank-, Struktur- und Designprüfungen bestanden; Betriebsdetails in Handbuch 29. Keine Produktivbereitstellung.


### Umsatzvorschau beim Unternehmen, 21.09.2026

Migration 022 ergänzt `revenue_facts.tenant_id` mit verifizierter Wenzel-Erstzuordnung. **Korrektur 19.11.2026 (Ist-Prüfung):** Diese „Migration 022“ existiert nur als lokales Pilotskript `tools/local-test/tenant-revenue-ownership.sql`, nicht unter `_database/migrations/`; produktiv hat `revenue_facts` keine Mandantenspalte. Umsatzdaten werden mit Migration 523 geleert; die Mandantenfähigkeit des Umsatzmoduls ist mit Migration 524 bereitgestellt (Entscheidungen 19.11.2026: Mandant aus der Quelle über den Translogica-Umsatzteil, Modul und Kundenseite gefiltert, Schlüsselpflege global, Fachbereich „Umsätze“ in den Mandantenfreigaben, Notschalter TENANT_REVENUE_READS; Details `_manual/umsatz-mandantenfaehig.md`; Shipping.net liefert derzeit nur Wenzel-Umsätze, Mandant beim künftigen Import als Einstellung je Quelle/Profil; offen: Eindeutigkeitsschlüssel mit Mandant beim TL-Import). `TenantCustomerRevenue` bindet Jahresauswahl, Zähler und Summen an aktiven Mandanten/Kunden, explizites Leserecht **revenue**, persönliche Ausnahmen und aktive Freigaben. Fremde Adressen oder widersprüchliche externe Kunden-/Quellenzuordnungen werden ausgeschlossen. Zusätzlich bleibt `revenue.view` erforderlich. Keine automatische Rechtevergabe.

Separate Teilansicht `customers/tenant-revenue.php`, angebunden über `CustomerShowService` und `customers/show.php`: Umsatz, Kosten und Deckungsbeitrag getrennt je Währung und Quelle, explizite Mandantenkennung in Zeitraumlinks. Keine Konzernaggregation, globalen Jahrespräferenzen, Rohdaten oder Buchungs-/Exportlinks im lokalen Pilot. Datenbank-, View-, Struktur-, Design- und Browserregressionen bestanden; Betrieb siehe Handbuch 29.

Die fünf Unternehmensvorschauen (Leads, Angebote, Ausschreibungen, Dokumente, Umsätze) sind lokal gefiltert. Das ersetzt die früheren offenen Hinweise zur jeweiligen Vorschau, nicht zu den vollständigen Modulen. Umsatzimporte/Schreiben, eigenständige Berichte, Konzernaggregation, Buchungsdetails und Exporte bleiben offen; alte Importwege erzeugen unzugeordnete und deshalb unsichtbare Buchungen. Auch die zuvor dokumentierten nachgelagerten Datenwege anderer Module bleiben offen. Keine Produktivbereitstellung oder operative GlobalMind-Freigabe.


### Priorität Kunden, Angebote und Leads / direkter Leadaufruf, 21.09.2026

Umsatzimporte zugunsten von Kunden, Angeboten und Leads zurückgestellt. Kundenstammdaten bleiben gemäß D02 ein gemischter Bereich (gemeinsame Stammdaten plus mandantenbezogene Beziehung); keine pauschale neue Einstufung als ausschließlich mandanteneigener Stammsatz.

Lokal abgesichert: `/admin/leads/show` über `TenantLeadController`, `TenantLeadReader` und gemeinsamen `LeadReadFilter`. Unternehmensvorschau und Detail prüfen identische Mandanten-, Kunden-, Bereichs- und verknüpfte Angebots-/Ausschreibungsrechte. Fremde IDs und widersprüchliche Kontakt-/Adressbezüge bleiben unsichtbar; POST auf diesem Detailpfad ist im Pilot gesperrt. Mandantengebundene Verweise Kunde → Lead → Angebot. Detail enthält nur Betreff, Art, Status, Datum und escaped Beschreibung; keine Dateien, Mailhistorie oder Kalenderanbindung.

Keine automatische Rechtevergabe, Migration oder Produktivbereitstellung. Weitere Leadendpunkte einschließlich Liste/Kalender und Schreiben sind noch nicht isoliert. Kundenfelder/Geschäftsbeziehungen und vollständige Angebotsschreibwege bleiben offen. Prüfungen und Einschränkungen siehe Handbuch 29.


### Einfache Leads anlegen/bearbeiten, 21.09.2026

Lokal implementiert: `TenantLeadFormController`, `TenantLeadWriter`, `tenancy/lead-form.php` und `tenant-lead-form.js`. Die bisherigen Anlage-/Bearbeitungspfade delegieren im Pilot an den neuen Ablauf; der neue deklarative Kundensuchpfad nutzt gemeinsamen Company-Picker, Mandantenfilter und explizites Lead-Schreibrecht. Typ Anfrage, Status Offen, Quelle `tenant_manual`, Ersteller als Zuständiger; Betreff und Beschreibung bearbeitbar. Verknüpftes Angebot muss zum Kunden/Mandanten gehören und lesbar sein. Altleads und angebundene Kalender-/Mail-/Importabläufe bleiben gesperrt in dieser Textbearbeitung.

Migration 023 ergänzt `tenant_lead_write_audit`: serialisierbare Transaktion, erneute Rechteprüfung, signierter Formular-/Arbeitsbereichsbezug, Versionskontrolle, Wiederholungsschutz und atomare Historie. Keine automatische Rollen-/Bereichsfreigabe; Angebotsstandards werden nicht übernommen. Lead-Rollenstandards sind ausdrücklich separat festzulegen. Datenbank-, echte HTTP-/Browser-, Design- und Strukturprüfungen bestanden; temporäre synthetische Rechte/Testdaten entfernt. Details und offene nachgelagerte Wege siehe Handbuch 29. Keine Produktivbereitstellung oder GlobalMind-Freigabe.


### Leadliste und konfigurierbare Rollenstandards, 21.09.2026

Zentrale Liste `/admin/leads` lokal über `TenantLeadController::index`, `TenantLeadReader::page` und `tenancy/leads.php`: Suche nach Betreff/Kunde/Nummer, Statusfilter, Zähler und 50er-Cursorseiten verwenden dieselbe Mandanten-/Objektprüfung wie Vorschau und Detail. Keine Beschreibung, Mailtexte oder Dateien in der Listenprojektion. Filter- und Detaillinks enthalten den Mandanten.

Benutzerfestlegung umgesetzt als **änderbare Rollenstandards im bestehenden Rechtssystem**, nicht als fest codierte Rollenprivilegien: Administrator, Innendienst, Disponent und Außendienst erhalten lokal in Wenzel **leads / Schreiben**. Persönliche Ausnahmen bleiben vorrangig; keine neuen Rollenzuordnungen, keine Freigabe weiterer Mandanten. Bestehende Administration `/admin/tenant-permissions?tenant=1&scope=leads`; Schutz gegen Selbständerung bleibt erhalten. Der lokale Initialisierer ergänzt nur fehlende genehmigte Werte und überschreibt keine spätere abweichende Konfiguration.

Anlage und Textbearbeitung verwenden derzeit dieselbe Bereichsstufe; separate Aktionsschalter dafür bleiben offen. Keine neue Freigabe für Löschen, Versand, Kalender oder Dateien. Die frühere offene Frage nach den vier Lead-Schreibrollen ist damit entschieden. Datenbank-/Darstellungs-/Browserprüfungen und Betrieb siehe Handbuch 29. Nicht produktiv bereitgestellt.


## Fortschreibung 21.09.2026: Kundenstamm und Mandantenbeziehung

Im lokalen Pilot umgesetzt: gemeinsame Kundenidentität in `customers`; Status, Kundentyp, Konditionen/Skontostaffeln, Betreuung/Zuständigkeit, interne/CAS-/Finanzangaben in `customer_tenant_relations` und `customer_tenant_discount_tiers`. Interne Ansprechpartner werden über `tenant_internal_contacts` freigegeben. Kundenpotential auf ausdrückliche Benutzerentscheidung nur als nullable Betrag/Währung/Zeitraum vorbereitet, ohne Eingabefeld oder Ableitung aus Leads/Angeboten.

Migration 024 übernimmt ausschließlich eindeutig Wenzel zugeordnete Bestände nach Wenzel. Ungeklärte Bestände bleiben ungeklärt; keine automatische Freigabe durch WeCombi-Firmenauswahl. Bestehende private Kundenfelder bleiben Legacy-Snapshot. Ohne eigene Beziehung keine privaten Standardwerte oder fremden Notizen. Kindtabellen für Angebote, Leads, Dokumente, Ausschreibungen und Umsätze verwenden den Beziehungsschlüssel; derselbe Kunde ist für getrennte Vorgänge mehrerer Mandanten verwendbar.

Betroffene Codebereiche: `TenantCustomerRelation`, `TenantCustomerSearch`, `CustomerController`, `CustomerFormService`, `CustomerShowService`, `CustomerListService`, `CustomerLookupService`, `CustomerLiveSearchService`, `CustomerHierarchyService`, `CustomerPaymentTermsService`, `LeadLookupController`, Kunden-Views sowie mandantenbezogene Leser/Objektfilter. Der bestehende Kunden-XLSX-Export erhält bereits gefilterte/projizierte Zeilen. Anlage/Bearbeitung sichern Mandant und Versionsstand mit signiertem Formular; gemeinsame/private Änderungen und Audit werden atomar geschrieben. Bestehende Kundenrechte bleiben erforderlich, keine festen Rollensonderrechte ergänzt.

Auswirkungen/Prüfung: voneinander unabhängiger Status, Betreuung und Konditionen pro Mandant; keine privaten Rückfallwerte aus `customers`; kein stilles Überschreiben nach Mandantenwechsel oder Paralleländerung. MariaDB-Integration mit zwei Mandanten, Kind-FKs, Suche/Export, Rollback und Rechteentzug sowie echter lokaler Browserablauf für Anlage/Bearbeitung und Formularschutz bestanden. Bestehende Objektisolationstests bestanden.

Weiter offen: sonstige Legacy-Verbraucher, Import-/Integrationswege, vollständige Angebotsschreibwege, eigenständige Kundenportal-/Preislistenpfade, granularere Kundenaktionsrechte und Verwaltung weiterer interner Kontaktfreigaben. Vor Produktion vollständigen Verbraucher- und Datenabgleich sowie Migration/Restore planen. Altcode liest den alten Snapshot: Abschalten des Piloten ist deshalb kein vollständiger Rollback. Nur lokale synthetische Installation, keine Produktion und keine zusätzliche operative Mandantenfreigabe. Betriebsdetails und Testaufrufe: `_manual/29-lokaler-testserver.md`, Abschnitt „Gemeinsame Kundenstammdaten und Mandantenbeziehungen“.


## Angebotsabläufe: erster angeschlossener Schreibbereich, 21.09.2026

**Gesamtauftrag weiterhin in Arbeit:** Anlage/Bearbeitung, Kalkulation, Kopieren/Versionieren, Freigaben, PDFs, Versand und Exporte mandantenbezogen absichern.

Benutzerentscheidung: Bestehende Kalkulationsgrundlagen, Tarife, Bausteine und Angebotsvorlagen gehören ausschließlich Wenzel. Andere Mandanten benötigen eine ausdrückliche Freigabe oder Kopie. Die WeCombi-Firmenauswahl definiert weiterhin keinen Mandanten.

Lokale Migration 025 (`tenant-offer-resources.sql`) ergänzt `tenant_offer_resources` (Eigentümer), `tenant_offer_resource_grants` (ausdrückliche Empfängerfreigabe) und `tenant_offer_workflow_audit`. Erfasste Ressourcenarten: anbietende Firmenkonfiguration, Angebotsvorlage, Baustein, Bausteinvorlagensatz, Textvorlage, Frachttarif und Zonenmodell. Bestehende Datensätze werden Wenzel zugeordnet; kein anderer Mandant wird aktiviert. Weitere Kataloge/abhängige Kalkulationsgrundlagen und eine Freigabe-/Kopieroberfläche sind noch anzuschließen. Neuanlage in alten Katalogverwaltungen wird nicht automatisch freigegeben.

Angeschlossen: `/admin/offers/create` und `/admin/offers/edit` über einen eigenen Controller/Writer, Firmen-/Kontakt-/Adresssuche und Kundennotiz über `TenantOfferLookupController`, Angebote-nach-Typ-Auswertung und deren Kunden-/Angebots-XLSX-Exporte. Bestehende globale Rechte gelten zusätzlich zu konfigurierbaren Mandanten-/Aktionsrechten und Außendienst-Sichtumfang. Buttons Anlage/Bearbeiten werden nur bei passender Berechtigung angeboten; Schreiben prüft erneut. Eigentlicher Ersteller wird unveränderlich in `tenant_offer_creators` erfasst; Objektzuordnungen folgen nur expliziten Benutzer-Kontaktverbindungen, nicht E-Mail-/Namensähnlichkeit.

Anlage/Bearbeitung übernehmen Nummern ausschließlich aus `TenantNumberService` und Kundenkonditionen/Betreuung aus der eigenen Beziehung. Gesperrte/archivierte Kundenbeziehungen, fremde interne Kontakte, fremde Kundenkontakte und nicht freigegebene Vorlagen werden abgewiesen. Bestehende Firmen-Leistungsbereichsregeln bleiben erhalten. Status, Versand/Freigabe und Ersteller sind eigenständige Vorgänge; Bearbeiten kann diese nicht durch zusätzliche POST-Felder umgehen. Die Firmenwahl ändert keine Mandantenzuordnung oder bestehende Angebotsnummer. Neue Angebote starten als Entwurf.

Speicherung: SERIALIZABLE-Transaktion, erneute Rechteprüfung, Zeilensperre, Versionsvergleich, eindeutiger Formularschlüssel, Hauptdaten, Kontakte, Ersteller-/Außendienstobjektbezug und Audit in einem Commit. Signierter Kontext bindet Akteur, Mandant, Angebot und Arbeitsbereichsrevision. Wiederholte/veraltete Formulare liefern 409, falsche Signatur/fremder Mandant 403. Ein Auditfehler rollt die gesamte Anlage zurück. Runtime-Schemaänderungen und globale Nachbefüllungen der Firmen-/Kontaktverwaltung werden im Mandantenpilot nicht beim Aufruf ausgeführt. Das Schema muss vorab installiert sein.

`TenantOfferRouteBoundary` sperrt alle noch nicht angeschlossenen `/admin/offers/...`-Pfade im lokalen Pilot auch bei direktem Aufruf. Außerhalb `APP_ENV=local` + `TENANT_OFFER_READS=1` bleibt die bisherige Delegation erhalten. Bestehende scoped Status-/Kommentar-/Papierkorbpfade bleiben zugänglich. Dies ist keine Freigabe der alten Kalkulations-, Freigabe-, PDF-, Versand-, Kooperations-, Datei- oder Preisabfrageabläufe. Diese müssen jeweils vollständig umgestellt werden, bevor sie in die Positivliste aufgenommen werden. Weitere Modul-/Job-/Integrationspfade werden durch diese HTTP-Grenze nicht automatisch abgesichert.

Prüfungen: `tests/tenant_offer_workflow_mariadb_test.php`, `tests/tenant_offer_write_browser_test.js` (Playwright über lokale Laufzeit; eigene Fixture wird bereinigt), bestehende Formular-/Kontakt-/Typauswertungs-/XLSX-Regressionen und `router_declarative_permissions_test.php`. Browsertest erzwingt einen Auditfehler ausschließlich für seinen eigenen synthetischen Angebotstitel und prüft den Rollback. Lokale Webkopie aktualisiert; Migration 025 nur synthetisch installiert.

Offene Arbeit in diesem Auftrag: vollständige Baustein-/Kalkulationsquellen und deren Kindbezüge, vollständiges Kopieren/Versionieren inklusive Matrizen und Gruppenverweisen, Freigabezuordnung/Entscheidungen, unveränderliche mandantenbezogene PDF-Artefakte und Archive, mandanteneigene Versandkonfiguration samt Wiederholungs-/Fehlerbehandlung, öffentliche Links und Hintergrundjobs. PDF-Lesen darf keine automatische Bausteinergänzung auslösen. Keine Produktivbereitstellung oder operative GlobalMind-Freigabe.


### Ergänzung: Kopieren/Versionieren angeschlossen

Die bestehenden URLs `/admin/offers/duplicate` und `/admin/offers/create-version` verwenden lokal `TenantOfferCloneController`. GET zeigt ein signiertes Bestätigungsformular und legt nichts an; POST benötigt CSRF, richtigen Arbeitsmandanten, Quellobjekt-/Aktionsrecht und zusätzlich Anlagerecht. Die Kopie verbleibt im Quellmandanten. Kopieren erhält eine neue Nummer aus dessen Nummernkreis; Versionieren sperrt die eigene Versionsfamilie und setzt die nächste Versionsnummer. Fremde Familienbezüge, nicht freigegebene Vorlagen und fremde Kunden-/interne Kontakte werden abgewiesen.

`TenantOfferClone` und `TenantOfferCloneChildren` kopieren in einer Transaktion mit Workflowaudit: sichere Angebotskopfdaten, Kundenkontakte, interne Kontaktzuordnungen, Bausteine einschließlich Struktur-/Gruppenbezügen, Abschnitte/Positionen, gespeicherte Frachtzeilen, Matrizen/Zeilen/Zellen, Preisänderungen und Angebotsorte. Angebotslokale IDs werden auf neue IDs umgeschrieben; keine Matrixzelle verweist auf die ursprüngliche Angebotszeile. Freigaben, Versandstände, öffentliche Tokens und Dokumentarchive werden nicht als gültiger Zustand übernommen. Neuanlage beginnt als Entwurf. Wiederholte Bestätigungen werden abgewiesen. Für einen vollständig vorhandenen Datenbestand sind alle Kalkulationsvarianten weiterhin separat abzunehmen; die operative Kalkulationsbearbeitung bleibt noch gesperrt.

Der echte lokale Browsertest umfasst jetzt zusätzlich Duplizieren und Versionieren mit Abschnitt/Position und einer vollständigen Frachtmatrix. Er prüft die neuen Beziehungen über Joins, gleiche gespeicherte Preise, identischen Mandanten, Entwurfsstatus und Wiederholungsschutz. Legacy-Kopierregression bestanden. Direkte Serviceaufrufe für Anlage/Kopie benötigen im Pilot expliziten Mandantenkontext; der alte PDF-Anhang-/Mailversandservice wird dort auch außerhalb der Angebots-HTTP-Pfade abgewiesen.

**Noch offen im Gesamtauftrag:** vollständige Kalkulationsbearbeitung und sämtliche Abhängigkeiten, Freigaben, PDF-Erzeugung/-Archive, Versand einschließlich Jobs/öffentlicher Links sowie weitere nicht angeschlossene Exporte. Typauswertungen und deren zwei XLSX-Exporte sind angeschlossen. Alte Listenfilter können weiterhin eigenständige zusätzliche Module betreffen; keine pauschale Produktivfreigabe.


## 22.09.2026 – Mandantenbezogene Freigabeentscheidungen als Dienst vorbereitet

`TenantOfferApproval` speichert Anforderungen und Entscheidungen mit explizitem Benutzer-/Mandanten-/Angebotsbezug. Konfigurierbare Einzelaktionen und Objektumfang gelten auch für zugeordnete Entscheider; keine Rollenfestverdrahtung und kein Administrator-Override. Auswählbar sind nur aktive interne Mandantenkontakte mit expliziter Verknüpfung zu einem aktiven Mitglied, das mindestens eine Entscheidungsaktion am Angebot ausführen darf. Bei jeder Entscheidung werden das tatsächlich ausgeführte Aktionsrecht, Mitgliedschaft, Kontaktfreigabe und offene Zuordnung erneut geprüft. Namen-/E-Mail-Übereinstimmungen begründen keine Zuständigkeit.

Modi `all` und `any`, Teilentscheidungen, Ablehnung und Abschluss verbleibender Zuständigkeiten sind umgesetzt. Versandte/abgeschlossene Angebote lassen keine neue Anforderung zu. Fingerprint über Angebotszeile und Freigabezeilen, einmaliger Auftragsschlüssel, SERIALIZABLE-Transaktion und vollständige Vorher-/Nachher-Protokollierung sichern Konflikte und Rollback ab. Frühere Runden bleiben im Workflowprotokoll erhalten. Keine Schemaänderung; verwendet Migration 025 und das vorhandene Freigabeschema, ohne Laufzeit-DDL.

**Noch keine Freigabeoberfläche angeschlossen:** Der Dienst erzeugt weder PDF-Archiv noch Benachrichtigungen und wird noch nicht über HTTP angeboten. Die bestehenden Freigaberouten bleiben im Pilot gesperrt. Zusätzlich weist `OfferApprovalActionService` indirekte Altaufrufe im Pilot vor Schema-/Versandänderungen ab. Vor Öffnung der Oberfläche müssen mandantenbezogene, unveränderliche PDF-Artefakte, dauerhafte Benachrichtigungsaufträge sowie signierte HTTP-Formulare und die zulässige Kontakt-Livesuche angeschlossen werden. Auch Kalkulationsbearbeitung, weitere PDF-/Versand-/Integrationswege bleiben im Gesamtauftrag offen. Kein Deployment und keine Aktivierung weiterer Mandanten.

Prüfungen bestanden: `tenant_offer_workflow_mariadb_test.php` einschließlich `support/tenant_offer_approval_cases.php` (isolierte synthetische Wegwerfdatenbank; all/any, Fremdmandanten, fehlende Benutzerzuordnung, Rechte-/Mitgliedschafts-/Kontaktentzug, fehlende Zuständigkeit, Konflikte/Wiederholung und erzwungener Auditfehler mit vollständigem Rollback); `offer_approval_workflow_service_test.php` einschließlich indirekter Altaufrufsperre; deklarative Routenprüfung (685 Routen) und PHP-Syntax. Die fehlende Kennzeichnungsdatei des laufenden lokalen Testservers wurde erst nach Prüfung von Benutzerbesitz, exaktem temporärem Datenpfad, Socket-only-Betrieb und deaktivierten Events wiederhergestellt. Die Webkopie wurde in diesem Schritt nicht aktualisiert.


## 22.09.2026 – Angebots-PDF-Archiv mandantenbezogen lesend angeschlossen

`TenantOfferArchive` prüft aktiven Benutzer, Mandantenmitgliedschaft, Arbeitsfreigabe, Angebotsumfang und die getrennten konfigurierbaren Aktionen `archives.view` beziehungsweise `archives.download`. Archivzeilen werden ausschließlich über das geprüfte Angebot gelesen; ausgeblendete Angebote sowie fremde Dokument-/Angebotskombinationen werden abgewiesen. Keine pauschale Zuordnung anhand der Firmenauswahl. Die Liste zeigt nur als unveränderlich gekennzeichnete PDF-Archive und gibt keine Dateipfade aus.

Download verlangt eine vorhandene SHA-256-Prüfsumme, übereinstimmende Dateigröße (maximal 64 MiB) und PDF-Kennung. Der zugelassene bestehende Pfad lautet `storage/offer_pdf_archive/YYYY/MM/<offer_id>/<datei>.pdf`; fremde Angebotsverzeichnisse, Traversal und symbolische Links werden abgewiesen. Fehlende/abweichende Metadaten erfordern eine gesonderte Bestandsprüfung, sie werden nicht automatisch repariert. Nach erfolgreicher Prüfung wird der Download gemeinsam mit der aktuellen Zugriffsprüfung transaktional protokolliert. Bei Auditfehlern werden keine Bytes ausgegeben. Sichere Downloadnamen, `no-store` und `nosniff` im Controller.

`TenantOfferArchiveController` bedient die bestehenden deklarativen Pfade `/admin/offers/pdf-archives` und `/admin/offers/pdf-archive-download`; der Download enthält explizit `offer_id`, Dokument-`id` und `tenant`. Der Pilot erlaubt diese beiden Pfade jetzt. Einstieg „PDF-Archiv“ in der Angebotsansicht nur mit Archivleserecht; Download-Schaltfläche nur mit Downloadrecht. Eigene View mit vorhandenen UI-Komponenten und responsiver Tabelle. Außerhalb des Piloten bleiben die bisherigen Controllerabläufe erhalten. Indirekte alte Archiv-Lese-/Schreib-/Downloadaufrufe werden im Pilot vor Dateizugriffen gesperrt, auch bei übergebenen PDF-Bytes.

**Abgrenzung:** Dies schließt vorhandene Archive lesend an. Neue PDF-Erzeugung, neue Archivstände, Freigabeoberfläche und Versand sind weiterhin offen. Vorhandene PDFs behalten ihr historisches Erscheinungsbild; sie werden nicht mit aktuellem Mandantendesign neu erzeugt. Globale Renderer-/Design-/Katalogzugriffe und schreibende PDF-Vorbereitung müssen für neue PDFs noch ersetzt werden. Keine Migration, keine Produktivbereitstellung. Die temporäre Webkopie hat derzeit keine `ready.json`; sie wurde in diesem Schritt nicht neu aufgebaut oder aktualisiert. Der neue Einstieg ist deshalb noch nicht in einer laufenden lokalen Weboberfläche verifiziert.

Geprüft: synthetischer MariaDB-Workflowtest mit `support/tenant_offer_archive_cases.php` (Fremdmandant/-angebot, verstecktes Angebot, fehlende Unveränderlichkeit, getrennte Rechte, Pfad-/Symlink-/Prüfsummenfehler, Audit-Rollback), neue Archiv-View-Regression (Maskierung, Links, Downloadrecht, Leerzustand), bestehende Detailansicht, Legacy-Archivregression einschließlich Pilotsperren, deklarative Routen (685), strenger Design-System-Audit und PHP-Syntax. Synthetische Dateien und Wegwerfdatenbank werden bereinigt.


## 22.09.2026 – Lokalen Testbestand wiederaufgebaut und PDF-Designbezug vorbereitet

Die vorhandene temporäre Webdatenbank war unvollständig (nur noch 46 sichtbare Tabellen; `ready.json` und `ACCESS.txt` fehlten). Ihre Konfiguration wurde unter `/private/tmp/weconnect-web-<UID>/recovery-20260922-080342/` gesichert. Eine neue synthetische Webdatenbank wurde mit `prepare-web-database.php` angelegt, anschließend wurden die 25 Mandantenmigrationen und die vorhandenen Wenzel-Testkonfigurationen für Rollen, Arbeitsbereich, Design, Mail/Nummernkreise, Status, Kommentare, Papierkorb und Leads eingerichtet. Keine alten Produktivdaten importiert; die alte Testdatenbank wurde nicht gelöscht. Wenzel bleibt der einzige operative Testmandant. Zugangsdaten der neuen Testinstanz stehen ausschließlich in der privaten `ACCESS.txt`; bestehende lokale Anmeldungen können eine Neuanmeldung benötigen.

Reproduzierbarkeitskorrektur in `prepare-tenant-offer-pilot.php`: Bei Neuinstallation läuft Migration 024 vor der Zuordnung der synthetischen Kunden. Deshalb werden fehlende Kunden-Mandantenbeziehungen nun innerhalb derselben Seed-Transaktion vor der Angebotszuordnung angelegt. Bestehende Beziehungen werden nicht überschrieben; Fremdschlüssel bleiben aktiviert. Die Einrichtung wurde auf der frischen Testdatenbank erfolgreich ausgeführt. Produktivmigrationen und deren Prüfsummen wurden nicht verändert.

Die zuletzt entwickelte Archivoberfläche ist jetzt in der lokalen Webkopie vorhanden und über „PDF-Archiv“ beim synthetischen Beispielangebot erreichbar. Neuer `tenant_offer_archive_browser_test.js`: echte lokale Anmeldung, Detail-Einstieg, Leerzustand bei 1440/390 px, kein horizontaler Überlauf, fremder/fehlender Kontext, nicht vorhandenes Dokument und weiterhin gesperrte neue PDF-Erzeugung. Erfolgreich mit installiertem Chrome (`PLAYWRIGHT_CHANNEL=chrome NODE_PATH=/private/tmp/weconnect-ui-tests/node_modules node tests/tenant_offer_archive_browser_test.js`). Mobile Darstellung zusätzlich visuell geprüft. Kein Archivbeispiel mit Kundendaten angelegt.

`TenantOfferPdfDesign` stellt einen ausdrücklich mandantenbezogenen Designstand für eine berechtigte PDF-Aktion am Angebot bereit. Gemeinsames Grunddesign und eigenes Profil werden in einer Abfrage mit Revisionen gelesen, gemäß bestehendem Designkatalog validiert und zusammen mit Mandantenkennung und SHA-256-Fingerabdruck zurückgegeben. Absichtlich leere Werte bleiben leer. Kein Zugriff auf globale `offer_settings`/`design_settings`, keine implizite Übernahme vom Wenzel-Profil und keine Design-Administrationsrechte für reine PDF-Nutzung erforderlich. Fehlendes Grund-/Mandantenprofil und nicht zulässige externe Logos werden abgewiesen.

**Noch nicht abgeschlossen:** Der Designstand ist als Dienst vorbereitet, noch nicht an den vollständigen Angebotsrenderer angeschlossen. Neue Angebots-PDFs, deren Archivierung, Freigabeoberfläche und Versand bleiben gesperrt. Die Prüfung der reinen PDF-Datenaufbereitung und aller Baustein-/Tarif-/Dateireferenzen steht weiter aus. MariaDB-Regressionssuite einschließlich neuer `support/tenant_offer_pdf_design_cases.php` besteht (zwei Mandanten, getrennte Rechte, explizite Vererbung, Leerwerte, Revisionen, fehlende Profile, externe Logos). Routenprüfung und PHP-Syntax bestehen. Keine Produktivbereitstellung.


## 22.09.2026 – Kalkulationsänderungen in Angebots-Standprüfung einbezogen

`TenantOfferContentSnapshot` liest Angebotszeile, Kontaktzuordnungen, Freigabezeilen, Abschnitte/Positionen, Bausteine, Frachtzeilen, Matrizen samt Zeilen/Zellen, Preisanpassungen und Angebotsorte in stabiler Reihenfolge. Eigenständige Aufrufe verwenden eine wiederholbar lesbare Read-only-Transaktion; innerhalb eines Schreibworkflows bleibt dessen Transaktion unangetastet. Der Dienst ist ein interner Leser für bereits autorisierte Abläufe, kein neuer öffentlicher Datenendpunkt. Fehlende optionale Tabellen werden im Stand explizit als fehlend erfasst. Er ruft weder PDF-Renderer noch automatische Bausteinergänzungen auf und verändert keine Angebotsdaten.

`TenantOfferWriter::version` und `TenantOfferApproval` verwenden diesen Inhaltsstand. Damit führen auch reine Baustein-/Matrixzellenänderungen zu einem Konflikt bei veralteten Bearbeitungs-, Kopier-/Versionierungsbestätigungen oder Freigabeentscheidungen. Bisher konnten solche Änderungen ohne Änderung der Angebotsgrundzeile unbemerkt bleiben. Der Fingerabdruck umfasst gespeicherte Angebotsinhalte, noch keine vollständige Ausgabeauflösung aller externen Katalog-, Datei- und Designabhängigkeiten.

Beim Kopieren prüft `TenantOfferCloneChildren` nun auch die alten JSON-Felder `freight_matrix_id` und `matrix_id`, die im bestehenden PDF-Ablauf Tarifkatalog-IDs bezeichnen, gegen Mandanteneigentum/ausdrückliche Freigabe. Beschädigtes oder nicht objekt-/arrayförmiges Baustein-JSON wird abgewiesen und nicht unverändert weitergetragen. Die gesamte Kopie bleibt transaktional.

Prüfungen bestanden: MariaDB-Workflowregression mit neuer `support/tenant_offer_snapshot_cases.php` (Baustein-/Zelländerungen ohne Grunddatenänderung, Ausschluss fremder Matrizen, keine Schreibwirkung, Transaktionsbesitz, veraltete Freigabe, nicht freigegebene Tarif-Aliasreferenzen, beschädigtes JSON); echter lokaler Browser für Anlage/Bearbeitung/Kopie/Version/Export einschließlich Änderung einer Matrixzelle zwischen Bestätigung und POST (409); Legacy-Kopie und Freigabe, deklarative Routen und Syntax. Die Browserfixture legt jetzt eine eigene ausdrücklich Wenzel zugeordnete Firmenkonfiguration an und entfernt sie wieder, statt einen früheren Testbestand vorauszusetzen. Optional `PLAYWRIGHT_CHANNEL=chrome` für vorhandenes Chrome. Lokale Webkopie aktualisiert.

**Offen:** Dies ist ein Schritt zur reinen PDF-Datenaufbereitung und zugleich eine Korrektur bestehender Schreib-/Freigabeprüfungen. Vollständige mandantenbezogene Renderer-Datenauflösung, neue PDF-Erzeugung/Archivierung, Freigabeoberfläche und Versand bleiben gesperrt. Kein Produktivdeployment und keine neue Migration.


## 22.09.2026 – Zusammengesetzte Kalkulationsbezüge und PDF-Eingangsdaten geprüft

`TenantOfferCalculationAccess` prüft gespeicherte Kalkulationsbezüge vor dem Kopieren und bei der neuen PDF-Datenvorbereitung. Baustein-/Abschnitts-/Matrix-/Zeilenreferenzen müssen im selben Angebot liegen; explizite abweichende Mandantenzuordnungen werden abgewiesen. Eine Matrixzelle darf keine Zeile einer anderen Matrix verwenden, auch wenn beide Matrizen zum selben Angebot gehören. Bei verknüpfter Frachtzeile müssen die Bausteine zusammenpassen. Zonen und Preiszeilen müssen zum ausgewählten Ursprungstarif gehören; bloße Freigabe beider Tarife reicht nicht. Verschachtelte JSON-Bezüge, ältere Tarif-Aliase und bekannte Kindbausteinlisten werden geprüft. Mandanteneigentum beziehungsweise ausdrückliche Ressourcenfreigaben werden aktuell ausgewertet.

`TenantOfferClone` ruft diese Prüfung innerhalb seiner Schreibtransaktion vor dem Anlegen der Kopie auf. Damit werden inkonsistente Quellbezüge nicht in neue Angebote übernommen. Neue `TenantOfferPdfPreparation::capture` verbindet Angebots-Aktions-/Objektrecht, gespeicherten Inhaltsstand, bekannte Kalkulationsbezüge und validiertes Mandantendesign in einer gemeinsamen schreibgeschützten, wiederholbar lesbaren Transaktion. Zusätzlich prüft sie freigegebene Firmenkonfiguration/Vorlage, interne Kontaktzuordnungen sowie Haupt-/weitere Kundenkontakte und Empfängeradresse gegen den Angebotskunden. Fehlende Inhalts-Tabellen werden für diese Vorbereitung abgewiesen. Kein Aufruf des alten PDF-Renderers, keine automatischen Kontaktbausteine, kein Datei-/Netzzugriff und kein Versand. Der zurückgegebene Stand ist intern und enthält einen Fingerabdruck; er ist kein öffentlicher PDF-/JSON-Endpunkt.

Prüfungen bestanden: `tenant_offer_workflow_mariadb_test.php` mit `support/tenant_offer_calculation_cases.php` (fremde Angebotsbestandteile, Zeile einer anderen Matrix im gleichen Angebot, zum Tarif unpassende Zone/Preiszeile, abweichende Mandantenzuordnung, ausdrückliche Ressourcenfreigabe und Entzug); lokale Browserregression für Anlage/Bearbeitung/Kopie/Version und Export. Die zugehörige synthetische Fixture ruft die PDF-Vorbereitung auf und prüft unveränderten Inhaltsfingerabdruck sowie geschlossene Transaktion; zusätzliche Fälle für Fremdmandant, entzogene interne Kontaktfreigabe und fremden Kundenhauptkontakt werden abgewiesen und zurückgesetzt. Bestehende Legacy-Kopie, Routen und PHP-Syntax geprüft. Webkopie aktualisiert, keine Migration oder Produktivbereitstellung.

**Weiterhin offen:** Diese Eingangsdaten sind noch nicht an einen vollständigen mandantenbezogenen PDF-Renderer angeschlossen. Die Auflösung aller Bibliotheksinhalte, abgeleiteten Kontakte, JSON-Spezialfelder und Dateianhänge/Logos/Briefpapiere sowie deren Standbindung muss ergänzt werden. Die Prüfung bekannter gespeicherter Bezüge ist keine Freigabe des alten Renderers. Neue PDF-Erzeugung, Archivschreiben, Freigabeoberfläche und Versand bleiben gesperrt. Bestehende Archivlesewege bleiben unverändert verfügbar.


## 22.09.2026 – Empfänger- und Kontaktwerte im vorbereiteten PDF-Stand

`TenantOfferPdfParties` ergänzt die interne PDF-Vorbereitung um konkrete Ausgabedaten: gemeinsame Kundenadresse, gegebenenfalls ausdrücklich ausgewählte Niederlassungsadresse, ausgewählte Kundenkontakte, ausdrücklich zugeordnete aktive interne Mandantenkontakte und freigegebene Firmen-/Absenderangaben. Der Aufruf benötigt die bestehende Snapshot-Transaktion; `TenantOfferPdfPreparation` übernimmt die Autorisierung und bindet die aufgelösten Werte in den Fingerabdruck ein. Eine spätere Kontaktänderung verändert damit den neuen PDF-Stand; ein bereits zurückgegebener Stand bleibt unverändert.

Die Auswahl ist feldweise begrenzt. Interne Kundennotizen, Dateipfade und globale Kontakt-/Mailbox-Standards werden nicht in diese Ausgabeprojektion übernommen. Nicht zugeordnete Personen bleiben ausgeschlossen, auch wenn sie für den Mandanten grundsätzlich zulässig sind. Sichtbarkeits- und Rolleneinstellungen verbleiben in den gespeicherten Zuordnungen; deren endgültige Umsetzung im Renderer ist damit noch nicht vorweggenommen. Eine gewählte Empfängeradresse muss wie im bisherigen Angebotsablauf eine Niederlassung des Angebotskunden sein; unpassende Adressen führen zu einem Fehler statt zum stillen Rückfall auf die Hauptadresse. Erforderliche Stammdatenspalten werden geprüft; optionale Anzeigeangaben bleiben optional.

Geprüft im lokalen Browser-/Fixtureablauf: unveränderter Angebotsinhalt bei Vorbereitung, geänderte Kontakt-E-Mail verändert den PDF-Fingerabdruck, alter Stand bleibt erhalten, unzugeordneter interner Kontakt wird ausgeschlossen, Niederlassung wird korrekt aufgelöst und Rechnungsadresse an ihrer Stelle abgewiesen. Bestehende Fälle für Kontaktfreigabeentzug/fremden Kundenkontakt sowie Anlage/Bearbeitung/Kopie/Version/Export bestehen weiterhin. Teständerungen werden zurückgesetzt. PHP-Syntax und deklarative Routenprüfung bestehen. Webkopie aktualisiert; keine Migration und kein Produktivdeployment.

**Offen:** Diese Daten sind für den neuen Renderer vorbereitet, werden noch nicht als neue Angebots-PDF ausgegeben. Bibliotheks-/Tarifinhalte, abgeleitete Kontaktrollen, Dateianhänge/Briefpapier und deren vollständige Standbindung sowie Renderer, Archivschreiben, Freigabeoberfläche und Versand bleiben umzusetzen.


## 22.09.2026 – Referenzierte PDF-Katalogstände erfasst

`TenantOfferPdfCatalogs` ergänzt die interne PDF-Vorbereitung um referenzierte Angebotsvorlagen, Bausteinbibliothekszeilen, automatisch zugeordnete Textvorlagen, Tarife und Zonenmodelle. Bekannte Bezüge werden auch aus verschachtelten JSON-Daten und Bibliotheksvorgaben verfolgt. Für jeden Katalogeintrag wird Eigentum oder ausdrückliche Mandantenfreigabe separat geprüft; eine freigegebene Vorlage erteilt keine automatische Freigabe für ihre abhängigen Tarife. Herkunfts-Zonen/-Preiszeilen ohne direkt gespeicherte Tarif-ID werden über ihren tatsächlichen Katalogparent aufgelöst.

Tarifzonen, Tarifpreiszeilen und Preise werden ausschließlich für verwendete Tarife gespeichert. Jede Preiszeile muss auf eine Zone und Preiszeile desselben Tarifs verweisen. Alle erfassten Werte fließen in den Fingerabdruck von `TenantOfferPdfPreparation` ein. Nicht referenzierte Tarife bleiben ausgeschlossen. Wiederholte beziehungsweise zyklische bekannte Referenzen werden nur einmal geladen. Schutzgrenzen: höchstens 2.048 referenzierte Katalogobjekte und 50.000 Zeilen je Tarif-Kindtabelle; Überschreitung führt zu einem Fehler, nicht zu einer gekürzten Ausgabe. Beschädigte JSON-Daten werden abgewiesen. Ausschließlich lesend innerhalb der bestehenden Snapshot-Transaktion; keine Katalogänderung und kein Datei-/Netzzugriff.

Tests: `tenant_offer_workflow_mariadb_test.php` mit neuer `support/tenant_offer_pdf_catalog_cases.php` prüft abhängige Ressourcen, Ausschluss unbenutzter Tarife, konkrete Preisänderungen bei unverändertem früherem Stand, indirekte Preiszeilenherkunft, Freigabeentzug, fremde Preis-/Zonenbezüge, beschädigtes JSON und Referenzzyklen. Lokaler Angebots-Browserablauf einschließlich PDF-Vorbereitung, Routenprüfung und PHP-Syntax geprüft. Webkopie aktualisiert. Keine Migration oder Produktivbereitstellung.

**Offen:** Dies erfasst bekannte Katalogbezüge, ersetzt noch nicht die vollständige Renderer-Datenauflösung. Weitere fachliche Kataloge/Gruppierungen, Anhänge/Briefpapier, abgeleitete Kontakte und die Ausgabe ohne globale Laufzeitabfragen müssen weiter angeschlossen werden. Neue PDF-Erzeugung, Archivschreiben, Freigabeoberfläche und Versand bleiben gesperrt.


## 22.09.2026 – Briefpapier und Designlogo als PDF-Dateistand erfasst

`TenantOfferPdfAssets` ergänzt die interne PDF-Vorbereitung um den konkreten Inhalt des Firmenbriefpapiers und des selbstenthaltenen Mandantendesign-Logos. Die Dateiwerte (MIME-Angabe, Größe, SHA-256 und Base64-Inhalt) fließen in den gemeinsamen Fingerabdruck ein; der spätere Renderer soll diese Bytes verwenden und nicht erneut einen veränderlichen Pfad laden. Absolute Dateipfade werden nicht im Ergebnis ausgegeben. Das Designlogo wird erneut gemäß bestehendem Designkatalog validiert, einschließlich der Regeln für selbstenthaltene SVGs.

Briefpapier benötigt eine für den Mandanten eigene oder ausdrücklich freigegebene Firmenkonfiguration und den vorhandenen Uploadpfad `storage/offer-company-letterheads/company-<company_id>-offer-<YYYYMMDDHHMMSS>.pdf`. Kein Rückfall auf globale Branding-Dateien. Ein leerer konfigurierter Pfad ergibt kein Briefpapier; ein nicht leerer, aber unzulässiger/fehlender Pfad führt zu einem Fehler. URLs, absolute/fremde Pfade, Traversal und Symlinks in Pfadkomponenten werden abgewiesen. Es werden nur reguläre Dateien bis 20 MiB gelesen; Dateiidentität und Größe werden vor/nach dem Öffnen beziehungsweise Lesen geprüft. Die PDF-Kennung ist erforderlich. **Die Importierbarkeit und vollständige PDF-Struktur müssen weiterhin vom späteren Renderer geprüft werden**; die synthetischen Byte-Fixtures sind ausdrücklich keine visuellen PDF-Abnahmedokumente.

Prüfungen bestanden: MariaDB-Workflowtest mit neuer `support/tenant_offer_pdf_asset_cases.php` (eigene/fremde Firmenbezüge, ausdrückliche Freigabe/Entzug, Dateiaustausch und unveränderter alter Stand, Inline-Logo, fehlendes Briefpapier ohne Fallback, URL-/Pfad-/Symlink-/fehlende-/ungültige-/übergroße Dateien); lokaler Browserablauf einschließlich PDF-Vorbereitung, Routenprüfung und Syntax. Temporäre Testdateien und Wegwerfdatenbank werden entfernt. Webkopie aktualisiert, keine Migration und keine Produktivbereitstellung.

**Offen:** Dateiressourcen aus Kundenlogos, Kontaktfotos/-signaturen, weiteren Branding-Schlüsseln, Anhängen und Lageplänen sind damit noch nicht vollständig zugeordnet. Auch weitere Renderer-Kataloge und Ausgabeoptionen sind weiter anzuschließen. Neue PDF-Erzeugung, Archivschreiben, Freigabeoberfläche und Versand bleiben gesperrt. Der bestehende Archivdownload wird nicht verändert.


## 22.09.2026 – Kundenlogos und Kontaktbilder im PDF-Dateistand

`TenantOfferPdfImages` bindet das gespeicherte Logo des Angebotskunden sowie Fotos und SVG-Signaturen ausdrücklich zugeordneter interner Kontakte in die bestehende PDF-Vorbereitung ein. Kundenbeziehung, Mandantenbezug und aktive Kontaktfreigabe werden geprüft. Es werden keine weiteren Personen aus globalen Kontaktlisten ergänzt. Die späteren Anzeige-/Signaturrollen bleiben gesonderte Rendererregeln; das Erfassen eines Bildes ist keine Freigabe, es im Kunden-PDF anzuzeigen.

Akzeptiert werden die bestehenden Uploadkonventionen unter `storage/customers/logos`, `storage/contacts/photo` und `storage/contacts/signature`. Anders abgelegte Altdateien benötigen eine gesonderte Zuordnung/Übernahme; keine Suche in globalen Ersatzverzeichnissen. `TenantOfferAssetFile` übernimmt die bereits getesteten Prüfungen auf relativen Pfad, reguläre Datei, Symlinks, Dateiidentität und Größe nun gemeinsam für Briefpapier und Bilder. Bilder maximal 5 MiB; Rasterformate PNG/JPEG/WebP müssen zu Endung, MIME-Erkennung und Bildkennung passen und dürfen höchstens 4096 × 4096 Pixel aufweisen. SVG-Inhalte werden bereinigt; verbleibende externe Ressourcenverweise führen zum Abbruch. Die Ausgabe enthält geprüfte Bytes als Base64, MIME-Angabe, Größe, Inhalts- und Quellprüfsumme, keine Dateipfade. Die Werte sind Bestandteil des PDF-Fingerabdrucks.

Regressionsfälle in `support/tenant_offer_pdf_image_cases.php`: Kundenlogo/Foto/Signatur, Ausschluss nicht zugeordneter Kontakte, fehlende Kundenbeziehung, Kontaktfreigabeentzug, falsche Dateiendung, Symlink, externe SVG-Referenz und geänderte Signaturbytes. Die gesamte synthetische MariaDB-Workflowprüfung sowie der lokale Browserablauf einschließlich PDF-Vorbereitung bestehen. PHP-Syntax und deklarative Routen geprüft; Webkopie aktualisiert. Keine Migration und keine Produktivbereitstellung.

**Offen:** Anhänge/Lagepläne, weitere fachliche Renderer-Abhängigkeiten sowie die vollständige Ausgabe anhand des vorbereiteten Standes. Neue PDF-Erzeugung, Archivschreiben, Freigabeoberfläche und Versand bleiben gesperrt. Keine visuelle PDF-Abnahme in diesem Schritt; geprüft wurden Dateidaten und Zugriffsgrenzen.

## 22.09.2026 – Gemeldete Mandantenlücken in Lookups und Potenzialfeldern

`LeadLookupController::contactSearch()` und `customerContext()` verlangen im lokalen Mandantenmodus den gültigen Arbeitsmandanten. Kontaktsuchen (auch ohne Kunden-ID) und Adressen setzen eine nutzbare Kundenbeziehung voraus; gesperrte/archivierte Beziehungen sind ausgeschlossen. `TenantLeadLookupScope` begrenzt die Angebotsauswahl zusätzlich auf `OfferReadFilter` einschließlich Aktionsrecht, eigener/zugeordneter Angebote und Papierkorb-Ausschluss. Die bisherigen ergänzenden Wenzel-Adressen werden nur mit nutzbarer Beziehung des Arbeitsmandanten angeboten. Fehlender/falscher Arbeitsmandant: 403; nicht verfügbarer Kundenkontext: 404 ohne Daten.

`TenantCustomerSearch` verlangt die Beziehung jetzt standardmäßig, auch beim Laden einer Auswahl anhand ihrer ID. Damit sind alle vier operativen Aufrufer eingeschränkt. Gemeinsame Kundenidentitäten bleiben im Datenmodell erhalten; der explizite interne Modus `requireRelation=false` bleibt möglich, wird von diesen Aufrufern jedoch nicht verwendet. Der frühere Suchstandard einschließlich blockierter bzw. nicht zugeordneter Kunden ist hiermit abgelöst.

`OfferSalesPotentialAccess` sperrt Vertriebspotenzial im Mandantenmodus zentral für Formularanzeige und Verarbeitung manipulierter POSTs, entsprechend der vorhandenen Listen- und separaten Bearbeitungssperre. Bestehende Werte werden bei normalen Bearbeitungen ohne Potenzialfelder nicht gelöscht. Eine spätere Freigabe braucht eine eigene Mandanten-Aktionsberechtigung; globale Rollenrechte reichen derzeit nicht. Der bisherige Nicht-Mandantenmodus bleibt erhalten.

**Statistikmeldung nicht bestätigt:** Der Aufruf in `OfferTypeStatisticsController::tenantAccess()` ist eine Zugangsprüfung. `OfferTypeStatisticsService::options()` und `classifiedOffers()` wenden den Scope selbst an; Bericht, Detail, Jahrestrend und beide XLSX-Ausgaben verwenden diese Abfragen. Keine spekulative Änderung am Statistikcontroller.

Regression: `php tests/tenant_lookup_reporting_mariadb_test.php` prüft echte Controller/SQL und Inhalte beider XLSX-Dateien mit zwei Mandanten, gemeinsamem Kunden, eigenen/zugeordneten/fremden/versteckten Angeboten, Kontaktsuche, falschem/fehlendem Workspace, gesperrter Beziehung und Rechteentzug. Der Test ersetzt nur den Login-Einstieg durch eine authentifizierte Fixture; globale Berechtigungen und Mandantengrenzen bleiben real. `php tests/tenant_customer_relations_mariadb_test.php` prüft Suchtext und direkte ID; `php tests/offer_sales_potential_test.php` prüft Anzeige, gefälschten POST, Werterhalt und Legacy-Berechtigung. Nur synthetische lokale Datenbanken; keine Migration und keine Produktivbereitstellung. Alle neuen Mandantengates hängen wie der bestehende Pilot an `APP_ENV=local` und `TENANT_OFFER_READS=1`; dies ist keine produktive Aktivierung der Mandantenfähigkeit.

## 22.09.2026 – Schalter, Login-Ablehnungen und Lookup-Antworten korrigiert

- Angebots-Lesecontroller verwendet `OfferReadMode` (`APP_ENV=local`, `TENANT_OFFER_READS=1`) statt des unabhängigen Administrationsschalters `TENANT_PERMISSION_UI`. Ein abgeschalteter Rechte-Editor blockiert somit nicht mehr die Angebotsanzeige; deaktivierter Lesepilot bleibt 404.
- Kundeninterne Notiz verlangt weiter `customers.view`, gültigen Arbeitsmandanten, nutzbare Kundenbeziehung und `action.offers.customer_note.view`; zusätzliche Anlage-/Bearbeitungsrechte sind für dieses Lesen nicht erforderlich. Andere Angebots-Lookups behalten ihre bisherigen Schreibrechte.
- Erwartete Login-Ablehnungen besitzen den Typ `TenantLoginDenied`. Passwort und 2FA zeigen HTTP 403 mit verständlicher Meldung; Gerätebestätigung liefert dieselbe Ablehnung als JSON statt technischer Fehlermeldung. Die bestehende Bereinigung authentifizierter und ausstehender Sessiondaten bleibt erhalten. `_direct_bootstrap.php` und der Frontcontroller erhalten keine neue Fachlogik.
- `BrowserTestAccessService::consume()` prüft die Mandantenfreigabe innerhalb der Transaktion vor `used_at`. Ablehnung rollt zurück und lässt den Token unbenutzt; IP-Bindung, Ablauf, Widerruf, aktives Konto und Einmaligkeit bleiben Voraussetzung. Der HTTP-Endpunkt zeigt die Freigabemeldung und protokolliert den Ablehnungsgrund.
- Adresskarte, Tender-Portal und interne Transportanfrage bilden fehlenden/falschen Arbeitsmandanten über `CustomerLookupResponse` auf 403 ab. JSON behält `items` beziehungsweise `data` als leere Liste; Seitenantworten enthalten eine HTML-escapte Meldung. Kein Rückfall auf globale Kundendaten, technische Fehler werden weitergereicht.
- Kundenansicht: Lead-Zähler liest `data-total`, Angebotszähler `data-offer-total` (ohne Ausschreibungen). Damit stimmen Gesamtzahlen auch bei nur teilweise geladenen Zeilen. Angebots- und Gültigkeitsdatum nutzen auf Desktop und Mobil einheitlich `TT.MM.JJJJ`.

Validierung: `php tests/tenant_lookup_reporting_mariadb_test.php` mit neuen Fällen in `support/tenant_access_regression_cases.php` prüft unabhängige Flags, Notizlesen ohne Schreibrechte, fremde Kunden/fehlendes Notizrecht, alle drei JSON-Lookups, HTML-Escaping und nicht verschluckte technische Fehler sowie Token-Ablehnung ohne Verbrauch, anschließende zulässige Nutzung und Replay/IP-Abweisung. `python3 tests/tenant_login_http_test.py` fordert jetzt ausdrücklich 403 mit Freigabemeldung und bestätigt den erfolgreichen Login nach Wiederherstellung der Testmitgliedschaft. `node tests/customer_counter_offer_dates_test.js` führt die tatsächlichen Filter-Skripte mit unterschiedlichen geladenen/Gesamtzahlen aus und prüft das gerenderte Datumsformat. Bestehende Customer-Livesearch-, Microsoft-2FA-, 2FA-Rate-Limit- und deklarative Routentests (687) bestehen. PHP-Syntax geprüft. Kein Live-Microsoft- oder Hardware-WebAuthn-Anmeldevorgang; diese Integrationen wurden nicht extern ausgelöst.

Nur lokale synthetische Testinstallation aktualisiert. Keine Migration, Produktivbereitstellung oder Mandantenaktivierung.

Review-Nachtrag: Der direkte `id`-Zweig der internen Transport-Kundenauswahl las zunächst weiterhin globale Kundenkontakte. `InternalTransportRequestService::customer()` prüft nun ebenfalls Workspace und nutzbare Beziehung, einschließlich des Aufrufs bei Formularvalidierung. Nicht verfügbare Kunden ergeben 404; fehlender/falscher Workspace 403. Die Erfassungsseite behandelt diesen erwarteten Fehler ebenfalls. Regressionen umfassen direkte eigene/fremde Kunden-IDs und fehlenden/falschen Workspace; der bestehende `internal_transport_request_test.php` bestätigt den unveränderten Legacy-Ablauf. Keine weiteren konkreten Befunde im unabhängigen Review.

## 22.09.2026 – Mandantenkontext vereinheitlicht, Papierkorb-RBAC beibehalten

`TenantOfferController`, `TenantOfferTrashController`, `TenantOfferStatusController` und `TenantOfferCommentController` verwenden für den Mandanten-/Workspacebezug nun `TenantCustomerRelation::context()`. Die gemeinsame Methode unterstützt explizite URL-Mandanten sowie bereits signaturgeprüfte Formularmandanten und Workspace-Revisionen. Signierte Schreibbefehle übernehmen ihren Mandanten niemals aus der URL. Fehlender/unzulässiger Zugriff bleibt 403, ein abweichender zugänglicher Arbeitsmandant oder eine veraltete Formularrevision 409. Der unabhängige reine Lesepilot ohne Workspace-Oberfläche behält seine bisherige explizite Mitgliedschaftsprüfung; alle bisherigen Aufrufer nutzen weiterhin standardmäßig den aktuellen Workspace.

Die GET-Route `/admin/offers/trash` verlangt wieder ausdrücklich das globale `offers.view`. Zusätzlich bleiben die Mandantenrechte `view`/`trash.view`, Objektumfang und Wiederherstellungsrechte im Papierkorbservice bestehen. Globale und Mandantenrechte sind kumulativ; die Umstellung ersetzt den bisherigen RBAC-Schutz nicht.

Im Angebotsformular und im Writer wird `requireAction(create)` nur für Neuanlage separat aufgerufen. Bei Bearbeitung übernimmt `editable()` bereits Aktions-, Objekt- und Sperrprüfung. Der Writer prüft weiterhin innerhalb seiner serialisierbaren Transaktion und vor der Replay-Abfrage; die sicherheitsrelevante Wiederprüfung beim Speichern wurde nicht entfernt. Der Detailcontroller nutzt eine eigene Variable für den Statuskontext, damit die gemeinsame Workspace-Revision beim Signieren von Status-/Kommentar-/Papierkorbformularen erhalten bleibt.

Regressionen: `tenant_lookup_reporting_mariadb_test.php` prüft fehlende/ungültige/fremde URL-Mandanten, signierten Mandanten trotz abweichender URL, veraltete Workspace-Revision, fehlenden Workspace, separaten Lesepilot und widerrufene Mitgliedschaft. `router_declarative_permissions_test.php` verlangt `offers.view` am Papierkorb. Lokale HTTP-Tests für Status, Kommentar und Papierkorb prüfen die tatsächlichen signierten Formularabläufe; der Angebots-Browsertest prüft reguläre Anlage/Bearbeitung, Konflikte und Kopieren/Versionieren. Keine Migration und keine Produktivbereitstellung.

### 22.09.2026 – Architekturhinweise Kunden/Angebote umgesetzt

Die 16 Hinweise sind durch gemeinsame Abschnittsabfragen, Beziehungskriterien, Mitgliedschaftsdefinition, Workspace-Kontexte, private SQL-Spaltenquellen, Suchkriterien, deklarative Routenfreigaben und zentrale Legacy-Sperren bearbeitet. Kundenabschnitte sind aus der Seitenzusammenstellung ausgelagert; Ressourcen, Kundenüberlagerungen und Kopierreferenzen werden gebündelt geladen. Renderer und Formularversion werden innerhalb eines Requests wiederverwendet.

Fachliche Unterschiede bleiben absichtlich erhalten: Umsatz ist eine Aggregation; Leadsuche behält ihren bisherigen Such- und Berechtigungsumfang; explizite Angebotsablehnung und leere andere Abschnitte behalten ihre Antwortverträge. Router-, Service- und Berichtsschutz sind unterschiedliche kumulative Grenzen. Nachweise und Betriebsgrenzen siehe `_manual/CHANGELOG.md`, Eintrag „Gemeinsame Mandantenabfragen und deklarative Routenfreigaben“. Keine produktive Aktivierung.

## 22.09.2026 – Zugeordnete Lagepläne im Angebots-PDF-Datenstand

`TenantOfferPdfMaps` erfasst ausdrücklich über `offer_address_maps` zugeordnete Lagepläne innerhalb der bestehenden lesenden Snapshot-Transaktion. Angebotsaktionsrecht und Objektumfang werden geprüft; bei zugeordneten Plänen ist zusätzlich die konfigurierbare Dokumenten-Lesestufe erforderlich. Jeder Plan muss zum aktiven Mandanten und Angebotskunden gehören. Fehlende/fremde Beziehungen werden nicht stillschweigend ausgelassen. Keine neuen festen Rollenrechte.

Die gespeicherten Adresszeilen werden über die vorhandene Normalisierung validiert. Zulässig sind ausschließlich bestehende 48-stellige Hex-Dateinamen mit PNG-Endung unter `storage/customer_address_maps`; der gemeinsame Dateileser weist Traversal, Symlinks, fehlende und nicht reguläre Dateien ab. PNG-Kennung/Bildformat und maximal 4096 × 4096 Pixel werden geprüft. Grenzen: 100 zugeordnete Pläne, 10 MiB pro Bild, 40 MiB Bilddaten insgesamt; Überschreitung bricht ab statt zu kürzen. Der Datenstand enthält Titel, normalisierte Adresszeilen, geprüfte Bildbytes und SHA-256, keine Speicherpfade oder Bearbeitungsrohtexte. `TenantOfferPdfPreparation` bindet diese Daten in den gemeinsamen Fingerabdruck ein. Keine Kachel-/Netzzugriffe und keine globale Dateisuche.

Regression: `tests/support/tenant_offer_pdf_map_cases.php` im synthetischen MariaDB-Angebotsworkflow prüft Mandant/Kunde, Angebots- und Dokumentenrechteentzug, fehlende Zuordnung, manipulierte Dateinamen, ungültige JSON-/PNG-Daten, Symlinks und unveränderte frühere Datenstände. Die bestehende lokale Browserprüfung ruft die gesamte PDF-Vorbereitung mit auf.

Betriebsgrenze: Dies ergänzt die Eingabedaten, noch keine neue PDF-Ausgabe oder Archivierung. Renderer, weitere Anhänge/Abhängigkeiten, Freigabeoberfläche und Versand bleiben offen. Vorhandene historische Lagepläne benötigen eine eindeutige Mandantenzuordnung; keine automatische Freigabe über den gemeinsamen Kunden. Tabellen aus Migration 319 sowie die bestehende Mandantenzuordnung der Lagepläne werden vorausgesetzt. Keine neue Migration oder Produktivbereitstellung.

## 22.09.2026 – PDF-Seitenlayout aus dem Mandanten-Datenstand

`TenantOfferPdfLayout` erzeugt Schrift-/Überschriften-CSS, Kopftext und Fußzeile ausschließlich aus dem erfassten Design und Empfänger-/Angebotsstand. Keine Datenbank-, Uhrzeit-, Datei- oder globalen Einstellungsladevorgänge im Adapter. Mandant, Angebots-ID, Empfängerbezug, vollständiges Design und Angebotsdatum werden validiert. Ein leeres Datum bleibt leer; ein leerer Fußtext wird nicht durch globale Texte ersetzt. Platzhalter für Nummer, Kunde und Datum unterstützen deutsche/englische Namen und einfache/doppelte Klammern. Texte werden HTML-escaped; mPDF-Seitenzahlen bleiben erhalten. Die private Vorbereitung nimmt das Layout in ihren Fingerabdruck auf.

Die bestehende Styles-View gab bislang das aufgebaute CSS nicht aus. Sie gibt es jetzt aus; vorhandene Renderer erhalten dadurch ihr vorgesehenes Stylesheet. Die gemeinsame Fußzeilen-View akzeptiert die explizite Mandanten-Textfarbe, mit unverändertem Legacy-Standard bei alten Aufrufern. Die bestehenden Templates werden weiterverwendet.

Noch nicht mandantenkonfigurierbare Geometrie ist ausdrücklich als Rendererregel festgelegt: Seitenränder 15 mm links/rechts, 20 mm oben/unten; Matrix-Zellenabstand 2 mm, Signaturschrift entspricht der Grundschrift. Es gibt keinen Rückfall auf globale Layoutwerte. Weitere Blockdarstellung, abgeleitete Kontakte, Kalkulationstabellen und Signaturen müssen noch vom alten Renderer entkoppelt werden; dies aktiviert noch keine vollständige Angebots-PDF-Erzeugung, Archivierung oder Versandroute.

Prüfung: `tests/tenant_offer_pdf_layout_test.php` prüft zwei getrennte Designs, wiederholbar gleiche Ergebnisse, leere Werte, Escaping, Datum-/Mandanten-/Empfängerfehler und tatsächlich ausgegebenes CSS ohne Datenbank. Mit `TENANT_LAYOUT_TEST_PDF=/private/tmp/weconnect-tenant-layout-test.pdf` erzeugt der Test optional eine ausdrücklich synthetische zweiseitige mPDF-Datei; beide Seiten wurden mit Poppler gerendert und visuell geprüft (Schrift, Tabelle, Sonderzeichen, Kopf-/Fußzeile und Seitenzählung). Bestehende PDF-Dokument-/Renderer-/Generierungs-/Strukturtests bestehen. Keine neue Migration, kein Produktivdeployment; lokale Webkopie aktualisiert.

## 22.09.2026 – PDF-Deckblatt aus erfassten Empfängern und Kontakten

`TenantOfferPdfCover` verwendet die vorhandene Deckblatt-View mit ausdrücklich aufbereiteten Werten aus `TenantOfferPdfPreparation`. Empfänger/Niederlassung, Adresse, Hauptkontakt und weitere zugeordnete Kundenkontakte stammen aus dem geprüften Stand. Kontakte werden anhand ihrer ID dedupliziert; der Hauptkontakt steht zuerst. Interne Innendienst-/Außendienstkontakte erscheinen ausschließlich bei entsprechender expliziter Rollen- und PDF-Sichtbarkeitszuordnung (`show_on_pdf`, nur bei NULL/fehlendem Wert `show_on_offer`). Kein Rückfall auf Autoren, globale Kontaktlisten oder aktuelle Benutzer. Mehrere sichtbare Kontakte derselben Deckblattrolle werden deterministisch nach Sortierung, Name und ID auf einen Kontakt reduziert, entsprechend dem bisherigen einzelnen Rollenplatz.

Der Ländername wird innerhalb der Snapshot-Transaktion aus dem gemeinsamen Länderkatalog erfasst; ohne verfügbaren Namen bleibt der gespeicherte Ländercode erhalten. Der Renderer lädt diesen Katalog nicht erneut. Das Kundenlogo verwendet die bereits geprüften Bildbytes als Data-URI; Größe, MIME-Allowlist und Inhaltsprüfsumme werden abgeglichen. Keine Pfad-/Netzzugriffe im Deckblattadapter. Datum/Gültigkeit werden als TT.MM.JJJJ ausgegeben; fehlendes Datum bleibt leer, ungültiges Datum führt zum Abbruch. Explizite Datumswerte in der gemeinsamen View vermeiden den bisherigen Uhrzeit-Fallback für den neuen Pfad; alte Aufrufer bleiben kompatibel.

Die gemeinsame Standvalidierung liegt in `TenantOfferPdfLayout::assertStand()` und wird von beiden Adaptern genutzt. Das erzeugte `cover_html` gehört zum PDF-Fingerabdruck. Es enthält in diesem Schritt noch keine Einleitung oder Signatur und erzeugt allein keinen automatischen Seitenumbruch; die spätere Inhaltskomposition übernimmt diese Entscheidung.

Tests: `tenant_offer_pdf_cover_test.php` prüft Kontaktzuordnung und PDF-Sichtbarkeit einschließlich Legacy-Sichtbarkeitsfeld, Deduplizierung, Niederlassung, Logo-Bytes, Datum, Ländername, Escaping, fehlende/fremde Kontakte und ungültige Bildstände. Layout-, bestehende Dokument-/Generierungsrenderer- und PDF-Datenservice-Tests sowie die vollständige synthetische MariaDB-Angebotsworkflowprüfung bestehen. Eine synthetische Deckblatt-PDF wurde mit mPDF erzeugt, über Poppler gerendert und visuell geprüft.

Betrieb: lokale Webkopie aktualisiert, keine Migration oder Produktivbereitstellung. Die vollständige Angebotsausgabe mit Inhaltsbausteinen, Kalkulationstabellen, Einleitung/Signaturen und Archivierung bleibt offen. Der neue Adapter ist keine Freigabe alter PDF-/Versandrouten.

## 22.09.2026 – Gespeicherte Angebotsmatrizen ohne Live-Tarifzugriff rendern

`TenantOfferPdfMatrices::render()` verarbeitet den intern erfassten PDF-Datenstand und liefert pro gespeicherter Angebotsmatrix ihre ID, Bausteinzuordnung und HTML über die bestehende `OfferFreightPdfRenderer`-Darstellung. Preise, Zeilen und Zonen stammen ausschließlich aus `offer_freight_matrices`, `offer_freight_matrix_rows` und `offer_freight_matrix_cells` im Stand. Aktuelle Tarifpreise, globale Katalogbeschriftungen oder Legacy-Frachtzeilen werden nicht nachgeladen. Die Matrixdarstellung ist ein interner Adapter, noch keine vollständige PDF-Ausgaberoute und noch nicht in die Dokumentreihenfolge eingebaut.

Prüfungen: Angebots-/gegebenenfalls expliziter Mandantenbezug, Bausteinzuordnung, Zeilen-/Zellenbezüge, doppelte Zellen, Zonenbeschriftungen und Währung. Nullpreise sind sichtbar, negative Preise bleiben erhalten, fehlende Zellen ergeben einen Gedankenstrich; NULL/ungültige gespeicherte Preise werden abgewiesen. Leere Matrizen und widersprüchliche Währungen werden nicht stillschweigend ausgegeben. Deaktivierte Bausteine werden nicht gerendert. Kundenbezogene Grunddaten aus dem gespeicherten Baustein haben Vorrang vor den ergänzenden Matrixwerten; Dimensionen aus den gespeicherten Assistentenfeldern bleiben berücksichtigt. Die Währung steht ausdrücklich über der Tabelle.

`tests/tenant_offer_pdf_matrices_test.php` prüft die Ausgabe, Grunddatenvorrang, Escaping, Referenzfehler, Mandantenabweichung, beschädigtes JSON und vollständiges Schema. Ein PDO-Wächter bestätigt null Datenbankzugriffe; abweichende Katalogpreise ändern die Ausgabe nicht. Synthetische Matrix mit Nullpreis, negativem Preis und fehlender Zelle mit mPDF erzeugt, mit Poppler gerendert und visuell geprüft. Der vorhandene Fracht-PDF-Renderer bleibt unverändert.

Offen: fachliche Auswahl und Reihenfolge bei mehreren Matrixständen je Baustein, Legacy-Frachtzeilen, ergänzende erfasste PLZ-Beschriftungen sowie Inhaltsbausteine und vollständige Dokumentkomposition. Der Adapter gibt einzelne Matrizen zurück und trifft noch keine implizite Auswahl eines neuesten Standes. Keine neue Migration, keine operative PDF-/Versandfreigabe und keine Produktivbereitstellung.

## 22.09.2026 – Gespeicherte PDF-Matrizen eindeutig den Bausteinen zuordnen

`TenantOfferPdfMatrixSelection` und `TenantOfferPdfMatrices::renderForBlocks()` ergänzen den Matrixadapter um die Auswahl aus bereits erfassten Ständen. Der Aufrufer übergibt die Frachtbaustein-IDs ausdrücklich in der zuvor ermittelten Dokumentreihenfolge; der Adapter erhält diese Reihenfolge. Er berechnet noch keine neue globale Bausteinstruktur oder Nummerierung.

Auswahl entsprechend dem bisherigen gespeicherten Matrixpfad: direkte Bausteinzuordnung hat Vorrang, innerhalb der Kandidaten neuester `updated_at`-Stand, bei Gleichstand höchste ID. Nur ohne direkte Matrix wird eine unzugeordnete gespeicherte Angebotsmatrix anhand der im Baustein gespeicherten Tarifreferenz gewählt. Es gibt keinen Rückfall auf aktuelle Tarifpreise. Dieselbe unzugeordnete Matrix darf nicht implizit für mehrere Bausteine verwendet werden; eine solche Mehrdeutigkeit verlangt eine ausdrückliche Zuordnung. Fehlende Matrix, fremde/defekte Bezüge, doppelte Baustein-IDs oder ungültige Zeitstände führen zum Abbruch. Deaktivierte Bausteine bleiben ausgeschlossen. Eine fehlerhafte neueste Matrix wird nicht durch ältere Preise ersetzt.

Nur die Zeilen/Zellen der gewählten Matrizen werden an den bestehenden reinen Renderer übergeben. Eine effektive Legacy-Bausteinzuordnung gilt ausschließlich für den abgeleiteten Renderinput; weder Datenbank noch originaler Snapshot werden verändert. Der ursprüngliche Fingerabdruck wird nicht als Fingerabdruck der abgeleiteten Daten weitergereicht. Keine Live-Datenbankabfragen.

Regression in `tests/tenant_offer_pdf_matrices_test.php`: direkte/neueste Auswahl, ID-Gleichstandsregel, Aufruferreihenfolge mit zwei Bausteinen, ältere Zuordnung ohne Baustein-ID, Mehrdeutigkeit, doppelte/unbekannte IDs, deaktivierte Bausteine, unveränderter Quellstand und kein Rückfall bei ungültigen neueren Preisen. PDO-Wächter bestätigt null Abfragen.

Offen bleiben Ermittlung der vollständigen Bausteinstruktur aus dem Datenstand, Text-/Spezialbausteine, Legacy-Frachtzeilen und vollständige PDF-Komposition. Die Änderung öffnet keine HTTP-Route und erzeugt keine operativen PDF-Archive. Keine Migration oder Produktivbereitstellung.

## 22.09.2026 – Reine Bausteinstruktur und Nummerierung für den PDF-Stand

Die bestehende Hierarchie-/Sortierlogik aus `OfferStructureService` ist in `OfferStructureLayout` ausgelagert. Sie verwendet einen ausdrücklich übergebenen Regelsatz. Der bisherige Service delegiert an dieselbe Implementierung mit seinen bisherigen Regeln; keine zweite abweichende Hierarchielogik. `OfferBlockNumberingService::visibleNumbers()` akzeptiert diesen expliziten Strukturkontext. `OfferBlockDataService::structureChildData()` liest nur die benötigten Kindzuordnungen; die bislang indirekt ausgelöste Expansion von Lagerlogistikdaten und globalen Einstellungen entfällt bei der Strukturberechnung.

`TenantOfferPdfStructure` prüft den internen Angebotsstand, bereitet Bibliotheksmetadaten ausschließlich aus erfassten/freigegebenen Katalogzeilen auf und berechnet Einheiten, sichtbare Nummern, geordnete Bausteine und Frachtbaustein-IDs. Deaktivierte Bausteine werden ausgeschlossen. Fehlende/fremde Eltern-/Kindbezüge, doppelte IDs, beschädigtes JSON, fehlende Katalogdaten und aktive Bausteine ohne strukturelle Ausgabe führen zum Abbruch. Der bisherige technische Zahlungsbedingungenbaustein bleibt entsprechend der bestehenden Fachregel unsichtbar.

`TenantOfferPdfMatrices::renderForStructure()` verbindet diese Reihenfolge mit der bereits geprüften Matrixauswahl und -darstellung. PDO-Wächter bestätigen für die Struktur und die kombinierte Matrixpipeline null Lese-/Schreibzugriffe; insbesondere keine Schema-/Hierarchiereparatur während der Ausgabe. Unterschiedliche explizite Regelsätze bleiben zwischen Aufrufen getrennt.

Wichtige Anschlussgrenze: `structure_rules` ist ein erforderlicher expliziter Teil des übergebenen internen Renderstands. Die bisherige `TenantOfferPdfPreparation` erfasst diesen Regelsatz noch nicht automatisch. Seine mandantenbezogene Freigabe/Standbindung ist vor dem operativen Anschluss umzusetzen; der neue Adapter fällt bei fehlenden Regeln nicht auf globale Einstellungen zurück. Deshalb bleibt die vollständige PDF-Ausgaberoute weiterhin gesperrt. Auch Text-/Spezialbausteine und vollständige Dokumentkomposition sind offen.

Tests: `tenant_offer_pdf_structure_test.php` (Hierarchie, Nummerierung, Regelisolation, Katalogauflösung, ungültige Bezüge, null Datenbankzugriffe); erweiterte `tenant_offer_pdf_matrices_test.php` (Struktur bis Matrixdarstellung). Bestehende Hierarchie-, Angebotsnummerierungs-, Bausteinnummerierungs-, Sortier-/Persistenz-, Katalogreihenfolge-, Kontaktstruktur- und Fracht-PDF-Renderer-Tests bestehen. Keine Migration oder Produktivbereitstellung; lokale Webkopie aktualisiert.

## 22.09.2026 – Strukturregeln mandantenbezogen im PDF-Stand erfasst

`TenantOfferPdfRules` liest innerhalb der bestehenden lesenden Snapshot-Transaktion ausschließlich aktive Strukturregeln mit Eigentum oder ausdrücklicher Freigabe für den Mandanten. Der Ressourcenbestand unterstützt dafür `structure_rule`. Die lokale Migration `026_local_tenant_offer_structure.sql` ordnet vorhandene Regeln einmalig Wenzel zu; andere Mandanten erhalten keine automatische Freigabe. Neue Regeln nach dieser Migration benötigen ebenfalls eine ausdrückliche Ressourcenzuordnung. Bestehende Rechte-/Freigabedaten werden nicht pauschal erweitert.

Die fachliche Normalisierung der Hierarchie liegt gemeinsam in `OfferStructureService::canonicalRules()`. Sie arbeitet mit übergebenen Daten, ergänzt keine globalen Default-Regeln und löst keine Schema- oder Datenkorrektur aus. Legacy-Verbraucher verwenden weiterhin ihre bisherige Regelbeschaffung und dieselbe Normalisierung. Die PDF-Vorbereitung erfasst jetzt `structure_rules` sowie die daraus berechnete Struktur und Nummerierung; beides fließt in ihren Fingerabdruck ein. Die bisher dokumentierte Anschlusslücke bei der Regelerfassung ist damit geschlossen.

Fehlt eine benötigte Bereichs-/Überbereichsregel im freigegebenen Regelsatz, bricht `TenantOfferPdfStructure` ab. Ein bloßer technischer Standardwert ersetzt keine Mandantenfreigabe. Leere Regelsätze, doppelte Bereiche und übergroße Regelbestände werden ebenfalls abgewiesen. Keine implizite Freigabe über einen gemeinsamen Kunden oder eine freigegebene Bausteinvorlage.

Tests: neue MariaDB-Fälle in `tests/support/tenant_offer_pdf_rule_cases.php` prüfen Wenzel-Eigentum, explizite Freigabe an einen zweiten Mandanten, Entzug, Ausschluss fremder Regeln, unveränderte frühere Stände und lesende Transaktion. Strukturtest um entzogene Bereichsregel erweitert. Gesamte MariaDB-Angebotsworkflowprüfung, lokale Angebots-Browserprüfung einschließlich PDF-Vorbereitung, Struktur-/Nummerierungs-/Matrixregressionen bestehen.

Lokaler Betrieb: `php tools/local-test/prepare-tenant-foundation.php` führt Migration 026 ausschließlich nach Prüfung der synthetischen Laufzeitmarkierungen aus. Zweiter Lauf bestätigt null weitere Migrationen. Temporäre Migrationsdatei wird entfernt. Anschließend lokale Webkopie mit `python3 tools/local-test/prepare-web-copy.py --refresh` aktualisiert. Keine Produktivmigration und keine neue operative Mandantenaktivierung. Für Produktion ist weiterhin eine gesonderte Migration/Abnahme erforderlich.

Offen bleiben Text-/Spezialbausteine, vollständige Dokumentkomposition und operative PDF-/Archiv-/Versandrouten. Regel-Freigaben verwenden derzeit die interne Ressourcenregistrierung; eine eigene Verwaltungsoberfläche für Strukturregel-Freigaben ist noch nicht angeschlossen.

## 22.09.2026 – Textbausteine aus dem geprüften PDF-Stand

`TenantOfferPdfText` rendert normalen Text und einen ausdrücklich unterstützten Editor.js-Umfang: Absätze, Überschriften, Listen/Unterlisten, Checklisten und Trennlinien. `renderBlock()` verbindet die Ausgabe mit der erfassten Bausteinstruktur; deaktivierte, fehlende und noch nicht unterstützte Spezialbausteine werden abgewiesen. Bestehende Editor.js-Formatierung und Seitenumbruchmarker werden wiederverwendet. Keine globalen Variablen-, Kontakt-, Signatur- oder Dateiabfragen während der Textausgabe.

Platzhalter für Angebotsnummer, Titel, Projekt, Datum, Gültigkeit, Version und Empfängername werden aus dem Stand ersetzt, mit den vorhandenen einfachen/doppelten Klammern und gebräuchlichen deutschen/englischen Aliasnamen. Unbekannte Platzhalter, darunter noch nicht angeschlossene Benutzer-/Signaturvariablen, führen zum Abbruch. Ersetzte Werte werden im Editorinhalt escaped; Klartext bleibt Klartext und kann auch durch einen JSON-förmigen Kundenwert nicht nachträglich zum Editor-Dokument werden. Medien-/aktive HTML-Inhalte und unbekannte Editorbausteine werden nicht stillschweigend ausgelassen. Größen-/Verschachtelungsgrenzen begrenzen die Verarbeitung.

Listen laden ausdrücklich kein globales Markenbild. Der gemeinsame Editor.js-Helfer akzeptiert optional eine validierte Aufzählungsfarbe; der neue Adapter verwendet die Primärfarbe des erfassten Mandantendesigns. Bestehende Aufrufer behalten ihre bisherige Standardfarbe. Bild-/Link-Attribute gelangen nicht in den Textoutput; Inlineformatierung verwendet weiterhin den vorhandenen Sanitizer.

Tests: `tenant_offer_pdf_text_test.php` prüft Platzhalter, Plaintext-/Editor-Escaping, verschachtelte Listen, Mandantenfarbe, manuelle Umbrüche, deaktivierte Bausteine, nicht unterstützte Inhalte und null Datenbankzugriffe. Bestehende Editor.js-Sicherheits-, Angebotsinhalts- und Lead-Mail-Regressionen bestehen. Synthetische zweiseitige PDF mit mPDF erzeugt, mit Poppler gerendert und beide Seiten visuell geprüft.

Anschlussgrenze: Dies ist ein Textadapter für einzelne Bausteine. Vollständige Dokumentkomposition, weitere fachliche Platzhalter, Signaturen, Medien und Spezialbausteine sind noch offen. Keine operative PDF-/Archiv-/Versandroute geöffnet. Keine Migration oder Produktivbereitstellung; lokale Webkopie aktualisiert.

### 22.09.2026 – Interne PDF-Dokumentkomposition

`TenantOfferPdfDocument` und `TenantOfferPdfRenderer` erzeugen PDF-Bytes aus dem intern autorisierten, erfassten Mandantenstand: Deckblatt, unterstützte Texte, Nummerierung, gespeicherte Matrizen, Design und Briefpapier. Keine Live-Geschäftsdatenabfragen; Fingerabdruckprüfung ersetzt keine Autorisierung. Statische Schriftdateien und beschreibbares mPDF-Temporärverzeichnis bleiben erforderlich. Lagepläne, separate Altpositionen/Preisaufschläge/Standorte und nicht unterstützte Spezialinhalte führen weiterhin zum vollständigen Abbruch. Weitere Platzhalter, Signaturen und Spezialbausteine sowie operative Ausgabe/Archiv/Versand bleiben offen. Echte zweiseitige PDF, Reihenfolge, Seitenzahl, Briefpapierimport und Fehlerfälle getestet; beide Seiten visuell geprüft. Keine Migration oder Produktivfreigabe. Details im gleichnamigen Changelog-Eintrag.

### 22.09.2026 – Lagepläne an interne PDF angeschlossen

Erfasste Karten werden jetzt in gespeicherter Reihenfolge mit eigener Startseite und Adresslegende angehängt. `TenantOfferPdfMapPages` prüft Mandant, Angebotskunde, IDs, Adressdaten und Bildintegrität vor der Ausgabe. Keine Live-Dateien, Kartenkacheln oder Geschäftsdatenabfragen. Bestehende Kartenansicht wiederverwendet; Farben stammen aus dem erfassten Mandantendesign, Bildgröße begrenzt, lange Legenden laufen weiter. Mehrere Karten, Hochformat, lange Listen und Fehlerfälle getestet; synthetische PDFs visuell geprüft. Die bisherige Anschlussgrenze für Lagepläne ist geschlossen. Spezialbausteine, Signaturen und operative PDF-/Archiv-/Versandrouten bleiben offen. Keine Migration oder Produktivfreigabe; lokale Testkopie aktualisiert. Details im gleichnamigen Changelog-Eintrag.

### 22.09.2026 – Erfasste Rollen-Signaturen

Innendienst-/Außendienst-Signaturen sind als eigene Textzeile bzw. Editor-Absatz an die interne PDF-Komposition angeschlossen. Kontakttext, Grafikmaße und bereinigte SVG-Bytes stammen aus dem erfassten Stand; Schrift und Farbe aus dem Mandantendesign. Keine Live-Abfragen oder automatische Verfasserzuordnung. Rollenplatzhalter sind unabhängig von der Sichtbarkeit des Kontaktblocks; fehlender Außendienst verwendet den expliziten Innendienst. Fehlende Zuordnungen oder beschädigte Bilder führen zum Abbruch. Kombinierte/Benutzer-Signaturen, Vorrang verknüpfter Benutzertexte und Inline-Signaturen bleiben offen. Tests und visuelle Prüfung siehe Changelog. Keine Migration oder operative Freigabe; lokale Testkopie aktualisiert.

### 22.09.2026 – Benutzertexte und kombinierte Signaturen

Verknüpfte Benutzertexte werden jetzt innerhalb der PDF-Snapshot-Transaktion mit aktiver Mandantenmitgliedschaft und Kontaktzuordnung erfasst; zulässiger Benutzertext hat Vorrang vor Kontakttext. Herkunft und Fingerabdruck bleiben prüfbar, keine Live-Abfragen beim Rendern. Kombinierte Signaturen verwenden sichtbare Innendienst-/Außendienstkontakte ohne doppelte Personen und richten die Textspalten unter unterschiedlich hohen Grafiken gemeinsam aus. Ohne sichtbaren Kontakt nur Grußformel, kein globaler Kontakt-Fallback. Alte Signaturstände ohne Benutzerprojektion neu erfassen. Tests und visuelle Kontrolle siehe Changelog. Direkte Benutzerplatzhalter, Inline-Signaturen und weitere Spezialbausteine bleiben offen; operative PDF-/Archiv-/Versandwege weiterhin gesperrt. Keine Migration oder Produktivbereitstellung; lokale Testkopie aktualisiert.

### 22.09.2026 – Kundenkontakt und Briefanrede im PDF-Stand

Deckblatt und Text teilen jetzt die geprüfte Reihenfolge der erfassten Kundenkontakte. Kontaktname, E-Mail, Nachname und Anrede-Platzhalter verwenden ausschließlich diesen Stand, einschließlich Mehrfachanrede und bestehender Aliasnamen. Fachliche Anredelogik wiederverwendet, keine Live-Kontaktauflösung. Fremde oder fehlende Referenzen werden abgewiesen. Tests und visuelle PDF-Prüfung bestehen. Präzisierung: Direkte `user.*`-Platzhalter gehören bisher zum Mailkontext und bleiben in PDFs ohne neue implizite Benutzerbedeutung gesperrt; ihre Mandantenabsicherung folgt im Versandpaket. Keine Migration oder operative Freigabe. Details im gleichnamigen Changelog-Eintrag.

### 22.09.2026 – Allgemeine PDF-Tabellen angeschlossen

Allgemeine Tabellen verwenden jetzt gespeicherte Angebotswerte bzw. bereits erfasste freigegebene Vorlagenwerte und die bestehende Tabellenansicht. Einleitungs-/Nachtext und Nummerierung bleiben erhalten. Ungültige Zeilen oder überzählige Zellen brechen ab; keine Live-Abfragen und keine stille Kürzung. Nullwerte, negative Werte, lange Tabellen und Fehlerfälle getestet, Test-PDF visuell geprüft. Weitere Spezialbausteine und operative PDF-/Archiv-/Versandwege bleiben offen. Keine Migration oder Produktivfreigabe; lokale Testkopie aktualisiert. Details im Changelog.

### 22.09.2026 – Strukturierte PDF-Staffeln angeschlossen

Staffelbausteine einschließlich Treibstoff-Zusatzinfos verwenden jetzt den erfassten Angebots-/Vorlagenstand. Keine Live-Tarife oder aktuellen Treibstoffwerte. Explizit geleerte Zeilen bleiben leer; Pipe-Importtext wird nicht ersatzweise gedruckt. Tabellenprüfung wird gemeinsam verwendet. Legacy-Text-/Editorzeilen und ungültige Daten bleiben gesperrt. Tests sowie visuelle Prüfung bestanden; Details im Changelog. Weitere Spezialbausteine und operative PDF-/Archiv-/Versandwege bleiben offen. Keine Migration oder Produktivfreigabe; lokale Testkopie aktualisiert.

### 22.09.2026 – PDF-Abholung und Lieferung angeschlossen

Gespeicherte Abhol-/Lieferadressen verwenden jetzt die bestehende zweispaltige Darstellung. Benötigte Ländernamen werden in der PDF-Snapshot-Transaktion erfasst und an den Fingerabdruck gebunden. Keine Live-Kundenadressen oder globalen Symboldateien beim Rendern. Fehlende Adresshälften/Ländernamen und ungültige Daten führen zum Abbruch. Destinations-, Tabellen- und Staffelregressionen sowie visuelle PDF-Prüfung bestanden. Keine Migration; lokale Testkopie aktualisiert. Weitere Spezialbausteine und operative PDF-/Archiv-/Versandwege bleiben offen. Details im Changelog.

### 22.09.2026 – Gespeicherte PDF-Leistungen angeschlossen

Laufzeiten und als Angebotsstand gespeicherte Zusatzleistungen werden mit der bestehenden Ansicht ausgegeben. Preise, Mindestbeträge, Status, Beschreibungen und Länder stammen aus dem erfassten Bestand. Schriftgrößen und Textadapter werden explizit übergeben; keine Live-Katalog-/Markenabfragen beim Rendern. Benötigte Ländernamen sind im Snapshot gebunden. Verknüpfte Leistungen, Leistungsstaffeln und reine Katalogverweise bleiben gesperrt. Regressionen und visuelle PDF-Prüfung bestanden. Keine Migration oder operative Freigabe; lokale Testkopie aktualisiert. Details im Changelog.

### 22.09.2026 – Leistungsstaffeln angeschlossen

Gespeicherte Leistungsstaffeln werden jetzt bei Laufzeiten und Zusatzleistungen mit der bestehenden dreispaltigen Darstellung ausgegeben. Kleine Zeilengruppen erlauben Seitenwechsel. Alias-/JSON-Formate werden strikt geprüft; explizit leere Listen bleiben leer. Keine Live-Abfragen oder Neukalkulation. Tests bestätigen beide Ansichten und alle 120 Zeilen einer mehrseitigen Test-PDF genau einmal; Darstellung visuell geprüft. Pipe-/Editor-Importtexte und verknüpfte Katalogleistungen bleiben gesperrt. Keine Migration oder operative Freigabe; lokale Testkopie aktualisiert. Details im Changelog.

### 22.09.2026 – Verknüpfte Leistungsbezeichnungen erfasst

Verknüpfte Leistungstitel werden nach Eigentums-/Freigabeprüfung als `service` im PDF-Stand erfasst und ohne Live-Katalogabfrage gerendert. Lokale Migration 027 ordnet bestehende Leistungen Wenzel zu, ohne Freigaben an andere Mandanten. Spätere Leistungen benötigen explizite Ressourcenzuordnung. Tests decken Freigabe/Entzug, unveränderte Titelstände, Herkunft und PDF-Ausgabe ab; Darstellung visuell geprüft. Keine automatische Katalogpreis-/Kettenauflösung. Freigabeoberfläche und operative Ausgabe bleiben offen. Keine Produktivmigration; andere Mandanten bleiben deaktiviert. Details im Changelog.

### 22.09.2026 – PDF-Ansprechpartner angeschlossen

Kontakt-Überbaustein und Ansprechpartner verwenden jetzt explizite erfasste Angebotszuordnungen, PDF-Rollen/Sichtbarkeiten und direkt referenzierte Bereichs-/Abteilungsnamen. Vorhandene Gruppierung und Deduplizierung wiederverwendet; Mandantenschrift explizit übergeben. Keine globalen oder automatischen Kontakt-Ergänzungen. Unnötige Live-Lagerabfragen aus der Kontakt-Typprüfung entfernt. Regressionen und visuelle PDF-Prüfung bestanden. Firmen-/Buchungskontakte und operative PDF-/Archiv-/Versandwege bleiben offen. Keine Migration oder Produktivfreigabe; lokale Testkopie aktualisiert. Details im Changelog.

### 22.09.2026 – Mandantenprofil für PDF-Firmenkontakte

Zentrale und Niederlassungen liegen getrennt in `tenant_company_contacts`. Lokale Migration 028 übernimmt gespeicherte aktive Altwerte nur für Wenzel. Der PDF-Stand erfasst das Profil bei vorhandenem Firmenkontakt-Baustein; fremde/fehlende Profile oder ungültige Daten werden abgewiesen. Ausgabe mit bestehender Kontaktgestaltung und erfasster Mandantenschrift, ohne Live-Einstellungen. Migration, Regressionen, lokale Browserprüfung und visuelle PDF-Prüfung bestanden; Testkopie aktualisiert. Keine Produktivmigration oder weitere Mandantenaktivierung.

Offen: Pflege-/Kopieroberfläche für Firmenkontaktprofile, Buchungskontakte und operative PDF-Ausgabe. Globale Kontaktpflege schreibt noch nicht in das neue Profil. Keine automatische Vererbung oder Ergänzung aus Absender-/Signaturdaten. Details: `_manual/CHANGELOG.md`.

### Verbindliche Klarstellung – gemeinsame Unternehmensstammdaten (22.09.2026)

Unternehmen einschließlich ihrer Ansprechpartner, Adressen und zugehörigen Stammdaten sowie die Beziehungen und Zuordnungen zwischen diesen Datensätzen sind für alle Mandanten gemeinsam. Auch die Unternehmens-/Kundenbeziehung selbst ist keine mandantenexklusive Zuordnung. Keine Kopien oder gesonderten Beziehungsfreigaben je Mandant für diese gemeinsamen Daten anlegen. Davon getrennt gelten die zuvor ausdrücklich als mandantenbezogen festgelegten Zusatzangaben (Status, Konditionen, Betreuung, Potential und interne Notizen) sowie Leads, Angebote/Ausschreibungen, Dokumente und Umsätze. Die gemeinsame Stammdaten- und Beziehungshaltung gewährt keine Einsicht in Geschäftsdaten anderer Mandanten; fachliche Aktionsrechte gelten weiterhin.

Das neue `tenant_company_contacts`-Profil betrifft ausschließlich die eigenen, im Angebots-PDF veröffentlichten Kontaktdaten des anbietenden Mandanten. Es ist kein Ersatz für die gemeinsame Unternehmens-, Ansprechpartner- oder Adressverwaltung. Eine spätere Pflegeoberfläche muss diese Abgrenzung deutlich machen und darf keine parallelen Kundenstammdaten erzeugen.

### 22.09.2026 – Gemeinsame Suche und Kontakt-/Adresszugriff umgesetzt

Unternehmens-Livesuche sowie die Lead-Lookups für Ansprechpartner und Adressen verlangen keinen mandantenspezifischen Zusatzdatensatz mehr. Gemeinsame Unternehmen und zugehörige aktive Kontakte/Adressen bleiben zugänglich; nur eigene optionale Betreuungswerte werden ergänzt. Ausdrückliche operative Sperr-/Archivstatus, Arbeitsbereichsrechte und Angebotsfilter bleiben wirksam. MariaDB-Regressionen für gemeinsame Suche/Zuordnungen und weiterhin getrennte private Angaben, Angebote und Auswertungen bestanden. Keine Migration oder Produktivbereitstellung; lokale Testkopie aktualisiert.

Weiter offen: Vorgangs-Fremdschlüssel und weitere Leser-/Schreibprüfungen benötigen noch teilweise einen Datensatz in `customer_tenant_relations`. Gemeinsame Suchbarkeit ist bereits umgesetzt, die Vorgangsanlage ohne Zusatzdatensatz noch nicht durchgängig. Details und Prüfnachweise im Changelog.

### 22.09.2026 – Pflicht-Kundenprofilbindung der Vorgänge aufgehoben

Migration 029 bindet Angebote, Leads, Ausschreibungen, Dokumente und Umsatzfakten an den gemeinsamen Kunden; unabhängige Mandantenbindungen bleiben erhalten. Leser, Objektfilter und Angebots-/Lead-Schreibprüfungen benötigen keinen Zusatzprofildatensatz mehr. Optionale eigene Konditionen/Notizen bleiben mandantenspezifisch, ohne Legacy-/Fremdmandantenfallback. Gemeinsame Kundenlogos sind ebenfalls ohne Zusatzprofil nutzbar. Explizite Statussperren und sämtliche Vorgangs-/Aktionsrechte bleiben bestehen.

Die zuvor offene Pflichtbindung ist für diese Wege behoben. Gezielte MariaDB-Regressionen für alle fünf Bereiche, Angebotsworkflow, private Zusatzangaben, Reporting/XLSX und der Angebots-Browsertest mit absichtlich fehlendem Zusatzprofil bestanden. Migration 029 lokal angewendet, Wiederholung ohne weitere Migration. Testkopie aktualisiert; keine Produktivbereitstellung. Migration und Code gemeinsam bereitstellen; Rückkehr zur alten zusammengesetzten Kundenbindung benötigt nach neuen Vorgängen eine Datenprüfung. Details: `_manual/CHANGELOG.md`.

### 23.09.2026 – Gemeinsame Unternehmensbeziehungen auch in der Auswahl

Die Muttergesellschaftssuche (`/system/customers/search`, `CustomerLookupService`) verwendet gemeinsame Stammdaten unabhängig vom operativen Status eines Mandanten. Nur gemeinsame Identitäts-/Anzeigefelder werden ausgegeben; Arbeitsbereichs- und Benutzerrechte sowie Selbstausschluss bleiben erhalten. Operative Angebots-/Lead-Suchen behalten ihre Statusfilter unverändert. Regressionen prüfen gesperrte/archivierte Kandidaten, Ergebnisfelder, gemeinsame Hierarchien über Mandantenwechsel und Zyklusverhinderung. Beide betroffenen MariaDB-Suiten bestanden. Keine Migration oder Produktivbereitstellung; lokale Testkopie aktualisiert. Details im Changelog.

### 23.09.2026 – Gemeinsame Kontakt-/Adresszuordnung geprüft

Kontakt- und Adresspflege verwendet gemeinsame Datensätze mit Unternehmensbindung. Die Niederlassungsauswahl wurde vereinheitlicht: deaktivierte Adressen sind bei Angeboten und neuen Ansprechpartnern nicht mehr auswählbar; fremde Unternehmen und andere Adresstypen bleiben ausgeschlossen. Historische Angebotsempfänger bleiben lesbar. Bei erneuter Speicherung einer inaktiven Zuordnung ist eine aktive Auswahl oder Entfernung nötig. Regression für Auswahl, Statuswechsel, Unternehmensbindung und historische Darstellung bestanden. Keine Migration oder Produktivbereitstellung; Microsoft-Synchronisation wurde nicht ausgeführt. Details im Changelog.

### 23.09.2026 – Mandantenübergreifender Adress-Löschschutz bestätigt

Gemeinsame Adressen dürfen nicht gelöscht werden, solange Vorgänge irgendeines Mandanten darauf verweisen. Neue Regressionen bestätigen dies für ausgeblendete Angebote, Leads und historische Umsatzdaten unterschiedlicher Mandanten; der jeweils letzte Bezug verhindert weiterhin die Löschung. Stammdaten und Referenzen bleiben bei abgewiesenen Löschungen erhalten. Löschservice-/Controller- und Niederlassungsauswahltests bestanden. Kein Laufzeitcode oder Schema geändert, keine Produktivdaten gelöscht. Gleichzeitige Legacy-Schreibzugriffe ohne Fremdschlüssel wurden in diesem Paket nicht geprüft. Details im Changelog.

### 23.09.2026 – Parallelzugriffe bei gemeinsamen Adressen geprüft

Der neue lokale MariaDB-Test `customer_address_concurrency_mariadb_test.php` prüft zwei konkurrierende Prozesse mit tatsächlichen InnoDB-Sperrwartezeiten. Bei Fremdschlüsselbindung schützt der echte Löschservice eine zuerst gespeicherte Zuordnung, lässt die Löschung nach Schreiber-Rollback zu und verhindert verwaiste Vorgänge bei zuerst erfolgter Löschung. Auch ein fremdmandantenbezogenes Angebot mit `ON DELETE SET NULL` wird nicht still abgekoppelt. Tests bestanden; ausschließlich temporäre synthetische Datenbank, keine Laufzeit-/Schemaänderung.

Offen bleiben parallele Legacy-Schreibwege ohne Fremdschlüssel, insbesondere nur indizierte Adressbezüge von Kundenzugängen. Die Verwendungsprüfung allein liefert für diese keinen vollständigen Parallelitätsschutz. Details und Ausführungshinweise im Changelog.

### 23.09.2026 – Parallelitätsschutz für Kundenzugangsadressen umgesetzt

Lokale Migration 030 bindet konkrete Abhol-/Zustelladress-IDs von Kundenzugängen über persistierte generierte Referenzen an gemeinsame Adressen. 0 bedeutet weiterhin Hauptadresse; NULL bleibt erhalten. Verwendete Adressen sind gegen Löschung geschützt, neue verwaiste Referenzen werden abgewiesen. Ungültiger Altbestand stoppt die Migration ohne automatische Datenkorrektur. Unternehmenszugehörigkeit bleibt zusätzlich im bestehenden Konfigurationsservice geprüft.

Migration sowie Parallelzugriffe für beide Felder, Schreiber-Rollback, 0/NULL, ungültige Änderungen und direkte Löschversuche sind auf der synthetischen MariaDB geprüft. Lokal angewendet, Wiederholung ohne weitere Migration; keine Produktivbereitstellung. Weitere Legacy-Bezüge ohne Fremdschlüssel bleiben gesondert zu prüfen. Ausführung und Rückbauhinweise im Changelog.

### 23.09.2026 – Routenadressbindungen und lesende Inventur

Das neue lokale Audit-Werkzeug erfasst bekannte Adressreferenzspalten, Fremdschlüssel und aggregierte Fehlreferenzzahlen ohne Nutzdateninhalte. Migration 031 schützt gemeinsame Absender-/Empfänger-Zusatzadressen von Routen mit RESTRICT-Fremdschlüsseln; fehlende Adressen bleiben NULL. Ungültige Altverweise stoppen die Migration ohne automatische Korrektur. Lokal angewendet und per erneuter Inventur bestätigt; keine Produktivbereitstellung.

Routen-Parallelitätstests bestanden nach Trennung der Statistikermittlung von der Zeilensperrprüfung: nur die temporären Testtabellen nutzen feste Optimiererstatistiken. Diagnose und erfolgreiche Wiederholungsläufe sind im Changelog dokumentiert. Weiter ungebunden im synthetischen Bestand: `mssql_address_number_errors.customer_address_id` und `shippingnet_company_import_rows.customer_address_id`. Diese historischen/diagnostischen Bezüge benötigen fachliche Prüfung vor Migration. Produktionsbestand wurde nicht geprüft.

### 23.09.2026 – Importhistorien-Adressen abgesichert

Migration 032 schützt `shippingnet_company_import_rows.customer_address_id` mit RESTRICT-Fremdschlüssel. Historische Quellinformationen bleiben unverändert, NULL ist erlaubt, ungültige Altverweise stoppen die Migration. Tests für Datenerhalt, ungültige Änderungen, beide Parallelzugriffsreihenfolgen und Rollback bestanden. Lokal angewendet; Inventur und wiederholbarer Installer bestätigt. Keine Produktivbereitstellung oder externe Synchronisation.

Als letzter ungebundener Bezug der bekannten lokalen Spalteninventur bleibt `mssql_address_number_errors.customer_address_id`: lokale Zusatzadresse/NULL, aber BIGINT statt INT. Typangleichung mit Überlauf-/Altbestandsprüfung und Referenzschutz bleiben offen. Details im Changelog.

### 23.09.2026 – Bekannte lokale Adressbindungen vollständig

Migration 033 gleicht den Adressbezug im MSSQL-Fehlerprotokoll strikt an INT UNSIGNED an und ergänzt den RESTRICT-Fremdschlüssel. Überlauf/ungültige Altverweise stoppen die Migration ohne Abschneiden oder Diagnoseänderung; NULL bleibt erhalten. Grenzwert-/SQL-Modus-/Fehlerfälle und echte Parallelzugriffe sind geprüft. Lokal ausgeführt, Wiederholung ohne weitere Migration.

Die lesende Inventur weist jetzt für alle 13 erfassten lokalen Adressspalten eine Bindung aus. Das schließt die bisherige bekannte Spaltenliste ab, nicht beliebige JSON-Verweise oder den ungeprüften Produktionsbestand. Keine externe Synchronisation oder Produktivbereitstellung. Hinweise zu Abbruch, SQL-Modus und Rückbau im Changelog.

### 23.09.2026 – Adressreferenzen in Karten- und Import-JSON geprüft

Adresskarten speichern Texte und Koordinaten ohne lebenden Adress-ID-Bezug. Neuer Regressionstest bestätigt Normalisierung ohne eingeschleuste lokale IDs und unveränderte Wiederherstellung aus JSON. Gespeicherte Shippingnet-Entscheidungen werden vor Anwendung gegen Quelle und aktuellen Stammdatenstand geprüft: geänderte/verschobene Zieladressen führen zum Abbruch ohne Mapping-/Berichtsänderung; fehlende Ziele werden bei Planung abgewiesen. Karten-, Entscheidungs- und Queue-Regressionen bestanden, ausschließlich synthetisch und ohne externe Aufrufe.

Kein Laufzeitcode/Schema geändert. Prüfung auf diese konkreten JSON-Pfade begrenzt; weitere Metadaten und Integrations-/Job-Mandantentrennung sind damit nicht vollständig abgenommen. Details im Changelog.

### Lead-Fachabläufe: manuelle Planung und Verlauf, 23.09.2026

Auftrag „vollständige Fachabläufe und Endabnahme“ begonnen. Der lokale Mandanteneditor unterstützt jetzt alle sechs manuellen Leadarten, aktive Status, Beginn/Ende/Wiedervorlage, Ort, Ergebnis, berechtigte Zuständige, kundenbezogene Kontakt-Livesuche und atomare Verlaufsnotizen. Abschluss/Wiederöffnung, konfigurierbarer Abschlussstatus, Dubletten-/Versionsschutz und fremde Zuordnungen durch MariaDB- und Browserprüfungen abgesichert. Bestehende wc-Komponenten verwendet. Keine festen Rollenberechtigungen ergänzt. Vollständige Endabnahme ausdrücklich noch offen: verbindliche Teilabnahme und Restliste unter [Lead-Endabnahme](lead-endabnahme-mandantenfaehigkeit.md). Keine neue Migration oder Produktivbereitstellung.

### 23.09.2026 – Operativer Angebots-Standardablauf verbunden

PDF öffnen/downloaden, Freigabe anfordern/entscheiden, Freigabe-PDF prüfen, Archiv und PDF-Kundenversand sind lokal über benannte Controller und vorhandene Aktionsrechte verbunden. Die Freigabe hält ein unveränderliches PDF fest; fachliche Änderungen verhindern die Entscheidung. Kundenversand nutzt genau den freigegebenen Stand und mandanteneigene Maileinstellungen. Dauerhafte Versuchserfassung verhindert Doppelversand und automatische Wiederholungen bei ungeklärtem Ausgang. Datenbank-, echte Browser- und visuelle PDF-Prüfungen bestanden; reale externe Übermittlung lokal gesperrt. Keine Produktivbereitstellung oder Gesamtfreigabe: [Abnahmestand und verbindliche Restliste](angebot-operative-abnahme.md).

### 28.09.2026 – Interner Angebotsversand mandantenbezogen

„Angebot intern senden“ verwendet im Mandantenmodus ausschließlich aktive Mitglieder des aktuellen Mandanten, die das konkrete Angebots-PDF öffnen dürfen. Freie Empfängeradressen sowie globale Mail-/Microsoft- und Benutzerkopie-Fallbacks entfallen in diesem Ablauf. Angehängt wird das erneut geprüfte Mandanten-PDF; Absender und Transport stammen aus den Mandanteneinstellungen. Migration 056 hält den Versuch vor externem I/O mit Empfänger, Inhalts- und PDF-Hash fest, ohne Nachrichtentext oder PDF-Bytes zu speichern. Ungewisse Ergebnisse werden nicht automatisch wiederholt und können nur mit `offers.delivery.reconcile` Stufe 3 begründet geklärt werden. MariaDB-, Routen- und Browserprüfung bestanden; lokal wurde keine Nachricht versendet. Details: [Angebotsabnahme](angebot-operative-abnahme.md).

### 28.09.2026 – Automatische Freigabebenachrichtigungen mandantenbezogen

Freigabeanforderung und endgültige Zustimmung legen ihre Benachrichtigungsaufträge mit Migration 057 atomar im Freigabetransakt an. Anforderungen gehen an die ausdrücklich gewählten berechtigten Prüfer; die erteilte Gesamtfreigabe an Anforderer und zugeordnete Außendienstbenutzer. Vor dem Transport werden Mitgliedschaft, persönliche Präferenz und aktueller Angebotszugriff erneut geprüft. Versand erfolgt erst nach Commit ausschließlich über den Mandanten-Mailtransport. Doppelte Adressen werden vermieden, Nachrichtentexte nicht gespeichert und ungeklärte Transporte nicht automatisch wiederholt. Der CLI-Worker verarbeitet sicher noch nicht begonnene `pending`-Aufträge. Mailfehler rollen die fachliche Freigabe nicht zurück. Keine neue Rollenberechtigung; lokal keine reale Nachricht.


### Ausschreibungen – Nachweisstand 23.09.2026

Lokales Register und manuelle Anlage/Basisbearbeitung jetzt mandantenbezogen mit Browser-/MariaDB-Nachweis. Firmen/Ansprechpartner bleiben gemeinsam. Alte Dokument-, Portal-, öffentliche Link-, Versand- und Reminderwege sind im Pilot gesperrt; vollständige Fachabnahme bleibt offen. Migration lokal 038; keine Produktionsbereitstellung. Verbindliche Teilabnahme und Restumfang: [Ausschreibungen-Endabnahme](ausschreibungen-endabnahme-mandantenfaehigkeit.md).

### 28.09.2026 – Historische Angebots-Frachtstände sicher übernehmbar

Für den offenen historischen Matrixbestand gibt es jetzt einen getrennten Prüf- und Reparaturdienst. Der Standardlauf ist technisch schreibgeschützt. Der bestätigte Schreiblauf verbindet oder ergänzt ausschließlich eindeutig aus dem gespeicherten Angebot ableitbare Matrixzeilen und -zellen, übernimmt leere Matrix-Mandanten vom Angebot und verändert keine gespeicherten Preise. Aktuelle Tarif-, Preis- und Zonenstammdaten werden nicht als historische Wahrheit verwendet. Unklare Zuordnungen bleiben mit technischem Fehlercode zur fachlichen Prüfung offen.

Neue Matrixstände speichern den Angebotsmandanten unmittelbar. Deaktivierte historische Frachtbausteine blockieren das aktive Angebots-PDF nicht; aktive und unzugeordnete Zeilen bleiben streng geprüft. Isolierte MariaDB-Regression für Analyse, Reparatur, Mandantenzuordnung und Idempotenz sowie bestehende PDF-/Matrixregressionen bestanden. Vor der produktiven Angebots-Gesamtfreigabe bleiben der read-only Bestandslauf, die kontrollierte Übernahme, die fachliche Klärung gemeldeter Fälle und die produktive PDF-Abnahme erforderlich.

### Nachprüfung Buttons 6/7 (01.10.2026)

Bereitgestellt: fehlende aktuelle Ergebnisse sperren 6/7, ungeklärte Freigabe sperrt 7; bestehendes `prepared` bleibt gültig. Produktiv 138/126 mit Originalen ohne Ergebnisse geprüft; vollständige Zustandsmatrix isoliert bestanden. Offen: lesende Zielsystemabnahme bei einem regulär vorhandenen Vorgang mit Ergebnissen ohne Freigabe sowie nach gültiger Freigabe/ausdrücklicher Bestätigung ohne Freigabe. Abschlusskriterium: 6 aktiv/7 gesperrt vor Entscheidung, danach beide aktiv; keine produktiven Teständerungen nötig. Nachweis und Rückweg im Handbuch, Paket `/private/tmp/weconnect-result-gates-20261001`.


### 02.10.2026 – Ausschreibungen: vollständiges Aktivitätenprotokoll

Lokal geprüft und drei Laufzeitdateien im Projektordner zum Nutzerupload bereitgestellt; keine Migration und keine produktive Aktivierung durch Codex. Vorhandene Prozessnachweise einschließlich Erfassung, Uploads, Preisanfragen, Freigaben, Abgaben und Rücknahmen werden im bestehenden Protokoll vollständig zusammengeführt. Nachweise und genauer Umfang: `_manual/ausschreibungsworkflow.md`, Abschnitt „Vollständiges Aktivitätenprotokoll für Ausschreibungen“.

Offene Arbeitsliste: (1) Nutzerupload und produktive lesende Abnahme des vollständigen Verlaufs nach normalem Neuladen; (2) genauer Serverdateiabgleich, derzeit FTPS-Datenkanal-Timeout; (3) ausdrückliche Entscheidung zur ausschließlich mobilen einspaltigen Protokolldarstellung. Der bestehende dreispaltige Mobilumbruch ist live und lokal schlecht lesbar; ohne Genehmigung bleibt das Layout unverändert. Abschlusskriterium: vorhandene Erfassung, Freigaben, Abgaben und Rücknahmen im Zielsystem sichtbar, mobile Entscheidung umgesetzt bzw. Bestand ausdrücklich bestätigt. Keine produktiven Teständerungen oder Nachrichten.


### Angebote OP-002/OP-004 – Kontaktbenachrichtigungen, 02.10.2026

**Lokal umgesetzt und im normalen Projektordner bereitgestellt:** Freigabeanforderungen an ausgewählte interne Kontakte ohne Benutzer-/Entscheidungsrechtefilter, mit vorhandenen Benachrichtigungseinstellungen und separater Prüfung tatsächlicher Entscheidungen. Konkrete Rundenbindung, ursprüngliche Kontaktadresse, Dublettenschutz und Wiederholschutz; alte Benutzer-Mailaufträge bleiben kompatibel. Workflow-/Release-Paketregression und erweiterte Schema-Prüfbasis 23/23 bestanden. Keine Oberflächen-/PDF-Layoutänderung.

**Offen / Abschlusskriterium:** aktueller Serververgleich (FTPS-Timeout), Nutzerupload, gezielte kontaktbezogene Schemaerweiterung und lesende Nachprüfung; danach vollständige Bestandsparität einschließlich Mailvorlagen, Empfängern der erteilten Freigabe, Re-Anforderung und historischen Nachweisen. Neue Freigabeoberfläche/Pilot weiterhin nicht aktivieren. Keine Produktivdatenänderung oder Nachricht. Übergabe und Rückweg: `_database/staged/tenant-offer-contact-notifications/README.md`.


### Angebote OP-002/OP-005 – Zustandsparität, 02.10.2026

Dienst für erneute Freigabeanforderungen und Entscheidungen an den produktiv lesend bestätigten Bestand angeglichen; zusätzliche Status-/Versandsperren des vorbereiteten Mandantenwegs entfernt, bestehende Abschlussstatusbehandlung erhalten. Ein Runtimefile und fünf Tests/Fixtures im normalen Projektordner bereitgestellt. Je 60 Anforderungen/30 Entscheidungen im alten und neuen Dienst sowie vollständige Release-/PDF-/Versandregression bestanden. Alte PDFs, Versandnachweise und Kundenlinks erhalten. Keine neue Migration, kein Upload und keine Aktivierung. Vollständige Ansicht, historische Dokumentbindung und Mailvorlagenparität bleiben Abschlusskriterien. Details: `mandantenfaehigkeit/angebotsfreigabe-prueferauswahl-2026-10-02.md`, Abschnitt „Fortsetzung: bestehende Freigabezustände und erneute Anforderung“.


### Angebote – Freigabehistorie, 02.10.2026

**Lokal umgesetzt, bereitgestellt:** alte Freigabelogs plus neue Workflow-Audits im Bestandsdatenvertrag; alte Mailprotokolle plus neue Freigabebenachrichtigungen mit gemeinsamem 20er-Limit. Isolierte MariaDB-Prüfung einschließlich fremder Eltern/Mandanten, beschädigter Details, tatsächlicher Akteure, mehrerer Runden und Sysadmin bestanden. Vollständiger Workflow: 197 Auditereignisse / 213 Historienzeilen. Zwei Runtime- und vier Testdateien; keine Migration, Layoutänderung, Aktivierung oder produktive Echtaktion.

**Offen / Abschlusskriterium:** vollständige Bestandsview anschließen und abnehmen; interne/externe Versand-, Kundenlink- und Folgebenachrichtigungen ebenfalls in die bestehende Mailhistorie überführen, Ergebnisparameter/Rücksprünge bestandskompatibel anbinden; historische Dokumentbindung und Mailparität abschließen. Danach aktueller Serverabgleich, Nutzerupload und Zielsystemprüfung. Der Pilot bleibt aus. Details und Rückweg: `mandantenfaehigkeit/angebotsfreigabe-prueferauswahl-2026-10-02.md`, Fortsetzung Freigabehistorie.


### Angebote – Versandprotokoll: alle Quellen integriert, 02.10.2026

**Lokal erledigt und bereitgestellt:** der zuletzt offene Datenpunkt zu internem/Kunden-/Kundenlinkversand und Folgebenachrichtigungen. Jetzt sechs Quellen im gemeinsamen Bestandsvertrag mit maximal 20 neuesten Einträgen; fremde Bezugsobjekte ausgeschlossen, Empfänger/Status nicht umgedeutet. Synthetische Zugriffsregression und tatsächlicher Workflowleser mit 54 Versandnachweisen bestanden. Eine geänderte Laufzeitdatei mit unveränderter Historienklasse als Abhängigkeit, vier Tests. Keine Migration oder Aktivierung.

**Nächste Abschlusskriterien:** vollständige Bestandsview anschließen; Ergebnis-/Rücksprungmeldungen, historische Dokumentbindung und Mailparität fertigstellen; Serverabgleich, Nutzerupload und Zielsystemprüfung. Datenaufbereitung ist kein Nachweis für die fertig angeschlossene Oberfläche. Pilot bleibt aus. Details: `mandantenfaehigkeit/angebotsfreigabe-prueferauswahl-2026-10-02.md`, „Fortsetzung: vollständige Quellen des Versandprotokolls“.


### 02.10.2026 – Designmuster: Grundwerte und Vererbung

- Nutzerentscheidung: zunächst Verwaltung, Musterseite und PDF-Bildschirmvorschau vervollständigen; keine zusätzliche Anbindung aller Arbeitsseiten/neuen PDFs.
- Lokal umgesetzt/geprüft und im normalen Projektordner bereitgestellt: Grundwert-Reiter, eigene/geerbte Werte, korrekte deaktivierte Formularübermittlung, Versionskonflikte, Desktop-/Mobilraster, Cache-Versionierung und Erhalt der vollständigen globalen Einstellungen. Isolierte Controller-/MariaDB-Tests und visuelle Browserprüfung bestanden; detaillierte Grenzen im Betriebshandbuch.
- Bereitstellungspaket: `_manual/mandantendesign-grundwerte-upload.json` (acht Laufzeitdateien). Kein Upload, keine produktive Datenänderung oder Aktivierung durch den Agenten.
- **Offen – Abschlusskriterium:** Nach Nutzerupload vorhandene Profile/Schema lesend abgleichen, vorhandenen Schalter `TENANT_DESIGN_UI` kontrolliert aktivieren und tatsächlich ausgelieferte Verwaltung/Vorschauen mit normalem Neuladen auf Desktop/Mobil prüfen. Wenzel-Werte und historische PDFs erhalten; vorhandene PDF-Verbraucher berücksichtigen. Anleitung: `_manual/mandantendesign-grundwerte-2026-10-02.md`.


### Angebote – Bestandsfreigabeansicht angeschlossen, 02.10.2026

**Lokal umgesetzt, geprüft und bereitgestellt; nicht aktiviert:** vollständige bestehende Freigabeview im Mandanten-GET, Rechte-/Kontakt-/Historienadapter, signierte Formulare, ursprüngliche Zielseiten/Meldungsparameter und Editor-Klartextvertrag. 24 Legacy-Renderzustände unverändert, 40 Meldungskombinationen/16 Controller-POST-Fälle, vollständiger synthetischer Workflow sowie lokaler Browser-POST bestanden. Desktop 1440 und Mobil 390 visuell geprüft; fünf geänderte Laufzeitdateien plus drei vorherige Abhängigkeiten laut `_manual/angebotsfreigabe-bestandsansicht-upload.json`.

**Offene Liste / Abschlusskriterien:** (1) historische Freigaben ohne neue PDF-Bindung kompatibel weiterführen, keine Neuanforderung erzwingen; (2) vollständige Bestands-Detailansicht und Meldungen nach endgültiger Entscheidung sowie weitere Angebots-/Versandwege anschließen; (3) historische E-Mail-Prüferzuordnung, Vorlagen-/Empfängerparität, lange Notizen und Aktivierungsverträglichkeit offener Formulare prüfen; (4) Nutzerupload, Serververgleich und Zielsystemabnahme; (5) mobile Bestandsabweichung: rund 12 px versetzte Entscheidungsbuttons bei 390 px durch lange Editorplatzhalter, enge Tabellenumbrüche. Layoutkorrektur erst nach gesonderter Genehmigung, kein ungefragter Umbau. Pilot bleibt ausgeschaltet. Ausführlicher Nachweis und Rückweg im Freigabe-Projektprotokoll, Fortsetzung Bestandsansicht.


### 03.10.2026 – Historische Angebotsfreigaben: technische Diagnose korrigiert

OP-005 bleibt operativ offen. Die bisherige Empfehlung des Prüfers, historische Freigaben ohne neue Inhaltsbindung neu anzufordern, ist entfernt. Berichtsformat 2 trennt bestehende Freigabe, Archivintegrität und nachgewiesene aktuelle Inhaltsbindung. Zwei Laufzeitdateien plus Integrationstest sind lokal geprüft und für Nutzerupload bereitgestellt; kein Upload, keine Aktivierung und keine Änderung produktiver Angebote/Entscheidungen/Archive.

Produktive `OfferApprovalActionService.php` am 03.10. über Plesk lesend geprüft: Anforderung erzeugt kein PDF; Teilentscheidung/Ablehnung benötigen keines; vollständige Zustimmung speichert erst die Entscheidung und versucht danach die PDF-Archivierung. Ein Archivfehler widerruft die Entscheidung nicht. Daraus darf die neue Umsetzung keinen nachträglichen Neufreigabezwang ableiten.

Nächster operativer Abschluss: vorhandene offene Runden einschließlich Teilentscheidungen fortsetzen; bereits genehmigte Angebote einschließlich fehlender Archivdatei nach dem tatsächlich bestehenden PDF-/Versandvertrag weiterführen. Einen heute erfassten Inhaltsstand nicht als historischen Prüfernachweis ausgeben. Aktuelle Inhaltsänderungen und neu angelegte Runden sauber unterscheiden; keine pauschale Freigabe allein aufgrund einer fehlenden Bindungszeile. Bestehende neue Integritätsprüfungen nicht umgehen. Produktiver PDF-/Versandvertrag und die konkrete Übergangsregistrierung sind noch vollständig abzugleichen. Nachweis: `mandantenfaehigkeit/angebotsfreigabe-historischer-uebergang-2026-10-03.md`.


### 05.10.2026 – Historische Angebotsfreigaben: PDF-/Versandübergang vorbereitet

OP-005: Die am 05.10. in Plesk lesend aufgenommenen `OfferMailSendService`, `OfferPdfAttachmentService` und `OfferPdfService` erzeugen beim Versand/Öffnen aktuelle PDFs. Der Mandantenweg ist für ausdrücklich registrierte, unveränderte genehmigte/versendete Altstände daran angeschlossen. Der heutige Übergang wird getrennt protokolliert; keine rückwirkende PDF-Freigabe, kein Überschreiben alter Entscheidungen oder Archive. Fehlende Bindungen alleine eröffnen keinen Ersatzweg. Neue Freigaberunden und beschädigte vorhandene Bindungen bleiben geschützt.

Vier Laufzeitdateien sowie fünf PHP-Testdateien lokal geprüft und zum Nutzerupload bereitgestellt. Die beiden vorhandenen Serverdateien wurden lesend über vollständig kopierten Editorinhalt hashgleich zur Entwicklungsbasis bestätigt. Vollständige synthetische Workflowregression, Registrierungstests und CLI-Fehlbedienungstests bestanden; keine echten Nachrichten oder produktiven Schreibtests. Anleitung/Uploadumfang: `_manual/angebotsfreigabe-bestandsuebergang.md` und `_manual/angebotsfreigabe-bestandsuebergang-upload.json`.

**Offen und weiterzuführen:** offene historische Runden/Teilentscheidungen ohne Neuanforderung; historische E-Mail-Prüfer; vollständige PDF-Renderer-/Layout-/Versandparität, ursprüngliche Ansichten/Altlinks und offene Formulare. Neue Übergangstests verwenden synthetische PDF-Bytes, deshalb kein visueller PDF-Nachweis. Bereits registrierte danach geänderte Stände benötigen noch einen geklärten bestandskompatiblen Umgang. Keine produktive Registrierung, kein Upload, keine Aktivierung oder Endabnahme. Frühere Hinweise auf einen noch fehlenden PDF-/Versand-Quelltextabgleich sind für die oben benannten Dienste durch diesen Nachweis überholt.

### 05.10.2026 – Ausschreibung: Ergebnistext als Alternative zu Ergebnisdokumenten

Auftrag und Editorwahl ausdrücklich bestätigt. Schritt 5, Freigabebindung und Abgabe unterstützen einen nicht leeren Ergebnistext ohne Datei. Bestehende Rechte, persönliche Originalpflicht, Sperren und Freigabewege bleiben erhalten; Editor.js mit begrenztem passenden Variablenkatalog. Synthetische vollständige Datenbankregression, Formular-/Inhaltstests und Desktop/Mobil bestanden; elf geänderte Bestandsdateien lesend in Plesk hashgleich zur Entwicklungsbasis bestätigt. 16 PHP-Dateien und additive Migration 377 im normalen Projektordner bereitgestellt. Uploadumfang: `_manual/ausschreibungs-ergebnistext-upload.json`.

**Offen / Abschlusskriterium:** Nutzerupload des abgegrenzten Pakets, danach Migration 377 und lesende Zielsystemprüfung nach normalem Neuladen einschließlich Editor/Variablen, Desktop/Mobil und bestehendem Dateipfad. Produktive Schreib-/Versandabnahme nur anhand eines konkret autorisierten Testfalls. Kein Upload oder Produktivschreiben durch den Agenten; keine produktive Fertigmeldung. Historische Textstände/Freigaben bei Korrekturen erhalten; keine Datenbankrücksetzung.


### 05.10.2026 – Gesendete WeMail als Ergebnisdokument

Neue direkte Mailaktion und Ausschreibungsauswahl implementiert, isoliert mit Originalviews und synthetischen Mail-/Datenbankfällen geprüft und neun PHP-Dateien zum Nutzerupload bereitgestellt. Unveränderter EML-Snapshot gilt als finales Dokument; kein Versand/Statuswechsel. Keine neue Migration. Umfang: `_manual/ausschreibungs-mail-ergebnis-upload.json`, Bedienung und Rückweg: `_manual/ausschreibungsworkflow.md`.

**Offen:** Nutzerupload, anschließend read-only Sichtprüfung des tatsächlich ausgelieferten Buttons und der Auswahl auf Desktop/Mobil. Echte EML-Zuordnung erst mit konkret autorisiertem synthetischem Testfall im Zielsystem, danach Dokumentdownload und erneutes Laden vergleichen. Bis dahin bereitgestellt, nicht produktiv abgenommen. Separater Bestandsfehler: Überlappung im mobilen WeMail-Kopf; Vorher/Nachher identisch, keine zusätzliche Layoutänderung beauftragt. Neuer Ablauf ist lokal geprüft; bestehender statischer WeMail-Menütest und 467 Grafik-Bestandswarnungen bleiben dokumentiert.


### 05.10.2026 – Offene historische Angebotsrunden lokal fortsetzbar

OP-005: Ausdrücklicher Übergang erfasst jetzt auch eindeutige offene Runden. Vorhandene Prüfer, ursprüngliche Anforderungsdaten, Teilentscheidungen und all/any-Regeln bleiben bestehen; keine Neuanforderung. Tatsächliche Fortsetzungen werden im normalen Audit verkettet. Neue Runden und beschädigte/fehlende neue Bindungen können nicht als Altbestand zurückfallen. Teilentscheidungen/Ablehnungen brauchen kein PDF. Endgültige Zustimmung wird wie produktiv vor der PDF-Archivierung gespeichert; ein nachfolgender Fehler erhält die Entscheidung und den bestehenden Archivfehler-Hinweis.

Isolierte vollständige Workflowregression, Registrierung, CLI-, Controller- und Redirecttests bestanden. Prüffälle umfassen alte Teilentscheidungen, Sysadmin ohne Mitgliedschaft, Rechteentzug, all/any, Manipulation/Drift, atomare Entscheidungsfehler, nachgelagerte Archivfehler/Dateirücknahme, Wiederholung und anschließenden Kundenversand. Aktueller Serverquelltext lesend verglichen. Zwölf Laufzeitdateien plus Tests zum Nutzerupload bereitgestellt; keine produktive Entscheidung, Registrierung, Nachricht oder Aktivierung.

**Weiter offen:** historische E-Mail-Prüferzuordnung; vollständiger PDF-Inhalts-/Layout-/Versandvergleich und ursprüngliche Ansichten/Altlinks/offene Formulare; Umgang mit nach Erfassung geänderten Bestandsständen sowie widersprüchlichen Altdaten. Synthetische PDF-Bytes sind keine visuelle Endabnahme. Paket/Rückweg: `_manual/angebotsfreigabe-offene-runden-upload.json`, `_manual/angebotsfreigabe-bestandsuebergang.md`. Das vorherige Vier-Dateien-Manifest ist als abgelöst markiert.


### 05.10.2026 – WeMail: alle Ordner und Originaldokumente

Nutzerkorrektur umgesetzt: Ergebnisaktion für jeden Ordner, Originalaktion mit Ablage in Schritt 2. Originalpflicht verhindert nicht die erste Originalmail. Gemeinsame signierte Auswahl, Rechteprüfung, unveränderliche EML-Speicherung und bestehender Inhaltsvergleich erhalten. Alte Ergebnisformulare/-belege kompatibel. Sieben aktualisierte PHP-Dateien zum Nutzerupload bereitgestellt; keine Migration. Umfang: `_manual/ausschreibungs-mail-ergebnis-upload.json`, aktuelle Bedienung: `_manual/ausschreibungsworkflow.md`.

**Lokal geprüft:** vollständige synthetische Ausschreibungsregression, beide Gruppen, Originalpflicht, Legacy-Replay, Gruppenmanipulation, sysadmin/gesperrtes Konto/Rollenentzug, Rollback; Quelltests in allen Ordnerarten einschließlich Entwürfen. Originalviews Desktop/Mobil, lange Inhalte, Auswahlmodus nach Suche und Entwurfskennzeichnung. **Offen:** Nutzerupload und Sichtprüfung des tatsächlich ausgelieferten Stands, reale Mailzuordnung nur anhand eines konkret autorisierten Testfalls. Keine produktive Abnahme dieser Erweiterung. Bekannte unveränderte mobile Kopfüberlappung bleibt separat offen.


### 05.10.2026 – WeMail-Ausschreibungsauswahl: Filter

Unternehmens-Livesuche, interne Nummer und Suchtext kombinierbar; isoliert einschließlich parallel bereitgestellter Original-/Ergebniszuordnung geprüft. Fünf Filterdateien bereitgestellt, gemeinsames Uploadpaket neun Dateien: `_manual/ausschreibungs-mail-filter-upload.json`. Kein Agenten-Upload. Offen: nach Nutzerupload normal neu laden, Asset-Hash/Picker sowie Filter auf Desktop/Mobil produktiv lesend abnehmen. Keine Migration oder Produktivzuordnung.


### Angebote OP-005 – bestehende E-Mail-Prüferzuordnung, 05.10.2026

**Lokal geprüft, für Nutzerupload bereitgestellt.** Produktiver Quelltext bestätigt direkte Kontaktverknüpfung sowie gültige E-Mail/Benutzername als bisherige Prüferidentität. Dieser Weg wird in `TenantOfferApproverIdentity` gemeinsam für Anzeige und Schreiben erhalten, innerhalb aktiver interner Mandantenkontakte und tatsächlich ausgewählter offener Prüferzeilen. Eine Entscheidung verarbeitet genau die erste passende offene Zeile nach ID; all/any bleiben unverändert. Aktuelle Konten, Mitgliedschaft, Objekt-/Aktionsrechte und technischer Betriebsstatus werden weiter geprüft. Keine Vergabe von Rechten oder dauerhaften Benutzer-Kontaktbindungen, keine Ausweitung der Ersteller-/Inhaberzuordnung. Frühere Aussagen, E-Mail begründe generell keine Freigabezuständigkeit, sind damit für diesen nachgewiesenen Bestandsweg überholt; Namensähnlichkeit bleibt ausgeschlossen. Der eigenständige Sysadmin-Direktentscheid bleibt erhalten.

Vollständige isolierte Workflow-/Leseregression und signierte Seitenformulare bestanden, einschließlich einer erfassten historischen Teilfreigabe mit E-Mail-Entscheider, gemeinsamer Postfächer, Ablehnung ungültiger/Alias-Adressen, live entzogener Identität/Rechte/Mitgliedschaft, gesperrter Konten und mandantenfremder Kontakte. Kein Layout-/Workflowumbau, keine Echtmails oder produktiven Schreibtests. Zwei vorhandene Laufzeitdateien lesend mit Server abgeglichen, neue Hilfsklasse ergänzt. Konsolidierter Uploadumfang jetzt 14 Laufzeitdateien; Drei-Dateien-Delta und Prüfsummen in `_manual/angebotsfreigabe-offene-runden-upload.json`.

**Offene Liste / Abschlusskriterium:** produktiver Upload und Abnahme der E-Mail-Zuordnung; vollständige reale PDF-Inhalts-/Layout-/Versandparität; ursprüngliche Detail-/Rückkehransichten, Altlinks und offene Formulare; bestandsverträglicher Umgang mit nach Erfassung geänderten Ständen und widersprüchlichen Altdaten. Aktivierung erst nach dokumentiertem Vorher-/Nachher-Nachweis. Die historischen Hinweise auf lokal noch fehlenden E-Mail-Abgleich sind durch diesen Abschnitt ersetzt. Keine Produktivaktivierung oder Registrierung vorgenommen.


### Angebote OP-005 – PDF-Deckblatt/Einleitung, 05.10.2026

Produktiven PDF-Kompositions- und Generierungsdienst sowie zwei Mandantenklassen lesend hashgleich zur Ausgangsbasis geprüft. Konkrete Abweichung behoben: Einleitung wird mit der vorhandenen Deckblatt-View kombiniert oder auf der bestehenden eigenen Seite ausgegeben; keine doppelte Ausgabe, korrekte Trennung zum Inhalt und gemeinsame Signaturabtrennung. Vier Modi, acht echte synthetische Vergleichs-PDFs, visueller Vergleich und 24 PDF-Testreihen bestanden. Zwei Laufzeitdateien plus drei Tests lokal geprüft und zum Nutzerupload bereitgestellt, keine Aktivierung oder Produktivabnahme.

**Offene Liste / Abschlusskriterien:** Datumsdarstellung, reale PDF-Konfiguration einschließlich Seitenrändern/Fußzeile/Typografie, Inhaltsverzeichnis, Ladungssicherungsanhang mit Bildern, Zusatzsignatur, komplexe vollständige Dokumentfälle und vollständige Mailvorlagen-/Empfänger-/Anhangsparität schließen. Vor Aktivierung Zielsystemabnahme einschließlich Altlinks und offenen Formularen; synthetischer Seitenvergleich ist keine operative Endabnahme. Konkretes Register: `_manual/angebots-pdf-bestandsvergleich.md`; Uploadumfang: `_manual/angebots-pdf-deckblatt-upload.json`. Vorausgehende Freigabe-/Prüferpakete bleiben erhalten.


### Angebots-PDF: Ladungssicherungsanhang, 05.10.2026

Nutzerentscheidung: Unternehmensvorgaben (Text/Bilder) gemeinsam, angebotsspezifische Texte und Auswahl mandantenbezogen. Isoliert umgesetzt: Erfassung im berechtigten schreibgeschützten Angebotsstand, Bildbytes statt späterer Dateizugriffe, bestehender Anhang mit unveränderter Galerie/Textdarstellung und neuer Seite. 14 synthetische PDFs aus sieben Fällen, visueller/rasterbasierter Vergleich dreier Anhangsvarianten, 24 bestehende PDF-Testreihen und vollständiger synthetischer MariaDB-Workflowtest bestanden. Keine Echtaktionen, Migration oder Aktivierung. Vier Laufzeitdateien einschließlich vorheriger Deckblattabhängigkeit zum Nutzerupload; Manifest `angebots-pdf-ladungssicherung-upload.json` ersetzt Deckblattliste. Vorpakete bleiben erforderlich.

**Offen / Abschlusskriterium:** produktive Anhangsabnahme mit echten komplexen Gesamt-PDFs, lange Anhänge/Briefpapier, Datums-/Fußzeilen-/Konfigurationsparität, Inhaltsverzeichnis, Zusatzsignatur und vollständiger PDF-/Versandvergleich. Die neue Ladungssicherungsdarstellung ist lokal geprüft und bereitgestellt, keine vollständige operative Freigabe. Register und Rückweg: `_manual/angebots-pdf-bestandsvergleich.md`.


### Angebots-PDF: Wenzel-Grundeinstellungen und Datum, 05.10.2026

Nutzerentscheidung: Bestehende Wenzel-Angebotseinstellungen beibehalten, später gezielt ins Mandantendesign übernehmen. Zwölf Grundlayoutwerte nur für die gelesene Kennung Wenzel in den berechtigten PDF-Stand aufgenommen; andere Mandanten übernehmen keine Wenzel-Werte. Ränder, Grund-/Überschrift, gemeinsame Matrixzeilenabstände, Fußzeile einschließlich Aus-Schalter/Rückfällen und Datum wie Bestand. Keine Einstellungs-/Formular-/Workflowänderung.

Sechs synthetische Gesamt-PDF-Vergleiche, zwölf Seitenpaare pixelgleich; 25 vorhandene PDF-Regressionen, neue Fälle und isolierte MariaDB-Workflowprüfung mit paralleler Einstellungsänderung bestanden. Sechs Laufzeitdateien lokal geprüft und zum Nutzerupload gemäß `_manual/angebots-pdf-einstellungen-upload.json`; keine produktive Abnahme oder Aktivierung. **Offen / Abschlusskriterium:** Fachbausteintypografie (Kontakt, Signatur, Zusatzleistungen/Beschreibung), Briefpapiersteuerung/Engine-Rückfälle, Inhaltsverzeichnis, Zusatzsignatur, reale vollständige Dokument-/Versandparität und spätere gezielte Mandantendesignübernahme. Grundlayoutabschluss ersetzt diese Nachweise nicht; Register: `_manual/angebots-pdf-bestandsvergleich.md`.


### Angebots-PDF: Fachschrift und Dokumentoptionen, 05.10.2026

Bestehende Wenzel-Einstellungen für Ansprechpartner-/Firmenkontakt-/Zusatzleistungs-/Signaturschrift einschließlich eigener Beschreibungsschrift angebunden; Briefpapierschalter und Inhaltsverzeichnis im erfassten Mandantenstand. Vorhandene Views und Abläufe erhalten, andere Mandanten ohne Wenzel-Rückfall. Acht produktive Ausgangsdateien ausschließlich lesend verglichen. Neun Dokumentvarianten und zwei Fachschriftvarianten mit 21 pixelgleichen Seitenpaaren, 26 weitere PDF-Regressionen und vollständiger isolierter MariaDB-Workflow bestanden. Zwölf Laufzeitdateien zum Nutzerupload laut `_manual/angebots-pdf-details-upload.json`, keine Migration oder Aktivierung.

**Offen / Abschlusskriterium:** Fehlerbehandlung bei Briefpapier/PDF-Engine, Zusatzsignatur, weitere spezielle Schrift-/Symbolwerte und komplexe Gruppierungen mit echten vollständigen Angeboten prüfen; vollständige PDF-/Versandparität und Zielsystemabnahme weiterhin erforderlich. Die lokal bestandenen Muster ersetzen diese Abnahme nicht. Nachweise/Rückweg im Register `_manual/angebots-pdf-bestandsvergleich.md`.


### Angebots-PDF: Hintergrundfehler und Zusatzsignatur, 05.10.2026

Wenzel-Importfehler für bereits erfasstes beschädigtes/verschlüsseltes Briefpapier wie Bestand lokal abgesichert: formatiertes PDF ohne Hintergrund, protokollierter Importfehler; unveränderte Inhalts-/Mandanten-/Integritätsprüfungen und kein automatischer Enginewechsel. Sechs Seitenpaare pixelgleich, 29 PDF-Testreihen sowie vorhandene Generierungs-/Anhangstests bestanden. Renderer zum Nutzerupload bereitgestellt; kumulative Liste `_manual/angebots-pdf-fehlerbehandlung-upload.json` (13 Laufzeitdateien), keine Migration oder Aktivierung.

**Offen:** Die Zuordnung des zentralen Ersatzbriefpapiers wurde beim Nutzer angefragt; fehlende Firmendatei/globaler Rückfall bleibt bis zur Entscheidung unverändert. Expliziter nativer Notmodus, weitere Spezialfälle und vollständige operative PDF-/Versandabnahme weiter offen. Zusatzsignatur ist durch produktive Aufrufkette als Kooperations-PDF-Funktion eingeordnet, nicht als fehlender Zusatz im normalen Angebot. **Separater offener Kooperationspunkt:** vollständige Mandantenbindung von Vereinbarungsdaten, Einleitung, Briefpapier und Unterschriften nachweisen. Abschlusskriterien und Belege: `_manual/angebots-pdf-bestandsvergleich.md`.


### 05.10.2026 – Nummernkreise und Angebots-Grundwerte je Mandant

**Lokal geprüft und zum Nutzerupload bereitgestellt.** `/system/settings/offer-numbering` verwaltet Nummernkreise, Gültigkeit, Währung und Standard-Ansprechpartner im gewählten Mandanten. Gemeinsame Mandantenreiter und Seitenkopf; bestehende Formularaufteilung erhalten. Firmenverwaltung auf dieser Seite entfernt. Ausdrückliche Nutzerentscheidung: WeCo nur historisch, künftig nicht auswählbar; Migration 379 deaktiviert die bestehende Firma ohne historische Bezüge zu löschen.

Produktivbestand ausschließlich lesend aufgenommen: laufende globale Wenzel-Zähler liegen über vorbereiteten Mandantenständen. Deshalb bleibt die wirksame Altvergabe über eine transaktionale Wenzel-Brücke angebunden; parallele Reservierungen gehen beim Speichern nicht verloren. Andere Mandanten erhalten getrennte Bereiche/Grundwerte, ohne Zugangs- oder Betriebsaktivierung. Neue Entwürfe/Kopien im bereits vorhandenen Mandantenpfad lesen dessen eigene Grundwerte; konkrete historische Kontakte behalten Vorrang. Alte signierte und unsignierte Einstellungsformulare können den neuen Schreibweg nicht umgehen.

Eigene synthetische MariaDB-/HTTP-Prüfungen und vorhandene Formular-, Kopier-, Kontakt-, Navigations-, Nummernkreis- und vollständige Mandanten-Angebotsworkflowregression bestanden; Desktop/Mobil und relevante Auswahlzustände geprüft. Sieben bestehende Laufzeitdateien lesend mit Server abgeglichen; zehn Laufzeitdateien plus Migration und Tests im normalen Projektordner bereitgestellt. Keine produktiven Schreibtests, kein Upload, keine operative Aktivierung.

**Offene Liste / Abschlusskriterien:** Migration 379 produktiv ausführen, Paket durch Nutzer hochladen und den tatsächlich ausgelieferten Stand nach normalem Neuladen lesend auf Desktop/Mobil abnehmen. Ein realer Schreibtest erfordert einen konkret autorisierten Testfall. Die spätere operative Mandanten-Angebotsaktivierung bleibt separat und benötigt erneuten Abgleich aller weitergelaufenen Nummernkreise sowie die weiterhin offenen Workflow-/PDF-Nachweise. Uploadreihenfolge/Prüfsummen: `nummernkreise-mandanten-upload.json`; Verhalten, Grenzen und Rückweg: `_manual/nummernkreise-je-mandant.md`.


### 05.10.2026 – Alle Wenzel-Systemvariablen auf Mandantennamen umstellen

**Lokal geprüft und zum Nutzerupload bereitgestellt.** Alle bisherigen `wenzel_…`-/`wenzel.…`-Variablen erhalten entsprechende `mandant_…`-/`mandant.…`-Namen. Alte Vorlagen bleiben kompatibel. Mandanten-PDF liest ergänzte Kontaktvariablen ausschließlich aus dem autorisierten erfassten Angebotsstand. Bestehende Designs, Signaturdarstellung, Zugriffs- und Aktivierungsgrenzen erhalten. Elf Laufzeitdateien, keine neue Migration oder Aktivierung; 30 PDF-Tests und passende Text-/Mail-/Katalogregressionen bestanden.

**Offene Liste / Abschlusskriterien:** Betroffene Serverdateien vor Upload erneut vergleichen (FTPS-Anmeldung erfolgreich, Datenkanal-Timeout); danach Nutzerupload und Prüfung der tatsächlich ausgelieferten Variablenliste, Editor-Auswahlen und Hinweise auf Desktop/Mobil. Alte/neue Platzhalter in einem konkret autorisierten Testangebot/PDF nachweisen; keine operativen Änderungen oder Echtmails als Wegwerftest. Nicht hochgeladen und nicht produktiv abgenommen. Einzelheiten und Rückweg: `_manual/mandantenvariablen.md`; abgegrenzte Dateiliste und Prüfsummen: `mandantenvariablen-upload.json`.


### 05.10.2026 – Mail / Mailvorlagen: isolierte Umsetzung

**Lokal geprüft, noch nicht bereitgestellt.** Beide beauftragten Seiten erhalten eigene Mandantenwerte und vererbbare Grundwerte; Versandadressen/Zugänge sind getrennt. Bestätigt: gemeinsame Mandantenreiter und Editor.js einschließlich Testnachricht. Bestehende Formulare/Bereichsreiter bleiben erhalten. Synthetische MariaDB-, Controller- und Mailregressionen bestanden; 25 geänderte Bestandsdateien über Plesk lesend mit Arbeitsbasis abgeglichen. Keine produktive Datei-/Datenänderung oder Nachricht.

**Offene Liste / Abschlusskriterien:** Antwort auf die gezielten Fragen zu bisherigen allgemeinen Profilfeldrechten und zum mobilen URL-Zeilenumbruch; danach passende Endprüfung, Erhalt paralleler Projektänderungen, Manifest und vollständige Bereitstellung im normalen Projektordner. Nutzerupload, Migration 380 (Vorlagenmigration 373 vorausgesetzt), explizite Aktivierung beider Bereiche nach Kompatibilitätsnachweis und produktive Desktop-/Mobilabnahme stehen aus. Keine abgeschalteten Angebots-/Versandabläufe nebenbei aktivieren. Arbeitskopie und Vorgehen: `_manual/42-mandanten-maileinstellungen.md`.


### 05.10.2026 – Mailmandanten: Entscheidung zu allgemeinen Feldrechten abgeschlossen

Bisherige Rechte für Absendername, Absenderadresse, Reply-To und Archiv-BCC ausdrücklich bestätigt und innerhalb des eigenen aktiven Mandanten umgesetzt. Keine zusätzliche Mailprofilberechtigung für diese vier Felder. Technische Felder/Zugänge bleiben gesondert geschützt. Isolierte Datenbank- und Controllerprüfungen sowie Originalansicht Desktop/Mobil bestanden. Die zuvor offene Rechteentscheidung ist damit erledigt.

Weiter offen: mobile OAuth-URL-Zeilenumbruchfreigabe, finale Paketprüfung/-bereitstellung, Nutzerupload, Migration/Aktivierung und Zielsystemabnahme. Laufzeitänderungen bleiben isoliert; kein Produktivschreiben oder Versand. Details in `_manual/42-mandanten-maileinstellungen.md`.


### 05.10.2026 – Mail / Mailvorlagen: Paketbereitstellung abgeschlossen

**Lokal geprüft und für Nutzerupload bereitgestellt.** Alle Entscheidungen beantwortet: Editor.js, Mandantenreiter, Grundwerte/eigene Werte, Erhalt allgemeiner Feldrechte und mobiler OAuth-URL-Umbruch. 42 Auftragsdateien an ihren Projektpfaden bereitgestellt; 36 Serverdateien im aktuellen Manifest `_manual/mandanten-maileinstellungen-upload.json`. Parallele Variablenänderungen bleiben erhalten. Datenbank-/Controller-/Mailregressionen und Desktop-/Mobilprüfung bestanden; 25 geänderte Bestandsdateien und der unveränderte Vorlagencontroller lesend mit Server abgeglichen.

**Offene Liste / Abschlusskriterien:** Nutzerupload des vollständigen Pakets; Migration 380 und vorhandene Vorlagenmigration 373; aktueller Wenzel-Profil-/Zugangsabgleich; explizite Aktivierung beider Bereiche erst nach dokumentierter Kompatibilität; produktive Sicht-/Bedienabnahme beider Seiten nach normalem Neuladen einschließlich versionierter Assets. Reale Schreib-/Versandprüfung ausschließlich anhand eines konkret autorisierten Testfalls mit festgelegtem Empfänger. Kein produktiver Upload, keine Aktivierung oder Nachricht durch den Agenten. Anleitung/Rückweg: `_manual/42-mandanten-maileinstellungen.md`. Frühere offene Rechte-/Umbruchentscheidungen dieses Auftrags sind erledigt.


### 05.10.2026 – Angebote: Bedingungsschrift und offener Zahlungsinhalt

Wenzels vorhandene Bedingungsschrift ist im erfassten PDF-Stand für Haupttext, Listen und Nachtext lokal angeschlossen; keine Übernahme für andere Mandanten. Bestehende Fachhelfer verwenden im Mandantenrenderer erfasste Strukturregeln. 36 Regressionen, sechs pixelgleiche synthetische Absatz-/Nummernlistenpaare; nur lokal geprüft und zum Nutzerupload bereitgestellt. Keine Aktivierung, Migration oder operative Gesamt-PDF-Abnahme.

Aktuelle kumulative Uploadliste: `_manual/angebots-pdf-bedingungsschrift-upload.json` (17 Laufzeitdateien). Offene Punkte mit Abschlusskriterien: `_manual/angebots-pdf-bestandsvergleich.md`. Priorisiert offen: bestehende automatische Kundenzahlungsbedingungen-Einfügung und Zahlungsvariablen aus dem autorisierten Mandantenstand; daneben Bestands-Listensymbole/-größen, zentrale Ersatzbriefpapierentscheidung, expliziter nativer Notmodus und durchgängige produktive PDF-/Versandabnahme. Schriftvergleich ist kein Nachweis vollständiger Bedingungsinhalte. Historische PDFs/Archive bleiben unverändert.


### 05.10.2026 – Mailprofil-Erstanlage korrigiert

GlobalMind (2) produktiv lesend ohne Mailprofil bestätigt. Erstanlage allgemeiner und technischer Profilwerte im bestehenden Speicherweg isoliert korrigiert; ursprünglicher Fehler reproduziert, Datenbank-/Controllerregression bestanden. Eine Laufzeitdatei zum Nutzerupload bereitgestellt (`_manual/mailprofil-erstanlage-upload.json`), keine Migration/erneute Aktivierung. Offen: Nutzerupload der Korrektur und produktives Speichern/Neuladen der beabsichtigten GlobalMind-Einstellungen; keine operative Teständerung oder Nachricht durch den Agenten.


### 05.10.2026 – GlobalMind-Betriebsfreigabe: Grundvoraussetzungen noch unvollständig

Auf ausdrückliche Nutzerwahl lesend geprüft, nicht aktiviert. Produktiv: Mandant 2 gesperrt, keine Arbeitsbereichsfreigabe, ausschließlich `offers.delivery.reconcile` als Bereich vorhanden, eine aktive Mitgliedschaft ohne Mandantenrollen/-rechte/-überschreibungen; Kunden-Nummernkreis fehlt. Mailprofil einschließlich App-IDs/Secret vorhanden, keine Microsoft-Verbindung. Eigene Domain und OAuth-Callback zeigen Einrichtungssperre. Kein eigenständiger allgemeiner GlobalMind-Aktivierungsweg im geprüften Code; vorhandene Ausschreibungsaktivierung verlangt Wenzel-Grundlagen.

**Offen / Abschlusskriterien:** ersten freizugebenden Betriebsumfang bestimmen und dafür Rechte/Bereiche/Nummernkreise, Domain-/Anmeldepfade sowie Daten-/Datei-/Jobtrennung mit Bestandsvergleich nachweisen; protokollierte Aktivierung samt Rückweg vorbereiten und danach Zielsystem abnehmen. Keine pauschale Schalteränderung oder Domainsperren-Umgehung. Detaillierter Befund: `_manual/42-mandanten-maileinstellungen.md`, maschinenlesbarer Stand: `_manual/globalmind-betriebsfreigabe-status.json`. Dies ist eine Feststellung bestätigter Grundblocker, keine vollständige Modulabnahme.


### 05.10.2026 – Mailtester-Adressen: Speichern/Neuladen korrigiert

Test-Empfänger und Test-Reply-To werden im ausgewählten Mandanten ohne Grundwertvererbung gespeichert, einschließlich explizitem Leeren. Fehler vorab isoliert reproduziert; Datenbank-/Controllerregression, Syntax und Desktop-/Mobilprüfung bestanden. Zwei Laufzeitdateien im Projektordner bereitgestellt (`_manual/mailtester-adressen-upload.json`), Serverbasen lesend abgeglichen. Keine Migration oder erneute Aktivierung. Offen: Nutzerupload und produktives Speichern/Neuladen der beabsichtigten Adressen. Kein Echtversand und keine GlobalMind-Betriebsfreigabe durch diese Korrektur.


### 05.10.2026 – GlobalMind: erster Betriebsumfang auf Mailversand begrenzt

Nutzerentscheidung „Mailversand aktivieren“. Eigene Mailfreigabe samt Microsoft-Einrichtung isoliert umgesetzt und als sechs Dateien im Projektordner bereitgestellt (`_manual/globalmind-mailfreigabe-upload.json`). Allgemeiner Mandantenzugang, Arbeitsbereich, Domainsperre und fachliche Bereiche bleiben unangetastet. Die bereits erreichbare Hauptverwaltungsdomain ist der feste OAuth-Rücksprung für die dort begonnene Sitzung; Zugangsdaten und Absender bleiben GlobalMind-eigen. CLI prüft aktuellen Sysadmin, erwartete Profilrevision, eigene verschlüsselte Zugangsdaten und Verwaltungsdomain; atomare Aktivierung/Rücknahme samt Audit. Regressionen einschließlich echter negativer Bereichs-/Arbeitsbereichsprüfung und Widerruf/Rollenentzug während OAuth bestanden. Bestehende Serverbasen lesend bestätigt.

**Abgeschlossen:** lokale Umsetzung, isolierte Fach-/Berechtigungsregression, Paketbereitstellung und Schrittfolge mit Rückweg. **Offen:** Nutzerupload der sechs Dateien, Migration 382, protokollierte produktive Mailfreigabe, Microsoft-Verbindung und konkret autorisierter Empfangsnachweis. Kein produktiver Schreib-/Versandtest. **Zurückgestellt:** umfassende GlobalMind-Betriebsfreigabe; übrige Grundblocker aus der vorigen Prüfung bleiben für weitere Module bestehen. Keine erneute Entscheidung zum bereits gewählten Mailumfang erforderlich.


### 05.10.2026 – GlobalMind-Mailfreigabe produktiv ausgeführt

Nach Nutzerupload alle sechs Serverdateien gegen Paket gehasht, Migration 382 vorhanden. Fehlender Aktivierungseintrag als Ursache der erneut gemeldeten OAuth-Startblockade bestätigt. Prüfmodus und bereits beauftragte separate Mailfreigabe über CLI ausgeführt (aktiver Sysadmin 15, erwartete Profilrevision 6, Ergebnis Revision 7). Erneute Leseprüfung: Mail freigegeben, allgemeiner Zugang weiter 0. Produktiver Browserstart erreicht Microsoft-Kontoauswahl. Damit Upload, Migration, separate Aktivierung und Startprüfung abgeschlossen. Offen: Nutzeranmeldung mit passender GlobalMind-Absenderidentität, OAuth-Abschluss und konkret autorisierter Zustellnachweis. Keine Microsoft-Zustimmung durch Agenten und keine Testnachricht. Vollständige Betriebsfreigabe bleibt zurückgestellt. Nachweis `_manual/globalmind-mailfreigabe-upload.json`.


### 05.10.2026 – GlobalMind: freigegebenes Postfach statt Alias

Korrigierte Nutzerangabe: Global-Mind-Absender ist ein freigegebenes Postfach, Anmeldung über das bestätigte Wenzel-Konto. Mandantenanbindung isoliert angepasst: unterschiedliche Konto-/Absenderadresse mit Mail.Send.Shared, vorhandener Shared-Graph-Versand, eigene verschlüsselte Zugangsdaten, erneute Scope-/Profilprüfung nach Refresh. Externe Senderechte erst beim Versand durch Microsoft prüfbar. Genehmigter Hinweis angepasst; bestehende Oberfläche lokal Desktop/Mobil kontrolliert. Synthetische Datenbank-/Berechtigungs-/Transportregressionen erfolgreich, drei Serverbasen lesend abgeglichen. Paket im normalen Projektordner: `_manual/globalmind-shared-mailbox-upload.json`. Keine Migration/erneute Aktivierung; vorhandene Mailfreigabe bleibt.

**Offen / Abschlusskriterien:** Nutzerupload der drei Dateien, produktiver Hinweis-/Formularvergleich, Prüfung der Exchange-Senden-als-Delegation, Microsoft-Anmeldung und konkret autorisierter Zustellnachweis. Keine produktive Nachricht oder Berechtigungsänderung durch Agenten. Vollständige Mandantenbetriebsfreigabe weiterhin zurückgestellt. Anleitung und Rückweg in `_manual/42-mandanten-maileinstellungen.md`. Frühere Aliasannahme und exakt gleiche Konto-/Absenderanweisung sind für dieses Folgepaket ersetzt.


### 05.10.2026 – Sysadmin-Designvorschau über die Mandantenauswahl

Nutzer wählt ausdrücklich eine Designvorschau statt operativem Mandantenwechsel. Bestehende Kopfzeilenauswahl um separat bezeichnete Vorschauziele ergänzt; `/system` rendert das ausgewählte effektive Designprofil mit dauerhaftem Hinweis. Dashboarddaten werden vorher im bisherigen Kontext geladen, aktiver Arbeitsmandant bleibt sichtbar. Vorschau endet beim Verlassen des Dashboards oder über Beenden. Live-Sysadminprüfung, keine zusätzliche Mitgliedschaft und keine Freigabe deaktivierter Betriebswege. Normalbenutzer, reine Superadmins, gesperrte/entzogene Konten, Rollenansichtswechsel und Impersonation abgewiesen.

**Abgeschlossen:** isolierte Umsetzung, synthetische MariaDB-/Workspace-/Submenüregressionen, Syntax, lokale Desktop-/Mobilprüfung der echten Views, lesender Abgleich aller fünf Serverbasen und Bereitstellung von sieben Laufzeitdateien im normalen Projektordner. Gemeinsame Mandantenauswahl, Buttons und Abschnittskomponente verwendet; keine Assetänderung. Manifest `_manual/dashboard-designvorschau-upload.json`, Anleitung `_manual/dashboard-designvorschau-2026-10-05.md`.

**Offen / Abschlusskriterien:** Nutzerupload, anschließend tatsächliches Zielsystem nach normalem Neuladen auf Desktop/Mobil abnehmen (Auswahl, gespeicherte Designwerte/Logos, eindeutiger Hinweis, unveränderter aktiver Arbeitsmandant/Datenumfang, Beenden). Lokale Sichtprüfung verwendet synthetische Werte ohne produktive Logos. Keine Migration oder erneute Betriebsfreigabe. Vollständige Global-Mind-/WeCombi-Betriebsfreigabe sowie Exchange-Sendeberechtigung bleiben eigenständige offene Arbeitspunkte.


### 05.10.2026 – Angebote: Zahlungsbedingungen lokal angeschlossen

Bestehende automatische Zahlungsbedingungen-Einfügung und vier Zahlungsvariablen beziehen Kundenwerte, Skonto und Standardtage aus dem autorisierten Angebotsmandanten. Tagespreis-/Mischangebotsregeln bleiben unverändert. 49 Regressionen, isolierter MariaDB-Workflow einschließlich paralleler Kunden-/Skontoänderung und fünf synthetische pixelgleiche PDF-Seitenpaare bestanden. Keine Änderung historischer PDFs/Archive, kein Upload, keine Migration/Aktivierung und keine produktive Gesamt-PDF-Abnahme.

Kumulative Nutzeruploadliste `_manual/angebots-pdf-zahlungsbedingungen-upload.json` (19 Laufzeitdateien). Offene Punkte/Abschlusskriterien in `_manual/angebots-pdf-bestandsvergleich.md`: insbesondere Listensymbole/-größen, zentrale Ersatzbriefpapierentscheidung, expliziter nativer Notmodus, gesonderte Kooperations-PDFs und vollständige produktive PDF-/Versandabnahme. Die Zahlungsinhalte sind lokal angeschlossen; die Angebotsumstellung insgesamt bleibt offen.


### 05.10.2026 – WeMail: Design des aktiven Arbeitsmandanten bereitgestellt

Nutzerpräzisierung umgesetzt: Die WeMail-Eingangsseite verwendet die vorhandenen Designwerte des aktiven, aktuell berechtigten Arbeitsmandanten, beispielsweise Global Mind. Gemeinsamen Designkontext und Button-/Farbwerte angebunden, geschützte mandantenbezogene Logoausgabe ergänzt und beide WeMail-Stylesheets mit Inhalts-Hash versioniert. Layout, Navigation und Mailabläufe erhalten; keine Postfach-/Datenumstellung und keine neue Migration. Die getrennte Dashboard-Designvorschau wird nicht automatisch übernommen.

Isolierte MariaDB-Integration und sieben bestehende gezielte Regressionen, PHP-Syntax, Klassenimporte und Design-System-Audit bestanden. Desktop/Mobil sowie leerer Zustand, Fehler und lange Inhalte lokal visuell verglichen; Geometrie unverändert. Bestehende mobile Kopfüberlappung, überbreite Desktop-Aktionsleiste und unveränderte Grafikwarnungen dokumentiert. Fachfremde Alt-Testfehler bleiben gesondert ausgewiesen. Sechs bestehende Laufzeitdateien erneut lesend mit dem Server abgeglichen; parallele Projektänderungen erhalten. Acht Laufzeitdateien mit Uploadmanifest liegen im normalen Projektordner bereit. Kein Upload, keine Aktivierung und keine produktive Abnahme erfolgt. Übergabe, Prüfgrenzen und Rückweg: `_manual/wemail-mandantendesign.md`; konkrete Uploadliste: `_manual/wemail-mandantendesign-upload.json`.

Offen: Nutzerupload und anschließende lesende Desktop-/Mobilabnahme im tatsächlich aktiven Mandanten einschließlich normalem Neuladen und Prüfung der ausgelieferten Asset-Versionen. Erst danach ist die produktive Darstellung abgenommen.


### 05.10.2026 – Angebote: Listensymbol und Größen lokal abgesichert

Nutzerentscheidung: zentrales Wenzel-Icon samt bestehendem öffentlichen Logo-Rückfall ausschließlich für Wenzel; andere Mandanten behalten eigenes Design. Allgemeine/Bedingungsgröße und vorhandene Listenkomponente aus erfasstem Stand; Bildbytes mandantengebunden, ohne globale Nachladung beim Rendern. 42 PDF-Testläufe und vollständiger isolierter MariaDB-Workflow bestanden, acht synthetische Seitenpaare pixelgleich. Nutzeruploadliste `_manual/angebots-pdf-listen-upload.json` (20 kumulative Laufzeitdateien; sechs Deltadateien). Kein Upload durch Agenten, keine Migration/Aktivierung oder Änderung historischer PDFs.

Offen: tatsächliche Symbole im Zielsystem und operative Gesamt-PDF-/Versandabnahme; Fehlerfall defekter registrierter Symboldateien; separate Entscheidung zu zentralem Ersatzbriefpapier; nativer Notmodus und Kooperations-PDF. Abschlusskriterien unter `_manual/angebots-pdf-bestandsvergleich.md`. Keine Gesamtfertigmeldung für Angebote.


### 05.10.2026 – Angebote: Textfluss und lange Einleitungen lokal verglichen

Fehlende bestehende Haupt-/Nachtextklassen und Absatz-Ausrichtung im Mandantenkomponisten wiederhergestellt, einschließlich Matrix-Freitexten. Gemeinsame vorhandene PDF-Komponenten; keine neue Gestaltung oder Datenänderung. 35 PDF-Testprogramme, elf vollständige synthetische Dokumentvarianten und 33 pixelgleiche Seitenpaare bestanden. Drei produktive Quellen nur gelesen, ein Laufzeitdelta und ein Regressionstest im normalen Projektordner zum Nutzerupload bereitgestellt.

Aktuelles kumulatives Manifest `_manual/angebots-pdf-textfluss-upload.json` (weiterhin 20 Laufzeitdateien). Keine Migration/Aktivierung und kein Agenten-Upload. Produktive Abnahme offen; als Nächstes Gruppierungen und Mini-Tabellen im Freitext abgleichen. Gesamtumfang, Sonderfälle und Abschlusskriterien bleiben unter `_manual/angebots-pdf-bestandsvergleich.md` geführt.


### 05.10.2026 – Angebote: Mini-Tabellen und Logistikgruppen lokal wiederhergestellt

Bestehende gemeinsame Tabellen-/Abschnittsviews im autorisierten PDF-Stand angebunden, ohne neue Gestaltung oder Datenänderung. Signaturgrenzen, Gruppen-/Kindumbrüche, Inhaltsverzeichnis und eigenständige Bausteine erhalten. 40 Programme sowie 41 Fachvarianten bestanden; einschließlich zwei Basisfällen 155 pixelgleiche vollständige PDF-Seitenpaare. Produktiven Stand nur gelesen.

Vier Laufzeitdateien dieses Deltas samt Tests und Unterlagen im normalen Projektordner; kumulatives Manifest `_manual/angebots-pdf-minitabellen-gruppen-upload.json` mit 21 Dateien. Nutzerupload, keine Migration/Aktivierung und keine Änderung historischer Dokumente. Offen: Kontaktgruppen einschließlich Ersatzkontakten als nächster unabhängiger Vergleich, komplexe reale Angebots-/Versandabnahme und weitere in `_manual/angebots-pdf-bestandsvergleich.md` geführte Sonderfälle. Keine Gesamtfertigmeldung für Angebote.


### 05.10.2026 – Angebote: Kontaktgruppen lokal mit Bestand abgeglichen

Bestehende Firmen-/Personen-/Auftragskontaktviews an den autorisiert erfassten Mandantenstand angeschlossen. Ersatzabschnitte, entfernte/deaktivierte Kinder, Bereichsleitungen, Abteilungs-Auftragsmail, Lagerkontakt, Sichtbarkeit, Reihenfolge, Nummerierung und QR beibehalten. Keine Reparatur von Angebotsdaten, keine Änderung von Workflows oder Gestaltung. Endumbruch und bisherige 3,2-mm-Auftragslistenbilder erhalten.

24 vollständige Fachvarianten plus zwei Basisdokumente: 26 PDF-Paare, 68 pixelgleiche Seitenpaare. Native MariaDB-Prüfung mit schreibgeschützter Transaktion, paralleler Kontaktänderung und Mandantengrenzen sowie bestehende Workflowregression bestanden. Zehn produktive Deltadateien lesend abgeglichen. Zwölf Laufzeit-Deltadateien samt Tests/Dokumentation im normalen Projektordner; kumulatives Manifest `_manual/angebots-pdf-kontaktgruppen-upload.json` mit 28 Dateien. Nutzerupload; keine Migration/Aktivierung. Produktive Gesamt-PDF-/Versandabnahme, historische alleinstehende Kontaktkinder und weitere Sonderfälle bleiben gemäß `_manual/angebots-pdf-bestandsvergleich.md` offen.


### 05.10.2026 – Angebote: Frachtmatrix-Beschriftung im vollständigen PDF-Vergleich

Zusätzliche Matrixüberschrift/Währungszeile im vorbereiteten Mandantenrenderer entfernt, bestehendes Lademittelkürzel im autorisierten Angebotsstand erfasst. Vorhandene gemeinsame Matrixview, Preise, Workflows und historische Dokumente erhalten. Sechs synthetische Gesamtangebote mit zwei Matrizen, Leistungen, Zahlungsbedingungen und Kontakten: 35 Seitenpaare pixelgleich. 43 Testprogramme einschließlich nativer MariaDB-Erfassung und bestehender Workflowregression bestanden.

Drei Laufzeit-Deltadateien samt Tests/Unterlagen im normalen Projektordner; `_manual/angebots-pdf-frachtbeschriftung-upload.json` enthält 30 kumulative Dateien zum Nutzerupload. Keine Migration oder Aktivierung. PLZ-Zeilen, Quell-Tarifbeschriftungen und besondere Zeilensortierung/-modi ausdrücklich in der offenen PDF-Liste ergänzt; produktive Gesamt-PDF-/Versandabnahme bleibt offen. Kein Abschluss der gesamten Angebotsumstellung behauptet.


### 05.10.2026 – Angebote: PLZ und Tarifbeschriftungen lokal nachgewiesen

Bestehende PLZ-Auflösung einschließlich Zonenmodell-Rückfall, verknüpfte Tarifbeschriftungen und natürliche Reihenfolge mandantenbezogen erfasst. Gemeinsame vorhandene Views erhalten, gespeicherte Angebotspreise unverändert, kein Nachladen aktueller Daten beim Rendern. 14 vollständige synthetische Angebote/64 Seitenpaare pixelgleich; 50 Testprogramme inklusive nativer MariaDB-Erfassung, Freigaben/Widerruf und bestehender Workflowregression erfolgreich.

Fünf Laufzeit-Deltadateien samt Tests/Unterlagen im normalen Projektordner. `_manual/angebots-pdf-matrix-plz-upload.json` enthält 33 kumulative Dateien zum Nutzerupload, ohne Migration/Aktivierung. Reale historische Mehrdeutigkeiten, weitere Gesamt-PDF-/Anhangsfälle sowie produktive PDF-/Versandabnahme bleiben in der offenen PDF-Liste. Keine Fertigmeldung für die gesamte Angebotsumstellung.


### 06.10.2026 – Angebots-PDF: Lageplananhänge

Wenzel-Kartengröße und Farben im vorbereiteten Mandantenpfad auf den lesend belegten Bestand zurückgeführt; Karten-Unternehmensname unabhängig von der Empfänger-Niederlassung aus bereits erfasstem Kundenstand. Bestehende gemeinsame Kartendarstellung, Mandantengrenzen, Bildprüfungen und andere Mandantendesigns erhalten. Acht vollständige synthetische PDF-Paare mit 54 pixelgleichen Seitenpaaren, 48 Testprogramme und drei Syntaxprüfungen bestanden. Keine neue Datenbanklogik, keine Echtaktion.

Zwei geänderte Laufzeitdateien (`TenantOfferPdfMapPages` vor `TenantOfferPdfRenderer`) zum Nutzerupload im normalen Projektordner. Kumulativ `_manual/angebots-pdf-lageplaene-upload.json` mit 34 Dateien ersetzt die Matrix-/PLZ-Liste; vorherige Freigabepakete bleiben Voraussetzungen. Vor Upload die beiden Dateien sichern und aktuelle Serveränderungen abgleichen; Rückweg gemeinsam über diese Dateisicherung, ohne Daten-/Archivrestore. Keine Migration, Einstellungsschreibung oder Aktivierung. Reale Gesamt-PDFs, übrige Sonderfälle und operative PDF-/Versand-/Archivabnahme bleiben gemäß `_manual/angebots-pdf-bestandsvergleich.md` offen. Bereitstellung ist kein Nachweis eines Uploads oder einer produktiven Abnahme.


### 06.10.2026 – PDF-Dateinamen und Versand-/Archivbytes

Drei Laufzeitdateien erhalten die bestehende Benennung `angebot-<Angebotsnummer>.pdf` auch bei neu erzeugter Mandanten-PDF-Ausgabe und Kundenversand. Unveränderte gemeinsame Bereinigung, keine neue Fachbedingung, PDF-/Designänderung oder historische Datenkorrektur. Vier Serverdateien nur lesend hashgleich abgeglichen; vier Testprogramme einschließlich vollständiger isolierter MariaDB-Workflowregression und sechs Syntaxprüfungen bestanden. Regulärer und historischer Anhangsname sowie identische freigegebene/versendete/archivierte Bytes lokal nachgewiesen; keine Echtmail.

Kumulativ `_manual/angebots-pdf-versanddateiname-upload.json` mit 37 Laufzeitdateien ersetzt das Lageplanmanifest. Delta: `OfferPdfAttachmentService.php` zuerst, danach `TenantOfferPdfOutput.php` und `TenantOfferDelivery.php`. Vor Upload sichern und zwischenzeitliche Änderungen vergleichen; Rückweg über gesicherte Mandantenaufrufer vor dem gemeinsamen Helfer, ohne Daten-/Archivrestore. Dateien im Projektordner zum Nutzerupload; keine Migration oder Aktivierung. Absenderauswahl, Reply-To, CC/BCC und Versandkopien sind noch an den Bestand anzugleichen; vollständige produktive Versand-/Archivabnahme und getrennte Freigabedateinamen bleiben offen. Details und Abschlusskriterien in `_manual/angebots-pdf-bestandsvergleich.md`.


### 06.10.2026 – Direkte Global-Mind-Domain bestimmt den Arbeitsmandanten

Nutzerpräzisierung: Sowohl `wemail.global-mind.at` als auch `weconnect.global-mind.at` wählen Global Mind bereits durch den direkten Domainaufruf, ohne zusätzliche Auswahl. `wemail.wenzel-logistics.com` ist Wenzel zugeordnet. Lokal in den gemeinsamen Domain-/Arbeitsmandanten-/Loginservices umgesetzt und isoliert geprüft; alte Sitzungswerte/Formulare und aktuelle Berechtigungen berücksichtigt. Keine Änderung der gemeinsamen WeConnect-Auswahl, kanonischen URLs, Darstellung, Postfach-/Absenderregeln oder Betriebsfreigaben.

**Status:** Drei Laufzeitdateien im normalen Projektordner für den Nutzerupload; Manifest `_manual/wemail-domainzuordnung-upload.json`. Keine Migration, kein Upload, keine Aktivierung. **Offen:** Serververgleich vor Upload (initial identisch, abschließende Wiederholungen Timeout), DNS-/VHost-/TLS-Aufschaltung und Login-/OAuth-Prüfung. Live anonym: `weconnect.global-mind.at` 503, `wemail.global-mind.at` 403, Wenzel-WeMail DNS nicht auflösbar. Bestehende Global-Mind-Einrichtungssperre unverändert; Aufhebung erst nach der zugehörigen Betriebsfreigabe. **Abschlusskriterium:** Tatsächlich ausgelieferte direkte Domainaufrufe wählen nach zulässiger Anmeldung Global Mind, auch bei mehreren Mitgliedschaften; Fremdmandant und entzogene Berechtigung abgewiesen; Desktop/Mobil und normales Neuladen geprüft. Details und Rückweg in `_manual/32-mandantendomains.md`.


### 06.10.2026 – Angebotsversand: lokaler Backendstand, noch keine Bereitstellung

Persönliche Microsoft-Absenderpostfächer dürfen laut ausdrücklicher Nutzerentscheidung nur nach Freigabe für den jeweiligen WeConnect-Mandanten auswählbar sein. Keine automatische Übernahme aus Microsoft-Berechtigungen. Zuordnung, Verwaltung und Widerruf sind noch umzusetzen.

Isoliert vorbereitet: Graph statt unbeabsichtigtem PHP-Mail-Rückfall in fünf Angebotsversand-/Benachrichtigungswegen; optionale CC/BCC-/Antwortadresse im Kunden-PDF-Backend mit bestehendem Parser und kompatiblem Wiederholungsschutz. Sieben Testprogramme einschließlich vollständiger nativer MariaDB-Workflowregression und zehn Syntaxprüfungen bestanden; keine Echtmail. Laufzeitdateien bleiben bis zum aktuellen lesenden Serververgleich außerhalb des Uploadordners. Bisherige Uploadliste bleibt gültig. Keine vollständige Formular-/Absender-/Benutzerkopien-Parität, kein Upload und keine Aktivierung. Dateiliste, Nachweise und Abschlusskriterien: `_manual/angebotsversand-backend-pruefstand.md`.


### 06.10.2026 – Angebotsversand-Backend nach Serverabgleich bereitgestellt

Der zuvor isolierte Prüfstand ist jetzt im Projektordner bereitgestellt. Elf Produktivdateien ausschließlich lesend und vollständig hashgleich zur geprüften Ausgangsbasis verglichen (sechs bestehende Deltadateien, fünf Mailreferenzen). Sieben unveränderte, bereits getestete Laufzeitdateien und drei Tests übernommen; parallele Änderungen erhalten. Sieben Testprogramme einschließlich vollständiger MariaDB-Workflowregression und zehn Syntaxprüfungen gelten für genau diesen Stand. Keine erneute Fachprüfung unveränderter Dateien ohne Anlass; abschließender Paket-/Hashabgleich und Diff-Prüfung.

Aktuell `_manual/angebotsversand-backend-upload.json`: 43 kumulative Laufzeitdateien, sieben Deltadateien. Gemeinsame `TenantMailDelivery` und neue `TenantOfferMailEnvelope` vor Angebotsaufrufern; übrige PDF-Voraussetzungen gemäß Manifest. Nutzerupload, keine Migration/Aktivierung. Vor Upload sechs vorhandene Deltadateien sichern und spätere Serveränderungen prüfen. Rückweg Angebotsaufrufer vor gemeinsamem Transport; kein Daten-/Archivrestore. Persönliche Absender ausschließlich mit ausdrücklicher Mandantenfreigabe: Entscheidung dokumentiert, Verwaltung/Zuordnung noch offen. Vollständiges Versandformular, Antwortvorgaben, Benutzerkopien, weitere Versandarten und produktive Gesamtabnahme bleiben offen. Details: `_manual/angebotsversand-backend-pruefstand.md`.


## 06.10.2026 – Sämtliche Dateiablagen und Mailkopf-Logoauswahl

Ausdrücklich beauftragt: Logos, Uploads, Anhänge, erzeugte Dokumente und sämtliche weiteren Dateiablagen mandantengetrennt. Bisher gemeinsam genutzte Kundenlogos, Kontaktbilder und Dokumentvorlagen werden ausschließlich Wenzel zugeordnet; operative Dateien dem jeweiligen Vorgangsmandanten. Frühere Vorschläge gemeinsamer Stammdaten-Dateien sind keine Freigabe.

Mailkopf-Auswahl/Design-Markenmedien als erstes vollständiges Paket lokal implementiert und geprüft, zur Nutzerübertragung im regulären Projektordner bereitgestellt. Migration 386 und explizite, protokollierte Übernahme erforderlich. Keine Produktivübertragung, Aktivierung oder Abnahme behauptet. Andere Ablagen sind nicht dadurch abgeschlossen. Verbindliche offene Arbeitsliste mit Abschlusskriterien und Serverzugriffsblocker: [Dateiablagen-Auftrag](mandantenfaehigkeit/dateiablagen-auftrag-2026-10-06.md). Betrieb/Upload: `_manual/mailkopf-logoauswahl.md` und zugehöriges Manifest.


### 06.10.2026 – Dateiablagen: produktiver Abgleich nach SSH-Freigabe

Mailkopf-Paket inzwischen durch Nutzer hochgeladen: 19/19 Runtime-/Tool-/Migrationsdateien lesend hashgleich bestätigt; Migration 386 vorhanden. Übernahme weiterhin aus, da aktuelle Benutzer-ID 1 bereits die Live-Sysadminprüfung der Vorschau nicht erfüllt. Erforderlich ist ein bestehendes aktives globales Sysadmin-Konto; keine Berechtigung selbst vergeben und keine fremde Identität verwendet. Gesamt-Dateitrennung weiterhin offen. Produktive Lead-/Newsletterdaten haben noch keine Mandantenspalten; Angebote/Ausschreibungen und ihre geprüften Dateibelege sind Wenzel zugeordnet. Aggregierte Nachweise und offene Folgepakete unter `_docs/mandantenfaehigkeit/dateiablagen-auftrag-2026-10-06.md`.


## Lead-Auftrag – konsolidierter Übergabestand 06.10.2026

Benutzerentscheidungen: erlaubte Mandanten und Hauptmandant je Benutzer; Hauptmandant bei jeder Anmeldung. Historische Leads Wenzel, neue Leads nach ausdrücklichem Ursprung/Arbeitsmandant. Eigene Leads sichtbar, nicht berechtigte Angebots-/Ausschreibungsdaten geschützt. Global Mind über ausdrücklich zugeordnete Microsoft-Konten/Kalender/Postfächer; WeConnect für Termine, WeLead für übrige Leads/Wiedervorlagen. Firmenangaben/Logo und Berichtsbriefpapier aus dem Lead-Mandanten. Verbundene Unternehmensvorstellungen einbezogen; anderer interner Ansprechpartner verwendet Systemabsender mit eigener Signatur/Reply-To. Outlook-Namen passend zu Mandant/Kalender, Wenzel-Bestand erhalten.

Umsetzung und lokale Nachweise: `_manual/leads-mandanten-pruefstand.md`. Endgültige Migrationen 386–391; frühere Arbeitsnummern überholt. Exakter vorbereiteter Dateiumfang und sichere Einführungsgrenze: `_manual/leads-mandanten-upload.md`/`.json`. Kein Upload, keine produktive Migration/Aktivierung durch diesen Arbeitsstand. `TENANT_LEAD_WORKFLOWS` bleibt aus.

Offen vor Aktivierung: reale Microsoft-Altquellen belegen/übernehmen, produktive alte Prozesse und neue fremdmandantige Nebenwirkungen am Schaltpunkt absichern, Restbestände prüfen, Konfigurationen freigeben und tatsächlich ausgelieferte Oberflächen/Jobs abnehmen. Lokale Bestands-Mobilabweichungen ausdrücklich dokumentiert; keine ungefragte Neugestaltung. Kunden-Stammdaten bleiben gemäß erneut gelesenem Serverstand inline; die unabhängige Partialdatei wird nicht durch den Leadauftrag aktiviert.


### Lead-Einführung – Nachtrag 06.10.2026, 19:32 Uhr

147 bisher bereitgestellte Paketdateien auf dem Zielserver durch lesenden SFTP-Download und SHA-256 vollständig bestätigt. Schema 386–391 einschließlich Indexersetzungen abgeglichen; 850 unzugeordnete Leads ohne bereits fremdmandantige Angebots-/Elternbezüge. Gefundener utf8mb3-Standard in Microsoft-Tabellen durch additive Migration 392 lokal korrigiert und mit nativer Gesamtregression geprüft; im normalen Projektordner zum Nutzerupload bereitgestellt. 148 Dateien im aktualisierten Uploadmanifest. Offene Abschlusskriterien: 392 hochladen und kontrolliert anwenden, begrenzten Migrations-/Protokollierungsweg bei lückenhafter Althistorie klären, Wenzel-Bestand und historische Quellen zuordnen, Benutzer-/Kalenderkonfiguration, Abschluss alter Prozesse und vollständige Zielsystemabnahme. Kein produktiver Schreibzugriff oder Versand in dieser Fortsetzung.


### Lead-Einführung – begrenzter Schemaaufruf, 06.10.2026, 20:02 Uhr

Offenen technischen Migrationsweg durch `tools/lead-schema.php` mit fester Liste 386–392 geschlossen: lesende Vorschau, explizite Ausführung unter gemeinsamer Migrationssperre, keine fremde Migration/Baseline. Bestehende Regression und neue SQLite-/native MariaDB-Prüfungen bestanden. Ergänzung im Projektordner, Manifest jetzt 151 Upload-/63 Entwicklungsdateien. Upload der Ergänzungen fehlt laut aktuellem SFTP-Abgleich noch. Produktive Vorschau/Ausführung, Bestands-/Quellenzuordnung, Benutzerkonfiguration, Altprozessabschluss und vollständige Abnahme bleiben offen.


## Lead-Einführung – produktiver Schemalauf und Inventarkorrektur, 06.10.2026, 20:14 Uhr

Die sechs Ergänzungsdateien sind nach Nutzerupload per SFTP/SHA-256 identisch bestätigt. Die anschließende echte READ-ONLY-Vorschau zeigte ausschließlich 386–392. Nach ausdrücklicher Nutzerfreigabe wurde `tools/lead-schema.php --apply` mit PHP 8.5 auf dem Produktivserver ausgeführt: genau sieben erfolgreiche Migrationen, Batch 4, keine fremden Migrationen. Die anschließende lesende Vorschau ist leer. Alle sieben protokollierten Prüfsummen stimmen; sechs vorherige Historieneinträge unverändert. Vier Microsoft-Tabellen waren beim unmittelbaren Vorabvergleich bereits utf8mb4; der wiederholbare Lauf erhält ASCII-Hashspalten. Physische Tabellenstrukturen nach dem Lauf unverändert.

Vorher-/Nachher-Abgleich: fachliche Zeilenprüfsummen aller 15 betrachteten Tabellen identisch, weiterhin 850 unzugeordnete Leads (höchste beobachtete ID 852), leere Benutzerpräferenzen und Microsoft-Bindings, effektiver CLI-Schalter aus. Keine Lead-Zuordnung, Benutzerfreigabe, Quellenübernahme, Nachricht oder Aktivierung. Lokale Struktur-/Prüfsummensicherung ist **kein vollständiges Datenbackup**. Der erste Vorabversuch stoppte vor jedem Schreiben wegen zwischenzeitlicher Kalenderstatus-/ID-Zähleränderungen; nach Einordnung wurde gegen einen frischen Stand verglichen. Laufende Jobs wurden nicht angehalten. Dies belegt nicht den Abschluss alter PHP-Prozesse.

Die anschließende lesende Microsoft-Inventur deckte einen SQL-Kollationskonflikt zwischen `user_m365_connections` (`utf8mb4_unicode_ci`) und den Bindings (`utf8mb4_general_ci`) auf. Keine Inventurergebnisse als vollständig ausweisen. Isolierte Korrektur: Kontokennungen in `LeadLegacyMicrosoftInventory` über ihre Hexdarstellung bytegenau vergleichen, entsprechend der vorhandenen Kontoprüfung; keine Schemaänderung. Native Regression reproduziert den Fehler vorher, besteht nachher einschließlich unterschiedlicher Kollationen, exakter Identität, Bestands-/Quellenprüfungen und vollständiger Benutzer-/Kalenderregression. Zwei Syntaxprüfungen bestanden. Keine Oberflächenänderung.

Nach erneutem lesenden Serverabgleich und Sicherung im normalen Projektordner bereitgestellt: **nur `app/Services/LeadLegacyMicrosoftInventory.php` erneut hochladen**. Geänderter synthetischer Test unter `tests/support/lead_legacy_microsoft_inventory_cases.php` nicht auf den Webserver laden. Kein Agentenupload. Manifest weiterhin 151 Upload-/63 Entwicklungsdateien; der neue Inventarstand ist noch nicht produktiv geprüft. Nach Nutzerupload Inventur wiederholen. Bestandszuordnung, Herkunftsbelege, Benutzer-/Microsoft-Konfiguration, Altprozessabschluss und vollständige produktive Abnahme bleiben offen.


## Lead-Einführung – Wenzel-Bestand zugeordnet, 06.10.2026, 20:24–20:28 Uhr

Nutzerupload der Inventarkorrektur per SFTP/SHA-256 bestätigt; die tatsächliche Serverabfrage läuft nun ohne Kollationsfehler in READ-ONLY-Transaktion. Keine weitere Laufzeitdatei aus diesem Nachtrag hochzuladen.

Die bereits ausdrücklich vereinbarte Wenzel-Zuordnung wurde nach erneuter Bestandsprüfung produktiv durchgeführt: aktuelle Grenze ID 852, 850 unzugeordnete Leads, keine anders zugeordneten Datensätze oder fremdmandantigen Angebots-/Elternbezüge, keine Trigger auf Lead-/Eigentumsaudittabelle. Der unveränderte, getestete `LeadTenantOwnership`-Dienst wurde in neun kurzen Transaktionen (8 × 100, 1 × 50) ausgeführt, ohne Web-Bootstrap oder Microsoft-Zugriff. Vor jeder Charge Konflikte und fachliche Datenprüfsumme erneut geprüft, danach wiederum einschließlich Änderungszeitstempeln verglichen. Ergebnis: **850 Wenzel-Leads und 850 passende Eigentumsaudits; 0 unzugeordnete Leads innerhalb der Grenze, fachliche Inhalte/Zeitstempel unverändert.** Neue IDs oberhalb der erfassten Grenze werden nicht automatisch mit erfasst. Eine anschließende unabhängige lesende Abfrage bestätigt weiterhin 850 Wenzel-Leads bis ID 852.

Erneute historische Quelleninventur nach Zuordnung:

- 612 Leads mit Outlook-Objekt: bei 7 ist der Quellenbenutzer durch eine umgewandelte Inbox-Zeile belegt; bei 605 aus diesem Bestand nicht belegt. Ein belegter Benutzer allein ist noch kein bestätigtes historisches Microsoft-Konto.
- 51 Wiedervorlagen ohne belegten ursprünglichen Quellenbenutzer.
- 36 Inbox-Zeilen: 33 mit gespeichertem Quellenbenutzer, 3 mit nicht mehr vorhandenem Leadbezug. Keine Reparatur/Löschung dieser historischen Zeilen vorgenommen.
- Je 3 Sync-Zustände und Subscriptions mit gespeichertem Quellenbenutzer; 25 Mailimporte mit gespeichertem Quellenbenutzer. Alle weiterhin in Quellenpartition 0.
- Noch keine ausdrücklichen Microsoft-Bindings, daher keine Übernahmekandidaten. Konto-/Kalender-/Postfachherkunft bleibt separat nachzuweisen; keine Ableitung aus heutiger Verantwortlichkeit, E-Mail-Domain oder bloßem Kalendernamen.

Konfigurationsbestand: 20 Benutzer mit aktiven Mitgliedschaftseinträgen, darunter ein deaktiviertes Benutzerkonto; Mitgliedschaften ersetzen keine Kontoaktivität. Ein Benutzer hat Wenzel und Global Mind, die übrigen Mitgliedschaften betreffen Wenzel. Keine gespeicherten Hauptmandanten. Acht verbundene Microsoft-Konten vorhanden, aber keine expliziten Lead-Mandantenbindungen. Global Mind und WeCombi sind laut Mandantenregister noch nicht freigeschaltet. Zulässige Global-Mind-Benutzer und jeweilige Hauptmandanten beim Nutzer konkret angefragt; bis zur Antwort keine Rechte oder Benutzerkonfiguration geändert.

**Aktivierung bleibt offen:** effektiver CLI-Leadschalter unverändert aus, keine Microsoft-Quellen übernommen, kein Graph-Aufruf/Versand. Herkunftsklärung einschließlich drei verwaister Inbox-Bezüge, ausdrückliche Benutzer-/Konten-/Kalender-/Postfachkonfiguration, Betriebsfreigaben, Abschluss alter Prozesse und vollständige Zielsystemabnahme bleiben Abschlusskriterien. Kein pauschaler Datenbank-Restore; bestehende Zuordnungen/Audits bei weiteren Schritten erhalten. Lokale Nachweise unter `reconciliation/server-readback-20261006/` gehören nicht ins Uploadpaket. Die vier zuvor dokumentierten parallelen gemeinsamen Dateiänderungen bleiben separat zu berücksichtigen.


## Lead-Benutzerzuordnung – Nutzerentscheidung umgesetzt, 06.10.2026

Ausdrücklich benannt: Werner Moritz, Anja Gödl, Michael Pink und Justyna Kaltzin dürfen mit Global Mind arbeiten. Anschließend ausdrücklich bestätigt: bei allen vier Wenzel als Hauptmandant; bestehende Wenzel-Mitgliedschaft erhalten.

Über die vorhandene produktive Benutzerverwaltung in der bestehenden Sitzung „WeConnect Admin“ gespeichert (Benutzer-IDs 1, 5, 3, 6): zulässige Mandanten jeweils Wenzel und Global Mind, Hauptmandant Wenzel. Werner besaß beide Mitgliedschaften bereits; bei den anderen drei wurde Global Mind ergänzt. Bei allen vier das Formular nach erfolgreichem Speichern erneut geladen und ausgewählte Mandanten/Hauptmandant bestätigt. Keine Rollen-, Geräte-, Microsoft- oder globale Betriebsfreigabe angefordert/geändert; kein Identitätswechsel und keine Einladung ausgelöst. Keine Laufzeitdatei oder Darstellung geändert, kein weiterer Upload erforderlich.

Dieser Nachweis betrifft produktives Speichern/Neuladen der ausdrücklich beauftragten Benutzerzuordnung. Keine erzwungene Abmeldung oder Anmeldung als diese Benutzer zur Prüfung. Die vorausgewählte Anmeldung ist lokal durch vorhandene Regressionen abgesichert; eine neue reale Anmeldung dieser vier Benutzer wurde nicht durchgeführt. Hauptmandanten übriger Benutzer sind durch diese Entscheidung nicht festgelegt. Historische Quellenherkunft, ausdrückliche Microsoft-Konten-/Kalender-/Postfachbindung, Betriebsfreigaben und vollständige Lead-Aktivierungsabnahme bleiben separate offene Schritte.


## Lead-Microsoft-Zuordnung – verfügbare Wenzel-Kalender eingerichtet, 06.10.2026, 21:07 Uhr

Über die tatsächliche Benutzerverwaltung und den vorhandenen Microsoft-Metadatenabruf geprüft: Bei Werner Moritz, Michael Pink und Justyna Kaltzin ist jeweils ein eigenes verbundenes Wenzel-Konto mit den editierbaren Kalendern „Wenzel WeConnect“ und „Wenzel WeLead“ verfügbar. Diese drei Konten wurden jeweils ausdrücklich Wenzel zugeordnet, WeConnect für Termine und WeLead für übrige Leads/Wiedervorlagen. Je Benutzer gespeichert und nach erneutem Laden beide Kalender, das eigene Konto und Hauptmandant Wenzel bestätigt. Keine historische Quellenbindung dadurch verändert und kein Import-/Exportlauf gestartet. Nur Microsoft-Kalendermetadaten abgerufen, keine Kalender oder Termine erstellt/geändert und keine Nachricht versendet.

Bei Anja Gödl bietet das verbundene Konto nur den allgemeinen „Kalender“; kein passendes getrenntes Wenzel-Kalenderpaar. Bei allen vier Benutzern wurde kein zusätzliches verbundenes Global-Mind-Konto und im jeweils verfügbaren Konto weder „Global WeConnect“ noch „Gobal WeLead“ angeboten. Nutzerentscheidung angefragt: Global Mind über zusätzliche Konten oder Freigaben bestehender Konten; für Anja zwei eigene Wenzel-Kalender anlegen oder vorhandene freigegebene Kalender verwenden. Keine Konten/Anmeldedaten fingiert und keine Kalender ohne Antwort angelegt.

Postfachauswahl bewusst noch unzugeordnet: Werner und Justyna sehen persönliches Postfach plus `sales@wenzel-logistics.com`, Anja zusätzlich `sales.lidl@wenzel-logistics.com`, Michael sein persönliches Postfach. Dies ist eine Verfügbarkeitsliste, keine Freigabe zur automatischen Wahl einer Importquelle. Der vorhandene Bestandsimport wird durch diesen Konfigurationsschritt nicht aktiviert oder umgestellt.

Nachprüfung auf dem Server ausschließlich in READ-ONLY-Transaktion: alle 612 historischen Outlook-Leads und 51 Wiedervorlagen haben nun jeweils genau einen Kandidaten anhand der unveränderten Kalender-ID; ebenso 33 gültige Inbox-Zeilen, 3 Sync-Zustände und 3 Subscriptions. Das sind zusammen 702 Quellzustandszeilen, keine Anzahl verschiedener Termine. Die 3 verwaisten Inbox-Bezüge bleiben ohne Kandidaten, ebenso 25 Mailimporte ohne konfigurierte Postfachbindung. Weiterhin: bei 605 Leads und 51 Wiedervorlagen kein gesondert belegter ursprünglicher Quellenbenutzer aus Lead-/Inbox-Bezügen. Eindeutiger aktueller Kandidat ersetzt noch keinen bestätigten historischen Kontonachweis; keine automatische Quellenübernahme. Betriebsfreigaben und vollständige Aktivierungsabnahme unverändert offen. Keine neuen Laufzeitdateien, kein weiterer Upload erforderlich.


## Lead-Microsoft – Anjas Kalender angelegt, Zusatzkonto-Modus vorbereitet, 06.10.2026, 21:13 Uhr

Nutzerentscheidungen: Global Mind über separate persönliche Microsoft-Konten verbinden; für Anja zwei eigene Wenzel-Kalender anlegen. Die Kalender „Wenzel WeConnect“ und „Wenzel WeLead“ wurden im ausdrücklich bezeichneten bestehenden Anja-Konto mit dem vorhandenen Provisionierungsdienst angelegt und über Microsoft erneut gelesen. Nur zwei Kalender erstellt, keine Ereignisse oder Einladungen. Danach beide Kalender im bestehenden Benutzerformular Wenzel zugeordnet, gespeichert und nach erneutem Laden bestätigt. Nun besitzen **alle vier benannten Benutzer** je zwei ausdrückliche Wenzel-Kalenderbindungen; lesende Datenbanknachprüfung bestätigt acht Bindings und weiterhin keine übernommenen historischen Lead-Quellen. Effektiver CLI-Leadschalter aus.

Konkrete technische Lücke für zusätzliche Konten behoben: Der bisherige OAuth-Modus `calendar` ersetzt bei Rückkehr die alte Kalender-Standardverbindung und kann Wenzel-Kalender im neu verbundenen Konto provisionieren. Für separate Global-Mind-Konten ist jetzt der zusätzliche Modus `additional_calendar` vorbereitet. Er verwendet die bestehende angemeldete Verbindung, State-Prüfung und registrierte Callback-URL, fordert das vorhandene Kalenderprofil an, speichert das Konto ausschließlich beim aktuell angemeldeten Benutzer und kehrt zur vorhandenen Kontenübersicht zurück. Keine automatische Kalenderanlage, keine Übernahme des bisherigen Kalenderstandards, keine implizite Mandantenbindung. Bei einer Erneuerung bleiben Kalenderrechte zusätzlicher Konten erhalten; nur die bestehende Standardverbindung synchronisiert weiterhin den Legacy-Kalenderpfad.

Isoliert geprüft: tatsächlicher Controller-Connect/Callback mit SQLite-Testbestand und ausschließlich kontrolliertem HTTP-Transport, eigener zusätzlicher Konto-Datensatz, unveränderte Wenzel-Konto-/Legacy-/Mailstandarddaten, Kalenderrechte, Ablehnung ungültigen OAuth-State ohne Netzwerk oder Speicherung. Bestehende Verbindungsdienst- und OAuth-Strukturregressionen sowie vier Syntaxprüfungen bestanden. Zwei produktive Ausgangsdateien direkt vor Übernahme lesend per SFTP/SHA-256 abgeglichen. Keine neue Oberfläche, Beschriftung oder Route; bestehender deklarativer Login-Pfad erhält den zusätzlichen Modus.

Zum Nutzerupload im Projektordner bereitgestellt:

- `app/Services/M365ConnectionService.php`
- `app/Http/Controller/LeadMicrosoftOAuthController.php`

Zwei Testdateien sind lokal verfügbar und gehören nicht auf den Webserver. Keine Migration erforderlich. **Erst nach bestätigtem Upload beider Dateien** darf der zusätzliche Modus benutzt werden: Ein alter Controller würde den noch unbekannten Modus als normalen Kalender-Login behandeln. Vorgesehener Pfad nach Verifikation: `/system/leads/microsoft/connect?mode=additional_calendar`. Jeder Benutzer muss dabei in seinem eigenen WeConnect-Konto angemeldet sein und sein eigenes Global-Mind-Konto wählen; keine Verbindung aus der aktuellen Admin-Sitzung für andere Personen herstellen. Die Konten werden anschließend in der bestehenden Benutzerverwaltung ausdrücklich Global Mind samt Kalendern/Postfach zugeordnet. Im Zusatzkonto-Modus werden fehlende Global-Mind-Kalender nicht automatisch angelegt.

Weiterer konkreter Konfigurationspunkt: Der produktive Microsoft-Anmeldeendpunkt ist organisationsgebunden (`specific_tenant`), nicht `common`/`organizations`. Beim Nutzer ist deshalb angefragt, ob die separaten Global-Mind-Konten zur selben oder einer eigenen Microsoft-365-Organisation gehören. Keine Änderung der Entra-App, Anmeldegrenzen oder Secrets durchgeführt. Falls eine eigene Organisation erforderlich ist, muss deren geeigneter Anmelde-/Appfreigabeweg vor Nutzung geklärt werden. Produktiver Zusatzkonto-Login, Global-Mind-Kalender, Importpostfächer, historische Quellenbelege und vollständige Aktivierung weiterhin offen.


## Global-Mind-Anmeldung – Organisationszugehörigkeit bestätigt, 06.10.2026

Der Nutzer bestätigt: Die separaten Global-Mind-Konten gehören zur selben Microsoft-365-Organisation wie Wenzel. Die bestehende organisationsgebundene Anmeldung bleibt deshalb bestehen; kein Wechsel auf `common`/`organizations` und keine Änderung der Entra-App erforderlich allein aufgrund dieser Kontentrennung.

Erneuter lesender SFTP-Abgleich: Beide Zusatzkonto-Dateien (`LeadMicrosoftOAuthController.php`, `M365ConnectionService.php`) liegen noch exakt im vorherigen Serverstand vor. Die lokal bereitgestellten Dateien stimmen mit dem geprüften Paket überein. **Zusatzkonto-Modus noch nicht aufrufen:** Erst Nutzerupload beider Dateien und anschließenden Abgleich abschließen. Danach verbindet jeder der vier Benutzer sein eigenes Global-Mind-Konto aus seiner eigenen WeConnect-Sitzung. Die aktuelle Admin-Sitzung darf nicht für die persönlichen Verbindungen der anderen Benutzer verwendet werden. Keine Kontoverbindung, Aktivierung oder Konfigurationsänderung in dieser Nachprüfung.


## Zusätzliche Microsoft-Konten – Upload und Anmeldeweiterleitung bestätigt, 06.10.2026, 21:36 Uhr

Beide Zusatzkonto-Dateien nach Nutzerupload per SFTP/SHA-256 identisch zum getesteten Paket bestätigt. Der tatsächlich ausgelieferte Pfad `/system/leads/microsoft/connect?mode=additional_calendar` wurde in einer eigenen Browserregisterkarte bis zur Microsoft-Kontoauswahl geprüft: bestehende organisationsgebundene Authority, registrierter Callback `/admin/leads/microsoft/callback`, `prompt=select_account` und das erwartete Kalenderprofil einschließlich `Calendars.ReadWrite`. Keine Auswahl, kein Consent und kein Callback abgeschlossen; Registerkarte danach geschlossen. Die beim Aufruf vorhandene WeConnect-Sitzung gehörte dem Admin-Konto. Deshalb keine persönlichen Global-Mind-Verbindungen der vier Benutzer in dieser Sitzung herstellen.

Nächster erforderlicher Schritt durch die jeweiligen Kontoinhaber (Werner Moritz, Anja Gödl, Michael Pink, Justyna Kaltzin):

1. In einer eigenen WeConnect-Sitzung mit dem jeweiligen persönlichen Benutzer anmelden.
2. `/system/leads/microsoft/connect?mode=additional_calendar` öffnen.
3. Bei Microsoft „Anderes Konto verwenden“ wählen und das eigene separate Global-Mind-Konto anmelden. Die vom Nutzer bestätigte gemeinsame Microsoft-365-Organisation bleibt bestehen.
4. Nach erfolgreicher Rückkehr erscheint das Konto in der bestehenden Kontenübersicht. Danach das verbundene Konto in der Benutzerverwaltung ausdrücklich Global Mind samt „Global WeConnect“/„Gobal WeLead“ und gegebenenfalls dem freigegebenen Importpostfach zuordnen. Kalenderverfügbarkeit und IDs dann erneut prüfen, keine Namen/IDs erfinden.

Bereitstellung und Start der produktiven Weiterleitung sind damit bestätigt. Erfolgreiche persönliche Global-Mind-Anmeldungen, Callback/Speicherung, deren Kalenderzuordnung, Postfachauswahl, historische Quellenübernahme und Gesamtaktivierung bleiben offen. Kein weiterer Upload aus diesem Nachtrag. Keine neue Rolle, kein Konto im Namen eines anderen Benutzers verbunden, keine Nachricht oder Aktivierung.

### Lead-Nachtrag 07.10.2026 – Kalender laden / Zuordnung speichern

Werner bestätigt die Auswahl des bestehenden Wenzel-Kontos im Global-Mind-Bereich. Der produktive Katalog liefert erfolgreich nur dessen drei Kalender und zwei Wenzel-Postfächer. Keine zusätzliche Global-Mind-Verbindung damit nachgewiesen. Die gemeldete fehlende Speicherung ist noch zu unterscheiden: nur Laden oder anschließendes Speichern; dieselben Wenzel-Kalender werden für Global Mind vom bestehenden Mandantenschutz abgelehnt. Korrektur der fehlenden Laderückmeldung lokal geprüft und als einzelne JS-Datei bereitgestellt. Offen: Nutzerupload, produktive Klick-/Desktop-/Mobilprüfung bei wieder verfügbarer Browserverbindung, Klärung des konkreten Speicherversuchs sowie eigene Global-Mind-Quellen und Aktivierungsabnahme.

### 07.10.2026 – Ein Mandantenpostfach für Kalender und Mailimport

Nutzerpräzisierung umgesetzt: ein ausgewähltes eigenes/freigegebenes Postfach für Kalender und Mailimport; dasselbe Postfach einschließlich Alias/delegiertem Zugriff darf nicht einem zweiten Mandanten dienen. Fehlende Mandantenkalender werden über den vorhandenen Ladebutton angelegt, vorhandene wiederverwendet. Termine, Wiedervorlagen und Import führen den gespeicherten Eigentümerpostfach-Kontext mit; kein Ersatz im persönlichen Kalender. Shared-Kalender verwenden den vorhandenen Abrufjob statt nicht unterstützter delegierter Subscriptions. Der bestätigte Werner-Speicherfehler war die doppelte Wenzel-Quellenzuordnung.

Abgegrenztes Paket im normalen Projektordner: `leads-postfach-kalender-upload.json`, Ablauf/Nachweise in `leads-postfach-kalender.md`. Neue additive Migration 394 nur über begrenztes CLI; nicht produktiv ausgeführt. PHP/JS-, OAuth- und synthetische MariaDB-Prüfungen bestanden. Produktiver Ausgang von 15 betroffenen Laufzeitdateien bestätigt; neuer Upload sowie produktive Desktop-/Mobil-/Klick-/Speicherabnahme offen (Browser nicht verbunden). Kein echtes Postfach/kein echter Kalender angelegt, keine Aktivierung.

### Migration 394 – produktiv ausgeführt und nachgelesen, 07.10.2026, 10:43–10:47 Uhr

Nach ausdrücklicher Nutzerfreigabe „Ja, ausschließlich Migration 394 ausführen“ wurde um 10:43:49 Uhr ausschließlich `394_lead_microsoft_mailbox_ownership.sql` über `tools/lead-mailbox-schema.php --apply` ausgeführt (Batch 5). Unmittelbar davor SQL-/Werkzeug-/Runner-Prüfsummen, drei leere Tabellen und deren Strukturen erneut abgeglichen. Der wiederholbare Lauf hat die bereits vorhandenen Tabellen unverändert erhalten und genau den fehlenden Migrationseintrag ergänzt; Migration 393 und andere Migrationen wurden nicht ausgeführt.

Vorher-/Nachher-Prüfsummen der zwölf betrachteten operativen Tabellen identisch: Leads, Outlook-Eingang, Wiedervorlagen, Synchronisationsstände, Subscriptions, Mailimporte, Microsoft-Bindings/-Defaults/-Quellen/-Audit sowie Benutzer-Mandantenmitgliedschaften und Hauptmandanten. Alte Migrationshistorie unverändert. Unabhängige lesende Nachprüfung um 10:47 Uhr bestätigt den Eintrag mit der Paketprüfsumme und eine leere begrenzte Migrationsvorschau; alle drei neuen Tabellen weiterhin leer. CLI-Leadschalter weiterhin aus. Keine Kalender-/Postfachanlage, Quellenübernahme, Nachricht oder Aktivierung durch diesen Schritt.

Die 19 Paketdateien waren zuvor vollständig auf dem Server bestätigt. Offen bleiben ein tatsächlich verfügbares und ausdrücklich gewähltes eigenes/freigegebenes Global-Mind-Postfach, dessen Microsoft-/Exchange-Rechte sowie produktive Kalenderanlage und Formular-/Asset-/Desktop-/Mobilabnahme. Browserzugriff weiterhin nicht verfügbar; keine vollständige Produktivabnahme behauptet. Die übrigen Herkunfts- und Aktivierungsbedingungen der Lead-Umstellung bleiben bestehen.



## Kontaktpflege – 07.10.2026, lokale Vorbereitung

Nutzerentscheidungen: Abteilungen global; Ansprechpartner einschließlich E-Mail, Telefon, Funktion und Signatur pro Mandant; Bereichsleitung und Auftragsmail mandantenbezogen. Gemeinsame Mandantenleiste auf drei Seiten, Editor.js mit Variablen und Aufteilung Abteilungen/Auftragsmail ausdrücklich genehmigt. Umsetzung und lokale Prüfungen im abgegrenzten Paket; Anleitung `_manual/mandanten-kontaktpflege.md`.

Offene Arbeit: Nutzerupload laut Manifest, vollständigen Serverstand und das Ende noch alter PHP-Anfragen prüfen, Migration 395 und wiederholbare Übernahme, Aktivierung erst nach Kompatibilitätsnachweis; anschließend ausgelieferte Formulare und Angebots-/PDF-Kontaktwege auf Desktop/Mobil abnehmen. Keine Produktivaktivierung oder operative Teständerung im Rahmen der lokalen Vorbereitung. Bekannter unveränderter Signatur-Routentest und visuelle Nachweisgrenzen sind im Handbuch dokumentiert.


### Kontaktpflege – produktiv aktiviert, 07.10.2026, 11:08:41 Uhr

Nutzerupload aller 49 Dateien identisch bestätigt. Ausschließlich additive Migration 395 protokolliert (11:07:14), freigegebene lokale Sicherung erstellt, 48 Profile und vorhandene Wenzel-Mail-/Leiterzuordnungen übernommen. Aktivierung atomar mit erneuter Bestandsübernahme; keine Änderung der ursprünglichen Kontakttabellen, keine Öffnung weiterer Angebots-/Mandantenbetriebsfreigaben. Desktop-/Mobilansichten, Mandantenleiste, Editor.js/Variablen, Auftragsmail- und Leiter-Livesuche im Zielsystem lesend geprüft; Inhalts-Hashes der Assets bestätigt. Keine produktiven Schreib-/Versandtests.

Offene Arbeit präzisiert: PDF-Gesamtabnahme über den freigegebenen Angebotsweg (CLI-Test durch bestehende Betriebsfreigabe gesperrt); bestehender Wenzel-Leertext, doppelte Bereichsleiterbeschriftung und überlagernde Hilfetexte bei Foto-/Unterschriftvorschauen nicht umgestaltet. Mobile Dialog-Screenshotprüfung nur eingeschränkt, Bedienung und DOM-Position bestätigt. Details und Sicherungspfad in `_manual/mandanten-kontaktpflege.md`. Lokale synthetische Schreib-/Rechte-/PDF-Regressionen bestanden. Kein weiterer Laufzeit-Upload für diesen Statusnachtrag.


### Kontaktpflege – Abnahmebedingungen präzisiert, 07.10.2026

Ausgelieferter PDF-Code und Betriebsschalter lesend bestätigt: regulärer PDF-Weg bleibt `OfferPdfService`; vorheriger CLI-Versuch betraf die ausgeschaltete neue PDF-Strecke. Der Nutzer wählte WEL26-00406 als ausdrücklich freigegebenen Testfall einschließlich bestehender technischer Kontaktbaustein-Schreibnebenwirkungen. Einmal „PDF öffnen“ ausgeführt, alle vier Seiten visuell geprüft: Kontaktanzeige auf Deckblatt und Kontaktseite ohne Überlagerungen. Fachlicher Vorher-/Nachher-Abgleich einschließlich Preisen, Status, Kontaktzuordnungen und Dokumenten identisch; keine Nachricht oder Freigabe ausgelöst.

Offen: Auf Seite 3 sichtbarer unaufgelöster Platzhalter `{offer.customer_payment_terms}`; Ursache und gezielte Behebung separat klären, danach diesen Zustand prüfen. Keine fehlerfreie PDF-Gesamtabnahme, keine Abnahme einer befüllten Auftragsmail-Ausgabe oder weiterer Angebotsvarianten. Ebenfalls ausstehend: ausdrückliche Freigabe der drei abgegrenzten Anzeigeanpassungen (neutraler Leertext, einfache Bereichsleiterbeschriftung, überlagerungsfreie Bildvorschauen), anschließend isolierte Umsetzung, Nutzerupload und produktive Desktop-/Mobilprüfung. Keine neuen Laufzeitdateien in diesem Nachtrag. Mobiler Variablendialog lokal vollständig sichtbar; keine globale Editoränderung veranlasst.

### Kontaktpflege – Anzeigenachtrag bereitgestellt, 07.10.2026

Nutzerauftrag „weiter“ zu den angekündigten drei Korrekturen umgesetzt. Fünf Dateien im Projektordner, Manifest `_manual/mandanten-kontaktpflege-anzeige-upload.json`; lokal Syntax, Verantwortlichkeitsregression, Design-System-Audit und Desktop-/Mobilansichten inklusive Bildvorschauen und Auswahlwechsel/Speichern/Wiederladen geprüft. Offen: Nutzerupload, danach produktive Asset- und Sichtprüfung. Keine Migration/Aktivierung erforderlich.

### Zahlungsbedingungen – Erweiterungsauftrag 07.10.2026

Nutzerentscheidung: „Die Zahlungsbedingungen sind mandantenfähig aufzubauen“. Globale Ersatzauflösung nicht beauftragt. Produktive Fehlerursache am freigegebenen Angebot WEL26-00406 lesend bestätigt: Mandant 1 vorhanden, `customer_tenant_relations` fehlt; der Resolver fängt den Tabellenfehler ab und lässt die Variable sichtbar. Mandanten-Standardwerte sind vorhanden, die kundenspezifischen Profile bislang nur im lokalen Kundenpilot vorbereitet. Produktive Kundenbearbeitung → Finanzen → Zahlungsbedingungen lesend aufgenommen: Nettofrist, Fakturenlauf, mehrstufiger Skonto; keine Mandantenleiste in diesem Bereich. Zustimmung für die konkrete Ergänzung der gemeinsamen Mandantenleiste und Kennzeichnung in der Kundendetailansicht angefragt. Datenmodell, sichere Wenzel-Bestandsübernahme, alle Zahlungsbedingungen-Leser/Schreiber und Angebots-PDF gemeinsam behandeln; keine pauschale Aktivierung des Kunden-/Angebotspiloten. Historische PDFs/Angebote erhalten. Noch keine Zahlungsbedingungen-Laufzeitänderung, Migration oder Aktivierung ausgeführt.

Produktivaufnahme Zahlungsbedingungen ergänzt: acht beteiligte Controller-/Service-/View-Dateien identisch zum Projektstand, 718 gemeinsame Kunden ohne `customers.tenant_id`, keine bisherigen Skontostufen, eine Zeile `tenant_customer_defaults`. `customer_tenant_relations`, `customer_tenant_discount_tiers` und `customer_tenant_audit` fehlen. Die lokale Gesamtmigration `tools/local-test/tenant-customer-relations.sql` darf dafür nicht unverändert ausgeführt werden: Sie setzt die fehlende Kunden-Mandantenspalte voraus und ändert zusätzlich fünf operative Fremdschlüssel. Nächster begrenzter Schritt: kompatibles additives Schema und wiederholbare Wenzel-Übernahme der Zahlungsbedingungen, mandantengebundene Pflege/Anzeige samt Formularbindung und Paralleländerungsschutz; PDF nur aus dem Angebotsmandanten. Die angefragte UI-Entscheidung bleibt offen. Nachweis im isolierten Arbeitsverzeichnis `payment-baseline-check.json`; keine Kundendaten exportiert.


### Zahlungsbedingungen – Umsetzung zum Nutzerupload bereitgestellt, 07.10.2026

Das nach der konkreten UI-Rückfrage erteilte „weiter“ genehmigt die gemeinsame Mandantenleiste bei den Zahlungsbedingungen und die Kennzeichnung in der Kundendetailanzeige. Dieser abgegrenzte Umfang ist isoliert umgesetzt und geprüft. Die vorherige offene UI-Frage ist damit erledigt; keine erneute allgemeine Freigabeschleife.

17 Laufzeit-/Tool-/Migrationsdateien im normalen Projektordner laut `_manual/mandanten-zahlungsbedingungen-upload.json`. Neun Bestandsdateien vor Bereitstellung erneut identisch zum Produktivstand bestätigt; acht neue Pfade noch nicht auf dem Server vorhanden. Parallele Änderungen erhalten. Nettofrist, Fakturenlauf und Skontostaffeln werden in der kanonischen Mandantenbeziehung gepflegt, andere Kundenfelder bleiben erhalten. Migration 396 ist additiv, ohne operative Fremdschlüsseländerungen; Übernahme nur für Wenzel, atomare separate Aktivierung ohne Angebots-/Kundenpilot-Freigabe. Vorbereitete Tabellen allein ändern den Zahlungsresolver nicht auf einen unvollständigen Datenstand.

Lokal: native synthetische MariaDB einschließlich wiederholter Übernahme, 718 Kunden, Zwischenänderungen/Neuanlagen, zweiter Verbindung, Sysadmin/Normalbenutzer/Sperre/Rollenentzug, manipulierten/alten/veralteten/abgelaufenen Formularen und Auditrollback; tatsächlicher Kundenformular-Service mit Anlage/Bearbeitung und Konflikt-Eingabeerhalt; bestehende sowie neue Zahlungs-/PDF-Regressionen. Desktop 1440 und Mobil 390 mit echten Formular-/Finanzdetail-Views, Skontostufen, Mandantenwechsel/Abbruch, anderen ungespeicherten Kundeneingaben, lokalem Speichern/Neuladen und Fehlermeldungen geprüft. Bestehende Formular-Browserregression auf vier Breiten/fünf Zuständen und Design-System-Audit bestanden. Bekannter bereits vorher überholter UID-Textsuchtest ist im Handbuch abgegrenzt.

**Offene Arbeit / Abschlusskriterien:** Nutzerupload aller 17 Dateien; vollständigen ausgelieferten Stand und Ende alter PHP-Anfragen nachweisen; konkrete Zahlungsdaten-Sicherung; ausschließlich Migration 396; aktuelle Wenzel-Übernahme/Parität und anschließende Aktivierung; produktive Desktop-/Mobil-/Asset-Abnahme; ausdrücklich autorisierte PDF-Nachprüfung. WEL26-00406 wurde für dieses Zahlungspaket nicht erneut geöffnet. Keine produktive Zahlungsdatenänderung, Migration oder Aktivierung durch die lokale Bereitstellung. Anleitung, Rückweg und Grenzen: `_manual/mandanten-zahlungsbedingungen.md`. Der fünf Dateien umfassende Kontakt-Anzeigenachtrag bleibt ein separates noch produktiv abzunehmendes Paket.


### Kontakt-/Zahlungsbedingungen – ausgelieferten Stand geprüft, 07.10.2026

Kontakt-Anzeigenachtrag: 5/5 Serverdateien identisch; Bildvorschauen unter den Hilfetexten und einfache Bereichsleiterbeschriftung produktiv auf Desktop/Mobil bestätigt, Feldkanten/Höhen und neue Asset-Hashes nach normalem Neuladen geprüft. Keine produktiven Speicheraktionen. Leerer Mandant im aktuellen Sitzungskontext nicht nochmals erreichbar; lokal bereits geprüft. Details und Grenzen in `_manual/mandanten-kontaktpflege.md`.

Zahlungsbedingungen: Serverabgleich 14:14 Uhr mit 0/17 übereinstimmenden Paketdateien. Nächster notwendiger Schritt bleibt der Nutzerupload laut `_manual/mandanten-zahlungsbedingungen-upload.json`; keine Migration oder Aktivierung begonnen. Vorherige Abschlusskriterien für Sicherung, Übernahme, Aktivierung und produktive UI-/PDF-Abnahme bleiben bestehen.


## 09.10.2026 – Bausteinreihenfolge innerhalb von Leistungsgruppen

Nutzerauftrag: Die zentrale Reihenfolge gilt auch innerhalb der Gruppe. Gemeinsame Strukturprojektion und PDF-Kinderauswahl korrigiert; 13 PHP-Regressionen, isolierter Desktop-/Mobil- und PDF-Vergleich bestanden. Zwei Laufzeitdateien zum Nutzerupload bereitgestellt, keine Migration. Offene Abnahme: Nutzerupload und danach tatsächliche Reihenfolge/Nummerierung und PDF im Zielsystem, einschließlich Desktop/Mobil. Abschlusskriterium für Angebot 658: Tauschgebühren vor LVS innerhalb Lagerlogistik. Prüfgrenzen und Paket: `_manual/angebotsgruppen-strukturreihenfolge.md` und `-upload.json`.

## Ergänzung 09.10.2026 – Automatische Postfachwahl

- Auftrag umgesetzt und lokal geprüft: passende persönliche Mandantenadresse zuerst, danach Mandanten-Systemadresse; explizite andere zulässige Auswahl erhalten. Gemeinsame Auswahlregel ohne zusätzliche Postfachfreigaben, Datenmigration oder UI-Umbau.
- Bereitstellung: fünf PHP-Dateien im normalen Projektordner; begrenzter Umfang in `_manual/mandanten-postfach-vorbelegung-upload.json`, Prüfnachweise und Rückweg in `_manual/mandanten-postfach-vorbelegung.md`.
- **Offen: Nutzerupload und produktive lesende Abnahme.** Abschlusskriterium: Nach Upload den normal neu geladenen Angebots-/Lead-Versanddialog im passenden Mandanten kontrollieren, mit persönlicher Adresse bzw. Systemfallback; manuelle zulässige Auswahl erhalten. Kein Echtversand allein zur Prüfung und keine Änderung bestehender Versandnachweise.


## 13.10.2026 – OP-008: Leistungsgruppen-Dialoganbindung

Lokal geprüfter neuer Mandantencontroller und autorisierte Formularmomentaufnahme für die bestehenden Leistungsgruppen-Dialoge bereitgestellt. Signierter Benutzer/Mandant/Arbeitsbereich/Angebot/Revision, CSRF, aktuelle Rechte und vorhandene Sperren; neun aktuelle Aktionen einschließlich Pfeilsortierung. 42 Controllerfälle, sieben native Dialogreferenzen, echte Speicherung mit erneutem Laden und Replay-/Rechteentzug, zehn unveränderte Legacy-Ausgaben sowie 20 pixelgleiche Desktop-/Mobilzustände bestanden. Fünf Laufzeitdateien, keine Routenumschaltung/Migration/Aktivierung durch dieses Paket.

**Offener Abschluss:** sämtliche Formular-/Linkeinstiege der vollständigen Angebotsübersicht einschließlich Ziehen, Wiederherstellen, Vorlagen, Einzelbausteinen und Pfeilen signiert anbinden; offene alte Formulare/Sitzungen und Signaturablauf ohne Eingabeverlust prüfen; dann zusammenhängende deklarative Routenanbindung und Zielsystem-/Fachabnahme. Bestehender Legacy-Controller bleibt eingetragen. Übergabe: `_manual/angebotsdetail-leistungsgruppen-formulare.md`; Nachweise: `_docs/mandantenfaehigkeit/angebotsdetail-leistungsgruppen-formulare-2026-10-13.json`.


## 13.10.2026 – OP-008: Leistungsgruppen-Einstiege der Übersicht

Optionalen gemeinsamen Formularbezug in die vorhandene Angebotsübersicht eingebaut: Ziehen, Wiederherstellen, Sortierpfeile, Vorlagen- und Einzelbausteinladen sowie mandantengenaue Dialog-/Tastaturlinks. Vier Legacy-Zustände bytegleich; 35 gerenderte Formulare, tatsächliche Browserübermittlung, native Speicherung mit erneutem Laden und Rechte-/Replayprüfung bestanden. Acht Desktop-/Mobilzustände und drei mobile Aktionsflächen unverändert (elf pixelgleiche Bildpaare). Fünf Laufzeitdateien bereitgestellt, keine Routenumschaltung/Migration/Aktivierung.

**Nächster offener Abschluss:** vollständiger Mandantenaufrufer muss den Kontext aus autorisierter Detailmomentaufnahme und verifiziertem Arbeitsbereich übergeben. Alte unsignierte und abgelaufene Formulare/Sitzungen benötigen vor Umschaltung einen geprüften Übergang ohne Eingabeverlust. Der separate Bestandspfad `/system/offers/remove-block` für alte Logistikgruppenüberschriften bleibt ebenfalls offen; keine stillschweigende Umdeutung oder zusätzliche Bestätigung eingebaut. Zwei vorausgehende Mandantenklassen waren beim lesenden Serverabruf nicht verfügbar: Vorgängerpaket weiterhin ausdrückliche Uploadvoraussetzung. Produktive Zielsystem-/Fachabnahme offen. Details: `_manual/angebotsdetail-leistungsgruppen-uebersicht.md`.


## 13.10.2026 – OP-008: bestätigter Übergang offener Gruppenformulare

Nutzerentscheidung „Automatisch nach erneuter Prüfung übernehmen“ umgesetzt: unsigned Altformulare und authentisch abgelaufene Gruppensignaturen im vorbereiteten Controller nach aktuellen Kontext-/Zugriffsprüfungen an den transaktionalen Schreibdienst übergeben; ursprüngliche Revision bleibt bindend. Keine Lockerung des allgemeinen Signaturprüfers. Fehlerhafte Eingaben in bestehendem Dialog bzw. vorhandener Übersichts-Auswahl erhalten, sitzungsbezogen und ohne automatischen Wiederholungsversuch; nicht mehr verfügbare Ziele ausdrücklich angezeigt und nativ abgewiesen.

65 Controllerfälle, native Alt-/Ablaufformular-Speicherung mit erneutem Laden und Rechte-/Versionsgrenzen, unveränderte Legacy-Ausgaben sowie 30 Desktop-/Mobil-Bildpaare geprüft. Sechs Laufzeitdateien im Projektordner zum Nutzerupload; kein Upload, keine Migration, Route oder Aktivierung. Die fünf bisherigen Paketdateien waren beim erneuten Serverabruf vorhanden und unverändert. Offener Abschluss: vollständiger autorisierter Detailaufrufer, separater remove-block-Bestandspfad samt Struktur-/Protokollierungsnebenwirkungen, zusammenhängende Routenanbindung und Zielsystem-/Fachabnahme. Details: `_manual/angebotsdetail-leistungsgruppen-uebergang.md`.


## 13.10.2026 – OP-008: alte Leistungsgruppen, vollständiger Backend-Entfernungszweig

Bestehenden Zweig für alte Logistiküberschriften mit zugeordneten Kindern intern mandantenbezogen vorbereitet: Kinder lösen, Überschrift deaktivieren, bedingten Kontaktmarker erhalten, automatische Struktur und beide Ereignisse gemeinsam atomar speichern. Sieben exakte native Bestandsvergleiche, Rechte-/Versions-/Sysadmin-Grenzen, vier Fehlerfälle und echte AuditedPDO-Protokollierung mit Rollback bestanden. Sechs lokale Desktop-/Mobilpaare der Bausteinsektion pixelgleich; Darstellung unverändert. Zwei Laufzeitdateien im Projektordner bereitgestellt, kein Upload/keine Route/Aktivierung.

**Offener Abschluss:** allgemeine Bausteinentfernung und Überschriften ohne zugeordnete Kinder, autorisierter HTTP-/Linkaufrufer mit Übergang offener Seiten, vollständige Detailansicht, deklarative Routenumschaltung und produktive Zielsystem-/Fachabnahme. Dieses Paket schließt ausschließlich den zugeordneten Altgruppen-Zweig auf Backendebene. Details: `_manual/angebotsdetail-altgruppen-entfernen.md`.


## 13.10.2026 – OP-008: allgemeine Bausteinentfernung, drei Backendzweige

Normalen Entfernen-Zweig einschließlich Kontaktmarker, automatischer Struktur und Entfernungsprotokoll intern mandantenbezogen ergänzt; Altgruppen mit Kindern an den geprüften Gruppendienst, verwaltete Gruppen unverändert an ihren Löschdialog. Gemeinsame Folgeschritte atomar, neue globale Katalog-/Schemaschreibzugriffe ausgeschlossen. 15 exakte native Bestandsvergleiche, fünf Fehlerfälle, drei Zweitverbindungsfälle, bestehende Altgruppen-/Angebotsregressionen und acht pixelgleiche Desktop-/Mobilpaare bestanden. Drei Laufzeitdateien im Projektordner bereitgestellt; kein Upload/keine Route/Aktivierung.

**Nächster offener Abschluss:** autorisierter HTTP-/Linkaufrufer und Übergang bereits geöffneter Seiten, vollständige Detailansicht, deklarative Routenumschaltung und produktive Zielsystem-/Fachabnahme. Bestehende Entfernen-Links enthalten keine Revision/Signatur; die bestätigte Altformularregel allein klärt diesen Linkübergang noch nicht. Die allgemeine Entfernung ist jetzt auf Backendebene geprüft. Details: `_manual/angebotsdetail-bausteine-entfernen.md`.


## 13.10.2026 – OP-008: signierte Entfernen-Links, Altlinkentscheidung offen

Neuen signierten Linkeinstieg unabhängig vorbereitet und lokal geprüft: aktueller Sitzungs-/Arbeitsmandantenbezug, genaue Instanz und ursprüngliche Revision, bestehende drei Backendzweige, gleicher Gruppen-/Erfolgsrücksprung. Bestehende Tabellen-/Intermodal-Links bei optionaler Bindung unverändert dargestellt; Legacy-Ausgabe bytegleich. 27 Controllerfälle, vier native signierte Schreibrundläufe, Detail-/Entfernen-Regressionen sowie zehn pixelgleiche Desktop-/Mobilpaare bestanden. Sechs Laufzeitdateien bereitgestellt, parallele Kundenbetreuer-Beschriftungen erhalten; keine Route/Aktivierung.

**Konkrete offene Entscheidung:** Alte unsignierte Links besitzen keine Revision. Angefragt: erster Klick aktualisiert die Ansicht, Hinweis und zweiter Klick zum Entfernen (empfohlen), oder direkt aktuellen Stand nach Prüfung entfernen, ohne Änderungen seit Öffnen erkennen zu können. Betroffenen Übergang nicht vorweggenommen; neuer Controller bleibt unregistriert. Danach vollständigen autorisierten Detailaufrufer anbinden, Route zusammenhängend umstellen und Zielsystem-/Fachabnahme. Vorheriges Backendpaket war beim Serverabgleich noch nicht vollständig vorhanden. Details: `_manual/angebotsdetail-entfernen-links.md`.


## 14.10.2026 – PDF-Vorlagen: wartbare Trennung und Bausteinreiter

Bestätigte Reiter Grunddaten/Jahresofferte/Tagespreisofferte für Deckblatt und Einleitung, persistierte Vorlagenwerte und verbindliche Jahres-Trennung lokal umgesetzt und geprüft. Bestehende Renderer verwenden den Wert; Mandantenrenderer ausschließlich aus dem eingefrorenen Katalogstand. Keine Aktivierung weiterer Mandantenpfade. 17 Laufzeitdateien und Migration 417 zum Nutzerupload bereitgestellt; [Übergabe](../_manual/pdf-vorlagen-bausteinreiter.md).

**Offener Abschluss:** Nutzerupload des gesamten Pakets und Migration 417, danach normal geladene Asset-Version/Reiter/Anzeige im Zielsystem sowie ein konkret autorisierter PDF-Prüffall für Jahres- und Tagespreisofferte. Kein operatives Angebot zu Testzwecken verändert und kein Versand ausgelöst. Produktive Fach-/Darstellungsabnahme steht aus; Änderungen an anderen Bausteinlayouts bleiben separat abzustimmen.


## 14.10.2026 – OP-008: bestätigter Übergang alter Entfernen-Links

Nutzerfreigabe umgesetzt: vollständig unsignierte Altlinks prüfen aktuellen Arbeitsmandanten, Bearbeitungsrecht, Sperre und Objektzuordnung ausschließlich lesend und aktualisieren die Ansicht mit Hinweis. Erst der erneute signierte Klick kann entfernen; Teil-/Fehlsignaturen erhalten keinen Übergang. 41 Controllerfälle, fünf native erste-/zweite-Klick-Zweige einschließlich Sysadmin-/Kontogrenzen, Konkurrenz und echter AuditedPDO-Schreibfreiheit bestanden. Zehn bisherige Desktop-/Mobilpaare pixelgleich, acht Hinweiszustände und unveränderter gemeinsamer Rücksprung geprüft. Drei Laufzeitdateien zum Nutzerupload; keine Migration/Routenänderung/Aktivierung. Der Vorgängerbackendstand ist auf dem Server vorhanden. Offen bleiben vollständiger autorisierter Detailaufrufer, gemeinsame Routenanbindung und Zielsystem-/Gesamtabnahme. Details: `_manual/angebotsdetail-entfernen-uebergang.md`.

## 14.10.2026 – Jahresofferte: Einleitungsseite und separates Gültig-von-Datum

Bestätigter Umfang: nur die PDF-Vorlage Jahresofferte, mit derselben gespeicherten Position von „Angebot“ und Nummer wie auf dem Deckblatt, Angebotsname, 10 mm Abstand, bündig ausgerichteten Gültig-von-/Gültig-bis-Daten, weiteren 10 mm vor der fürs PDF ausgewählten zuständigen internen Kontaktperson und 50 mm Abstand vor dem Einleitungstext. Der Kundenbetreuer steht nicht auf dieser Einleitungsseite. Kontaktname und Folgezeile für E-Mail/Telefon sind bündig untereinander eingerückt; beide PDF-Engines und die unveränderten anderen Seiten wurden lokal verglichen. Der Vorlagenwert ist im bestehenden Bausteinreiter wartbar; Tagespreisofferte und bestehende Bausteintexte bleiben erhalten. Lokal isoliert umgesetzt und mit synthetischen Daten auf PDF-, Speicher-, Rechte-, HTTP- und Desktop-/Mobilpfaden geprüft. 23 Runtime-/Migrationsdateien stehen gemäß `_manual/jahresofferte-einleitung-layout-upload.json` im Projektordner.

**Offener Abschluss:** Nutzerupload des abgegrenzten Pakets nach den Vorlagen-/Deckblattvoraussetzungen (Migrationen 417 und 419), anschließend Migration 420, Kontrolle des normal geladenen Zielsystems einschließlich Formular/Vorlagenreiter und ein konkret autorisierter synthetischer Jahres-/Tages-PDF-Prüffall. Keine operative Angebotsänderung oder produktive Abnahme durch die lokale Bereitstellung. Betriebsschritte, Rückweg und NIS2-Grenzen: `_manual/jahresofferte-einleitung-layout.md`.


## 14.10.2026 – OP-008: gemeinsamer Aktionskontext der vollständigen Angebotsansicht

Vorbereitete Bindung von Leistungsgruppenformularen und Entfernen-Links aus derselben autorisierten Detailmomentaufnahme nach der bestehenden automatischen Pflege. Acht native Gruppenreferenzen, Rechte-/Sperr-/Sysadmin-/Konkurrenzgrenzen und die ursprüngliche Angebots-Workflowgrenze bestanden; beide Signaturtypen gegen dieselbe Revision geprüft. Zwei neue Laufzeitdateien zum Nutzerupload, keine Route/Aktivierung. Die derzeitige Mandantenroute öffnet weiterhin die verkürzte Ansicht; vor einer Gesamtumstellung sind die vollständige Originalansicht und deren noch alten Aktionswege zu binden. Der breite Testverbund trifft außerdem vor diesen Fällen auf die unabhängige Prüflisten-Referenzabweichung `daily-empty`; fokussierter nativer Lauf bestanden. Abschlusskriterien: fachlich gleiche Gesamtseite/Aktionen, korrigierte Referenz nach Bestandsbeleg, Desktop-/Mobil- und Zielsystemprüfung. Details: `_manual/angebotsdetail-gemeinsamer-aktionskontext.md`.


### 14.10.2026 – OP-008: Prüflistenreferenz für Tagespreisbezeichnungen

Die zuvor blockierende `daily-empty`-Referenzabweichung ist testseitig behoben: nur sichtbare Texte in der eingefrorenen Prüflistenreferenz an die bereits aktuelle Bezeichnung Teilladung/Komplettladung angepasst. Der vollständige native Angebotsdetail-/Leistungsgruppenverbund besteht auf isolierter synthetischer MariaDB einschließlich 23 Prüflisten-, 21 Adapter- und acht Gruppenvergleichen sowie der Workflowgrenze. Keine Laufzeitdatei, Route, Darstellung, Migration oder Serverbereitstellung geändert. Noch offen: Original-Gesamtansicht mit sämtlichen Altaktionen mandantengebunden anbinden, Vorher-/Nachher- und Zielsystemabnahme. Nachweis: `_docs/mandantenfaehigkeit/angebotsdetail-prueflistenreferenz-2026-10-14.json`.


### 14.10.2026 – OP-008: mandantengebundene Angebotsnotiz vorbereitet

Der bisher ungebundene Notiz-POST ist als eigenständiger Controller/Schreibdienst für das bestehende Formular vorbereitet. Aktueller Arbeitsmandant, Angebotsobjekt, `view` und `notes.create` werden in der Schreibtransaktion erneut geprüft; globaler Sysadmin ohne Mitgliedschaft, Rechte-/Kontenentzug, Nach-Versand-Notizen und atomarer Audit-Rollback sind synthetisch geprüft. Nativer Workflow- und Controller-Test bestanden. Zwei neue Laufzeitdateien im Projektordner zum Nutzerupload; keine Route, View, Migration oder Aktivierung geändert. Bestehende Serverdateien lesend hashgleich, neue Klassen noch nicht dort. **Offen:** vollständige Originalansicht und alle weiteren Altaktionen, gemeinsame deklarative Routenanbindung, Desktop-/Mobil- und produktive Fachabnahme. Details: `_manual/angebotsdetail-notizen-schreibweg.md`.

### 15.10.2026 – OP-008: Bereitschaft für den gewünschten Echtbetriebswechsel am 16.10.

Der vollständige Mandantenwechsel ist auf dem aktuellen Stand **nicht freigegeben**: `OfferReadMode` ist auf `APP_ENV=local` begrenzt. Nach lokal geprüftem Anschluss der fünf Kooperationsrouten haben noch 86 Angebots-Routendeklarationen keine Mandantenfreigabe und würden bei aktivem Modus von `TenantOfferRouteBoundary` gesperrt. Die volle Aktions-/HTTP-/Browser-/Versandparität und Zielsystemabnahme fehlen. Der ergänzte native KV-PDF-Test mit Wenzel und einem zweiten Mandanten sowie der echte KV-PDF-Controller mit isolierter Datenbank und Testdoppeln für Anmeldung/Response bestehen im zusammengeführten Projektstand; Sitzungs-/Header- und Zielsystemanschluss bleiben offen. Kein Upload, keine produktive Aktivierung oder Migration aufgrund des Termins allein. Konkrete Blocker, Reihenfolge und Rückweg: `_manual/angebotsumschaltung-2026-10-16.md`, `_manual/angebotsdetail-kooperation-routen.md`.

## 15.10.2026 – OP-008: sechs weitere Angebotsdetail-Aktionsrouten lokal gebunden

Download-Protokoll, Notiz, Bausteinabschluss, operative Auftragsnummern und Umsatzplanung (GET/POST) sind im Projektordner nach isolierter synthetischer MariaDB-, Controller-, Browser- und Routenprüfung deklarativ an vorbereitete Mandantencontroller gebunden. Der ausgeschaltete Modus erhält die Bestandscontroller. Jetzt bleiben 80 Angebots-Routendeklarationen ohne `tenantReady`, darunter 16 Preisanfragerouten; die Vollumschaltung für den 16.10. ist weiterhin nicht freigegeben. Kein Upload, keine Aktivierung oder Zielsystemabnahme. Der Stand ersetzt die frühere Zählung 86; Details und Restarbeiten: `_manual/angebotsdetail-aktionsrouten.md` und `_manual/angebotsumschaltung-2026-10-16.md`.

## 15.10.2026 – OP-008: Dokumentenansicht, genehmigter Rücksprung

Der Nutzer hat die begrenzte Verschiebung von „Zum Angebot“ in den gemeinsamen Seitenkopf freigegeben. Nach lesendem Serverabgleich lokal umgesetzt und bei 1440/390 px mit normalen, leeren und langen Daten gegen den Bestand verglichen; Texte und übrige Aktionen bleiben erhalten. Upload und Zielsystemabnahme fehlen. Die Dokumentenroute sowie verknüpfte Mail-, Upload-, Download-, Lösch- und Adresskartenaktionen sind noch nicht als geschlossener Mandantenweg gesichert. Die Zahl 80 offener Angebotsrouten bleibt unverändert; kein Produktivwechsel. `_manual/angebotsdetail-dokumente-ruecksprung.md`.

## 15.10.2026 – OP-008: direkter Originalmail-Download

Ein direkter `.eml`-Abruf ist nach lesendem Servercodeabgleich lokal an aktuelle Angebots-/Mandanten-/Downloadrechte und überprüfte Datei gebunden; die Route fällt im ausgeschalteten Modus auf den alten Handler zurück. Isolierte MariaDB-, Controller- und Routentests bestanden, Produktivserver unverändert. 79 Angebots-Routendeklarationen bleiben ohne `tenantReady`, die Dokumentenübersicht mit Upload/Löschung und weiteren Unterwegen ungeroutet. Kein Upload, keine Aktivierung oder Zielsystemabnahme. `_manual/angebotsdetail-originalmail-download.md`.

## 15.10.2026 – OP-008: verknüpfter Lead-Dokument-Download

Auch der direkte Download eines zum Angebot gehörenden Lead-Dokuments ist lokal an den aktuellen Arbeitsmandanten, Angebots- und Dokumentbezug sowie `view` und `documents.download` gebunden. Ein historisch abweichender Kundenbezug des verknüpften Leads bleibt lesbar. Synthetische MariaDB-/Controller-/Routentests bestanden einschließlich Pfad-/Symlink-, Rechteentzugs- und Sysadminfällen. Der alte Handler bleibt bei ausgeschaltetem Mandantenmodus erhalten. 78 Angebots-Routendeklarationen ohne `tenantReady` und die Dokumentenübersicht mit weiteren Unteraktionen bleiben offen; kein Upload, keine Aktivierung oder Zielsystemabnahme. `_manual/angebotsdetail-leaddokument-download.md`.

## 15.10.2026 – OP-008: Kontaktbild-Assetroute

Die gemeinsame Kontaktfoto-/Unterschrifts-URL aus Angebot und Kontakteinstellungen ist lokal über die gespeicherte Kontakt-Mandantenzuordnung geschützt. Der bisherige Datei-/SVG-Handler und die URLs bleiben erhalten; im ausgeschalteten Modus gilt der alte Einstieg. Synthetische MariaDB-, Controller- und Routentests für Mitgliedschaft, gesperrtes Konto und globale Sysadminrolle bestanden. Jetzt bleiben 77 Angebots-Routendeklarationen ohne `tenantReady`; die gesamte Angebotsansicht und Zielsystemabnahme sind weiterhin offen. Kein Upload oder Produktivwechsel. `_manual/angebotsdetail-kontaktbild-asset.md`.

## 15.10.2026 – OP-008: Verknüpftes Dokument dauerhaft entfernen

Der vorhandene Lösch-POST für Kundendokumente und verknüpfte Lead-Dokumente ist isoliert mandantenbezogen vorbereitet. Angebots-/Dokumentbezug, aktuelles `view`-/`documents.remove`-Recht, Konto und globale Sysadmin-Ausnahme werden innerhalb der Schreibtransaktion geprüft; Dokumentzeile und Audit-Ereignis sind atomar. Datei- und Lead-Benachrichtigungsfolge behalten die bisherige Erfolgssemantik, die Datei bleibt strikt auf den eigenen Speicherpfad begrenzt. Synthetische MariaDB-, Controller- und Routentests bestanden. Die unveränderte Dokumentenübersicht sowie Upload, Mail-Inbox, Kundendokument-Downloads und Adresskarten sind noch nicht zusammenhängend angebunden; vor Aktivierung müssen historische `customer_documents.tenant_id` und `leads.tenant_id` vollständig geprüft sein. Noch 76 Angebotsrouten ohne `tenantReady`; der kumulative PDF-Manifeststand ist nach separaten KV-/Jahres-PDF-Tests hashgleich abgeglichen; der frische Serververgleich bleibt offen. Kein Upload, keine Aktivierung oder Zielabnahme. Details und Abschlusskriterien: `_manual/angebotsdetail-verknuepftes-dokument-loeschen.md`.

## 15.10.2026 – OP-008: hochgeladenes Kundendokument direkt öffnen

Der Datei-Link der Angebots-Dokumentenansicht nutzt im lokalen Mandantenmodus einen neuen angebotsgebundenen Download. Aktueller Arbeitsmandant, Angebot, `view`/`documents.download`, Dokument-Mandant und gespeicherter Dateipfad sind synthetisch geprüft; historische Kundenwechsel bleiben lesbar, Brief-PDFs sind ausgeschlossen. MariaDB-, Controller-, Routen- und pixelgleiche Desktop-/Mobiltests bestanden. Der Wenzel-Bestandslink bleibt bei ausgeschaltetem Mandantenmodus erhalten. Die gesamte Dokumentenansicht mit Detailansicht, Brief-PDF samt Anhängen, Upload, Mail-Inbox und Adresskarten bleibt gesperrt; weiterhin 76 Routen ohne `tenantReady`. Kein Upload, keine Aktivierung oder Zielabnahme. `_manual/angebotsdetail-kundendokument-download.md`.

## 15.10.2026 – OP-008: Brief und Anlagen als Mandantensnapshot

Brief und alle angehängten Kundendokumente werden in einer gemeinsamen, nur lesenden Momentaufnahme gegen Angebot, Mandant, `view` und `documents.download` geprüft. Fremde oder unzugeordnete Anlagen sperren den Abruf; eine historische andere Kundenzuordnung innerhalb desselben Mandanten bleibt erhalten. Synthetische MariaDB- und Angebotsworkflowprüfungen bestanden. Eine vorbereitende Dienstdatei liegt im Projektordner, ohne Route, PDF-/Designänderung oder Aktivierung. Offen: Renderer ohne ungebundenes Nachladen und ohne Lese-Schreibwirkung anbinden, Dateipfade und PDF-Ausgabe prüfen, danach Dokumentenroute und Zielabnahme. Weiterhin 76 offene Angebotsrouten. `_manual/angebotsdetail-briefanlage-lesesnapshot.md`.

## 15.10.2026 – OP-008: Brief-PDF-Leseschreibwirkung entfernt

Der vorhandene Anschreiben-Renderer überspringt im lokal begrenzten Angebots-Mandantenmodus innerhalb einer bestehenden Transaktion seine bisherige Schema-/Katalogpflege. In einer synthetischen `READ ONLY`-Transaktion erzeugte das echte mPDF denselben extrahierten Text wie im Bestandsmodus; die Dokument-Controller- und Speicherregressionen bestanden. Diese Vorarbeit liegt ohne Angebots-PDF-Route im Projektordner. Die offene Liste bleibt: geprüften Brief und Anlagen ohne ungebundenes Nachladen übergeben, Anlagepfade absichern, PDF mit/ohne Anhänge visuell und fachlich vergleichen, danach HTTP-/Browser-/Zielabnahme. Weiterhin 76 Routen ohne `tenantReady`; weder hochgeladen noch aktiviert oder produktiv abgenommen. `_manual/angebotsdetail-brief-pdf-lesepfad.md`.

## 15.10.2026 – OP-008: Nummernkreisaliase vollständig lokal angeschlossen (76 → 74)

Die vorhandenen GET-/POST-Einstiege `/system/offers/settings` verwenden nun auch im lokalen Mandantenmodus den bereits mandantengebundenen Nummernkreiscontroller. Vorheriger HTTP-403-Fehler am Router reproduziert; danach Aufrufen, direktes POST und kanonisches Formularziel, Speichern/Neuladen, aktuelle Rechte, Mandantentrennung, Sysadmin ohne Grant, Kontosperre/Rollenentzug und unveränderte HTML-Ausgabe in beiden Betriebsarten geprüft. Bestehende native Nummernkreisregression bestanden. Nur zwei Routenkennzeichnungen, keine View-/Asset-/Fachlogikänderung. 134 Angebotsdeklarationen: 60 bereit, 74 offen (25 Einstellungen/Kataloge, 16 Preisanfragen, 33 weitere Wege). Frischer lesender Serverabgleich und parallele Impressumsroute erhalten. `app/Http/routes.php` zum Nutzerupload bereitgestellt; keine neue Migration, kein Upload, keine Aktivierung oder produktive Abnahme. HTTP-Anmeldung/Seitenrahmen sind Testdoppel; kein neuer Desktop-/Mobil-Zielnachweis. [Umfang, Nachweise und Abschlusskriterien](../_manual/angebots-nummernkreis-routen.md).

## 15.10.2026 – OP-008: vier Frachtmatrix-Hinweisrouten abgeschlossen (74 → 70)

Die bestehenden GET-/POST-Aliasse `/system/offers/tariff-matrix` und `/system/offers/matrix-admin` erhalten die Mandantenfreigabe für ihren bereits ausgelieferten, datenfreien Hinweiscontroller. Rechte, CSRF, Texte und Linkziele unverändert; keine zentrale Tarifpflege oder Fachschreibaktion aktiviert. 214 lokale HTTP-Anfragen mit echtem Auth/Router/CSRF/Controller, synthetischer Sitzung und schreibgeschützter SQLite bestanden, einschließlich MFA-/Geräteprüfung, Rechte-/Konto-/Rollen-/Gerätewiderruf und identischer Ausgabe. Bestands-Strukturtest und Syntax bestanden. Serverstand frisch lesend verglichen. 134 Angebotsdeklarationen: 64 bereit, 70 offen (21 Einstellungen/Kataloge, 16 Preisanfragen, 33 weitere Wege). Eine Laufzeitdatei `app/Http/routes.php` einschließlich des vorausgehenden Nummernkreisdelta zum Nutzerupload; keine Migration, kein Upload, keine Aktivierung oder produktive Abnahme. Kein neuer Desktop-/Mobil-Screenshotvergleich. [Umfang und Nachweise](../_manual/angebots-frachtmatrix-hinweisrouten.md).

## 15.10.2026 – OP-008: Ansprechpartner-Einstieg mandantengebunden angeschlossen (70 → 68)

GET/POST `/system/offers/contacts` führen über einen eigenen Controller-Einstieg unter der vorhandenen Kontakt-Umschaltsperre in die bestehende vollständige Mandantenverwaltung. Bei fehlender/ausgeschalteter Kontaktverwaltung bleibt der Angebots-Mandantenweg mit 403 gesperrt; kein globaler Rückfall. Bestehender Produktionsweg, Rechte, Views und Formularziele erhalten. 206 reale lokale HTTP-Prüfungen bestanden, einschließlich Anlage/Speichern/Neuladen/Löschen, Altformularen, Rollen-/Mitgliedschaftsentzug, Audit-Rollback und gleichzeitigem Abschalten des Kontaktschalters. Native MariaDB-, Struktur- und Syntaxprüfungen bestanden. Acht stabile Desktop-/Mobilvergleiche der Kontaktinhalte pixelgleich; synthetischer Seitenrahmen, keine produktive Header-/Editorabnahme. Zwei Laufzeitdateien zum Nutzerupload: zuerst `ContactSettingsController.php`, dann `routes.php`; keine neue Migration, keine Aktivierung oder produktive Abnahme. Frischer lesender Serververgleich und vorhandene Routenpakete erhalten. Nun 134 Deklarationen: 66 bereit, 68 offen (19 Einstellungen/Kataloge, 16 Preisanfragen, 33 weitere Wege). Die unveränderte Rücksprungposition außerhalb des gemeinsamen Kopfes ist als gesonderter offener Punkt dokumentiert. [Umfang, Nachweise und Upload](../_manual/angebots-ansprechpartner-routen.md).

Offener Folgepunkt zu OP-008 (Bestand, keine neue Abweichung dieses Pakets): Rücksprung in `app/Views/settings/contacts.php` steht in `.w-actionbar`. Vor einer getrennten Oberflächenkorrektur den ausdrücklich genehmigten Umfang festhalten; Abschluss über `page_back_action()` im gemeinsamen Kopf, unverändertes Ziel und Desktop-/Mobilabnahme. Produktive Kontakt-/Editor-/Headerabnahme dieses Routenpakets sowie Gesamtumschaltung bleiben offen.

## 15.10.2026 – OP-008: reine Baustein-Diagnose freigegeben (68 → 67)

Die bestehende GET-Route `/system/offers/load-block-check` erhält `tenantReady` für ihren unveränderten technischen Schema-Prüfer. Keine Angebots-/Kataloginhalte, keine Schreibzugriffe und keine Freigabe der eigentlichen Bausteinbearbeitung. 133 HTTP-Prüfungen mit echtem Auth/Router und nativer READ-ONLY-MariaDB bestanden; aktuelle Rollen-/Konto-/Geräteprüfung, vollständiges/fehlendes Schema und unveränderte Ausgaben geprüft, tatsächliche SQL-Anweisungen kontrolliert. Zehn stabile Desktop-/Mobil-Bildpaare pixelgleich; bestehende mobile Pfadabschneidung und Rücksprung im Inhalt bleiben dokumentierte Layoutabweichungen. Eigene Änderung nur `routes.php`; kumulativer Upload enthält zuvor den bereits geprüften Kontaktcontroller. Nun 134 Deklarationen, 67 bereit und 67 offen (19 Einstellungen/Kataloge, 16 Preisanfragen, 32 weitere Wege). Frischer lesender Serverabgleich; keine Migration, kein Upload, keine Aktivierung oder Zielsystemabnahme. [Umfang und Upload](../_manual/angebots-baustein-diagnoseroute.md).

Offener Bestands-Layoutpunkt zu OP-008: `app/Views/offers/load-block-check.php` schneidet lange Pfadangaben mobil ab und zeigt den Rücksprung in der Diagnosekarte. Keine neue Abweichung dieses Routenpakets. Abschluss erst nach ausdrücklich genehmigtem Oberflächenumfang: Pfad mobil lesbar, Rücksprung über `page_back_action()` im gemeinsamen Kopf bei unverändertem Ziel, Desktop-/Mobil- und Zielsystemabnahme. Produktive Diagnoseabnahme und vollständiger Angebotsablauf bleiben gesondert offen.

## 16.10.2026 – OP-008: Brief-PDF mit geprüften Anlagen und schreibfreier Signatur

Neuer vorbereiteter PDF-Einstieg verarbeitet Brief, Empfänger und alle Anlagen innerhalb einer autorisierten READ-ONLY-Momentaufnahme. Strenge Datei-/Eigentümerbindung, private temporäre Anlagenkopien und Bereinigung bei Fehlern. Echte Integration deckte transaktionsbeendende Schemaanlage im bisherigen Signaturleser auf; neuer Einstieg verwendet dessen explizite rein lesende Variante bei unveränderten Standardaufrufen. Drei PDF-Seiten pixelgleich zur frisch gelesenen Serverreferenz, beide eingebetteten Anlagen bytegleich; Rechte-/Mandantengrenzen, SQL-Anweisungen, vorhandene Signaturen und PDF-Schutz geprüft. Kontakt-/PDF-Regression bestanden; zwei unabhängig reproduzierte Bestands-Testfehler dokumentiert. Drei Laufzeitdateien im Projektordner zum Nutzerupload, kein Upload/keine Route/Migration/Aktivierung. Vollständige Dokumentenansicht, HTTP-/Zielsystem- und Angebotsgesamtprüfung bleiben offen; 67 Routendeklarationen weiterhin nicht freigegeben. [Paket und Nachweise](../_manual/angebotsdetail-brief-pdf-snapshot.md).

## 16.10.2026 – OP-008: Brief-PDF per angebotsgebundenem HTTP-Abruf

Neuer deklarativer GET-Abruf und vorhandener Brief-PDF-Link verbinden den geprüften Dienst mit explizitem Arbeitsmandant, Angebot und Dokument. Gemeinsame Anmeldung/MFA/Geräteprüfung, aktuelle Rechte, globale Sysadmin-Ausnahme und Widerruf; Session vor Rendering geschlossen, sichere Download-/HEAD-Header und generische Fehler. 34 echte lokale HTTP-/MariaDB-Prüfungen bestanden, sämtliche Tabellen unverändert und SQL nur lesend; zwei PDF-Seiten pixelgleich zur frischen Serverreferenz, zwei eingebettete Originaldateien bytegleich. Sechs Desktop-/Mobil-Bildpaare unverändert, gemeinsamer Kopf-Rücksprung und mobile Erreichbarkeit geprüft. Bestehende mobile Tabellenüberbreite und knapper PDF-Anlagenabstand bleiben dokumentierte offene Layoutpunkte. Drei neue/geänderte Laufzeitdateien; kumulative Uploadliste mit drei Backend-Voraussetzungen umfasst sechs Dateien. Keine Migration, kein Upload und keine Aktivierung/Zielsystemabnahme. Nun 135 Angebotsdeklarationen, 68 bereit und unverändert 67 offen; vollständige Dokumentenroute bleibt gesperrt. [Umfang, Upload und Grenzen](../_manual/angebotsdetail-brief-pdf-http.md).

Offene OP-008-Abschlusskriterien: sichere Dokumentendetails und Bearbeitung, Upload/Mail-Inbox/Adresskarten, vollständige Angebotsansicht sowie Zielsystem- und Zweitmandantenabnahme. Separater Bestands-Layoutpunkt: mobile Tabellenaktionen/Leertexte liegen außerhalb des ersten Ausschnitts; Abschluss nach ausdrücklich genehmigtem Umfang mit mobiler Lesbarkeit/Bedienbarkeit und Desktop-/Zielsystemvergleich. PDF-Anlagenabstand nur nach ausdrücklicher Vorlagenentscheidung korrigieren.


## Ergänzung 16.10.2026 – Kooperationsvereinbarung: E-Mail mit wartbarem Text

Nutzerauftrag: vorhandene Kooperationsvereinbarung mit eigenem Text versenden; Vorlage in Einstellungen wartbar. Editorwahl ausdrücklich bestätigt: bestehender Angebots-E-Mail-Editor mit Variablenauswahl. Lokal umgesetzt, isolierte native Prüfungen und Desktop-/Mobilprüfung der neuen Maske bestanden. Geprüftes Paket in den normalen Projektordner übernommen; parallele Änderungen erhalten. Kein Produktivupload, keine Migration auf dem Server und kein Echtversand.

Offen bis Abschluss: (1) aktuellen Serverstand der fünf geänderten Bestandsdateien lesend vergleichen – alternativer Plesk-Host vom automatischen Freigabeprüfer zurückgewiesen, Nutzerbestätigung dieses Ziels erforderlich; (2) Migration 452 und abgestimmtes Paket durch Nutzer hochladen; (3) gesamte tatsächlich ausgelieferte Angebotsdetailaktion, Versand-/Einstellungsmaske, Editor und Navigation auf Desktop/Mobil prüfen; (4) realen Versand ausschließlich mit autorisiertem Testfall und festgelegten Empfängern prüfen. Keine Mandantenpfade durch dieses Paket aktivieren. Der technische Fehler im allgemeinen Routentest bei `/system/login/device-request` besteht unverändert auch vor dem Paket und ist separat zu behandeln.

Details und Abschlusskriterien: [_manual/kooperationsvereinbarung-versand.md](../_manual/kooperationsvereinbarung-versand.md), [Uploadmanifest](../_manual/kooperationsvereinbarung-versand-upload.json), [abgegrenzter Laufzeitpatch](pruefnachweise/kooperationsversand/runtime.patch).


### Nachtrag zum Kooperationsversand – Serverabgleich und Anzeigekorrektur, 16.10.2026

Hostbestätigung erteilt; sicherer lesender SFTP-Abgleich von 25 Dateien abgeschlossen. Das initiale Paket war bereits vollständig serverseitig vorhanden. Neue Aktion, Versandformular/Editor und Vorlageneinstellung live lesend geprüft; vorhandenes Versandjournal zeigt „Übergeben“. Kein Upload/Versand durch Agenten. Live entdeckte fehlende Nummernbeschriftungen: Renderer-Parameterkollision lokal behoben, echter ViewRenderer-Regressionstest ergänzt. Verbleibend: Nutzerupload ausschließlich `app/Views/offers/cooperation-mail.php` und `app/Http/Controller/CooperationMailController.php`, danach erneute Desktop-/Mobilabnahme des finalen Formulars. Zustellung/PDF beim Empfänger nicht geprüft. Frühere Serverzugriffsblockade ist erledigt; keine erneute Hostfreigabe erforderlich. Aktueller Stand und Rest-Uploadliste im Paketmanifest.

## 16.10.2026 – OP-008: historische Dokumentdetails mandantengebunden vorbereitet

Neuer rein lesender Dienst für Brief-/Uploaddetails, Anlagen, Freigabehistorie, Ereignisse und die letzten 100 Downloads. Expliziter Angebots-/Mandantenbezug und aktuelle `view`-/`documents.view`-Prüfung in einer gemeinsamen Lesemomentaufnahme; historische Prüfer und Kundenzuordnungen erhalten, ungültige Anlagen sperren die gesamte Antwort. 48 native MariaDB-Prüfungen gegen den frisch gelesenen Bestandscontroller bestanden, einschließlich zweier Verbindungen bei parallelen Daten-/Rechteänderungen; keine Schema-/Firmennachpflege, fünf Syntaxprüfungen bestanden. Eine neue Laufzeitdatei im Projektordner zum Nutzerupload. Keine Route, Oberfläche, Migration, Aktivierung oder produktive Abnahme. Zulässige Prüfer-/Empfängerauswahl, Aktions-/Schreibwege und vollständiger Seitenanschluss bleiben offen. [Umfang und Nachweise](../_manual/angebotsdetail-dokumentdetails-lesesnapshot.md).

## 16.10.2026 – OP-008: eigene Dokumentrechte und zulässige Personen vorbereitet

Nutzerentscheidungen bestätigt: Neue Prüfer und interne Empfänger benötigen Zugriff auf das konkrete Angebot, globale aktive Sysadmins eingeschlossen; Dokumentaktionen erhalten eigene Rechte je Aktion. Zehn getrennte Schreibrechte, eine ausschließlich lesende Kandidatenauswahl und signierte Kontextbindung für die neun bisherigen Dokumentaktionen lokal umgesetzt. Die gemeinsame Rechteauflösung erkennt den separaten Dokumentkatalog; bestehende 39-Aktionen-Rollenstandards und offene Verwaltungsformulare bleiben unverändert. Keine automatische Rechtevergabe. 30 native MariaDB-Fälle und 40 Formularprüfungen sowie bestehende Rechte-/Rollenentwurfsregressionen bestanden; neun Serverreferenzen vor Übergabe erneut lesend abgeglichen.

Vier Laufzeitdateien im Projektordner zum Nutzerupload bereitgestellt. Keine Migration, kein Upload, keine Aktivierung oder produktive Abnahme. Die wartbare Vergabe der neuen Rechte und ihre Durchsetzung in den tatsächlichen Dokumentaktionen sind noch nicht angeschlossen. Bestehende Oberfläche, historische Prüfer und Empfänger unverändert. [Umfang, Uploadreihenfolge und Nachweise](../_manual/angebotsdetail-dokumentaktionen-vorbereitung.md).

Offene Abschlusskriterien dieses Teilpakets: eigene Dokumentrechte wartbar vergeben, aktuelle Rechte und Empfänger innerhalb der Schreibtransaktion erneut prüfen, vorhandene Formulare mit Live-Versionsvergleich/CSRF verbinden, dauerhafte Wiederholungsbehandlung und atomaren Audit nachweisen; anschließend bestehende Detailansicht und HTTP-/Desktop-/Mobil-/Zielsystemverhalten abnehmen. Beide Nutzerentscheidungen sind geklärt und nicht erneut abzufragen. Die vollständige Dokumentenroute und allgemeine Angebotsumschaltung bleiben offen.

## 16.10.2026 – OP-008: Dokumentrechteverwaltung serverseitig vorbereitet

Separater Verwaltungsdienst für die zehn bestätigten Dokumentrechte je Rolle/Benutzer, mit bestehender Delegations-/Sysadminprüfung, Schutz eigener Rechte und aktueller Prüfung beim Schreiben. Eigene Versionierung, signierter Verwaltungsformularvertrag und atomarer Audit; additive Migration 453 legt ausschließlich die separate Dokumentrechtehistorie an. Die 39 Angebotsrechte, deren offene Formulare, Standards und Historie bleiben unverändert. 61 native MariaDB-Fälle und 35 Formularprüfungen bestanden; vier Syntaxprüfungen und erneuter lesender Serverabgleich abgeschlossen.

Zwei neue PHP-Dateien und Migration 453 im Projektordner; kumulative Uploadliste enthält zusätzlich zwei Katalogdateien des Vorpakets (insgesamt fünf Dateien). Kein Upload, keine produktive Migration/Rechtevergabe/Aktivierung. Oberflächen-/HTTP-Anschluss der Verwaltung und tatsächliche Dokumentaktionen bleiben offen. [Umfang, Reihenfolge und Nachweise](../_manual/angebotsdetail-dokumentrechte-verwaltung.md).

Abschlusskriterien: Verwaltungsoberfläche/HTTP mit aktuellen Anmelde-, Rollenansichts- und CSRF-Prüfungen anschließen; vorhandenen Rücksprung im Inhaltsbereich vor einer Layoutverlagerung konkret klären; Desktop/Mobil und tatsächlichen Zielstand abnehmen. Anschließend Dokumentaktionen mit transaktionaler Rechte-/Empfängerprüfung und dauerhaftem Versandschutz anbinden. Keine allgemeine Angebotsumschaltung freigegeben.


## 16.10.2026 – OP-008: Dokumentrechteverwaltung mit Oberfläche und HTTP verbunden

Die bestehende Rechte-Seite behält ihre 39 Angebotsrechte und ergänzt zehn Dokumentrechte mit eigenem Speichern und eigener Historie. Der ausdrücklich genehmigte Rücksprung „Mandanten & Rechte“ steht mit gleichem Ziel und Text im gemeinsamen Seitenkopf. Aktuelle Anmeldung/MFA/Geräteprüfung, eigene Rollenansicht, Delegation/Sysadmin, CSRF, signierter Kontext, Versionskonflikte und atomarer Audit integriert. Ohne Migration 453 bleibt das bisherige Formular nutzbar; keine automatische Rechtevergabe oder Aktivierung.

68 echte HTTP-/MariaDB-Prüfungen und zehn PHP-Syntaxprüfungen bestanden. Desktop (1440 px) und Mobil (390 px), lange Namen, vollständige Formularfläche, Speichern/Neuladen, Fehler-/Erfolgsmeldung und Historie geprüft. Die 39 bisherigen Zeilen sind in Text, Werten und Maßen unverändert. Gemeinsamer Kopf, Dropdown, responsive Tabelle, Toast und Accordion; Grafikprüfung vorher/nachher identisch mit 468 bestehenden Signalen. Äußere Navigation im lokalen Test synthetisch; authentifizierte Zielabnahme offen.

Vier Laufzeitdateien geändert/neu, mit Voraussetzungen acht Uploaddateien einschließlich Migration 453 im Projektordner bereitgestellt. Sechs Serverreferenzen erneut unverändert gelesen. Kein Upload, keine produktive Migration, Rechtevergabe oder Aktivierung durch den Agenten. Tatsächliche Dokument-Schreib-/Versandwege und Gesamtumschaltung bleiben offen. [Uploadumfang, Nachweise und Rückweg](../_manual/angebotsdetail-dokumentrechte-oberflaeche.md).


## 16.10.2026 – OP-008: vier Dokumentstatusaktionen transaktional vorbereitet

Neuer Backenddienst für interne Freigabe/Ablehnung sowie öffentliche Freigabe/Widerruf. Nutzerentscheidung ausdrücklich bestätigt: Aktive globale Sysadmins dürfen auch Kundendokumente ohne eigene Prüferzuordnung unabhängig von „1 von X“/„X von X“ unmittelbar entscheiden. Tatsächlichen Akteur und Sysadmin-Ausnahme protokollieren; keine fremden Zustimmungen oder neuen Prüfer fingieren. Normale Prüfer behalten die bisherigen Regeln und benötigen das jeweilige eigene Dokumentrecht.

Aktuelle Mandanten-/Objekt-/Aktionsprüfung innerhalb der SERIALIZABLE-Transaktion, Versionsbindung für Dokument, Anlagenmetadaten und Prüferstand, dauerhafte Anfragekennung im vorhandenen Dokumentereignis und atomarer zentraler Audit. Wiederholungen erzeugen keine zweite Änderung und öffnen keinen später widerrufenen Link. Keine neue Tabelle, automatische Rechtevergabe, Schema-/Firmennachpflege oder Nachricht.

253 native synthetische Prüfungen einschließlich 32 Entscheidungsvergleichen gegen die frischen Serverzweige, Sysadmin-Fällen, konkurrierenden Verbindungen, Replay und Rollback bestanden. 48 bestehende Detailsnapshot-Regressionen und sechs Syntaxprüfungen bestanden. Neun Serverreferenzen vorher/nachher unverändert; gemeinsamer Katalog und Sysadmin-Prüfung abschließend ebenfalls projektgleich. Eine neue Laufzeitdatei im Projektordner zum Nutzerupload bereitgestellt; keine Migration, kein Upload und keine Aktivierung/Zielabnahme. Controller, Formulare, Routen, Design und PDF-Ausgaben unverändert. [Umfang, Nachweise und Rückweg](../_manual/angebotsdetail-dokumentfreigabe-widerruf.md).

Offene Abschlusskriterien: vier Aktionen über die bestehende vollständige Detailansicht, signierte Formulare und echten HTTP-/Anmeldungs-/CSRF-Pfad anschließen; öffentlichen Abruf und Datei-/PDF-Integrität zusammenhängend abnehmen. Prüfanforderung/Empfängerauswahl und interner/externer Versand brauchen transaktionale Personenprüfung und dauerhaften Versandschutz; Bearbeitung und Wiederherstellung bleiben ebenfalls offen. Die Sysadmin-Entscheidung ist geklärt und nicht erneut abzufragen. Keine allgemeine Angebotsumschaltung freigegeben; weiterhin 67 offene Angebots-Routendeklarationen.


## 16.10.2026 – OP-008: Dokumentanzeige und signierte Aktionen aus gemeinsamer Momentaufnahme

Neue Seitenvorbereitung verbindet vollständige historische Dokumentdaten, zulässige neue Personen, eigene Aktionsrechte, tatsächliche Sysadmin-Berechtigung und signierte Formularversionen in einer ausschließlich lesenden REPEATABLE-READ-Transaktion. Damit kann eine parallel geänderte Dokumentfassung nicht mit einer älteren Anzeige unbemerkt freigegeben werden. Bestehende einzelne Lesedienste bleiben kompatibel; Freigabe/Ablehnung verweigern zusätzlich ausdrücklich eine fehlende Freigaberegel-Spalte wie der bisherige Ablauf.

119 neue native MariaDB-Prüfungen und 331 bestehende Detail-/Personen-/Statusaktionsprüfungen bestanden, darunter zweite Verbindung zwischen Anzeige und Formularbindung, aktuelle Rechte-/Sysadmin-Entzüge und unveränderte Historie. Sieben PHP-Syntaxprüfungen bestanden. Vier Laufzeitdateien zum Nutzerupload bereitgestellt; keine Migration, keine Route oder Oberfläche geändert, keine Aktivierung. Der Server enthielt beim lesenden Abgleich bereits die bisherigen drei Dienste; neun Referenzdateien vor/nachher projektgleich. Kein Upload oder Produktivschreiben durch den Agenten.

Nutzerentscheidungen für den folgenden Formularanschluss festgehalten: ausschließlich die doppelte Aktion „Zur Übersicht“ unter Ablage entfernen, bestehenden Kopf-Rücksprung erhalten; Kommentar und Nachrichten mit bestehendem Angebots-E-Mail-Editor und Variablenauswahl, bisherige Textspeicherung/-ausgabe erhalten. Diese Oberflächenänderungen sind noch nicht umgesetzt. Vollständige Detailansicht/HTTP, restliche Schreib-/Versandaktionen, öffentliche Datei-/PDF-Integrität und Desktop-/Mobil-/Zielabnahme bleiben offen. Keine allgemeine Mandantenumschaltung freigegeben. [Umfang, Nachweise und Rückweg](../_manual/angebotsdetail-dokumentseitenkontext.md).



## 16.10.2026 – OP-008: bestätigter Dokumenteditor und Rücksprung vorbereitet

Bestehender Angebots-E-Mail-Editor mit gemeinsamer Variablenauswahl für Kommentar sowie interne/externe Nachricht in der vollständigen Dokumentdetailansicht eingebunden. Textadapter erhält Klartext in Speicherung, Historie und Versand; alte offene Formulare bleiben kompatibel. Ausschließlich die genehmigte doppelte Aktion „Zur Übersicht“ unter „Ablage“ entfernt; bestehender Kopf-Rücksprung mit gleichem Ziel/Beschriftung erhalten. Keine Änderung an Rechten, Statusbedingungen, Empfängerumfang, CSS oder JavaScript.

24 Desktop-/Mobil-Browserfälle, 34 echte Controller-/MariaDB-Fälle mit abgefangenem Mailtransport, 19 Textprüfungen sowie bestehender Variablenkatalog und 40 Formularprüfungen bestanden. Zehn Syntaxprüfungen, strenge gezielte Designprüfung und unveränderte 468 Grafik-Risikosignale. Gemeinsamer Kopf pixelgleich; vollständige Formularfläche und bestehende Aktionen/Historie verglichen. Zehn Serverreferenzen sowie sieben Design-/Editorassets abschließend lesend projektgleich.

Drei Laufzeitdateien im Projektordner zum Nutzerupload bereitgestellt, keine Migration/Agenten-Upload/Aktivierung oder produktive Abnahme. Reihenfolge Dienst → Controller → View; bei Rückweg nur View zurücknehmen und Adapter für noch offene neue Formulare erhalten. Bestehende mobile Prüfertabelle schneidet historische Spalten ab; unverändert und als separater genehmigungspflichtiger Layoutpunkt offen. Vollständiger Mandanten-HTTP-Anschluss, übrige Schreib-/Versandwege und Zielsystemabnahme bleiben offen. [Uploadumfang, Nachweise und Rückweg](../_manual/angebotsdetail-dokumenteditor.md).



## 16.10.2026 – OP-008: Datenbankphase der Dokument-Prüfanforderung vorbereitet

Prüfstart mit eigenem Dokumentrecht, konkretem Angebotszugriff sämtlicher ausgewählter Prüfer, aktueller Konto-/Rollen-/Objektprüfung und bestätigter globaler Sysadmin-Regel ergänzt. Gewählte Regel und Statusübergang gegen den tatsächlichen Serverzweig geprüft; Prüferersetzung, Dokumentstatus, Ereignis und Audit bilden eine Transaktion. Dauerhafte Anfragebindung verhindert erneuten Prüfstart und Verlust späterer Entscheidungen bei Wiederholung. Die gemeinsame Seitenmomentaufnahme stellt auch hierfür die signierte Formularbindung bereit.

132 neue native Prüfungen, 253 bestehende Statusaktions- und 123 Seitenmomentaufnahmeprüfungen bestanden (508 insgesamt), sieben Syntaxprüfungen. Konkurrenz mit Konto-/Rollen-/Objektentzug, Versionskonflikte und atomarer Rollback geprüft; zehn Serverreferenzen vorher/nachher lesend projektgleich. Zwei Laufzeitdateien zum Nutzerupload im Projektordner, keine Migration, kein Upload oder Aktivierung durch den Agenten, keine Oberfläche geändert.

**Noch kein vollständiger Prüfablauf:** Nachfolgende Prüferbenachrichtigung, dauerhafter Versand und echter Mandanten-HTTP-Anschluss bleiben offen. Die Ereigniskennung ist kein Versandbeleg. Dienst nicht ohne vollständige Benachrichtigung als fertigen Ablauf aktivieren; bisheriger Wenzel-Weg bleibt in Betrieb. Übrige Schreibaktionen, öffentliche Datei-/PDF-Integrität und zusammenhängende Zielabnahme bleiben Abschlusskriterien. [Umfang, Nachweise und Rückweg](../_manual/angebotsdetail-dokumentpruefung-anfordern.md).

## 16.10.2026 – OP-008: dauerhafte Dokument-Prüferbenachrichtigung lokal geprüft

Prüfanforderung und Benachrichtigungsplan werden gemeinsam gespeichert. Der anschließende Dienst bindet jede Nachricht an die konkrete Prüfrunde, prüft aktuelle Akteurs-/Empfängerrechte und zeichnet Versandbeginn und Ergebnis dauerhaft auf. Bestätigte und unklare Versuche werden nicht automatisch wiederholt. Bestandsinhalt, vollständiger Systemmail-Rahmen, Inline-Logo, Multipart-Format und interne Empfänger ohne CC/Archiv-BCC bleiben erhalten; Systemabsender/Vorlage stammen aus dem konkreten Mandanten. Dokumentlink gemäß bestehender globaler Vorgabe mit gemeinsamem Mailbutton.

128 neue und 538 bestehende native MariaDB-Prüfungen, 24 Desktop-/Mobil-Browserfälle und acht Syntaxprüfungen bestanden; keine echten Nachrichten. 23 bestehende Serverreferenzen abschließend lesend projektgleich, drei neue Zielpfade zuvor nicht vorhanden. Allgemeiner Webdesign-Scanner meldet neun unverändert übernommene Inline-Mailstil-Stellen; kein behaupteter grüner Webdesign-Scan. Reale Mailclient-/Logo-Erreichbarkeits- und Zielsystemabnahme offen.

Drei PHP-Dateien plus additive Migration 454 zum Nutzerupload bereitgestellt. Migration vor Verwendung der neuen Planung; keine Bestandsdatenänderung, kein Agenten-Upload, keine produktive Migration/Versand/Aktivierung, kein neuer Worker oder HTTP-Anschluss. Sichtbare Fehler-/Teilversand-/Unklarheitsrückmeldung und vollständiger Formularanschluss sind als Nächstes offen; übrige Dokumentaktionen, öffentliche PDF-/Dateiintegrität und produktive Abnahme bleiben Abschlusskriterien. [Upload, Nachweise und Rückweg](../_manual/angebotsdetail-dokumentprueferbenachrichtigung.md).

## 16.10.2026 – OP-008: Dokumentprüfungsformular und dauerhafte Versandrückmeldung vorbereitet

Die signierte Prüfanforderung ist mit atomarem Prüfstart und anschließendem Benachrichtigungsdienst verbunden. Ein Versandfehler nach dem Commit wird nicht als verlorene Prüfanforderung ausgegeben. Der neue Lesedienst liefert vollständige Versandzahlen aus derselben Momentaufnahme wie die Dokumentseite; keine Nachrichten oder Reparatur beim Lesen. Ausstehende, fehlgeschlagene, übersprungene und ungeklärte Zustände bleiben als ausdrücklich genehmigter `Ui::alert` unter dem gemeinsamen Kopf sichtbar. Bestehende Aktionen, Formulare, Editor und Kopf-Rücksprung erhalten; vollständiger Erfolg verwendet den bisherigen Toast.

101 neue und 383 bestehende native MariaDB-Prüfungen, 40 Formularprüfungen, 30 Desktop-/Mobil-Browserfälle und neun Syntaxprüfungen bestanden. Gezielte Design-/Grafikprüfung bestanden. Nur synthetische Daten und abgefangener Transport; keine echten Nachrichten. 16 bestehende Serverreferenzen abschließend lesend projektgleich. Kopfgeometrie/-gestaltung und innerer Pixelinhalt unverändert; zehn transparente Randpixel mischen durch die zusätzliche Seitenhöhe geringfügig anders. Bestehende mobile Prüfertabellen-Überbreite bleibt dokumentiert.

Fünf PHP-Dateien im Projektordner zum Nutzerupload bereitgestellt. Keine neue Migration/Assets, kein Agenten-Upload, keine Aktivierung oder produktive Abnahme. Der bestehende Wenzel-Controller nutzt die neue Vorbereitung noch nicht: vollständiger Mandanten-HTTP-/CSRF-Anschluss, weitere Dokumentaktionen, kontrollierte administrative Versandklärung und öffentliche Datei-/PDF-Integrität bleiben offen. Keine allgemeine Mandantenumschaltung freigegeben. [Uploadumfang, Nachweise und Rückweg](../_manual/angebotsdetail-dokumentpruefungsrueckmeldung.md).

## 16.10.2026 – OP-008: fünf Dokumentaktionen über vorbereiteten HTTP-Controller geprüft

Prüfanforderung, interne Freigabe/Ablehnung, öffentliche Freigabe und Widerruf sind mit echter Anmeldung/MFA/Geräteprüfung, eigener Rollenansicht, CSRF, signiertem Formular und aktuellem Arbeitsbereich verbunden. Der vorhandene Editor speichert weiterhin Klartext; beide Entscheidungsschaltflächen behalten das gemeinsame Kommentarfeld und erhalten eigene Signaturen. Einzelrechte steuern Anzeige und Speichern. Die bestätigte globale Sysadmin-Ausnahme ist auch in der bestehenden Oberfläche angebunden. Keine neue Statuslogik oder Änderung des Designs; gemeinsamer Kopf-Rücksprung erhalten.

79 HTTP-/MariaDB-Fälle, 128 bestehende native Benachrichtigungsprüfungen, 18 neue und 30 bestehende Desktop-/Mobil-Browserfälle sowie neun Syntaxprüfungen bestanden. Vollständige Formularfelder und Geometrie, Kopf, sechs Zustände, Sysadmin ohne Prüferzuordnung und tatsächliche Editor-/Schaltflächenbedienung geprüft. Gezielte Design-/Grafikprüfung bestanden; 22 Serverreferenzen abschließend lesend projektgleich. Synthetische Sitzungsanlage/äußere Browserhülle, keine echten Nachrichten; bestehende mobile Prüfertabellen-Überbreite unverändert.

Drei Laufzeitdateien im Projektordner zum Nutzerupload bereitgestellt; keine neue Migration, kein Agenten-Upload, keine Aktivierung oder produktive Abnahme. Der neue Controller ist ausschließlich im lokalen Testserver zugeordnet, noch nicht in Produktionsrouten registriert. Bestehender Wenzel-Controller und Routen bleiben unverändert. Vor Registrierung: übrige Dokumentaktionen, sämtliche Links und offene Altformulare, öffentliche Datei-/PDF-Integrität, administrative Versandklärung und Zielabnahme vollständig anbinden. Bestehende Prüfermails enthalten nur die Dokument-ID, der vorbereitete GET-Controller verlangt zusätzlich einen expliziten Mandanten-/Angebotsbezug; kompatiblen Auflösungsweg noch nachweisen. Die Angebots-Routengrenze schützt `/system/offers`, nicht pauschal `/system/documents`; keine allgemeine Dokument- oder Mandantenfreischaltung aus diesem Paket ableiten. [Uploadumfang, Grenzen und Rückweg](../_manual/angebotsdetail-dokumentaktionen-http.md).


## 17.10.2026 – OP-008: Kundendokument-Vollanschluss für Nutzerupload

Alle vier beauftragten Bereiche lokal verbunden: Bearbeiten/Neuanlage/Restore/Upload und Versand, bestehende Links und öffentliche PDF-/Dateiabrufe, administrative Versandklärung sowie vollständige deklarative Dokumentrouten. Die zuletzt bestätigten alten Formulare zeigen erhaltene Eingaben und einen dauerhaften `Ui::alert`; erst die erneute Aktion mit aktueller Signatur schreibt. Nicht mehr zulässige Auswahlen/entzogene Rechte umgehen keine Prüfung. Alte Klartexte bleiben im bestehenden Angebots-Mail-Editor wörtlich. WeMail-Rücksprung mit gleichem Ziel/Text im gemeinsamen Kopf; Felder erhalten. Historische Prüfernachweise bleiben bei geändertem Angebotsbezug lesbar und unverändert.

103 HTTP-, 173 native Datenbank/PDF/Migrations-, 128 Benachrichtigungs-, 151 Seitensnapshot-, 22 Textadapter- und 34 Desktop-/Mobil-Browserprüfungen bestanden; unveränderte Rechte-/Aktionsregressionen aus dem selben Arbeitspaket bleiben gültig. PDF-Pixel und Anlagenbytes gleich. Keine echten Nachrichten. Bestehende mobile Tabellenbeschränkungen und synthetischer äußerer Browserrahmen sind dokumentiert.

Nach frischem lesendem Server-/Paralleldiff im Projektordner bereitgestellt. Neue Migration 455; 453/454 unveränderte Voraussetzungen. Kein Upload, keine Aktivierung oder produktive Abnahme. Vor Freigabe tatsächliche Mandantenzuordnung einschließlich zwischenzeitlicher NULL-Datensätze, Schema, Rollen und Zielansichten prüfen; `--prepare` weist unbekannte Dokumente nicht automatisch zu. [Uploadumfang](../_manual/kundendokumente-vollanschluss-upload.json), [Betrieb und Nachweise](../_manual/kundendokumente-vollanschluss.md).

### Offene Abschlusskriterien dieses Gesamtpakets

| Umfang | Stand | Abschlusskriterium |
| --- | --- | --- |
| Aktionen, Links, PDF/Dateien, Versandklärung | Vollständig lokal geprüft und im Uploadpaket enthalten | Nutzerupload und tatsächliche Zielsystemabnahme |
| Alte unsignierte/abgelaufene Formulare | Nutzerfreigabe umgesetzt; Eingabeerhalt, frische Signaturen und expliziter Submit lokal geprüft | Ausgelieferten Stand im Zielsystem bestätigen |
| WeMail-Kundenanhänge | Quelle/Rechte/Replay/Dateien und Lease verbunden; genehmigter Kopf-Rücksprung auf Desktop/Mobil geprüft | Tatsächliche Zuordnungsansicht nach Upload prüfen; kein ungefragter Microsoft-Testimport |
| Daten und Betrieb | Additive Migration/Prüfwerkzeug und Umschaltschutz bereitgestellt | Unbekannte Eigentümer konkret klären, neue NULL-Zuordnungen additiv nachführen, Rechte/Schema sichern, Vorbereitung und getrennte Aktivierung |
| Produktive Abnahme | Nicht erfolgt | Lesende Zielabnahme; schreibender/versendender Fachtest nur mit konkret autorisiertem Fall |


## 17.10.2026 – OP-008: Upload nachgewiesen, Schemaergänzung bereitgestellt

Späterer Stand zur obigen Abschlussliste: Alle 65 gemeinsamen Dokument-/KV-Dateien auf dem Server bytegleich zum aktuellen Projekt. Die produktive Datenbank enthält die inspizierten Tabellen aus 453/454/455, aber keine Dokument-Mandantenspalte; Bindung leer, Dokumentmodus nicht aktiviert. Migration 456 ergänzt Spalte/Index additiv und NULL-kompatibel, ohne Zuordnung/Rechteänderung/Aktivierung. Zwölf isolierte Schemaprüfungen plus 154 native Dokumentregressionen bestanden; Ergänzung zum Nutzerupload im normalen Projektordner. Keine produktive Migration durch den Agenten.

| Noch offen | Abschlusskriterium |
| --- | --- |
| Migration 456 | Nutzerupload und gezielte Ausführung nach Schema-/Sicherungsprüfung; Spalte und Index im Ziel nachweisen |
| Konkrete Eigentümerzuordnung | Nutzerentscheidung zu 24 geprüften Dokumenten, davon 13 Uploads ohne Angebots-/Firmenbezug; spätere neue Dokumente separat prüfen; keine pauschale Zuweisung |
| Angemeldete Zielabnahme | Nutzer meldet sich an oder erlaubt den vom automatischen Review blockierten Microsoft-Anmeldeaufruf; anschließend Desktop/Mobil, Links und Assets lesend prüfen |
| Vorbereitung und Aktivierung | Aktuelle Bezüge/Rechte/Hosts und auslaufende Altanfragen prüfen; gesonderte Freigabe nach vollständigem Kompatibilitätsnachweis |
| Produktiver Fachtest | Nur konkret autorisierte Datensätze und festgelegte Empfänger; kein ungefragter Versand |

[Umfang und Betrieb](../_manual/kundendokumente-vollanschluss.md), [Ergänzungsmanifest](../_manual/kundendokumente-schema-ergaenzung-upload.json). Keine produktive Mandantenfähigkeit oder NIS2-Konformität behauptet.

## 17.10.2026 – OP-008: Eigentümerentscheidung umgesetzt, angemeldete Vorprüfung

Nutzerbestätigung „Ja, alle 24 gehören Wenzel“ in explizitem ID-/Prüfsummenplan festgehalten; erneut unveränderter Serverbestand nachgewiesen. Eigenes CLI und Dienst zur atomaren, aktuellen Sysadmin-geprüften Zuordnung im Projektordner bereitgestellt. 38 isolierte Datenbankfälle bestanden; keine Inhalte/Zeitstempeländerung, keine automatische Zuordnung späterer Dokumente, keine Aktivierung. **Fachliche Eigentümerentscheidung erledigt; produktive Zuordnung steht noch aus.** Migration 456 fehlt weiterhin produktiv.

Nutzeranmeldung erfolgt. Bestehende Übersicht sowie Detail-/Bearbeitungsseite auf Desktop und Mobil lesend kontrolliert. Rücksprung/Editoren vorhanden; kein produktiver Schreib- oder Versandtest. Zielabnahme der noch inaktiven Mandantenrouten, Rechte-/Hostmatrix, öffentlicher Ausgaben und Versandklärungszustände weiterhin offen. Bestehende mobile Versionstabelle schneidet Spalten ab; Desktop-Feldkanten Kunde/Ansprechpartner rund 11,46 Pixel versetzt, unverändert belassen.

Nächste Schritte: [begrenzten Zusatzumfang](../_manual/kundendokumente-bestandszuordnung-upload.json) durch Nutzer hochladen, Migration 456 gezielt ausführen und tatsächlichen Operator für die bereits bestätigte Zuordnung verwenden. Anschließend Bezüge/Rechte/Hosts und Altanfragen erneut prüfen; Vorbereitung/Aktivierung erst separat nach vollständigem Kompatibilitätsnachweis. [Betriebsanleitung](../_manual/kundendokumente-vollanschluss.md). Keine erneute pauschale Eigentümerfrage erforderlich.

## 17.10.2026 – OP-008: Zusatzpaket/Schema im Ziel, Zuordnung ausführungsbereit

Vier Zusatzdateien servergleich bestätigt; Migration-456-Struktur (nullable Spalte und Index) vorhanden. Alle 24 bestätigten Dokumentzeilen unverändert, weiterhin NULL-Eigentümer; Bindung leer. Private Einzelfallsicherung erstellt und gehasht. Nutzerentscheidung zur tatsächlichen Sysadmin-Identität für das Audit ausstehend; keine neue Eigentümerfrage, keine Rollenvergabe. „WeConnect Admin“ aktiv/globaler Sysadmin, „Werner Moritz“ ohne globale Rolle. Nach Antwort vorhandenes CLI zunächst prüfen, genehmigte begrenzte Zuordnung ausführen und unabhängig verifizieren. Nutzer-Browsersitzung inzwischen abgelaufen; Zielabnahme/gesonderte Aktivierung weiterhin offen. [Betriebsstand](../_manual/kundendokumente-vollanschluss.md).

## 17.10.2026 – OP-008: bestätigte Dokument-Eigentümer produktiv übernommen

Akteur ausdrücklich als „WeConnect Admin“ bestätigt und aktuell als globaler Sysadmin geprüft. Nach erfolgreichem Nur-Lese-Prüflauf exakt 24 genehmigte Dokumente unter privater Sicherung Wenzel zugeordnet. Unabhängig nachgewiesen: 24 Eigentümer, 24 unveränderte vollständige historische Zeilenprüfsummen, 24 korrekte Akteurs-/Planaudits, null Bezugsfehler. Ausführung über vorhandenes PHP 8.5.11; Standard-CLI 8.3.6 scheitert am unveränderten Plattformschutz. Kein Versand, Rechteumbau oder Inhaltswechsel.

**Erledigt:** Zusatzupload, Mandantenschema, konkrete Eigentümer-/Akteursentscheidung und produktive Zuordnung. **Offen:** Rollen/Hosts/Altanfragen prüfen, Altformular-Vorbereitung (Bindung weiterhin leer), verbleibende Zielabnahme und getrennte Betriebsaktivierung. Kein automatischer Eigentümer für später neu entstandene Dokumente. [Produktiver Nachweis](../_manual/kundendokumente-vollanschluss.md).


## 17.10.2026 – OP-008: Altformular-Vorbereitung abgeschlossen, Aktivierungsvoraussetzungen konkretisiert

24 Versionsbaselines unter bestätigt handelndem WeConnect Admin produktiv vorbereitet und unabhängig geprüft; Dokumente/Zeitstempel erhalten, Audit 3070955, technische Dokumentaktivierung weiterhin aus. Private Metadatensicherung und 68 servergleiche Dateien nachgewiesen. Keine Rechte- oder Layoutänderung.

**Erledigt:** Altformular-Baselines und Wenzel-Bindung. **Offen:** technische Freigaben (`offers`/Aktionsrichtlinie aus, `customers`/`documents` fehlen), Belegung der elf neuen Aktionsrechte, Datenrechte und bestehende Anzeige-/Downloadrechte abgleichen, ein aktives Bestandskonto ohne Wenzel-Rolle klären, vor Deployment begonnene Anfragen nachweislich auslaufen lassen, verbleibende Host-/Link-/PDF-/Oberflächenabnahme und getrennte Aktivierung. Konkrete neue Rechtebelegung und Kontozuordnung beim Nutzer angefragt; keine Wiederholung bereits geklärter Eigentümer-/Akteursfragen. [Betriebsstand und Abschlusskriterien](../_manual/kundendokumente-vollanschluss.md).


## 18.10.2026 – OP-008: bestätigte Rollenrechte und Personenzuordnung produktiv umgesetzt

Nutzerentscheidungen zur Erstbelegung und Innendienst-Zuordnung umgesetzt. 55 Dokumentrechteentscheidungen für fünf Wenzel-Rollen gespeichert; Zielkonto hatte bereits aktive Mitgliedschaft und erhält Innendienst. Bestehende Verwaltungsdienste, aktueller bestätigter Sysadmin, Versionsschutz und private Sicherung. Unabhängig geprüft: fünf Rollen-Audits und ein Mitgliedschaftsaudit, 24 unveränderte Dokumentzustände, alle übrigen Rechte/Freigaben unverändert. 76 Dateien servergleich; keine Laufzeitänderung, kein Upload oder Versand.

**Erledigt:** bestätigte elf Aktionsrechte und konkrete Wenzel-/Innendienst-Zuordnung. **Offen:** angefragte Kunden-/Dokument-Datenrechte und drei Anzeige-/Downloadentscheidungen; technische Bereichs-/Aktionsfreigaben, Altprozessnachweis, verbleibende Zielabnahme und separate Aktivierung. Bereits beantwortete Fragen nicht erneut stellen. [Betriebsstand und Nachweise](../_manual/kundendokumente-vollanschluss.md).


## 18.10.2026 – OP-008: bestätigte Daten- und Leserechte fertig vorbereitet

Nutzerbestätigung umgesetzt: Kunden lesen für fünf Wenzel-Rollen, Dokumente schreiben für vier Rollen bzw. lesen für Lesender Zugriff, drei bestehende Anzeige-/Downloadrechte ergänzt. Bereichseinträge Kunden/Dokumente ausschließlich ausgeschaltet vorbereitet. Bestehende Verwaltungsdienste, aktuelle Sysadmin-/Versionsprüfung, private Sicherung und 13 geprüfte Audits. Unabhängiger Vergleich bestätigt exakt zehn Datenrechte/drei Aktionsänderungen, 24 unveränderte Dokumentzustände und unveränderten übrigen Bestand. 79 Dateien servergleich; keine Laufzeitänderung oder Betriebsaktivierung.

**Erledigt:** sämtliche bisher konkret angefragten Aktions-, Daten-, Lese- und Personenzuordnungen. **Offen:** Auswirkungen technischer Freigaben, Altprozessnachweis, verbleibende Host-/Link-/PDF-/Oberflächenabnahme und gesonderte Aktivierung. Keine erneute Rückfrage zu bestätigten Belegungen. [Nachweise und Abschlusskriterien](../_manual/kundendokumente-vollanschluss.md).


## 19.10.2026 – OP-008: Aktivierungsvorprüfung, Originalablage ausdrücklich einbezogen

79 Dateien und 17 Kontrollbedingungen erneut serverseitig lesend bestätigt; 24 Dokumentzustände und vorbereitete Rechte unverändert. Nutzer genehmigt die bestehende Originalablage samt Jahresauswahl in Ausschreibungen bei der späteren Dokumentaktivierung. Separate allgemeine Angebots-Routenumschaltung bleibt aus. Angemeldete Desktop-/Mobilprüfung von Dokumentdetail und schmalem Bearbeitungsformular erfolgt; Browser nach Verbindungsabbruch wieder verbunden, Größenänderung zurückgesetzt. Bestehender mobiler Tabellenüberlauf bleibt dokumentiert.

**Offen:** belastbarer Altanfragen-/Webhandler-Nachweis, verbleibende Rollen-/Host-/Link-/PDF-/Import-/Oberflächenabnahme, aktuelle Voraktivierungsprüfung und anschließende getrennte Aktivierung/Abnahme. Null Leases und die begrenzte Prozesssicht genügen nicht als Altanfragen-Nachweis. Kein produktiver Schreibvorgang, Upload oder Versand. [Aktueller Betriebsstand und Nachweise](../_manual/kundendokumente-vollanschluss.md).


## 19.10.2026 – OP-008: konkrete Schreibrechteabweichung vor Aktivierung entdeckt

Read-only-Projektion über 21 Konten/24 Dokumente: 20 aktive Benutzer behalten alle Lese-/Downloadzugriffe, deaktiviertes Konto ausgeschlossen. Zwei Kundenbetreuer verlieren jedoch Schreibaktionen an acht angebotsgebundenen Dokumenten durch die zusätzliche Angebots-Objektschreibprüfung. Dokumentrechte und Datenstufen sind vorhanden; Entscheidung „Dokument-Schreibrecht plus Angebots-Lesezugriff“ versus „zusätzlich Angebots-Schreibzugriff“ beim Nutzer angefragt. Keine neue Rechtebelegung stillschweigend geändert.

Weitere Nachweise: CGI statt FPM als Web-SAPI identifiziert, neuer PHP-8.5-CGI-Prozess beim normalen Seitenaufruf beobachtet; kein alter CGI-Prozess im sichtbaren Bestand, Hosting-Konfiguration weiterhin nicht vollständig einsehbar. Alle 20 Upload-Dateisnapshots bestehen. Freigegebene Bestandsansicht, interner Dateiabruf und öffentliche Landingpage lesend geprüft; keine Nachricht oder öffentliche Downloadbuchung. **Offen:** Rechteentscheidung und gegebenenfalls Korrektur, verbleibende aktive Zielpfade/PDF-/Importabnahme, abschließende Betriebsprüfung und separate Aktivierung. [Details und Grenzen](../_manual/kundendokumente-vollanschluss.md).


## 19.10.2026 – OP-008: bestätigte Dokumentrechte mit Angebots-Lesezugriff bereitgestellt

Die vorherige Rechteentscheidung ist beantwortet: eigene Dokumentrechte und Dokument-Schreibzugriff plus Lesezugriff auf das konkrete Angebot. Gemeinsame Autorisierung und Neuanlage-/Uploadanzeige angepasst, keine Angebotsrechte/Zuordnungen geändert. Drei Laufzeitdateien isoliert geprüft und nach zweimaligem lesendem Serverabgleich im normalen Projektordner für Nutzerupload bereitgestellt. Gezielte Regression 114, Vollanschluss 154 native/111 HTTP, Benachrichtigung 128 und Seitendaten 151 Prüfpunkte bestanden. Lesende Produktionsprojektion bestätigt für beide betroffenen Kundenbetreuer Schreibzugriff auf alle 24 Dokumente; Lesende und deaktivierte Konten unverändert eingeschränkt.

**Offen bis Abschluss:** Nutzerupload dieses Nachtrags und Nachweis des geladenen Stands; abschließende Betriebs-/Altanfragenkontrolle; separate technische Aktivierung; vollständige Zielabnahme der aktiven Dokument-/Originalablagepfade einschließlich PDF/Import und dokumentierter Desktop-/Mobilbefunde. Keine Aktivierung oder Nachricht durch diesen Nachtrag. [Umfang, Nachweise und Rückweg](../_manual/kundendokumente-vollanschluss.md#bestätigte-dokumentrechte-mit-angebots-lesezugriff-19102026).


## 19.10.2026 – OP-008: Dokumentaktivierung und abgegrenzter Audit-ID-Nachtrag

Aktivierung 11:51:55 nach Dateiabgleich, Rechte-/Relationsprüfung, privater Sicherung und Request-Schutz. Der ausdrücklich genehmigte synthetische Anlagetest zeigte einen im früheren PDO-Testaufbau fehlenden Produktionseffekt: automatische `change_logs`-INSERTs überschreiben `lastInsertId()`. Kein Testdatensatz und keine Nachricht entstanden; alle 24 Bestandsdokumente unverändert. Seit 11:58:16 sind Dokumentbetrieb und Originalablage ausgesetzt, die ausgewählte Mandantengrenze bleibt bestehen. Kein allgemeiner Angebotswechsel und keine Rechteänderung.

Acht Laufzeitdateien korrigiert und im Projektordner bereitgestellt; bestehende tabellenspezifische ID-Ermittlung verwendet. 162 native und 111 HTTP-Prüfungen mit echtem Audit-Adapter, 58 Originalablageprüfungen mit Audit sowie 154 normale PDO-Regressionen bestanden. Kein Layout-/Asseteingriff. Abschlusskriterium: Nutzerupload dieses Pakets bestätigen, aktuellen Serverstand prüfen, Bereich/Wiederaufnahme auditiert freigeben, bereits genehmigten synthetischen Fall einschließlich PDF, Upload, Wiederherstellung, Freigabe, maximal drei fest begrenzten Testmails, öffentlichem Abruf/Widerruf und Originalablage vollständig abnehmen. Bestehende Mobil-/Layoutbefunde bleiben offen. Freigaben und Testempfänger nicht erneut erfragen.

Details und Nachweise: `_manual/kundendokumente-vollanschluss.md`, `_manual/kundendokumente-audit-id-upload.json`, `_docs/mandantenfaehigkeit/kundendokumente-audit-id-2026-10-19/`.

## 19.10.2026 – OP-008: Wiederaufnahme und produktive Teilabnahme

Dokumentbetrieb und Originalablage seit 12:09 Uhr wieder aktiv; acht Korrekturdateien serverseitig bestätigt. Synthetisches Dokument 28 angelegt, bearbeitet und als Version 3 aus Version 1 wiederhergestellt. Alle 24 Bestandsdokumente unverändert, null Testmails. Vollständige Produktivabnahme offen: Angebot 732 gehört seit einer späteren Änderung zu einem anderen Kunden, deshalb sperrt die Relationsprüfung das Testdokument korrekt; angepasster Testbezug zur Entscheidung vorgelegt. Keine Rückänderung am bestehenden Angebot und kein erneuter Uploadbedarf für die acht bereits verifizierten Laufzeitdateien. Abschlusskriterium: angepasster synthetischer Fall, restliche aktive Ausgabe-/Upload-/Freigabe-/Versand-/Originalablagewege und offene visuelle Befunde abgenommen. Details: `_manual/kundendokumente-vollanschluss.md`.

## 19.10.2026 – OP-008: genehmigter Dokumenttest ohne Angebot

Dokumentbetrieb und Originalablage aktiv. Genehmigter Test ohne Angebotsbezug ausgeführt: PDF, interne Freigabe, interner Versand, Freigeben und Senden, Widerruf, Upload und Originalablage bestätigt. Genau drei Testmails ausschließlich an weconnect@wenzel-logistics.com als sent protokolliert; keine weitere Testmail zulässig. Testlink widerrufen, alle 24 Bestandsdokumente unverändert. Vollständige Abnahme bleibt wegen zweier browserseitig blockierter Dateiabrufe und offener visueller Nachweise ausstehend. Dokumente 28/29/30 und Original 1 bleiben als Testnachweise erhalten. Abschlusskriterien: blockierte Browser-Dateiempfänge sowie offene visuelle Befunde/fester mobiler Detailnachweis; Sonderfälle nur im belegten isolierten Umfang. Details und Nachweise: `_manual/kundendokumente-vollanschluss.md`.


## 19.10.2026 – OP-008: Kundendokument-Teilpaket produktiv abgenommen

**Aktuell 19.10.2026 – Kundendokument-Teilpaket produktiv abgenommen:** Dokumentbetrieb und Originalablage aktiv; genehmigte Layoutkorrekturen im Zielsystem auf Desktop/Mobil abgenommen. Nutzer bestätigt alle drei Testmails sowie Speichern und Öffnen des öffentlichen PDFs vor Widerruf; Originaldownload bereits separat bestätigt. Testlink bleibt widerrufen, keine weitere Testmail und kein weiterer Laufzeitupload erforderlich. Letzte DB-Bestandskontrolle unverändert 13:14 Uhr. Die WeMail-Postfachabweichung bleibt als separater, ungeklärter Befund offen; übrige Mandanten-Arbeitspakete bleiben eigenständig. Die Versandklärung und Altformular-/Schutzfälle behalten ihre isolierten Prüfnachweise; keine erzwungenen produktiven Fehlerfälle. [Abschluss und Belegquellen](../_manual/kundendokumente-vollanschluss.md#abschluss-der-kundendokument-abnahme--19102026).


## 19.10.2026 – OP-008: Angebotsdokumentquellen und Adresskarten vorbereitet

**Fortsetzung 19.10.2026:** Quellen-Lesestand und bestätigte Adresskarten-Zuordnung lokal geprüft und in vier Laufzeitdateien bereitgestellt (33/39/16 Prüfungen). Kein Upload/Aktivierung; vollständige Dokumentübersicht und Originalmail-Zuordnung weiterhin offen. Details: `_manual/angebotsdokumente-quellen-adresskarten.md`. Die produktive Kundendokument-Abnahme bleibt abgeschlossen. Der aktuelle Server enthält 139 Angebotsdeklarationen, davon 67 noch ohne `tenantReady`; das neue lokale Kartenpaket reduziert ausschließlich diese Zahl auf 66. Die Zahl ersetzt weder Workflow- noch Zielabnahme. [Konkreter Anschlussstand](../_manual/angebotsdokumente-quellen-adresskarten.md).


## 19.10.2026 – OP-008: Originalmail-Anschluss isoliert geprüft

Technischer Originalmail-Weg einschließlich bestehender Inbox, Altlink-Rückführung, signiertem POST, exakter Mailquelle und atomarem Speichern/Audit isoliert umgesetzt. 60/57 Datenbank-, 30 Controller-/Seitendienst- und 18 Renderingfälle bestanden; Desktop/Mobil verglichen. Kopf-Rücksprung und einmalige Bestätigung alter Links ausdrücklich genehmigt. Neu nachgewiesener bestehender Tabellenfehler wartet auf konkrete Designentscheidung. Keine Laufzeitbereitstellung, kein Upload, keine Aktivierung. Abschlusskriterien: Designentscheidung/Korrektur, finale Paketprüfung und Serververgleich, Bereitstellung, Nutzerupload und Zielabnahme; vollständige Angebots-Dokumentübersicht danach weiter offen. [Arbeitsstand](../_manual/angebots-originalmail-mandanten.md).


## 19.10.2026 – OP-008: Originalmail-Paket zur Auslieferung bereitgestellt

Zusätzliche Tabellenkorrektur ausdrücklich genehmigt und mit gemeinsamem responsiven Kartenmuster/Ui-Button für die Mailauswahl am bestehenden Angebot umgesetzt. Andere Lead-/Mailansichten erhalten. Vier Bildschirmbreiten und sieben Zustände einschließlich Langtext und Altlink geprüft; vorherige Darstellungsabweichung lokal beseitigt. Sieben Laufzeitdateien im Projektordner, abgegrenztes Uploadmanifest und Server-Rückwegsreferenz vorhanden. **Offen:** Nutzerupload und lesende Zielabnahme der Oberfläche; vollständiger Anschluss der Angebots-Dokumentübersicht; getrennte Angebotsaktivierung und ausdrücklich autorisierter Live-Importtest. Keine Produktivänderung oder neue Testmail. [Übergabe](../_manual/angebots-originalmail-mandanten.md).


## 20.10.2026 – OP-008: Dokumentübersicht, gemeinsame Datenaufbereitung

Vorherige Quellen-/Adresskarten- und Originalmail-Pakete auf dem Server bestätigt; Originalmail-Oberfläche noch nicht produktiv abgenommen, weil der Prüftab zur Anmeldung führt. Neue Datenaufbereitung mit einer gemeinsamen Lesemomentaufnahme isoliert geprüft (56 neue + 33 Quellen + 154 bestehende Kundendokument-Fälle) und in drei Laufzeitdateien für Nutzerupload bereitgestellt. Angebots-Panel bei 100 synthetischen Dokumenten 1.736 → 67 Abfragen, gleiche Daten/Rechte; kein neuer Runtime-Cache. **Offen:** Nutzerupload dieses Nachtrags und lesende Zielkontrolle; Kartenwerkzeug-Lesen/PDF/Speicherwege mandantengebunden anschließen; bestehende Dokumentansichten/Links/Route integrieren und Desktop/Mobil abnehmen; allgemeine Angebotsaktivierung separat. Vorhandene Ansichten und Route bleiben unverändert. Keine zusätzliche Testmail oder operative Änderung. [Abschlusskriterien und Nachweise](../_manual/angebotsdokumente-lesemodell.md).


## 20.10.2026 – OP-008: Originalmail-Oberfläche im Zielsystem abgenommen

Nach Nutzeranmeldung lesende Zielprüfung der genehmigten Tabellen-/Kopfkorrektur abgeschlossen: 1280/390/320 CSS-Pixel, zwei vorhandene synthetische Nachrichten, leere Auswahl, Assetversionen nach normalem Neuladen und Rücksprung zum richtigen Angebot. Kein Import, keine Mail und keine Angebotsaktivierung. Die neue mandantengebundene Importaktion bleibt nur isoliert geprüft. Separate Bestandsbefunde: globale Seitennavigation bei 320 px intern horizontal scrollbar; Shared-Postfachabweichung weiterhin ungeklärt, ausdrücklich gewählte persönliche Quelle in diesem Ablauf korrekt. **Offen:** Upload/Zielkontrolle des dreiteiligen Lesemodell-Nachtrags, Kartenwerkzeug-Mandantenanschluss, vollständige Dokumentseiten-Anbindung und anschließende getrennte Aktivierung/Abnahme. [Nachweise und genaue Grenzen](../_manual/angebots-originalmail-mandanten.md#lesende-zielabnahme-am-20102026).


## 20.10.2026 – OP-008: Kartenwerkzeug, Rechte und Leser vorbereitet

Ausgelieferten Kartenablauf und aggregierten Bestand lesend geprüft: zwei Karten, zwei Lead-Zuordnungen, beide Bilder vorhanden; `customer_address_maps.tenant_id` fehlt noch. Vier eigene Kartenrechte bestätigt und mit mandantengebundenem Leser isoliert umgesetzt. 74 neue plus 39 bestehende Kartentests bestanden; drei neue Klassen zum Nutzerupload im Projektordner. Kein Upload/Route/Schreibanschluss und keine Aktivierung. Bestätigt für die Fortsetzung: Kopf-Rücksprung, reine Excel-/CSV-Textarea als Ausnahme und einmaliger Altformular-Vergleich mit erhaltenen Eingaben. **Offen:** Eigentümerschema/Index/Bestandsübernahme, Rechteadministration und bestätigte Erstbelegung, Speicher-/Löschweg und Versionsschutz, Mandantenbriefpapier, Seiten-/Routenanschluss und vollständige visuelle/Fachabnahme. Frühere Lesemodell-Dateien weiter nicht hochgeladen. [Konkrete Abschlusskriterien](../_manual/adresskarten-leseanschluss.md#offene-schritte-und-abschlusskriterien).


## 20.10.2026 – OP-008: Karten-Eigentümerschema und Bestandsübernahme bereitgestellt

Vorherige Kartenleser und dreiteiliger Angebotsdokument-Lesemodell-Nachtrag inzwischen serverseitig identisch bestätigt (06:04:12 UTC); frühere Upload-offen-Vermerke sind damit überholt, die vollständige Fach-/Zielabnahme bleibt offen. Zwei bisherige Karten und zwei Wenzel-Lead-Bezüge weiterhin ohne Eigentümerspalte. Additive Migration 461 sowie kontrollierte, ausdrücklich begrenzte Bestandszuordnung mit privater Sicherung und tatsächlichem Sysadmin-Akteur vorbereitet und zum Nutzerupload bereitgestellt. 68 neue Prüfungen, 74 Leser- und 39 Angebotszuordnungsregressionen bestanden. Keine produktive Migration/Zuordnung/Aktivierung. **Offen und Abschlusskriterium:** Schema und geprüften aktuellen Bestand vor Umschaltung kontrolliert übernehmen; vollständige Karten-Schreib-/Löschwege einschließlich kompatibler Dateiziele, Versions- und bestätigtem Altformularschutz, eigene Rechteverwaltung/Erstbelegung, Mandantenbriefpapier und Seiten-/Routenanschluss isoliert und im Zielsystem abnehmen. Anschließend vollständige Angebots-Dokumentseite und separate Aktivierung. Kundendokument-Abnahme bleibt abgeschlossen; keine zusätzliche Testmail. [Paket, Nachweise und Rückweg](../_manual/adresskarten-bestandszuordnung.md).


## 20.10.2026 – OP-008: Karten-Schreibdienst und Formularschutz bereitgestellt

90 neue Datenbank-/Datei-/Formularfälle, 74 Leser-/39 Angebotszuordnungsregressionen und zwei Bestands-Kartensuiten bestanden. Sechs Dateien zum Nutzerupload: additive Migration 462, tenantgebundene Dateiziele, Speichern/Löschen, Signatur-/Altformularbaustein, geschützter Bildabruf und enge Audit-ID-Korrektur im bisherigen Wenzel-Speicherweg. Bestehende Karten-ID/Zuordnungen und Löschsperren erhalten. Vorheriges Eigentümerpaket inzwischen hochgeladen; lesende Bestandsaufnahme 06:12:02 UTC weiterhin ohne Mandantenspalte, keine Migration/Zuordnung/Aktivierung. **Offen:** Rechteadministration/konkret bestätigte Wenzel-Erstbelegung; vollständige Controller-/Seiten-/JavaScript-Anbindung mit genehmigtem Altformularvergleich und Klärung eines nötigen Übergangs für alte Löschformulare; alle weiteren Dateileser/Zuordnungen, Angebots-/Lead-PDFs und Mandantenbriefpapier; gezielte Migrationen 461/462, aktuelle Bestandsübernahme, Desktop-/Mobil-/PDF- und freigegebene produktive Schreibabnahme. Danach vollständige Angebots-Dokumentseite und separate Aktivierung. Der neue Dateipfad darf vor vollständigem Leseranschluss nicht produktiv beschrieben werden. [Nachweise und Rückweg](../_manual/adresskarten-schreibanschluss.md).


## 20.10.2026 – OP-008: Angebots-Kartenbilder und Zuordnung angeschlossen

Vorheriges sechsdateiliges Schreibpaket serverseitig identisch bestätigt; keine Aussage über Migration/Aktivierung. Jetzt zwei Dateien zum Nutzerupload: `TenantOfferPdfMaps` nimmt alte/neue Mandantendateien unter gemeinsamer Lesesperre auf; `TenantOfferAddressMaps` prüft die Dateiidentität ohne Bildvollabruf. Bestehende Rechte, Sysadmin-Regel, öffentliche Host-/Tokenbindung, Kunden-/Mandantengrenzen, Reihenfolge und atomarer Audit erhalten. 42 PDF-Datenbank-, 45 Zuordnungs- und 16 Controllerprüfungen plus bestehende Karten-PDF-Suite bestanden; 125 synthetische Adressen auf vier identischen, visuell geprüften Seiten. Sieben PHP-Syntaxprüfungen. Keine neue Route, Migration oder Aktivierung.

**Offen/Abschlusskriterium:** Lead-PDF, alter Angebots-PDF-Weg und Einzel-PDF mit Mandantenbriefpapier vollständig anbinden, bevor neue Mandantendateien produktiv geschrieben werden; Rechteverwaltung/konkret bestätigte Erstbelegung, kompletter Seiten-/Formularanschluss, Migrationen und aktuelle Bestandsübernahme, Zielabnahme und konkret freigegebener synthetischer Produktivtest. Die alte Gesamt-PDF-Paritätssuite scheitert bereits unverändert an zusätzlichen Layout-Metadaten (gemeinsame Werte gleich); Erwartung vor Angebotsaktivierung separat aktualisieren und Gesamtvergleich nachweisen. Kundendokument-Abnahme bleibt abgeschlossen, keine weitere Mail. [Nachweise und Rückweg](../_manual/adresskarten-angebots-pdf.md).


## 20.10.2026 – OP-008: Karten-PDF mit Mandanten-Designbriefpapier vorbereitet

Nutzerentscheidung „Stattdessen ausschließlich Mandanten-Designbriefpapier“ umgesetzt in neuen Backenddiensten für Einzel-PDF und Lead-Kartenaufnahme. Kein Firmen-/globaler Dateifallback, bestehende ausdrückliche Designprofil-Vererbung bleibt erhalten; Lead-Berichtsbriefpapier separat. Autorisierung/Mandantendateien/Design gemeinsam aufnehmen, Rendering nach Commit und erneute aktuelle Rechteprüfung vor Rückgabe. Lead-Karten werden über eine private temporäre Datei verarbeitet, ohne neue Mengengrenze. 48 Datenbankfälle, 18 Rendererfälle, 74 Leserregressionen, zwei Bestandssuiten und neun Syntaxprüfungen bestanden. Ein/125 Adresssätze ergeben fünf visuell geprüfte Seiten; zehn Paarvergleiche und Text identisch zum frischen Serverrenderer. Fünf Laufzeitdateien im Projektordner bereitgestellt. Letzter Serververgleich 07:13:36 UTC bestätigt auch das vorherige Zweidateien-Angebotskartenpaket; keine Aussage über Migration/Aktivierung.

**Offen/Abschlusskriterium:** Die neuen Dienste noch an Kartencontroller und LeadPdfService anschließen, verbleibenden alten Angebotsleser berücksichtigen; Rechteadministration/konkrete Erstbelegung, vollständiger Seiten-/Formularanschluss, Migrationen 461/462 und aktuelle Bestandszuordnung, tatsächlich wirksames Briefpapier sowie Desktop-/Mobil-/PDF-Zielabnahme und konkret autorisierter Schreibtest. Keine neuen Mandantendateien vor vollständigem Leseranschluss. Vollständige Angebots-Dokumentseite und Aktivierung bleiben nachgelagert; bekannte Gesamt-PDF-Testabweichung separat offen. [Paket und Betriebsgrenzen](../_manual/adresskarten-design-pdf.md).
