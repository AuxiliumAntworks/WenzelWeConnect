# Angebotsdetail: gemeinsamer Aktionskontext aus der vollständigen Momentaufnahme

Stand 14.10.2026. Zwei vorbereitete Laufzeitklassen sind lokal geprüft und im Projektordner zum Nutzerupload bereitgestellt. Kein Upload, keine Routenumschaltung, Aktivierung oder produktive Abnahme.

## Verhalten und Bestand

Die vollständige Bestandsansicht `offers/show.php` verwendet Leistungsgruppenformulare und Baustein-Entfernen-Links. Beide benötigen denselben berechtigten Angebotsstand. `TenantOfferShowBindings::fromOverview()` erzeugt beide bestehenden Präsentationsbezüge ausschließlich aus einer `TenantOfferShowOverview`-Momentaufnahme und dem aktuell geprüften Arbeitsbereich. Mandant und Angebot müssen übereinstimmen; bei aktiven Leistungsgruppen müssen deren Revision und die Entfernen-Revision identisch sein. Ungültige, fehlende oder gemischte Stände führen vor der Signierung zum Fehler. Der Sitzungsschlüssel wird nur bei Bedarf neu erzeugt und sonst beibehalten. Die Signaturen erteilen keine Rechte; die jeweiligen Schreibdienste prüfen Mandant, Akteur, Sperren und Version erneut.

Der bestätigte Entwurfsübergang bleibt erhalten: offene Gruppenformulare werden nur im selben Benutzer-, Mandanten-, Angebots- und Arbeitsbereichskontext wiederhergestellt. Ohne Gruppenbearbeitungsrecht oder technische Gruppenfreigabe entsteht kein Gruppenformular. Entfernen-Links bleiben für die bestehende sichtbare Bausteinaktion vorbereitet, aber der Schreibdienst weist fehlende Bearbeitungsrechte ab. Auch bei deaktivierter Gruppenfunktion bleibt der eigene Bausteinbezug erhalten.

`TenantOfferShowActionContext::data()` führt zuerst die bereits geprüfte automatische Struktur-/Einleitungspflege mit den bestehenden Berechtigungen aus, lädt danach die vollständige autorisierte Lesemomentaufnahme und bindet beide Aktionsbezüge an deren aktuelle Revision. Es übernimmt fachliche Pflegehinweise und Abschnittsfehler. Ein fremder oder fehlender Arbeitsbereich wird vor der Pflege abgewiesen. Diese vorbereitete Klasse wird noch von keiner HTTP-Route aufgerufen.

## Grenze vor der vollständigen Ansicht

Die aktuell ausgelieferte Route `/system/offers/show` führt bei eingeschaltetem Mandanten-Lesemodus noch über `OfferReadController` in die verkürzte Ansicht `tenancy/offer-detail`. Die ursprüngliche vollständige Ansicht liegt unter `offers/show.php`; ihr Legacy-Aufrufer `OfferController::offerShow()` führt vor der Ausgabe noch eigene ungebundene Abfragen und Nebenwirkungen aus. Zudem zeigen mehrere dortige Aktionen auf noch nicht mandantenbezogen abgeschlossene Routen, etwa Dokumente/Download-Protokoll, Notizen, Bausteinbearbeitung/-laden/-verschieben/-leeren und operative Auftragsdaten. Das vorliegende Paket aktiviert deshalb keinen vollständigen Detailaufruf und behauptet keine sichere Gesamtansicht. Nächster fachlich vollständiger Schritt: sämtliche sichtbaren Aktionen mit aktuellem Mandanten-/Objektrecht im selben Seitenkontext anbinden, danach den vollständigen Originalaufbau mit allen Zuständen gegen den ausgelieferten Bestand prüfen und die Route zusammenhängend umstellen.

## Upload und Rückweg

Nur diese zwei neuen Laufzeitdateien in der Reihenfolge der Prüfsummenliste `angebotsdetail-gemeinsamer-aktionskontext-upload.json` hochladen:

1. `app/Views/TenantOfferShowBindings.php`
2. `app/Tenancy/TenantOfferShowActionContext.php`

Voraussetzung sind die bisherigen Pakete für Detailmomentaufnahme, automatische Pflege, Gruppenformulare, Entfernen-Links und Altlinkübergang. Auf dem Server waren die abgefragten Vorgängerdateien beim lesenden Abruf vor und nach dieser Arbeit vorhanden und zum Projekt-Ausgangsstand gleich; die zwei neuen Dateien fehlten. Es werden keine bestehenden Routen, Ansichten, Layouts, CSS-/JavaScript-Dateien, Einstellungen, Jobs oder PDFs geändert. Keine Migration. Tests und Nachweise müssen nicht auf den Webserver. Das kumulierte Backendmanifest bleibt keine Erlaubnis zu einem Gesamtprojektupload.

Vor Upload das Nichtvorhandensein der neuen Dateien dokumentieren. Rückweg vor späterer Aktivierung: die ungenutzten zwei Dateien entfernen; keine Datenbankwiederherstellung. Nach einer späteren Aktivierung nur mit dem dann gemeinsam geprüften Seiten-/Routenpaket zurückgehen, ohne Mandantengrenzen oder inzwischen gespeicherte Daten zu umgehen. Den produktiven Dateistand und laufende Formulare vor Aktivierung erneut prüfen.

