# Persönlicher Schreibtisch, Schnellsuche und „Heute dran“

Stand: 24.09.2026

## Bedienung

Der Schreibtisch erscheint automatisch, sobald rechts neben dem Seiteninhalt ausreichend Platz für 292 px Schreibtisch und die Seitenabstände vorhanden ist (bei Standardmaßen ab 1692 CSS-Pixeln). Das Desktop-Icon „Mein Schreibtisch“ in der Navbar schaltet ihn bei jeder Fensterbreite ein und aus. Schließen und Escape funktionieren auch im angedockten Zustand. Eine ausdrückliche Ausblendung bleibt bis zum nächsten Seitenaufruf erhalten, auch beim Scrollen, Größenändern oder Wechsel des Detailbereichs. Bei weniger Platz öffnet das Icon den Schreibtisch als Fly-in; auch Anheften und Ziehen öffnen ihn. Schließen, Escape oder ein Klick außerhalb blendet das Fly-in aus. Containerbreite und Ausrichtung bleiben erhalten. Neben einem geöffneten geteilten Detailbereich wird dessen rechte Kante für die Platzprüfung verwendet; bei einem überlagernden Detailbereich erfolgt keine automatische Anzeige. Persönliche Einträge bleiben serverseitig gespeichert.

Angeheftete Einträge erscheinen als einzelne Karten mit dezent hellgrauem Hintergrund, feinem Rahmen und zurückhaltender Typkennzeichnung mit Icon, Titel, Metadaten und einer separaten Aktionszeile für Sortieren und Entfernen. Die Aktionen bleiben per Tastatur und auf Touchscreens erreichbar.

Leads, Kundenkontakte, Angebote und Ausschreibungen lassen sich aus Listen auf die Seitenleiste ziehen. Ein kleines Plus ganz rechts ist die Klick-/Tastaturalternative, auch auf Detailseiten, in Suchtreffern und in „Heute dran“. Tooltip und zugänglicher Name lauten „Anheften“ bzw. „Diese Seite anheften“; die Klickfläche bleibt mindestens 44 px groß. Unternehmen werden ebenfalls unterstützt. Dynamisch nachgeladene Treffer werden berücksichtigt. Innerhalb der Seitenleiste sortiert Ziehen vor einen anderen Eintrag; Pfeiltasten-Schaltflächen bieten dieselbe Funktion. Das dezente Schließen-Symbol ganz rechts (Tooltip „Vom Schreibtisch entfernen“) löscht nur den persönlichen Verweis. Maximal 50 Einträge sind zulässig.

Der Suchdialog nutzt die gesamte sichtbare Breite des Seiteninhalts und richtet sich an dessen linker Kante aus. Bei Fenstergrößenänderungen passt er sich einschließlich der mobilen Seitenabstände an.

Schreibtisch, Schnellsuche, WeMail, Mandantenumschalter und Benutzermenü stehen als abgerundete Rechtecke rechts in der Navigation mit jeweils 6 px Abstand. Die Gruppe bleibt auch mobil sichtbar. Das Mail-Icon folgt direkt auf die Schnellsuche und öffnet WeMail im bestehenden benannten Fenster. Es ist wie bisher nur mit `customers.edit` sichtbar.

Die globale Schnellsuche öffnet über das Suchicon in der oberen Navigation oder Strg/Cmd+K. Ohne verfügbaren Schreibtisch ist das Suchicon deaktiviert. Daneben zeigt der bisherige Betrieb ohne Mandantenfunktion bereits den deaktivierten Umschalter „WZ“; er erlaubt noch keinen Mandantenwechsel. Sie sucht ab zwei Zeichen nach Kunden, Kontakten, Leads, Angeboten und Ausschreibungen, einschließlich Firmenbezug, Angebotsnummer, Projekttitel und Kontaktkanälen. Maximal sechs Treffer je Bereich werden angezeigt. Pfeil hoch/runter fokussiert Ergebnislinks, Enter öffnet, Escape schließt. Die Suche löst keine fachliche Datensatzzuordnung aus.

## Seitenabstände und Angebotsbereich

