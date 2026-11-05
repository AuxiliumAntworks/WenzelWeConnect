# Paket C – Angebote für weitere Mandanten: Konzept

Stand 03.11.2026. Grundlagen:
- Code-Inventar vom 03.11.2026 (lesend; die tragenden Befunde sind selbst nachgeprüft);
- `_manual/angebotsumschaltung-2026-10-16.md` (Entscheidung „keine Freigabe zur vollständigen Umschaltung“);
- Arbeitsliste OP-002 bis OP-014 in `../projektauftrag-mandantenfaehigkeit.md`;
- Pakete A, B-I und B-II-a, alle produktiv abgenommen.

Noch keine Umsetzung.

## Befunde

### Stand des Angebots-Mandantenwegs

- **Routen:** Unter `/system/offers` gibt es 140 Deklarationen; 75 sind mandantenfähig markiert, 65 nicht. Die nicht markierten verteilen sich so:
  - 19 Einstellungs- und Katalogrouten;
  - 16 Preisanfragen;
  - die gesamte Baustein- und Kalkulationsbearbeitung (`block-edit`, `load-block*`, `move`/`remove`/`renumber`/`clear-blocks`, `freight`, `service-groups`);
  - Übernahme aus Mail, KI-Adresse, Ladungsimport, Logistik-Wiederverwendung, Auswertung, Dokumentseite, Kontaktanlage aus dem Angebot.
- **Mit Mandantenweg und mandantenfähiger Route:**
  - Liste und Detail (verkürzte Pilotansicht);
  - Anlegen und Bearbeiten der Kopfdaten;
  - Kopie und Version, Freigabe;
  - PDF, Archiv, Download-Protokoll;
  - PDF-Mail, interne Mail, Link-Mail;
  - Status, Papierkorb, Kommentare, Notizen;
  - Kooperationen, Einzel-Downloads, Absatzpotenzial, Statistik.
- **Vorbereitet, aber nicht angebunden:**
  - die vollständige Detailansicht (`TenantOfferFullPageController`);
  - das Entfernen von Bausteinen (`TenantOfferBlockRemovalController`);
  - die Leistungsgruppen (`TenantOfferServiceGroupController`);
  - die Dokumentseite (OP-012).
- **Nur Wenzel-Weg:** Kalkulation und Bausteinbearbeitung, Preisanfragen, Übernahme aus Mail, Ladungsimport, KI-Adresse.
- **Vorbereitete Pakete:** Rund 80 Teilpakete unter `_manual/angebotsdetail-*`, `angebotsversand-*` und `angebotsportal-*` sind laut Paketdokument „lokal geprüft/bereitgestellt“, aber nicht hochgeladen oder abgenommen (OP-002, OP-005, OP-008, OP-009).

### Blocker für eine Freischaltung bei einem weiteren Mandanten

1. **Bestandsmandant:**
   - `TenantOfferRouteBoundary` (`app/Http/TenantOfferRouteBoundary.php:11`) sperrt im Angebotsmodus jede nicht markierte Angebotsroute, auch für Wenzel.
   - Eine Angebotsfreischaltung für Wenzel würde Kalkulation, Bausteine und Preisanfragen mit 403 sperren.
   - Wie bei den Kundendaten muss Wenzel bis zur gesonderten Umschaltung ausgenommen bleiben.
2. **Öffentliche Kundenlinks:**
   - Anonyme Aufrufe haben keinen Anfragekontext, deshalb ist `OfferReadMode` live dort aus (`app/Tenancy/OfferReadMode.php:12`).
   - `/angebot` nutzt dann den Wenzel-Portalweg, und `/angebot/access` antwortet „Kundenlink nicht verfügbar“ (`TenantPublicOfferController.php:52`).
   - Kundenlinks weiterer Mandanten funktionieren live damit nicht.
