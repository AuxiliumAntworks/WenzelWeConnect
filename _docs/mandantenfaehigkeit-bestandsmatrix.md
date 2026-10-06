# Mandantenfähigkeit – Bestandsmatrix und betroffene Codebereiche

**Nutzerentscheidung 05.10.2026 – globale Einstellungskataloge:** Bausteinbibliothek einschließlich Vorgabewerten, Bausteinkategorien (`block-groups`), Leistungskategorien, Leistungen einschließlich ihrer zentralen Katalogpreisregeln, zentrale Variablen, Kundenarten, Länder, Bundesländer/Regionen, Angebots-/Ausschreibungs-/Leadstati, Ablehnungsgründe, Ausschreibungskategorien, Lademittel, Intermodal-Umschlagplätze, Angebotsstruktur, Angebotsprüfung und die Angebotsvorlagen unter `/system/settings/block-templates` gelten verbindlich für alle Mandanten ohne eigene Mandantenwerte. Diese Festlegung ersetzt ältere M/F- bzw. G+M-Vorschläge nur für diese Kataloge; Geschäftsdatensätze, angebotsspezifische Preise und historische Stände bleiben unverändert. [Definition und Kennzeichnung G/M](../_manual/einstellungen-geltungsbereich.md).

**Nutzerentscheidung 06.10.2026 – Sparten:** `/system/settings/sectors` verwaltet den gemeinsamen globalen Datenbestand `offer_block_sectors` für alle Mandanten, ohne eigene Mandantenwerte. Dies ersetzt die bisherige M/F-Zuordnung ausschließlich dieses Referenzkatalogs; historische Angebote und operative Zuordnungen bleiben erhalten.

**Nutzerentscheidung 06.10.2026 – KI-Einstellungen:** `/system/settings/ai` und die gemeinsame Konfiguration `contact_signature_ai_secret_config` gelten installationsweit für alle Mandanten ohne eigene Mandantenwerte. Bestehende Zugriffsrechte und Kontextgrenzen fachlicher KI-Eingaben/-Ergebnisse bleiben erhalten.

**Aktueller Stand 29.09.2026:** Die Frachtprüfungen und Korrekturen für 3, 6, 16 und 166 sind abgeschlossen. Die Entwürfe 209/210/430 mit vier fehlenden Matrizen bleiben auf ausdrücklichen Nutzerwunsch offen. Alle 1.068 registrierten PDF-Archive haben die lesende Größen-/Prüfsummen-/Zuordnungsprüfung bestanden. Die produktiven Mandanten-Workflowtabellen sind vorhanden, aber leer; damit fehlt die Dokument-/Inhaltsbindung der neuen Mandantenfreigabe weiterhin. Nachweise: [Fracht-Einzelprüfung](angebot-fracht-einzelpruefung-3-6-16.md), [Archiv- und Freigabebestand](angebot-archiv-freigabe-bestand.md).


Stand: 17.09.2026 · Quellcodebasis: `21a351f` · Arbeitspaket 1: Bestandsaufnahme.

Grundlage ist der [Projektauftrag, Entwurf 2.7](projektauftrag-mandantenfaehigkeit.md). Dieses Inventar beschreibt den lokalen Quellcode und die geplante Zuordnung. Es führt weder eine Migration noch eine Produktivumstellung durch. Zielregeln sind noch kein Nachweis einer bereits implementierten Mandantentrennung.

### Fortschreibung 29.09.2026 – Produktive Angebots-Eigentumszuordnung

Migration `355_offer_tenant_ownership.sql` wurde am 29.09.2026 einzeln produktiv ausgeführt und protokolliert. `offers` enthielt bei der Migration 584 Datensätze, alle mit Wenzel-ID 1; `offer_freight_matrices` enthielt 65 Datensätze zu 26 Angeboten, ebenfalls vollständig mit Wenzel-ID 1. Nullwerte, verwaiste Matrixreferenzen, nichtpositive Schlüssel und Matrix-/Angebotsabweichungen waren 0. Angebotsmandant und identische Matrix-/Angebotszuordnung werden durch zwei Fremdschlüssel geschützt. `customers`, `customer_contacts`, `customer_addresses` und ihre Beziehungen wurden nicht verändert und bleiben gemeinsam. Neue Angebote erhalten zwingend einen Mandanten; Kopien und Versionen übernehmen den Ursprungsmandanten. Lokaler MariaDB-Nachweis und produktive Strukturprüfung bestanden. Nach den einzeln geprüften Zeilenverknüpfungsreparaturen für Angebote 567, 180, 577 und 535 sowie der streng wertgebundenen Übernahme der 225 aktiven historischen Matrixzellen von Angebot 227 wies der damalige produktive Nur-Lese-Lauf 3.767 Positionen aus: 735 vollständig, 1.922 inaktiv-historisch, 572 exakt reparierbar in vier noch nicht veränderten Angeboten, 538 fachlich zu prüfen und 0 mit fehlender Matrix-Mandantenzuordnung. Angebot 227 selbst ist mit 225 aktiven Positionen vollständig; seine 261 Positionen deaktivierter Bausteine bleiben als historischer Stand erhalten und gehören nicht zum aktiven PDF.

Fortschreibung nach Angebot 378: Die 117 vorhandenen historischen Preiszellen sind nach Sicherung und Einzelreparatur vollständig zugeordnet; 13 technische Matrixzeilen wurden ergänzt. Preise und fachliche Angebotsdaten blieben unverändert. Einzelprüfung und Sieben-Seiten-PDF mit 13 × 9 Preisen bestanden. Der anschließende lesende Gesamtlauf umfasst 589 Angebote, 35 aktive Matrixbausteine und 3.767 Positionen: 852 vollständig, 455 exakt reparierbar in den drei unveränderten Angeboten 186 (225), 307 (225) und 394 (5), 1.922 inaktiv-historisch und 538 manuell zu prüfen. Fehlende Matrix-Mandantenzuordnungen: 0. Kein globaler Schreiblauf.

Fortschreibung nach Angebot 394: Die fünf vorhandenen historischen Preiszellen sind nach Sicherung und Einzelkorrektur vollständig zugeordnet; fünf technische Matrixzeilen wurden ergänzt. Preis-/Datenvergleich, unabhängige Einzelprüfung und vierseitiges PDF bestanden. Der anschließende produktive Gesamtlauf blieb lesend: 589 Angebote, 35 aktive Matrixbausteine, 3.767 Positionen; davon 857 vollständig, 450 exakt reparierbar in den unveränderten Angeboten 186 und 307 (je 225), 1.922 inaktiv-historisch und 538 manuell zu prüfen. Keine fehlenden Matrix-Mandantenzuordnungen und kein globaler Schreiblauf.

Fortschreibung nach Angeboten 186 und 307: Je 225 historische Preiszellen sind nach geschützter Sicherung und Einzelkorrektur vollständig zugeordnet; je 25 technische Matrixzeilen wurden ergänzt. Datenvergleiche, beide unabhängigen Einzelprüfungen und die PDFs bestanden. Abschluss dieser Einzelfallserie am 29.09.2026: Der produktive Nur-Lese-Gesamtlauf prüft 589 Angebote, 35 aktive Matrixbausteine und 3.767 Positionen. Davon sind 1.307 vollständig, 1.922 inaktiv-historisch und 538 manuell zu prüfen; es verbleiben 0 exakt reparierbare Positionen und 0 fehlende Matrix-Mandantenzuordnungen. Die manuellen Befunde bleiben unverändert: 346 `ambiguous_saved_zone`, 137 `conflicting_orphan_line_link`, 5 objektbezogene `missing_matrix_snapshot` und 55 `tariff_snapshot_mismatch`. Diese technischen Befunde sind einzeln mit dem gespeicherten Angebotsinhalt abzugleichen und bedeuten nicht pauschal fehlende PDF-Inhalte. Keine automatische Übernahme uneindeutiger Werte und kein globaler Schreiblauf.

Fortschreibung nach Korrektur der historischen Zelltextprüfung: Produktiv ausschließlich lesend bestätigt: 373 weitere Positionen sind vollständig, ohne Datenreparatur. Alle 346 bisherigen `ambiguous_saved_zone`-Meldungen entfallen; außerdem 27 durch verwaiste Altzellen verursachte Meldungen bei den Angeboten 53 und 125. Der Gesamtlauf umfasst weiterhin 589 Angebote, 35 aktive Matrixbausteine und 3.767 Positionen: 1.680 vollständig, 1.922 inaktiv-historisch, 165 zur Einzelprüfung, 0 exakt reparierbar und 0 fehlende Matrix-Mandantenzuordnungen. Sieben Angebote bleiben offen: 3 und 16 mit je 55 `conflicting_orphan_line_link`, 6 mit 55 `tariff_snapshot_mismatch`, sowie 166/209/210/430 mit zusammen fünf objektbezogenen `missing_matrix_snapshot`. Die 165 Positionsbefunde und fünf Objektbefunde sind getrennt zu zählen. Die Diagnose erkennt exakt belegte zeilenbezogene Zonentexte und bevorzugt die geprüfte aktuelle Zellverknüpfung vor obsoleten verwaisten Kopien. Angebotswerte und Mandantenzuordnungen wurden dabei nicht verändert.

### Fortschreibung 28.09.2026 – Angebots-Spezialbausteine im Mandanten-PDF

`TenantOfferPdfFreightSpot` verbindet gespeicherte Tagespreis-, Stückgut-/LTL-, FTL- und Tourdaten mit der reinen Mandanten-PDF-Komposition. `TenantOfferPdfCountries` erfasst dafür alle tatsächlich verwendeten Relations-, Tour-, Intermodal- und Standortländer in der Snapshot-Transaktion. `TenantOfferPdfSeaFreight` ergänzt gespeicherte Seefracht-Relationen, Lademittel-, Carrier- und Incotermkataloge, separate Kosten und Gültigkeit; die Schriftgröße stammt aus dem erfassten Mandantendesign. `TenantOfferPdfWarehouseCatalog` bindet Lagerstandorte, Auftragsmail, Modul-/Einheitsbezeichnungen und Lagerarten an den Angebotsmandanten; `TenantOfferPdfWarehouse` verarbeitet damit gespeicherte Lagerlogistikmodule ohne globale Einstellungsauswertung während der Ausgabe. Migration `354_tenant_warehouse_catalogs.sql` übernimmt den vorhandenen Lagerkatalog ausschließlich für Wenzel; andere Mandanten benötigen eine ausdrückliche Einrichtung über die nun arbeitsmandantenbezogene Lagerlogistik-Einstellungsseite. Speicherung verwendet Versionsvergleich und Audit. `TenantOfferPdfIntermodal` verarbeitet den gespeicherten FTL-Terminal- oder Bahnverbindungsstand; `TenantOfferPdfIntermodalPresentation` bindet Mandantenfarben und lokale Standardsymbole. Die reine Karte verwendet nur gespeicherte Stationen und Gleispunkte. `TenantOfferPdfLegacyContent` prüft und rendert getrennte Angebotsabschnitte, Positionen und Standorte. Fracht-Tarifzeilen sowie Preisänderungen bleiben validierte Matrixherkunft und werden nicht zusätzlich ausgegeben; unvollständige historische Zuordnungen führen zum Gesamtabbruch. Struktur-, Größen- und Mengengrenzen werden vor der Ausgabe geprüft. Keine Produktivmigration oder Produktivfreigabe.

## 1. Umfang, Belege und Grenzen

Erfasst wurden:

- **204 eindeutige Tabellennamen** aus SQL-Migrationen, PHP-Schemaerzeugung und der vorhandenen Datenbankdokumentation: [Tabelleninventar](mandantenfaehigkeit/tabellen.md).
- **657 HTTP-Registrierungen der Hauptanwendung und 4 des Kontakttools**, jeweils mit Methode, Controlleraktion und deklarierter Zugriffsregel; zusätzlich **80 physische PHP-Dateien unter `public/` und 2 Root-Fallbacks**: [Zugriffswege](mandantenfaehigkeit/zugriffswege.md).
- **236 statisch erkennbare Einstellungsschlüssel bzw. Präfixe** der zentralen Leser/Speicher: [Einstellungsbelege](mandantenfaehigkeit/einstellungen.md). Dynamische Schlüssel, direkte SQL-Zugriffe und JSON-Inhalte sind über die Familien unten eingeordnet und benötigen vor Migration einen Abgleich der tatsächlich gespeicherten Schlüsselnamen.
- Dateiablagen, Cache-/Temporärdaten, Cron-/CLI-Aufgaben, Microsoft-Integration sowie Suche, Exporte und öffentliche Freigaben.

Code-Discovery begann über den vorhandenen Wissensgraphen; Auth, Router und SettingsReader wurden als konkrete Symbole gelesen. Da graphgestützte Dateisuchen unzureichende Ergebnisse lieferten, wurden Tabellen-/Pfadliterale und Routendeklarationen anschließend unmittelbar aus dem Checkout erhoben. Die Routentabelle wurde ohne Bootstrap, Datenbankverbindung oder Request-Ausführung registriert und ausgelesen.

**Abgrenzung der statischen Erhebung:** Der vorhandene [Schemaauszug](datenbankstruktur.md) stammt vom **30.06.2026** und enthält 129 Tabellen. Die 204 Namen wurden zunächst aus Code und historischem Schema zusammengestellt. Im anschließenden [Live-Abgleich vom 17.09.2026](mandantenfaehigkeit/live-abgleich-2026-09-17.md) wurden alle 204 Namen bestätigt und 18 zusätzliche Tabellen eingeordnet (insgesamt 222). Der Bericht ergänzt Einstellungsschlüssel, Migrationsprotokoll und FTP-Dateibestand. Kernmetadaten sind im [Schemaabgleich](mandantenfaehigkeit/schema-baseline-und-migrationsabgleich.md) dauerhaft gesichert. Vollständige DDL-Definitionen, exakte Referenzsummen, verwaiste Verknüpfungen, tatsächliche Cronpläne und effektive Serverregeln bleiben offen. Keine Secretwerte oder fachlichen Dokumentinhalte wurden übernommen.

**Fortschreibung Funktionsrechte:** Der [Funktionskatalog](mandantenfaehigkeit/funktionsrechte.md) ergänzt diese Bestandsaufnahme um konkrete Aktionen für die Rechtevergabe. Aktueller lokaler Routenstand: 659 Hauptanwendungs- und 4 Kontakttool-Registrierungen (einschließlich der zwei neuen lokalen Rechteverwaltungsrouten). Die ursprünglichen 657/4 oben bleiben als damaliger Erhebungsstand dokumentiert.

## 2. Verbindliche Klassifikation

| Kürzel | Bedeutung | Zugriffsregel |
| --- | --- | --- |
| G | Gemeinsam | Gemeinsame fachliche Stammdaten oder zentrale technische Infrastruktur. Bedeutet niemals automatisch Leserecht für alle Benutzer. |
| M | Mandantenbezogen | Lesen, Schreiben, Suchen, Auswerten und Verarbeiten benötigen den geprüften Firmen- und Benutzer-/Jobkontext. |
| F | Ausdrücklich freigegeben | Gerichtete Freigabe für benannte Benutzer/Firmen oder externe Empfänger mit Zweck, Ressourcen und erlaubten Aktionen; bei Links zusätzlich Token-Gültigkeit. |

`G + M` usw. kennzeichnet eine notwendige Aufteilung innerhalb eines heutigen Speicherorts, keine vierte Datenklasse. F ist eine zusätzliche Zugriffserlaubnis; die Eigentumszuordnung M bleibt bestehen. Eine Freigabe von Ausschreibungsdokumenten erlaubt keine fremden Kalkulationen, Angebote, Leads oder Portalzugangsdaten.

Verbindlich aus dem Projektauftrag:

1. Alle historischen operativen Vorgänge gehören **Wenzel Logistics GmbH**. IDs, Referenzen, Nummern, Zustände und gespeicherte Dokumente bleiben erhalten.
2. Gemeinsame Kundenbasis: Name, UID, Adressen und Kunden-Ansprechpartner. Status, Konditionen, Potential sowie Innen-/Außendienst gehören zur jeweiligen Kunden-Mandanten-Beziehung.
3. WeCombi und Global Mind erhalten keine automatisch kopierten historischen Vorgänge oder Kundenbeziehungswerte. Bestehende WeCombi-Konfiguration darf nach Prüfung übernommen werden.
4. `offers.offer_company_id` und `offer_companies` bezeichnen bisher die anbietende Firma. Sie sind **keine Migrationsregel für Vorgangseigentum**. Die bisherige Abteilungsvorgabe in `OfferCompanyService::defaultIdForUser()` ersetzt keine Mitgliedschaft.
5. `user_m365_connections.tenant_id` bezeichnet eine Microsoft-Organisation. Die gleichnamige Spalte in `offer_freight_matrices` begründet ebenfalls keine durchgängige Zugriffstrennung.
6. Gemeinsame neue Ausschreibungsoriginale sind vom internen Firmenanteil zu trennen. Historische Wenzel-Originale werden nur ausdrücklich freigegeben.

## 3. Fachliche Bestandsmatrix

Die vollständige Tabellenzuordnung mit Struktur- und Codebelegen steht im [Tabelleninventar](mandantenfaehigkeit/tabellen.md). „Vorschlag“ benennt eine noch zu bestätigende fachliche Abgrenzung; ungeklärte bestehende operative Inhalte bleiben bis dahin Wenzel zugeordnet.

