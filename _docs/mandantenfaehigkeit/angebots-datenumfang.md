# Datenumfang der Angebote und Außendienst-Einstellung

## Bestätigung vom 01.10.2026

Der Nutzer hat für Wenzel den Startwert **„Alle lesen, nur eigene bearbeiten“ (`all_read`)** ausdrücklich bestätigt. Er ist noch nicht produktiv aktiviert. Alle drei Modi bleiben über die bestehende Mandanteneinstellung auswählbar. Eigen bedeutet unverändert: nachgewiesener Ersteller ODER ausdrücklich zugeordneter Außendienst.

Ergänzung zur historischen Schema-Beschreibung unten: Nach Migration 366 kann der Ersteller ein globaler Sysadmin ohne Mandantenmitgliedschaft sein; sein Fremdschlüssel verweist direkt auf `users`. Die Angebots-/Mandantenbindung bleibt bestehen. Außendienstzuordnungen bleiben an die Mandantenmitgliedschaft gebunden. Globale Sysadmins verwenden die gemeinsame Live-Berechtigung und benötigen keine eigene Zuordnung. Der vollständige aktuelle Rollenabgleich steht in `rollenmatrix-angebote-wenzel.md`.


Stand: 17.09.2026. Nutzerentscheidung: Disponent und Lesend dürfen alle Wenzel-Angebote sehen. Für Außendienst ist der Umfang je Mandant einstellbar; „eigen“ bedeutet **selbst erstellt ODER ausdrücklich als zuständiger Außendienst zugeordnet**. Die bestätigten [Aktionsrechte](rollenmatrix-angebote-wenzel.md) gelten zusätzlich.

| Einstellung | Eigene lesen | Andere lesen | Eigene bearbeiten | Andere bearbeiten |
| --- | --- | --- | --- | --- |
| Nur eigene Angebote | Ja | Nein | Ja | Nein |
| Alle lesen, nur eigene bearbeiten | Ja | Ja | Ja | Nein |
| Alle lesen und bearbeiten | Ja | Ja | Ja | Ja |

Jedes Ja setzt aktive Mitgliedschaft, Mandant und Angebotsbereich, ausreichende Datenstufe sowie das konkrete Aktionsrecht voraus. „Bearbeiten“ erteilt weder automatisch Versand noch Freigaben oder weitere Aktionen. Bei nur lesbarem fremdem Angebot bleiben insbesondere Versand, Kommentare und Statusänderungen gesperrt. Alle bedeutet ausschließlich innerhalb des gewählten Mandanten. Weitere zugewiesene Rollen können den Objektumfang erweitern; persönliche Sperren bleiben wirksam. Fehlende Umfangsregeln geben keine Angebote frei.

Lokaler Ausgangswert für Außendienst ist „Alle lesen, nur eigene bearbeiten“. Administrator, Innendienst und Disponent haben den Umfang aller Angebote mit Schreiben, Lesend den Umfang aller Angebote mit Lesen; die Aktionsmatrix begrenzt weiterhin die tatsächlich erlaubten Funktionen.

## Ersteller und Zuständigkeit

`tenant_offer_creators` enthält den belegten Ersteller getrennt von der veränderbaren bisherigen Eigentümerangabe `offers.created_by`. Letztere kann im bisherigen Bearbeitungsablauf geändert werden und ist deshalb kein verlässlicher historischer Erstellernachweis. Keine pauschale Rückfüllung aus diesem Feld. Die lokale Fixture hinterlegt ausschließlich den bekannten synthetischen Ersteller von Testangebot 1.

`tenant_offer_assignments` enthält ausdrückliche Angebotszuordnungen zum Außendienst. Beide Beziehungen binden Angebot und Benutzer an denselben Mandanten. Vor Übernahme bestehender Daten sind Quellen und Zuordnungen zu prüfen. Die vorhandene WeCombi-Firmenauswahl begründet keine Mandantenzuordnung.