3. **Kalkulation und Bausteine:** Für weitere Mandanten nicht erreichbar, weil die Routen nicht markiert sind. Ein Angebot ließe sich nur mit Kopfdaten anlegen.
4. **Pfade außerhalb von `/system/offers`:**
   - Als Mandantenpfad markierte Routen außerhalb dieses Bereichs liefern für weitere Mandanten trotzdem 403 (`TenantAreaBoundary.php:28`).
   - Betroffen sind unter anderem `/system/documents*`, die Angebots-Einstellungen unter `/system/settings/*` (Vorlagen, Texte, Status, Briefpapier), `/system/tools/address-map*` und `/system/intermodal/*`.
5. **Voraussetzungen der Anlage:**
   - Ein neues Angebot verlangt ein dem Mandanten gehörendes oder freigegebenes anbietendes Unternehmen (`TenantOfferWriter.php:32`).
   - Die Freigabeprüfung kennt bisher nur Nummernkreis und Rollen; Unternehmen, Vorlagen und Postfach fehlen dort.
6. **Weitere Schalter fehlen in der Live-`.env`:** `TENANT_OFFER_STATUS_WRITES`, `TENANT_OFFER_TRASH`, `TENANT_OFFER_COMMENTS`, `TENANT_PUBLIC_OFFER_LINKS`. Der Live-Stand ist noch lesend zu prüfen.
7. **Adresskarten-Werkzeug:** nicht mandantengebunden (OP-012).
8. **Links von der Kundenseite:** `/system/offers?q=…` ohne `tenant=` führt im Mandantenweg zu 403, und die Kundenvorauswahl bei „Angebot anlegen“ geht verloren (`app/Views/customers/show.php:434`).

## Offene Nutzerentscheidungen

Beantwortet am 03.11.2026:
- **C1 – Ansatz Hybrid:**
  - Vorhandene, fertige Mandantenwege nutzen (PDF, Versand, Freigabe, Kopie, Nummernkreis).
  - Die bestehenden Wenzel-Wege für Kalkulation, Bausteine und Detailansicht mit Mandanten- und Rechteprüfung absichern und für weitere Mandanten öffnen; gleiche Oberfläche und gleicher Funktionsumfang wie bei Wenzel.
- **C2 – Erst Gesamtabgleich:**
  - Lesend feststellen, welche Dateien im Projektordner vom Server abweichen, und sie den Paketen zuordnen.
  - Für Paket C nur das Nötige bündeln, prüfen und hochladen; den Rest ausdrücklich zurückstellen.
- **C3 – Erstes Ziel „Angebot bis PDF“:** Anlegen, Kopfdaten, Kalkulation und Bausteine, Freigabe, PDF und Archiv für einen weiteren Mandanten. Versand per Mail und Kundenlink folgen in einem zweiten Schritt.

## Bestandsaufnahme C-I „Angebot bis PDF“ (03.11.2026, lesend, Kernstellen nachgeprüft)

**Ausgangslage:** Der Gesamtabgleich vom 03.11.2026 ergab Gleichstand zwischen Projektordner und Server. Paket C setzt auf diesem Stand auf; die Arbeitskopie heißt `wc-paket-c`.

**Sicherheitslage der bisherigen Wenzel-Wege:**
- Die Routen für Kalkulation und Bausteine prüfen den Mandanten nicht: `offer_id` kommt ungeprüft aus der Anfrage, alle Abfragen lauten `WHERE id=…`.
- `OfferSettingsController::freight` listet ohne Angebotsbezug die letzten 10 Angebote aller Mandanten (:442).
- `OfferController::blockEdit` leitet bei abweichender Angebotsnummer zum tatsächlichen Angebot weiter, auch über Mandantengrenzen (:706–708).
- Mehrere Wege schreiben per GET ohne CSRF: `remove-block`, `ensure-default-blocks`, `move-block`, `renumber-blocks`, das Entsperren über `OfferEditAccess::handleUnlock` und das automatische Einleitungs-Intro.