| ID | Bereich / heutige Speicherorte | Ziel | Betroffene Codebereiche und notwendiger Schnitt |
| --- | --- | --- | --- |
| D01 | Adressen, Kunden-Ansprechpartner, UID-Ergebnisse; Tags, Kundenkarten und Ladungssicherungsbilder | G | `CustomerAddress*`, `CustomerContact*`, `CustomerTagController`, `AddressMap*`, `LoadSecuringService`. Kontaktanlage erhält unveränderliche Herkunft Benutzer/Firma/Zeit; Import-/Mailanlage einschließen. Tags/Karten/Bilder als gemeinsame Stammdaten sind ein Vorschlag; geschäftliche Notizen/Bilder gesondert prüfen. |
| D02 | `customers`: Stammdaten und Geschäftsbeziehung in einer Zeile; Skontostaffeln, Routen, Außendienständerungen | G + M | `CustomerFormService`, `CustomerLiveSearchService`, `CustomerListExportService`, `CustomerPaymentTermsService`, `SalesAssignment*`. Status, Konditionen, Potential und Betreuung aus dem gemeinsamen Datensatz lösen; Listen, Filter, UID-Auswahl und Dokumente auf die neue Beziehung umstellen. |
| D03 | `customer_external_ids`, `customer_system_numbers`, `external_systems` | G + F | `CustomerExternalMappingService`, `CustomerExternalNumberService`, Importdienste. Quelle, Nummernraum und ausdrücklich gewählte Firmen bilden die Geltung; gleiche Nummer ist weder Identität noch Umsatzfreigabe. |
| D04 | Leads mit Einträgen, Kommentaren, Dokumenten, Mailimporten, Kalenderbezug und Benachrichtigungen | M | `LeadController`, `LeadDocumentController`, `LeadLookupController`, `LeadLinkController`, `LeadNotificationQueueService`, `LeadResponsibleNotificationService`. Kinddaten über denselben Lead-Mandanten schützen; Kontakte bleiben G, Vorgangsinhalte M. |
| D05 | Angebote, Positionen/Bausteininstanzen, Frachtmatrizen, Freigaben, PDFs, interne/Kunden-Versandnachweise, Notizen, Preisabfragen und Anpassungsläufe | M | `TenantOfferAccess`, `TenantOfferInternalDelivery`, `TenantOfferDelivery`, `TenantOfferPublicLink*`, `OfferController`, `OfferCompanyService`, `FreightMatrix*`, `OfferSalesNotificationService`. Eigentum vom anbietenden Unternehmen lösen; Kopie/Version/Import, Papierkorb und Sammeloperationen einschließen. Historische Snapshots und PDF-Archive unverändert erhalten. |
| D06 | Kundendokumente, Versionen, Anhänge, Freigaben, Passwortverlauf; Kooperationen und Preislisten | M, externe Zugänge F | `CustomerDocumentController`, `CustomerDocumentService`, `CustomerDocumentPdf`, `Cooperation*`. Gemeinsame Kunden-ID gewährt keinen Zugriff auf alle Verträge/Preislisten; Token und PDF-Schlüssel bleiben an Dokument und Firma gebunden. |
| D07 | Öffentliche Anfragen/Bestellungen, Leistungs- und Packstückzeilen, Dateien, Kundenportalnutzer und Zugangstokens | M + F | `PublicRequestController`, `PublicRequestRepository`, `CustomerAccess*`, `CustomerOrderAccessPolicy`, `CustomerAccessSession`. Firma vor Neuanlage serverseitig aus vertrauenswürdigem Eingang bestimmen; Token/Freigabe begrenzt Kunde, Firma und Funktion. Bestehende Links behalten Wenzel-Bezug. |
| D08 | Ausschreibungen, Originale, Teilnahme, Notizen, Preisabfragen, Nachrichten, Erinnerungen und Portale | G + M + F | `TenderController`, `TenderPageService`, `TenderPublicRequestActionService`, `TenderPortalService`, `TenderPortalReminderService`. Gemeinsamen Kern/Originale von Teilnahme/Interna trennen. Notizen, Credentials, Erinnerungen und Versand bleiben M. Dokumentfreigaben sind gerichtet; Historie nicht automatisch gemeinsam machen. |
| D09 | Umsatzfakten, Importdateien/-fehler/-profile | M | `RevenueController`, `RevenuePageService`, `RevenueFileComparisonService` und vorhandene Import-/Zuordnungsdienste. Historie Wenzel; neue Umsätze benötigen geprüfte Quellen-/Firmenkennzeichen. Laut Betriebshandbuch ist der bisherige Umsatzimport deaktiviert; Bestandsauswertung und Tabellen bleiben relevant. |
| D10 | Translogica/MSSQL, BMD, Shipping.net, Abgleichimporte und Dateiqueues | G als Stammdatenziel; Quellen/Läufe M | `app/External/MssqlContacts.php`, `MssqlAddressJobService`, `Address0ImportAnalysisService`, `ShippingnetAddressQueue`, `CustomerReconciliationController`. Pro Anbindung zugelassene Firmen, externe Kennzeichen und Idempotenzschlüssel erfassen; Rohdateien sind nicht allein wegen gemeinsamer Zielkunden G. |
| D11 | UID-Prüfläufe, Kontaktdatenvervollständigung und Reportversand | G + M | `MonthlyVatCheckService`, `MonthlyVatPlanService`, `ContactDataCompletionService`. UID-Ergebnis kann G sein; Auswahl nach aktivem Kundenstatus wird firmenabhängig. Zuständigkeit für zentrale oder firmenbezogene Prüfpläne/Reports entscheiden. |
| D12 | Newsletter: Kampagnen, Listen, Empfängersnapshots, Queue, Bibliothek, Bilder, Rückmeldungen, Abmeldungen | M; Sperrliste vorläufig G | `NewsletterController`, `NewsletterService`. Vorschlag: Kampagnen/Listen/Dateien/Absender pro Firma. Bestehende globale Abmeldesperre erhalten, bis eine ausdrückliche Regel vorliegt; keine automatische Wiederfreigabe beim Firmenwechsel. Auch „global attachments“ sind nicht automatisch mandantenübergreifend. |
| D13 | Benutzer, Rollen, Permissions, Geräte, Einladungen, vertrauenswürdige Netze und Präferenzen | Identität G; Firmenrechte M | [Auth](../app/Auth/Auth.php), `UserAdministrationController`, `AuthenticationController`, `UserPreferenceService`, `BrowserTestAccessService`. `Auth::can()` prüft bisher globale Rollen; Superadmin erhält Vollzugriff. Systemadministration, Firmenadministration, Rollenansicht und Benutzervertretung ausdrücklich trennen. |
| D14 | Interne Kontakte, Abteilungen, Bereiche, Leitungsrollen, Signaturwerte | M | `ContactSettingsController`, `ContactResponsibilityMatrixService`, `UserSignatureService`, `SignatureM365ProfileService`. Bestehende Geschäftskontakte Wenzel; pro Firmenmitgliedschaft eigenes Profil einschließlich Anschrift. Historische Zuordnungen erhalten, Loginidentität nicht duplizieren. |
| D15 | Microsoft-Verbindungen/Postfächer, Auswahlpräferenzen, Kalender-Abos/-Deltas, Outlook-Inbox, Adressbuchqueue | Private Identität G; Verwendung M | `M365ConnectionService`, [M365SelectionService](../app/Services/M365SelectionService.php), `M365SenderService`, `WeMailAccessPolicy`, `LeadCalendarIntegrationService`, `CustomerContactAddressBookService`. Microsoft-Rechte und WeConnect-Rechte gemeinsam prüfen; gespeicherte Auswahl/Fallbacks dürfen nicht in ein fremdes Firmenprofil führen. |
| D16 | Angebotsfirmen, Firmenkontaktdaten, Design, Branding, Variablen und `offer_settings` | M; technische Schlüssel G | `OfferCompanyService`, `CompanyContactSettingsController`, `BrandAssetService`, `SignatureBrandingService`, [SettingsReader](../app/Services/SettingsReader.php), [OfferSettingStore](../app/Services/OfferSettingStore.php). Schlüssel, Eindeutigkeit und Cache nach Geltung trennen; Fallbacks nur innerhalb erlaubter Firma. |
| D17 | Vorlagen, Text-/Bausteinkataloge, Status, Kategorien, Tarife, Zonenmodelle und Zuschläge | M, Wiederverwendung F | `OfferSettingsController`, `OfferBlockTemplateController`, `LeadStatusController`, `TenderCategorySettingsController`, `FreightMatrixCatalogService`, `ZoneModelService`. Explizite Verfügbarkeit statt automatischer globaler Nutzung. Historische Referenzen und geladene Instanzen bleiben erhalten; globale Referenzwerte fachlich festlegen. |
| D18 | Länder/Geografie, Packmittel/Fahrzeugtypen, Intermodal-Kataloge, neutrale Referenz- und Geocaches | G + M, feldweise | `CountryCatalogService`, `IntermodalController`, `TransportVehicleController`, `RouteDistanceController`, `DashboardReferenceDataService`. Vorschlag: neutrale Geometrie/Typen G, firmenbezogene Verfügbarkeit und kommerzielle Daten M. Transportländer sperren keine Kundenstammsicht. |
| D19 | Audit-/Änderungslogs, Systemsnapshots, Backuphistorie, Fehlerberichte, Verbesserungsvorschläge und KI-Begrüßung | Betrieb G, enthaltene Fachinhalte M | `Audit`, `AuditedPDO`, `SystemAdministrationController`, `BackupHistoryController`, `SystemErrorNotificationService`, `ImprovementSuggestionController`, `DashboardGreetingSettingsService`. Technische Gesamtverwaltung bleibt privilegiert; Inhalte, Screenshots, Suchergebnisse und KI-Kontext dürfen keine fremden Vorgänge offenlegen. |

### 3.1 Gemischte Kundenfelder und Potential

Die Zuordnung einer ganzen Tabelle reicht bei `customers` ausdrücklich nicht. Die folgenden Feldgruppen sind in `CustomerFormService`, den jeweiligen Fachdiensten bzw. dem Schema belegt:

| Feldgruppe / Beispiel | Ziel | Bestand / offene Abgrenzung |
| --- | --- | --- |
| `name`, `legal_name`, `uid_number`, `uid_absence_reason`, Straße/PLZ/Ort/Land, `parent_customer_id` | G | Gemeinsame Identität und Adresshierarchie; bestehende IDs/Verknüpfungen erhalten. |
| `email`, `phone`, `website`, `industry`, Register-/ZVR-Nummer | G als Stammdatenvorschlag | Allgemeine Unternehmensangaben von firmenbezogenen Ansprechpartner-/Vertragsangaben unterscheiden. |
| `status`, `payment_terms_days`, `invoice_cycle`, Skontostaffeln | M | Bestehende Werte Wenzel; Defaultwerte ebenfalls firmenbezogen auswerten. |
| `default_processor_contact_id`, `default_sales_contact_id` | M | Betreuung je Firmenbeziehung; Änderungsanträge, Suchfilter und Empfängerauflösung mitumstellen. |
| `bmd_debitor_number`, externe Nummern in Zuordnungstabellen | G + F | Bestehende Feld-/Tabellennutzung konsolidieren, Originalnummer erhalten; Geltung ausdrücklich festlegen. |
| `internal_note`, `cas_notes`, `general_info`, `financial_data` mit Quelle/Aktualität | Vorläufig M für ungeklärte Inhalte | Interne/fachliche Informationen nicht als gemeinsame Stammdaten freigeben. Feldweise entscheiden, welche geprüften allgemeinen Unternehmensinformationen G sein dürfen. |
| `default_delivery_equipment`, Ladezeiten und `default_loading_schedule_json` | G oder M nach Bedeutung, noch offen | Physische Standortdaten können G sein; kunden-/firmenvertragliche Vorgaben M. Keine pauschale Vererbung an neue Firmen. |
| Zugangstokens, Bestelloptionen, aktive Preisliste | M + F | `CustomerAccessConfigurationService` und `CustomerPriceListService::configureAccess()` aktualisieren heute nach Kunde/Zugangsart. Künftig zusätzlich Firmenkontext; eine gemeinsame Kunden-ID genügt nicht. |
| `leads.expected_revenue`, `expected_revenue_period`, `offer_types_json` | M am Lead | Durch `LeadSalesPotentialService` belegtes Leadpotential. **Kein automatischer Ersatz für das geforderte Kundenpotential.** Ein eigenständiger bestehender Kundenpotential-Speicher ist durch die hier geprüften Kundenfelder nicht belegt; Datenquelle/Berechnungsregel vor Migration klären. |
| `created_by`, `updated_by`, Quellen-/Zeitangaben | G als Herkunft der Stammdaten, zugriffsgeschützt | Belegte Historie erhalten; zusätzliche Anlagefirma für Kontakte dokumentieren. Migrationszeit und Migrationsbenutzer nicht als ursprüngliche Herkunft ausgeben. |

## 4. Einstellungen und Cache-Geltung

Heute enthält `offer_settings` sowohl fachliche Konfiguration als auch Infrastruktur und Geheimnisse. `SettingsReader` cached nach PDO-Verbindung/Tabelle/Schlüssel; `OfferSettingStore` liest/schreibt anhand des Schlüssels. Ein zusätzlicher Mandantenparameter nur in der Oberfläche reicht deshalb nicht.

| ID | Familie / Beispiele von Schlüsseln oder Speicherorten | Ziel / Regel |
| --- | --- | --- |
| S01 | `.env`, DB-Verbindung, `APP_KEY`, Basis-URLs, `system_cron_key`, Debug-/Betriebsparameter | G, zentrale Betriebsadministration. Bestehende Schlüssel erhalten; keine Secretkopien je Firma. Host-/URL-Zuordnung benötigt trotzdem einen geprüften öffentlichen Firmenkontext. |
| S02 | `auth_m365_*`, `offer_mail_m365_*`, `offer_mail_smtp_*`, `signature_graph_system_*`, `user_m365_*` | Anmeldung/Tokenverwaltung zentral bzw. privat G; Postfachverwendung und Absenderfreigabe M. Global Mind nutzt die bestehende Entra-Umgebung; kein neues Login je Firma. Versandberechtigung separat prüfen. |
| S03 | Rollen/Permissiontabellen, `user_preferences`, Einladungsregeln, Benachrichtigungseinstellungen, Filter-Session | G + M. Rollenstandard und individuelle Abweichung einschließlich „kein Zugriff“ pro Firma/Bereich; UI-Präferenzen nach persönlicher bzw. fachlicher Geltung aufteilen. |
| S04 | `customer_number_*`, externe Nummern, Quellenzuordnung | Gemeinsame interne Kundennummer G; Quellnummern mit ausdrücklicher Firmengeltung F. Keine numerische Umdeutung oder Verlust führender Nullen. |
| S05 | `design_settings`, `branding_assets`, `wenzel_company_contact_*`, `wenzel_booking_contacts_json`, `signature_*`, `admin_brand_*` | M für Firmenauftritt und Kontaktprofile. Neutralen Login-Auftritt gesondert festlegen. Verschachtelte JSON-Werte ebenfalls klassifizieren. |
| S06 | `pdf_*`, `lead_pdf_*`, `customer_document_*`, Briefpapier, Logo-/Schriftpfade, PDF-Passwörter | M, neutrale Schriftdateien G. Vorschau, Hintergrund-PDF und öffentliche Ausgabe verwenden den Vorgangsmandanten; bestehende PDF-Dateien unverändert. |
| S07 | `offer_number_*`, `cooperation_number_*`, `default_*`, Tarife, Lager-/Seefrachtkonfiguration, Status-/Textkataloge, `global_text_variables` | M oder geprüfte F. Kunden- und Angebotsnummerierung unterscheiden; konkurrierende Nummernvergabe und historische Nummern sichern. „global“ im Namen ist kein Freigabebeleg. |
| S08 | `public_request_*`, `customer_portal_*`, Zugangscodes, Standardverantwortlicher und öffentliche Leistungsfreigaben | M + F. Öffentlicher Eingang und Kundenfreigabe bestimmen Firma, Zuständigkeit, Preise, Branding und Absender. |
| S09 | Mailvorlagen, `offer_mail_*` ohne Verbindungsgeheimnisse, `lead_mail_*`, Erinnerungen, `newsletter_*`, `system_mail_template_*` | Fachliche Vorlagen/Empfänger M; technische Versandlimits gegebenenfalls zusätzlich G. Empfängerprofil richtet sich nach der Rolle, in der die Person informiert wird. |
| S10 | `shippingnet_companies_config`, MSSQL-Konfiguration, `monthly_vat_*`, `contact_data_completion_*`, `cron_status_*` | G + M: Datenanbindung, Quellenfreigabe, Arbeitsauftrag, Empfänger und Statusreichweite separat. Dynamische Statusschlüssel dürfen Mandanten nicht überschreiben. |
| S11 | HMRC-Zugang, technische Karten-/Routing-Endpunkte, `dashboard_greeting_ai_*`, externe Service-Caches | Technischer Dienst G als Vorschlag; Nutzungsberechtigung, Kontext und kundenspezifische Ergebnisse begrenzen. Zugangsdaten weder ausgeben noch ungeprüft kopieren. |
| S12 | Nicht statisch aufgelöste Schlüssel, direktes SQL, JSON-Unterfelder und spätere Erweiterungen | Vor Migration einzeln einer obigen Familie zuordnen. Unbekannt bedeutet nicht global; ungeklärte fachliche Bestandswerte bleiben Wenzel. |

Für jeden umgestellten Speicher gelten dieselben Grenzen bei Lesen, Schreiben, Cache-Schlüsseln, Invalidierung, Defaultwerten, Versionsständen und administrativer Bearbeitung. Dynamische Namensfamilien wie `cron_status_*` und `lead_pdf_*` müssen mit realen Schlüsseln abgeglichen werden, ohne geheime Werte zu exportieren.

## 5. Dateien, Zwischenspeicher und öffentliche Assets

Pfadangaben sind im Code belegte Ablagemuster, kein Verzeichnislisting des Produktivservers. Eine physische Verschiebung sämtlicher Bestandsdateien ist nicht vorausgesetzt: Entscheidend ist die geprüfte Zuordnung von Metadatensatz, Eigentümer/Freigabe und tatsächlichem Dateipfad. Bestehende Links müssen über kontrollierte Auflösung erhalten bleiben.