Die globalen CSS-Variablen am Anfang von `public/assets/admin/admin-pro.css` definieren `--wc-page-content-width: 1280px`, `--wc-page-gutter: 40px` und die daraus berechnete Containerbreite von 1360 px. Derselbe Abstand gilt links und rechts im Container, zwischen Navigation und Seitenheader sowie zwischen Liste und Angebotsbereich. Die bestehenden Mobilabstände sind zentral abgestuft: 14 px bis 960 px Fensterbreite, 10 px bis 760 px und 8 px bis 390 px. Diese Regel gilt auch ohne geteilte Ansicht.

Seitenheader verwenden zentral `--wc-page-header-height` in `public/assets/design-system/wc-design-system.css`: 160 px über 960 px Fensterbreite, 220 px bis einschließlich 960 px. Damit beginnen Liste und eingebettetes Angebot mit gleich hohen Headern. Flächen verwenden einheitlich `--wc-radius-surface` (Standard: `--wc-radius-sm`, 8 px), auch ältere Angebotsaktionsflächen und Karten. Der Angebotsbereich hat keinen eigenen Rahmen; sein eingebettetes HTML und dessen Body sind transparent und lassen den gemeinsamen Seitenhintergrund durch. Große Kartenschatten werden auf die globale kleine Schattenstufe begrenzt, Angebotsaktionsflächen erhalten wie Listenaktionsflächen keinen Außenschatten. Längere Titel, Beschreibungstexte und Aktionen werden nicht abgeschnitten, sondern bleiben innerhalb des Headers scrollbar und per Tastatur erreichbar.

Zwei volle Inhaltsbereiche benötigen 40 + 1280 + 40 + 1280 + 40 = **2680 CSS-Pixel** verfügbare Fensterbreite. Ab dieser berechneten Grenze öffnen Zeilenklick, Enter/Leertaste und „Angebot öffnen“ in der Angebotsliste das Angebot rechts. Die Liste einschließlich Filter, Eingaben und Scrollposition bleibt geladen. Beim Neuladen wird die offene zweite Ansicht aus dem aktuellen Browser-Verlaufseintrag wiederhergestellt; Angebots-ID, Mandantenparameter und URL-Fragment bleiben erhalten. Auch der Wechsel zur Bearbeitung, Freigabe, PDF-Archivansicht oder Downloadprotokoll wird berücksichtigt. Nach explizitem Schließen wird dieser Zustand gelöscht. Es werden nur Adressen bekannter Ansichtsseiten derselben Herkunft gespeichert, keine Formulareingaben oder POST-Anfragen. Die normale Prüfung der Zugriffsrechte erfolgt bei jedem erneuten Laden. Unterhalb der Grenze bleibt die normale Seitennavigation erhalten. Strg/Cmd-Klick, Download und Bearbeiten in der Liste behalten ihre bisherigen Ziele.

Der rechte Bereich lädt die vorhandene Angebotsroute in einem Frame derselben Herkunft, einschließlich aller URL-Parameter. Berechtigungen, Mandantenkontext, Formulare und CSRF werden weiterhin von der bestehenden Route geprüft. Navigationsleiste und persönlicher Schreibtisch werden im eingebetteten Dokument ausgeblendet. Die zusätzliche Leiste mit der Überschrift „Angebot“ entfällt. Im eingebetteten Dokument ersetzt „In neuem Tab öffnen“ den bisherigen Übersichtsbutton an derselben Position; daneben schließt ein kleines Schließen-Symbol den Bereich. Außerhalb dieser Ansicht bleibt der Übersichtsbutton unverändert. Während des Ladens oder bei Antworten ohne Seitenheader bleiben Öffnen und Schließen als Ersatzaktionen verfügbar. Weitere Rücklinks zur Angebotsliste schließen den Bereich. Beim Schließen oder Wechsel mit geänderten Formularfeldern wird vor dem Verwerfen nachgefragt. Wird das Fenster bei offenem Angebot verkleinert, bleibt dessen Dokument als Overlay erhalten, damit Eingaben nicht verloren gehen.

