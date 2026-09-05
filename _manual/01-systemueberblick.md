# Systemüberblick

## Zweck

Wenzel WeConnect ist eine serverseitige PHP-Anwendung für Kunden- und Kontaktstammdaten, Leads, Angebote und Kalkulationen, Ausschreibungen, Preisabfragen, Kundendokumente, Umsätze, Freigaben, öffentliche Kundenlinks sowie administrative Einstellungen.

Wichtige Fachbereiche:

- Kunden, Standorte, Ansprechpartner, Tags und externe Systemnummern
- WeMail als eigenständige, browserfüllende Outlook-light-Oberfläche neben WeConnect. Die Anwendung ist intern unter `/mail` erreichbar, öffnet aus WeConnect in einem neuen Browserfenster beziehungsweise Tab und ist für den Betrieb unter `https://wemail.wenzel-logistics.com` vorgesehen. Die Postfach- und Ordnerspalte lässt sich über das Menü-Icon in der Kopfzeile vollständig ein- und ausblenden und erscheint auf kleinen Bildschirmen als Fly-in/Fly-out; Ordner- und Nachrichtenbreite können an Trennlinien gezogen werden. Unterordner werden ohne wiederholten Stammpfad „Posteingang /“ beschriftet. Nachrichtenliste und Lesebereich verwenden die verbleibende Browserfläche. Nicht-inline Mailanhänge werden im Lesebereich mit Dateiinformationen angezeigt und über einen angemeldeten, postfachgebundenen Endpunkt heruntergeladen; eingebettete `cid:`-Bilder wie Signaturlogos werden kontrolliert aus den zugehörigen Graph-Inline-Anhängen aufgelöst. Das eigene Kontextmenü auf Nachrichteneinträgen ermöglicht Öffnen, Antworten, Allen antworten, Weiterleiten, Verschieben, Löschen, Lead-Zuordnung sowie die Ablage der Dateianhänge bei einem ausgewählten Kunden oder Lead. Antwort und Weiterleitung verwenden native Outlook-Entwürfe, einen Rich-Text-Editor, An/CC/BCC, persönliche Signatur und optionale neue Anhänge; gesendet wird erst nach einer ausdrücklich bestätigten Aktion. Microsoft 365 bleibt die führende Postfachquelle.
- Leads einschließlich Verlauf, Wiedervorlagen, Mailimport, Outlook-Kalender und direkt über WeConnect versendeter Kundenmails. Beim Speichern eines Folgeleads fragt WeConnect, ob der Ausgangslead gleichzeitig abgeschlossen werden soll; nach Bestätigung erhält dieser den Status „Erledigt“, Abschlusszeitpunkt und Wiedervorlage werden konsistent angepasst und die Änderung wird im Verlauf sowie Audit protokolliert. Eine Kundenmail wird mit ausgewähltem Unternehmen und Ansprechpartner, CC/BCC, Betreff, Rich-Text, Anhängen und der unter „Meine Signatur“ zentral erzeugten persönlichen Benutzersignatur zunächst als offener Mail-Lead-Entwurf gespeichert. Vorschau, Testmail und Kundenversand verwenden dieselben persönlichen Signaturwerte und dasselbe zentrale Signaturlayout. Vom gespeicherten Entwurf kann eine klar gekennzeichnete Testmail ausschließlich an die E-Mail-Adresse des angemeldeten Benutzers gesendet werden; Kundenempfänger, CC und BCC werden dabei ignoriert und der Entwurf bleibt offen. Erst eine separate, bestätigte Versandaktion sendet die Kundenmail und schließt den Mail-Lead ab; aus einem bestehenden Lead gestartet, wird sie bei unverändertem Unternehmen als Folgelead verknüpft.
- Angebote mit Bausteinen, Tarifen, Freigaben, Versionen, PDF, Mailversand und Kundenportal

Angenommene Angebote bleiben unverändert gesperrt. Sollen ihre Logistikkonditionen für ein anderes Unternehmen wiederverwendet werden, importiert **Logistik für anderen Kunden** den vollständigen Logistik-Strukturzweig und dessen unabhängige Frachtkosten-Snapshots in ein verbindlich ausgewähltes, bereits bestehendes und bearbeitbares Zielangebot dieses Unternehmens. Angebotsnummer, Grunddaten, Kontakte, Notizen und vorhandene Bausteine des Zielangebots bleiben bestehen. Vor dem Import wird der Leistungsumfang der Zielgesellschaft geprüft; so kann Intermodal ausschließlich in ein WeCombi-Angebot übernommen werden.
- Newsletter und regulär wirkende Info-Mails mit gefilterten Kunden-Zielgruppen, Excel-Listen oder Direktempfängern, blockbasiertem Editor, Anhängen, Versandwarteschlange und globaler Newsletter-Abmeldeliste
- mehrere anbietende Unternehmen mit gemeinsamem laufenden Nummernkreis, Firmenpräfix, eigenem Briefpapier und Intermodal-Abgrenzung
- Ausschreibungen mit Dokumenten, Anfragen, Kommunikation, Freigaben und öffentlichen Ergebnislinks
- Systembriefe/Kundendokumente mit Freigabe, Versionen, Anhängen und firmenspezifischem Briefpapier
- Umsatz-/Deckungsbeitragsimporte aus Shipping.net und Translogica
- UID-/VAT-Prüfung über EU-VIES und optional HMRC
- Rollen, Berechtigungen, Auditierung, TOTP, WebAuthn und Microsoft-Login