| ID | Ablage / Inhalt | Ziel und betroffene Ausgabe |
| --- | --- | --- |
| F01 | `storage/lead_documents`, `storage/public_requests` | M; `LeadDocumentStorageService`, `PublicRequestRepository` und zugehörige Downloads/Anhänge. Upload darf nicht an fremde Lead-/Anfrage-ID gebunden werden. |
| F02 | `storage/offer_pdf_archive`, `storage/offer_mail_originals` | M; `OfferController`, `OfferSourceMailStorageService`, `PublicOfferAssetController`. Archivdatei, Version, Ursprungsmail und öffentliche Token müssen demselben Vorgang zugeordnet sein. |
| F03 | `storage/customer_documents`, `storage/customer_document_templates`, `storage/offer-company-letterheads` | M; `CustomerDocumentService`, `OfferCompanyService`; Passwort-/Freigabeumfang, Vorschau, Anhänge und Sammelausgabe einschließen. Historisches Briefpapier nicht ersetzen. |
| F04 | `storage/tender_documents`, `storage/tender_message_attachments` | G/M/F je Dokumentklasse; `TenderController`. Notizbilder ebenfalls zuordnen, auch wenn sie anders/inline gespeichert sind. ZIP-/Sammeldownload prüft jede Datei. Historie Wenzel. |
| F05 | `storage/newsletters/images`, `storage/newsletters/library`, übriges `storage/newsletters` | M, publizierte Kampagnenassets F; `NewsletterService` und öffentliche Bild-/Anhangendpunkte. Vorschau-/Bibliotheksinhalt ist nicht automatisch öffentlich. |
| F06 | `storage/branding`, interne Fotos in `storage/contacts`, `public/signatur/logo.svg` als Fallback | M; öffentliche Projektion F. `StoredAssetService`, `BrandAssetController`, `SignatureBrandingService`, `SignatureContactService`. Firmenprofil, Logo und Cache gemeinsam auflösen; interne Fotos nicht pauschal freigeben. |
| F07 | `storage/customers/logos`, Kundenkontaktbilder in `storage/contacts`, `storage/customer_address_maps`, `storage/customer-load-securing` | G als Stammdatenvorschlag; Auftrags-/Angebotssnapshots M. `CustomerContactImageService`, `AddressMapSnapshotService`, `LoadSecuringService`. Historische Ablage unter `public/storage/customers/logos` wird im Code ebenfalls berücksichtigt und muss serverseitig geprüft werden. |
| F08 | `storage/generated/intermodal-maps`, `storage/cache/address-map`, DB-Geocaches | Neutrale Geometrie G; kunden-/vorgangsbezogene gerenderte Karten M. Cache-Schlüssel und Dateinamen müssen den benötigten Inhalt-/Firmen-/Rechteumfang abbilden. |
| F09 | `import/import_sn/adresses`, `import/import_adressen`, `storage/shippingnet-companies-queue` | Rohdateien und Jobmetadaten M je Anbindung/Firma bzw. privilegierte Quellverwaltung; freigegebene Stammdaten können G werden. Eingang, Verarbeitung, Fehler, Archiv und Wiederholung gleichermaßen zuordnen. |
| F10 | `storage/improvement_suggestions`, `replies`, `storage/system-error-reports`, Logs und Systemsnapshots | Zentrale Administration G, enthaltene Firmeninhalte M. Screenshots, Antwortbilder und Fehler-Mailanhänge nur berechtigten Empfängern; keine Freigabe durch allgemeines `settings.view`. |
| F11 | `storage/fonts`, statische Frontend-/Hilfsassets | G bzw. ausdrücklich öffentlich. Eigene Fonts-Route ist kein allgemeiner Zugriff auf `storage`. Dynamische oder hochgeladene Inhalte nicht in diese Ausnahme einordnen. |
| F12 | PHP-Uploadtmp, temporäre XLSX/ZIP/PDF-/mPDF-Dateien, Mailanhänge in Verarbeitung, Sessions/Browserfilter | M bei Fachinhalten; G bei rein technischer Infrastruktur. Kontext während Verarbeitung/Download erhalten, Namen nicht als Autorisierung verwenden, temporäre Artefakte nach Ablauf entfernen. |
| F13 | Datenbank-/Dateibackups und OneDrive-Archiv | Gesamtsicherung G nur für Betriebsadministration; umfasst mehrere Mandanten. Firmenadmin erhält keinen kompletten Restore/Download. Mandantenselektiver Restore ist nicht durch vorhandenes Vollbackup garantiert. |

## 6. Zugriffswege und konkrete Prüfpunkte

Alle registrierten Methoden und Controller stehen im [Einzelinventar](mandantenfaehigkeit/zugriffswege.md). Die Zielregeln unten ergänzen die heutigen Routerrechte; sie behaupten keine aktuellen Datenlecks.

| ID | Zugang / Ist-Beleg | Notwendige Mandantenprüfung |
| --- | --- | --- |
| Z01 | `Auth::can`, Router, Benutzerverwaltung, direkte Login-/2FA-/Gerätepfade, Rollenansicht, Impersonation | Identität, Firmenmitgliedschaft, wirksame Rolle/Abweichung und Aktionsrecht getrennt prüfen. Geöffnete Formulare behalten ihren geprüften Firmenbezug; Sessionwechsel in anderem Tab darf ihn nicht verändern. |
| Z02 | Normale CRUD-Routen und direkte PHP-Wrapper; `GET`- und `POST`-Varianten | Ressourcen-ID gegen Mandant und Aktion prüfen, ebenso alle Eltern-/Kindreferenzen. Fehlende oder widersprüchliche Firmenangabe ist außerhalb der definierten Wenzel-Übergangsregel kein Zugriff. |
| Z03 | `/admin/customers/search`, `/admin/customers/export`, Lead-/Offer-/WeMail-Suche, Umsatzsuche, Dashboard, `/admin/offers/analysis`, `/admin/tenders/analysis`, Kategorien-/Angebotstyp-Excel | Gemeinsame Stammdaten und erlaubte Firmenfelder getrennt projizieren. Filteroptionen, Zähler, Pagination, Autocomplete und Exporte müssen dieselbe Sicht wie Detailseiten verwenden. `CustomerListExportService` exportiert heute u. a. Status/Außendienst; `CommercialStatusAnalysisService` nutzt Kundenbetreuung. |
| Z04 | Lead-/Angebots-/Kundendokumentdownloads, PDF-Archive, Ursprungsmails, Tender-Sammeldownloads, Bilder, Mailanhänge | Jede Datei gegen ihren Metadatensatz/Elternvorgang prüfen, inklusive Sammeldateien, Vorschau, Range-/HEAD-Verhalten und Pfadmanipulation. Gleicher Kunde oder bekannte Datei-ID genügt nicht. |
| Z05 | `/angebot`, `/angebot/download`, `/dokument`, `/dokument/download`, `/anfrage`, `/request`, Tender-Aliasse, Newsletter-Abmeldung/Assets | Öffentliche Token-/Eingangszuordnung ergibt Firma und beschränkte Ressourcen. `OfferPortalTokenService::find()` löst den Angebotsdatensatz heute über Token auf; daran künftigen Firmenkontext anschließen. Zusätzliche gepostete IDs dürfen ihn nicht wechseln. Abgelaufene/widerrufene Freigaben prüfen. |
| Z06 | `/asset/*`, `/signatur/*`, separater Kontakttool-Host mit `/*`, Kontaktfoto, Fonts | Neutrale Assets G; Firmenassets/Profilfelder als bewusste öffentliche Projektion F. `SignatureContactService` sucht heute per E-Mail in `wenzel_contacts` und ergänzt zentrale Firmenangaben; künftig eindeutiges Firmenprofil statt globalem Fallback. |
| Z07 | `/cron/*`, CLI-Wrapper, Microsoft-Webhook, Hintergrundqueues | Cron-Authentisierung ist technische Erlaubnis, kein Firmenkontext. Queue-/Subscriptiondaten müssen die fachliche Firma/Zielverbindung bestimmen; Retry und Callback unabhängig von Browser-Session. Webhook prüft bereits Subscription und `clientState`; Firmen-/Kalenderzuordnung ergänzen. |
| Z08 | System-/Backup-/Fehler-/Audit-/Abgleichansichten, CLI-Wartung, Diagnosepfade | Systemadministration ausdrücklich privilegieren. Firmenadmin darf weder Gesamtlogs noch Dumps, globale Impersonation oder fremde Rohimporte sehen. Physische Diagnoseendpunkte gesondert prüfen (A24). |
| Z09 | `/mail`, Mailauswahl/-aktionen/-anhänge, `/mail/assign/search`, Microsoft-OAuth, Signatur-AD-Writeback | Benutzergebundene Microsoft-Verbindung und tatsächlich erlaubtes Postfach prüfen, zusätzlich Firmenrecht für Zielkunde/-lead/-angebot. Fallback auf anderes Postfach, Copy/Move, Entwurf, Versand, Anhänge und Kontaktübernahme berücksichtigen. |

## 7. Hintergrundjobs und CLI

Zugriffsschutz und Registrierung sind getrennt: Zahlreiche Cronrouten sind im Router `@public`, prüfen den System-Cron-Schlüssel aber im Controller. Der aktuelle Code führt teilweise Schemaerzeugung in Services aus; diese Nebenwirkung muss bei der späteren Online-Migration mitgeprüft werden.

| Aufgabe / Einstieg | Bestand / Ziel | Umstellungsanforderung |
| --- | --- | --- |
| Leadkalender: `/cron/lead-calendar-sync`, Wrapper, `/webhooks/microsoft/lead-calendar` | Lead-/Kalenderkontext M; `LeadCalendarIntegrationService`, Delta-/Subscriptiondienste | Abos, Kalender, Delta-Cursor, Events und Deduplizierung an richtige Firmenverwendung binden; eine gemeinsame persönliche Verbindung darf keine doppelten Abos/Events erzeugen. |
| Adressbuch: `/cron/customer-contact-address-book-sync` | Gemeinsame Kontakte G, Zielkonto/Queue M | `CustomerContactAddressBookService`: Quellkontakt und berechtigte Zielverbindung getrennt; Entfernen einer Mitgliedschaft beeinflusst nicht fremde Zielkonten. |
| Newsletter: `/cron/newsletters/process`, `public/cron/newsletters-process/index.php` | Kampagne/Zustellung M, bestehende Sperrliste global wirksam | Einreihen, Claims, Termin, Abbruch, Wiederholung, Anhänge und Abschlussmail behalten Firma/Absender/Empfänger; globales Stundenlimit nicht versehentlich vervielfachen. |
| Leadinfo: `/cron/lead-notifications`, Wrapper | `lead_notification_queue`, `LeadNotificationQueueService` M | Digest nur aus erlaubten Vorgängen; Empfängerprofil nach Empfängerrolle; Migration erzeugt keine alten/neuen Doppelmeldungen. |
| Angebotsreminder: `/cron/sales-reminders`, Wrapper | `OfferReminderProcessor` M | Zuständigkeit, Vorlagen, Absender, Links und Wiederholungszähler pro Vorgang erhalten. |
| Ausschreibung: `/cron/tender-reminders`, `/cron/tender-portal-reminders` | `TenderController`, `TenderPortalReminderService` M | Gemeinsamer Ausschreibungskern bedeutet nicht gemeinsame Zugangsdaten oder Reminderempfänger. |
| MSSQL: `/cron/mssql-address-jobs`, Wrapper; Admin-Queue-Worker | `MssqlAddressJobService` G/M | Quellanbindung und erlaubte Firmen unveränderlich am Job; lesender Herstellerzugriff, Änderungen am lokalen Bestand kontrolliert. |
| BMD: `/cron/address0-bmd-import`, Wrapper | `Address0ImportAnalysisService` G/M | Lauf/Zeile/Datei zuordnen; fortsetzbare Verarbeitung ohne fremde oder überschriebene Nummern. |
| Shipping.net: `/cron/shippingnet-companies`, `/cron/shippingnet-companies-worker`, Wrapper | `ShippingnetAddressQueue` G/M | Eingang/Claim/Arbeitsdatei/Retry/Archiv an Anbindung/Firmenfreigabe; Worker verlangt CLI. Quellfreigabe aktuell Wenzel/WeCombi; Global Mind später konfigurierbar. |
| UID: `/cron/monthly-vat-check`, Wrapper; manuelle Läufe | Gemeinsames Ergebnis G, Auswahl/Plan/Empfänger festzulegen | Länder-/Aktivfilter, Planparameter und laufenden Fortschritt konsistent halten; einmaliger globaler Quellabruf darf Reports nicht global freigeben. |
| Kontaktdatenprüfung: `/cron/contact-data-completion`, Wrapper | `ContactDataCompletionService` G/M | Datenqualität von Firmenverantwortlichkeit/Empfängern trennen. |
| Fehlerberichte: `tools/process-system-errors.php` | Zentrale Betriebsqueue G mit sensiblen Nutzdaten | `SystemErrorNotificationService`: Systemempfänger und Berichtinhalt schützen; kein Firmenadmin erhält fremde Details. |
| Backup: `tools/backup-to-onedrive.sh`, `tools/mariadb-dump-private.sh`, `/cron/backup-report` | Gesamtbetrieb G | Separate Credentials/Privilegien, Gesamt-Restore testen; keine normale Rückfallstrategie durch altes Backup nach laufenden Schreibvorgängen. |
| Migration/Wartung: `tools/migrate.php`, Secret-/TOTP-/Kundenschlüssel-Migrationen, FK-/Audit-/Schema-Prüfer | Technische Administration G mit Zugriff auf M | Kompatible Versionen, expliziter Umfang, Wiederholbarkeit und keine versehentliche globale Bereinigung. Diese Skripte wurden für das Inventar nicht ausgeführt. |

Weitere lokale Tools (`check-class-imports`, `phase2-structure-check`, Design-/Grafik-/Permission-Prüfer, MSSQL-Treiberprüfung, rclone-Installation) sind Entwicklungs-/Betriebswerkzeuge G. Sie sind keine neuen mandantenbezogenen HTTP-Funktionen. Maßgeblich bleiben echte serverseitige Cronpläne und zusätzlich installierte Skripte; diese sind im Betriebsabgleich zu erheben.

## 8. Konkrete Befunde und nächste Umsetzungsschnitte

1. **Zentrale Autorisierung:** `Auth::can()` und `Router::enforceAccess()` kennen derzeit keinen Firmenparameter. Zuerst einen geprüften Kontext und zentrale Rechteauswertung aufbauen; alle im Inventar erfassten Wege müssen sie verwenden oder einen ebenso geprüften externen/Jobkontext besitzen.
2. **Gemischte Kundenzeile:** Stammdaten und Firmenbeziehung werden heute zusammen gelesen/geschrieben. Zuerst Feldinventar und Zuordnungsmodell, dann Formulare, Exporte, Filter und Benachrichtigungsempfänger gemeinsam umstellen.
3. **Firmenauswahl ist keine Isolation:** `OfferCompanyService` bestimmt Defaults u. a. über Abteilung/Firmennamen und ergänzt bestehende Angebotsfirmen. Diese Logik muss vom neuen Mandanteneigentum getrennt bleiben.
4. **Cache und Fallbacks:** Globale Einstellungen und benutzerbezogene letzte Microsoft-Auswahl können bei mehreren Firmen falsche Werte liefern. Kontext in Speicher und Cache aufnehmen; fehlende Profildaten nicht aus anderer Firma ergänzen.
5. **Getrennte Einstiegspunkte:** Router, physische PHP-Dateien, Kontakttool und CLI müssen zusammen abgedeckt werden. Nur einen Firmenselektor oder nur HTTP-Middleware einzubauen wäre unvollständig.
6. **Schemaänderungen während Requests:** `ensureSchema()`-Pfade (z. B. `OfferCompanyService`) vor der produktiven Migration auf DDL, Backfill und Sperrwirkung prüfen. Keine pauschale Annahme unterbrechungsfreier Änderung.

Die konkreten Risiken, notwendigen Bereinigungen, Abnahmen und Rückwege stehen im [Auswirkungsregister](mandantenfaehigkeit-auswirkungsregister.md).

## 9. Offene Nachweise und Abschluss des Inventars

O01 und O02 sind nach dem [Live-Abgleich](mandantenfaehigkeit/live-abgleich-2026-09-17.md) teilweise erhoben, noch nicht abgeschlossen. Dort stehen die 18 ergänzten Tabellen und verbleibenden Beleggrenzen.

Die statische Bestandsaufnahme ist dokumentiert. Für ein migrationsreifes Inventar fehlen folgende klar begrenzte Nachweise; sie sind keine stillschweigend getroffenen Entscheidungen:

| ID | Nachweis / Entscheidung | Benötigter Beitrag | Blockiert |
| --- | --- | --- | --- |
| O01 | Tatsächliche Tabellen/Spalten/Indizes, Constraints, Schlüsselnamen, Migrationsstand und verwaiste Beziehungen gegen die 204 Namen abgleichen; zusätzliche Runtime-DDL erfassen | Entwicklung + Betrieb, nur Struktur-/Summendaten ohne Secrets | Endgültige Migrationsskripte und Mengen-/Sperrplanung |
| O02 | Dateireferenzen, fehlende Dateien, alte öffentliche Ablagen, Symlinks, vHosts, Nginx-/Apache-Regeln, installierte CLI-/Cronjobs | Betrieb | Vollständiger Auslieferungs-/Jobnachweis |
| O03 | Änderung/Löschung/Zusammenführung gemeinsamer Kunden, Adressen und Originalunterlagen; historische Ausschreibungsfreigabe | Fachverantwortung | Rechte-/Freigabematrix |
| O04 | Felder für gemeinsame Tags/Karten/Bilder, Kundenrouten, Referenz-/Intermodal-/Fahrzeugkataloge; zentrale versus Firmenprüfpläne | Fachverantwortung + Entwicklung | Migration dieser gemischten Bereiche |
| O05 | Newsletter: Reichweite Abmeldung/Einwilligung, Bibliotheksfreigabe und Versandkontingente | Fachverantwortung | Aktivierung Newsletter weiterer Firmen |
| O06 | Reale Translogica-Views und Shipping.net-Dateimuster, Mandantenmerkmal, stabile Schlüssel, Perioden-/Betrags-/Korrekturregeln | Quellenverantwortliche/Hersteller | Neue Quellen-/Umsatzimporte, nicht das technische Fundament |
| O07 | Firmenstammdaten, Nummernkreise, Postfächer/Absenderrechte, Benutzer-Mitgliedschaften und Kontaktprofile | Firmenadministration | Einrichtung/Freischaltung weiterer Firmen |
| O08 | Historische Dokumentstände, Mengen, Online-DDL-/Lastgrenzen, offene Sessions/Jobs, unterstützte Versionsübergänge und datenerhaltender Rückweg | Entwicklung + Betrieb | Produktive Umstellung |

