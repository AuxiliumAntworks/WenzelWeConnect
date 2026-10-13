# Angebotsdetail: Kommentare, Notizen und historische Disposition

**Fortschreibung 12.10.2026 – gemeinsame Detailregression:** Der zuletzt fehlende Lagerlogistik-Testkatalog ist in der isolierten Fixture ergänzt; die gesamte Prüflisten-/Relations-/Historienkette besteht jetzt. Sperrstatus und Sperrgrund sind mit 33 Bestandsvergleichen ergänzt. Die älteren Nachweisgrenzen unten bleiben als Historie stehen; aktueller Stand: [Sperranzeige und Nachweise](angebotsdetail-sperranzeige.md).

## Entscheidungen und Umfang – 12.10.2026

Der Nutzer hat beide zuvor offenen Entscheidungen ausdrücklich bestätigt: Angebotskommentare und interne Notizen verwenden gemeinsam `action.offers.comments.view`. Historisch gespeicherte Tagespreis-Disponenten bleiben auch ohne aktuelle aktive Mandantenmitgliedschaft sichtbar; daraus entstehen keine Zugriffs-, Bearbeitungs- oder Senderechte. Die bisherigen Kontostatusregeln für die angezeigten Disponenten (aktiv/eingeladen) bleiben erhalten.

Das Paket ergänzt ausschließlich den vorbereiteten `TenantOfferShowOverview`. Keine Route, View, CSS-/JavaScript-Datei, Formularverarbeitung oder Aktivierung geändert. Die vollständige bestehende Angebotsseite wird damit noch nicht umgeschaltet.

## Verhalten

`TenantOfferShowComments` liefert `canViewOfferComments`, `offerNotes`, `offerCommentLeads`, `offerCommentCount` und `commentErrors` innerhalb derselben konsistenten, schreibgeschützten Transaktion wie der Angebotskopf. Technische Freigabe, aktueller Akteur, Angebotsmandant und Objektleserecht werden vor den Daten geprüft. Ohne Kommentarleserecht bleiben beide Listen und ihr Zähler leer. Ein aktiver globaler Sysadmin braucht keine Mitgliedschaft oder Einzelrechte; Kontosperre und Rollenentzug bleiben wirksam.

Bestehende Inhalte, Autoren, Statusbeschriftungen, absteigende Zeit-/ID-Sortierung und jeweils zwölf Notizen beziehungsweise Lead-Kommentare bleiben erhalten. Ausschließlich echte `offer_comment`-Quellen mit passender Angebots-/Kundenbindung werden gelesen. Ein ausdrücklich abweichender Leadmandant wird ausgeschlossen. Alte Kommentare ohne Mandantenzuordnung werden nur über ihren eindeutigen Angebots- und Kundenbezug angezeigt; es erfolgt keine Nachtragung. Gelöschte und sachfremde Leads werden nicht eingeblendet. Fehlende erforderliche Mandanten-/Löschspalten führen zu einem Abschnittsfehler, niemals zum Weglassen der Filter. Unabhängige Notizen bleiben bei einem Kommentarfehler verfügbar und umgekehrt. Fehlende optionale Tabellen werden nicht auf GET angelegt.

Der Disponentenrückfall verwendet den bestehenden `OfferSpotDispatcherService` ohne Schemapflege. Reihenfolge: direkte zulässige Kontaktzuordnung, gespeicherter Angebotsbenutzer, aktive Bausteindaten, zuletzt beantwortete Tagespreisanfrage und deren vorhandener Bearbeiter-/Disponentenrückfall. Eine gespeicherte gesperrte Person wird wie bisher nicht durch eine niedrigere Priorität ersetzt. Zugeordnete Personen erhalten keine neue Mitgliedschaft und keinen Zugriff auf das Angebot.

Die Daten sind serverintern und keine öffentliche JSON-Antwort. Die vorhandenen Renderer, Lead-Links und Formularaktionen sind nicht durch diesen Leseadapter autorisiert. Bei der späteren Seitenanbindung sind Kommentar-/Notizschreiben und Leadöffnen separat abzusichern. Der separate, noch lokale Pilot-Kommentarspeicher `tenant_offer_comments` bleibt in seinem bisherigen Leser erhalten; er darf bei einer späteren Zusammenführung nicht als Lead mit gleichlautender numerischer ID interpretiert werden.

## Prüfstand