## Technische Architektur

Die Anwendung ist kein Framework-Projekt. Der zentrale HTTP-Einstieg ist `public/index.php`, enthält aber keine fachlichen Route-Blöcke mehr. Alle HTTP-Pfade und Zugriffsregeln werden in `app/Http/routes.php` deklariert und anschließend über Controller und Services verarbeitet. Historische fachliche Hilfsfunktionen liegen teilweise weiterhin im Frontcontroller; neue Logik gehört nach `app/`.

### Verbindliche Entwicklungsgrenze

Der Monolith ist für neue Entwicklung geschlossen. Neue Funktionen, Erweiterungen und fachliche Fehlerbehebungen dürfen weder `public/index.php` noch die Übergangs-Handler unter `app/Services/RouteHandlers/` um Fachlogik vergrößern. Bestehende Übergangslogik ist bei einer Weiterentwicklung zuerst in einen benannten Controller, Service und gegebenenfalls eine View auszulagern. Neue Routen werden ausschließlich in `app/Http/routes.php` mit expliziter Berechtigung angelegt. Ausnahmen gelten nur für fachlich neutrale Bootstrap-, Security-Header- oder Router-Initialisierung und müssen im Änderungsprotokoll begründet werden.

Diese Grenze wird durch `tests/monolith_growth_guard_test.php` technisch abgesichert. Der Test verhindert neue Übergangs-Handler, ein erneutes Anwachsen der bestehenden Monolithdateien und fachliche Top-Level-Routen im Frontcontroller. Entfernen oder Verkleinern bestehender Altlogik bleibt ausdrücklich möglich.

Die öffentliche Anfrage unter `/anfrage` und `/request` ist als erster vollständiger vertikaler Ausschnitt aus der Übergangsstruktur herausgelöst. `PublicRequestController` koordiniert Formular und UID-Prüfung; benannte Services übernehmen Ablauf, Validierung, VAT-Prüfung, Mail und Formatierung; `PublicRequestRepository` kapselt Schema, Speicherung und Lead-Transaktion; `app/Views/public-request.php` enthält die Darstellung. Die früheren Route-Handler und alle globalen `wenzel_public_request_*`-Funktionen im Frontcontroller sind entfernt.

Die frühere Testroute `/admin/system/address0-import-test` war dauerhaft deaktiviert und beantwortete jeden Aufruf unmittelbar mit HTTP 404. Route, Controller-Methode und der dahinter unerreichbare Übergangs-Handler wurden deshalb vollständig entfernt. Der produktive BMD-UID-Import und seine Cronroute sind davon nicht betroffen.

Der Ausschreibungsbereich ist vollständig aus dem Frontcontroller herausgelöst. `TenderController` bleibt der deklarativ registrierte HTTP-Einstieg; Schema, Zugangsdaten, Dokumente, Status- und Auswahlwerte, Reminder, Notizen, Datenzugriff, Mailversand und öffentliche Links liegen in getrennten `Tender*`-Services beziehungsweise im `TenderRepository`. Die bisher im Frontcontroller erzeugten Ausschreibungsansichten bündelt `app/Views/TenderRenderer.php`. Globale `wenzel_tender_*`-Funktionen sind nicht mehr vorhanden. Die Ausschreibungsübersicht zeigt pro Vorgang Frist und Dringlichkeit, Status, Preisabfragen, Dokumentanzahl sowie Inhaber, Innen- und Außendienst als kompakte Initialen mit Namen im Tooltip; lange Bestände werden zentral paginiert. Die öffentlichen Ausschreibungslinks, Adminrouten und der Reminder-Cron behalten ihre bisherigen Pfade und Zugriffsregeln.

Die regelbasierte Angebotsstruktur und die Angebotsprüfung sind ebenfalls aus dem Frontcontroller herausgelöst. `OfferStructureService` verantwortet Strukturschema, Hierarchie, Nummerierung, Sortierung, Parent-/Child-Zuordnung und automatische Anordnung der Angebotsbausteine. `OfferValidationService` bündelt administrierbare Prüfregeln, Länder-, Fracht-, Pflichtgruppen- und Inhaltsprüfungen sowie die vollständige Angebotscheckliste. Controller, Bausteinservices und Views verwenden ausschließlich diese Klassen; globale `offer_structure_*`-, `offer_validation_*`- und `offer_checklist()`-Funktionen sind untersagt. Die Architektur-Schranke sichert sowohl die neuen Servicegrenzen als auch die verkleinerte Maximalgröße des Frontcontrollers ab.