Die Rollen in dieser Tabelle sind Arbeitszuständigkeiten; konkrete Personen und Abnahmetermine sind noch nicht benannt. Vor Freischaltung eines weiteren Mandanten müssen die betreffenden offenen Punkte und alle P0-Einträge des Auswirkungsregisters abgeschlossen sein. Ein offener Punkt darf nicht durch pauschale Freigabe oder einen stillen Wenzel-/Global-Fallback ersetzt werden.

Ergänzung 17.09.2026: Lokaler Angebotsrollen-Entwurfseditor bringt zwei weitere Routen mit. Der aktuelle [Funktionskatalog](mandantenfaehigkeit/funktionsrechte.md) umfasst 668 Registrierungen und 463 Controller-Funktionen. Die zwei lokalen Entwurfs-/Audittabellen sind mandantenbezogen; keine produktiven Tabellen oder operativen Grants.

Ergänzung 17.09.2026: [Angebotsumfang](mandantenfaehigkeit/angebots-datenumfang.md) mit drei Außendienst-Modi lokal umgesetzt. Lokale Migrationen 006/007 ergänzen Angebots-/Kundenzuordnung sowie mandantenbezogene Rollenumfänge, Ersteller, Außendienstzuordnungen und Einstellungs-Audit. Neue lesende Prüfansicht verbindet Objektfilter und Aktionsrechte in der Abfrage. A01/A02 und die operative Absicherung bleiben offen; produktive Bestandszahlen unverändert.

Fortschritt 17.09.2026: Die bestehenden Angebots-Lesewege sind im explizit aktivierten lokalen Modus angeschlossen: Übersicht mit Suche, Zählern und Auswahlwerten sowie reine Grunddatenansicht. Übrige Aktions-/Datei-/Token-/Jobwege bleiben offen. Details und Grenzen im Dokument „Angebots-Datenumfang“ und Betriebshandbuch Kapitel 29. Keine produktive Aktivierung.

Fortschritt 21.09.2026: Der lokale Detail-Leseweg umfasst Angebotsdaten und `offer_items` über das autorisierte Elternangebot. Beide Abfragen verwenden den vollständigen Rechtefilter; interne Kalkulation, Bausteine, Frachttarife, Kommentare, Dateien und operative Aktionen sind weiterhin getrennt zu prüfen. Details: [Angebots-Datenumfang](mandantenfaehigkeit/angebots-datenumfang.md). Produktiver Bestand unverändert.

Fortschritt 21.09.2026: Zentrale lokale Oberflächenadministration unter Einstellungen → Mandanten & Rechte, zusätzlich beim Benutzer. 39 Angebotsaktionsrechte je Rolle und persönliche Ausnahmen wirksam administrierbar, getrennt von Entwürfen; versionierter Formularbezug und atomare Änderungshistorie. Datenstufen und Außendienstumfang zentral erreichbar. Weitere Fachbereiche, Rollenzuweisungen und Produktivumstellung bleiben offen. Einzelheiten im Angebots-Datenumfang und Betriebshandbuch 29.


### Umsetzungsstand 21.09.2026: lokale Mandantenpflege

Einstellungen → Mandantenpflege (`/admin/settings/tenants`) bietet Registry-Übersicht, Anlage deaktivierter Mandanten, Namensänderung und Änderungshistorie. Kürzel sind unveränderlich. Separate explizite Registry-Administratorenberechtigung; keine Ableitung aus mandantenbezogenen Angebotsrechten. Neue Struktur: `TenantRegistryController`, `TenantRegistry`, View `tenancy/registry.php`, deklarative GET-/POST-Routen; lokale Migration 009. Revision, CSRF, signierter Kontext und atomarer Audit abgesichert und mit MariaDB-/HTTP-Regression geprüft. Keine automatische operative Datenzuordnung, Mitgliedschaft oder Rolle bei Anlage. Aktivierung weiterer Mandanten, produktive Migration und Mitgliedschaftspflege bleiben offen. Details im Betriebshandbuch Kapitel 29.


### 21.09.2026 – Mandantendesign lokal umgesetzt

Gemeinsames Grunddesign und getrennte Profile mit 22 zulässigen Designwerten. Mandantenreiter, Vererbungskennzeichnung, eigene Werte, unabhängige Gruppenkopie mit ausdrücklich ausgewähltem Logo, Vorschau/Änderungsvergleich, Wiederherstellung und Konfliktschutz. Wenzel-Ausgangswerte aus dem synthetischen lokalen Bestand einmalig gesichert. Separate Design-Lese-/Schreibrechte, Prüfung von Quelle/Ziel, eigene Logo-Inhalte im Profil/Audit, keine globale Rollenabkürzung. Neue Controller-/Service-/View-Struktur und lokale Migration 010, keine Monolitherweiterung. Die neuen Profile wirken derzeit in den Muster-/PDF-Bildschirmvorschauen; operative Darstellung und tatsächliche PDF-Erzeugung bleiben anzubinden. Produktive Wenzel-Daten unverändert. Betriebsdetails und Tests: Kapitel 29.


### 21.09.2026 – Lokale Mailprofile und Nummernkreise je Mandant

Separate Einstellungsoberfläche mit Mandantenreitern, Vorschauvergleich und Audit; Wenzel als expliziter primärer Mandant. Mailkonfiguration kann eigenständig von Wenzel übernommen werden, ohne Kennwörter/OAuth-Verbindungen/Versandfreigaben. Eigene SMTP-Kennwörter sowie Microsoft Client Secret/Access-/Refresh-Token mandanten- und zweckgebunden verschlüsselt; OAuth-State, Redirect-Domain, Absenderidentität, Tokenrotation und Trennen sind angeschlossen. Rechte getrennt für Mail und Nummernkreise. Angebote/Kunden/Kooperationen besitzen eigene Präfixe, Formate und Zähler, eindeutige Reservierungen, Altbestandsprüfung und Sperren; Präfixänderung schreibt keine Bestandsnummern um. Controller und Services außerhalb des Monolithen. Altaufrufer ohne Mandantenbezug und der produktive Umschaltpunkt bleiben offen. Lokale externe Versandsperre bleibt bestehen. MariaDB-/Routenregression und parallele Reservierung geprüft. Details: Betriebshandbuch Kapitel 29.

## Arbeitsmandant / Kopfzeilenumschalter – lokaler Stand 21.09.2026

Kopfzeile zeigt den aktiven Arbeitsmandanten links vom Benutzermenü; Auswahl nur bei mehreren aktiven, operativ freigegebenen Mitgliedschaften. Administration und Arbeitsmandant bleiben getrennt. Neue Zuordnung: `tenant_workspace_releases` ist mandantenbezogen, `tenant_workspace` in der Sitzung benutzer- und mandantenbezogen; Browser-Revision enthält keine Geschäftsdaten. Neue Routen `/admin/tenant-home` (GET) und `/admin/tenant-switch` (POST), Controller/Service/Renderer `TenantWorkspace*`, eigene Views/Assets, Layout und Angebotslesecontroller betroffen.

Auswirkungen: Signierter Wechsel mit CSRF, erneut geprüfter Mitgliedschaft/Freigabe und Revisionskonflikt; feste Startseite statt alter Objekte, Warnung vor Datenverlust und Bearbeitung in alten Tabs. Sitzungskontext ersetzt keine Objekt-/Aktionsrechte. Nur Wenzel operativ freigegeben; Mehrmandantenwechsel nur in isolierter Regression getestet. Browser-Tab-Sperre ersetzt keine serverseitigen Prüfungen der noch globalen Altwege. Vollständige Isolierung von Schreiben, Dateien/PDF, Suche/Export, öffentlichen Links, Microsoft und Jobs bleibt Voraussetzung für weitere operative Freigaben. Handbuch 29 enthält Installation, Rücknahme und Prüfnachweise.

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

Migration 022 ergänzt `revenue_facts.tenant_id` mit verifizierter Wenzel-Erstzuordnung. `TenantCustomerRevenue` bindet Jahresauswahl, Zähler und Summen an aktiven Mandanten/Kunden, explizites Leserecht **revenue**, persönliche Ausnahmen und aktive Freigaben. Fremde Adressen oder widersprüchliche externe Kunden-/Quellenzuordnungen werden ausgeschlossen. Zusätzlich bleibt `revenue.view` erforderlich. Keine automatische Rechtevergabe.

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


### 22.09.2026 – Freigabeentscheidungen vorbereitet, Oberfläche weiterhin gesperrt

- Zuordnung: Freigabezeilen gehören über das geprüfte Angebot zu dessen Mandant; interne Kontakte benötigen `tenant_internal_contacts`, Entscheider explizite `users.wenzel_contact_id` plus aktive Mitgliedschaft, Objektumfang und konfigurierbares Aktionsrecht.
- Code: neuer `app/Tenancy/TenantOfferApproval.php`; indirekte Altaufrufe in `OfferApprovalActionService` im Pilot gesperrt. Anforderung/Entscheidung/Audit atomar, all/any, Zuständigkeitsprüfung ohne Administrator-Override, Konflikt-/Wiederholungsschutz. Keine Migration nötig.
- Nachweis: synthetischer MariaDB-Workflowtest mit eigener Freigabefixture; Legacy-Service- und Routenregression bestehen. Kein Produktivdeployment.
- Offene Auswirkung: Dienst noch nicht über HTTP angeschlossen; PDF-Artefakt/Archiv, dauerhafte Benachrichtigung und signierte Oberfläche samt Kontakt-Livesuche fehlen weiterhin. Bestehende Freigaberouten bleiben gesperrt. Keine Behauptung einer vollständigen Freigabe- oder Angebotsumsetzung. Details im Betriebshandbuch 29 und Projektauftrag, Eintrag 22.09.2026.


### 22.09.2026 – Bestehende Angebots-PDF-Archive lesend angebunden

Mandantenbezug über geprüftes Angebot; getrennte Archiv-Lese-/Downloadrechte, unveränderliche PDF-Metadaten, strikte Angebotsverzeichnisbindung und verpflichtende Prüfsumme/Größe. Neue Bereiche: `TenantOfferArchive`, `TenantOfferArchiveController`, `tenancy/offer-archives`; bestehende Routen und Angebotsdetail-Einstieg angeschlossen. Indirekte Legacy-Archivzugriffe im Pilot gesperrt. MariaDB-, View-, Legacy-, Routen- und Designregression bestehen. Keine Migration/Produktivbereitstellung; fehlende temporäre Webkopie noch nicht wiederaufgebaut, keine Browserabnahme. Neue PDF-Erzeugung mit Mandantendesign, Archivschreiben, Freigabeoberfläche und Versand bleiben offen. Details: Betriebshandbuch 29, Eintrag „Angebots-PDF-Archiv mandantenbezogen lesend angeschlossen“.


### 22.09.2026 – Lokale Wiederherstellung und PDF-Designstand

Neue synthetische Testdatenbank nach unvollständigem temporärem Bestand; alte Konfiguration gesichert, keine Produktivdaten übernommen. Seed-Reihenfolge in `prepare-tenant-offer-pilot.php` korrigiert: Kunden-Mandantenbeziehung vor Angebotszuordnung. Archivansicht nun in lokaler Webkopie vorhanden und mit echtem Browser (Desktop/Mobilgerät, Kontext-Sperren) geprüft. `TenantOfferPdfDesign` liefert validiertes Grund-/Mandantendesign mit Revisionen/Fingerabdruck nach PDF-Objektrecht; kein globaler oder Wenzel-Fallback. MariaDB-Negativtests bestanden. Vollständiger Renderer, neue Archivstände, Freigabeoberfläche und Versand weiter offen; kein Produktivdeployment.


### 22.09.2026 – Kalkulationsstand und Kopierreferenzen

Interner `TenantOfferContentSnapshot` liest gespeicherte Angebotsinhalte einschließlich Matrixzeilen/-zellen ohne automatische Reparaturen. Writer/Kopie/Version und Freigabedienst erkennen jetzt Kalkulationsänderungen auch ohne Änderung der Angebotsgrunddaten. Tarif-Aliase `freight_matrix_id`/`matrix_id` werden beim Kopieren geprüft; beschädigtes JSON wird abgewiesen. MariaDB- und lokale Browserregression mit veralteter Kopierbestätigung bestehen. Webkopie aktualisiert, keine Migration/Produktivänderung. Der Inhaltsstand ersetzt noch nicht die vollständige Prüfung aller Renderer-Katalog-/Dateireferenzen; neue PDFs, Archivschreiben, Freigabeoberfläche und Versand weiter offen.


### 22.09.2026 – Kalkulationsbezüge und interne PDF-Vorbereitung

`TenantOfferCalculationAccess` prüft bekannte gespeicherte Querbezüge einschließlich Matrixzeile→Matrix, Zelle→Frachtbaustein und Zone/Preiszeile→Tarif. Vor Kopie/Versionierung angeschlossen. `TenantOfferPdfPreparation` liest Inhaltsstand und Mandantendesign schreibgeschützt mit Aktions-/Objekt-, Ressourcen- und Kontakt-/Empfängerprüfung. Kein öffentlicher Datenendpunkt und keine PDF-Erzeugung. MariaDB-Negativfälle und lokale Browser-/Fixtureprüfungen einschließlich unveränderter Daten und Kontaktentzug bestehen. Offen bleiben vollständige Bibliotheks-/Datei-/Spezialfeldauflösung, Renderer, Archivschreiben, Freigabeoberfläche und Versand. Keine Migration/Produktivänderung.


### 22.09.2026 – PDF-Empfänger-/Kontaktwerte gebunden

`TenantOfferPdfParties` löst explizite Kunden-/Niederlassungs-/Kontakt-/Absenderdaten innerhalb der autorisierten Read-only-Vorbereitung auf. Die Werte fließen in den PDF-Standfingerabdruck ein; keine globalen Kontaktstandards, fremden Ansprechpartner, unzugeordneten Personen, internen Kundennotizen oder Dateipfade in dieser Ausgabeprojektion. Lokale Browser-/Fixturetests für Wertänderung, Unveränderlichkeit des alten Standes, Kontakt-Ausschluss und Empfängeradressentyp bestehen. Renderer und neue PDFs/Archivschreiben/Freigabeoberfläche/Versand bleiben offen. Keine Produktivänderung.


### 22.09.2026 – PDF-Katalogwerte im Datenstand

`TenantOfferPdfCatalogs` erfasst bekannte referenzierte Vorlagen/Bausteine/Textvorlagen/Tarife/Zonenmodelle sowie zugehörige Tarifzonen/-preiszeilen/-preise mit ausdrücklicher Ressourcenprüfung. Werte sind an den PDF-Fingerabdruck gebunden. Fremde Preisreferenzen, beschädigtes JSON und entzogene Freigaben werden abgewiesen; unbenutzte Tarife ausgeschlossen und wiederholte Referenzen begrenzt. MariaDB- und lokale Angebotsregression geprüft, Webkopie aktualisiert. Vollständige Renderer-/Dateianbindung und neue PDFs/Archivschreiben/Freigabeoberfläche/Versand weiterhin offen. Keine Produktivänderung.


### 22.09.2026 – PDF-Briefpapier-/Logoinhalt gebunden

`TenantOfferPdfAssets` erfasst Firmenbriefpapier nach Ressourcen-/Firmenpfadprüfung sowie das validierte Inline-Mandantenlogo als Bytes/Größe/Prüfsumme für den PDF-Stand. Keine globalen Branding-Rückfälle oder Pfade im Ergebnis; unzulässige/fehlende/verknüpfte/übergroße Dateien werden abgewiesen. MariaDB-Dateifälle und lokaler Angebots-Browserablauf bestehen. Noch keine vollständige PDF-Import-/Renderprüfung; andere Logos/Kontaktbilder/Anhänge/Lagepläne, Renderer, neue Archive, Freigabeoberfläche und Versand bleiben offen. Keine Migration/Produktivänderung.


### 22.09.2026 – Kundenlogo und zugeordnete Kontaktbilder

`TenantOfferPdfImages` erfasst Dateien über den Angebotskunden beziehungsweise explizit zugeordnete aktive Mandantenkontakte. Gemeinsamer `TenantOfferAssetFile` prüft Dateigrenzen; Rasterformat/-dimensionen und selbstenthaltene bereinigte SVGs werden geprüft. Geprüfte Bytes und Prüfsummen werden Teil des PDF-Standes. Keine globale Kontaktsuche oder Ersatzpfade, Anzeige-/Signaturrollen weiter im Renderer umzusetzen. MariaDB- und lokale Browserregression bestanden; Webkopie aktualisiert. Anhänge/Lagepläne, vollständiger Renderer, neue Archivierung, Freigabeoberfläche und Versand weiter offen. Keine Migration/Produktivänderung.

## 22.09.2026 – Gemeldete Mandantenlücken in Lookups und Potenzialfeldern

`LeadLookupController::contactSearch()` und `customerContext()` verlangen im lokalen Mandantenmodus den gültigen Arbeitsmandanten. Kontaktsuchen (auch ohne Kunden-ID) und Adressen setzen eine nutzbare Kundenbeziehung voraus; gesperrte/archivierte Beziehungen sind ausgeschlossen. `TenantLeadLookupScope` begrenzt die Angebotsauswahl zusätzlich auf `OfferReadFilter` einschließlich Aktionsrecht, eigener/zugeordneter Angebote und Papierkorb-Ausschluss. Die bisherigen ergänzenden Wenzel-Adressen werden nur mit nutzbarer Beziehung des Arbeitsmandanten angeboten. Fehlender/falscher Arbeitsmandant: 403; nicht verfügbarer Kundenkontext: 404 ohne Daten.