**Vorhandene Bausteine für die Absicherung:**
- `TenantOfferAccess`: `offer()`, `editable()`, `child()` und `sameTenantSource()` prüfen Mandant, Arbeitsbereich, Aktionsrecht, Objektumfang, Sperre und Freigabestand.
- `TenantOfferResources` für die Kataloge, `TenantOfferCalculationAccess::validate`.
- Vorbereitet, aber nicht angebunden:
  - `TenantOfferFullPageController`: rendert die unveränderte `offers/show` mit dem Mandanten-Datenvertrag `TenantOfferFullPageData`.
  - `TenantOfferServiceGroupController` und `TenantOfferBlockRemovalController`, beide mit signierten Formularen.

**Abweichungen für weitere Mandanten (aus dem Code):**
- Kontakt-Bausteine (`wenzel.contact_group` und weitere) lesen `wenzel_contacts`.
- Die Disponentenliste im Tagespreis- und Spot-Baustein ist global (`SpotPriceRequestService::dispatcherUsers`).
- Die Frachtseite und `ensureContactGroup` können **globale** Kataloge schreiben: Tarifkatalog (`push_offer_matrix_to_general`) und Bausteinbibliothek. `renumber` schreibt globale Strukturregeln.
- Nicht in `TenantOfferResources` erfasst, also faktisch global: Zuschläge, Tarifländer, SVS-Tabelle, globale Textvariablen, Länder, Lademittel, Intermodal- und Seefracht-Kataloge.
- Mandantenbezogen sind dagegen Tarifsätze, Zonenmodelle, Textvorlagen, Angebotsvorlagen und anbietende Unternehmen. Der Bausteineditor liest sie bisher ungefiltert; eine nicht freigegebene Auswahl würde später das Mandanten-PDF abbrechen (`TenantOfferPdfCatalogs::capture`).
- KI-Funktionen (KI-Adresse, Ladungsimport) senden Daten an einen externen Dienst. Der Ladungsimport sendet Kundenadressen ohne Mandantenprüfung.

**Mindestumfang C-I:**
- volle Detailansicht;
- `block-edit`, `freight`, `load-block`, `load-block-template`, `load-block-group`, `remove-block`, `move-block`, `clear-blocks`, `renumber-blocks`, `ensure-default-blocks`, `service-groups`;
- je nach Bausteintyp zusätzlich `price-requests/*`, `svs-insurance`, `freight-template`, `address-ai`, `loading-import`.

**Zentrale Absicherung:**
- **Prüfstellen:** am Eingang von `OfferBlockActionService` (8 Methoden), in `OfferController::blockEdit`, `OfferSettingsController::freight`/`freightTemplate`, `OfferServiceGroupService::authorize`, `OfferAddressAiContext` und `OfferLoadingImportContextService`.
- **Prüfung im Mandantenmodus:** Arbeitsmandant aus dem Anfragekontext, dann `TenantOfferAccess::editable()`, `offer()` bzw. `child()`.
- **Wenzel:** auf dem bisherigen Weg unverändert.

### Entscheidungen C-I (03.11.2026)

- **C4 – Detailansicht:** volle Wenzel-Ansicht über den vorbereiteten `TenantOfferFullPageController`, mit Daten und Rechten des Mandanten. Für weitere Mandanten noch nicht freigegebene Bedienelemente erscheinen deaktiviert mit Schloss und Tooltip (Muster aus den Kundendaten).
- **C5 – Gemeinsame Kataloge:** Weitere Mandanten nutzen sie nur lesend. Aktionen, die gemeinsame Kataloge ändern, erscheinen bei ihnen deaktiviert:
  - Übernahme einer Matrix in den allgemeinen Tarifkatalog;
  - Ergänzen der Bausteinbibliothek;
  - Ändern der Strukturregeln.