Bei der Angebotserstellung wird zuerst die anbietende Gesellschaft festgelegt. Führend für die Vorauswahl ist ausschließlich die Abteilung des mit dem Benutzer verknüpften internen Ansprechpartners: Die Abteilung Intermodal wählt die aktive Intermodal-Gesellschaft – bevorzugt WeCombi –, alle anderen oder nicht gepflegten Abteilungen erhalten die aktive Standardgesellschaft – bevorzugt Wenzel Logistics. Bereich, Funktion und Benutzerrollen beeinflussen diese Vorauswahl nicht. Die Gesellschaft kann später korrigiert werden. Vor dem Wechsel werden vorhandene Angebotsbausteine gegen den Leistungsumfang der Zielgesellschaft geprüft; das Firmenpräfix der Angebotsnummer wird angepasst, während die laufende Nummer erhalten bleibt. Jeder Wechsel wird im Auditprotokoll erfasst. Die Angebotsprüfung führt die Gesellschaftsregel zusätzlich als zwingenden Prüfpunkt: Ein Intermodal-Baustein unter Wenzel Logistics ist rot und blockiert den Versand, bis die Gesellschaft auf WeCombi korrigiert wurde. Umgekehrt ist WeCombi ausschließlich für Angebote mit Intermodal-Leistung zulässig.

Tagespreis- und Spot-Preisanfragen sind aus dem Frontcontroller ausgelagert. `OfferPriceRequestService` koordiniert die HTTP-nahen Abläufe; `SpotPriceRequestService` übernimmt Status- und Typkatalog, Relationen sowie Preisnormalisierung, Sperren, Persistenz, Disponentenantworten, Mailablauf und die Übernahme in Angebotsbausteine. `SpotPriceRequestRenderer` kapselt Formular-, Detail-, Mail- und Listendarstellung einschließlich des dynamischen Relationeneditor-Skripts. `SpotPriceRequestSchemaService` verantwortet Tabellen- und Rollenkompatibilität. Globale `wenzel_spot_*`-Funktionen sind untersagt; Controller, Angebotsservices und Views verwenden ausschließlich die neuen Klassen.

Für den Angebotsbaustein **Frachtkosten Tagespreis** bündelt `OfferFreightSpotService` die Normalisierung gespeicherter Zeilen, Verarbeitung aktueller und älterer Formulardaten, Relationsgruppierung, Preis-/Gewichtsverteilung sowie die Kompatibilität gespeicherter PDF-Preisschalter. `rowsFromPost` erhält Formulardaten und Lademittelbezeichnungen ausdrücklich als Argumente; die Preisanfrage-Übernahme verändert damit keine globalen Requestdaten mehr. `app/Views/OfferFreightSpotRenderer` erzeugt PDF-HTML und Klartext einschließlich Beschreibungsbereinigung, Preisoptionen und Seitenumbruchmarkern. Speicherung, Angebotsprüfung, Preisanfrage-Übernahme und Bausteinansicht verwenden die Klassen direkt. Gemeinsame Beladungsart- und PDF-Seitenumbruchhelfer bleiben vorerst globale Abhängigkeiten; globale `offer_freight_spot_*`-Funktionen sind durch die Monolith-Schranke untersagt. Bestehende Angebotsdaten bleiben ohne Migration verwendbar.

Der Angebotsbaustein **Lagerlogistik** verwendet `OfferWarehouseCatalogService` für Lagerstandorte einschließlich Auftragsmail, Modularten, Einheiten, Lagerarten und die zugehörigen Einstellungen. Die bestehende Einrichtung des Bausteins `warehouse.logistics` samt Strukturzuordnung erfolgt ebenfalls dort; der Controller koordiniert Request, CSRF-Prüfung, Weiterleitung und Einstellungsansicht. `OfferWarehouseService` übernimmt die Normalisierung, Verarbeitung expliziter Formulardaten sowie die Kompatibilität älterer Container und Feldnamen. Gespeicherte Module behalten die bisherigen Normalisierungsregeln; gespeicherte Auftragsmailadressen bleiben bei der Angebotsanzeige erhalten. Beim Speichern eines gewählten Standorts werden dessen aktuelle Katalogdaten übernommen. `OfferWarehouseRenderer` bereitet Editor und PDF vor; die Darstellung liegt unter `app/Views/offers/warehouse/`. Die lokale Datei `public/assets/admin/offer-warehouse.js` steuert Modulaktionen, Titel-/Einheitenwechsel und die Auftragsmailvorschau. Beim Deployment müssen die neuen Services, Views und das Asset gemeinsam ausgeliefert werden. Der gemeinsame Einstellungszugriff verwendet vorerst weiterhin `offer_setting_value` und `wenzel_offer_setting_save`; globale `offer_warehouse_*`-Funktionen sind durch die Monolith-Schranke untersagt. Eine Datenbankmigration ist nicht erforderlich.