## Prüfung

Einheitstest: gemeinsame Formular-/Linksignierung, dieselbe Revision nach der Pflege, Schlüsselwiederverwendung und Ersetzung ungültiger Schlüssel, Entwurfsisolation, reine Leserechte, abgeschaltete Gruppenfunktion, abweichende Mandanten/Arbeitsbereiche und abweichende Revisionen. Aufrufreihenfolge Pflege vor Momentaufnahme und Übernahme von Fehlern geprüft. Sechs geänderte/neue PHP-Dateien bestehen Syntaxprüfung.

Fokussierter nativer MariaDB-Lauf auf synthetischen Daten: acht unveränderte aktuelle Serverreferenzen der Leistungsgruppen einschließlich aktiver und historisch deaktivierter Zeilen, ausgeschalteter Funktion, Sperre, reinem Leserecht, Sysadmin ohne Einzelgrant/Mitgliedschaft, Konto-/Rollenentzug und parallelem Commit. Für jede autorisierte Momentaufnahme wurden die signierten Gruppenfelder und alle Entfernen-Links kryptografisch gegen dieselbe Revision, den tatsächlichen Akteur, Mandanten, Arbeitsbereich und die Instanz geprüft. Die bestehende Angebots-Workflowgrenze bestand. Die Leser bleiben schreibfrei; keine produktiven Aktionen.

Der breitere unveränderte Testverbund bricht vor den neuen Gruppenfällen bei `Existing caller changed: daily-empty` in der alten Prüflistenreferenz ab. Der aktuelle Code und seine Referenz weichen dort bereits vor diesem Paket auseinander. Dieser Fehler wurde nicht durch Abschwächen der fachlichen Prüfung übergangen; der neue fokussierte Runner lässt nur jene unabhängige Alt-Referenz aus und führt echte Bestands-/Rechte-/Momentaufnahmetests aus. Die Prüflistenreferenz ist vor einer Gesamtaktivierung separat auf den aktuellen fachlichen Bestand abzugleichen.

Keine Oberfläche wird in diesem Paket geändert; visuelle Desktop-/Mobil- und Zielsystemabnahme der vollständigen Seite bleiben offen. Der tatsächlich ausgelieferte Zielstand ist nicht geprüft. Prüflogs: `../_docs/pruefnachweise/angebotsdetail-gemeinsamer-aktionskontext/`.

## Sicherheit und NIS2

Technischer Beitrag: ein konsistenter Angebotsdatenstand, aktuelle Mandanten-/Objektberechtigung vor Präsentationsbindung, Erhalt von HMAC-Sitzungsbezug, Transaktions- und Konkurrenzschutz der vorhandenen Schreibdienste. Kein neuer Secret-Typ, Dienst, Lieferkettenbaustein oder externer Runtime-Endpunkt. Die bestehenden MFA-/Geräteregeln bleiben Voraussetzung; Betreiber sichern Dateien, überwachen Fehler und behandeln Vorfälle nach `07-sicherheit-und-notfall.md`.

Offizielle Grundlagen am 14.10.2026 im Arbeitspaket erneut abgeglichen: [NIS2-Richtlinie](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de), insbesondere Artikel 20/21/23 (EUR-Lex-Volltextabruf durch Browserprüfung begrenzt), und [NISG 2026 im RIS](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065), Anwendungsbereich §§ 24–28 sowie Inkrafttretens-/Übergangsbestimmungen § 51. Betreiberbetroffenheit und organisatorische Pflichten bleiben separat zu klären; keine Konformitätsbehauptung.

## Nachtrag 14.10.2026: Prüflistenreferenz abgeglichen

Die oben dokumentierte `daily-empty`-Abweichung betraf ausschließlich die eingefrorene Testreferenz `tests/support/OfferValidationChecklistReference.php`: sichtbare Tagespreis-Meldungs- und Aktionstexte verwendeten noch „LTL/FTL“ statt der aktuell verbindlichen „Teilladung/Komplettladung“-Bezeichnungen. Diese Texte sind an den unveränderten aktuellen Laufzeitcode angepasst; Prüfregeln, Datenabfragen und Berechtigungen der Referenz bleiben gleich. Auch der zuvor im Test nicht erreichte grüne Komplettladungstext ist abgeglichen.

Der vollständige native Verbund `tests/tenant_offer_show_service_groups_mariadb_test.php` bestand danach erneut mit synthetischer, ausschließlich lokal per Socket erreichbarer MariaDB: 23 exakte Prüflistenvergleiche, 21 Adapterfälle, alle acht Gruppenfälle und die Angebots-Workflowgrenze. Protokoll: `../_docs/pruefnachweise/angebotsdetail-prueflistenreferenz/test-final.log`. Der bisherige Referenz-Blocker ist damit erledigt. Die darüber stehenden Grenzen zur vollständigen HTTP-Ansicht, Altaktionen und produktiven Abnahme bleiben bestehen. Keine Laufzeit-, Schema-, Oberflächen- oder Routendatei geändert; kein Serverupload nötig.