`TenantCustomerSearch` verlangt die Beziehung jetzt standardmäßig, auch beim Laden einer Auswahl anhand ihrer ID. Damit sind alle vier operativen Aufrufer eingeschränkt. Gemeinsame Kundenidentitäten bleiben im Datenmodell erhalten; der explizite interne Modus `requireRelation=false` bleibt möglich, wird von diesen Aufrufern jedoch nicht verwendet. Der frühere Suchstandard einschließlich blockierter bzw. nicht zugeordneter Kunden ist hiermit abgelöst.

`OfferSalesPotentialAccess` sperrt Vertriebspotenzial im Mandantenmodus zentral für Formularanzeige und Verarbeitung manipulierter POSTs, entsprechend der vorhandenen Listen- und separaten Bearbeitungssperre. Bestehende Werte werden bei normalen Bearbeitungen ohne Potenzialfelder nicht gelöscht. Eine spätere Freigabe braucht eine eigene Mandanten-Aktionsberechtigung; globale Rollenrechte reichen derzeit nicht. Der bisherige Nicht-Mandantenmodus bleibt erhalten.

**Statistikmeldung nicht bestätigt:** Der Aufruf in `OfferTypeStatisticsController::tenantAccess()` ist eine Zugangsprüfung. `OfferTypeStatisticsService::options()` und `classifiedOffers()` wenden den Scope selbst an; Bericht, Detail, Jahrestrend und beide XLSX-Ausgaben verwenden diese Abfragen. Keine spekulative Änderung am Statistikcontroller.

Regression: `php tests/tenant_lookup_reporting_mariadb_test.php` prüft echte Controller/SQL und Inhalte beider XLSX-Dateien mit zwei Mandanten, gemeinsamem Kunden, eigenen/zugeordneten/fremden/versteckten Angeboten, Kontaktsuche, falschem/fehlendem Workspace, gesperrter Beziehung und Rechteentzug. Der Test ersetzt nur den Login-Einstieg durch eine authentifizierte Fixture; globale Berechtigungen und Mandantengrenzen bleiben real. `php tests/tenant_customer_relations_mariadb_test.php` prüft Suchtext und direkte ID; `php tests/offer_sales_potential_test.php` prüft Anzeige, gefälschten POST, Werterhalt und Legacy-Berechtigung. Nur synthetische lokale Datenbanken; keine Migration und keine Produktivbereitstellung. Alle neuen Mandantengates hängen wie der bestehende Pilot an `APP_ENV=local` und `TENANT_OFFER_READS=1`; dies ist keine produktive Aktivierung der Mandantenfähigkeit.

### 22.09.2026 – Login-/Lookup-Antworten und Leseschalter

Angebotsanzeige an `TENANT_OFFER_READS` gekoppelt, Notizlesen von Schreibrechten getrennt. Erwartete Login-Ablehnungen als `TenantLoginDenied`/403; Browser-Testtoken erst nach Mandantenprüfung verbraucht. Gemeinsame Kunden-Lookups bleiben bei fehlendem Workspace gesperrt, liefern in Adresskarte/Portal/Transportanfrage verständliche 403-Antworten. Kunden-Lead-/Angebotszähler und vierstellige Angebotsdatumsanzeige korrigiert. Details, Nachweise und Grenzen im Betriebshandbuch `_manual/CHANGELOG.md` unter dem gleichnamigen Datumseintrag. Keine produktive Aktivierung.

### 22.09.2026 – Gemeinsame technische Prüfstellen

| Bereich | Gemeinsame Umsetzung | Beibehaltene Grenze |
| --- | --- | --- |
| Kundenabschnitte | `TenantCustomerScopedList`, `CustomerDetailSections` | Fachfilter und Umsatzaggregation |
| Kundenbeziehung/Privatfelder | `TenantCustomerRelation`, `TenantCustomerQuerySource` | Fehlende Beziehung liefert keine privaten Legacy-Werte |
| Mitgliedschaft/Workspace | `TenantAccess`, `TenantCustomerRelation::context()` | Aktive Mitgliedschaft, Freigabe und Revision |
| Angebotsrouten/Altservices | `routes.php` mit `tenantReady`, `LegacyOfferAccess` | Standardmäßig gesperrt; Servicegrenze bleibt |
| Berichte | `TenantOfferReportScope` | Aktionsrecht plus Angebotsumfang |
| Formulardaten/Kopieren | Batch-Filter, `overlayMany`, deduplizierte Kopierreferenzen | Freigaben je Vorgang neu prüfen |

### 22.09.2026 – Lagepläne in der PDF-Vorbereitung

`TenantOfferPdfMaps` erfasst nur ausdrücklich zugeordnete Pläne desselben Mandanten und Angebotskunden mit gültigem Angebotsaktionsrecht und Dokumenten-Lesestufe. Die gespeicherten Zeilen und geprüften lokalen PNG-Bytes werden in den PDF-Fingerabdruck aufgenommen. Fremde/fehlende Zuordnungen und unzulässige Dateien führen zum Abbruch. Keine globale Kundenfreigabe und kein Dateipfad im Ergebnis. Regression und Betriebsgrenzen im Changelog „Zugeordnete Lagepläne im Angebots-PDF-Datenstand“. Renderer und neue PDF-Ausgabe bleiben offen; nur lokal implementiert.

### 22.09.2026 – PDF-Layout an den Datenstand angeschlossen

`TenantOfferPdfLayout` liest keine globalen Laufzeitdaten. CSS, Kopf- und Fußzeile sind Bestandteil des vorbereiteten PDF-Standes; getrennte Mandantendesigns und fehlende/ungültige Bezüge werden getestet. Gemeinsame Styles-View um bislang fehlende CSS-Ausgabe korrigiert. Geometrie bleibt explizite Rendererregel, bis dafür Mandanteneinstellungen bestehen. Visuelle Prüfung anhand synthetischer zweiseitiger PDF erfolgt; vollständige Inhaltsausgabe und operative PDF-Routen bleiben offen. Details im gleichnamigen Changelog-Eintrag.

### 22.09.2026 – PDF-Deckblatt ohne globale Kontaktabfragen

`TenantOfferPdfCover` verwendet erfasste Empfänger, explizite Kundenkontakte und für PDF sichtbare interne Rollen. Ländername und Logo stammen ebenfalls aus dem Stand; keine erneute globale Daten-/Dateisuche. Deckblatt-HTML ist in den Fingerabdruck eingebunden. Automatisierte und visuelle Tests siehe Changelog „PDF-Deckblatt aus erfassten Empfängern und Kontakten“. Einleitung/Signaturen, Kalkulationsausgabe und operative PDF-Erzeugung bleiben offen. Nur lokale Implementierung.

### 22.09.2026 – PDF-Adapter für gespeicherte Angebotsmatrizen

`TenantOfferPdfMatrices` rendert einzelne Matrizen aus dem geprüften Stand, mit gespeicherten Preisen/Grunddaten und ohne Datenbankzugriffe. Kein Nachladen fremder oder aktueller Tarifpreise. Nullpreise und fehlende Zellen bleiben unterscheidbar, inkonsistente Bezüge/Währungen werden abgewiesen. Ausgabe und Zugriffsverzicht automatisiert, synthetische PDF visuell geprüft. Einbindung in die Dokumentreihenfolge, Legacy-Zeilen und PLZ-Ergänzungen bleiben offen. Details im Changelog; keine operative Freigabe.

### 22.09.2026 – Bausteinbezogene Matrixauswahl

Matrixrenderer um `renderForBlocks()` erweitert: direkte Zuordnung, neuester gespeicherter Stand und ID-Gleichstandsregel; Legacy-Tarifzuordnung nur ohne direkte Matrix. Mehrdeutigkeit oder defekter neuer Stand wird abgewiesen. Explizite Reihenfolge des Aufrufers und originaler Datenstand bleiben erhalten, keine Live-Tarifabfragen. Auswahlregressionen bestehen. Vollständige Bausteinstruktur und PDF-Komposition bleiben offen; keine operative Freigabe. Details im gleichnamigen Changelog-Eintrag.

### 22.09.2026 – Gemeinsame Strukturberechnung ohne Laufzeitabfragen

`OfferStructureLayout` enthält den gemeinsamen Algorithmus mit expliziten Regeln; Legacy-Service und neuer `TenantOfferPdfStructure` verwenden ihn. Die neue Matrixpipeline kann die hieraus bestimmte Reihenfolge verwenden. Kindzuordnungen werden ohne globale Lagerlogistik-Expansion ausgewertet. Fehlende Regeln oder unvollständige Bezüge werden abgewiesen. Automatische mandantenbezogene Erfassung/Freigabe von `structure_rules` ist noch offen; kein globaler Fallback und keine operative PDF-Freigabe. Tests und Anschlussgrenzen im Changelog.

### 22.09.2026 – Regelerfassung für PDF-Struktur angeschlossen

Vorhandene Strukturregeln gehören über lokale Migration 026 Wenzel; andere Mandanten benötigen ausdrückliche Freigaben als `structure_rule`. `TenantOfferPdfRules` erfasst erlaubte Regeln in der lesenden Transaktion. Regeln und berechnete Struktur sind im PDF-Fingerabdruck gebunden. Die bisher offene automatische Erfassung ist geschlossen; benötigte, aber nicht freigegebene Bereiche führen zum Abbruch. MariaDB-/Browser-/Strukturtests bestanden. Freigabeoberfläche und vollständige Dokumentausgabe bleiben offen; keine Produktivbereitstellung.

### 22.09.2026 – Reine PDF-Textausgabe

`TenantOfferPdfText` rendert unterstützte Textbausteine aus der erfassten Struktur und ersetzt definierte Platzhalter ausschließlich aus dem Stand. Kein globales Markenbild, keine Live-Variablen/Signaturen. Unbekannte Inhalte werden abgewiesen; Werte können weder Markup noch Editor-Dokumente einschleusen. Tests und visuelle PDF-Kontrolle bestehen. Weitere Platzhalter, Spezialbausteine und vollständige Komposition bleiben offen; keine operative Freigabe. Details im Changelog.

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

### 23.09.2026 – manuelle Lead-Fachabläufe

Leadart, Status, Planung, Wiedervorlage, Ergebnis, Zuständigkeit und Verlauf gehören zum Mandanten des Leads. Unternehmen und Kundenkontakte bleiben gemeinsame Stammdaten; Auswahl und Speichern prüfen Kundenbezug bzw. Mandantenrechte. `lead_entries` wird über den geprüften Elternlead gelesen/geschrieben. Neue Klassen `TenantLeadWorkflow`/`TenantLeadPeople`, erweiterte Writer/Reader/Form/Detail. Dokumente, Integration und Gesamtendabnahme weiterhin offen; siehe [Abnahmematrix](lead-endabnahme-mandantenfaehigkeit.md).

### 23.09.2026 – Operative Angebotsdokumente

Freigabedokumentbindung (`tenant_offer_approval_documents`) und Versandversuche (`tenant_offer_deliveries`) sind mandantenbezogen mit Angebotsbindung. Archivdateien bleiben an den geprüften Elternvorgang gebunden; Prüfsumme/Größe/Pfad und Aktion werden beim Lesen geprüft. Neue Controller für PDF und Operationen; Versandsystem ausschließlich aus `tenant_mail_settings`. Keine globalen Sender oder automatisch übernommenen Altfreigaben. Nachweise/Restumfang: `angebot-operative-abnahme.md`.

28.09.2026 – Ungewisse Angebotsversände sind nun beleggestützt klärbar. Migration `053_local_tenant_offer_delivery_reconciliation.sql` ergänzt an `tenant_offer_deliveries` den Status `failed`, Klärung, Pflichtgrund, Bearbeiter, Zeitpunkt und Wiederholungsschutz. Der neue Scope `offers.delivery.reconcile` ist mandantenbezogen und wird nicht automatisch vergeben. „Versendet“ archiviert den freigegebenen PDF-Stand ohne neue Mail und setzt das Angebot atomar auf `sent`; „nicht versendet“ gibt einen frischen manuellen Versuch frei. MariaDB- und responsive Browserabnahme bestanden.


### Ausschreibungen – Nachweisstand 23.09.2026

Lokales Register und manuelle Anlage/Basisbearbeitung jetzt mandantenbezogen mit Browser-/MariaDB-Nachweis. Firmen/Ansprechpartner bleiben gemeinsam. Alte Dokument-, Portal-, öffentliche Link-, Versand- und Reminderwege sind im Pilot gesperrt; vollständige Fachabnahme bleibt offen. Migration lokal 038; keine Produktionsbereitstellung. Verbindliche Teilabnahme und Restumfang: [Ausschreibungen-Endabnahme](ausschreibungen-endabnahme-mandantenfaehigkeit.md).


Ausschreibungsdokumente, Ergänzung 23.09.2026: Liste/Einzelupload/Download lokal geprüft und freigegeben, eigenes `tenders.documents`-Recht, lokale Migration 039 und privater Dateispeicher mit Uploadbelegen. ZIP-Gruppen, Löschen, Versionierung und Antwortanhänge weiter offen. Details im Ausschreibungs-Abnahmenachweis.


Ausschreibungen, ZIP-Ergänzung 23.09.2026: Gruppen-Download nun lokal mandantenbezogen nachgewiesen; gemeinsame Dateiprüfung, bestehende Dokumentleserechte, Grenzen 100 Dateien/32 MiB, temporäre Archive. Keine Migration; PHP-ZIP erforderlich. Der zuvor offene ZIP-Punkt ist damit für den lokalen Pilot erledigt.


Ausschreibungen, Ergänzung 23.09.2026: nachvollziehbares Entfernen ungenutzter neuer Dokumente lokal umgesetzt (Migration 040). Dateien/Belege bleiben erhalten; entfernte Einträge sind aus Liste, Einzel- und ZIP-Download ausgeschlossen. Verknüpfte sowie Ergebnis-/Archivstände geschützt; Altbestände, Wiederherstellungsoberfläche und physische Bereinigung weiterhin offen.


Ausschreibungen, Versionierung 23.09.2026: lineare Dokumentfolge lokal umgesetzt (Migration 041), unveränderliche Vorversionen und feste Gruppe; nur jüngster ungenutzter Stand fortschreibbar. Rechte, Replay, Konflikte, Dateierhalt und Rollback nachgewiesen. Fachlich verwendete sowie geschützte Stände und Altbestände bleiben ausgeschlossen.


Ausschreibungen, Preisabfrage-Entwürfe 23.09.2026: interne Benutzerempfänger, exakte Dokumentstände und transaktionale Anlage lokal nachgewiesen (Migration 042). Kein Versand/Linkfreigabe; Bearbeitung/Storno, Antworten und Anhänge weiter offen. Rechte bleiben konfigurierbar, keine festen Rollenzuweisungen.


Preisabfrage-Entwürfe, Ergänzung 23.09.2026: Bearbeiten/Storno lokal geprüft (Migration 043), aktueller Empfänger-/Dokumentzugriff, signierte Version und atomare Änderungshistorie. Versand-/Antwortaktivität geschützt; Storno erhält Verknüpfungen. Wiedereröffnung, Versand/Antworten und Historienoberfläche bleiben offen.


Preisabfragen, interne Bearbeitung 23.09.2026: Bereitstellung ohne Zustellung und Textantwort des zugeordneten Empfängers lokal nachgewiesen. Aktuelle Mandanten-/Dokumentrechte, Gesprächsversion, Replay und Audit-Rollback geprüft. Keine neue Migration. Benachrichtigung, Anhänge, Ergebnisübernahme und Abschluss/Widerruf bleiben offen.


Preisabfragen, Ergebnisübernahme 23.09.2026: konkrete Empfängerantwort lokal als Ergebnis übernehmbar; signierter Gesprächsstand, aktuelle Schreibrechte, atomare Ergebnis-/Bearbeiter-/Zeitpunktzuordnung und Abschluss für weitere Antworten. Lesender Verlauf bleibt erhalten. Keine neue Migration; keine automatische Kalkulationsübernahme. Antwortanhänge, Versand und Wiedereröffnung weiterhin offen.


Preisabfragen, Antwortanhänge 23.09.2026: mandantenbezogene feste Antwort-/Dokumentverknüpfungen mit Prüfsumme lokal umgesetzt (`tenant_tender_reply_documents`, Migration `044_local_tenant_tender_reply_documents.sql`). Maximal zehn bestehende Uploadstände pro neuer Textantwort; aktuelle Dokumentrechte, gleiche Ausschreibung, Integrität und Ergebnisübernahme nachgewiesen. Direkter Upload im Antwortformular und externe Zustellung bleiben offen.


Preisabfragen, direkter Antwort-Upload 23.09.2026: neue Dateien können gemeinsam mit der Textantwort gespeichert werden, zusätzlich zu bestehenden Dokumentständen. Zuordnung bleibt mandanten-/ausschreibungsbezogen; Dokument-Schreibrecht für neue Dateien, feste Verwendung und Prüfsummen. Maximal zehn Anhänge, 20 MiB je neuer Datei/32 MiB neue Dateien insgesamt sowie niedrigere Servergrenzen. Lokal in MariaDB und Browser geprüft; keine neue Migration, keine Produktivfreigabe.


Preisabfragen, persönlicher Posteingang 23.09.2026: ausschließlich zugeordnete interne offene/abgeschlossene Anfragen im aktiven Mandanten, einschließlich Suche und Zählung unter aktuellem Leserecht. Mandant und Elternbezug im Schreibbeleg müssen übereinstimmen. Keine Token-/Dokumentprojektion, keine automatische Benachrichtigung. Lokal implementiert und geprüft, keine neue Migration.


Preisabfragen, Ereignishistorie 23.09.2026: mandantenbezogene Anlage-/Änderungsbelege in lesender Ansicht verfügbar, mit Aktion, Zeitpunkt und aktuellem Benutzernamen. Anfrage, Ausschreibung und Beleg strikt zugeordnet; Suche nach fremden IDs verschafft keinen Zugriff. Keine Rohpayloads oder Dokumentinformationen. Lokal geprüft, keine neue Migration. Historischer Feldvergleich weiterhin offen.