## Umsetzungsstand und Grenzen

Lokal erreichbar: `/admin/tenant-offer-settings?tenant=1`. Drei Modi, Verwaltungsdelegation, eigene Rolle nicht änderbar, CSRF, signierter Formularkontext, Versionskonflikt und atomarer Audit. Über „Angebote prüfen“ ist `/admin/tenant-offers?tenant=1` erreichbar: ausschließlich eine neue lesende Liste/Suche/Detailansicht mit Nummer, Titel, Kunde und Status. Mandant, Aktionsrechte und Objektumfang werden gemeinsam in der Datenabfrage geprüft. Fehlende Mandantenzuordnung bleibt unsichtbar.

`OfferObjectPermission` prüft einzelne Objektaktionen mit demselben Umfang. Schreibende operative Pfade sind noch nicht angeschlossen. Status, Sperren, Prüferzuständigkeit und Berechtigung unmittelbar in der Schreibtransaktion bleiben beim Anschluss zusätzlich abzusichern. Der Objektprüfer schließt Papierkorbeinträge nicht pauschal aus, damit Wiederherstellung gesondert autorisiert werden kann; die jeweilige Aktion muss ihren zulässigen Objektzustand prüfen.

**PDF-/Dateiwege, öffentliche Links, Exporte, Hintergrundjobs und schreibende Angebotsaktionen verwenden weiterhin den bisherigen Schutz. Die neue Einstellung sichert diese Wege noch nicht ab. Keine produktive Mandantentrennung aktiviert.** Auch das lokale `customers.tenant_id` dient nur der abgesicherten Testprojektion; es ersetzt nicht die geplante gemeinsame Kundenbasis mit separaten Mandantenbeziehungen.

MariaDB-Regression prüft alle drei Modi, beide Eigen-Kriterien, Rollenvereinigung, persönliche Sperren, Entzug, Mandantengrenzen, Pagination, Verwaltungsgrenzen, Versionskonflikte und Audit-Rollback. HTTP-Regression prüft Lesen, Suche, direkte URLs, CSRF, Signatur, Speichern, Konflikte und deaktivierte lokale Oberfläche. Aufbau und Wiederholung: [Betriebshandbuch 29](../../_manual/29-lokaler-testserver.md).

## Anschluss der bestehenden Lesewege (17.09.2026)

Mit lokalem `TENANT_OFFER_READS=1` verwenden `/admin/offers?tenant=1` und `/admin/offers/show?tenant=1&id=…` die neuen Rechte. `OfferReadController` koordiniert die Aufrufe; die vorhandene Listenlogik ist in `OfferListPageService` ausgelagert. Ohne lokalen Schalter bleibt der bisherige Ablauf einschließlich seiner bisherigen Zugriffsregeln bestehen.

Die Übersicht behält ihre vorhandene Gestaltung, Suche, Status-/Personen-/Unternehmensfilter und Seitennavigation. Datenabfrage, Trefferzahl, Personen- und Unternehmensauswahl verwenden `OfferReadFilter` mit aktiven Rechten und Objektumfang. Statuswerte stammen aus dem festen gemeinsamen Vokabular, ohne schreibendes Status-Seeding. „Meine Angebote“ verwendet Ersteller ODER ausdrückliche Außendienstzuordnung. Anbietendes Unternehmen bleibt ein zusätzlicher Filter und erteilt keinen Mandantenzugriff.

Der Mandant muss ausdrücklich im Aufruf stehen und wird in Formular, Detail-, Ansichts-, Rücksetz- und Seitenlinks beibehalten. Die alte mandantenlose Filter-Erinnerung wird für diese lokale Liste nicht verwendet. Fehlender/fremder Mandant: 403; fehlendes/unerlaubtes Detailobjekt: 404. Globale alte Menülinks ohne Mandant führen im eingeschalteten Modus deshalb zu 403; Einstieg vorerst über den unten verlinkten Aufruf oder „Angebote prüfen“ in den lokalen Einstellungen. Eine allgemeine Mandantenauswahl im Menü steht noch aus.

