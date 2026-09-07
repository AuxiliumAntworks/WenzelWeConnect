# Monolith-Zerlegung: Bestand und Arbeitsplan

Stand: 07.09.2026. Grundlage ist der lokale Arbeitsstand mit umgesetzten Paketen 01–12. Die Pakete 07–12 sind lokal geprüft und noch nicht eingecheckt; für diese Arbeiten ist kein Deployment erfolgt. Die Pakete 13–25 bleiben Planung. Zusätzlich ist die geschützte Außendienst-Zuordnung samt konfigurierbaren Benutzerrechten und Benachrichtigungsempfänger in der Benutzerverwaltung lokal umgesetzt (Migration 310).

Dieses Dokument führt die nächsten Schritte zusammen. Die [ursprüngliche Struktur-Roadmap](struktur-roadmap.md) bleibt als historische Beschreibung erhalten. Entwicklungsregeln stehen in [AGENTS.md](../AGENTS.md), der aktuelle Betriebsstand im [Systemüberblick](../_manual/01-systemueberblick.md).

## 1. Ziel und aktueller Schwerpunkt

Ziel ist eine modular aufgebaute PHP-Anwendung mit dem bestehenden Deploymentmodell. Jede fachliche Änderung soll einen klaren Einstiegspunkt, ausdrücklich übergebene Abhängigkeiten und unabhängig prüfbare Regeln haben.

Die zentrale Routentabelle existiert bereits. Die weitere Arbeit konzentriert sich auf drei Stellen:

1. Fachliche globale Funktionen aus `public/index.php` entfernen und alle Aufrufer umstellen.
2. Die verbliebenen Übergangs-Handler durch benannte Controller, Services und Views ersetzen.
3. Bereits ausgelagerte Controller, Services und Views dort weiter trennen, wo Request-Verarbeitung, SQL und Darstellung noch vermischt sind.

Das Verschieben einer Funktion in eine andere große Datei allein erfüllt das Ziel nicht. Eine geringere Zeilenzahl dient als Kontrollwert; entscheidend sind nachvollziehbare Zuständigkeiten und weniger implizite Abhängigkeiten.

## 2. Gemessener Bestand

| Kontrollwert | Stand 07.09.2026 | Bedeutung |
| --- | ---: | --- |
| `public/index.php` | 9.391 Zeilen | Enthält überwiegend historische Helfer sowie Bootstrap und gemeinsame Laufzeitlogik. |
| Benannte Funktionsdefinitionen darin | 437 | Enthält auch technische Helfer und kurze Weiterleitungen; nicht gleichbedeutend mit separaten Fachmodulen. |
| Zeilen innerhalb dieser Definitionen | 8.674 | Einschließlich Leerzeilen/Kommentaren innerhalb der Funktionen; keine Aufwandsschätzung. |
| Deklarativ registrierte Routen | 618 | 356 GET- und 262 POST-Einträge, einschließlich Aliasrouten; HEAD-Fallback ist nicht zusätzlich gezählt. |
| Durch die Routentabelle referenzierte Controller | 60 | Die zentrale HTTP-Struktur ist bereits aufgebaut. |
| Übergangs-Handler | 26 Dateien / 2.331 Zeilen | Unter `app/Services/RouteHandlers/`; noch zu ersetzen. |
| PHP-Regressionstests | 322 Testdateien | Pakete 10–12 und Außendienst-Zuordnungen: alle erfolgreich. |

Zusätzliche Stellen für den Feinschnitt:

| Datei | Zeilen | Zu prüfende Trennung |
| --- | ---: | --- |
| `app/Http/Controller/LeadMailInboxController.php` | 1.402 | HTTP-Abläufe, Postfachzugriff, Nachrichtenaktionen |
| `app/Http/Controller/LeadController.php` | 1.334 | Eingaben, Speicherung, Verlauf und Nebenwirkungen |
| `app/Http/Controller/SystemAdministrationController.php` | 1.291 | Einzelne Administrations- und Diagnoseabläufe |
| `app/Http/Controller/OfferSettingsController.php` | 1.218 | Katalogverwaltung, Formulare und fachliche Speicherung |
| `app/Http/Controller/OfferController.php` | 1.104 | Angebotsliste, Detaildaten und verbleibende Aktionen |
| `app/Admin/RevenueModule.php` | 1.245 | Interne Pfadauswertung, Umsatzabläufe und Darstellung |
| `app/Views/customers/show.php` | 872 | Fachliche Datenbeschaffung innerhalb der Ansicht |

Diese Größen begründen eine gezielte Prüfung. Große, klar abgegrenzte Dateien müssen nicht allein wegen ihrer Länge geteilt werden.

Messmethode: PHP-Tokenisierung für benannte Funktionen, Laden ausschließlich der Routendeklaration und Auslesen der Router-Registrierungen, physische Zeilenzählung für Dateien. Keine produktiven Requests oder Datenbankabfragen. Der Codegraph war bei der ursprünglichen Bestandsaufnahme nicht verfügbar. Bei 07–12 lieferte er für die vorhandenen globalen Mail-/Microsoft-Helfer keine ausreichenden Treffer; deshalb wurden Aufrufer und Definitionen direkt am Quellcode geprüft. Die Abhängigkeiten unten beruhen auf geprüften Aufrufen und sind vor jedem Paket erneut zu kontrollieren.

## 3. Bereits erreichte Struktur