**Laufzeiten und Zusatzleistungen** verwenden `OfferServiceCatalogService` für zentrale Leistungen, Kategorien, Typ- und Länderwerte, Datenbankzugriffe sowie die bestehende Schema-Kompatibilitätslogik. `OfferServiceOptionsService` normalisiert Preise und Staffelzeilen, verarbeitet explizit übergebene Formulardaten, filtert nach Empfängerland und Frachtart und unterscheidet zentrale Verknüpfungen von angebotsspezifischen Kopien. Die Angebotsmarker `additional_services_offer_specific`, `service_options_offer_specific` und `service_options_source` bleiben kompatibel. Bei markierten Kopien stammen die Leistungskonditionen aus den gespeicherten Bausteindaten; spätere Änderungen zentraler Leistungspreise ersetzen diese nicht. Die bestehenden Länder- und Kategorieprüfungen bleiben aktiv. Zentral verknüpfte Laufzeiten verwenden weiterhin die gültige Auswahl beziehungsweise den bisherigen Ersatz aus den verfügbaren Leistungen. Gemeinsame Helfer zur Logistik-Gruppe, Empfängeradresse und Editor.js-Darstellung bleiben vorerst Abhängigkeiten.

`OfferServiceOptionsRenderer` und die Views unter `app/Views/offers/service-options/` erzeugen Auswahl, Bearbeitungsformular, PDF-HTML und Klartext. `public/assets/admin/offer-service-options.js` enthält die lokale Browserlogik; Services, Views und Asset müssen gemeinsam ausgeliefert werden. Bestehende Einstellungen und Zugriffsregeln bleiben erhalten. Die Monolith-Schranke untersagt die Rückkehr der entfernten globalen Funktionen. Eine neue Datenbankmigration ist nicht erforderlich; die bereits bestehende Schema-Bereitschaftslogik liegt nun im Katalog-Service.

Frachtmatrizen und Zonenmodelle sind ebenfalls aus dem Frontcontroller ausgelagert. `FreightMatrixParser` validiert Text-, CSV-, Excel-, Paletten-, Lademeter- und Gewichtsmatrizen. `ZoneModelService` normalisiert PLZ-Bereiche, erkennt beziehungsweise erzeugt zentrale Zonenmodelle und hält deren Inhalte konsistent. `FreightMatrixCatalogService` bündelt Schema-Bereitschaft, Katalogbezeichnungen, Lademittel, Gewichtsklassen, Zeilensortierung, Vorlagen und die Synchronisierung von Länder- beziehungsweise Modellzonen. `FreightMatrixExportService` erzeugt XLSX-Downloads und Zonenmodell-Exporte. `FreightMatrixImportService` und `OfferFreightSaveService` verwenden diese Klassen direkt. Matrixauswahl, Importvorschau, Fehler- und Bereitschaftsanzeige liegen in eigenen Views. In der kundenspezifischen Matrix entfernt **Matrix löschen** ausschließlich die Angebotsdaten des aktuellen Bausteins einschließlich Snapshot und Preisänderungen; zentrale Tarif-, Zonen- und Preisstammdaten bleiben erhalten. Die Monolith-Schranke untersagt die Rückkehr der früheren globalen Matrix-, Import-, Zonenmodell- und XLSX-Funktionen.

Der Intermodal-Bereich besitzt ebenfalls keine Fachfunktionen mehr im Frontcontroller. `IntermodalOfferService` bündelt Schema, Umschlagplätze und die Normalisierung der bausteinbezogenen Angebotsdaten. `IntermodalRoutingService` kapselt Nominatim-Geocoding, Ortsuche und OSRM-Straßenrouting. `IntermodalMapService` verantwortet Kartenkacheln, Cache, statische und über Overpass ermittelte Schienenwege sowie PNG-/SVG-Kartenpläne. Formular-, PDF- und Klartextdarstellung liegen im `IntermodalRenderer`; die serverseitige Kartendiagnose ist in `IntermodalDiagnosticsService` und eine eigene View getrennt. Controller, Angebotsbearbeitung und PDF-Ausgabe verwenden diese Klassen direkt. Die Monolith-Schranke untersagt die Rückkehr globaler `offer_intermodal_*`-Funktionen.

Der Angebotsbaustein **Seefracht** wird als wiederholbarer Kindbaustein unter **Logistik-Leistungen** geführt. `SeaFreightOfferService` normalisiert Incoterms, Container, Preise, Gültigkeit und die optionalen Kostenpositionen als Angebots-Snapshot; `SeaFreightRenderer` erzeugt die kompakte Erfassungsmaske sowie PDF- und Klartextausgabe. Die Gültigkeit wird beim Speichern aus den Angebotsgrunddaten übernommen. Die separaten Kosten werden unter **Einstellungen → Angebotsbausteine → Seefracht** im Abschnitt „Separate Kosten“ gepflegt. Pro Position stehen Bezeichnung, Hinweis, Preisart, Vorgabewert, Einheit, Bezugsbasis, Sortierung und Import-/Export-Schnellauswahl zur Verfügung. Pauschalpreise sowie Prozent- und Promillesätze können ohne beziehungsweise mit Bezug auf Warenwert, Warenwert und Frachtkosten oder nur Frachtkosten ausgegeben werden. Neue Angebotsbausteine übernehmen den Katalog als Snapshot; bestehende Snapshots ändern sich erst über „Aktuelle Bausteinvorlage laden“ und anschließendes Speichern. Zusätzlich kann pro Seefracht-Angebotsbaustein eine klein gesetzte Incoterm-Legende am Ende der PDF-Ausgabe aktiviert werden. Sie erklärt nur die tatsächlich verwendeten Kürzel. Die Bausteineinstellungen bestimmen den Standardwert für neue Snapshots.

