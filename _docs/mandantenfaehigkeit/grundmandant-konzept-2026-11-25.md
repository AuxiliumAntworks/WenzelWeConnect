# Konzept „Grundmandant“ – Bestandsaufnahme und Entscheidungen (25.11.2026)

Grundlage: Nutzerentscheidungen vom 12.11.2026 (`AGENTS.md`, Abschnitt „Globale Grundwerte und Grundmandant“; `projektauftrag-mandantenfaehigkeit.md`, Abschnitt 12.11.2026). Die Reihenfolge hat der Nutzer am 25.11.2026 festgelegt: zuerst dieses Konzept, danach C-II-d vollständig (d2–d5, mit D2 aus diesem Konzept), danach die Wenzel-Umschaltung.

Bereits festgelegt (12.11.2026):
- Der Grundmandant ist neutral und nicht operativ. Er hält die Grundwerte und die gemeinsamen Kataloge.
- Wenzel, Global Mind und WeCombi werden gleich behandelt und vom Grundmandanten abgeleitet.
- Der Sonderweg „Bestandsmandant“ entfällt schrittweise.
- Grundwerte werden erst befüllt, nachdem der Nutzer festgelegt hat, welche Werte übernommen werden.

Status: **Konzept; G1–G7 am 25.11.2026 vom Nutzer entschieden (jeweils Empfehlung).** Code, Daten und Konfiguration sind bis hierhin unverändert.

**Nutzerentscheidungen 25.11.2026:**
- **G1:** Variante A, neutrale Ebene „Mandant 0“ (keine Zeile in `app_tenants`).
- **G2:** Kataloge pflegen die Inhaber der bestehenden globalen Katalogrechte in jedem Arbeitsmandanten; Design-, Mail- und Kunden-Grundwerte nur Sysadmin.
- **G3:** Wenzel-Werte einmalig als Grundwerte, Wenzel-Nennungen über Prüfliste neutralisiert, ohne Logos/Briefpapier; Feldliste je Bereich vor dem Befüllen zur Freigabe.
- **G4:** Katalog-Tarifsätze bleiben Wenzel-Eigentum mit Lesefreigabe für alle.
- **G5:** Alle in 1.3 genannten Kataloge gemeinsam beim Grundmandanten.
- **G6:** `offer_settings` aufteilen; Schlüsselliste vor der Umsetzung zur Freigabe.
- **G7:** Reihenfolge wie Abschnitt 5; Beginn mit GM-1.

## 1. Ist-Stand (geprüft 25.11.2026)

Geprüft am lokalen Code (HEAD `9e2c7679` plus Arbeitsstand) und lesend am Server (`prod-read.py`: SQL-Abfragen, Schalter, Hashabgleich). Changelog und Paketdokumente dienten nur als Hinweis.

### 1.1 Mandanten und Bestandsmandant

- `app_tenants` live: 1 `wenzel`, 2 `globalmind`, 3 `wecombi`, alle mit `access_enabled=1`. Spalten: `id`, `code`, `name`, `access_enabled`, `created_at`, `revision`, `entry_domain`. Eine Spalte für die Art des Mandanten gibt es nicht.
- **Bestandsmandant = Zeile in `tenant_operation_primary`** (eine Zeile, `id=1`; live `tenant_id=1`).
  - Die Tabelle legt keine nummerierte Migration an. Sie entsteht nur über `_database/staged/tenant-offer-foundations/offer_foundations_01_schema.sql:99` bzw. die lokalen Testskripte.
  - Die Migrationen 506, 508, 515 und 539 setzen sie voraus.
- **Zentrale Leseklasse:** [`TenantLegacyOwner`](../../app/Tenancy/TenantLegacyOwner.php). Fehlt die Tabelle, gilt `code='wenzel'`.
  - Etwa 25 weitere Klassen lesen die Tabelle direkt statt über diese Klasse, z. B. `TenantRequestContext.php:30-37` (Request-Flag `legacy_owner`), `TenantAreaReleases`, `TenantMailTemplateStore`, `BudgetAccess`, `TenderWriteService` und die Ausschreibungs-Installer.
- **Zweites, implizites Kriterium:** Ist der Mandantenmodus eines Bereichs aus (`OfferReadMode`, `CustomerReadMode`), gilt die Anfrage als Wenzel-Anfrage („bisheriger Weg“).
  - Dazu gehören `LegacyOfferAccess`, `LegacyOfferTenantGate` und `LegacyTenderAccess`.
  - Die Weiche steckt in etwa 129 Dateien; `requireLegacy`/`denyHttp` in 26 davon.
- **Bereichsfreigaben live:**

  | Mandant | Kunden | Angebote | Ausschreibungen |
  | --- | --- | --- | --- |
  | Wenzel | — | — | frei |
  | Global Mind | frei | frei | frei |
  | WeCombi | frei | frei | frei |

  - Bei Wenzel sind Kunden und Angebote durch `TenantAreaReleases::LEGACY_OWNER_PENDING` nicht freischaltbar.
- **Schalter live = lokal:**
  - Gesetzt: `TENANT_CUSTOMER_READS`, `TENANT_OFFER_READS`, `TENANT_OFFER_TRASH`, `TENANT_OFFER_DELIVERY`, `TENANT_PUBLIC_OFFER_LINKS` und `TENANT_DESIGN_PARAMETERS`, alle `=1`.