| Bereich | Erreichter Stand | Verbleibende Grenze |
| --- | --- | --- |
| Routing und Architekturregel | Zentrale Routen mit Zugriffsregeln; keine fachlichen Route-Blöcke mehr im Frontcontroller; Wachstumsschranke vorhanden. | Technische Initialisierung und globale Helfer bleiben im Frontcontroller. |
| Öffentliche Anfrage und Ausschreibungen | Eigene Controller, Services, Datenzugriff und Darstellung; jeweilige globale Fachhelfer entfernt. | Gemeinsame Infrastruktur und punktueller Feinschnitt bestehender Klassen. |
| Angebotsstruktur und Bausteine | Struktur, Prüfung, Kategorien, Sparten, Vorlagen, Instanzen, Nummerierung und Seitenfluss weitgehend in benannten Klassen. | Einzelne Angebots-, Einstellungs- und Anzeigeabhängigkeiten. |
| Angebots-PDF und Logistik | Eigene Daten-, Erzeugungs- und Darstellungsdienste; spezialisierte Logistik-/Fracht-Renderer. | Archivierung, Versand, gemeinsame Formatierung und weitere Integrationshelfer. |
| Angebotskontakte und Textaufbereitung | Benannte Kontakt-, Zahlungsbedingungen-, Textvariablen- und Inhaltsdienste. | Gemeinsame Personen-/Signatur-/Mail-Infrastruktur. |
| Angebotsnotizen und Kommentar-Leads | `OfferNoteService`, `OfferCommentService`, Renderer und Teilview vorhanden. | Bestehende Lead-Schema- und Audit-Integration; lokaler Änderungsstand. |
| Angebotspapierkorb | `OfferTrashService`, `OfferVisibilitySchemaService`, Renderer und Teilviews vorhanden. | Gemeinsamer Statuskatalog und Seitennavigation; lokaler Änderungsstand. |
| Lead, Kunde, Mail, Administration und Umsatz | Viele benannte HTTP-Einstiege und erste Services vorhanden. | Zahlreiche globale Helfer und Abläufe mit gemischten Verantwortlichkeiten. |

„Aus dem Frontcontroller ausgelagert“ bedeutet noch nicht, dass alle gemeinsamen Abhängigkeiten eines gesamten Fachbereichs beseitigt sind.

## 4. Zielstruktur je Ablauf

```mermaid
flowchart TD
    A[HTTP-Anfrage] --> B[Bootstrap und deklarative Route]
    B --> C[Controller: Zugriff, Eingabe, Antwort]
    C --> D[Service: fachlicher Ablauf]
    D --> E[Datenzugriff mit expliziter PDO-Verbindung]
    D --> F[Benannte Mail-, Datei- oder Microsoft-Integration]
    C --> G[Renderer und View mit vorbereiteten Daten]
    G --> H[HTML oder PDF; Browserlogik in Assets]
```

- Bestehende Klassen sinnvoll erweitern; neue Klassen nach fachlicher Aufgabe benennen. Die im Plan genannten neuen Namen sind Vorschläge.
- Services erhalten PDO, Benutzer, Eingabedaten und bei Bedarf Zeit/URL ausdrücklich. Fachlogik liest keine HTTP-Superglobals und beendet keinen Request mit `exit`.
- Datenzugriff darf in einem klar abgegrenzten Service liegen. Ein eigener Repository-Typ wird eingeführt, wenn er eine tatsächliche Datenzugriffsgrenze schafft.
- Renderer und Views erhalten vorbereitete Daten. Fachliche SQL-Abfragen und Schemainitialisierung finden vor der Darstellung statt.
- Fremdsysteme, Audit und Dateispeicherung haben benannte Integrationsgrenzen. Tests können sie kontrolliert ersetzen.
- Bestehende Tabellen, URLs und Rückfallregeln werden je Schnitt erhalten. Beabsichtigte Verhaltensänderungen benötigen einen getrennt beschriebenen Anlass und eigene Regressionen.

### Ergänzung: Pakete 10–12

- **Signaturen:** `UserSignatureService`, `SignatureFieldService`, `SignatureTemplateService` und `UserSignatureRenderer` übernehmen Werte, Regeln und Darstellung. `SignatureSettingsService`, `SignatureM365ProfileService` und `SignatureAdWritebackService` kapseln Speicherung, Import und System-App-Schreibzugriffe; die beiden Signaturcontroller verwenden eigene Views. Angebotsgesellschaften werden über `OfferCompanySignatureService` eingebunden. Die bestehenden Kontakt-/Angebotssignaturen und Mailvorlagen verwenden diese Grundlage.
- **Freigaben:** `OfferApprovalActionService` erhält PDO, Eingaben, Benutzer und die geprüfte Superadmin-Eigenschaft. Daten, Schema, Protokoll und Benachrichtigungen liegen separat; `OfferApprovalPageService` liefert vorbereitete Werte. Entscheidungen werden vor Archivierung/Benachrichtigung festgeschrieben. `OfferStatusTransitionService` aktualisiert Status und entfernt alte Freigaben gemeinsam in einer Transaktion.
- **Versand:** `OfferMailController` prüft Zugriff/CSRF und erzeugt Antworten. Vorbelegung, Auftrag, Versand, Kopie, Protokoll, Versandfolgen und Außendienstinformation haben eigene Dienste. Ein erfolgreicher Hauptversand wird vor den Folgeaktionen protokolliert. Fehler danach verursachen keinen erneuten Kundenversand; Protokoll-/Verarbeitungsfehler werden zusätzlich angezeigt. Archivierung verwendet die gesendeten PDF-Bytes; der Linkversand erzeugt weiterhin einen separaten PDF-Archivstand.
- **Originalmails:** `OfferSourceMailStorageService` verwendet den Projektstamm, expliziten Akteur, eindeutige Dateinamen und exklusives Anlegen. MIME und SHA-256 bleiben unverändert; die Dokument-ID wird anhand der gespeicherten Datei ermittelt und ist unabhängig von Audit-Inserts. Fehlgeschlagene Datenbankeinträge entfernen nur die neu angelegte Datei.
- **Kontrollwerte:** 46 globale Funktionen / 926 Funktionszeilen entfernt. Der Frontcontroller sinkt von 11.059 auf 9.391 Zeilen, einschließlich Bereinigung überzähliger Leerzeilen, und von 483 auf 437 benannte Funktionen. Routen und Übergangs-Handler bleiben mengenmäßig unverändert. Sieben neue Tests; 317 Testdateien, Syntax, Klassenimporte und Architekturprüfung erfolgreich.
- **Verbleibende Grenzen:** Portal-URL und Reminderplanung bleiben für 13–14, Lead-Erzeugung und -Schema für 15, Kontakt-/Vorlagendaten und allgemeine Einstellungskonfiguration für spätere Pakete bestehen. Diese Integrationsgrenzen werden im Versand über austauschbare Abhängigkeiten angesprochen. Tests nutzen SQLite und kontrollierte Transport-/Graph-/PDF-Grenzen; keine echten Mails, kein produktiver Microsoft-/MySQL-Test und kein Deployment.