Der Detailaufruf zeigt vorerst ausschließlich Grunddaten. Die alte Detailansicht mit automatischer Wartung, Tokenbereitstellung und GET-Entsperrung wird dabei nicht ausgeführt. Freigabefilter und Aktionslinks zu Bearbeiten, PDF, Versand, Anlage, Auswertung und Papierkorb werden in der lokalen Liste noch nicht angeboten. Ihre direkten Routen sind damit nicht abgesichert: Die vollständige Umstellung bleibt offen. Auch Dashboard und andere Module bleiben außerhalb dieses Umsetzungsschritts.

Tests: tatsächliche Listenabfragen mit eigenen/fremden Angeboten, identische Trefferzahlen und begrenzte Auswahlwerte; eigener/allgemeiner Umfang; persönliche Sperren; direkte HTTP-Aufrufe, ungültige Filter, überlieferte Filter-Erinnerung und Rückkehr zum alten Modus. Desktop- und Mobilansicht geprüft. [Lokale Übersicht](http://127.0.0.1:8088/admin/offers?tenant=1).

## Lesende Angebotsdetails und Positionen (21.09.2026)

Die lokale Detailansicht zeigt zusätzlich Projekt, Kundennummer, Angebotsdatum, Gültigkeit und Währung sowie gespeicherte `offer_items`: Bezeichnung, Beschreibung, Positionsart, Menge/Einheit, Einzelpreis, Rabatt, Umsatzsteuersatz und Nettowert. Text-, Zwischensummen- und optionale Positionen werden kenntlich dargestellt. Die gespeicherten Werte werden nicht neu berechnet; es wird keine vermeintliche Gesamtsumme aus einem unvollständigen Ausschnitt gebildet.

`TenantOfferDetailReader` projiziert nur diese Felder. Kopf- und Positionsabfrage wenden jeweils `OfferReadFilter` mit Mandant, Kundenbezug, aktuellem Aktionsrecht `action.offers.view` und Objektumfang an. Fehlende, fremde, nicht zugeordnete oder im Papierkorb liegende Angebote liefern keine Detailansicht. Keine Weiterleitung in die alte Wartungs-/Entsperrlogik und keine Token-Erstellung. Interne Kalkulation (`unit_cost`, `calculation_json`), interne Notizen und zusätzliche Aktionsdaten werden nicht abgefragt.

Die Positionen sind über ihren Angebots-Fremdschlüssel gebunden; eine eigene `tenant_id`-Migration auf `offer_items` erfolgt in diesem Schritt nicht. Der Zugriff läuft stets über das gefilterte Elternangebot. Bausteine, Frachttarife, Kommentare/Leadbezüge, Dokumente, Freigaben, PDF und schreibende Aktionen sind weiterhin separat anzuschließen. Die Detailansicht ist damit erweitert, aber noch nicht vollständig. Aktivierung bleibt ausschließlich lokal mit den bestehenden Schaltern.

Nachweise: MariaDB-Test mit eigenen/fremden/null/gelöschten Objekten, drei Umfangsmodi, persönlicher Sperre und Rechteentzug; Detailabruf in strikt lesender Transaktion. View-Test prüft HTML-Escaping, Positionsarten, Formatierung und leere Ansicht. HTTP-Regression prüft die tatsächliche Detailroute einschließlich ignorierter alter GET-Entsperrparameter. Keine produktiven Daten oder Schreibwege geändert.

## Bausteinübersicht und Frachtpositionen (21.09.2026)

Die lokale lesende Detailansicht zeigt aktive Angebotsbausteine mit ihrer gespeicherten Bezeichnung in Dokumentreihenfolge. Keine Rückfüllung aus der Bausteinbibliothek und keine Ausgabe von `data_json`, Konfiguration oder internen Kalkulationsfeldern. Vollständige Bausteininhalte benötigen weiterhin eine typbezogene Feldfreigabe und Darstellung; dieser Schritt ist noch offen.

Gespeicherte Frachtpositionen zeigen Route, Von/Nach, Palettenzahl, Menge, Nettopreis und Nettowert. Jede Abfrage prüft erneut Mandant, aktiven Zugang, Angebotsleserecht und Objektumfang. Ist eine Frachtposition mit einem Baustein verknüpft, muss dieser aktiv sein und zum selben Angebot gehören. Eine fehlende, fremde oder deaktivierte Verknüpfung wird nicht angezeigt; Positionen ohne Bausteinverknüpfung sind erlaubt. Keine Abfrage externer Tarifbibliotheken, interner Notizen oder Neuberechnung. Keine Addition zur Angebotssumme.

Keine neue Migration oder Aktivierung. Die Erweiterung verwendet die vorhandenen Tabellen `offer_block_instances` und `offer_freight_tariff_lines` über das autorisierte Elternangebot. Tests decken fremde/disabled Bausteinverweise, eigenständige Frachtpositionen, Dokumentreihenfolge, interne Felder, HTML-Escaping und rein lesende Datenbanktransaktionen ab. Kommentare, Dokumente, PDF und schreibende Aktionen bleiben offen. Keine Produktivänderung.

## Angebotskommentare mit eigenem Leserecht (21.09.2026)

Die lokale Detailansicht zeigt ursprüngliche Angebotskommentare nur mit `action.offers.view` **und** `action.offers.comments.view`, aktiver Mitgliedschaft, ausreichender Datenstufe und passendem Objektumfang. `TenantOfferCommentReader` wiederholt beide Aktionsprüfungen direkt in der Inhaltsabfrage. Persönliche Verweigerungen bleiben wirksam. Ohne Recht zeigt die Oberfläche weder Kommentartexte noch Anzahl oder Verfasser.

Datenquelle sind ausschließlich `leads` mit `source=offer_comment`, `lead_type_code=comment`, unveränderter passender Angebots-/Kundenzuordnung und leerem `deleted_at`. Die Mandantenbindung dieses engen Kommentar-Lesewegs wird über das autorisierte Elternangebot abgeleitet; sie aktiviert keinen allgemeinen Leadzugriff. Keine Ausgabe von Lead-Metadaten, Folgeaktivitäten, Anhängen oder Leadlinks. Interne `offer_notes` bleiben separat und werden nicht unter dem Kommentarrecht übernommen.

Die Ansicht zeigt bis zu 50 neueste Einträge mit gespeichertem Zeitpunkt und Verfasser-ID; bei weiteren Einträgen erscheint ein ausdrücklicher Hinweis. Es gibt noch keine Navigation zu älteren Kommentaren. Rich-Text wird als escaped Klartext ausgegeben, ohne aktive Links, Bilder oder Skripte. Keine Schema-Ensure-Aufrufe, Neuanlage, Benachrichtigung oder externe Verbindung. Die vorhandene lokale Lead-Tabelle einschließlich `deleted_at` ist Voraussetzung; fehlendes Schema wird nicht durch einen ungesicherten Ersatzpfad umgangen.

Tests: fehlendes Kommentarrecht, persönliche Kommentar- und Ansichtssperre, eigene/zugeordnete/fremde Angebote, abweichender Kunde, falsche Quelle/Art, gelöschte Einträge, Entzug, Limit sowie Ausführung in lesender Datenbanktransaktion. View- und HTTP-Regression ergänzt. Kommentieren, interne Notizen, Dokumente und weitere Aktionen bleiben offen. Keine neue Migration oder Produktivänderung.

## Oberflächenadministration: Mandanten & Rechte (21.09.2026)

Zentraler Einstieg: `/admin/settings/tenant-rights`, im Desktop- und Mobilmenü unter Einstellungen → Mandanten & Rechte. Zusätzlich zeigt `/admin/users/edit?id=…` lokal „Mandantenrechte verwalten“ mit vorausgewähltem Benutzer. Der Mandant wird weiterhin ausdrücklich gewählt und gegen die aktuelle Verwaltungsdelegation geprüft. Der Einstieg zeigt maximal 200 aktive Mitgliedschaften je Mandant; Benutzer außerhalb dieses Ausschnitts benötigen künftig eine paginierte Auswahl.

Die Übersicht verlinkt Datenstufen/persönliche Datenausnahmen, Außendienst-Datenumfang, separate Rollenentwürfe sowie die neue wirksame Aktionsverwaltung. `/admin/tenant-actions?tenant=…&type=role|user&subject=…` bietet alle 39 Angebotsfunktionen. Rollen: erlauben, verweigern oder nicht festgelegt. Benutzer: Rollenstandard verwenden, erlauben oder verweigern. „Rollenstandard verwenden“ entfernt die persönliche Ausnahme. Rollen werden weiterhin vereinigt; eine persönliche Verweigerung ersetzt den Rollenstandard. Die Benutzeransicht zeigt zusätzlich das aktuelle Ergebnis aus Datenstufe und Aktion; konkrete Objekt- und Fachregeln sind darin noch nicht geprüft.

Die neuen Formulare ändern tatsächlich `tenant_role_action_permissions` bzw. `tenant_user_action_overrides`; der bisherige Rollenentwurfseditor bleibt getrennt und verändert diese Tabellen nicht. Vollständige 39er-Matrix, CSRF, signierter Formularbezug, aktuelle Delegation auf Stufe 3 und Sperre eigener Rechte/eigener Rollen werden serverseitig geprüft. Speichern sperrt Mandant und betroffene Zuordnungen, prüft einen Stand aus Inhalt und letzter Audit-ID und schreibt Werte und Audit atomar. Veraltete Formulare erhalten 409; Auditfehler rollen die Grants zurück. Unverändertes Speichern erzeugt keinen Auditeintrag.

Migration 008 `tenant-action-administration.sql` enthält nur die lokale Audit-Tabelle. Installation in der bestehenden isolierten Umgebung: `php tools/local-test/prepare-tenant-foundation.php`, dann `python3 tools/local-test/prepare-web-copy.py --refresh`. Keine produktive Migration. `APP_ENV=local` und `TENANT_PERMISSION_UI=1` bleiben erforderlich; abgeschaltet sind die neuen Routen 404 und Einstiege unsichtbar. Eine Abschaltung nimmt bereits gespeicherte Aktionswerte nicht zurück. Ausgangsstandards nach manuellen Änderungen nicht erneut als Import verwenden; abweichende Werte werden vom bisherigen Installer bewusst nicht überschrieben.

Aktuell verwaltet diese Oberfläche den Bereich Angebote. Mandantenanlage/-aktivierung, Mitgliedschaften, Rollenzuweisungen und andere Fachbereiche sind noch keine neuen Verwaltungsfunktionen dieser Seite. Die bisherigen produktiven Rollen und die noch nicht angeschlossenen Angebotsaktionen werden dadurch nicht umgestellt. Produktivbetrieb unverändert.

Prüfungen: `php tests/tenant_offer_scope_mariadb_test.php` (effektive Rollen-/Benutzeränderungen, Vererbung, Selbstschutz, fremder Mandant, Konflikt und Audit-Rollback), `python3 tests/tenant_action_administration_http_test.py` (39 echte Formularfelder, Speichern/Wiederherstellen, CSRF, Signatur, ungültige Matrix, Konflikt, Benutzer-Einstieg, Abschaltung), Design-Audit und PHP-Klassenprüfung bestanden.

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