- **C6 – Kontakt-Bausteine:** zeigen bei weiteren Mandanten nur deren zugeordnete interne Kontakte.
- **C7 – Spezialfunktionen in C-I deaktiviert:** Tagespreis- und Spot-Anfragen an Disponenten, KI-Adresserkennung, KI-Ladungsimport, „Logistik aus anderem Angebot übernehmen“, „Kontakt aus dem Angebot anlegen“. Bei weiteren Mandanten erscheinen sie deaktiviert mit Hinweis; sie folgen in einem eigenen Schritt. Wenzel bleibt unverändert.

## Umsetzungsstand C-I (03.11.2026, Arbeitskopie `wc-paket-c`, nicht im Projektordner)

- **Wenzel ausgenommen:** `LEGACY_OWNER_PENDING` enthält jetzt auch `offers`.
- **Neue zentrale Prüfstelle `App\Tenancy\LegacyOfferTenantGate`:**
  - `offer()`, `block()` und `requireOffer()` prüfen Angebot bzw. Baustein mit `TenantOfferAccess`.
  - `tariff()` lässt gemeinsame Tarifsätze nur lesen (C5).
  - `denyInTenantMode()` sperrt die C7-Funktionen.
  - Ohne Angebotsmodus ist die Prüfstelle wirkungslos.
- **Abgesichert:**
  - Bausteindienst (8 Einstiege), Baustein-Editor, Frachtseite und Frachtvorlage;
  - Frachtspeichern (Tarifsatz-Rechte, keine Übernahme in den allgemeinen Katalog);
  - Frachttexte, Lademittel, Preiseinheit und Sperrigkeit (Dienst-Sperre ersetzt durch Mandantenprüfung);
  - automatische Bearbeiterzuordnung (C6).
- **Freigegeben:** 18 Routendeklarationen (12 Pfade). Entfernen von Bausteinen und Leistungsgruppen laufen im Mandantenmodus über die vorbereiteten signierten Controller. Die Detailansicht ist die volle Ansicht (C4).
- **Deaktiviert dargestellt (C4/C7):**
  - in der Detailansicht: Logistik übernehmen, Dokumente, Baustein anlegen, Vorlagen administrieren, Firmeneinstellung, Lead öffnen, Kundenbetreuer-Änderung;
  - im Baustein-Editor: Preisanfrage anfragen/laden, Disponentenauswahl, SVS-Staffel, KI-Adresse, KI-Ladungsimport, Kundenadresse laden;
  - im Formular: Neuen Ansprechpartner anlegen;
  - in der Sperrseite: Logistik übernehmen;
  - in den Kommentaren: Lead öffnen.
  - `TenantAreaBoundary::opens()` berücksichtigt dafür die Routenfreigabe (`Router::tenantReadyPath`).
- **Freigabeprüfung Angebote:** zusätzlich „Anbietendes Unternehmen für den Mandanten“ und „Angebotsvorlage für den Mandanten“.
- **Angebotsliste ohne `tenant=`:** Weiterleitung auf den aktuellen Arbeitsmandanten. Die Neuanlage übernimmt `customer_id` als Vorauswahl.
- **Gegenprüfung des Inventars:** „Neu nummerieren“ und das Laden von Kontaktbausteinen schreiben nur einmalige Standardeinträge. Die gemeinsamen Kataloge ändern sie nicht.
- **Prüfstand:** 226 von 228 betroffenen Bestandstests gleich. Zwei Routentests prüfen jetzt C1/C7 strenger. Der Klassenimport-Check ist grün.
- **Offen (Stand 04.11.2026):** Ablauftest, Wenzel-Vergleich und Desktop/Mobil sind erledigt (siehe „Prüfstand C-I“). Offen sind der lesende Serverabgleich der 36 Laufzeitdateien, die Sicherung, die Übergabe in den Projektordner mit Uploadliste und die Freigabe-Prüfung (Angebotsfreigabe anfordern/erteilen) im Ablauftest.

