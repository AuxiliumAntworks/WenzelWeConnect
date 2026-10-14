# Interne Transportanfragen

Unter **Tools → Interne Transportanfrage** oder `/admin/transport-requests/create` erfassen Mitarbeiter eine Anfrage für einen bestehenden Kunden. Auch die Leadübersicht enthält einen entsprechenden Button. Die Kundensuche berücksichtigt Firmenname, Kundennummer und Ort und verwendet die [globale Livesuche im Lead-Stil](31-globale-firmenauswahl.md). Ein separater Suchbutton entfällt; Treffer können auch mit Pfeiltasten und Enter ausgewählt werden. Nach Auswahl stehen die Ansprechpartner dieses Kunden zur Verfügung; die Kundenadresse kann ausdrücklich als Abhol- oder Zustelladresse übernommen werden.

## Bearbeiter und interner Versand

Der Empfänger stammt aus den aktiven Wenzel-Ansprechpartnern und benötigt eine gültige E-Mail sowie genau ein aktives Benutzerkonto. Vorrang hat die hinterlegte Verknüpfung `users.wenzel_contact_id`; ohne explizite Verknüpfung wird eine eindeutige gleiche E-Mail eines noch unverknüpften Benutzers akzeptiert. Inaktive oder mehrdeutige Zuordnungen sind nicht auswählbar. Fehlende Zuordnungen in der Benutzerverwaltung korrigieren. Eine inaktive explizite Verknüpfung wird nicht durch einen anderen Benutzer mit gleicher E-Mail ersetzt.

**Anfrage speichern und intern senden** erstellt einen offenen Lead des Typs Anfrage beim gewählten Kunden. `responsible_user_id` ist der ausgewählte Bearbeiter, `created_by` und `updated_by` bleiben der erfassende Benutzer. Damit erscheint die Anfrage beim Bearbeiter unter „Meine Leads“. Der Empfänger wird zusätzlich als Snapshot in den Lead-Metadaten festgehalten. Keine automatische Anlage eines Angebots.

Die E-Mail geht ausschließlich an den ausgewählten internen Ansprechpartner über den bestehenden System-Mailtransport. Es wird keine Kundenbestätigung und keine automatische Kundenaktivitätsbenachrichtigung versendet. Diese explizite interne Übermittlung verwendet nicht die Präferenz für automatische öffentliche Anfragen. Der Mailversuch steht im bestehenden Lead-Mailprotokoll als `public_request_internal_request`. Bei Versandfehler bleibt der Lead gespeichert; die Bestätigungsseite zeigt eine Warnung und den Link zur Anfrage. Mailtransport/Protokoll prüfen und den bestehenden Lead weiterbearbeiten, statt erneut eine Anfrage anzulegen. Das Formular erzeugt oder übermittelt keine Preise oder verbindliche Bestellung.

## Erfasste Daten

- Kunde, Kunden-Ansprechpartner, Kontakt-E-Mail und Telefon, interner Empfänger.
- Abhol- und Zustelladresse, Länder, Termine, Zeitfenster, Ausstattung, Empfängerart, Telefon und Aviso.
- Außer bei Komplettladung: bis zu 50 Ladungspositionen mit Colli-Anzahl, Lademittel, Gewicht je Colli, Abmessungen, Lademetern, Stapelbarkeit, Gefahrgut, UN-Nummer und Warenbeschreibung. Gesamtgewicht und Volumen werden serverseitig berechnet.
- Komplettladung: Warenbeschreibung verpflichtend, Warenwert optional. Keine Collizahl, Lademittel, Einzelgewichte, Maße oder Ladungspositionen; mitgesendete alte Positionsdaten werden ignoriert. Lead, E-Mail und Detailansicht zeigen keine künstlichen Ladungssummen. Beim Wechsel zu Stückgut/Teilladung stehen die Positionsfelder wieder zur Verfügung.
- Stückgut/Teil- und Komplettladung: Fahrzeug, Anzahl Fahrzeuge, Beladung, Palettentausch und Sonderanforderungen.
- Seefracht: FCL/LCL, Häfen, Containertyp und -anzahl, Transportumfang, Bereitstellung, Vor-/Nachlauf und Besonderheiten.
- Luftfracht: Flughäfen, Service, frachtpflichtiges Gewicht und Sicherheitsanforderungen.
- Schiene/Intermodal: Terminals, Ladeeinheiten und Vor-/Nachlauf.
- Lagerlogistik: Lagerort, Zeitraum, Stellplätze und gewünschte Leistungen; außerdem Sonstiges.
- Referenz, Incoterm mit Ort, Zollabwicklung, Temperaturbereich, Versicherung, Antworttermin, Frequenz, Budget und interne Hinweise.