Bei offenem Angebot wird zusätzlich geprüft, ob rechts daneben Schreibtischbreite und zwei weitere Randabstände passen: 40 + 1280 + 40 + 1280 + 40 + 292 + 40 = **3012 CSS-Pixel**. Ab dieser tatsächlichen Breite erscheint der Schreibtisch automatisch mit 40 px Abstand rechts neben dem Angebot. Klicks in die Liste schließen ihn dann nicht. Auch angedockt kann er über Navbar, Schließen oder Escape ausgeblendet werden. Wird der Platz kleiner, verschwindet ein automatisch eingeblendeter Schreibtisch; ein ausdrücklich manuell geöffneter Schreibtisch bleibt als Fly-in verfügbar. Nach Schließen des zweiten Bereichs dockt der Schreibtisch wieder neben dem Hauptinhalt an, sofern der Platz reicht und er nicht ausdrücklich ausgeblendet wurde. Keine neue Route, Migration oder Erweiterung von CSP/Frame-Rechten erforderlich. Die lokale Browser-Regression `tests/offer_pane_browser_test.js` prüft Grenze, Geometrie, Navigation, Kontextparameter und Eingabeschutz mit Testdaten.

## Tagesübersicht

„Heute dran“ erscheint im Dashboard und im lokalen Mandanten-Arbeitsbereich. Grundlage ist der Kalendertag Europe/Vienna:

- Leads: dem Benutzer verantwortlich zugeordnet, nicht gelöscht/abgeschlossen; Wiedervorlage, ersatzweise Starttermin, liegt spätestens heute. Maßgeblich ist „Abgeschlossen“ im Leadstatus (`lead_statuses.is_closed`); ein gesetzter Abschlusszeitpunkt schließt den Lead ebenfalls aus.
- Ausschreibungen: Benutzer ist Eigentümer oder sein verknüpfter interner Kontakt ist als Innen-/Kundenbetreuer zugeordnet; Abgabefrist spätestens heute. Die Einstellung „Abgeschlossen“ (`tender_statuses.is_final`) bestimmt, welche Stati entfallen; auch eigene und deaktivierte Abschlussstati werden berücksichtigt.
- Freigaben: noch angeforderte Angebote mit einer offenen persönlichen Freigabe gemäß bestehender Kontaktzuordnung. Als abgeschlossen konfigurierte Angebotsstati (`offer_statuses.is_final`) entfallen auch bei noch offenen Freigabeanforderungen. Im lokalen Mandantenmodus bleibt diese bisher nicht freigegebene Fachfunktion ausgeschaltet.

Die Statusverwaltung ist maßgeblich, nicht eine feste Liste technischer Statusschlüssel. Änderungen wirken beim nächsten Laden der Tagesübersicht. Unter **Einstellungen → Ausschreibungsstati** (`/system/settings/tender-statuses`) je Status „Abgeschlossen“ setzen oder entfernen. Für „Nicht angeboten“ das Häkchen setzen, wenn der Vorgang beendet ist. „Aktiv“ steuert separat die Auswahlverfügbarkeit. Bestehende Einstellungen werden nicht automatisch überschrieben; keine Migration nötig. Suche und persönliche angeheftete Verweise behalten abgeschlossene Vorgänge.

Die globale Komponente `wc-agenda` zeigt „Überfällig“, „Heute“ und „Freigaben“ mit Zeit/Datum, Vorgang und Firmenbezug. Jeder Eintrag ist als ganzer Bereich verlinkt; ein separater Öffnen-/Prüfen-Button entfällt. Das Schreibtisch-Plus bleibt eine eigenständige Aktion am rechten Rand auf Höhe der Bezeichnung. Lange Bezeichnungen umbrechen daneben, auch mobil. Fünf Zeilen pro Gruppe sind zunächst sichtbar; weitere können eingeblendet werden. Die Datenabfrage begrenzt jede Vorgangsart auf 20 Einträge und meldet darüber hinausgehende Ergebnisse. Kein erfundener Vollständigkeitszähler. Bei Ladefehlern erscheint kein irreführender Erledigt-Zustand. „Aktualisieren“ lädt neu. Beispiel im Design-System-Katalog unter `#agenda`.