### Weitere Entscheidungen und Festlegungen C-I (03.11.2026)

- **C8 – Angebotsrechte in der Grundausstattung:**
  - Die Grundausstattung richtet für jeden Mandanten Bereich und Richtlinie Angebote (geschlossen) sowie die bestätigten Angebots-Rollenstandards ein.
  - Die Werte entsprechen dem Live-Stand bei Wenzel (OP-004, `_manual/35-mandantenverwaltung-produktiv.md`): Datenstufe 3, Leser 2; Objektumfang Kundenbetreuer und Leser `all_read`, sonst `all_write`; 39 Aktionswerte je Rolle aus `OfferRoleDraftCatalog`.
  - Freischalten bzw. Sperren von Angeboten öffnet bzw. schließt die Richtlinie.
- **C9 – Hinweistexte:**
  - Der Pilothinweis „Lokaler Mandantenmodus“ auf der Angebotsliste entfällt; die Mandanten-Kennzeichnung bleibt.
  - Der Formularsatz zur Unternehmensvorauswahl lautet bei weiteren Mandanten „Wählen Sie das anbietende Unternehmen Ihres Mandanten.“
- **C10 – Lagerlogistik-Katalog:** Die Grundausstattung legt einen leeren Katalog an (Zeile „Lagerlogistik-Katalog“); die Pflege für weitere Mandanten folgt mit den Einstellungen. Die Frage wurde auf Wunsch des Nutzers erneut gestellt und gleich beantwortet.
- **Abgeleitete Festlegungen (aus dem Code):**
  - Versand für weitere Mandanten (PDF-Mail, interne Mail, Link-Mail, Kooperationsmail, Kundenlink) bleibt nach C3 hinter dem neuen, standardmäßig ausgeschalteten Schalter `TENANT_OFFER_DELIVERY` gesperrt (`TenantOfferRouteBoundary::DELIVERY`). Die Schaltflächen erscheinen deaktiviert.
  - Neue Freigabevoraussetzungen für Angebote: anbietendes Unternehmen, Angebotsvorlage und Mandantendesign (Grunddesign und eigenes Profil), weil Anlage und PDF sonst scheitern.

### Entscheidungen C-I vom 04.11.2026

- **C11 – Leistungen aus dem zentralen Katalog im Mandanten-PDF:** Laufzeitbausteine und noch nicht übernommene Zusatzleistungen verweisen im bisherigen Editor auf den zentralen Leistungskatalog (`selected_service_id`). Das Wenzel-PDF liest diese Leistungen beim Erzeugen live. Das Mandanten-PDF verlangte bisher gespeicherte Werte und brach mit „Gespeicherte Leistungsbezeichnung fehlt“ ab (frühere Regel „reine Katalogverweise bleiben gesperrt“, `_docs/projektauftrag-mandantenfaehigkeit.md:1099`).
  - **Entscheidung:** Beim Erzeugen des Mandanten-PDFs werden diese Leistungen mit der bestehenden Wenzel-Ausgabelogik aufgelöst und im PDF-Stand festgehalten. Leistungen sind eine bestätigte globale Ressource.
  - **Umsetzung:** `TenantOfferPdfServiceResolution`. Die Auflösung läuft vor der lesenden Snapshot-Transaktion, weil der bestehende Katalogcode (`OfferServiceCatalogService::schemaEnsure`) DDL ausführt. Der Zugriff wird vorher und in der Transaktion erneut geprüft. Ändert sich ein Baustein dazwischen, bricht das PDF mit Hinweis ab, statt zwei Stände zu mischen.
  - **Nur für angemeldete Aufrufe:** Der öffentliche Kundenlink bleibt unverändert, weil die bestehende Bausteinaufbereitung den Arbeitsmandanten aus der Sitzung braucht. Kundenlinks weiterer Mandanten sind nach C3 noch zurückgestellt; beim Versandschritt ist das erneut zu prüfen.