### 1.2 Es gibt bereits fünf „Grundwerte“, aber keinen Grundmandanten

Diese Speicher führen einen Satz für „Mandant 0“. Dafür gibt es keine Zeile in `app_tenants`; es gilt jeweils „eigener Wert vor Grundwert“.

| Speicher | Grundwert-Satz (live) | Rückfallregel | Inhalt des Grundwerts | Pflege |
| --- | --- | --- | --- | --- |
| `tenant_design_profiles` (Design alt) | `scope_id=0`, `tenant_id NULL` (1 Zeile) | `array_replace(Grundwert, eigen)` (`TenantDesignService.php:66-73`) | neutral (Migration 344) | Sysadmin bzw. Designrecht für Scope 0 |
| `tenant_design_parameter_profiles` | Scope 0 (4 Profile live) | `TenantDesignParameters.php:40-45` | **Wenzel-Werte zum Importzeitpunkt** (`TenantDesignParameterImport.php:82`) | Sysadmin bzw. Designrecht für Scope 0 |
| `tenant_mail_templates` | `tenant_id=0` (1 Satz live) | eigen → Grundwert → Code-Standard (`TenantMailTemplateStore.php:94-119`) | neutral (Wenzel-Name ersetzt) | nur Sysadmin |
| `tenant_mail_configuration` | Satz 0 (4 Sätze live) | `TenantMailConfiguration.php:54-71` | — (Satz 0 versendet nicht) | Sysadmin |
| `customer_default_base` | `id=1` (1 Zeile live) | `TenantCustomerDefaults.php:84-109` | aus Wenzel-Werten (Migration 348) | nur Sysadmin |

Daneben arbeiten zwei Kopiermechanismen **mit Wenzel als Quelle**, nicht mit dem Grundwert:
- `TenantSetupTemplates`, Schnappschuss `wenzel-initial`, bei der Anlage eines Mandanten. Live wurde er nie angewendet (`tenant_setup_template_applications` leer).
- `TenantStartValues`: Quelle ist `TenantLegacyOwner` (`TenantStartValues.php:122-125`). Live wurden für Global Mind und WeCombi je 3 Vorlagen und 6 Textvorlagen kopiert.

### 1.3 Gemeinsame Kataloge

Die gemeinsamen Kataloge haben keinen Eigentümer. Ihre Pflege ist nur indirekt Wenzel vorbehalten: Die Routen sind nicht `tenantReady`, `TenantAreaBoundary` lässt den Bestandsmandanten immer durch, und dazu kommen globale Rollenrechte.

- **Angebote** (Routen gesperrt für weitere Mandanten; gelesen von allen):
  - Bausteingruppen, zentrale Leistungen und Laufzeiten (`offer_service_options`), Leistungskategorien und -parameter;
  - SVS-Staffel, Zuschlagsarten, Länder und Regionen;
  - Bausteinvorlagensets, Bausteine (`offer_blocks`), Sektoren, Strukturregeln, Zonenmodelle;
  - Lademittel, Gewichtsklassen, Preiseinheiten und Sperrigkeit;
  - Intermodal-Umschlagplätze, Angebotsstatus, Ablehnungsgründe, globale Textvariablen.
- **Übrige Bereiche:** Ausschreibungskategorien und -status, Leadstatus und -arten, Kundenarten, Abteilungen und Kontaktrollen, Mail-Fußzeilen.
- **Ausnahme `/system/settings/blocks`:** Die Route ist `tenantReady` und trennt im Controller mit `TenantOfferTemplateMaintenance::furtherTenant()`.
- **`tenant_offer_resources` live:**
  - Wenzel besitzt 48 Bausteine, 24 Leistungen, 5 Bausteinvorlagen, 26 Strukturregeln, 18 Zonenmodelle, 352 Tarifsätze, 3 Vorlagen, 6 Textvorlagen und 2 Firmen.
  - Global Mind und WeCombi besitzen je 3 Vorlagen, 6 Textvorlagen und 1 Firma.
  - Für die Arten `service`, `block`, `block_template`, `structure_rule` und `zone_model` gilt das Eigentum fachlich nicht. Sie sind `GLOBAL_KINDS` (`TenantOfferResources.php:16`).
  - Die Wenzel-Zeilen dafür sind nur noch die frühere Erstzuordnung.
  - Nicht alle Katalogzeilen sind registriert: live gibt es 54 Bausteine, aber 48 Zuordnungen, und 57 Leistungen, aber 24 Zuordnungen.
- **Tarifsätze:**
  - Die Katalogsätze des Bestandsmandanten sind für alle Mandanten lesbar (`TenantOfferResources::sharedTariffCondition`, Nutzerentscheidung 09.11.2026).
  - Schreiben darf nur der Eigentümer.
- **`offer_settings`** (Schlüssel-Wert-Speicher ohne `tenant_id`) vermischt:
  - echte globale Werte: Prüfregeln, Einheiten, Leistungsparameter, KI;
  - Wenzel-eigene Altwerte: PDF, Nummern, Mail, Newsletter, Portal-Logo.

### 1.4 Wenzel-Sonderwege (Auszug; Gesamtliste rund 60 Stellen)