```text
Browser / öffentlicher Link / Microsoft Webhook
                    |
          Apache oder Nginx + PHP-FPM
                    |
             public/index.php
                    |
        Router -> Controller -> Service
                    |
       MariaDB/MySQL + storage/ + APIs
```

Relevante Verzeichnisse:

| Pfad | Bedeutung |
| --- | --- |
| `public/` | einziger empfohlener Webroot, Frontcontroller und öffentliche Assets |
| `app/Http/routes.php` | moderne Routendefinitionen und Berechtigungen |
| `app/Http/Controller/` | Controller |
| `app/Services/` | Fach- und Integrationslogik |
| `app/Services/RouteHandlers/` | verlustfrei aus dem früheren Frontcontroller übernommene, route-spezifische Service-Handler; schrittweise weiter fachlich aufteilbar |
| `app/Views/` | Admin-Views |
| `app/Auth/`, `app/Core/` | Anmeldung, Rechte, Datenbank, Umgebung, Security Header |
| `_database/migrations/` | unveränderliche, nummerierte SQL-Migrationen |
| `storage/` | Uploads, Archive, Branding, Briefpapier, Fonts und erzeugte Dateien |
| `import/` | Dateieingang, Verarbeitung, Archiv und Fehlerablage für Importe |
| `tools/` | Migration, Prüfungen und Backup-Skripte |
| `tests/` | überwiegend ausführbare PHP-Regressionsprüfungen; `tests/e2e/` für Playwright |
| `_docs/`, `_readme/` | historische Detail- und Änderungsdokumentation |
| `_manual/` | aktuelles Admin- und Übergabehandbuch |

## Datenhaltung

Die operative Datenbank ist MariaDB/MySQL mit `utf8mb4`. Alle Schemaänderungen gehören in `_database/migrations/`. Große oder sensible Binärdateien werden unter `storage/` abgelegt und über kontrollierte Downloadrouten ausgeliefert.

Besonders betriebsrelevante Tabellenfamilien:

- `users`, `roles`, `permissions`, `user_roles`, `role_permissions`
- `customers`, `customer_addresses`, `customer_contacts`, `customer_external_ids`
- `leads`, `lead_entries`, `lead_documents`, `lead_email_imports`
- `offers`, `offer_companies`, `offer_block_instances`, `offer_documents`, `offer_mail_log`
- `tenders`, `tender_documents`, `tender_price_requests`, `tender_mail_log`
- `customer_documents` und zugehörige Freigabe-, Versions- und Ereignistabellen
- `revenue_facts` und Importtabellen
- `offer_settings`, `design_settings`, `branding_assets`
- `audit_logs`, `change_logs`, `schema_migrations`
- `user_m365_connections`, `user_m365_mailboxes`, `user_m365_mail_preferences`

Die Datei `_docs/datenbankstruktur.md` ist ein historischer Snapshot und kann hinter dem aktuellen Migrationsstand liegen. Für den Iststand gelten `schema_migrations`, die SQL-Dateien und eine Live-Schemaprüfung.

Der Router unterstützt neben exakten Pfaden eine kontrollierte Suffix-Wildcard (`/*`). Sie wird derzeit ausschließlich für `/storage/fonts/*` verwendet. Öffentlich erreichbare Adminpfade sind auf die ausdrücklich deklarierten Login-, Einladungs-, TOTP- und Geräte-Pairing-Abläufe begrenzt. Kompatibilitätspfade der physischen Cronwrapper sind ebenfalls direkt in `app/Http/routes.php` registriert.

Lead-Verantwortliche erhalten bei einer Zuweisung oder Änderung eine interne Benachrichtigungsmail. Editor.js-Mailvorlagen werden dafür strukturell dekodiert, mit den Lead-, Kunden- und Benutzerwerten befüllt und erst danach wieder als HTML gerendert. Dadurch bleiben auch Kundenbezeichnungen mit Anführungszeichen, Absätze, Systemlink und Grußformel gültig; im Mailprotokoll wird der lesbare Text statt des Vorlagen-JSON gespeichert.

## Rollen und Zugang

Die Anwendung kennt rollenbasierte Berechtigungen. `superadmin` verwaltet fachlich privilegierte Bereiche; `sysadmin` darf zusätzlich besonders technische Funktionen und Diagnosen ausführen. Mindestens zwei namentlich zugeordnete Notfalladministratoren sind empfehlenswert.