## 5. Reihenfolge der Arbeitspakete

Die Pakete **01–09 sind lokal umgesetzt und geprüft**, die Pakete **10–25 sind offen**. Die Nummern geben die empfohlene Bearbeitungsreihenfolge an. Ein Paket der Größe **L** wird vor der Umsetzung in mehrere einzeln prüfbare Schnitte aufgeteilt. **M** bezeichnet einen überschaubaren Fachbereich mit mehreren Aufrufern. Die Größen sind relative Planungshinweise, keine Tages- oder Terminzusagen.

### A. Angebotsgrundlagen abschließen

| Nr. | Arbeitspaket und konkreter Bestand | Ergebnis / Abhängigkeiten | Umfang |
| --- | --- | --- | --- |
| 01 | Statuskatalog: `wenzel_offer_status_defaults`, `wenzel_offer_status_key`, `wenzel_ensure_offer_statuses_seeded`, `wenzel_offer_status_options`, `wenzel_offer_status_is_edit_locked`, `offer_status_label`. | `OfferStatusService`, `OfferStatusSchemaService`, `OfferStatusRenderer`; Statuswerte einmal vor der Ansicht auflösen. Grundlage für Freigabe, Portal und Reminder. | M |
| 02 | Ablehnungsgründe: `wenzel_offer_rejection_schema_ensure`, `wenzel_offer_rejection_reasons` und zugehörige Katalogspeicherung im Einstellungscontroller. | Eigener Katalog-/Schemadienst; vorbereitete Auswahl für Angebotsansicht und Statusaktion. Baut auf 01 auf. | M |
| 03 | Bearbeitungssperren nach Versand: `wenzel_offer_sent_edit_*`, `wenzel_offer_edit_*`, Freischaltung, Warnungen und Bausteinsperre. | `OfferEditGuard` fachlich vervollständigen; Freischaltung, Benutzer und Audit explizit koordinieren; Warnungen in Views. Statuskatalog aus 01 verwenden. | M |
| 04 | Angebotsnummern, Versionen und Duplikate: `reserve_offer_number`, Nummernvorschau/-formatierung, `wenzel_offer_version_base_number`, `wenzel_offer_clone_as_version`. | Zuerst Nummernvergabe, danach Kopiervorgang auslagern; vorhandene Einstellungen nutzen. Transaktionen, Sperren, Versionsfamilien und kopierte Snapshots gezielt prüfen. | L |
| 05 | PDF-Archiv und Dokumentauslieferung: `wenzel_offer_archive_pdf_snapshot`, Archivabfragen/-zählung, PDF-Binärbeschaffung für Mail und `wenzel_pdf_stream_clean`. | Bestehende PDF-/Dokumentdienste um klare Archiv- und Response-Grenzen ergänzen. Dateipfade, Angebotszuordnung, Dateinamen und Binärausgabe bewahren. | M |
| 06 | Übrige Angebotshelfer: Kooperationen, Spot-Disponenten, Fracht-/Lademittelkatalogreste und JSON-Preisanpassungen. | Jeweils eigener kleiner Schnitt in vorhandene Fachservices; Kooperationen verwenden die Nummernvergabe aus 04. Keine Sammelklasse für fachfremde Helfer. | L |

### B. Gemeinsame Kommunikation entkoppeln

| Nr. | Arbeitspaket und konkreter Bestand | Ergebnis / Abhängigkeiten | Umfang |
| --- | --- | --- | --- |
| 07 | Mailvorlagen und Text/HTML: `wenzel_offer_mail_template_*`, `wenzel_editorjs_*`, Systemmail- und Lead-Mailvorlagen. | Vorlagendaten, Ersetzung und Darstellung trennen. Bereits vorhandene Textdienste wiederverwenden; Editor.js-Altdaten, Entities, Zeilenumbrüche und Umlaute sichern. | L |
| 08 | Microsoft-Verbindungen: `wenzel_m365_*`, Graph-Requests, Tokenablage, Postfächer, Auswahl und Absenderkontext. | In Graph-Client, Token-/Verbindungsdienst und Postfachdienst schneiden. Persönliche, gemeinsame und Systemverbindungen ausdrücklich unterscheiden. Bestehende Verschlüsselung und Berechtigungen erhalten. | L |
| 09 | Mailtransport: MIME-Aufbau, Adresslisten, SMTP, Graph-Versand und Text-/PDF-/Anhangsversand. | Austauschbare Transportdienste mit kontrollierten Testadaptern. Graph nutzt 08; Vorlagen aus 07 liefern Inhalte. Empfänger, CC/BCC, Reply-To und Anhänge prüfen. | L |
| 10 | Zentrale Benutzersignaturen: `wenzel_signature_*`, Benutzerdaten, Vorlagen und AD-Rückschreiben. | Zuerst lokale Werte und Darstellung, danach Microsoft-Profilimport/-Rückschreiben. Vorhandene Angebots-Signaturdarstellung integrieren; 07–09 wiederverwenden. | L |