| Bereich | Sonderweg | Datei:Zeile |
| --- | --- | --- |
| Zugriff/Navigation | `legacy_owner` öffnet alle Routen, eigener Menü- und Einstellungsumfang | `TenantAreaBoundary.php:50,68`, `TenantNavigationFilter.php:17`, `SettingsNavigationCatalog.php:210` |
| Freigaben | Übernahmepflichten nur für Wenzel | `TenantAreaReleases.php:25,108-224`, `TenantAreaReleaseController.php:48` |
| Kunden | Spiegel `customers` → `customer_tenant_relations`; Wenzel liest Altspalten | `TenantLegacyCustomerMirror` (12 Aufrufer), `TenantOfferSalesDefaults.php:27-39` |
| Kontextloser Aufruf | ohne Mandantenkontext gilt Wenzel | `TenantCustomerDefaults.php:20-24`, `OfferTenantOwnershipService.php:31-35`, `BudgetAccess.php:17,51` |
| PDF | Wenzel liest `offer_settings`, die anderen das Mandantendesign | `TenantOfferPdfSettings.php:30-61`, `PdfLineStyleService.php:71-85`, `OfferCustomerLogoService.php:41-55`, `FreightMatrixPdfSpacingService.php:65-103`, `TenantOfferPdfPreparation.php:77` (Firmenname fest) |
| Nummernkreise | Wenzel aus `offer_settings`, Rückfall auf `'wenzel'` | `TenantOfferNumberingSettings.php:25-27,158-161` |
| KV-Einleitung | Zustand `wenzel_pending`, eigener Renderer | `TenantCooperationIntroSettings.php:39,152-172`, `CooperationPdfRenderer.php:11` |
| Mail | globale Mailwerte nur für den Bestandsmandanten mit `code='wenzel'` | `TenantMailTemplateStore.php:45-46`, `TenantOfferMailSignatures.php:28`, `TenantOfferPersonalSender.php:74` |
| Ressourcen | nicht registrierte Zeilen auf dem bisherigen Weg sichtbar | `LegacyOfferResourceFilter.php:23-48`, `TenantOfferTemplateMaintenance.php:62-71` |
| Altdaten `NULL` = Wenzel | Preisanfragen, Ausschreibungen, Leads, Newsletter, Kundendokumente, TL-Nummern | `TenantPriceRequestAccess.php:71-73`, `TenantTenderHistoricalAssignment.php:42-81`, `LeadTenantOwnership.php:16-78`, `TenantNewsletterSchema.php:23-72`, `TranslogicaTenantNumbers.php:18,56` |
| Umsatz | Modus `legacy` ohne Freigabe | `TenantRevenueAccess.php:49-52` |
| Standardwerte | Wenzel-Domain und -Adressen als Code-Standard (`app_base_url`, `offer_mail_from_email`, WebAuthn `RP_ID`, Backup) | u. a. `Auth/WebAuthn.php:16`, rund 30 Services |

Nicht betroffen: `wenzel_contacts`, `wenzel_*_contact_id` (Altnamen für interne Ansprechpartner), `system_news.tenant_id NULL` (= an alle, nicht Wenzel).

## 2. Zielbild

1. **Grundmandant** (G1): eine neutrale Ebene für Grundwerte und gemeinsame Kataloge. Er hat keine Benutzer, Kunden oder Angebote und ist kein Arbeitsbereich für das Tagesgeschäft.
2. **Alle operativen Mandanten sind gleich.**
   - Jeder Wert ist entweder eigener Mandantenwert oder geerbter Grundwert.
   - Gemeinsame Kataloge werden gelesen; gepflegt werden sie nur auf Ebene des Grundmandanten.
3. **Wenzel wird wie die anderen Mandanten abgeleitet.**
   - Wenzels heutige Altwerte (`offer_settings`-PDF, Nummern, Mail, KV-Einleitung, Portal) werden als **eigene** Wenzel-Werte gespeichert.
   - Wenzels Ergebnisse (Ansichten, PDFs, Nummern, Mails) bleiben dadurch unverändert (Bestandsschutz).
4. **Startwerte neuer Mandanten** kommen vom Grundmandanten, nicht mehr von Wenzel.
5. **`tenant_operation_primary` / `TenantLegacyOwner`** bleibt nur noch so lange, bis die Altdaten zugeordnet sind (Altdaten mit `NULL`, Kundenspiegel). Danach entfallen Konstante, Flag und Sonderwege.

## 3. Lösungsvarianten zur Form des Grundmandanten (G1)

| | A: neutrale Ebene „Mandant 0“ (Empfehlung) | B: eigene Zeile in `app_tenants` |
| --- | --- | --- |
| Technik | Die vorhandenen fünf Scope-0-Speicher werden vereinheitlicht und um die gemeinsamen Kataloge ergänzt. Eine zentrale Klasse (z. B. `TenantBase`) liefert „Grundwert“ und „Katalogpflege erlaubt“. | Neuer Mandant, z. B. `grund`, mit Kennzeichen „nicht operativ“ (neue Spalte). Grundwerte und Katalogeigentum hängen an seiner ID. |
| Folgen | Keine Änderung an den Mandantenlisten. Scope 0 ist bereits in Design, Mail und Kundenstandards etabliert. | Etwa 100 Dateien lesen `app_tenants` (Umschalter, Listen, Freigaben, Schleifen über alle Mandanten). Jede Stelle müsste den Grundmandanten ausschließen. Die Scope-0-Sätze müssten umgezogen werden, weil die Fremdschlüssel auf `NULL`/0 aufgebaut sind. |
| Risiko | gering | hoch (der Grundmandant taucht versehentlich als Arbeitsbereich, Empfängermandant oder Auswertungsmandant auf) |
| Sichtbarkeit | Pflege unter „Einstellungen“ als Bereich „Grundwerte und gemeinsame Kataloge“ | Pflege im Arbeitsbereich „Grundmandant“ über den Mandantenumschalter |

