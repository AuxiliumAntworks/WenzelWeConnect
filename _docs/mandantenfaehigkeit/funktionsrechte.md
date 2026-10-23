# Funktionsrechte für die Mandantenfähigkeit

Stand: 17.09.2026 · Arbeitsgrundlage für Berechtigungsmatrix und Umsetzung.

## Auftrag und Ergebnis

Die Rechtevergabe erfolgt **je konkreter Funktion**, nicht ausschließlich über die Stufen Info/Lesen/Schreiben eines gesamten Moduls. Die Benutzerverwaltung muss beispielsweise „Angebot bearbeiten“, „Link senden“, „PDF senden“, „PDF öffnen“, „PDF herunterladen“, „Kommentieren“ und „Status ändern“ getrennt anbieten. Dasselbe Prinzip gilt für alle anderen Fachbereiche.

Erfasst sind:

- **668 Routenregistrierungen** der Hauptanwendung und des separaten Signaturkontakttools, zusammengefasst zu **463 Controller-Funktionen in 78 technischen Bereichen**.
- **128 statische Formular-Aktionswerte**, die zusätzliche Funktionen innerhalb gemeinsamer Endpunkte sichtbar machen.
- **95 Backend-Fundstellen** direkter Aktionsverzweigungen als ergänzende Gegenprüfung.
- Zusätzliche Funktionen ohne eigene Route: insbesondere **Kundenlink öffnen** und **Bearbeitung versendeter Angebote entsperren**.

Die Zahlen dürfen nicht addiert werden, um eine Anzahl unabhängiger Rechte zu behaupten: Aliasse, Hilfsrouten, Formularansicht/Speichern und Backendzweige überschneiden sich. Der Katalog erfasst den Quellcodebestand; die fachliche Zusammenführung und Durchsetzung jedes Rechts ist ein anschließender Umsetzungsschritt.

| Unterlage | Inhalt |
| --- | --- |
| [Wenzel-Rollenmatrix Angebote](rollenmatrix-angebote-wenzel.md) | 39 Aktionen, bestätigte Standards für fünf Fachrollen und geprüfte Abweichungen; Live-Rollenbestand abgeglichen; Objektzuordnung und Durchsetzung offen |
| [Routen- und Funktionskatalog](funktionsrechte-routen.md) | Sämtliche registrierten Funktionen mit deutscher Bezeichnung, vorgeschlagener Aktionskennung, Zugriffspfaden, aktueller Routerregel und Codebeleg |
| [Formular-Unteraktionen](funktionsrechte-formularaktionen.md) | Zusätzliche Aktionen wie Freigeben, Widerrufen, Wiederherstellen, Importieren und Geräteentzug innerhalb gemeinsamer Formulare; ergänzende Backendzweige |
| [Maschinenlesbarer Katalog](funktionskatalog.json) | Grundlage für späteren Abgleich und die Befüllung eines Rechtekatalogs; keine aktivierten Berechtigungen |
| [Technische Erhebung](funktionsinventar.json) | Unveränderte Routen-/Aktionsbelege mit Quellcodezeilen und Hash der Routendatei |
| [Bestehende Zugriffswege](zugriffswege.md) | Ergänzender Bestand direkter PHP-Einstiegspunkte, öffentlicher Zugänge und technischer Schutzgrenzen |

## Verbindliche Trennung von Datenstufe und Aktionsrecht