### C. Angebotsabläufe vollständig zusammensetzen

| Nr. | Arbeitspaket und konkreter Bestand | Ergebnis / Abhängigkeiten | Umfang |
| --- | --- | --- | --- |
| 11 | Freigaben und Statuswechsel: `wenzel_offer_approval_*`, `OfferApprovalPageService`, `OfferLifecycleActionService::updateStatus`. | Daten/Schema, Entscheidung und Benachrichtigung getrennt auslagern; Controller koordiniert. Verwendet 01–03 und 07–10, für Archivierung 05. | L |
| 12 | Angebotsversand: `OfferMailPageService`, `OfferMailSendService`, Versandprotokoll und Quellmailablage. | Vorbelegung, Versandauftrag, Archivierung und Versandfolgen trennen. Freigabe aus 11, Archiv aus 05 und Transport aus 09 verwenden. | L |
| 13 | Kundenportal und Downloadverfolgung: `wenzel_offer_public_token`, `wenzel_offer_by_public_token`, `wenzel_offer_portal_*`, öffentliche PDF-Zugriffe. | Bestehenden `OfferPublicPortalService` vervollständigen; Token-/Datenzugriff, Kundenaktion und Darstellung trennen. 01, 05, 09 und 11–12 sind gemeinsame Grundlagen. | L |
| 14 | Reminder und automatische Ablehnung alter Tagespreisangebote: Planung, Fälligkeit, Versand, Diagnose und `wenzel_auto_reject_stale_daily_price_offers`. | Erst reine Termin-/Statusregeln, dann Speicherung und Verarbeitung, danach Diagnoseansicht. Abhängig von 01–02 und Versand-/Portalereignissen aus 12–13. | L |

### D. Leads und Kalender

| Nr. | Arbeitspaket und konkreter Bestand | Ergebnis / Abhängigkeiten | Umfang |
| --- | --- | --- | --- |
| 15 | Lead-Grundlagen: `wenzel_leads_schema_ensure`, Typen/Status, Verlauf, Kommentare, Dokumente und Lead-PDF. | Katalog, Speicherung, Dokumentzugriff und Darstellung schrittweise in vorhandene `Lead*`-Dienste überführen. Auch die Integration der Angebotskommentare umstellen. | L |
| 16 | Mail zu Lead / WeMail: Import, Kundenzuordnung, Entwurf, Anhänge und Nachrichtenaktionen in den bestehenden Lead-Mail-Diensten/-Controllern. | Fachliche Mailaktionen vom HTTP-Einstieg trennen; 07–10 und 15 verwenden. Quellreferenzen und bestehende Idempotenz beim Import prüfen. | L |
| 17 | Kalender: `wenzel_lead_calendar_*`, Teilnehmer, Wiedervorlagen, Delta-Abgleich, Webhooks und Synchronisierung. | In Termin-/Teilnehmerdaten, Zuordnung, Graph-Synchronisierung und Webhook-/Cron-Ablauf teilen. Verwendet 08 und 15; Zeitzonen, Konflikte und Wiederholungsläufe explizit testen. | L |

### E. Kunden, Werkzeuge und Administration

| Nr. | Arbeitspaket und konkreter Bestand | Ergebnis / Abhängigkeiten | Umfang |
| --- | --- | --- | --- |
| 18 | Kunden-/Kontaktstamm: Hierarchien, Niederlassungen, externe Nummern, Telefonnummernsuche, Kundennummern und öffentliche Anfragezugangscodes. | Bestehende Kundenservices vervollständigen; Daten aus `customers/show.php` und Formularen herausziehen. Verschlüsselte Zugangscodes als eigener Teilschnitt; Mailabhängigkeiten aus B nutzen. | L |
| 19 | UID/VAT: `customer_vat_*`, `customer_vies_*`, `customer_hmrc_*`, Vergleich, Speicherung und Bericht. | Normalisierung, VIES-/HMRC-Adapter, Prüfergebnis und Bericht trennen; vorhandene VAT-Dienste nutzen. Auch Monatsbericht/Importaufrufer umstellen. | L |
| 20 | Dashboard und Werkzeuge: Begrüßungen, Referenzdaten, Entfernungs-/Adresssuche, Regionen und Zeitfenster. | Vorhandene Dashboard-/RouteDistance-Services vervollständigen; UI-Ausgaben in Views/Assets. Caches, Ausfälle externer Quellen und Formatierung erhalten. | L |
| 21 | Anmeldung und Benutzerverwaltung: Microsoft-Login, Einladungen, Gerätebindung, Profil, Rollen, Neuzuordnung und Impersonation. | Entsprechende Übergangs-Handler durch benannte Abläufe ersetzen; vorhandene Auth-Klassen und Verbindungsschicht aus 08 nutzen. Jede sicherheitsrelevante Route einzeln abnehmen. | L |
| 22 | Verbleibende Übergangs-Handler: Hilfe, Verbesserungsvorschläge, Systemdiagnose, BMD-/MSSQL-Prozesse, Kundenvergleich und Monatsbericht. | Je Handler benannte Zuständigkeit, Zugriff, Eingabe und Ausgabe; 18–19 für Kunden-/VAT-Abläufe verwenden. Die vollständige Restliste steht unten. | L |
| 23 | Umsatz, Berichte und große Bestandsklassen: insbesondere `RevenueModule`, `RevenueService`, Importanalyse und Newsletter. | Vorhandene interne Pfadauswertung, Fachoperationen und Ausgabe je Anwendungsfall trennen. Umfang nach konkreter Verantwortungsvermischung bestimmen; Import- und Versanddienste wiederverwenden. | L |