## 4. Offene Entscheidungen

- **G1 – Form des Grundmandanten:** Variante A oder B (Abschnitt 3). *Empfehlung:* A.
- **G2 – Wer pflegt Grundwerte und gemeinsame Kataloge?**
  - Heute pflegen Benutzer mit den globalen Katalogrechten (`offers.blocks`, `offers.services`, `offers.tariffs`, `offers.templates`, `settings.edit`) im Wenzel-Kontext. Design-, Mail- und Kunden-Grundwerte pflegen nur Sysadmins.
  - *Empfehlung:* Die Kataloge pflegen weiterhin die Inhaber der bestehenden globalen Katalogrechte, und zwar in jedem Arbeitsmandanten, in dem sie diese Rechte haben. Ein Wenzel-Kontext ist nicht mehr nötig; die heutigen Rechte bleiben unverändert. Die übrigen Grundwerte (Design, Mail, Kundenstandards) bleiben bei den Sysadmins.
  - *Alternative:* Ein neues Recht „Grundwerte und Kataloge pflegen“ (Erstbelegung nach Rückfrage), oder nur aktive globale Sysadmins.
- **G3 – Herkunft der Grundwerte** (nur für Speicher ohne neutralen Wert):
  - Betroffen sind Designparameter, Startwerte (Vorlagen, Textvorlagen, Lager, KV-Einleitung) und der Schnappschuss `wenzel-initial`.
  - *Empfehlung:* Die heutigen Wenzel-Werte werden einmalig als Grundwerte übernommen. Wenzel-Nennungen werden über die bestehende Prüfliste (S2) neutralisiert, Logos und Briefpapier nicht übernommen. Die genaue Feldliste je Bereich lege ich vor dem Befüllen zur Freigabe vor (globale Regel).
  - *Alternative:* neutrale Code-Standards ohne Wenzel-Herkunft.
- **G4 – Gemeinsame Tarifsätze (352 Wenzel-Tarifsätze):**
  - *Empfehlung:* Sie bleiben Eigentum von Wenzel, die Lesefreigabe für alle Mandanten bleibt (Entscheidung 09.11.2026). Es sind Wenzel-Preise, kein neutraler Katalog.
  - *Alternative:* Übergang an den Grundmandanten; Schreiben dann nach G2.
- **G5 – Umfang der gemeinsamen Kataloge:**
  - *Empfehlung:* Alle in 1.3 genannten Kataloge gehören dem Grundmandanten und bleiben für alle Mandanten gemeinsam (wie C14.1 „was global ist, bleibt global“). Mandanteneigen bleiben Vorlagen, Textvorlagen, Briefpapier, Lagerkatalog, Ausschreibungsportale und Maut.
  - *Alternative:* einzelne Kataloge je Mandant kopieren (benennen).
- **G6 – Altwerte in `offer_settings`:**
  - *Empfehlung:* Die Wenzel-eigenen Schlüssel (PDF, Nummern, Mail, Newsletter, Portal-Logo) werden per Migration als eigene Wenzel-Mandantenwerte übernommen. Die echten globalen Schlüssel bleiben in `offer_settings`. Die Abgrenzung je Schlüssel lege ich vor der Umsetzung als Liste vor.
  - *Alternative:* `offer_settings` vollständig dem Grundmandanten zuordnen.
- **G7 – Reihenfolge der Pakete** (Abschnitt 5). *Empfehlung:* wie vorgeschlagen.

## 5. Vorgeschlagene Pakete

1. **GM-1 – Grundmandant und Katalogpflege (Voraussetzung für C-II-d d3):**
   - Zentrale Klasse für Grundwert und Katalogpflege nach G1/G2.
   - Katalogrouten `tenantReady`, mit einer einheitlichen Pflegeprüfung statt „Bestandsmandant passiert immer“.
   - Schloss mit Tooltip (C4/D12), wo keine Pflege erlaubt ist.
   - Beantwortet D2.
2. **C-II-d d2–d5** (D7, D10, D6 entschieden; d3 nach GM-1).
3. **GM-2 – Startwerte aus dem Grundmandanten:**
   - Grundwerte nach G3 befüllen (Feldliste zur Freigabe).
   - `TenantStartValues` und `TenantSetupTemplates` lesen aus dem Grundmandanten.
   - Bestehende Kopien bleiben unverändert.
4. **GM-3 – Wenzel-Altwerte als eigene Mandantenwerte (Voraussetzung für die Wenzel-Umschaltung):**
   - PDF, Nummernkreise, Mail, KV-Einleitung und Portal nach G6.
   - Die Wenzel-Zweige in `TenantOfferPdfSettings`, `TenantOfferNumberingSettings`, `TenantCooperationIntroSettings`, `TenantMailTemplateStore` u. a. entfallen.
   - Nachweis: Wenzel-PDFs, -Nummern und -Mails vorher/nachher gleich.