Die kundenbezogene Angebotsauswertung verwendet die Berechtigung `offers.analytics`. Migration `302_customer_offer_analytics_permission.sql` weist sie initial `admin`, `superadmin` und `sysadmin` zu; anschließend kann sie unter Rollen & Berechtigungen gezielt weiteren Rollen erteilt oder entzogen werden. Superadmins behalten über ihren systemweiten Vollzugriff immer Zugriff.

Das Newsletter-Modul verwendet die Berechtigung `newsletters.manage`. Die Migration weist sie initial ausschließlich den Rollen `superadmin` und `sysadmin` zu. Danach kann sie unter `/admin/roles` bewusst weiteren Rollen zugewiesen werden.

Anmeldewege:

- lokales Kennwort, serverseitig gehasht
- TOTP-Zwei-Faktor-Authentifizierung; Secret verschlüsselt
- WebAuthn/FIDO2-Geräte
- optional Microsoft-365-OAuth, aber nur für bereits angelegte aktive Benutzer und optional eingeschränkte Maildomains

Ein Microsoft-Ausfall darf den einzigen Admin nicht aussperren. Mindestens ein geprüfter lokaler Notfallzugang mit TOTP muss vorhanden sein.

## Mehrfirmenlogik

Anbietende Rechtsträger werden unter „Nummernkreise & Grundwerte“ angelegt und mit Name, Präfix, Leistungsumfang, Absenderdaten, Sortierung und Briefpapier gepflegt. Die Kontaktdaten der jeweiligen Unternehmen – Website, öffentliche Logo-URL, Firmenanschrift, allgemeine Telefonnummer, UID, Firmenbuchnummer, Firmenbuchgericht, weitere rechtliche Angaben, Zertifizierungen und ein zusätzlicher Signaturtext – werden gesammelt unter `/admin/settings/company-contact/` administriert. Der numerische Angebotszähler ist gemeinsam; nur das Präfix unterscheidet sich.

Bei angebotsbezogenen Mails bestimmt `offers.offer_company_id` die Firmenidentität der Signatur. Name, Website, URL, Logo, Anschrift und Zusatz werden aus dem anbietenden Unternehmen eingesetzt, während Name, Position, persönliche E-Mail und Telefonnummer des Absenders unverändert bleiben. Nicht gepflegte Firmenwerte verwenden die globalen Signaturwerte. Neben `{company}`, `{company.name}`, `{company.website}`, `{company.url}`, `{company.address}`, `{company.logo_url}` und `{company.extra}` stehen `{company.phone}`, `{company.uid}`, `{company.register}`, `{company.court}`, `{company.legal_notes}` und `{company.certifications}` in Angebots-Mailvorlagen zur Verfügung.

Auf der Angebotsübersichtsseite wird das für das Angebot gewählte Unternehmen im Seitenkopf anstelle des allgemeinen Kickers „Admin-Bereich“ angezeigt.

## Kundenbezogene Angebotsauswertung

Im Kundenakt führt der Button **Auswertung** im Tab „Angebote & Ausschreibungen“ zur geschützten Auswertung unter `/admin/customers/offer-analysis?customer_id=…`. Verfügbar sind aktuelles und voriges Jahr, ein frei gewähltes Jahr, Gesamtjahr sowie Q1 bis Q4. Einzelzeiträume, Jahre und zwei frei gewählte Zeiträume können miteinander verglichen werden.

Die Vergleichsbasis bilden Angebote ab dem dokumentierten Versandzeitpunkt. Entwürfe sowie nur angelegte, zur Freigabe wartende oder lediglich freigegebene Angebote werden nicht gezählt. Bei historischen Datensätzen ohne `sent_at` gelten versandnahe Folge- beziehungsweise Endstatus als Nachweis; die Datumsbestimmung fällt kontrolliert auf Annahme, Ablehnung, Angebotsdatum und Erstellzeit zurück. „Gewonnen“ entspricht `accepted`, „verloren“ entspricht `rejected`. Offene und sonstige versendete Angebote bleiben in der Versandbasis erhalten, werden jedoch nicht in das Tortendiagramm der bereits entschiedenen Angebote aufgenommen.

Gewonnen und verloren werden als Tortendiagramm dargestellt. Die Versandbasis, Ergebnisse je Zeitraum und Ablehnungsgründe verwenden Balkendiagramme mit gemeinsamen Skalen und zusätzlich sichtbaren exakten Werten. Fehlende Ablehnungsgründe werden als „Ohne Grundangabe“ zusammengefasst.