- **C12 – Testdaten Angebotseinstellungen:** Lesender Export freigegebener, nicht vertraulicher `offer_settings`-Schlüssel vom Live in die isolierte lokale Test-DB (45 Schlüssel: Leistungsparameter, Sperrigkeit, Tarifdimension, SVS-Modus, Dieselzeitpunkt, Währung, Angebotsbedingungen/-gültigkeit, 31 `pdf_*`-Layoutwerte, 5 `warehouse_logistics_*`). Ausgeschlossen: Secrets, Tokens, Cron-Schlüssel, Mail-/SMTP-/M365-Werte, Nummernkreise, Signaturen, Kontaktlisten.
- **Abgeleitet (C7):** Auf der Frachtseite erscheint „Mit KI erkennen“ bei weiteren Mandanten deaktiviert; der Controller lehnt die Aktion ohnehin ab.
- **C13 – Startwerte neuer Mandanten (Nutzerentscheidung 04.11.2026):**
  - Einstellungen und Grundeinstellungen sind mandantengetrennt.
  - Beim Start eines neuen Mandanten gelten die Wenzel-Grunddaten und -Einstellungen: Die Grundausstattung kopiert sie einmalig in eigene Datensätze des Mandanten; danach pflegt er sie unabhängig, spätere Wenzel-Änderungen wirken nicht auf ihn.
  - Umfang: Angebotsvorlagen und Texte; Tarifsätze und Zonenmodelle; PDF-Design und Einstellungen; Lagerlogistik-Katalog und Leistungsparameter.
  - Reihenfolge: zuerst C-I abschließen und übergeben, danach ein eigenes Paket „Startwerte“, danach die Wenzel-Umschaltung (B-II-b und Angebote).
  - Ersetzt ab dem Startwerte-Paket C10 (leerer Lagerlogistik-Katalog) und für die kopierten Tarifsätze die Nur-Lese-Regel aus C5 (kopierte Sätze gehören dem Mandanten). Für C-I gelten C5 und C10 unverändert.
- **C14 – Präzisierung C13 (Nutzerentscheidung 04.11.2026):**
  1. Bestehende Trennung bleibt wie definiert: globale Einstellungen (`offer_settings`) und gemeinsame Kataloge bleiben gemeinsam; Mandantenwerte nur, wo sie heute schon getrennt sind.
  2. Nicht kopiert werden mandanteneigene Grunddaten: Kunden/Kontakte, anbietendes Unternehmen, Nummernkreise, Absender-Postfächer, Signaturen, Impressum/Bankdaten, Logo/Briefpapier; Texte mit Wenzel-Namen nur über Mandantenvariablen.
  3. Zonenmodelle gelten für alle Mandanten (gemeinsamer Katalog). Beim Frachtmatrix-Import werden fehlende Zonenmodelle neu angelegt. Umsetzung bereits in C-I (`zone_model` als gemeinsamer Katalog).
  4. Bestehende Mandanten (Global Mind, WeCombi) erhalten die Startwerte im Startwerte-Paket per Nachtrag; vorhandene eigene Einträge bleiben erhalten.
  5. Laufzeiten und Leistungen sind gemeinsam (C11 bleibt).
  6. Tarifsätze werden nicht kopiert: weitere Mandanten nutzen Wenzel-Tarifsätze wie bisher nur lesend per Freigabe (C5).
- **Angleichung an das Wenzel-PDF:** Ein Frachtbaustein ohne gespeicherte Matrix gibt im Mandanten-PDF wie bei Wenzel „Keine Frachtkosten-Matrix vorhanden.“ aus (gemeinsame Ansicht `offers/freight/empty-pdf`), statt abzubrechen.

### Prüfstand C-I (04.11.2026, lokal isoliert)