- Vor Umsetzung 15 vorhandene Serverdateien ausschließlich per SFTP mit strikter Hostschlüsselprüfung gelesen und mit dem Projekt identisch verglichen. Keine operativen Angebotsseiten geöffnet, keine Nachrichten oder produktiven Schreibtests ausgelöst.
- Native MariaDB 10.11 in eigener temporärer Instanz, nur lokaler Socket, keine Netzwerkverbindung und keine Ereignisjobs. Synthetische Daten; echte Transaktionen, aktuelle Objekt-/Aktionsrechte und zwei Verbindungen für Parallelitätsfälle.
- Exakte Vergleiche mit dem Serverstand für leere/befüllte Kommentarlisten, getrennte Begrenzungen, gleiche Zeitstempel, Sonderzeichen, HTML/Editor-Inhalte, lange und fehlende Autorennamen, historische Statuswerte sowie inaktive Autoren. Unveränderte Renderer erzeugen identisches HTML.
- Fremder Mandant bei gleichem Kunden, falscher Kunde, fremdes Angebot, Papierkorb, gelöschte und sachfremde Leads, Rechteentzug, fehlendes Schema, abgeschalteter Modus, Sysadmin ohne Mitgliedschaft trotz Einzelverweigerung, Kontosperre und Rollenentzug geprüft. Schreibversuche, globale PDO-Rückfälle und gemischte Daten-/Rechtestände werden abgefangen.
- Historische Disposition gegen eine eingefrorene Kopie des aktuell gelesenen Serverdienstes verglichen: direkte/Angebots-/Baustein-/Anfragepriorität, aktiv/eingeladen/gesperrt, fremde Angebote, Paralleländerung und ausbleibende Mitgliedschaftsvergabe. Vorhandene Kontaktkarten erzeugen identisches HTML.
- Der ältere `offer_status_workflows_test.php` scheiterte bereits vor dem Paket. Testfixture um aktuelle Auth-Schnittstelle und synthetische Benutzer-/Rollentabellen ergänzt; bestehende Entsperr-, Sperr-, Status-, CSRF- und Zugriffsprüfungen bestehen danach unverändert. Keine Produktionslogik hierfür geändert.
- Die Angebotskopf-Referenz vom 07.10. wurde aus der aktuellen Serverdatei erneuert: einzige fachliche Differenz ist das inzwischen produktive Feld `customer_preferred_offer_delivery`. Keine Erwartung zur neuen Implementierung hin abgeschwächt.
- Breitere Prüflisten-/Relationsregression: zusätzlicher Fehler wegen fehlendem `tenant_warehouse_catalogs` in der alten Testfixture, identisch mit unverändertem Serverkoordinator reproduziert. Die abgegrenzte Workflow-/Kopf-/Kontakt-/Historienkette ist separat geprüft. Die breitere Prüfung gilt weiterhin nicht als bestanden; Testvoraussetzung und anschließend vollständige Prüflistenkette vor Gesamtfreigabe nachweisen.

Prüfbefehle: `php tests/tenant_offer_show_history_mariadb_test.php`, `php tests/offer_status_workflows_test.php`, `php tests/offer_comment_renderer_test.php`, `php tests/offer_status_catalog_test.php` und PHP-Syntax der Paketdateien. Die MariaDB-Prüfung verlangt die markierte synthetische Instanz über `WECONNECT_TRANSITION_TEST_RUNTIME`; keine Produktionskonfiguration laden. Lokale Evidenz: `/private/tmp/weconnect-offer-detail-x_3zzoyy/evidence/`.

Gemeinsame Muster: bestehender `OfferCommentRenderer` und `OfferContactCardRenderer`. Designregeln „Grundsatz“, „Seitenstruktur“, „Navigation“, „Formulare“ und „Prüfcheckliste“ gelesen. Bestehendes `page_back_action('/system/offers/', 'Zurück zur Übersicht')` bleibt unverändert; keine Seite oder Formularfläche bearbeitet. HTML-Vergleiche ersetzen keine visuelle Gesamtseiten-/Desktop-/Mobil-/Produktivabnahme. Diese bleibt für die spätere Routenanbindung offen. Das vorhandene reine Kommentar-Textarea wurde nicht umgebaut; vor einer beauftragten Formularänderung ist die globale Editorentscheidung zu beachten.

## NIS2 und Betrieb

Im technischen Umfang: Zugriffstrennung, aktuelle Rollenprüfung, Vertraulichkeit historischer Notizen, sichere Wartung, prüfbare Fehlerzustände, keine Schreibnebenwirkungen und Erhalt laufender Angebote. Keine neue Abhängigkeit, Runtime-URL, Secret-, Authentifizierungs- oder Logkonfiguration. Keine personenbezogenen Inhalte in neuen Fehlermeldungen. Relevante offizielle Grundlagen am 12.10.2026 geprüft: [NIS2, insbesondere Art. 20/21/23](https://eur-lex.europa.eu/legal-content/EN/TXT/?uri=CELEX:32022L2555) und [österreichisches NISG 2026, insbesondere §§ 24–28, 32 und 51](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065). § 51 regelt das gestaffelte Inkrafttreten und den Übergang; keine pauschale Betreiberbetroffenheit oder NIS2-Konformität aus diesem Codepaket abgeleitet. Organisatorische Zuständigkeiten, Vorfallbewertung und Meldeprozesse bleiben gemäß `07-sicherheit-und-notfall.md` betreiberbezogen zu klären.

## Nutzerupload und Rückweg

Nur zwei Laufzeitdateien, in dieser Reihenfolge, gemeinsam mit den bereits vorhandenen Voraussetzungen:

1. `app/Tenancy/TenantOfferShowComments.php` (neu)
2. `app/Tenancy/TenantOfferShowOverview.php`

Keine Migration, `.env`-Änderung oder Aktivierung. Die unveränderte Serverversion von `OfferSpotDispatcherService::recipients(..., false)` ist als Voraussetzung geprüft. Prüfsummen und Status: `angebotsdetail-kommentare-disponenten-upload.json`. Tests und Dokumentation gehören zur lokalen Übergabe. Nutzer startet den Upload; kein Projekt-Komplettupload aus diesem Paket ableiten. Die gesonderte Herkunftsprüfung im älteren kumulativen Manifest bleibt offen.

Vor Rücknahme aktuellen Serverstand sichern und zwischenzeitliche Änderungen erhalten. Zuerst nur den Koordinator auf seine gesicherte kompatible Vorgängerversion zurücknehmen; die unbenutzte neue Klasse kann liegen bleiben. Keine Datenbank, Kommentare, historischen Zuordnungen oder Archive zurückspielen/löschen.

## Verbleibender Abschluss

Die beiden Fachentscheidungen und der alte Formular-Testaufbau sind erledigt. Offen bleiben vollständige Bestandsseite und Aktionsanbindung, automatische Pflege, Kundenlinks und getrennte Schreibrechte, der genannte Prüflisten-Testaufbau, weitere Versand-/Hintergrundabläufe sowie Übergangs-, Browser- und produktive Abnahme. Keine Freigabe der reduzierten Pilotansicht oder allgemeine Aktivierungsfreigabe.