Preisabfragen, Schreibtisch-Hinweise 23.09.2026: persönliche unbeantwortete interne Anfragen werden im aktiven Mandanten als aktuelle Arbeitshinweise angezeigt. Empfänger-/Eltern-/Schreibbeleg- und Lesefilter gemeinsam mit dem Posteingang; keine neue Datenhaltung, keine E-Mail oder Ungelesen-Semantik. Lokal in Datenbank, Controller und Browser geprüft.


Preisabfragen, Ergebnishinweise 23.09.2026: ursprüngliche Ersteller erhalten im lokalen Schreibtisch Hinweise auf Antworten des zugeordneten Empfängers bis zur Ergebnisübernahme. Neue Posteingangsauswahl „Meine Anfragen mit Antwort“ nutzt dieselben Mandanten-/Eltern-/Lesefilter; mehrere Antworten erzeugen keine Duplikate. Kein Rechtezuwachs oder neuer Versandkanal.


Preisabfragen, Rückzug 24.09.2026: lokale offene interne Anfragen unter bestehenden Schreibrechten mit Pflichtbegründung nach `withdrawn` abschließbar. Status/Beleg atomar, Antworten/Dateien erhalten; weitere Antworten und Ergebnisübernahme gesperrt. Lesender Empfängerfilter „Zurückgezogen“ ergänzt. Keine neue Migration, keine Wiedereröffnung oder externe Zustellung.


Preisabfragen, Mehrbenutzer-Nachweis 24.09.2026: interner Ablauf zusätzlich mit normalen Ersteller-/Empfängerkonten in getrennten echten Browsersitzungen nachgewiesen. Gesperrter Benutzer, Mandantengrenze, CSRF-/Benutzerbindung, sofortiger Rechteentzug, Antwortanhang und Ergebnisabschluss geprüft. Lokaler synthetischer Nachweis, keine neue Produktivfreigabe.


Ausschreibungen, Freigabevorprüfung 24.09.2026: lesender mandantenbezogener Vorabcheck für finale Dateiintegrität und belegte Preisabfrageabschlüsse umgesetzt. Bestehende Dokument-/Ausschreibungsleserechte, kein Statuswechsel und keine Freigabeerteilung. Mehrprüfer-Entscheidungsregel weiterhin fachlich offen; kein Produktivrollout.


### 24.09.2026 – Freigaberegel am Angebot / an der Ausschreibung

Regel **1 von X** / **X von X** wird je Vorgang und Runde gewählt, nicht zentral je Mandant. Angebotsfunktion bestätigt und Beschriftung vereinheitlicht. Neue mandantenbezogene Ausschreibungsrunden und Benutzerentscheidungen (`tenant_tender_approvals`, `tenant_tender_approval_decisions`, lokale Migration `046_local_tenant_tender_approvals.sql`) mit Dokumentmanifest, Integritäts-/Rechteprüfung, Formularbindung, atomarer Speicherung und geschütztem Bearbeitungsstand. Scope `tenders.approval` Stufe 3 ausdrücklich administrierbar, keine pauschalen Rollenzuweisungen. Controller/View unter `app/`, deklarative GET-/POST-Route `/system/tenders/approval-workflow`; keine neue Fachlogik im Monolithen.

Nach Ablehnung neue Bearbeitung/Runde möglich, nach Zustimmung weiterhin gesperrter interner Stand ohne Abgabe. MariaDB-, Angebotsworkflow-, Routen- und lokale Browserregressionen erfolgreich. Produktivmigration, Benachrichtigung und externe Abgabe bleiben gesondert offen. Details: `_docs/ausschreibungen-endabnahme-mandantenfaehigkeit.md` und `_manual/29-lokaler-testserver.md`.


24.09.2026 – Freigaberunden sind unter Ausschreibung → Freigabe lesend nachvollziehbar: Regel, Ergebnis, Prüfer, Begründungen und Zeitpunkte, zehn Runden je Seite. Eigener `TenantTenderApprovalHistory` mit aktuellen Mandanten-/Dokumentleserechten; keine internen Anfragekennungen oder Dokumentmanifeste in der Ausgabe. Frühere Runden nach erneuter Vorlage bleiben sichtbar. MariaDB- und Mehrbenutzer-Browsernachweise; keine Migration, Rechteausweitung oder Produktivbereitstellung.


24.09.2026 – „Meine Freigaben“: persönliche offene Ausschreibungsentscheidungen unter `/system/tenders/approvals`, mit mandantenbezogener Suche/Zählung und 25 Treffern je Seite. `TenantTenderApprovalInbox` prüft aktuelle Ausschreibungs-, Dokument- und Freigaberechte direkt in den Abfragen. Nur neueste offene Runde und eigene offene Entscheidung; keine technischen Schlüssel oder Dokumentmetadaten. Lokale MariaDB-/Mehrbenutzer-Browsernachweise, keine Migration, automatische Rollenvergabe oder externe Zustellung.


24.09.2026 – Offene persönliche Ausschreibungsfreigaben im Schreibtisch: bis zu 20 Hinweise aus derselben mandanten- und rechtegeprüften Abfrage wie „Meine Freigaben“. Eigene Anzeigegruppe, tatsächliche Einreichfrist und direkter Prüfzugang; abgeschlossene Entscheidungen/Rechteentzug werden beim nächsten Abruf berücksichtigt. Datenbank-, API-Mehrbenutzer- und responsive Frontendregression ergänzt. Keine Migration, automatische Rollenvergabe oder Zustellung.


25.09.2026 – Freigegebenes Ausschreibungspaket: aktuelle genehmigte Runde explizit im Downloadlink, erneute Rechte-/Mandanten-/Manifest-/Integritätsprüfung, gemeinsame Transaktion mit bestehender ZIP-Erstellung. Ausgabe ausschließlich finale Dokumente; keine internen Entscheidungsdaten, Statusänderung oder Zustellung. Bestehende Dokumentleserechte und ZIP-Grenzen bleiben maßgeblich. Datenbank- und Mehrbenutzer-HTTP-Nachweise ergänzt; keine Migration oder Produktivbereitstellung.

28.09.2026 – Ausschreibungsabgabe: externe Einreichung kann nach genehmigter Runde mit Kanal, Ziel, Fremdsystemreferenz, Zeitpunkt, Bearbeiter und Notiz mandantenbezogen dokumentiert werden. Neuer Scope `tenders.submission` Stufe 3 ohne automatische Vergabe und lokale Migration `047_local_tenant_tender_submissions.sql`. Speicherung bindet an den erneut geprüften Freigabe-/Dokumentstand und dessen Paketprüfsumme, ist wiederholungssicher und setzt atomar `submitted`. Kein automatischer Versand oder Portalzugriff; lokale Datenbank-/Mehrbenutzerabnahme.

28.09.2026 – Ausschreibungsergebnis: dokumentiert abgegebene Ausschreibungen können mit neuem Scope `tenders.result` Stufe 3 kontrolliert als `won` oder `lost` abgeschlossen werden. Lokale Migration `048_local_tenant_tender_results.sql`; keine automatische Rollenvergabe. Nachweis, Zeitpunkt, Bearbeiter, optionale Notiz und Pflichtbegründung bei „Verloren“ werden unveränderlich an Abgabe und freigegebenen Dokumentstand gebunden. Ergebnisbeleg und Statuswechsel sind atomar und wiederholungssicher; manuelle Umgehung der Workflowstatus im Mandantenformular gesperrt. Abgabe, Freigabeverlauf und Paket bleiben lesbar. Lokale Datenbank-/Mehrbenutzer- und responsive Browserabnahme; keine Produktivbereitstellung.

28.09.2026 – Ausschreibungskorrekturen: Ergebnis und anschließend Abgabe können über getrennte Scopes `tenders.result.correction` und `tenders.submission.correction` mit Pflichtbegründung zurückgenommen werden. Migration `049_local_tenant_tender_corrections.sql` erhält alte Nachweise append-only und erlaubt nach belegter Rücknahme neue Ergebnis-/Abgabedatensätze. Statusfolge `won|lost → submitted → approval`, anschließend erneute Abgabe und neues Ergebnis. Aktive Belege und Korrekturverlauf bleiben unter aktuellen Lese- und Dokumentrechten sichtbar; keine automatische Rechtevergabe. MariaDB- und Mehrbenutzer-Browserendabnahme einschließlich Rollback, Replay, Reihenfolge, Ersatzbelegen und Mobilansicht bestanden.

28.09.2026 – Ausschreibungs-Abschlussarchiv: `tenant_tender_archives` und `storage/tender_archives/JJJJ/MM/<Ausschreibung>/` sind mandanten- und ergebnisbezogen. Pro Ergebnis wird höchstens ein unveränderliches ZIP aus verifiziertem Freigabepaket, Freigabeentscheidungen, Abgabe, Ergebnis und bisherigem Korrekturverlauf gespeichert. Erstellung über `tenders.archive` Stufe 3 ohne automatische Vergabe; Lesen unter aktuellen Ausschreibungs-/Dokumentleserechten. Rückgenommene Ergebnisse behalten ihre Archivversion, neue Ergebnisse erhalten eine neue. Datenbank- und Dateisicherung müssen gemeinsam wiederhergestellt werden. Lokale MariaDB-/Mehrbenutzer-/Mobilabnahme bestanden; keine Produktivbereitstellung.

28.09.2026 – Ausschreibungs-E-Mail-Einreichung: `tenant_tender_deliveries` ist mandanten- und ausschreibungsbezogen. Versendet wird nur das aktuelle genehmigte ZIP über `tenant_mail_settings` des aktiven Mandanten an einen aktiven Ansprechpartner des zugeordneten gemeinsamen Unternehmens. Scope `tenders.delivery` für Versand und `tenders.delivery.reconcile` für die begründungspflichtige Klärung ungewisser Versuche, jeweils Stufe 3 ohne automatische Vergabe. Bestätigter Transport erzeugt den Abgabenachweis; ungewisse Versuche sperren jede automatische oder neue Zustellung. Lokale In-Memory-Transport-, MariaDB- und Browserabnahme; keine echte Nachricht oder Produktivbereitstellung.

28.09.2026 – Ausschreibungs-Kundenlinks: `tenant_tender_public_links` bindet Mandant, Ausschreibung, genehmigte Runde, Empfänger-Snapshot, Ablauf, Widerruf und SHA-256 an eine unveränderliche Paketkopie unter `storage/tender_public_packages`. Das 256-Bit-Bearer-Token wird nur einmal ausgegeben und nur als Hash gespeichert. `tenant_tender_public_link_accesses` enthält Ereignis, Zeitpunkt und pseudonymisiertes Clientmerkmal ohne rohe IP-/Browserdaten. Anlage/Widerruf erfordern `tenders.public_link` Stufe 3 sowie aktuelle Schreib- und Dokumentrechte; extern gelten Token, Mandantendomain, Ablauf und Widerruf. Keine automatische Rechtevergabe. Lokale MariaDB-/Mehrbenutzer-/Mobilabnahme bestanden; Legacy-Ergebnislinks bleiben gesperrt.
### Ergänzung 28.09.2026: Angebots-Kundenlinks

| Bestand / Weg | Einstufung | Ist-Zuordnung | Ziel-/Betriebsregel |
| --- | --- | --- | --- |
| `tenant_offer_customer_links` | mandantenbezogen + ausdrücklich freigegeben | Neuer Bestand; keine automatische Altübernahme | Link gehört zu genau einem Mandanten, Angebot, freigegebenen PDF und vorgesehenen Ansprechpartner. Token nur als Hash; Ablauf/Widerruf obligatorisch. |
| `tenant_offer_customer_link_accesses` | mandantenbezogener Nachweis | Neuer Bestand | Nur über Elternlink erreichbar; Ereignis und pseudonymisiertes Clientmerkmal, keine Klartext-Credentials. |
| `tenant_offer_customer_link_deliveries` | mandantenbezogener Versandnachweis | Neuer Bestand | Vor externem I/O gespeicherter Einmalversuch pro Link; Empfänger/Betreff, Status und begründete Klärung, aber weder Token noch Nachrichtentext. |
| `tenant_offer_internal_deliveries` | mandantenbezogener interner Versandnachweis | Neuer Bestand | Vor externem I/O gespeicherter Versuch je Mandant, Angebot, Akteur und Empfängerbenutzer; Inhalts-/PDF-Hash, Status und begründete Klärung, aber weder Nachrichtentext noch PDF-Bytes. |
| `tenant_offer_approval_notifications` | mandantenbezogener Benachrichtigungsauftrag | Neuer Bestand | Mit Freigabe und Audit atomar angelegt; Ereignis, Benutzerempfänger, Betreff, Nachrichtentext-Hash und Transportstatus. Kein Nachrichtentext; erneute Rechte-/Präferenzprüfung vor Versand. |
| `tenant_offer_sent_notifications` | mandantenbezogener Benachrichtigungsauftrag | Neuer Bestand | Mit bestätigtem Kundenversand, Versandarchiv, Lead-Ereignis und Audit atomar angelegt; Benutzerempfänger, Betreff, Nachrichtentext-Hash und Transportstatus. Aktuelle Außendienstzuordnung, Mitgliedschaft, Leserecht und persönliche Präferenz werden vor Transport erneut geprüft. |
| `leads.source='tenant_offer_delivery'` | mandantenbezogenes Versandereignis | Vorhandener Lead-Bestand, neue idempotente Quelle | Bindet den bestätigten Kundenversand genau einmal an Mandant, Angebot, Kunde, Ansprechpartner, ursprünglichen Absender und Versandnachweis. Keine globale Kalender- oder Aktivitätssynchronisierung. |
| `storage/offer_public_documents` | mandantenbezogene Datei + ausdrückliche Freigabe | Neuer Bestand | Kopie exakt des genehmigten Archivstands; gemeinsam mit Datenbank sichern und über Link-ID/Session/Domain/Hash prüfen. |
| `/system/offers/send-link-mail` | interner mandantenbezogener Zugriff | Neuer benannter Controller | `offers.mail`, `action.offers.link.send`, Mitgliedschaft, Workspace und Objektumfang. |
| `POST /system/offers/send-link-mail/deliver` und `/reconcile` | mandantenbezogener Versand/Klärung | Neuer benannter Controller | Versand zusätzlich nur bei einmal vorliegendem Token; Klärung zusätzlich `offers.delivery.reconcile` Stufe 3. Keine automatische Wiederholung. |
| `GET/POST /system/offers/send-internal-mail` und `POST …/reconcile` | mandantenbezogener interner Versand/Klärung | Neuer benannter Controller | `offers.mail`, `action.offers.internal.send`, Mitgliedschaft, Workspace und Objektumfang. Empfänger ausschließlich aktives Mitglied mit PDF-Leserecht; Klärung zusätzlich `offers.delivery.reconcile` Stufe 3. |
| `tools/process-tenant-offer-approval-notifications.php` | mandantenbezogener Hintergrundversand | Neuer CLI-Worker | Verarbeitet nur `pending`; Empfänger, Präferenz, Mandanten-/Objektrecht und Mailkonfiguration werden erneut geprüft. Kein automatischer Wiederholungsversuch für `sending`/`uncertain`. |
| `tools/process-tenant-offer-sent-notifications.php` | mandantenbezogener Hintergrundversand | Neuer CLI-Worker | Verarbeitet nur `pending`; aktuelle Außendienstzuordnung, Mitgliedschaft, `action.offers.view`, `offer_sent` und Mandanten-Mailkonfiguration werden erneut geprüft. Kein automatischer Wiederholungsversuch für `sending`/`uncertain`. |
| `/angebot`, `/angebot/access`, `/angebot/download` | ausdrückliche externe Freigabe | Neuer sicherer Linkmodus neben getrenntem Altpilot | Token im Fragment, kurzer Sitzungstausch, neutrale Fehler, `no-store`, `no-referrer`, `noindex`; keine Kundenaktionen oder Kontaktfotos. |

### Ergänzung 28.09.2026: historische Angebots-Frachtstände

| Bestand / Weg | Einstufung | Ist-Zuordnung | Ziel-/Betriebsregel |
| --- | --- | --- | --- |
| `offer_freight_matrices` | mandantenbezogener Angebotsbestand | `offer_id`; historische `tenant_id` kann leer sein | Mandant stammt ausschließlich aus `offers.tenant_id`. Neue Synchronisierungen speichern ihn direkt; der kontrollierte Reparaturlauf ergänzt nur leere Werte und meldet Widersprüche. |
| `offer_freight_matrix_rows` / `offer_freight_matrix_cells` | mandantenbezogene Kinddaten | Über gespeicherte Angebotsmatrix | Fehlende eindeutige Zeile/Zelle darf nur aus gespeicherten Angebotszeilen und vorhandener gespeicherter Zonenidentität entstehen. Keine aktuelle Tarifquelle und keine Preisneuberechnung. |
| `offer_freight_tariff_lines` | mandantenbezogene gespeicherte Kalkulationsherkunft | `offer_id`, möglichst `block_instance_id` | Aktive Matrixzeilen benötigen eine eindeutige Verbindung zur ausgewählten Matrix. Deaktivierte Bausteine gehören nicht zum aktiven PDF. Fehlende/unklare Baustein-, Zeilen-, Zonen- oder Preisbezüge bleiben Prüffälle. |
| `tools/recover-offer-freight-snapshots.php` | administrativer Datenpflegeweg | Standard schreibgeschützt; Schreibmodus ausdrücklich bestätigt | Liefert nur technische IDs/Zählwerte/Fehlercodes. Transaktional und idempotent; `--apply` ohne exakte Bestätigung gesperrt. Vor Produktion Sicherung und Nachprüfung. |
| `/system/system/offer-freight-snapshot-check` | administrativer Produktiv-Prüfweg | Sysadmin, ausschließlich deklaratives GET | Verwendet die Anwendungsverbindung und immer den schreibgeschützten Modus. Keine POST-, Übernahme- oder Reparaturaktion; Ausgabe nur technischer Zählwerte, IDs und Codes. |