## Speicherung und Berechtigungen

Keine zusätzliche Migration, kein Cronjob und kein externer Runtime-Dienst. Voraussetzung ist die bestehende Migration `299_user_preferences.sql`. In `user_preferences` speichert `workspace.pins.<Mandanten-ID>` nur Typ und Datensatz-ID in Reihenfolge, getrennt je Benutzer. `0` bezeichnet den bisherigen Betrieb ohne Mandantenkontext. Namen und Kontaktdaten werden bei jedem Abruf frisch und berechtigungsgefiltert aufgelöst. Nicht mehr verfügbare Verweise werden nicht angezeigt.

Neue deklarative Routen: GET `/admin/workspace/search`, GET/POST `/admin/workspace/pins`, GET `/admin/workspace/today`. Alle verlangen Login; schreibender Zugriff verlangt zusätzlich CSRF, gültigen aktuellen Workspace und sichtbare Datensätze. Die Revision der gespeicherten Liste verhindert Überschreiben paralleler Änderungen. Veraltete Workspace-Seiten werden mit 409 abgewiesen. Antworten sind `Cache-Control: no-store`. Ansichtswechsel/Impersonation deaktivieren den persönlichen Schreibtisch.

Im Mandantenbetrieb verwenden Leads und Angebote die bestehenden Objekt-/Aktionsfilter. Ausschreibungen bleiben mandanten- und berechtigungsgebunden; ihre Verweise öffnen die bereits abgesicherte Zusammenfassung „Angebote & Ausschreibungen“ beim Kunden, solange der vollständige Ausschreibungsdetailablauf noch nicht mandantenfähig ist. Kunden und Ansprechpartner setzen die vorhandene globale Kundenberechtigung, aktive Mitgliedschaft und eine Mandantenbeziehung voraus. Keine Erweiterung des auswählbaren Firmen- oder Kontaktbestands in Fachformularen.

## Übergabe und Prüfung

Neue Fachlogik liegt in `WorkspaceController`, `WorkspaceEntityService` und `WorkspacePinService`; Darstellung in Views/Frontend-Assets und zentralen Designkomponenten. Keine Erweiterung von `public/index.php` oder Übergangs-Handlern. HTML wird mit bestehenden Escape-Helfern bzw. DOM-Textknoten ausgegeben.

Tests: `workspace_mariadb_test.php` verwendet ausschließlich eine synthetische, nach dem Lauf entfernte Datenbank am lokalen Testsocket. Er prüft Filter, Rechtewiderruf, Mandanten-/Benutzertrennung und Speicherkonflikte. `workspace_controller_test.php` prüft Anfragen einschließlich CSRF und Workspace-Wechsel. `workspace_browser_test.js` prüft Drag-and-drop aller vier Vorgangsarten, Sortieren, Speicherung, Tastatursuche, Fehler, dynamische Zeilen sowie gemeinsame Ausrichtung von Kopfzeile und Inhalt. `workspace_today_browser_test.js` prüft 1920/1440/768/390 px, lange Inhalte, Gruppen, 44-px-Aktionen, Leer- und Fehlerzustände. Zentrale Designprüfung und Grafikprüfung ergänzen die visuelle Abnahme.

Beim Rollback der Oberfläche können die persönlichen Präferenzzeilen bestehen bleiben. Produktive Veröffentlichung und Synchronisierung in separate laufende Webkopien erfolgen im jeweiligen Deployment.

## Rechte Detailansicht für Kunden und Leads

Die Kundenübersicht und Leadübersicht verwenden ebenfalls den gemeinsamen Detailbereich. Bei mindestens 2680 CSS-Pixeln öffnen Kundenname/Details beziehungsweise Lead-Details sowie Zeilenklick und Enter/Leertaste rechts. Bei weniger Platz navigiert die Liste wie bisher zur Einzelansicht. Direkte Bearbeiten-Aktionen öffnen ebenfalls im rechten Bereich. Wird ein bereits geöffneter Bereich durch Verkleinern des Fensters zu breit, bleibt er als Überlagerung mit unveränderten Eingaben geöffnet.