### F. Gemeinsame Infrastruktur und Abschluss

| Nr. | Arbeitspaket und konkreter Bestand | Ergebnis / Abhängigkeiten | Umfang |
| --- | --- | --- | --- |
| 24 | Gemeinsame Einstellungen, Metadaten, UI und Laufzeit: `offer_setting*`, `design_setting_value`, `db_*`, Listenfilter/-rücksprünge, Pagination, Branding, Upload-/QR-/Formathelfer und Cronstatus. | Kleine benannte Dienste nach Zuständigkeit; verbindungsbezogene Metadatenprüfung. Fachliche Schemainitialisierung bleibt beim jeweiligen Modul; spätere Überführung in Migrationen getrennt planen. | L |
| 25 | Abschlussprüfung und Frontcontroller: verbleibende Funktionen, globale Initialisierungsblöcke, Übergangsaufrufe und historische Wrapper. | Alle Restfunktionen zuordnen oder nach Referenzprüfung entfernen; `RouteHandlerService` nach Entfernen seines letzten Aufrufers beseitigen. Frontcontroller auf Bootstrap, Sicherheit, Routing und Fehlerantwort begrenzen. | L |

Die Infrastruktur aus 24 wird bei konkretem Bedarf bereits zusammen mit einem früheren Paket herausgelöst. Dadurch werden keine neuen globalen Helfer nötig. Ebenso gehört die Bereinigung des betroffenen Controllers und seiner Views immer zum jeweiligen Paket; 25 ist die abschließende Kontrolle auf übersehene Reste.

Bestehende Integrationsabhängigkeiten dürfen während der Migration ausdrücklich benannt bleiben. Ein Paket gilt erst dann als umgesetzt, wenn seine eigene Fachlogik ausgelagert und alle eigenen Aufrufer umgestellt sind. Es wird kein allgemeiner `LegacyHelperService` eingeführt.

## 6. Pakete 01–03: lokal umgesetzt und geprüft

| Schritt | Lieferumfang | Abnahme |
| --- | --- | --- |
| **01 – Statuskatalog** | Sechs globale Helfer durch `OfferStatusService`, `OfferStatusSchemaService` und `OfferStatusRenderer` ersetzen. Statusanzeige in Angeboten, Papierkorb, Kundenansicht und Dashboard vorbereiten; übrige Aufrufer einschließlich Reminder/Portal/Download und Einstellungen umstellen. | Deutsche Altschlüssel, Umlaute, unbekannte/inaktive Statuswerte, fehlende/leere Tabellen, Reihenfolge, Badges und Sperrentscheidung. Vorher/Nachher-Vergleich und keine Statusabfragen in den betroffenen Views. |
| **02 – Ablehnungsgründe** | Schema und Auswahl in eigene Dienste, Speichern des Katalogs aus dem Einstellungscontroller auslagern; Angebotsansicht erhält vorbereitete Gründe. | Aktive/inaktive Gründe, Standardbefüllung, bestehende Angebotsreferenzen, ungültige Auswahl, Unicode und Fehlerfälle; Rechte/CSRF der Verwaltung. |
| **03 – Bearbeitungssperren** | Statussperre und Sperre nach Kundenversand getrennt modellieren; bestehende Freischaltung, Audit und Warnungen in benannten Ablauf/Renderer integrieren. | Entwurf/Prüfung/angenommen/versendet, erste und erneute Zustellung, Freischaltzeitpunkt, unerlaubte Aktionen, Wiederholung und unveränderte Formularziele. |

**Historischer Anschluss nach 01–03: Paket 04** wurde anschließend in Nummernvergabe sowie Versionen und Duplikate geteilt und ist inzwischen umgesetzt. Jedes Umsetzungspaket erhält einen eigenen prüfbaren Lieferumfang und einen dokumentierten Auslieferungsstand.

### Ergänzung: Pakete 04–06