- **Ablauftest** `tests/tenant_offer_paket_c_browser_test.js`, zweimal hintereinander grün (Global Mind):
  - Anlage mit eigenem Unternehmen und Nummernkreis; Vorlage einfügen; 13 Bausteine über den bisherigen Editor gespeichert.
  - Fracht aus freigegebenem Tarifsatz eingefügt und gespeichert; fremder Tarifsatz 403; „Mit KI erkennen“ deaktiviert.
  - Mandanten-PDF 200 mit aufgelöster Laufzeit aus dem Katalog.
  - Fremdes Angebot im Editor 403; Frachtseite ohne Angebot 403.
  - Mobilansicht ohne seitliches Scrollen; keine JavaScript-Fehler.
- **Wenzel unverändert** (Schalter `TENANT_OFFER_READS=0`, lokale Wenzel-Kopie des Testangebots): 18 Seiten (Liste, Detail, Formular, Neuanlage, Fracht, 13 Bausteineditoren) mit gleichem Text und gleichen Bedienelementen wie im Baseline-Code; Wenzel-PDF textgleich und alle 7 Seiten pixelgleich.
- **Inhaltlicher Vergleich Mandanten-PDF gegen Wenzel-PDF** desselben Angebotsinhalts: gleiche Leistungen, Laufzeiten und Matrix. Erwartete Unterschiede: Mandantendesign (Linien, Ränder, daher 8 statt 7 Seiten), leerer Fußtext im lokalen Mandantendesign (bewusst kein Rückfall auf globale Texte), „Gültig für: Österreich“ ohne „(AT)“ gemäß Länderregel.
- **Nachtrag Endstand (04.11.2026):**
  - Freigabe im Ablauftest ergänzt (anfordern, als Sysadmin direkt freigeben ohne fingierte Prüferzustimmung); zweimal grün.
  - Behoben: Die erste C11-Fassung veränderte den erfassten Angebotsinhalt und damit den Hash, der Freigabe und Versand an den Angebotsstand bindet (409 „PDF und Freigabe beziehen sich auf unterschiedliche Angebotsstände“). Aufgelöste Leistungen liegen jetzt getrennt unter `service_resolution` im PDF-Stand; `TenantOfferPdfStructure` setzt sie ein.
  - Zonenmodelle als gemeinsamer Katalog (C14); `tenant_offer_global_catalogs_test`, `tenant_offer_pdf_matrix_presentation_test` und `tenant_offer_resource_ownership_mariadb_test` an die Regel angepasst.
  - Wenzel mit Schalter aus erneut verglichen: Seiten und PDF unverändert (Angebotsliste zeigt nur zusätzlich die neuen synthetischen Testangebote).
  - Abschlussvergleich: 670 von 671 betroffenen Tests verhalten sich gleich wie im Baseline-Stand; einziger Unterschied ist der neue, grüne Test `tenant_offer_pdf_service_resolution_test.php`.
- **Regressionen (erster Lauf):** 506 betroffene Bestandstests verhalten sich gleich wie im Baseline-Stand; neuer Test `tenant_offer_pdf_service_resolution_test.php` grün. Eine Testvorschau (`tests/support/tenant_offer_group_overview_preview.php`) stellt jetzt die Ansichtshilfen der Detailansicht bereit. Struktur-/Routentests gleich (`monolith_growth_guard`, `router_declarative_permissions` bereits vorher rot); Klassenimporte auflösbar.
- **Lokale Umgebung, nicht Teil des Pakets:** Global-Mind-Logo im Kopf fehlt lokal schon seit 02.11.2026 (fehlendes Design-Asset der Testinstanz).

- **Für die spätere Live-Freischaltung von Global Mind zu klären:**
  - Live gehören alle 3 anbietenden Unternehmen, Vorlagen und Tarifsätze Wenzel. Global Mind braucht ein eigenes Unternehmen oder Freigaben.
  - Das Global-Mind-Design ist live noch nicht geprüft.