**Übergeordnete Regel vom 30.09.2026:** Aktive globale Sysadmins erhalten alle Berechtigungen ohne gesonderte Mitgliedschaft, Delegation, Einzelrechte oder Objektzuordnung; persönliche Verweigerungen schränken diese Rolle nicht ein. Die gemeinsame Live-Autorität `App\Auth\SysadminAccess` gilt auch für SQL-Datenfilter. Technische Betriebsfreigaben, gültige Mandanten-/Objektbezüge und fachliche Ablaufbedingungen bleiben erforderlich. Einzelheiten und Bereitstellung: [Globale Sysadmin-Regel](../../_manual/07-sicherheit-und-notfall.md#globale-sysadmin-regel). Die nachfolgenden Regeln zur rollen- und benutzerbezogenen Rechteauflösung gelten für Benutzer ohne diese globale Autorität.

Eine Erlaubnis setzt den passenden Mandanten-/Objektkontext, einen aktiven Benutzer, eine zulässige Mitgliedschaft oder ausdrücklich vorgesehene Freigabe, das aktivierte Modul und das **konkrete Aktionsrecht** voraus. Bestehende Freigabe-, Status-, Verantwortlichkeits- und Integrationsprüfungen gelten zusätzlich.

- Info/Lesen/Schreiben beschreibt den **Datenumfang**. Schreiben umfasst Info und Lesen innerhalb dieses Umfangs.
- **Schreibrecht allein erlaubt keine zusätzliche Aktion**, insbesondere keinen Versand, Export, Download, Freigabeentscheid, Statuswechsel, Kopiervorgang, Papierkorbzugriff oder administrative Änderung.
- Aktionsrechte werden je Mandant, Bereich und Aktion als **erlaubt / verweigert** aufgelöst. Für eine persönliche Einstellung gibt es zusätzlich **Rollenstandard verwenden**.
- Rollen können für dieselbe Aktion einen erlaubenden Standard liefern. Eine explizite persönliche Ausnahme ersetzt den Rollenstandard für genau diese Aktion; „verweigert“ bleibt eine echte Sperre.
- Keine Rolle eines anderen Mandanten, kein gemeinsames Microsoft-Konto und keine WeCombi-Firmenauswahl erzeugen automatisch ein Aktionsrecht.
- Firmenübergreifende Freigaben benennen Zielmandant, Datenumfang und Aktionen ausdrücklich. Ein Dokumentleserecht darf keine fremden Kalkulationen, Notizen oder Angebote freigeben.
- Technische Hilfsfunktionen (Lookup, Suchtreffer, Vorschau, Fortschritt) werden nicht wahllos als hunderte Benutzercheckboxen angeboten. Sie müssen aber denselben Objekt-/Mandanten- und Funktionsschutz haben wie der zugehörige Arbeitsablauf.
- „Speichern und schließen“ und „Speichern und weiter“ dürfen das gleiche Speicherrecht verwenden. „Abschließen“, „Freigeben“, „Senden“, „Wiederherstellen“ und „Löschen“ sind fachlich andere Aktionen.

Die aktuell lokal implementierten vier Zugriffsstufen sind damit **nur die Datenstufen-Basis**. Für Angebote existiert jetzt ein lokaler Rollenentwurfseditor mit Erlauben/Verweigern/Noch offen. Seine separaten Entwurfstabellen sind nicht an operative Abläufe angeschlossen. Ein separater lokaler Aktionsresolver wertet die bestätigten Ausgangsstandards und persönliche Aktionsausnahmen zusammen mit den Datenstufen aus; Objekt-/Workflowprüfung und operativer Anschluss fehlen noch. Es wurden durch diese Dokumentation keine Rechte vergeben oder produktiven Rollen geändert.

## Angebote: einzeln zu vergebende Funktionen

Die folgenden Kennungen sind vorgeschlagene Zielrechte. Gleichnamige bestehende Permission-Codes sind keine Aussage über bereits erfolgte Umstellung.

| Funktion | Vorgeschlagenes Aktionsrecht | Heutige Bündelung / Codebeleg |
| --- | --- | --- |
| Angebotsliste / Angebot ansehen | `action.offers.view` | `offers.view`; OfferController::index/show |
| Angebot neu anlegen | `action.offers.create` | `offers.edit`; create |
| Angebot bearbeiten | `action.offers.edit` | `offers.edit`; edit |
| Link an Kunden senden | `action.offers.link.send` | `offers.mail`; `TenantOfferPublicLinkController`; Anlage, einmaliger Mandanten-Mailversand und Widerruf operativ |
| PDF an Kunden senden | `action.offers.pdf.send` | `offers.mail`; sendMail |
| Kundenlink öffnen / offenlegen | `action.offers.customer_link.open` | Link in [show.php](../../app/Views/offers/show.php); externe Offenlegung erfolgt nur einmal bei der Anlage unter `action.offers.link.send`; keine erneute Tokenanzeige |
| PDF öffnen | `action.offers.pdf.open` | `offers.view`; pdf |
| PDF herunterladen | `action.offers.pdf.download` | `offers.view`; pdfDownload |
| Kommentare lesen | `action.offers.comments.view` | Teil der Angebotsansicht |
| Kommentar schreiben | `action.offers.comment.create` | `offers.edit`; commentCreate |
| Intern senden | `action.offers.internal.send` | `offers.mail`; mandantenbezogener `TenantOfferInternalDelivery`-Ablauf. Empfänger benötigt aktive Mandantenmitgliedschaft und `action.offers.pdf.open` am Angebot. |
| Neue Version anlegen | `action.offers.version.create` | `offers.edit`; createVersion |
| Duplizieren | `action.offers.duplicate` | `offers.edit`; duplicate |
| In den Papierkorb legen | `action.offers.trash.move` | Router: `offers.view`; hide; nachgelagerte Prüfungen separat beachten |
| Papierkorb ansehen | `action.offers.trash.view` | `offers.view`; trash |
| Aus Papierkorb wiederherstellen | `action.offers.trash.restore` | Router: `offers.view`; restore |
| Status ändern | `action.offers.status.change` | `offers.edit`; statusUpdate; zulässige Übergänge bleiben zusätzlich eingeschränkt |
| Freigabeübersicht öffnen | `action.offers.approval.view` | `offers.edit`; approval |
| Freigabe anfordern | `action.offers.approval.request` | `offers.edit`; approvalRequest |
| Freigeben | `action.offers.approval.approve` | `offers.edit`; approvalApprove; Prüferzuständigkeit bleibt erforderlich |
| Freigabe ablehnen | `action.offers.approval.reject` | `offers.edit`; approvalReject |
| Versendetes Angebot entsperren | `action.offers.sent_edit.unlock` | [OfferEditAccess](../../app/Http/OfferEditAccess.php); zusätzlicher Bestätigungsweg in bestehenden Ansichten |
| Operative Daten / Auftragsnummer ändern | `action.offers.operational_data.edit` | `offers.edit`; operationalDataUpdate |
| Interne Notiz schreiben | `action.offers.notes.create` | `offers.edit`; noteCreate; getrennt vom Kommentar |
| Interne Kundennotiz öffnen | `action.offers.customer_note.view` | `customers.view`; customerInternalNote |
| Dokumente anzeigen | `action.offers.documents.view` | `offers.view`; documents |
| Verknüpfte Dokumente herunterladen | `action.offers.documents.download` | `offers.view`; leadDocumentDownload/sourceMailDownload |
| Verknüpftes Dokument entfernen | `action.offers.documents.remove` | `offers.edit`; relatedDocumentDelete |
| Ursprungsmail zuordnen | `action.offers.source_mail.attach` | `offers.edit`; sourceMailAttach |
| Download-Protokoll ansehen | `action.offers.download_log.view` | `offers.view`; downloadLog |
| PDF-Originalstände anzeigen | `action.offers.archives.view` | `offers.view`; pdfArchives |
| PDF-Originalstand herunterladen | `action.offers.archives.download` | `offers.view`; pdfArchiveDownload |
| Logistik aus anderem Angebot übernehmen | `action.offers.logistics.reuse` | `offers.edit`; reuseLogistics; Quell- und Zielangebot prüfen |
| Standard-Außendienst gesammelt zuordnen | `action.offers.sales_defaults.apply` | `offers.edit`; assignDefaultSalesContacts |
| Kooperationsvereinbarung erstellen | `action.offers.cooperation.create` | `offers.edit`; cooperationCreate |
| Kooperationsvereinbarung öffnen | `action.offers.cooperation.open` | `offers.view`; cooperationPdf |
| Kooperationsvereinbarung löschen | `action.offers.cooperation.delete` | `offers.edit`; cooperationDelete |
| Auswertungen ansehen | `action.offers.analytics.view` | `offers.analytics` und teilweise `offers.view` |
| Auswertungen exportieren | `action.offers.analytics.export` | exportCustomers/exportOffers; künftig getrennt vom Anzeigen |

Die automatischen Nachrichten „Freigabe angefordert“ und „Freigabe erteilt“ erhalten kein eigenes Rollenrecht. Sie übernehmen die wirksamen Rechte am konkreten Angebot, prüfen sie unmittelbar vor dem Transport erneut und beachten zusätzlich die persönlichen Benachrichtigungsschalter. Ein Mailfehler ändert die fachliche Freigabeentscheidung nicht.

Vollständige Pfade und Quellcodebelege stehen im [Routenregister](funktionsrechte-routen.md#angebote). Bausteine, Frachtmatrizen, Kalkulation, Preisanfragen und Katalogpflege sind dort sowie im Unteraktionsregister zusätzlich erfasst.

**PDF öffnen und herunterladen:** Beide Bedienaktionen bekommen getrennte Rechte. Ein im Browser angezeigtes PDF kann technisch trotzdem gespeichert werden; das getrennte Downloadrecht ist eine Anwendungsfunktion, kein Kopierschutz für bereits ausgelieferte Inhalte.

**Kundenlink:** Das interne Offenlegen/Öffnen des Links und der externe Zugriff mit einem Token sind getrennte Sicherheitsgrenzen. Das Sperren des internen Buttons widerruft keinen bereits versandten Link. Erzeugung, Gültigkeit und Widerruf von Freigaben müssen zusätzlich abgesichert werden.

**Ungewissen PDF-Versand klären:** Diese administrative Nachweisfunktion gehört nicht zu den 39 fachlichen Angebotsaktionen. Sie benötigt weiterhin `action.offers.pdf.send`, den konkreten Angebotszugriff und zusätzlich den getrennt vergebbaren Mandanten-Scope `offers.delivery.reconcile` auf Stufe 3. Es gibt keine automatische Rollenfreigabe. Eine Klärung sendet keine E-Mail; sie bestätigt nach externer Prüfung entweder den Versand und erzeugt den Versandarchivstand oder bestätigt den Fehlschlag und gibt einen neuen manuellen Versuch frei.

## Funktionsumfang der weiteren Bereiche

Jeder durch Semikolon getrennte Eintrag ist fachlich gesondert zu beurteilen. Der verlinkte Katalog enthält die einzelnen technischen Funktionen und Unteraktionen; übergreifende Sammelrechte dürfen daraus nicht ungeprüft abgeleitet werden.

| Fachbereich | Zu erfassende getrennte Funktionen |
| --- | --- |
| Angebotsbausteine / Kalkulation | Baustein hinzufügen; bearbeiten; Vorlage laden; Gruppe übernehmen; Standardbausteine ergänzen; verschieben; neu nummerieren; entfernen; alle entfernen; einzeln abschließen; alle abschließen; Frachtprüfung ausführen; Baustein aktivieren |
| Angebots-Frachtmatrix | Matrix einsetzen; importieren; Importvorschau; Preise bearbeiten; Preise umrechnen; Zone anpassen; Frachtassistent anwenden; Zeile hinzufügen; Zeilen sortieren; neu nummerieren; Matrix kopieren; löschen; Vorlage herunterladen |
| Preisanfragen | Liste/Detail ansehen; erstellen; bearbeiten; beantworten; ablehnen; entsperren; löschen; in Tagespreis übernehmen; Kunden-/Zielsuche mit berechtigtem Datenumfang |
| Kunden | Liste/Detail ansehen; suchen; neu anlegen; Stammdaten bearbeiten; exportieren; UID prüfen; Adressdubletten bearbeiten; Kunden-Ansprechpartnerstandards ändern; Preisliste erzeugen; aktivieren; Formularpreisliste konfigurieren; Kundenzugang erstellen; ändern; Anlageprotokoll ansehen; kundenbezogene Angebotsauswertung ansehen |
| Kundenadressen | Anzeigen; suchen; anlegen/bearbeiten; löschen; Adresskarte zuordnen; Zuordnung entfernen |
| Kundenkontakte | Anzeigen; suchen; anlegen/bearbeiten; löschen; Vorstellung senden; einzelnen Kontakt synchronisieren; alle Kontakte synchronisieren; Warteschlange manuell verarbeiten; Synchronisationsstatus ansehen |
| Kundendokumente | Liste/Detail ansehen; hochladen; bearbeiten; Version wiederherstellen; Originaldatei herunterladen; PDF öffnen; interne Prüfung anfordern; freigeben; ablehnen; öffentlich freigeben; Freigabe widerrufen; intern senden; Portal und öffentlicher Download separat absichern |
| Kundenabgleich / Import | Datei hochladen; Felder zuordnen; analysieren; Vergleich prüfen; Verarbeitung starten; Ergebnisse übernehmen; Fortschritt ansehen; Ergebnis herunterladen; Kunden-/Adressdaten zwischen Systemen vergleichen |
| Leads | Liste/Detail/Kalender ansehen; anlegen; bearbeiten; löschen; Aktivität/Verlaufseintrag erstellen; Kunde/Kontakt nachschlagen; Vorgänge verknüpfen; Adresskarte zuordnen/entfernen |
| Lead-Dokumente | Hochladen; herunterladen; löschen; Lead-PDF öffnen; Sammel-PDF mit Dokumenten öffnen |
| Lead-Kommunikation | Externe Mail vorbereiten; Entwurf speichern; Test senden; extern senden; intern senden; E-Mail-Import ansehen; E-Mail importieren |
| Termine / Outlook | Einzeltermin synchronisieren; alle synchronisieren; Änderungen einzeln/gesammelt übernehmen; Outlook-Termin neu erzeugen; Termine erneut abgleichen; automatische Webhook-/Cron-Verarbeitung separat absichern |
| WeMail / Posteingang | Posteingang öffnen; Nachricht/Anhang öffnen; E-Mail verfassen; versenden; verschieben; löschen; erledigt markieren beziehungsweise Erledigt-Ordner anlegen; Anhänge zuordnen; Nachricht als Vorgang übernehmen; Zuordnungsziele suchen; Outlook-Eingang aktualisieren; Eintrag bearbeiten; ignorieren |
| Postfächer / Microsoft | Verbindung herstellen; trennen; Postfach hinzufügen; entfernen; ändern; Standardpostfach wählen; Standardabsender wählen. Tatsächliche Microsoft-Sende-/Postfachberechtigungen bleiben zusätzlich erforderlich |
| Ausschreibungen | Liste/Detail ansehen; anlegen; bearbeiten; löschen; Freigabeansicht öffnen; Freigabe senden; Kundenlink zum genehmigten Paket anlegen; Linkhistorie ansehen; Kundenlink begründet widerrufen; Zugangsdaten offenlegen; Anfrage erstellen; ändern; erneut senden; löschen; Anfrageergebnis erfassen; Nachricht senden; Anfragedokumente ändern; Erinnerung speichern; löschen |
| Ausschreibungsdokumente | Hochladen; im Portal hochladen; einzeln herunterladen; Gruppe herunterladen; löschen; Nachrichtenanhang herunterladen; Ergebnisdokument-Versand vorbereiten; Ergebnisdokumente versenden |
| Ausschreibungsnotizen | Erstellen; bearbeiten; aktualisieren; löschen; Notizbild hochladen; Notizbild anzeigen. Keine automatische Mitfreigabe bei fremden Ausschreibungsdokumentrechten. Lokal seit 30.09.2026 an konfigurierbare `tenders`-Datenrechte angebunden: Lesen/Bildabruf ab 2, Schreiben/Upload ab 3 plus bestehende HTTP-Rechte; keine festen Rollennamen. Separate Einzelaktionsrechte sind damit noch nicht eingeführt. Aktiver globaler Sysadmin gemäß gemeinsamer Live-Prüfung; technische Freigaben bleiben erforderlich |
| Ausschreibungsportale | Portale anzeigen/verwalten; zugehörige Kunden abrufen; Portal-Anmeldung öffnen; Zugangsdaten offenlegen. Geheimnisse anzeigen ist ein eigenes besonders begrenztes Recht |
| Ausschreibungsanalyse | Auswertung ansehen; Kategorien auswerten/exportieren; Kundenauswertung exportieren |
| Newsletter | Kampagne erstellen/bearbeiten; Vorschau; Test senden; Versand einreihen; Warteschlange verarbeiten; Fortschritt sehen; Versand abbrechen; abgebrochene Kampagne duplizieren; löschen; erneut an Systemkontakt senden; Rückmeldung speichern; Kundenanlage aus Rückmeldung vorbereiten; Kundenpräsentation vorbereiten |
| Newsletter-Listen / Vorlagen / Medien | Liste erstellen/ansehen/bearbeiten/löschen; Vorlage erstellen/anwenden/bearbeiten/speichern/löschen; Anhang hochladen/anzeigen/archivieren; Bild hochladen/anzeigen/archivieren/importieren; Kategorien speichern/archivieren/wiederherstellen; Einstellungen ändern |
| Umsätze / Buchungen | Umsatzübersicht sehen; Buchungen sehen; Buchungsdetails sehen; Zuordnungen sehen; bearbeiten; speichern; Kundenzuordnung speichern; deaktivieren; berechtigte Kunden/Adressen suchen |
| Außendienst-Zuordnungen | Änderung beantragen; Anträge prüfen; genehmigen; ablehnen; Benutzerrechte für Zuordnung ändern; Benachrichtigungsempfänger und Zuordnungseinstellungen pflegen |
| Karten / Entfernung / Intermodal | Karte öffnen; Kunden auswählen; Adresse lokalisieren; Karte vorbereiten; speichern; gespeicherte Karten öffnen; löschen; PDF öffnen; Entfernung berechnen; Route speichern/löschen; Ortsuche; Geokodierung; Straßenroute; PDF-Kartendiagnose |
| Transport / Referenzdaten | Laderaumplanung verwenden; Fahrzeuge verwalten; Wechselkurse und Treibstoffdaten ansehen/pflegen; Intermodal-Verbindungen/Segmente/Leistungen verwalten; Verbindungen erzeugen; Terminals pflegen; Seefrachteinstellungen pflegen |
| Angebots- und Tarifkataloge | Nummerierung/Firmen; Bausteine; Editorart; Baustein-Papierkorb/Wiederherstellung; Gruppen; Vorlagen; globale Variablen; Sparten; Leistungen/Kategorien; Zuschläge; Versicherung; Gewichtsklassen; Lademittel; Tarifländer; Regionen; Preisanpassungen; Zonenmodelle/Bereiche/Zonen; Import; Aktivierung; Struktur; Prüfregeln; Standardwerte zurücksetzen. Je Katalog Anzeigen, Anlegen/Ändern, Löschen und Sonderaktionen getrennt |
| Mitarbeiter / Firmenkontakte | Mitarbeiterkontakt anlegen/ändern/löschen; Abteilung pflegen; Kontaktrolle pflegen; Fachbereich pflegen; Verantwortlichkeiten je Kontakt/Abteilung pflegen; Firmenkontaktangaben ändern |
| Benutzer / Sicherheit | Benutzer anzeigen; einladen; bearbeiten; Rolle bearbeiten; Rolle löschen; Vorgänge umhängen (Vorschau/Übernahme); Geräte einladen; Gerät widerrufen; alle Geräte widerrufen; Benachrichtigungsregeln ändern; eigene Einstellungen ändern; eigene Signatur bearbeiten/importieren |
| Zentrale Rechteverwaltung | Rollenstandards ändern; persönliche Ausnahme setzen; Rollenstandard wiederherstellen; Änderungshistorie lesen. Mitgliedschaften, Rollenzuordnungen und Verwaltungsdelegationen sind als eigene Administrationsaktionen zu ergänzen, nicht als normale Schreibrechte |
| Gestaltung / Signaturen | Designwerte ändern; Aktionsfarben ändern; Abstände ändern; Designkatalog/-muster ansehen; Mailvorlagen ändern; Signaturen/Werbestatus ändern; Dashboard-Texte pflegen/deaktivieren; KI-Erzeugung; KI-/Zeitkonfiguration ändern |
| System-Mail / Kommunikation | Mailkonfiguration ändern; OAuth verbinden/trennen; Vertriebs-Erinnerungen auslösen; Kundenportal konfigurieren; Kontaktdaten-Vervollständigung konfigurieren/testen/starten; Bericht öffnen |
| UID-Prüfung | Prüfung ansehen; Lauf starten; verarbeiten; abbrechen; Adresse korrigieren; CSV exportieren; Bericht erneut senden; HMRC testen; monatliche Prüfung konfigurieren |
| Shipping.net / MSSQL / BMD | Status/Abgleich ansehen; Feld übernehmen; Konflikt auflösen; fehlenden Datensatz bestätigen; Lauf starten/wiederholen; Einstellungen ändern; Adresszuordnung einzeln/gesammelt speichern; fehlende Daten einzeln/gesammelt ergänzen; Adresstest einreihen; Firmenbeziehung erstellen; Import/Worker ausführen |
| Betrieb / Diagnose | Systemstatus ansehen; Logging ansehen; protokollierte Änderung rückgängig machen; Fehlerdiagnose auslösen; PDF-Debug konfigurieren; Build prüfen; Opcode-Cache zurücksetzen; Kompatibilität/Struktur/Treiber prüfen; Mail-HTML/CSS prüfen; Uploaddiagnose; Backups konfigurieren; Backup-Historie ansehen; Backupbericht senden |
| Sicherheitsadministration | Vertrauensnetz pflegen/löschen; Browser-Testzugang erstellen/widerrufen; Cron-Konfiguration ändern; Cron-Schlüssel rotieren; Ansicht als Rolle; Benutzer-Impersonation starten/beenden. Zentrale Verwaltungsrechte, keine normalen Mandantenfunktionen |
| Hilfe / Verbesserungen | Hilfe öffnen; Hilfe verwalten; Verbesserungsvorschlag erstellen; Vorschläge ansehen; Screenshot/Antwortbild öffnen; antworten; Status ändern; Meldung erneut senden; Eingangsbestätigung erneut senden |
| Öffentliche / technische Zugänge | Angebotsannahme/-ablehnung/Änderungswunsch; Ausschreibungsanfrage beantworten/ablehnen; Anfrageformular; Newsletter-Abmeldung; Signaturkontaktseite; öffentliche Dokumente; OAuth-Callbacks; Webhooks; Cronjobs; Logos/Fonts. Eigener Token-/Dienst-/Anmeldeschutz, keine pauschalen Mitarbeitercheckboxen |

## Darstellung der späteren Rechteverwaltung

Die Oberfläche wird fachlich gruppiert: Mandant → Bereich → einzelne Aktion. Je Funktion werden Rollenstandard mit Herkunft, persönliche Einstellung und wirksames Ergebnis angezeigt. Datenstufen bleiben separat sichtbar. Zu jedem Recht gehören eine verständliche Bezeichnung, eine kurze Wirkungserklärung und bei Bedarf Voraussetzungen (z. B. Freigabestatus oder konkrete Prüferzuordnung).

Ein „Alle Aktionen erlauben“-Schalter darf Versand, Löschung, Offenlegung von Zugangsdaten oder Administration nicht unbemerkt einschließen. Neue Funktionen starten ohne automatische Freigabe. Bestehende Wenzel-Arbeitsmöglichkeiten werden vor einer produktiven Umstellung anhand der bisherigen Rollen und tatsächlichen Zusatzprüfungen abgeglichen; es gibt keine pauschale Rechtebereinigung und keine automatische Ausweitung auf andere Firmen.

## Anschluss an Code und Tests

Für jedes fachliche Aktionsrecht werden sämtliche Zugriffswege zugeordnet: Oberfläche, direkter GET/POST-Aufruf, JSON/AJAX, Download, Export, Sammelaktion und verzögerter Job. Die serverseitige Prüfung ist maßgeblich; ein ausgeblendeter Button genügt nicht. Öffentliche Links prüfen ihre eigene Objekt-/Mandantenbindung. Für Kopieren/Übernehmen gelten Lesezugriff auf die Quelle und Erstell-/Änderungsrecht am Ziel.

Nachweise je Funktion: erlaubter Zugriff, verweigerte Aktion trotz Datenleserecht, falscher Mandant, manipulierte Objekt-ID, Rechteentzug bei offenem Formular, Einzel- und Sammelaktion, direkter Download sowie Jobausführung nach Entzug. Bestehende Freigabe-/Status-/Prüferregeln dürfen durch ein neues Aktionsrecht nicht umgangen werden.

## Erhebung und Grenzen

Reproduzierbar ohne Anwendungstart, Datenbank oder Produktivzugriff:

```sh
python3 tools/permissions/build-inventory.py
python3 tools/permissions/build-catalog.py
```

Die Erhebung lädt ausschließlich den Router und seine deklarativen Registrierungen, liest Handler-Dateien sowie statische Formularwerte und direkte `$action`-Vergleiche. Die deutschen Bezeichnungen stehen in den zugehörigen JSON-Dateien. Änderungen im Quellcode erfordern erneute Erhebung und fachliche Prüfung neuer Einträge; der Generator bricht bei fehlenden Bezeichnungen ab.

**Vollständigkeit:** Das Routenregister ist vollständig für die tatsächlich registrierten Routen des erhobenen Quellstands. Die statische Unteraktionssuche ist keine vollständige Programmanalyse: dynamisch erzeugte Werte, anders benannte Kommandofelder, JavaScript-Zustände, Laufzeitkonfigurationen und nicht über den Router laufende PHP-Einstiege müssen beim Anschluss des jeweiligen Bereichs zusätzlich geprüft werden. Sammel-Endpunkte bleiben sichtbar markiert. Die technische Rechte-Durchsetzung und die produktive Rollenzuordnung sind mit diesem Katalog nicht abgenommen.
## Folgeaktionen nach Angebots-PDF-Versand, 28.09.2026

Der bestätigte Kundenversand legt das Lead-Ereignis als Bestandteil des bereits berechtigten `action.offers.pdf.send`-Ablaufs an. Dafür entsteht kein neues Rollenrecht. Die automatische Außendienstinformation erweitert ebenfalls keine Sichtbarkeit: Vorgesehene Empfänger sind nur aktuelle `tenant_offer_assignments`; unmittelbar vor dem Transport müssen aktive Mandantenmitgliedschaft und `action.offers.view` am konkreten Angebot bestehen. Die persönliche Präferenz `offer_sent` kann die Nachricht unterdrücken, gewährt aber nie Zugriff. Die manuelle Bestätigung eines ungewissen Versands benötigt weiterhin zusätzlich `offers.delivery.reconcile` Stufe 3.

## Kundendokumente am Angebot – Nutzerentscheidungen 16.10.2026

Für neue Prüfer und interne Empfänger sind aktive Benutzer mit Zugriff auf das konkrete Angebot zulässig, einschließlich aktiver globaler Sysadmins ohne zusätzliche Mitgliedschaft oder Einzelgrant. Die Auswahl allein verleiht keine Prüf-/Entscheidungs-/Versandrechte. Übermittelte Benutzer unmittelbar beim Schreiben erneut prüfen. Historische Prüfer, Entscheider und Empfänger unverändert anzeigen; die neue Kandidatenauswahl filtert keine Historie. Externe Empfängerregeln bleiben unberührt.

Dokumentaktionen erhalten eigene Rechte je Aktion, keine automatische Ableitung aus `customers.edit` oder normalen Angebots-Schreibrechten. Der separate `TenantOfferCustomerDocumentActionCatalog` definiert folgende Rechte mit Präfix `action.offers.` und Datenstufe Schreiben:

| Schlüssel | Aktion |
| --- | --- |
| `documents.upload` | Hochladen |
| `documents.edit` | Bearbeiten |
| `documents.version.restore` | Version wiederherstellen |
| `documents.approval.request` | Prüfung anfordern |
| `documents.approval.approve` | Freigeben |
| `documents.approval.reject` | Ablehnen |
| `documents.release` | Öffentlich freigeben |
| `documents.revoke` | Öffentliche Freigabe widerrufen |
| `documents.send.external` | Extern senden |
| `documents.send.internal` | Intern senden |

Die kombinierte bestehende Aktion `release_and_send` benötigt beide Rechte für öffentliche Freigabe und externen Versand. Vorhandene `documents.view`, `documents.download` und `documents.remove` bleiben bestehen. Technische Betriebsfreigaben, fachliche Zustände, PDF-/Versionsintegrität und die bestätigte globale Sysadmin-Regel gelten weiter.

**Umsetzungsstand:** Backendkatalog, gemeinsame Auflösung, lesende Kandidatenliste und Formularbindung lokal geprüft/bereitgestellt. Keine neuen Grants oder Rollenstandards angelegt. Der bestätigte ursprüngliche 39-Aktionen-Katalog und seine Verwaltung bleiben unverändert. Die wartbare Vergabe der zehn neuen Rechte sowie HTTP-/Schreib-/Versandanschluss sind noch offen; vor deren Abschluss keine Aktivierung oder manuelle Datenbankgrants als Einführungsweg. Die Kandidatenprüfung und Formularsignatur ersetzen keine aktuelle Schreibberechtigung, CSRF-Prüfung oder dauerhafte Wiederholungsbehandlung. [Paket, Nachweise und Abschlusskriterien](../../_manual/angebotsdetail-dokumentaktionen-vorbereitung.md).

### Fortschritt 16.10.2026: separater Verwaltungsdienst

Die serverseitige Vergabe der zehn Dokumentrechte je Rolle/persönlicher Ausnahme ist jetzt lokal geprüft und bereitgestellt. Bestehende Verwaltungsdelegation Stufe 3 und globale Sysadmin-Regel; eigene Dokumentversionierung und atomarer Audit in neuer Tabelle (Migration 453). Die bisherigen 39 Aktionsrechte, offene Formulare und Historie bleiben unabhängig. Kein automatisches Grant, keine Betriebsaktivierung. Oberfläche/HTTP für die wartbare Vergabe sowie tatsächliche Dokumentaktionen bleiben offen. [Paket und Abschlusskriterien](../../_manual/angebotsdetail-dokumentrechte-verwaltung.md).


## 16.10.2026 – OP-008: Dokumentrechteverwaltung mit Oberfläche und HTTP verbunden

Die bestehende Rechte-Seite behält ihre 39 Angebotsrechte und ergänzt zehn Dokumentrechte mit eigenem Speichern und eigener Historie. Der ausdrücklich genehmigte Rücksprung „Mandanten & Rechte“ steht mit gleichem Ziel und Text im gemeinsamen Seitenkopf. Aktuelle Anmeldung/MFA/Geräteprüfung, eigene Rollenansicht, Delegation/Sysadmin, CSRF, signierter Kontext, Versionskonflikte und atomarer Audit integriert. Ohne Migration 453 bleibt das bisherige Formular nutzbar; keine automatische Rechtevergabe oder Aktivierung.

68 echte HTTP-/MariaDB-Prüfungen und zehn PHP-Syntaxprüfungen bestanden. Desktop (1440 px) und Mobil (390 px), lange Namen, vollständige Formularfläche, Speichern/Neuladen, Fehler-/Erfolgsmeldung und Historie geprüft. Die 39 bisherigen Zeilen sind in Text, Werten und Maßen unverändert. Gemeinsamer Kopf, Dropdown, responsive Tabelle, Toast und Accordion; Grafikprüfung vorher/nachher identisch mit 468 bestehenden Signalen. Äußere Navigation im lokalen Test synthetisch; authentifizierte Zielabnahme offen.

Vier Laufzeitdateien geändert/neu, mit Voraussetzungen acht Uploaddateien einschließlich Migration 453 im Projektordner bereitgestellt. Sechs Serverreferenzen erneut unverändert gelesen. Kein Upload, keine produktive Migration, Rechtevergabe oder Aktivierung durch den Agenten. Tatsächliche Dokument-Schreib-/Versandwege und Gesamtumschaltung bleiben offen. [Uploadumfang, Nachweise und Rückweg](../../_manual/angebotsdetail-dokumentrechte-oberflaeche.md).


## 16.10.2026 – OP-008: vier Dokumentstatusaktionen transaktional vorbereitet

Neuer Backenddienst für interne Freigabe/Ablehnung sowie öffentliche Freigabe/Widerruf. Nutzerentscheidung ausdrücklich bestätigt: Aktive globale Sysadmins dürfen auch Kundendokumente ohne eigene Prüferzuordnung unabhängig von „1 von X“/„X von X“ unmittelbar entscheiden. Tatsächlichen Akteur und Sysadmin-Ausnahme protokollieren; keine fremden Zustimmungen oder neuen Prüfer fingieren. Normale Prüfer behalten die bisherigen Regeln und benötigen das jeweilige eigene Dokumentrecht.

Aktuelle Mandanten-/Objekt-/Aktionsprüfung innerhalb der SERIALIZABLE-Transaktion, Versionsbindung für Dokument, Anlagenmetadaten und Prüferstand, dauerhafte Anfragekennung im vorhandenen Dokumentereignis und atomarer zentraler Audit. Wiederholungen erzeugen keine zweite Änderung und öffnen keinen später widerrufenen Link. Keine neue Tabelle, automatische Rechtevergabe, Schema-/Firmennachpflege oder Nachricht.

253 native synthetische Prüfungen einschließlich 32 Entscheidungsvergleichen gegen die frischen Serverzweige, Sysadmin-Fällen, konkurrierenden Verbindungen, Replay und Rollback bestanden. 48 bestehende Detailsnapshot-Regressionen und sechs Syntaxprüfungen bestanden. Neun Serverreferenzen vorher/nachher unverändert; gemeinsamer Katalog und Sysadmin-Prüfung abschließend ebenfalls projektgleich. Eine neue Laufzeitdatei im Projektordner zum Nutzerupload bereitgestellt; keine Migration, kein Upload und keine Aktivierung/Zielabnahme. Controller, Formulare, Routen, Design und PDF-Ausgaben unverändert. [Umfang, Nachweise und Rückweg](../../_manual/angebotsdetail-dokumentfreigabe-widerruf.md).

Offene Abschlusskriterien: vier Aktionen über die bestehende vollständige Detailansicht, signierte Formulare und echten HTTP-/Anmeldungs-/CSRF-Pfad anschließen; öffentlichen Abruf und Datei-/PDF-Integrität zusammenhängend abnehmen. Prüfanforderung/Empfängerauswahl und interner/externer Versand brauchen transaktionale Personenprüfung und dauerhaften Versandschutz; Bearbeitung und Wiederherstellung bleiben ebenfalls offen. Die Sysadmin-Entscheidung ist geklärt und nicht erneut abzufragen. Keine allgemeine Angebotsumschaltung freigegeben; weiterhin 67 offene Angebots-Routendeklarationen.


## Ergänzende Dokumententscheidungen 16.10.2026 – Vollanschluss

Ausdrücklich bestätigt: Dokumente ohne Angebotsbezug verwenden den mandantenbezogenen Kundenzugriff, die Datenstufe für Dokumente und eigene Dokumentaktionsrechte. Angebotsgebundene Dokumente benötigen zusätzlich Zugriff auf das konkrete Angebot. Entfernen des Angebotsbezugs bleibt zulässig; Ausgangs- und Zielkontext werden innerhalb derselben Schreibtransaktion geprüft. Keine automatische Vergabe neuer Rechte.

Zusätzliches elftes Aktionsrecht `action.offers.documents.delivery.reconcile` („Dokumentversand klären“): nur im aktuellen Dokumentkontext oder als aktiver globaler Sysadmin. Unklare Zustellung mit Beleg und Pflichtbegründung als versendet/nicht versendet bestätigen, ohne erneuten Transport. Der globale Sysadmin benötigt weder Mitgliedschaft noch Einzelgrant; gesperrte Konten/Rollenentzug werden live geprüft. Das Recht wirkt auch auf die Anzeige des genehmigten Klärungsbereichs.

Alte signierte Zehn-Rechte-Formulare bleiben gebunden und erhalten das neue Recht unverändert. Sie dürfen es nicht hinzufügen; neue Elf-Rechte-Formulare dürfen keine Entscheidung weglassen. Die 39 bisherigen Angebotsaktionen und ihre Versionskontrolle bleiben unabhängig. Die Erweiterung ist am 17.10.2026 lokal geprüft zum Nutzerupload bereitgestellt; keine produktive Vergabe oder Aktivierung erfolgt. Alte unsignierte und authentisch abgelaufene Dokumentformulare werden nur wiederangezeigt und müssen erneut mit aktuellem Signaturstand bestätigt werden. Entzogene Rechte werden dadurch nicht erneuert. Details: [Gesamtpaket und offene Abschlusskriterien](../../_manual/kundendokumente-vollanschluss.md).


### Produktive Erstbelegung Wenzel – Nutzerentscheidung und Nachweis 18.10.2026

Bestätigt und über den vorhandenen auditierten Dienst gespeichert: Administrator, Innendienst, Kundenbetreuer und Disponent erhalten alle zehn bestehenden eigenen Dokumentaktionen; Lesender Zugriff keine Schreibaktion. `documents.delivery.reconcile` ausschließlich für Administrator; globale aktive Sysadmins unverändert vollständig berechtigt. 55 explizite Rollenentscheidungen (41 erlaubt/14 nicht erlaubt), fünf korrekte Audits. Keine automatische Ableitung aus `customers.edit`, keine Änderung der bestehenden 39 Angebotsaktionen oder persönlichen Ausnahmen. Bestätigte Innendienst-Zuordnung für das einzelne bisher rollenlose Wenzel-Konto ebenfalls gespeichert und separat auditiert.

Datenrechte und technische Freigaben bleiben eigenständige Voraussetzungen. Für Kunden lesen, Dokument-Datenstufen und drei vorhandene Anzeige-/Downloadmöglichkeiten ist die konkrete Belegung angefragt; keine stillschweigende Rollenänderung. [Matrix, Sicherung, Nachprüfung und offene Aktivierungsvoraussetzungen](../../_manual/kundendokumente-vollanschluss.md).


### Ergänzende Daten- und Leserechte Wenzel – bestätigt und vorbereitet am 18.10.2026

Kunden lesen (Stufe 2) für Administrator, Innendienst, Kundenbetreuer, Disponent und Lesender Zugriff. Dokumente schreiben (Stufe 3) für die ersten vier Rollen, Dokumente lesen (Stufe 2) für Lesender Zugriff. Zusätzlich Disponent `documents.view`/`documents.download`, Lesender Zugriff `documents.download` erlaubt. Exakt zehn Datenrechte und drei Aktionsänderungen unabhängig verifiziert; persönliche Ausnahmen und übrige Entscheidungen unverändert.

Bereiche `customers` und `documents` ausschließlich ausgeschaltet angelegt. Technische Freigaben und Angebotszuordnungen bleiben eigenständig; vorbereitete Rechte bedeuten noch keine Aktivierung. Die vorherige offene Belegungsfrage ist erledigt. [Matrix, Audits und Nachweisgrenzen](../../_manual/kundendokumente-vollanschluss.md).


### Originalablage Wenzel – Umfang bestätigt am 19.10.2026

Die bereits ausgelieferte Originaldokumente-Ablage im Kunden-Dokumenttab und die Jahresauswahl zur Übernahme in Ausschreibungen dürfen bei der späteren Dokumentaktivierung mit freigegeben werden (Nutzer: „Originalablage ebenfalls freigeben“). Bestehende Kunden-/Ausschreibungsrechte und bestätigte Dokument-Datenstufen bleiben maßgeblich; keine neuen Rollenentscheidungen. Tabellen derzeit leer, technische Dokumentfreigabe weiterhin aus. [Aktivierungsvoraussetzungen](../../_manual/kundendokumente-vollanschluss.md).


### Angebotsgebundene Dokumentaktionen – ausdrücklich bestätigt am 19.10.2026

Eigenes Dokumentaktionsrecht und Dokument-Datenstufe Schreiben plus Kundenzugriff und Lesezugriff auf das konkrete Angebot genügen. Die vorhandene Dokumentanzeigeberechtigung und sämtliche technischen/fachlichen Prüfungen bleiben bestehen. Kein zusätzliches Angebots-Schreibrecht, keine schreibende Objektzuordnung. Dieselbe Prüfung gilt für Aktionsanzeige und Speichern; „Freigeben und senden“ benötigt beide eigenen Aktionsrechte. Der globale aktive Sysadmin behält Vollzugriff bei wirksamen Betriebs-/Integritätsprüfungen. Angebotsrechte und Zuordnungen bleiben unverändert. Drei-Dateien-Nachtrag lokal geprüft zum Nutzerupload bereitgestellt; neue Prüfung noch nicht produktiv ausgeliefert/aktiviert. [Prüfnachweise](../../_manual/kundendokumente-vollanschluss.md).


## Adresskarten am Angebot – Nutzerentscheidung 19.10.2026

„Bestehendes Angebots-Bearbeitungsrecht verwenden“: „Ins Angebots-PDF übernehmen“ und „Aus Angebot entfernen“ benötigen Kunden-Lesezugriff sowie `action.offers.edit` auf das konkrete Angebot. Bestehende globale `offers.edit`/`customers.view`-Prüfungen bleiben vorgeschaltet. Karte und Angebot müssen demselben Mandanten gehören; bei Hinzufügen auch demselben Kunden. Historische andere Kundenbezüge desselben Mandanten dürfen wie bisher entfernt werden. Bestehende Status-/Versandsperren und aktive globale Sysadmins bleiben erhalten; keine neuen Rechte oder Rollenzuordnungen. Lokal geprüfter, noch nicht aktivierter Anschluss: `_manual/angebotsdokumente-quellen-adresskarten.md`.


## Kartenwerkzeug – Nutzerentscheidung 20.10.2026

Vier eigene Mandantenrechte zusätzlich zum passenden Kundenzugriff bestätigt: `action.address_map.use` (Karten verwenden einschließlich Kundensuche/Vorbereitung/Lokalisierung/Laden), `action.address_map.save`, `action.address_map.delete`, `action.address_map.pdf`. Datenbereich `customers`; Lesen für Verwenden/PDF, Schreiben für Speichern/Löschen entsprechend der bisherigen Kundenrechte-Bündelung. Aktive globale Sysadmins behalten Vollzugriff innerhalb wirksamer technischer Freigaben. Keine Rollenerstbelegung aus dem Katalog ableiten. Die frühere Angebots-Zuordnungsregel bleibt unverändert und erlaubt nicht automatisch das Bearbeiten der gespeicherten Karte. Katalog/Resolver/Leser isoliert geprüft; Rechteoberfläche und operativer Anschluss noch offen. [Nachweise und Grenzen](../../_manual/adresskarten-leseanschluss.md).


## Kartenbriefpapier – Nutzerentscheidung 20.10.2026

Für Karten-Einzel-PDFs und Kartenanhänge zu Leads ausschließlich das Angebotsbriefpapier aus dem wirksamen Mandanten-Designprofil verwenden. Keine automatische Wahl einer Firma und kein globaler Briefpapier-Dateifallback. Bestehende ausdrückliche Grundwert-/Eigenwert-Vererbung des Designprofils bleibt wirksam; fehlendes oder ungültiges Briefpapier verhindert den Export. Das eigene Lead-Berichtsbriefpapier bleibt separat. Direkter Kartenexport benötigt das bestätigte `action.address_map.pdf` plus Kundenlesezugriff; eingebettete Lead-Karten behalten die bestehenden Lead-Berichtsrechte ohne zusätzliches Einzelkarten-PDF-Recht. Globale aktive Sysadmins behalten Vollzugriff bei wirksamen technischen und Integritätsprüfungen. Keine neue Rechtevergabe. Backend isoliert geprüft und bereitgestellt, operative Aufrufer noch offen: [Nachweise](../../_manual/adresskarten-design-pdf.md).