### Abschluss Angebot 16 am 29.09.2026

Angebot 16 (AN26-00015) produktiv abgeschlossen: Elf fehlende Matrixzeilen angelegt, 55 vorhandene historische Zellen zugeordnet, keine neuen Preiszellen erzeugt. Der unmittelbare Sicherungsvergleich bestätigt unveränderte Angebots-, Baustein-, Positions- und Matrixkopfdaten sowie unveränderte Preise, Währungen, Zonen und Positionsbezüge aller 55 Zellen. Die unabhängige Nachprüfung meldet 55 vollständige Positionen und 0 offene oder reparierbare Befunde. Das neu erzeugte achtseitige PDF zeigt auf Seite 2 wieder alle elf Preiszeilen einschließlich WP mit fünf Zonen. Der bereits zuvor vorhandene rohe JSON-Text oberhalb der Matrix ist ein separater Darstellungsbefund und wurde durch diese Datenreparatur nicht verändert.

Der anschließende produktive Nur-Lese-Gesamtlauf umfasst 591 Angebote, 35 aktive Matrixbausteine und 3.767 Positionen: 1.735 vollständig, 1.922 inaktiv-historisch, 110 manuell zu prüfen, 0 exakt reparierbar und 0 fehlende Matrix-Mandantenzuordnungen. Sechs Angebote bleiben offen: 3 und 6 mit jeweils 55 Positionsbefunden sowie 166/209/210/430 mit zusammen fünf objektbezogenen fehlenden Matrixständen. Für 3 und 6 stehen die fachlichen Entscheidungen weiterhin aus. Kein globaler Schreiblauf.

## 29.09.2026 – Fehlende Frachtmatrixstände: Diagnose und korrekte Warnanzeige

Die produktiven Angebote 166 (AN26-00165), 209 (AN26-00208), 210 (AN26-00209) und 430 (WEL26-00424) wurden anhand ihrer gespeicherten Bausteine, Positionen, Matrixköpfe, Dokumenteinträge, Versionsbezüge und aktuellen PDFs geprüft. Alle vier enthalten keine Fracht-Tarifpositionen und keine Matrixköpfe. Die fünf betroffenen aktiven `freight.table`-Bausteine sind 2352, 2969/2978, 2986 und 5084. Die aktuellen PDFs zeigen jeweils „Keine Frachtkosten-Matrix vorhanden“. Das ist bei diesen Bausteinen keine Verwechslung mit manuellen LTL/FTL-Preisen. Es wurde keine Datenreparatur ausgeführt und kein leerer Baustein deaktiviert.

209, 210 und 430 sind Entwürfe ohne gespeicherte Dokumente und ohne weitere Versionen derselben Angebotsfamilie. Bei 166 (Status heruntergeladen) ist noch die Basisbezeichnung „EUP * Österreich“ gespeichert; außerdem bestehen drei unveränderliche Versand-PDFs vom 22.07.2026 (Dokumente 264–266). Deren Inhalt ist noch nicht verifiziert: Chrome blockiert den regulären Download des Dokuments 266 mit `ERR_BLOCKED_BY_CLIENT`. Keine Sperre umgangen. Vor einer Rekonstruktion von 166 muss ein historisches Original auf tatsächlich enthaltene Preiswerte geprüft werden. Für die drei Entwürfe ist fachlich zu entscheiden, ob die leeren Matrixbausteine ausgefüllt oder regulär deaktiviert werden sollen; der Entwurfsstatus allein beweist nicht, dass sie unnötig sind.

Die Sysadmin-Prüfseite zeigte bei reinen Objektbefunden trotz fehlender Matrixstände fälschlich „Prüfung ohne offenen Befund abgeschlossen“, weil sie nur den Positionszähler auswertete. Die Zusammenfassung berücksichtigt jetzt alle Befunde und zeigt Objektbefunde zusätzlich als Warnung an. Einzelne Positionsbefunde, gemischte Befunde, exakt reparierbare Fälle und wirklich leere Berichte sind durch Render-Regressionen abgesichert. PHP-Syntax und Seitentest bestanden. Nur die View `app/Views/system/offer-freight-snapshot-recovery.php` wurde gesichert produktiv ausgetauscht; Angebot 166 zeigt dort nun nachweislich „Prüfbedarf gefunden“ und einen Objektbefund. Die bestehenden Befundzahlen bleiben unverändert: sechs Angebote, 110 Positionsbefunde und fünf Objektbefunde.

## 29.09.2026 – Angebot 166: bereitgestelltes Versandoriginal bestätigt historische Lücke

Das vom Nutzer bereitgestellte PDF `AN26-00165_sent_2026-07-22_15-12-13_c1fa3a247472_11ad97.pdf` wurde textlich und im gerenderten Frachtabschnitt geprüft. Es gehört zu AN26-00165 / Druckhaus Thalerhof, umfasst zehn Seiten und 568.268 Bytes. Berechnete SHA-256: `c1fa3a24747297ca712a333193cf3c9dbcd5c95142ae1409d588d209ff2b973e`. Nummer, Versandzeit, Dateiname und Größe entsprechen dem zuvor gelisteten Archivdokument 266; der Hash-Präfix entspricht der Archivanzeige.

Auf Seite 2 steht unter „1.2 Frachtkosten“ bereits „Keine Frachtkosten-Matrix vorhanden.“ Damit ist die fehlende Frachtmatrix auch im Versandoriginal vom 22.07.2026 belegt und nicht erst im aktuell erzeugten PDF sichtbar. Die weiteren Tabellen betreffen Zusatzleistungen und Zuschläge; daraus dürfen keine fehlenden Grundfrachtpreise abgeleitet werden. Dieses Original ist keine Quelle für eine automatische Preisrekonstruktion. Über Zeitpunkt oder Ursache eines möglichen früheren Datenverlusts sagt der Befund nichts aus.

Der fehlende Matrixstand bleibt als offener fachlicher Befund bestehen. Für eine Wiederherstellung ist eine andere belegte historische Preisquelle erforderlich; andernfalls bedarf es einer fachlichen Entscheidung über eine neue Kalkulation oder den vorgesehenen Bausteinumfang. Keine Angebots-, Preis- oder Archivdaten verändert. Das zuvor gelieferte AN26-00166 gehört zu einem anderen Angebot und wurde ausdrücklich nicht als Preisquelle verwendet.


Fortschreibung 29.09.2026 – Frachtquelle 166: Angebot 3 und der dortige Palettentausch-Abschlag von 3,00 EUR sind fachlich bestätigt; beide Angebote gehören Mandant 1. Der Abschlag ist bereits in den Positionsnettopreisen enthalten. Zusätzlich aufgedeckte widersprüchliche WP-/9-/10-Paletten-Zuordnung bei 15 Positionen verhindert weiterhin eine sichere Wiederherstellung. Die Zuordnung wurde konkret angefragt, beide Angebote wurden gesichert. Keine Angebotsdatenänderung und keine Reduktion offener Befunde. Nachweise: `_docs/angebot-fracht-einzelpruefung-3-6-16.md`.


Fortschreibung 29.09.2026 – Preise für Angebote 3/166 konkretisiert: Die letzte Nutzervorlage gibt alle 55 Ausgangspreise vor, davon sind je Feld 3,00 EUR abzuziehen. Der gezielte produktive Nur-Lese-Prüflauf bestätigt ein vollständiges 11×5-Raster und genau 15 erforderliche Korrekturen bei 9/10 Paletten und WP. Preisübersicht und genauer Änderungsumfang stehen in `_docs/angebot-fracht-einzelpruefung-3-6-16.md`. Der Schreiblauf wurde durch die automatische Freigabeprüfung wegen der zusätzlich erforderlichen Beschriftungskorrekturen und Matrixkopie abgelehnt; ausdrückliche Bestätigung ausstehend. Keine produktive Änderung, keine abgeschlossene Abnahme und keine Änderung der Befundzahlen.


Abschluss 29.09.2026 – Angebote 3/166: Nach ausdrücklicher Nutzerfreigabe „ja, korrigieren“ wurden die 15 Preis-/Positionsbeschriftungskorrekturen in Angebot 3 und die identische Matrixübernahme nach Angebot 166 produktiv angewendet. Frische Sicherung mit SHA-256 geprüft, erlaubte Änderungen vor Commit abgeglichen, historische Altzellen und Versandarchive erhalten. Beide unabhängigen Frachtstandprüfungen melden je 55 vollständige Positionen und 0 offene Befunde; beide achtseitigen PDFs zeigen auf Seite 2 das vollständige bestätigte 11×5-Preisraster. Frühere Freigabesperre aufgehoben. Kein neuer globaler Gesamtlauf. Separat offen: PDF-Kopfparameter 0–900 kg / 180 cm / nicht stapelbar weichen vom gespeicherten Matrixkopf 0–600 kg / 150 cm / stapelbar ab; nicht Gegenstand der vorgenommenen Preisänderung. Sicherungsnachweis, Abnahmeumfang und offener Befund: `_docs/angebot-fracht-einzelpruefung-3-6-16.md`.


Ergänzender Abschluss 29.09.2026: Der Nutzer bestätigt 0–900 kg, 180 cm, nicht stapelbar als korrekte Matrixparameter. Beide gespeicherten Matrixköpfe (Angebote 3/166) wurden nach eigener Sicherung transaktional auf diese bestätigten PDF-Angaben angeglichen. Ausschließlich drei Kopffelder geändert und vollständig zurückgelesen; Preise unverändert. Der zuvor dokumentierte Kopfparameter-Befund ist geschlossen. Details und Sicherung in `_docs/angebot-fracht-einzelpruefung-3-6-16.md`.


Aktualisierter produktiver Gesamtlauf, 29.09.2026: 592 Angebote, 35 aktive Frachtblöcke, 3.822 Positionen; 1.845 vollständig, 1.922 inaktiv-historisch, 55 manuell zu prüfen, 0 exakt reparierbar, 0 fehlende Mandantenzuordnungen. Vier Angebote bleiben offen: 6 mit 55 widersprüchlichen Tarifzuordnungen sowie 209/210/430 mit zusammen vier fehlenden Matrixständen. 3/166 sind auch im Gesamtlauf ohne Befunde. Fachliche Auswahl des geltenden Stands für Angebot 6 angefragt. Keine weitere Angebotsdatenänderung. Einzelheiten und nächste Entscheidungen in `_docs/angebot-fracht-einzelpruefung-3-6-16.md`.


Fortschreibung 29.09.2026 – Angebot 6 datenbankseitig abgeschlossen: Die aktuelle Matrix 38 / Tarif 7 mit 20 Positionen bleibt in Baustein 184 aktiv und preislich unverändert. 55 ältere Positionen und der leere Matrixkopf 37 liegen jetzt im neuen inaktiven historischen Baustein 8410. Vorherige hashgeprüfte Sicherung und vollständiger Vergleich aller erlaubten Bestandsänderungen; keine Löschung oder Änderung von Versandarchiven. Einzellauf: 20 vollständig, 55 inaktiv, keine Befunde. Neuer produktiver Service-Gesamtlauf: 592 Angebote, 35 aktive Frachtblöcke, 3.822 Positionen, davon 1.845 vollständig und 1.977 inaktiv; 0 manuell zu prüfende Positionen, 0 reparierbare Positionen, 0 fehlende Mandantenzuordnungen. Nur vier fehlende Matrixstände in den Entwürfen 209/210/430 verbleiben. Keine Kopierherkunft aus den geprüften Audit-Ereignissen belegt. Preisquelle beziehungsweise Bedarf dieser Bausteine fachlich offen. PDF-Sichtprüfung von Angebot 6 nach Änderung und Aktualisierung der Web-Prüfseite noch offen: Webanmeldung abgelaufen, Browser nach Anmeldeklick nicht erreichbar. Details und Sicherungsnachweis: `_docs/angebot-fracht-einzelpruefung-3-6-16.md`.


Fortschreibung 29.09.2026 – Web-/PDF-Prüfung nach Anmeldung: Die neu geladene Frachtprüfseite bestätigt bei nun 596 Angeboten dieselben 1.845 vollständigen und 1.977 inaktiven Positionen, 0 manuelle Positionsbefunde und vier fehlende Matrizen in 209/210/430. Angebot 6 zeigt in der achtseitigen PDF das vollständige 4×5-Preisraster. Neu erkannt: leerer Editor.js-Inhalt wird als JSON in der Matrixbeschreibung gedruckt. Lokale Korrektur des Renderers/Templates einschließlich Regressionstests abgeschlossen; produktive Bereitstellung und erneute PDF-Endkontrolle warten auf Plesk-Anmeldung. Keine Angebotsdaten geändert. Details: `_docs/angebot-fracht-einzelpruefung-3-6-16.md`.


Abschluss 29.09.2026 – PDF-Frachtbeschreibung produktiv: Die beiden getesteten Darstellungsdateien sind nach Prüfung des Ausgangsstands und privater Sicherung bereitgestellt. Die neu erzeugte achtseitige PDF von Angebot 6 zeigt auf Seite 2 alle 20 unveränderten Preise ohne Editor-JSON. Damit ist die Frachtmatrix-Sichtprüfung abgeschlossen; keine weitere Angebotsdatenänderung und kein Eingriff in Versandarchive. Sicherung relativ zu `~/httpdocs`: `../private/pdf-matrix-description-20260929-163625/`. Nachweis und Zielhashes: `_docs/angebot-fracht-einzelpruefung-3-6-16.md`. Die vier offenen Matrixstände in 209/210/430 bleiben fachlich zu klären.


## 29.09.2026 – Schema-Paket für Freigabe- und Versandnachweise vorbereitet

Das separat abgelegte Paket `_database/staged/tenant-offer-workflow/offer_workflow_01_delivery_evidence.sql` bündelt die lokalen Schritte 036 und 053–058 und schafft acht Nachweistabellen, Versandklärungsfelder/-indizes sowie den Katalogscope `offers.delivery.reconcile` ohne Rechtevergabe. Quellprüfsummen und Ablauf-/Wiederanlaufverfahren liegen daneben. Die lokalen Integrationstests `tenant_offer_release_package_mariadb_test.php` und `tenant_offer_workflow_mariadb_test.php` bestanden: echte Migration, protokollierter Wiederanlauf ohne erneute Ausführung, Bestandserhalt, keine automatische Altfreigabeübernahme und vollständige Freigabe-/Archiv-/Versandkette mit simuliertem Mailtransport.

Korrigierter produktiver Nur-Lese-Abgleich, keine Migration ausgeführt: Die benötigten Grundschlüssel, alle acht Nachweistabellen sowie Arbeitsbereichsfreigaben, Angebotsersteller/-zuordnungen, interne Mandantenkontakte, Ressourcenregister/-freigaben, Workflow-Audit, Mail-/Nummernkreisgrundlagen und `offers.tenant_status_revision` sind bereits vorhanden. Die 22 geprüften Tabellen sind leer. Da ihre Anlage im aktuellen Migrationsprotokoll nicht als jüngere reguläre Migration erscheint, ist vor jeder Befüllung noch der exakte Strukturvergleich erforderlich. Der neue Angebotsweg bleibt im Code auf `APP_ENV=local` begrenzt. Die Pakete bleiben deshalb außerhalb der automatisch entdeckten Produktionsmigrationen und dürfen auf diesem Bestand nicht erneut ausgeführt werden.

Nächster Schritt: die vorhandenen leeren Betriebsgrundlagen mit den neuen lokalen Schemasignaturen vergleichen; anschließend belegbare Wenzel-Zuordnungen und den kontrollierten Übergang der 32 historischen Freigabe-/Anforderungsfälle vorbereiten. Keine Umstellung von Produktion auf die lokale Umgebung, keine automatische Freigabe heutiger Inhalte und keine Änderung der zurückgestellten Entwürfe 209/210/430.

### Produktiver Strukturstand 29.09.2026

Der Signaturabgleich ist abgeschlossen: 22 von 22 Tabellen passen zum festgehaltenen Soll; `offers.tenant_status_revision` ist vorhanden. Die sechs gesondert kontrollierten Tabellen stehen bereits auf `utf8mb4_general_ci`, während die vorgesehenen `ascii_bin`-Nummernfelder und `utf8mb4_bin`-JSON-Felder erhalten sind. Alle geprüften Betriebs-/Nachweistabellen und alle Aktivierungszähler sind leer. Es wurde keine Differenzmigration ausgeführt, kein Wenzel-Bestand zugeordnet und kein Mandant aktiviert.

Der nächste fachliche Block ist damit die kontrollierte Befüllung: Ressourcenbesitz zunächst Wenzel, nur ausdrücklich freigegebene Ressourcen für andere Mandanten, belastbare Ersteller-/Außendienstzuordnungen, interne Kontakte, Mailversand und Nummernkreise. Danach folgt der belegte Übergang der historischen Freigabe-/Anforderungsfälle und erst anschließend die Aktivierung des Angebotsarbeitsbereichs.

### Angebotsressourcen-Inventur 29.09.2026

Die produktive Nur-Lese-Inventur umfasst 172 Angebotsressourcen: 24 Leistungsoptionen, 3 Angebotsfirmen, 1 Angebotsvorlage, 47 Bausteine, 5 Bausteinvorlagensätze, 6 Textvorlagen, 25 Strukturregeln, 43 Frachttarife und 18 Zonenmodelle. Das Besitzregister und das Freigaberegister sind noch leer. Ziel ist gemäß Bestandsregel Wenzel (Mandant 1); GlobalMind und WeCombi erhalten daraus keine implizite Freigabe.

Für die Übernahme steht ein bestätigungspflichtiges CLI-Werkzeug mit Vorschau, Schemaschutz, Konfliktstopp, serialisierbarer Transaktion und idempotenter Nachprüfung bereit. Der isolierte MariaDB-Test belegt alle neun Ressourcenarten, Wenzel-Zugriff, Sperre für andere Mandanten, unveränderte ausdrückliche Freigaben, Wiederholung und Abbruch bei Fremdbesitz. Arbeitsbereiche bleiben deaktiviert.