5. **Wenzel-Umschaltung Angebote (Schritt 3):** wie in `paket-c2d-uebriges-konzept-2026-11-12.md` Abschnitt 6.
6. **GM-4 – Altdaten zuordnen:**
   - `NULL`-Altdaten bei Preisanfragen, Ausschreibungen, Leads, Newsletter, Dokumenten und TL-Nummern per Migration Wenzel zuordnen und danach Pflichtbezug.
   - Den Kundenspiegel ablösen (B-II-b, vom Nutzer zurückgestellt, B12).
7. **GM-5 – Übrige Sonderwege:**
   - Umsatz, Budget, Frachtkonverter, Vorschlagsverwaltung, Code-Standards mit Wenzel-Domain und -Adressen.
   - Am Ende werden `TenantLegacyOwner`, `legacy_owner` und `tenant_operation_primary` entfernt.

Jedes Paket: generisch für N Mandanten, keine mandantenspezifischen Codezweige, DB-Änderungen nur als Migration, kein sichtbarer Unterschied für Wenzel ohne Freigabe.

## 6. Prüfgrenzen

- Die Übernahme von Bausteinvorlagen und Mustertexten in Angebotsbausteine ist aus dem Code abgeleitet, nicht im Ablauf geprüft.
- Die Abgrenzung der `offer_settings`-Schlüssel (global oder Wenzel) ist noch nicht je Schlüssel erstellt (G6).
- Warum 6 Bausteine und 33 Leistungen nicht in `tenant_offer_resources` registriert sind, ist ungeklärt. Für globale Arten ohne Wirkung; zu prüfen in GM-1.

## 7. Paket GM-1 – Entscheidungen (Nutzer, 25.11.2026)

- **GM1-E1 Fachbereich:** Ein Katalog öffnet sich in einem Mandanten nur, wenn dort der zugehörige Fachbereich freigegeben ist: Angebotskataloge (inkl. Mail-Fußzeilen und globale Variablen) bei „Angebote“, Ausschreibungsstatus/-kategorien bei „Ausschreibungen“, Kundenarten/Abteilungen/Kontaktrollen bei „Kundendaten“, Leadstatus bei Leads. Übersicht und beide Menüs folgen derselben Regel (gemeinsamer `SettingsNavigationCatalog`).
- **GM1-E2 Hinweis:** Alle Katalogseiten zeigen, auch bei Wenzel, oben im Inhalt einen Info-Hinweis im bestehenden Stil: „Gemeinsamer Katalog – Änderungen gelten für alle Mandanten.“ (ausdrücklich genehmigte Designänderung).
- **GM1-E3 Mandantenumfang:** gemeinsamer Code für alle Mandanten (Wenzel, Global Mind, WeCombi, künftige); keine mandantenspezifischen Zweige.
- **GM1-E4 Bausteinbibliothek:** Benutzer mit `offers.blocks` sehen in jedem Mandanten mit freigegebenen Angeboten die volle Bausteinseite wie Wenzel (ersetzt für diese Benutzer die reduzierte Ansicht aus C-II-c2b); PDF-Vorlagenwerte bleiben je Mandant. Ohne Recht unverändert.

### GM-1 – Umsetzungsstand 25.11.2026 (lokal geprüft, noch nicht im Projektordner)

- Arbeitskopie `/private/tmp/wc-gm1` (Basis `/private/tmp/wc-gm1-base`). Neu: `App\Tenancy\TenantBaseCatalog` (Katalogseiten → Fachbereich), `TenantAreaBoundary::area()` nutzt sie; 58 Katalog-Routendeklarationen plus Ausschreibungsstatus `tenantReady`; reduzierte Bausteinansicht entfernt (GM1-E4); `requireLegacy` der Leistungszuordnung entfernt; Hinweis „Gemeinsamer Katalog“ zentral in `Layout::pageStart` (`data-w-toast-ignore`, sonst wandelt `global-toast.js` ihn in einen Toast um); `Ui::tenantLink` (Schloss nach D12) für „Preiswartung“/„Ansprechpartner“; Links `/system/settings` → `/system/settings/offers` (gleiches Ziel wie bisher per Weiterleitung); Rücksprung Umschlagplätze bei weiteren Mandanten zur Einstellungsübersicht; doppelter Rücksprung auf der Bausteinseite (auch live) behoben.
- **Befund, aus GM-1 herausgenommen:** Abteilungen und Kontaktrollen laufen über `ContactSettingsController::index` mit der gesamten Ansprechpartnerverwaltung (alle POST-Aktionen); eine Öffnung würde Kontaktschreibwege für weitere Mandanten öffnen. Bleiben gesperrt; Entscheidung offen.
- Leadstatus: öffnet sich erst mit einem Fachbereich „Leads“ (parallel in Arbeit).
- Prüfungen: `tenant_base_catalog_test.php` (neu), `tenant_base_catalog_browser_test.cjs` (neu; Desktop/Mobil, Wenzel und WeCombi, isolierte Instanz), Regressionslauf 154 Tests: 24 rot = identisch mit Ausgangsstand; angepasst: c2d1-Links, customer_types, intermodal_controller_structure, offer_settings_new_structure; zwei 8088-Browsertests (T5/T6) an GM1-E4 angepasst, **nicht ausgeführt**.
- **Blocker Bereitstellung:** `routes.php` und `TenantAreaBoundary.php` im Projektordner enthalten einen nicht hochgeladenen Zwischenstand einer parallelen Leads-Arbeit (Server = Stand vor dieser Arbeit); dort fehlen zudem die am 25.11. ergänzten News-Grundfunktionen (`/system/news*`), die auf dem Server vorhanden sind.
- **Nutzerentscheidungen 25.11.2026:** GM-1 wartet in der Arbeitskopie, bis die parallele Leads-Arbeit abgeschlossen ist und die News-Zeilen in `TenantAreaBoundary.php` wiederhergestellt sind; danach GM-1 auf deren Stand aufsetzen, erneut prüfen und bereitstellen. Abteilungen und Kontaktrollen bleiben vorerst gesperrt; späteres eigenes Paket „als eigene Katalogseiten herauslösen“.
- **25.11.2026 abends:** Leads-Arbeit hochgeladen (Server = Projekt, 18:42). GM-1 per Drei-Wege-Abgleich aufgesetzt, Leadstatus öffnet mit Fachbereich „Leads“, News-Grundfunktion auf Nutzerentscheidung wiederhergestellt, erneut geprüft (Regression ohne neue Fehler, Browsertest grün) und **im Projektordner bereitgestellt** (`_manual/grundmandant-gm1-upload.json`). Nicht hochgeladen, Zielsystem nicht geprüft. Nächster Schritt laut G7: C-II-d d2–d5.