- **Nummern und Kopien:** `OfferNumberService`, `OfferSettingStore` und `OfferCloneService` übernehmen die bisherigen Regeln. Reservierungen und Kopien schließen ausschließlich selbst gestartete Transaktionen; Versionsfamilien bleiben gesperrt und verwenden eindeutige PDO-Platzhalter. Der Kopierumfang bleibt auf die bisherigen Angebotsfelder, Kundenkontaktzuordnungen und Baustein-/JSON-Snapshots begrenzt.
- **PDF:** `OfferPdfAttachmentService` beschafft Angebotsdaten und erzeugt Binärdaten über die vorhandene PDF-Pipeline. `OfferPdfArchiveService` speichert, zählt, lädt und prüft Archive. `PdfResponse` trennt Header/Binärausgabe von Datenzugriff. Der beim Auslagern gefundene Archivdownload-Pfadfehler wurde korrigiert: relative Speicherpfade werden gegen das Projektverzeichnis statt gegen `app/` aufgelöst.
- **Kooperationen:** Eigene Schema-, Nummern-, Vorlagen-, Vereinbarungs- und PDF-Dienste; `OfferController` koordiniert Erstellung, PDF, Löschen und Liste. Katalog-, Vorschau- und Disponentenwerte werden vor den betroffenen Views vorbereitet; der Spot-Renderer erhält Lademittelwerte als Parameter.
- **Kleine Dienste:** `OfferSpotDispatcherService` mit verbindungsbezogener Schemainitialisierung, `FreightPalletSchemaService`, `FreightLoadingTypeService`, die ergänzten Fracht-/Lademitteldienste und `PriceAdjustmentService` ersetzen die übrigen Helfer. Die tatsächlichen JSON-Preisregeln einschließlich historischer Zahlenformatierung bleiben gleich.
- **Gemeinsame Grenze:** `DatabaseSchema` liest Metadaten ausschließlich über die übergebene PDO-Verbindung. Der benötigte Einstellungs-Upsert ist bereits aus Paket 24 vorgezogen; weitere globale Einstellungen, Branding, Audit, Kunden-Nummernkreise und die vorhandene PDF-Pipeline bleiben benannte Integrationsabhängigkeiten der nächsten Schnitte.
- **Abnahme:** Zehn neue Testdateien, angepasste Bestands-/Strukturtests und direkte Vergleiche von Nummernformaten, Kopien, JSON-Preisen, Beladungsarten und Unterschriften. Lokal mit SQLite/angepasster MySQL-Syntax und isolierten HTTP-/PDF-Integrationsgrenzen; kein Live-MySQL-Test, keine produktive PDF-/Browserabnahme und kein Deployment.

### Ergänzung: Pakete 07–09

- **07 – Vorlagen:** `OfferMailTemplateDataService` und `LeadMailTemplateDataService` bereiten Werte vor; `MailEditorService` ersetzt Platzhalter strukturell und verarbeitet Altformate. Systemrahmen, Schriftgrößen, Badges und Mailsignatur sind getrennt. Die Renderer erhalten vorbereitete Inhalte; Vorschauen entstehen vor den Einstellungsviews. `MailTemplateSettingsService` übernimmt Katalog, Speicherung und die bereits vorhandene getrennte Empfängervalidierung für Anfragen/Bestellungen.
- **08 – Microsoft:** Verbindungs-/Schema-/Token-, Profil-, Postfach-, Auswahl-, Ordner- und Absenderdienste erhalten die PDO-Verbindung und Benutzer-ID ausdrücklich. `M365TokenCipher` bewahrt das bestehende Format und die Schlüsselableitung. Persönliche, gemeinsame und Systemmail-Verbindungen bleiben getrennt. `GraphClient` verwendet `GraphHttpTransport`; der cURL-Adapter erhält Verbindungspooling, parallele GETs, Rohdaten und Fehlerantworten. Der Kalender-Cron übergibt sein Zeitbudget an den Client. OAuth-Request/State/Redirect liegen im Controller; Kontoidentität und Speicherung in Diensten.
- **09 – Versand:** `MailDeliveryService` erzeugt `MailMessage` und wählt über `MailTransportFactory` einen `MailTransport`. PHP-mail-, SMTP- und Graph-Adapter sind unabhängig prüfbar. MIME bleibt in `MailMimeBuilder`; SMTP-Socket und Protokollablauf sind getrennt. Alle Empfängerarten, Reply-To, Dateianhänge, Inline-CIDs, TLS, Fehler und Sent-Items sind abgedeckt.
- **Gezielte Korrekturen:** Die neu gespeicherte Microsoft-Verbindung wird über ihre Benutzer-/Tenant-/Microsoft-ID statt über eine durch Audit veränderbare letzte Insert-ID ermittelt. Angebots- und Signaturvorlagen ersetzen Editor.js-Platzhalter strukturell, damit Anführungszeichen im Firmennamen das JSON nicht beschädigen. Der gemeinsame SMTP-Ablauf dedupliziert die Empfänger auch über To/CC/BCC und schreibt unvollständig übertragene Socket-Daten vollständig nach.
- **Gemeinsame Grundlage:** Zwei Einstellungshelfer aus Paket 24 sind zusätzlich in `OfferSettingStore` überführt; alle Aufrufer verwenden dessen explizite PDO-Schreibgrenze. Globale Einstellungsleser, Kunden-Schlüsselableitung, zentrale Signatur-/Kontaktwerte, Lead-Katalog und Kalender-Schema bleiben benannte Abhängigkeiten für 10, 15, 17, 18 und 24. Der Ordnerdienst behält seinen bisherigen Sitzungscache von 90 Sekunden.
- **Abnahme:** 124 globale Definitionen entfernt (30 aus 07, 67 aus 08, 25 aus 09 und zwei gemeinsame Einstellungshelfer). Sieben neue Verhaltenstests; alle 310 Testdateien, Syntax-, Klassenimport- und Architekturprüfung bestehen. 130 Vorher/Nachher-Vergleiche sowie Vergleiche beider Verbindungs-/Postfachtabellen. SQLite mit angepasster MySQL-Syntax und kontrollierte HTTP-/SMTP-/PHP-mail-Adapter; keine echten Mails, keine Live-Microsoft-/MySQL-Abnahme und kein Deployment.

## 7. Restliste der Übergangs-Handler