Unter **Meine Benutzerdaten → Persönliche Einstellungen** pflegt jeder Benutzer seine eigenen Start- und Anzeigepräferenzen. Migration `299_user_preferences.sql` stellt dafür die erweiterbare Tabelle `user_preferences` bereit; die zulässigen Schlüssel, Typen, Standardwerte und gegebenenfalls erforderlichen Berechtigungen werden zentral im `UserPreferenceService` definiert. Der erste Eintrag steuert, ob die Kundenübersicht standardmäßig nur Unternehmen mit Umsatz zeigt. Eine bewusste Änderung im Listenfilter gilt weiterhin situativ; beim Speichern der persönlichen Vorgabe wird der gemerkte Kundenfilter auf den neuen Standard abgeglichen.

In der Kundenbearbeitung bilden Anfrage- und Bestellzugang einen eigenen aufklappbaren Bereich auf derselben Ebene und in derselben Darstellung wie „Stammdaten & Nummern“. Der Bereich **Anfrage- & Bestellzugang** bündelt Zugriffscode, Link, Laufzeit, Aktivstatus, Nutzung und die zusätzlichen Vorgaben der Bestellvorlage. Speichern oder erneutes Generieren eines Codes öffnet diesen Bereich automatisch; die Zugangsaktionen bleiben technisch vom allgemeinen Kundendatenformular getrennt.

Im Tab **Ansprechpartner** der Kundenakte bleiben inaktive Kontakte sichtbar, werden jedoch entsprechend der Design-Richtlinie mit einem hellgrauen neutralen Zeilenhintergrund und dem Status „Inaktiv“ gekennzeichnet. Archivierte Kontakte bleiben aus dieser Übersicht ausgeblendet.

Eine Intermodal-Firma akzeptiert nur Intermodal-Leistungsbausteine. Andere Firmen dürfen keine Intermodal-Leistungen enthalten. Die Firma Wenzel ist als „Alle außer Intermodal“ zu konfigurieren; damit sind insbesondere Stückgut, LTL, FTL und Tagespreise zulässig. Die Prüfung erkennt Intermodal ausschließlich an den technischen Baustein- und Strukturkennungen, nicht an den allgemeinen Datenfeldern eines Bausteins. Systembriefe speichern ebenfalls das Absendeunternehmen und verwenden dessen Briefpapier, Absender und Ort. Bestehende Briefe werden bei der Migration bevorzugt über ein verknüpftes Angebot zugeordnet.

## Ansprechpartner in Angeboten

Innendienst, Außendienst und Disponenten werden in den Grunddaten des Angebots zugeordnet. Einem Angebot können mehrere Disponenten gleichzeitig zugewiesen werden. Alle Zuordnungen erscheinen in der Angebotsdetailseite und Angebotsübersicht, werden bei der Annahmebenachrichtigung berücksichtigt und bestimmen gemeinsam die automatisch abgeleiteten Bereichsleitungen sowie Auftragsmail-Adressen. Der Ansprechpartner-Baustein enthält keine Personenauswahl mehr, sondern nur die rollenweise Steuerung der PDF-Ausgabe.

Bei neuen Angeboten und Ausschreibungen wird der mit dem angemeldeten Benutzer verknüpfte Wenzel-Kontakt rollenabhängig vorbelegt: Benutzer der Rolle **Innendienst** im Feld Innendienst, Benutzer der Rolle **Außendienst** im Feld Außendienst. Die Verknüpfung erfolgt primär über `users.wenzel_contact_id`, ersatzweise über eine übereinstimmende E-Mail-Adresse; der Kontakt muss für die jeweilige Ansprechpartnerrolle aktiv sein. Die Automatik greift nicht beim Bearbeiten bestehender Vorgänge und überschreibt keine gespeicherte Auswahl.

Die Angebotsübersicht stellt Außendienst in der Spalte **AD** und Disponent in **D** als kompakte Kurzzeichen mit vollständigem Namen im Tooltip dar. Mehrere Zuordnungen bleiben sichtbar; bei Tagespreisangeboten wird ohne allgemeine Disponenten-Zuordnung der angebotsweit gespeicherte verantwortliche Tagespreis-Disponent verwendet. Die Namen sind Teil der Listen-Livesuche. Die Zeilenaktionen sind zweistufig aufgebaut: Details und gegebenenfalls Freigabe oben, PDF und Bearbeiten darunter. Eine Lösch- beziehungsweise Papierkorbaktion wird in der Liste nicht angeboten.

Die Variable `{wenzel_signatur_aussendienst}` verwendet den gewählten Außendienst. Ist keiner zugeordnet, wird die Innendienst-Signatur verwendet; fehlt auch der Innendienst, greift dessen bestehender Verfasser-Fallback.

Die operative Auftragsmail wird unter **Einstellungen → Ansprechpartner → Abteilungen & Auftragsmail** je Abteilung konfiguriert. Der gewählte Disponent bestimmt über seine Abteilung die aktuelle Auftragsmail. Dafür muss der Disponent einer aktiven Abteilung zugeordnet sein; der gewählte Auftragsmail-Kontakt benötigt die aktive Rolle `mailbox` und eine gültige E-Mail-Adresse. Altangebote verwenden nur dann die frühere manuelle beziehungsweise bereichsbasierte Mailbox-Zuordnung, wenn noch keine neue Abteilungszuordnung aufgelöst werden kann.

