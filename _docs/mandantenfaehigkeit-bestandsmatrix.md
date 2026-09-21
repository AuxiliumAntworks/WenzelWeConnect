# Mandantenfähigkeit – Bestandsmatrix und betroffene Codebereiche

Stand: 17.09.2026 · Quellcodebasis: `21a351f` · Arbeitspaket 1: Bestandsaufnahme.

Grundlage ist der [Projektauftrag, Entwurf 2.7](projektauftrag-mandantenfaehigkeit.md). Dieses Inventar beschreibt den lokalen Quellcode und die geplante Zuordnung. Es führt weder eine Migration noch eine Produktivumstellung durch. Zielregeln sind noch kein Nachweis einer bereits implementierten Mandantentrennung.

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
| D05 | Angebote, Positionen/Bausteininstanzen, Frachtmatrizen, Freigaben, PDFs, Notizen, Preisabfragen und Anpassungsläufe | M | `OfferController`, `OfferMailController`, `OfferCompanyService`, `OfferPortal*`, `FreightMatrix*`, `OfferSalesNotificationService`. Eigentum vom anbietenden Unternehmen lösen; Kopie/Version/Import, Papierkorb und Sammeloperationen einschließen. Historische Snapshots und PDF-Archive unverändert erhalten. |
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

Separate Einstellungsoberfläche mit Mandantenreitern, Vorschauvergleich und Audit; Wenzel als expliziter primärer Mandant. Mailkonfiguration kann eigenständig von Wenzel übernommen werden, ohne Kennwörter/OAuth-Verbindungen/Versandfreigaben. Eigene SMTP-Kennwörter mandantengebunden verschlüsselt; Rechte getrennt für Mail und Nummernkreise. Angebote/Kunden/Kooperationen besitzen eigene Präfixe, Formate und Zähler, eindeutige Reservierungen, Altbestandsprüfung und Sperren; Präfixänderung schreibt keine Bestandsnummern um. Lokale Migration 011; Controller und Services außerhalb des Monolithen. Neue explizite APIs für Mailversand und Nummernreservierung vorhanden; Altaufrufer ohne Mandantenbezug, OAuth je Mandant und produktiver Umschaltpunkt bleiben offen. Lokale externe Versandsperre bleibt bestehen. Datenbank-/HTTP-Regression und parallele Reservierung geprüft. Details: Betriebshandbuch Kapitel 29.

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