Der Header der eingebetteten Ansicht bietet „In neuem Tab öffnen“ und Schließen. Ungespeicherte Formulareingaben werden beim Schließen oder Datensatzwechsel abgefragt. Kunden und Leads speichern jeweils ihren eigenen Ansichtslink im aktuellen Browser-Verlaufseintrag; Detail- und Bearbeitungsseiten werden nach Neuladen wieder geöffnet. Explizites Schließen entfernt den Zustand. Die Kunden-Livesuche erhält diesen Verlaufseintrag. Die bestehenden Serverrouten prüfen weiterhin alle Berechtigungen.

Die Einbindung erfolgt in den Views `customers/index.php` und `leads/index.php` über `shared/detail-pane.php`. `offer-pane.js` enthält die expliziten Konfigurationen für Angebote, Kunden und Leads; Geometrie, CSS und Schreibtischintegration werden gemeinsam genutzt. Regression: `tests/entity_pane_browser_test.js`, ergänzend `tests/offer_pane_browser_test.js`. Keine neue Konfiguration oder Datenbankmigration.


### Detailseiten aus allen internen Bereichen

Der rechte Bereich steht auf allen internen Seiten mit dem gemeinsamen Seitenlayout bereit. Bei ausreichend Platz öffnen sowohl Detail- als auch Bearbeiten-Links rechts, auch aus Karten, Kunden-Unterseiten und automatisch verlinkten Tabellenzeilen. Das gilt insbesondere für Ansprechpartner (`customer_id` und `id`) und Preisanfragen sowie für alle bestehenden Objektseiten mit `/show` oder `/edit`: Kunden, Adressen, Angebote, Leads, Ausschreibungen, Dokumente, Newsletter, Benutzer/Rollen, Verbesserungsvorschläge und Umsatzbuchungen.

Die Ziele sind in `offer-pane.js` explizit freigegeben und benötigen eine positive Objekt-ID; Ansprechpartner und Kundenadressen zusätzlich eine positive Kunden-ID. Bestehende Zugriffsprüfungen laufen weiterhin beim Laden der originalen Seite. Anlage-, Lösch-, Versand-, Export- und andere Aktionslinks werden nicht als Detailaufruf behandelt. Links mit „neuer Tab“, Download oder gedrückten Modifikatortasten behalten ihre Browserfunktion. Für bewusst eigenständig navigierende Bereiche steht `data-detail-pane-disabled` zur Verfügung.

Die rechte Ansicht merkt sich auch den Wechsel zu einer anderen Objektart, einschließlich Queryparametern und Sprungziel. Schließen oder Wechseln fragt bei ungespeicherten Eingaben nach. Unterhalb der Breitenregel erfolgt der normale Seitenwechsel; Verkleinern eines bereits offenen Bereichs erhält dessen Eingaben als Überlagerung. Die Browserregression `detail_pane_global_browser_test.js` gleicht sämtliche bestehenden `/show`- und `/edit`-Routen mit dem Verhalten ab und prüft zusätzlich Preisanfragen, Ansprechpartner, automatisch erkannte Zeilen, Kontextparameter und Eingabeschutz.


## Interne Preisabfragen im lokalen Mandantenpilot

„Heute dran“ ergänzt die Gruppe „Preisabfragen · Antwort ausstehend“. Dort erscheinen dem aktuellen Benutzer zugeordnete intern bereitgestellte Anfragen ohne eigene Antwort, auch vor ihrer Rückmeldefrist. Der verlinkte Eintrag führt direkt zur Unterhaltung. Nach Antwort entfällt der Hinweis; bis zur Ergebnisübernahme bleibt der Vorgang unter Ausschreibungen → Meine Preisabfragen → Offen sichtbar. Die Anzeige behauptet keinen Ungelesen- oder Zustellstatus.

Voraussetzungen: aktiver lokaler Mandantenpilot, `tenders.view`, gültiger Arbeitsbereich und aktuelles Ausschreibungsleserecht. Zum Antworten gelten die zusätzlichen Schreibrechte des Fachablaufs. Es werden höchstens 20 Hinweise geladen; weitere Anfragen sind im Posteingang erreichbar. Hinweise werden beim Laden oder über Aktualisieren neu ermittelt, ohne Cronjob, E-Mail oder Benachrichtigungstabelle. Ein fehlgeschlagener Teilabruf wird als unvollständige Übersicht kenntlich gemacht. Keine neue Migration oder Produktivbereitstellung.