Alle 26 Dateien liegen unter `app/Services/RouteHandlers/`. Beim Entfernen auch `RouteHandlerService::HANDLERS`, Controller-Aufrufer und Architektur-Schranke anpassen.

| Zuständigkeit | Handler |
| --- | --- |
| Anmeldung / Sitzung / Geräte | `microsoft-login-start`, `microsoft-login-callback`, `two-factor-redirect`, `logout`, `login-invite`, `device-pairing` |
| Benutzer / Rollen / Profil | `profile-microsoft-photo`, `profile`, `users-invite`, `users-reassign-records`, `users-edit`, `roles-edit` |
| System / Impersonation | `debug-mode`, `build-check`, `impersonate`, `impersonate-stop` |
| Hilfe | `help-context`, `help-asset`, `help-article`, `help` |
| Verbesserungsvorschläge | `improvement-suggestion-create`, `improvement-suggestion-screenshot` |
| Kunden / VAT / Importe | `address0-bmd-import-process`, `customer-data-compare`, `mssql-contacts-queue-worker`, `monthly-vat-report` |

Die vier alten Helfer zur physischen Angebotslöschung sind zusätzliche Bereinigungskandidaten: `wenzel_offer_delete_related_table`, `wenzel_offer_delete_collect_document_files`, `wenzel_offer_delete_unlink_files`, `wenzel_offer_delete`. Die bisherige Aufrufprüfung fand keine Verwendung außerhalb dieser Gruppe. Vor einer Entfernung auch CLI-Skripte, dynamische Aufrufe und betriebliche Einstiegspunkte prüfen. Ihre Entfernung erfordert keine Löschung von Angebotsdaten.

## 8. Abnahme jedes einzelnen Pakets

1. **Bestand sichern:** aktuelle lokale Änderungen berücksichtigen; Aufrufer, benötigte Tabellen, Dateipfade, Seiteneffekte und bestehende Fehler-/Rückfallregeln erfassen.
2. **Verhalten prüfen:** aussagekräftige Regressionen für den konkreten Ablauf, insbesondere UTF-8/Editor.js, Berechtigung, CSRF, Datensatzzuordnung, Idempotenz und Fehlerfälle. Keine produktiven Mail- oder Kalenderaktionen in automatischen Tests.
3. **Schnitt umsetzen:** Fachlogik und Datenzugriff auslagern, Darstellung vorbereiten, alle eigenen Aufrufer einschließlich CLI/Cron umstellen. Keine neue Fachlogik im Frontcontroller oder in Übergangs-Handlern.
4. **Technisch prüfen:** PHP-Syntax der betroffenen Dateien, `php tools/check-class-imports.php`, `php tests/monolith_growth_guard_test.php`, passende Fachtests und zum Paketabschluss die vollständige Regressionssuite. Routenänderungen zusätzlich mit `tests/legacy_route_permission_lint_test.php` prüfen.
5. **Integration passend zum Risiko prüfen:** MySQL für DDL, Sperren und Transaktionen; echte PDF-Erzeugung für Dokumentpakete; isolierte SMTP-/Graph-Adapter für Versand; Browserprüfung bei veränderter UI. SQLite-Regressionsprüfungen allein belegen kein produktives MySQL-/Microsoft-Verhalten.
6. **Übergabe fertigstellen:** Architektur-Schranke nachziehen, betroffene `_manual/`-Kapitel und `_manual/CHANGELOG.md` pflegen; gemeinsam auszuliefernde Dateien, eventuelle Migrationen und Rückfallverfahren benennen.

Bei Layoutänderungen gelten die bestehenden [Grafik- und Designregeln](grafik-und-designregeln.md); HTML und PDF werden gegen die vorhandene Darstellung geprüft. Die bereits aufgetretenen Umlaut-, Editor.js- und PDF-500-Fehler sind feste Regressionsthemen.

Schemaänderungen und Datenmigrationen werden nicht beiläufig in eine Codeauslagerung aufgenommen. Bestehende Schema-Kompatibilität bleibt zunächst im jeweiligen Schema-Service. DDL-Reihenfolge und implizite MySQL-Commits sind bei Schreibtransaktionen zu berücksichtigen.

## 9. Fortschritt und Auslieferung

Für jedes umgesetzte Paket diesen Plan um einen Eintrag ergänzen:

