# Frachtimport: fehlende Angaben im Formular

Stand 20.10.2026: isoliert implementiert und lokal geprüft; Paket im normalen Projektordner für den Nutzerupload bereitgestellt. Kein Upload durch den Agenten, keine produktive Abnahme.

## Verhalten

Auftrag: Bei „Matrix importieren“ auf `/system/offers/freight?offer_id=693&block_instance_id=9666` fehlende Angaben vor dem Weitergehen anzeigen. Ergänzender globaler Nutzerauftrag: fehlendes Formularfeld rot umranden und zum Feld springen.

Die Importprüfung markiert alle fehlenden Pflichtangaben und fokussiert das erste betroffene sichtbare Feld in Formularreihenfolge. Die Fehlermeldung steht daneben; der Importbereich bleibt offen, Eingaben bleiben erhalten. Bei Korrektur wird die Markierung entfernt. Absenderland verwendet dafür das sichtbare Suchfeld. Ein bewusst geleertes Land wird nicht beim Verlassen stillschweigend wieder mit AT gefüllt; die bestehende initiale Vorbelegung bleibt erhalten.

Dieselbe Vorprüfung greift vor „Mit KI erkennen“. Eine ausgewählte Datei ersetzt dabei weiterhin den Tabellentext. Datei-/Formatprüfung, klassische Erkennung und KI-Verarbeitung bleiben in ihren bestehenden Diensten. Diese Arbeit repariert nicht die parallel bearbeitete klassische Erkennung.

Serverseitig erfolgt die Prüfung nach den vorhandenen Zugriffs-, Kontext- und CSRF-Prüfungen. Fehlende Angaben liefern HTTP 422 mit demselben Formular, ohne Import-/Provideraufruf und ohne Fehlerweiterleitung. Ein Dateifeld kann nach einem serverseitigen Fehler technisch nicht wiederbefüllt werden; dann fordert die Meldung zur erneuten Auswahl auf. Im normalen Browserpfad bleibt die Auswahl erhalten, weil nicht abgeschickt wird.

## Globales Muster und Grenzen

Die Vorgabe steht in `AGENTS.md` und `_docs/grafik-und-designregeln.md`, Abschnitt „Formulare“. Die gemeinsame `wc-design-system.css` markiert sichtbare WC-/UIkit-Eingabefelder mit `aria-invalid="true"` rot, auch im Fokus. Die bestehende wichtige Fokusrahmenregel erfordert an dieser eng begrenzten Fehlerregel ebenfalls `!important`.

Der automatische Feldsprung und die fachliche Pflichtfeldprüfung sind in diesem Paket für das Frachtimportformular angebunden. Andere Bestandsformulare sind damit nicht pauschal auf vollständige Pflichtfeldprüfung und Feldsprung umgebaut oder abgenommen. Die gemeinsame rote Fehlerdarstellung gilt auch dort, sofern die Felder bereits `aria-invalid="true"` verwenden.

Vorhandenes `wc-form-grid`, UIkit-Hinweise, `page_back_action()` im gemeinsamen Kopf und alle Speicheraktionen bleiben erhalten. Die bestehenden Gestaltungsmittel der Frachtseite wurden nicht umgestaltet. Der Grafikprüfer meldet weiterhin 468 projektweite Risikosignale; dies ist keine vollständige Designabnahme des übrigen Systems.

## Uploadumfang

Diese fünf Laufzeitdateien gehören zusammen:

1. `app/Services/OfferFreightImportValidation.php` (neu)
2. `public/assets/admin/offer-freight-import-validation.js` (neu)
3. `public/assets/design-system/wc-design-system.css`
4. `app/Views/offers/freight.php`
5. `app/Http/Controller/OfferSettingsController.php`

Neue Service-/Assetdateien zuerst bereitstellen, anschließend CSS, View und Controller. Keine Migration, keine neue Einstellung und kein Job erforderlich. Das neue JavaScript hat eine Inhaltsversion; die gemeinsame CSS-Datei wird im bestehenden Layout bereits mit Inhaltsversion eingebunden.

Zusätzlich im Projekt: neue Validierungssuite und lokaler Test-Router, Ergänzung der bestehenden View-Testfixture, globale Vorgaben, dieses Dokument, Changelog und Nachweise unter `_manual/nachweise/fracht-import-pflichtfelder-20261020/`. Test-Router und synthetische Prüfdateien nicht auf den Produktivserver hochladen.