Produktiver Abschluss: Alle 172 Inventarpositionen wurden Wenzel zugeordnet. Die unmittelbare Nachprüfung meldet 172 Zielbesitzzeilen, 0 fehlende, 0 fremde und 0 verwaiste Einträge. Freigaben und aktive Arbeitsbereiche bleiben bei null; der bestätigte Wiederholungslauf fügte null Zeilen ein. Die Ressourcenzuordnung ist damit abgeschlossen. Als nächster Datenblock folgen interne Mandantenkontakte und belastbare Angebots-Ersteller/-Außendienstzuordnungen, anschließend Mail- und Nummernkreiseinstellungen.

### Kontakt- und Benutzerzuordnung: belegte Quelle

Produktiv vorhanden sind 48 interne Kontakte, davon 46 aktiv und 2 inaktiv-historisch. Alle 597 Angebote besitzen `created_by`; es gibt sieben unterschiedliche Ersteller, keinen unbekannten Benutzer und keinen Ersteller ohne aktive Wenzel-Mitgliedschaft. `TenantOfferWriter` behandelt diesen Wert ausdrücklich als unveränderlich. Zusätzlich bestehen 474 Verkaufs-Kontaktzuordnungen zu 474 Angeboten. Jede lässt sich eindeutig über den internen Kontakt auf genau einen aktiven Benutzer mit aktiver Wenzel-Mitgliedschaft abbilden; es gibt keine unaufgelöste Verkaufszeile.

Die produktive Übernahme hat 48 interne Kontakte für Wenzel, 597 unveränderliche Angebotsersteller und 474 aktuelle Außendienstzuordnungen registriert. Andere Rollen wie Bearbeitung, Disposition, Bereichsleitung oder Mailbox wurden nicht als Außendienst interpretiert. Nachprüfung und Wiederholungslauf bestätigen 0 fehlende, 0 widersprüchliche, 0 zusätzliche und 0 erneut eingefügte Zeilen. Es erfolgte weder eine Rechtevergabe noch eine Arbeitsbereichsaktivierung. Damit sind Ressourcenbesitz sowie Kontakt-, Ersteller- und Außendienstgrundlagen abgeschlossen; offen bleiben insbesondere Mandanten-Mailwerte, Nummernkreise, historische Freigabe-/Anforderungsfälle und die spätere kontrollierte Aktivierung.

### Nummernkreisquelle 29.09.2026

Der Angebotsbestand verwendet ausschließlich `offer_company_id=1`. Von 597 Nummern tragen 337 den historischen Präfix `AN` und 260 den aktuellen Ausstellerpräfix `WEL`; der globale nächste Zähler ist 585. Die Mandantenfortführung ist daher eindeutig `WEL` mit `{prefix}{yy}-{number:5}` und Zähler 585. Kunden verwenden `K` mit `{prefix}{number:5}` und Zähler 15726, Kooperationen `KV` mit `{prefix}{yy}-{number:5}` und Zähler 3. Vorhandene Nummern werden nicht umgeschrieben. Ein vorbereitetes Werkzeug stoppt bei mehreren aktuell verwendeten Ausstellerpräfixen oder abweichenden Zielzeilen und setzt keine Freigabe.

Der bestehende globale Mailtransport ist Microsoft Graph. `TenantMailDelivery` verwendet ausschließlich `tenant_mail_m365_connections` des Vorgangsmandanten und besitzt keinen Rückfall auf die globale Verbindung. Für die einmalige Überführung des bereits verbundenen Primärmandanten Wenzel wurden die vollständige Quelle und das leere Ziel geprüft und die drei OAuth-Geheimnisse neu mit Mandanten- und Zweckbindung verschlüsselt. Gewöhnliches Kopieren von Mailprofilen übernimmt weiterhin keine Geheimnisse. Die Oberfläche ist produktiv über `TENANT_OPERATION_UI=1` erreichbar und zeigt die verbundene Wenzel-Mailbox; ein tokenfähiger Abruf ohne Versand ist bestätigt. `tenders.delivery` und `tenders.delivery.reconcile` bleiben bis zum kontrollierten echten Testversand deaktiviert.

Produktiver Abschluss: Wenzel ist als Primärmandant registriert und alle drei belegten Nummernkreise sind mit unveränderten nächsten Zählern vorhanden. Die Nachprüfung bestätigt 3 passende Bereiche, 0 fehlende/abweichende Bereiche, 0 Reservierungen und einen idempotenten Wiederholungslauf. Andere Mandanten, globale Einstellungen, Rechte und Arbeitsbereiche blieben unverändert.

### Historische Angebotsfreigaben: Übergangsgrenze 30.09.2026

Der Bestand von 29 freigegebenen und drei angeforderten Angeboten wird nicht aus dem alten Status in die neue mandantenbezogene Dokumentbindung übernommen. Der neue `TenantOfferApprovalTransitionInventory` erfasst jeden Fall mandantenbezogen, prüft registrierte Freigabe-/Anforderungsarchive samt Datei-Integrität und vergleicht eine gegebenenfalls schon vorhandene neue Bindung mit dem heutigen fachlichen Angebots-Hash. Nur eine vollständig passende Bindung gilt als aktuell; alle ungebundenen Altstände verlangen vor einem neuen mandantenbezogenen Versand eine reguläre neue Freigaberunde nach der am Angebot gespeicherten Regel `all` oder `any`.

Der zugehörige CLI-Prüfer ist technisch auf Nur-Lese-Betrieb begrenzt und besitzt keinen Übernahme- oder Reparaturmodus. Der isolierte MariaDB-Test weist Mandantenfilter, alle Übergangsklassen, beschädigte Archive, veraltete Bindungen und den unveränderten Datenbestand nach. Der produktive Bericht bestätigt 29 freigegebene und drei angeforderte Fälle, davon 17 mit intaktem historischem Freigabearchiv und zwölf freigegebene Fälle ohne Freigabearchiv. Keine neue Bindung und kein Integritätsbefund; alle 32 benötigen eine reguläre neue Freigaberunde. Freigabe-/Versandaktivierung und Arbeitsbereich bleiben unverändert gesperrt.

### Ausschreibungs-Rolloutstruktur 30.09.2026

Für Ausschreibungen liegt nun eine isoliert geprüfte Stagingreferenz mit `tenders.tenant_id`, der Bindung an den gemeinsamen Schlüssel `customers(id)` und 17 Fachablauftabellen vor. Ein optionales Profil in `customer_tenant_relations` ist keine Voraussetzung. Damit sind Anlage/Bearbeitungsaudit, Dokumentstände, Preisabfragen, Freigaben nach `1 von X` oder `X von X`, Abgabe, Ergebnis, Korrektur, Abschlussarchiv, Mandanten-Mailversand und Kundenlink strukturell erfasst.

Das Paket verändert keinen Altbestand, übernimmt keine Ausschreibung zu Wenzel, erzeugt keine Rechte und aktiviert keinen Arbeitsbereich. Der neue Nur-Lese-Prüfer vergleicht den Serverbestand mit exakten Schemasignaturen und weist zugeordnete/unzugeordnete Ausschreibungen sowie vorhandene Workflowbelege getrennt aus. Vor jeder produktiven DDL ist dieser Bericht auszuwerten; bei Teilbestand wird kein Gesamtpaket ausgeführt, sondern eine neue, eng begrenzte Differenzmigration gebaut.

Produktiv sind 120/120 Kundenreferenzen gültig und alle Abhängigkeitstypen kompatibel. Die Mandantenspalte, ihre Schlüssel und alle 17 Workflowtabellen fehlen vollständig; Ausschreibungsrechte und bereite Arbeitsbereiche sind 0. Damit liegt ein leerer, eindeutiger Ausgangsstand vor, aber noch keine Freigabe zur produktiven DDL oder historischen Wenzel-Zuordnung. Nachweis-SHA-256: `b221c61ce8a6045a78b34ad098fc4893ac539b01ac4db38b7eb53e843e5cc601`.

Die Strukturinstallation ist produktiv abgeschlossen. Eine frische Vorschau erfasste 121/121 gültige gemeinsame Kundenreferenzen. Der gesicherte Einmal-Lauf ergänzte `tenders.tenant_id`, den Mandantenobjektschlüssel, beide Fremdschlüssel und 17/17 passende Workflowtabellen; der vollständige bisherige Ausschreibungsinhalt blieb unter SHA-256 `d36da1120596eb1542cb22dd2c14575bc062eabb24294cefae46b8b344ae9103` unverändert. 121 Ausschreibungen bleiben unzugeordnet, sämtliche Workflowtabellen leer, Ausschreibungs-Scopes und bereite Arbeitsbereiche 0. Die erneute Installation ist gesperrt. Deployment-Nachweis: `../private/tenant-tender-schema-deploy-20260930-0725/`, Manifest-SHA-256 `b2da84ff231b3b9996388192d33fe502b1a1fb73f59e75673420033f3798a0bf`. Offen sind die belegte Wenzel-Zuordnung, Rechtevergabe und Arbeitsbereichsaktivierung.

Die historische Wenzel-Zuordnung ist als eigener, bestätigungspflichtiger Lauf vorbereitet. Sie akzeptiert ausschließlich den primären Mandanten Wenzel, passende Struktur und gemeinsame Kundenreferenzen sowie einen vollständig inaktiven Ausschreibungsbetrieb. Nur `tenant_id IS NULL` wird gesetzt; bestehende Fremdzuordnungen führen zum Abbruch. Private Vorher-/Nachher-Nachweise, Wiederherstellungs-SQL und SHA-256 aller Nicht-Mandantenfelder sichern den Datenerhalt. Der isolierte MariaDB-Test bestätigt Erstzuordnung, wirkungslose Wiederholung, unveränderte Rechte und Workflowtabellen sowie den Konfliktstopp. Produktive Ausführung ist in diesem Stand noch nicht dokumentiert.

Produktiv ist die historische Zuordnung abgeschlossen: 121/121 Ausschreibungen gehören Wenzel, 0 bleiben unzugeordnet oder gehören einem anderen Mandanten. Der Hash aller Nicht-Mandantenfelder blieb `a75876b0b186a3d69599922b09ee8a31e10371e1876001613628da9d27470e1c`. Unabhängig bestätigt sind 17/17 Sollstrukturen, 121/121 gültige gemeinsame Kundenreferenzen und jeweils 0 Workflowzeilen, aktive Ausschreibungs-Scopes und bereite Arbeitsbereiche. Der Wiederholungslauf änderte 0 Zeilen. Nachweis: `../private/tenant-tender-assignment-deploy-20260930-072356/`, Manifest-SHA-256 `434ede7db97e3cf79b8fd15042afae209b98ffd2fdefbef629fe4e072ea29a5b`. Offen bleiben Rechtevergabe und Arbeitsbereichsaktivierung.

Der nächste getrennte Schritt war lokal vorbereitet: elf tatsächlich verwendete Ausschreibungsbereiche werden als deaktivierter Rechtekatalog für Wenzel registriert. Das Werkzeug erzeugt keine Rollenstandards, Ausnahmen, Administratorfreigaben oder Arbeitsbereichsfreigabe und stoppt bei bestehenden Rechten, Aktivierung oder abweichender Zuordnung. Die zentrale Rechteverwaltung unterscheidet sichtbar zwischen **Vorbereitet, operativ gesperrt** und **Operativ freigegeben**. MariaDB- und Viewregression bestanden. Produktive Katalogregistrierung und Rollenwerte sind unten als abgeschlossen fortgeschrieben; die Aktivierung bleibt offen.

Die produktive Registrierung ist abgeschlossen. Eine nach der 121er-Zuordnung neu angelegte Ausschreibung wurde vom Vorlauf als unzugeordnet erkannt und vor der Kataloganlage mit dem gesicherten Bestandswerkzeug Wenzel zugeordnet. Endstand: 122/122 Ausschreibungen bei Wenzel, 17/17 passende Workflowtabellen, elf vorhandene Katalogbereiche mit `is_enabled=0`, keine Rollen-/Benutzer-/Administratorrechte, kein bereiter Arbeitsbereich und keine Workflowzeile. Der idempotente Wiederholungslauf erzeugte 0 Zeilen. Nachweis: `../private/tenant-tender-permission-catalog-deploy-20260930-081914/`, Manifest-SHA-256 `03e2c4de77dede66227f5769c089ab82f1b392bf543a09a9b0bfa27ed73a0452`. Offen bleiben konkrete Rollenwerte und die getrennte operative Aktivierung.

Die konkreten Rollenwerte sind produktiv vorbereitet. Fünf bekannte Rollen besitzen 55 explizite Werte über die elf weiterhin deaktivierten Ausschreibungsbereiche; Matrix und Begründung stehen in `mandantenfaehigkeit/rollenmatrix-ausschreibungen-wenzel.md`. Der bestätigte Lauf erzeugte 55 Auditzeilen, der identische Wiederholungslauf 0 Rollen und 0 Werte. Unabhängig bestätigt sind 17/17 Tabellen, 122/122 Wenzel-Ausschreibungen und gültige gemeinsame Kundenbezüge. Aktivierte Bereiche, Benutzerzuordnungen, persönliche Ausnahmen, Rechteadministratoren, bereite Arbeitsbereiche und Workflowzeilen bleiben jeweils 0. Nach einem vollständig zurückgerollten ersten Versuch wurde die Rollen-ID-Ermittlung korrigiert und erneut lokal geprüft. Nachweis: `../private/tenant-tender-role-standards-deploy-20260930-1045/`, Manifest-SHA-256 `5e3506cfb075998c1d5454ea4c8920fc6915654cb20a8bf1683b39d821763d33`. Benutzerzuordnung und operative Aktivierung bleiben getrennt offen.

Für die getrennte initiale Benutzerzuordnung ist ein geschützter Einmallauf umgesetzt. Er übernimmt keine Rechte fest in den Code, sondern ordnet aktive Wenzel-Mitglieder anhand ihrer bestehenden globalen Verantwortung genau einer der fünf frei administrierbaren Mandantenrollen zu. Die Priorität verhindert bei Benutzern mit mehreren globalen Rollen eine ungewollte Rechteunion. Vorschau, bestehende Revisionen, jede Einzeländerung und die Endkontrolle werden protokolliert. Unbekannte Rollen, fehlende Mitgliedschaften, widersprüchliche Vorbelegungen oder irgendeine Aktivierung sperren den Lauf. Der isolierte MariaDB-Test bestätigt alle fünf Zielrollen, Audit, Idempotenz, Wiederaufnahme und unverändert deaktivierten Betrieb. Produktive Zuordnung und anschließende operative Endabnahme folgen getrennt.

Produktiv sind Benutzerzuordnung und operative Wenzel-Aktivierung abgeschlossen. Der Einmallauf ordnete 20 damals aktive Mitglieder exakt einer Rolle zu; nach einer späteren Benutzerdeaktivierung bestätigt der Aktivierer 19 aktive Mitgliedschaften mit 19 exakten Rollenbelegungen. Der eigene produktionsfähige Ausschreibungsmodus ist vom Angebots-Pilot getrennt. Wenzel, der Arbeitsbereich und neun Ausschreibungsbereiche sind aktiv; Mailversand und Versandklärung bleiben wegen des noch deaktivierten Mandanten-Mailprofils gesperrt. `TENANT_WORKSPACE_UI=1` und `TENANT_TENDER_WORKFLOWS=1` sind gesetzt, `TENANT_OFFER_READS` nicht.

Der produktive Browsernachweis zeigt 122 Ausschreibungen im Wenzel-Arbeitsbereich, vorhandene Details mit Bearbeitung, Dokumenten, Preisabfragen und Freigabe sowie den persönlichen Freigabeeingang. Der Mailversandweg ist lesbar, bietet ohne aktivierten Scope jedoch keine Versand- oder Klärungsaktion. Transaktionsnachweis: `../private/tenant-tender-activation-20260930-114451-04d177/`; idempotente Wiederholung: `../private/tenant-tender-activation-20260930-114848-5044ea/`; alle Manifestdateien des Erstlaufs wurden erfolgreich geprüft. Damit ist D08 für den internen Wenzel-Fachbetrieb und den Kundenlink produktiv umgesetzt. Als verbleibender betrieblicher Punkt ist ausschließlich der echte Ausschreibungs-Mailtransport mit mandanteneigenem Wenzel-Absender einzurichten und danach die beiden Mail-Scopes kontrolliert freizugeben.


### 30.09.2026 – Wenzel-Mailtransport praktisch bestätigt

Der kontrollierte Test `WZ-MAIL-20260930-01` über das produktive Mandantenprofil wurde intern und extern zugestellt; beide Eingänge wurden vom Nutzer bestätigt. SQL-Mail-Log IDs 11/13 und die privaten Archive bestätigen `accepted`, Mandant 1 und den Wenzel-Absender. Keine Anhänge oder Ausschreibungsdaten versendet. Damit ist die Einrichtung des Wenzel-Mailtransports einschließlich realem Test erledigt. Die beiden Ausschreibungsbereiche `tenders.delivery` und `tenders.delivery.reconcile` stehen weiterhin auf 0; deren gesicherte Freischaltung und die produktive Paketkette bleiben offen. Nachweis im privaten Importverzeichnis: `test-WZ-MAIL-20260930-01.result.json`.


### Präzisierung Ladungssicherung – Nutzerentscheidung 05.10.2026

Für D01/F07 verbindlich bestätigt: Unternehmens-Ladungssicherung (`customers.load_securing_requirements`, `customer_load_securing_images`, `storage/customer-load-securing`) ist **gemeinsam (G)**. Angebotsindividuelle Texte, Modus/Sichtbarkeit sowie im Angebots-PDF erfasste Stände sind **mandantenbezogen (M)**. Dies ersetzt für diese konkreten Inhalte den bisherigen Vorschlagsstatus; andere vorgangsbezogene Dokumente oder interne Notizen werden dadurch nicht gemeinsam. PDF-Umsetzung/Nachweise: `_manual/angebots-pdf-bestandsvergleich.md`.