## 8. Paket GM-2 – Startwerte aus dem Grundmandanten: Bestand und Feldliste (lesend geprüft 26.11.2026)

Ziel (G3): Neue Mandanten (und „Startwerte übernehmen“) kopieren aus dem Grundmandanten statt aus Wenzel. Grundwerte entstehen einmalig aus den heutigen Wenzel-Werten, Wenzel-Nennungen neutralisiert, ohne Logos/Briefpapier. Bestehende Kopien bei Global Mind/WeCombi bleiben unverändert.

| Bereich | Speicher heute | Grundwert heute | Wenzel-Quelle (live) | Wenzel-Nennungen | Vorschlag |
| --- | --- | --- | --- | --- | --- |
| Mailvorlagen (77 Felder) | `tenant_mail_templates` Satz 0 | vorhanden, neutral (Programmstandard), alle 77 Felder weichen von Wenzel ab | Satz 1 | 11 Felder (z. B. Betreff Einladung „Wenzel Angebots- und Kalkulationstool“, Grußzeilen „Wenzel Logistics/WeConnect“, Kopfzeile „WENZEL WeConnect“, 2 interne Empfänger) | **unverändert lassen** (G3 gilt nur für Speicher ohne neutralen Grundwert) |
| Designparameter (Angebots-PDF, 29 Felder S8) | `tenant_design_parameter_profiles` Scope 0 | = Wenzel-Import (199 Felder) | Scope 1 | in den 29 PDF-Feldern keine | 29 PDF-Felder unverändert als Grundwert |
| Designparameter übrige mit Wenzel-Text | Scope 0 | `admin_footer_company_name` „Wenzel WeConnect“, `customer_document_sender_line` „Wenzel Logistics GmbH - Am Terminal 5A - 8402 Werndorf“, `customer_portal_footer_label/_website_url/_imprint_url` | Scope 1 (eigene Werte, Wenzel unberührt) | 5 Felder | neutralisieren (Entscheidung GM2-1). **Befund:** Global Mind/WeCombi haben für 4 dieser Felder keinen eigenen Wert und erben den Wenzel-Text; Portal-Fuß wird durch V5 bereits ersetzt, die Absenderzeile in Kundendokumenten laut Code nicht |
| Angebotsvorlagen | `offer_templates` + Eigentum `tenant_offer_resources` (FK auf `app_tenants`) | keiner | Wenzel #1 Standardangebot, #2 Jahresofferte, #3 Tagespreisofferte | #3 Deckblatt `company_line_1` „Wenzel Logistics GmbH“, `company_line_2` Adresse/Telefon/Mail/Web | Grundmandant-Kopien der drei Vorlagen (ohne Briefpapier), Deckblattzeilen neutralisieren (GM2-2) |
| Textvorlagen | `offer_text_templates` + Eigentum | keiner | Wenzel #1–#6 | keine | Grundmandant-Kopien der sechs Textvorlagen |
| Lagerlogistik | `tenant_warehouse_catalogs` (FK) | keiner | Wenzel: `services_json`, `module_types_text`, `unit_options_text`, `storage_types_text` | nur in `locations_json` (nicht kopiert) | vier Felder als Grundwert, Standorte leer (S3) |
| KV-Einleitung | `tenant_cooperation_intro_settings` (FK) | keiner | Wenzel-Mandantenwert (672 Zeichen) | keine | als Grundwert |
| Kundenstandards | `customer_default_base` | vorhanden (aus Wenzel, Migration 348) | – | – | unverändert |