Vor der Bereitstellung wurden Controller, View, Save-Service, KI-Controller, bisheriges KI-JavaScript und gemeinsame CSS-Datei erneut per SFTP ausschließlich gelesen und mit dem Projekt verglichen: alle identisch. Änderungen dieses Pakets wurden erst danach übernommen. Die bestehenden Erkennungsdateien wurden nicht geändert. Der parallele Chat kann dieselbe View oder denselben Controller bearbeiten; vor späterem Upload immer den aktuellen gemeinsamen Projektstand verwenden, keine ältere externe Vollkopie darüberlegen.

## Prüfnachweise

- `php tests/offer_freight_import_validation_test.php`: sieben Pflichtfelder, Leerraum und Array-Eingaben, Datei-/Textalternative, Aktionsbegrenzung, sicherer Entwurf ohne Tokens; tatsächliche View mit 422, offenem Bereich, serverseitiger Fehlermarkierung, leeren Länder-/Lademittelwerten, erhaltenen Daten und HTML-Escaping.
- `php tests/offer_freight_texts_view_test.php` und `php tests/offer_freight_save_dock_view_test.php`: bestehende Texte, Matrixzustände, Aktionen, Formularzugehörigkeit und Kopfrücksprung.
- `php tests/freight_matrix_ai_controller_test.php`: bestehender KI-Controller mit isoliertem Provider-Doppel, Vorschau ohne Schreiben und Fehlerfälle.
- `php tests/offer_freight_save_dock_test.php`: Speichern/Wiederladen, Statuswechsel, aktuelle Rollen einschließlich Sysadmin, gesperrte Angebote, Objektbezug und atomarer Rollback.
- PHP-Syntax der geänderten Laufzeitdateien und des Test-Routers sowie JavaScript-Syntax bestanden.
- Browser: echte Fracht-View mit synthetischen Daten auf Desktop und bei 390 × 844 Pixeln; gesamte Formularfläche, leere/befüllte Felder, lange Texte, Fehlerkorrektur, beide Importaktionen bei fehlenden Angaben und Reihenfolge beim erneuten Prüfen visuell bzw. per DOM geprüft. Rote Rahmenfarbe einschließlich Fokus: `rgb(180, 35, 24)`. Mobile Sprungposition des ersten Fehlers: 400 Pixel bei 844 Pixeln Ansichtshöhe; kein horizontaler Überlauf. Ein Kopfrücksprung auf beiden Größen.
- Vollständige direkte Eingabe erreichte den isolierten POST-Empfang mit erhaltenen Daten. Kein operativer Import, kein Versand und kein Aufruf eines externen KI-Providers.

Die neue reine Eingabeprüfung führt keine Datenbank-, Schema-, Datei- oder Netzabfragen aus; sie prüft eine feste kleine Feldmenge. Die vorhandenen Zugriffsprüfungen bleiben erhalten. Keine zusätzliche Schleife über Matrixdatensätze und kein neues Caching. Keine gemessene Verbesserung der Gesamtantwortzeit behauptet.

## Sicherheit und offene Abnahme

Keine neuen Rechte, Routen, Mandantenzuordnungen oder Betriebsfreigaben. Serverseitige Validierung bleibt verbindlich; Browserprüfung dient der Bedienung. Werte werden beim Anzeigen escaped, Entwürfe übernehmen nur bekannte Formularfelder und keine Tokens/Uploadpfade.

NIS2-Bezug im engen Umfang: sichere Eingabeverarbeitung, bestehender Zugriffsschutz und Vermeidung unbeabsichtigter Import-/Provideraktionen. Offizielle Grundlagen: [EU-Richtlinie, Artikel 21](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de) sowie [österreichisches NISG 2026, insbesondere §§ 24, 32 und 51](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065), RIS-Fassung am 20.10.2026 geprüft. Die EUR-Lex-Seite war beim Abruf durch eine technische Schutzseite eingeschränkt. Keine Aussage zur rechtlichen Betroffenheit des Unternehmens oder zur NIS2-Konformität.

Offen nach Nutzerupload:

- Tatsächlich ausgelieferte neue Asset-URLs, Initialisierung und rote Fehlermarkierung nach normalem Neuladen prüfen.
- Fehlerfall ohne produktives Absenden auf der Zielseite sowie Desktop/Mobil gegen den aufgenommenen Bestand prüfen. Produktiv wurden bisher nur der ursprüngliche Desktopablauf und Dateien lesend aufgenommen.
- Vollständiger produktiver Import oder Browser-Dateiupload wurde in diesem Paket nicht getestet. Die Datei-/Textalternative ist durch isolierte Serverprüfungen abgedeckt. Der Test-Router ersetzt nicht den vollständigen produktiven Controller-Bootstrap.

Rückweg: nur diese fünf Dateien auf den zuvor gesicherten, mit eventuellen Paralleländerungen abgeglichenen Stand zurückführen; keine Datenbank zurückspielen. Keine produktiven Daten wurden durch dieses Paket verändert.