Nur Felder der gewählten Transportart werden verarbeitet. Alle Zusatzangaben sind in der Anfrage unter Bemerkungen und im Leadtext lesbar, zusätzlich strukturiert in `leads.metadata_json.transport_details` gespeichert. Mehrere Ladungspositionen verwenden die bestehende Tabelle `public_lead_request_load_items`. Das öffentliche Formular `/anfrage` bleibt eigenständig.

## Rechte, Speicherung und Auslieferung

Alle drei neuen Routen (GET/POST Formular, GET Kundensuche/-details) verlangen `customers.view`, `customers.edit` und `offers.mail`. POST prüft CSRF. Eine sitzungsgebundene Formular-ID verhindert bei normaler Wiederholung derselben Übermittlung doppelte Leads und E-Mails. Sie gilt für bis zu 20 zuletzt geöffnete Formulare derselben Sitzung. Abgelaufene Formulare und Validierungsfehler zeigen die erhaltenen Eingaben mit HTTP 422.

Die bestehenden Lead-/Anfragetabellen und deren Schema-Service werden wiederverwendet; keine neue Migration, keine zusätzlichen Secrets oder externen Runtime-URLs. Interne Anfragen verwenden technisch weiterhin `source=public_request`, damit bestehende Formular-Details und Weiterbearbeitung funktionieren. Die Metadaten unterscheiden `request_origin=internal`; Ansicht und Betreff kennzeichnen interne Anfragen entsprechend. Bestehende öffentliche Anfragen behalten ihren Ablauf.

Gemeinsam ausliefern: `InternalTransportRequestController`, Services `InternalTransportRequestFields`, `InternalTransportRequestService`, `InternalTransportRequestContext`, Erweiterungen in `PublicRequestRepository`, `PublicRequestFormatter`, `PublicRequestDetailRenderer`, neue View und Assets `internal-transport-request.js/.css` sowie Routen und Leadnavigation. Keine Bestandsdatenänderung beim Deployment. Lokal implementiert und mit synthetischen Testdaten geprüft; noch nicht produktiv bereitgestellt.

## Regression

`php tests/internal_transport_request_test.php` prüft sämtliche Transportarten, Empfänger-/Kundenzuordnung, Speicherung der Positionen, interne Zuständigkeit, ausschließlich internen Versand, ungültige Eingaben, Versandfehler und Transaktionsrollback.

`php tests/internal_transport_request_controller_test.php` sowie die Varianten `create` und `duplicate` prüfen Rechte, CSRF, Eingabeerhalt und Mehrfachübermittlung. `tests/internal_transport_request_browser_test.js` prüft Kundensuche, Ansprechpartner, Adressübernahme, wechselnde Transportfelder, Ladungspositionen, Formulardaten und Desktop-/Mobilansicht. Sämtliche Tests verwenden synthetische Daten; der Mailtransport ist im Test ersetzt und versendet nichts.

Die allgemeinen öffentlichen Formularregressionen, Importprüfung und Monolith-Wachstumsprüfung bestehen. Der umfassende bestehende Test `router_declarative_permissions_test.php` scheitert unabhängig von den neuen Routen an seiner veralteten Erwartung `OfferController::show` für die bereits auf `OfferReadController::show` umgestellte Angebotsdetailroute. Die drei neuen Routendeklarationen werden im neuen Controllertest separat geprüft.

Länder für Abholung und Zustellung sind per Livesuche nach Name oder Ländercode auswählbar. Die Adressübernahme aktualisiert auch die sichtbare Länderanzeige.