Migration `275_offer_contacts_in_base_data_and_department_order_mail.sql` ergänzt die Abteilungseinstellung, übernimmt eindeutige bestehende Auftragsmail-Kontakte, überträgt bisherige PDF-Schalter in die Bausteinkonfiguration und ergänzt ableitbare Bereichsleitungen für Altangebote.

## Bausteinbearbeitung im Angebot

Die Eingabemaske priorisiert die laufende Angebotsarbeit in der Reihenfolge Position im Angebot, Einleittext, bausteinbezogene Detailinformationen und Ausleittext. Die Seitenumbruchsteuerung steht direkt neben der Angebotsstruktur. Kontextangaben zum Baustein stehen platzsparend am Informationssymbol. Mustertexte und Textvariablen sowie selten benötigte Einstellungen für Titel und PDF-Textausrichtung sind standardmäßig zugeklappt. Der Bearbeitungsstatus steht direkt in der Speicherleiste; der frühere Prüfhinweis wird in der Maske nicht mehr angeboten.

Intern freigegebene Kundendokumente bieten auf ihrer Detailseite die direkte Aktion **Dokument senden**. Dabei wird der sichere externe Dokumentlink aktiviert und anschließend mit frei kontrollierbarem Empfänger, Betreff und Nachricht versendet. Bereits extern freigegebene Dokumente können über dieselbe Funktion erneut gesendet werden; Freigabe und Versand werden getrennt im Dokumentverlauf und Auditprotokoll festgehalten.

Im Baustein **Frachtkosten Tagespreis** können Stückgut-/LTL- und FTL-Relationen neben dem Entfernen auch vollständig dupliziert werden. Die Kopie übernimmt Absender, Empfänger, Positionen, Mengen, Preise, Gewichte, Optionen und Beschreibungen, wird direkt unter der Ausgangsrelation eingefügt und als eigenständige Relation neu nummeriert.

## Weitere Dokumentation im Repository

- `_docs/externe-quellen.md`: erlaubte externe Runtime-Dienste
- `_docs/security-risiken.md`: Sicherheitsbefunde und Härtungsstand
- `_docs/migration-runner.md`: Details zum Migrationswerkzeug
- `_docs/backup-onedrive.md`: vollständige Backup-Implementierung
- `_readme/MICROSOFT_MULTI_ACCOUNT_MAIL.md`: Microsoft-Mehrkontenmodell
- `_readme/REVENUE_IMPORT.md`: Umsatzimport und Datenmodell
- `docs/helpdesk/`: Anwenderhilfe, nicht technisches Betriebshandbuch

Das Newsletter-Modul verwendet die Berechtigung `newsletters.manage`. Die Migration weist sie initial ausschließlich den Rollen `superadmin` und `sysadmin` zu. Danach kann sie unter `/admin/roles` bewusst weiteren Rollen zugewiesen werden.
Newsletter-Inhalte werden blockbasiert aufgebaut. Textblöcke besitzen einen Rich-Text-Editor; Bilder werden in einer zentralen Newsletter-Bildverwaltung hochgeladen und als wiederverwendbare Bildblöcke eingefügt. Jede Kampagne endet mit einem nicht verschiebbaren, frei editierbaren Signaturbaustein. Als Absender kann der angemeldete Benutzer, ein zentral gepflegter Wenzel-Ansprechpartner oder WeConnect gewählt werden.

Abgeschlossene, fehlgeschlagene oder abgebrochene Kampagnen mit Empfängerquelle **System** können über **Erneut senden an anderen System-Kontakt** als neuer Entwurf übernommen werden. Inhalt, Absenderkonfiguration, CC/BCC sowie kampagneneigene und globale Anhänge werden kopiert; die bisherige Systemempfänger- und Lead-Verknüpfung wird bewusst nicht übernommen. Vor dem erneuten Versand muss ein anderer System-Kontakt ausgewählt, der Entwurf gespeichert und neu eingeplant werden. Die ursprüngliche Kampagne und ihre Versandhistorie bleiben unverändert.
Bei Excel-Empfängerlisten bleibt jede importierte Spalte als Personalisierungsvariable erhalten. Die Felder stehen in sämtlichen Kampagneninhalten sowie in Vorschau, Testmail und dem unveränderlichen Queue-Snapshot zur Verfügung.
Excel-Listen lassen sich nachträglich umbenennen oder durch eine neue Importdatei ersetzen. Verwendete Listen werden beim Entfernen nur ausgeblendet; ausschließlich unbenutzte Listen werden dauerhaft gelöscht.
Geplante oder laufende Newsletter-Queues können kontrolliert abgebrochen werden. Offene Zustellungen werden gestoppt, während bereits erfolgte Sendungen und die Versandhistorie erhalten bleiben.
Nach Abschluss, Fehlschlag oder Abbruch einer Queue wird einmalig eine administrierbare Statusadresse mit der vollständigen Versandstatistik verständigt.