Technik (G1 „Mandant 0“): Mail und Design nutzen den vorhandenen Satz 0. Für Vorlagen/Textvorlagen eine Markierung der Grundmandant-Zeilen (neue Tabelle, Migration), für Lager/KV ein Grundwert-Speicher ohne Fremdschlüssel auf `app_tenants` (Migration). Befüllung per idempotenter Migration aus dem Wenzel-Stand mit den freigegebenen Neutralisierungen. `TenantStartValues`/`TenantSetupTemplates` lesen danach aus dem Grundmandanten.

**Nutzerentscheidungen GM-2 (26.11.2026):** Feldliste wie Tabelle oben freigegeben. **GM2-1:** die 5 Design-Felder mit Wenzel-Text im Grundwert leeren. **GM2-2:** Deckblattzeilen `company_line_1/2` der Grundmandant-Vorlagen leer. **GM2-3:** Neutralisierung wirkt sofort auch für Global Mind/WeCombi (kein Sichern des geerbten Werts).
**Nutzerentscheidungen GM-2 (26.11.2026, Fortsetzung):** **GM2-4:** Mailvorlagen und PDF-Design werden für neue Mandanten nicht mehr kopiert, sondern vom Grundwert geerbt (ersetzt S5/S8 für neue Übernahmen; bestehende Kopien bleiben). Kopiert werden nur Angebotsvorlagen, Textvorlagen, Lagerlogistik und KV-Einleitung – aus dem Grundmandanten. **GM2-5:** Einrichtungsvorlage „Wenzel–Grundkonfiguration“ wird bei der Mandantenanlage nicht mehr angeboten (Datensatz bleibt).
- **GM-2 Umsetzung 26.11.2026:** bereitgestellt (`_manual/grundmandant-gm2.md`, Manifest `_manual/grundmandant-gm2-upload.json`, Migration 552). Nicht hochgeladen, Migration nicht ausgeführt.
- **GM-2 live 26.11.2026:** hochgeladen, Migration 552 ausgeführt, lesend bestätigt (siehe `_manual/grundmandant-gm2.md`).
- **Korrektur 26.11.2026:** Der GM-2-Befund zur Absenderzeile war falsch – Kundendokumente lesen ohne Designkontext aus `offer_settings` (alle Mandanten). Siehe `_manual/grundmandant-gm2.md`, Abschnitt Korrektur; Behebung in GM-3.

## 9. Paket GM-3 – Wenzel-Altwerte in `offer_settings` (Bestand 26.11.2026, Code + lesend live)

395 aktive Schlüssel. Ergebnis der Einteilung (Code-Recherche mit Datei:Zeile, live gegengeprüft):

| Gruppe | Schlüssel | Stand | Vorschlag |
| --- | --- | --- | --- |
| Bereits Mandantenspeicher, `offer_settings` nur Altbestand | 77 Mailvorlagen (Bindung aktiv seit 05.10.), Lagerlogistik `module_types_text`/`unit_options_text`, `cooperation_intro_template` (Wenzel hat eigene Zeile) | Wenzel liest nicht mehr `offer_settings` | später löschen (mit Altlöschung) |
| Mailkonfiguration (36) | aktiv über `TenantMailConfiguration` | Umgehung: `MonthlyVatCheckService` liest Absender direkt aus `offer_settings` | Umgehung beheben |
| Wenzel liest noch `offer_settings` (Sonderweg) | 18 `pdf_*` (`TenantOfferPdfSettings` Zweig `code='wenzel'`), Adresskarten-PDF, Backend-Design/Lead-PDF (kein Designkontext für Wenzel), Angebotsgrundwerte (`TenantOfferNumberingSettings::legacy`), Angebots-/KV-Nummernkreis Altpfad (`offer_number_*`, `cooperation_number_*`; Wenzel hat zusätzlich `tenant_number_ranges`), Newsletter-Gestaltung (12; `tenant_newsletter_settings` leer) | Codeänderung + Datenübernahme in Wenzels Mandantenspeicher | Wenzel auf Mandantenspeicher umstellen, Ausgabe vorher/nachher gleich |
| **Lecks: Wenzel-Werte bei allen Mandanten** | Kundendokument-Layout inkl. **Absenderzeile** und Briefpapier-Rückfall (`CustomerDocumentService`, kein Designkontext), `warehouse_logistics_storage_types_text` (Angebotsformular), Signatur-Standards (`UserSignatureService::defaults`, Newsletter-Signatur), Signatur-Tool Firmenzentrale, `newsletter_mail_width` (Lead-Mail) | betrifft Global Mind/WeCombi heute | beheben: Mandantenwerte bzw. Grundwert statt Wenzel-Wert |
| Global, bleibt | Cron/Jobstatus, Microsoft-Login (`auth_m365_*`), HMRC, KI-Zugänge, Kalender-Sync-Technik, Monats-UID-Prüfung, Fracht-Einheiten, Angebotsstatus-Farben, Leistungsparameter-Texte, Intermodal-Schalter, Newsletter-Versandlimits, Shipping.net/Translogica-Technik, Kundennummernkreis (Entscheidung 09.11.2026) | – | unverändert |
| Veraltet, kein Leser | 41 (alte Cron-Schlüssel, alte Dokument-Ränder/-Gewichte, `project_toast_*`, `lead_introduction_*`, `shippingnet_company_import_report_*`, `customer_default_*` u. a.) | – | löschen (Migration, vorher gesichert) |
| Offen (Entscheidung) | Systempostfach `offer_mail_m365_*`/`offer_mail_smtp_password` (Systemmails), `lead_calendar_category_*`, `sales_assignment_access`, `signature_template_html`, `signature_field_rules_json`, `customer_document_pdf_owner_password_encrypted`, `wenzel_booking_contacts_json` | – | siehe Entscheidungen GM3-1..4 |