| Paket | Zustand | Entfernte Altlogik | Validierung | Auslieferung |
| --- | --- | --- | --- | --- |
| 01 – Statuskatalog | Lokal geprüft | Sechs globale Funktionen; Katalogspeicherung ausgelagert; vorbereitete Statusanzeigen | Katalog-/Workflowtests, Status-/Badge-Vergleiche; Gesamtsuite 292 erfolgreich | Noch nicht deployt |
| 02 – Ablehnungsgründe | Lokal geprüft | Zwei globale Funktionen; Auswahl und Katalogspeicherung ausgelagert | Teil-Schemata, aktive Gründe, historische Angebotsreferenzen, echte Verwaltungs-/Statusrouten | Noch nicht deployt |
| 03 – Bearbeitungssperren | Lokal geprüft | 15 globale Funktionen; Fachregeln, HTTP-Freischaltung und Darstellung getrennt | Sperr-/Audit-/Fehlerregressionen, echte Bearbeitungsroute und Vorher/Nachher-Vergleiche | Noch nicht deployt |
| 04 – Nummern, Versionen und Duplikate | Lokal geprüft | Acht globale Funktionen einschließlich des gemeinsam genutzten Einstellungs-Upserts; Nummernvorschauen vor Views, Kopiervorgang mit explizitem Akteur | Nummernkollisionen, Transaktionsbesitz/Rollback, Versionsfamilien, Kontakt-/Bausteinsnapshots, HTTP-Zugriff und Vorher/Nachher-Vergleiche | Noch nicht deployt |
| 05 – PDF-Archiv und Auslieferung | Lokal geprüft | Sieben globale Funktionen; Archiv- und Anhangsdienste, Controller für Downloads, `PdfResponse` | Append-only-Dateien, Angebotszuordnung, SHA-256, Pfad-/Symlinkgrenzen, fehlende Migrationen, Fehlerbereinigung und unveränderte Binärantwort | Noch nicht deployt |
| 06 – Kooperationen und übrige Angebotshelfer | Lokal geprüft | 29 globale Funktionen; getrennte Kooperations-, Spot-Disponenten-, Lademittel-/Beladungs- und Preisdienste | Einmalige Vereinbarung je Angebot, Vorlagen/Unterschriften, Annahmeprüfung, Formular-/Löschrouten, Disponenten-Rückfallregeln, Kataloge und JSON-Preise; Gesamtsuite 302 erfolgreich | Noch nicht deployt |
| 07 – Mailvorlagen und Text/HTML | Lokal geprüft | 30 globale Funktionen; Vorlagendaten, Ersetzung, Darstellung und Einstellungen getrennt | Editor.js/Altformate, Umlaute, Anführungszeichen, Signaturzeilen, Rahmen/Badges und Empfängervalidierung | Noch nicht deployt |
| 08 – Microsoft-Verbindungen | Lokal geprüft | 67 globale Funktionen und zwei gemeinsame Einstellungshelfer; Graph-/Token-/Postfachdienste und OAuth-Controller | Eigentümer-/Scopegrenzen, Token-Refresh, Legacy-Übernahme, Profilfreigabe, Kontoidentität, Auswahl/Cache und HTTP-Zugriff | Noch nicht deployt |
| 09 – Mailtransport | Lokal geprüft | 25 globale Funktionen; gemeinsame Nachricht und austauschbare Transport-/Socketadapter | SMTP/TLS/Fehler, Graph, PHP mail, CC/BCC/Reply-To, MIME/PDF/Inline; Gesamtsuite 310 erfolgreich | Noch nicht deployt |


| 10 – Zentrale Benutzersignaturen | Lokal geprüft | 30 globale Funktionen; lokale Werte, Feldregeln, HTML-Darstellung, Einstellungen, Profilimport und AD-Writeback getrennt | Umlaute, Editor.js, Logoabmessungen, schreibgeschützte Felder, explizite PDO-Verbindung, AD-Queue und kontrollierte Graph-Antworten | Noch nicht deployt |
| 11 – Freigaben und Statuswechsel | Lokal geprüft | 14 globale Funktionen; Schema, Daten, Entscheidungen, Protokoll und Benachrichtigungen getrennt; Statuswechsel atomar | Alle/Any, inaktive/mehrfach gewählte Kontakte, Wiederholungen, Superadmin, Rollback, Legacy-Einzelfreigabe, Entsperren und HTTP-Zugriff | Noch nicht deployt |
| 12 – Angebotsversand | Lokal geprüft | Zwei globale Funktionen; eigener Mailcontroller, Vorbelegung, Versandauftrag, Protokoll, Kopie, Archiv-/Lead-Folgen, Außendienst und Originalmailablage getrennt | PDF/Link/intern, CC/BCC/Absender, Versand-/Kopier-/Protokollfehler, unveränderte PDF-/MIME-Bytes, Originaldateien; Gesamtsuite 317 erfolgreich | Noch nicht deployt |

Nach jedem Paket messen: Frontcontroller-Zeilen, verbleibende benannte Funktionen, Zahl der Übergangs-Handler und neue beziehungsweise beseitigte globale Abhängigkeiten im bearbeiteten Bereich. Nach jeder Phase zusätzlich prüfen, ob Fachlogik lediglich in große Controller oder Services gewandert ist.

Für einen Deploy müssen neue Klassen/Views und alle umgestellten Aufrufer einschließlich Frontcontroller zusammenpassen. Rückfall auf die vorherige zusammengehörige Anwendungsversion vorbereiten; bei migrationsfreien Extraktionen bleiben die gespeicherten Fachdatensätze bestehen. Eine Auslieferung ist ein eigener, dokumentierter Schritt. Die laufenden, noch nicht eingecheckten lokalen Änderungen dürfen beim Vorbereiten weiterer Pakete nicht verworfen werden.

Die ersten zwölf Pakete sind lokal abgeschlossen. Als Nächstes folgt Paket 13: Kundenportal, danach Reminder und Lead-Grundlagen (14–15). Ein belastbarer Gesamttermin für die restlichen Pakete wird aus weiteren Umsetzungserfahrungen und Integrationsbefunden abgeleitet. Besonders 08, 14, 17, 19 und 21 benötigen eigene Integrationsabnahmen. Neue fachliche Fehler oder Weiterentwicklungen können ein Paket vorziehen; der betroffene Ablauf wird dabei zuerst nach denselben Architekturregeln ausgelagert.

Die Zerlegung ist abgeschlossen, wenn der Frontcontroller nur seinen technischen Einstieg erfüllt, keine Übergangs-Handler mehr benötigt werden und fachliche Abläufe über benannte, getrennt prüfbare Komponenten laufen. Renderer/Views beschaffen keine fachlichen Daten, und Zugriffe auf Datenbank, Benutzerkontext und Fremdsysteme sind an nachvollziehbaren Grenzen gebündelt.