### Eingegangene Antworten auf eigene Preisabfragen

„Preisabfragen · Ergebnisübernahme ausstehend“ zeigt selbst erstellte interne Anfragen mit einer Antwort des zugeordneten Empfängers. Maßgeblich ist der ursprüngliche Anlagebeleg. Mehrere Antworten erzeugen keinen doppelten Hinweis. „Öffnen“ führt zur Unterhaltung; die Ergebnisübernahme selbst benötigt weiterhin die dort geprüften Schreib- und gegebenenfalls Dokumentrechte. Der Hinweis überträgt keine Rechte und macht den Ersteller nicht zum einzigen zulässigen Bearbeiter.

Unter Ausschreibungen → Meine Preisabfragen → „Meine Anfragen mit Antwort“ steht die vollständige Liste mit Suche und Seiten zur Verfügung. Nach Ergebnisübernahme entfallen Hinweis und Eintrag in dieser Auswahl. Die Empfängeransichten bleiben unverändert. Maximal 20 Hinweise je Gruppe (Antwort beziehungsweise Ergebnisübernahme ausstehend), somit bis zu 40 Preisabfrage-Hinweise pro Abruf. Keine neue Migration oder Zustellung per E-Mail/Push; weiterhin ausschließlich lokaler Pilot.


### Ausschreibungsfreigaben im persönlichen Schreibtisch

„Heute dran“ zeigt im lokalen Mandantenpilot die neue Gruppe „Ausschreibungen · Freigabe ausstehend“. Sie enthält persönlich zugewiesene offene Entscheidungen mit aktuellen Ausschreibungs-/Dokumentleserechten und Freigaberecht Stufe 3. Zusätzlich gelten `tenders.view`, aktive Mitgliedschaft und gültiger Arbeitsbereich. Die Anzeige basiert auf derselben Abfrage wie „Meine Freigaben“ und erweitert keine Berechtigung.

„Prüfen“ öffnet den bestehenden Freigabevorgang. Angezeigt werden Ausschreibung, Unternehmen, Regel und Einreichfrist; ohne Frist erscheint „Offen“. Auch zukünftige und überfällige Einreichfristen bleiben in dieser Freigabegruppe mit ihrem tatsächlichen Datum. Die Hinweise lassen sich nicht als dauerhafte Favoriten anheften. Bestehende Aufgaben-, Angebots- und Preisabfragegruppen bleiben erhalten.

Höchstens 20 Freigabehinweise je Abruf; weitere Vorgänge stehen unter Ausschreibungen → Meine Freigaben bereit. Beim Laden oder Aktualisieren verschwinden entschiedene Runden und entzogene Rechte. Es gibt kein automatisches Live-Polling und keinen Versand. Fehler beim Teilabruf kennzeichnen die Übersicht als unvollständig. Keine neue Migration, Rechtevergabe oder Produktivbereitstellung.


### Leistungsgruppen anheften und in ein Angebot einfügen

Seit 10.11.2026 lassen sich Leistungsgruppen über das Plus im Gruppenkopf der Angebotsbausteine anheften (Karte „Leistungsgruppe“ mit Titel, Kunde und Angebotsnummer). Ist ein bearbeitbares Angebot desselben Mandanten geöffnet, auch im rechten Detailbereich, zeigt die Karte „In dieses Angebot einfügen“. Damit wird der aktuelle Stand der Gruppe als neue Leistungsgruppe am Ende kopiert. Leistungsgruppen erscheinen nicht in der Schnellsuche und nicht unter „Heute dran“. Gespeichert wird wie bisher nur der Verweis (`service_group` und ID); Lesbarkeit, Papierkorb und Mandant werden bei jedem Abruf neu geprüft. Details: [leistungsgruppe-kopieren.md](leistungsgruppe-kopieren.md).