**Nutzerentscheidungen GM-3 (26.11.2026):** **GM3-1** Lecks beheben (Mandantenwerte/Grundwert statt Wenzel-Wert; ohne Pflege leer). **GM3-2** `offer_mail_m365_*`/`offer_mail_smtp_password` bleiben globales Systempostfach für Systemmails (nur dokumentieren). **GM3-3** gemischt gebrandete Schlüssel (Lead-Kalenderkategorien, `sales_assignment_access`, Signatur-HTML/-Feldregeln, PDF-Schutzkennwort, Buchungskontakte) bleiben global bzw. Wenzel-only. **GM3-4** veraltete Schlüssel und abgelöste Mailvorlagen-Altwerte per Migration löschen (vorher gesichert, Liste im Paket). Teilpakete: GM-3a Lecks, GM-3b Wenzel-Sonderwege, GM-3c Altlöschung.
- **GM-3a bereitgestellt 26.11.2026:** `_manual/grundmandant-gm3a.md`, Manifest `_manual/grundmandant-gm3a-upload.json`. Offen: GM-3b (Wenzel-Sonderwege), GM-3c (Altlöschung).
- **GM-3c bereitgestellt 26.11.2026:** Migration 555 (114 Schlüssel), Manifest `_manual/grundmandant-gm3c-upload.json`. `customer_portal_color_*` folgen mit GM-3b.

**Nutzerentscheidungen GM-3b (26.11.2026):** Bei abweichenden Werten gilt für Wenzel die heutige Ausgabe: PDF-Fußzeile ohne die am 10.11. im Mandantendesign ergänzte Ust-Zeile (Mandantenwert wird auf die heutige Fassung gesetzt), Lead-PDF-Ränder 15 mm. Live-Vergleich 26.11.: von 94 `offer_settings`- und 85 `design_settings`-Designwerten weichen nur `pdf_footer_left_template`, `lead_pdf_margin_left/right_mm`, `customer_document_meta_rows` (nur Zeilenende) und `color_card_circle` (fehlt im Mandantenprofil) ab; Angebots-Grundwerte gleich; Newsletter-Werte noch nicht im Mandantenspeicher.
- **GM-3b-1 bereitgestellt 26.11.2026** (Migration 556, Angebots-Grundwerte; Newsletter-Lesezugriff offen). **Befund:** Der Wenzel-Zweig der Angebots-PDF-Einstellungen (`TenantOfferPdfSettings`) wirkt nur im Mandanten-Angebotsweg; seine Umstellung gehört zur Wenzel-Umschaltung (mit PDF-Vorher/Nachher-Vergleich). GM-3b-2 (Backend-Design, Lead-PDF, Adresskarte, Portalfarben) benötigt vorher den Abgleich der Medien im Wenzel-Designprofil.
- **Nutzerentscheidung 26.11.2026:** Newsletter-Lesezugriff für Wenzel (GM-3b-1, Newsletter-Dienst) zurückgestellt bis zur Aktivierung des Newsletter-Mandantenmodus; Arbeitsstand liegt in der Arbeitskopie.
- **GM-3b-2 bereitgestellt 26.11.2026:** Wenzel verwendet im Backend (Farben, Logo, Favicon), im Lead-Bericht und bei der Adresskarten-Typografie sein Mandantendesign. Der Medienabgleich mit dem Live-Stand ergab: SVGs inhaltsgleich (nur XML-Kopf und Attributreihenfolge), Login-Hintergrund und Mail-Logo bytegleich, PDF-Briefpapiere mit gleichem Dateinamen (Bytevergleich nicht möglich, `storage/` für das Prüfwerkzeug gesperrt). Der Designkatalog ist nach Migration 556 in der Wirkung gleich. **Nutzerentscheidungen:** Alt-Text des Logos = Mandantenname („Wenzel Logistics GmbH“). Ein Hinweis auf der Designseite entfällt, weil `/system/settings/design` live bereits die Mandanten-Design-Seite ist. **Offen bis zur Wenzel-Umstellung:** Angebots-PDF (alter Weg), Transportauftrag, Anfrageformular und Designsystem lesen für Wenzel weiterhin `design_settings`/`offer_settings`. Diese Werte sind über die Oberfläche nicht mehr pflegbar; Änderungen an Wenzels Mandantendesign wirken dort erst nach der Umstellung.

- **Schritt 3, 26.11.2026:** Die Angebote setzen die Wenzel-Kunden-Freigabe voraus. Nutzerentscheidung: zuerst die Kunden-Detailseite für alle Mandanten auf vollen Umfang ausbauen (`paket-b2b-kundenansichten-konzept-2026-11-26.md`), danach die Kunden- und die Angebots-Umschaltung. Befund: Der Wenzel-Nummernkreis im Mandantenweg steht bei 608, der Bestandsweg bei 1032; vor der Umschaltung angleichen.
