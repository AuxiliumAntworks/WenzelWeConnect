# Unternehmensadressen verwalten

## Kundenformular: Reiter und Speichern

Die Kundenanlage und -bearbeitung gliedert sich über die globale `wc-tabs`-Navigation in **Stammdaten**, **Finanzen**, **Unternehmensstruktur**, **Angebote & Darstellung**, **Logistik**, **Status & Notizen** und bei bestehenden Kunden **Zugänge**. Die aktiven Bereiche verwenden `wc-section` mit dem bestehenden `wc-form-grid`; der Reiter **Finanzen** umfasst mehrere gleichrangige Sections. Mobil ist die Reiterleiste horizontal scrollbar. Die bisherigen Hauptakkordeons entfallen auf ausdrücklichen Nutzerwunsch; Positionsdetails innerhalb von Preislisten bleiben aufklappbar.

**Zum Übersicht** steht einmal im gemeinsamen Seitenkopf und führt bei bestehenden Kunden zur Kundenübersicht (`/system/customers/show?id=…`), bei Neuanlage zur Kundenliste. **Speichern** und **Änderungen speichern** bleiben nach erfolgreicher Speicherung in der Bearbeitung und erhalten den ausgewählten Reiter. Der Server akzeptiert dafür nur bekannte Reiterkennungen, keine freien Rücksprung-URLs. Die gemeinsame Speicherbestätigung erscheint nach dem Rücksprung. Zugangs- und Preislistenaktionen behalten separate Formulare und Endpunkte; nach ihren bisherigen Erfolg-/Fehlerrückmeldungen wird **Zugänge** angezeigt.

Reiter unterstützen Pfeiltasten, Pos1/Ende, Enter/Leertaste und Browser-Zurück/Vorwärts. Vorhandene Sprungziele wie `#customer-load-securing` und `#customer-company-hierarchy` aktivieren den zugehörigen Reiter. Native Formularvalidierung zeigt und fokussiert das erste fehlerhafte Feld, auch bei Fehlern in mehreren ausgeblendeten Reitern. Der Reiterwechsel erhält Eingaben, Dateifelder und Formularzuordnungen. Firmen-, Ansprechpartner- und Länder-Livesuche sowie Schreibsperren bleiben erhalten.

Gemeinsam bereitstellen: `app/Views/customers/form.php`, `app/Services/CustomerFormService.php` und das neue Asset `public/assets/admin/customer-form-tabs.js` (Version 1). Keine Migration. Lokale Regression: `tests/customer_form_sections_test.php`, `tests/customer_form_sections_browser_test.js`, `tests/customer_form_invalid_reveal_test.js` und `tests/customer_creation_identity_test.php`. Die Browser-Fixture enthält ausschließlich synthetische Daten. Noch nicht produktiv bereitgestellt.

## Weiterer Firmenname bei Zusatzadressen

**Bei SQLSTATE 42S22 / fehlendem `name_addition`:** Migration `362_customer_address_name_addition.sql` auf der Zieldatenbank ausführen und die Spalte prüfen. Die automatische Schemaergänzung benötigt `ALTER`-Rechte und ersetzt die Deployment-Migration nicht. Die Kompatibilitätskorrektur in `CustomerAddressEditService.php` prüft vor dem Schreiben, ob die Spalte tatsächlich vorhanden ist. Fehlt sie und ist **Weiterer Firmenname** leer oder nicht übermittelt, bleiben Anlage und Bearbeitung einschließlich Entfernen einer TL-Nummer möglich. Nichtleere Zusatznamen führen vor dem Schreiben zu einem konkreten Migrationshinweis; Adresse und externe Zuordnungen bleiben bei der Ablehnung unverändert. Nach der Migration den Vorgang erneut speichern. Lokal mit verweigerter automatischer Schemaergänzung und wiederholter Migration geprüft; keine produktive Migration oder Bereitstellung im Rahmen dieser Fehlerkorrektur.

**Adresse anlegen/bearbeiten** enthält bei **Name/Firma** das optionale Feld **Weiterer Firmenname** (bis 255 Zeichen). Der Wert gehört zur jeweiligen Zusatzadresse in `customer_addresses.name_addition`, unabhängig vom Firmenzusatz im Kundenstamm. Er wird beim Anlegen und Bearbeiten gespeichert, beim Öffnen geladen und kann geleert werden. Bereits geöffnete ältere Formulare ohne das Feld erhalten vorhandene Werte.

Bereitstellung: `CustomerAddressEditService.php`, `CustomerAddressSchemaService.php`, `app/Views/customer-addresses/edit.php` und Migration `362_customer_address_name_addition.sql` gemeinsam ausliefern. Migration 254 betrifft ausschließlich `customers`; für Zusatzadressen ergänzt Migration 362 die Spalte nur, falls sie fehlt. Der vorhandene Schema-Check sichert sie ebenfalls ab. Keine Übernahme bestehender Kunden-Zusätze in Zusatzadressen und keine Änderung von Importen oder Ausgaben.

Prüfung: View-Regression (leere/lange Werte, Sonderzeichen, Label), isolierter MariaDB-Test (Anlegen, Laden, Ändern, Leeren, Altformulare, wiederholte Migration, Rollback und bestehende Zugriffsprüfungen). Das Feld wurde auf der angefragten Seite bei 1440/390 px mit globalem `wc-form-grid`/`wc-field` visuell geprüft; kein Seitenüberlauf. Kein produktiver Speichertest.

Die Bereichsüberschriften im Kundenformular zeigen Titel und Beschreibung ohne Feldanzahl. Das gilt für Kundenanlage und Bearbeitung; die fachliche Angabe „2 Zugänge“ bleibt erhalten.

## Kundenformular: Finanzen

Der Reiter **Finanzen** gliedert sich in gleichrangige globale Sections: **Register & Steuerdaten** beziehungsweise **Vereinsregister**, **Profil**, **Finanzdaten** und **Zahlungsbedingungen**. BMD-Debitorennummer, Netto-Zahlungsziel, Fakturenlauf und Skontostaffel stehen gemeinsam bei den Zahlungsbedingungen. Bei bestehenden Kunden stehen UID und Ausnahmegrund im Registerbereich; bei Neuanlage bleiben sie in den Stammdaten. Das Sprungziel `#customer-edit-register` und die Speicheraktionen bleiben erhalten.

Die Auswahl **Kundenart** steuert die Sichtbarkeit sofort und beim erneuten Laden:

- **Unternehmen:** UID, UID-Ausnahmegrund, Firmenbuchnummer und OpenFirmenbuch-Link; kein Vereinsregister.
- **Verein:** ausschließlich Vereinsregister/ZVR und die Vereinssuche; UID, UID-Ausnahmegrund und Firmenbuch werden ausgeblendet.
- **Privatperson:** sämtliche Registerfelder und zugehörigen Prüf-/Suchaktionen ausgeblendet, wie ausdrücklich vereinbart.
- **Virtuelle Holding** (Code `virtual_holding`, Migration 550, Nutzerentscheidung 26.11.2026): wie Privatperson keine UID und keine Firmenbuchnummer; ohne UID wird der UID-Ausnahmegrund **Virtuelle Holding** gespeichert.
- **Nicht zugeordnet** oder weitere selbst angelegte Kundenarten: Unternehmensfelder als bisheriger Standard; Vereinsregister ausschließlich beim stabilen Code `association`.

Umbenennen oder Deaktivieren einer bereits zugeordneten Kundenart ändert diese Zuordnung der Register nicht. Maßgeblich sind stabile Codes, keine bearbeitbaren Bezeichnungen. Beim Umschalten bleiben Eingaben im Browser erhalten. Verborgene Felder werden nicht übermittelt und blockieren keine Pflichtfeld- oder UID-Syntaxprüfung. Der Server erhält dazu bereits gespeicherte Registerwerte und ignoriert für verborgene Felder auch Werte aus alten/manipulierten Formularen. Ausblenden löscht keine Registerdaten.

Neue Vereine und Privatpersonen können ohne verborgene UID-Angabe angelegt werden. Wenn keine UID und kein bisheriger Ausnahmegrund vorliegen, wird entsprechend `association` beziehungsweise `private_person` als UID-Ausnahmegrund gespeichert. Bei Unternehmen bleiben UID-/Ausnahmegrundprüfung und Dublettenschutz erhalten. Bestehende Registerdaten und Importabläufe werden nicht nachträglich bereinigt.

Auch **Zahlungsbedingungen** gehört als Zwischenüberschrift in diesen gemeinsamen Bereich: Netto-Zahlungsziel, Fakturenlauf und die mehrstufige Skontostaffel stehen direkt unter den Finanzdaten. Skontostufen lassen sich weiterhin hinzufügen und entfernen; bestehende Werte und die Begrenzung auf zehn Stufen bleiben erhalten.

Darstellung mit globalem `wc-section` und `wc-form-grid`; Bereitstellungsumfang siehe „Reiter und Speichern“. PHP-Formularregression und Browserregression `tests/customer_form_sections_browser_test.js` prüfen die Zusammenführung; synthetische Desktop-/Mobilprüfung einschließlich Tastatur, Validierungsöffnung und Feldsprungziel erfolgreich. Lokal umgesetzt, noch nicht produktiv bereitgestellt.

## Kundenformular: Bezeichnungen und Seitenkopf

Bei der Bearbeitung zeigt der gemeinsame Seitenkopf die Hauptkundennummer als Dachzeile und die Kundenbezeichnung als Titel. Die zusätzliche Namens-/Nummernleiste entfällt; **Speichern** steht neben dem bisherigen Rücksprung im Seitenkopf. Die untere Speicheraktion bleibt erhalten.

Die **Hauptkundennummer ist beim Bearbeiten nicht änderbar**. Sie erscheint auf ausdrücklichen Nutzerwunsch im selben Feldstil wie die editierbaren Angaben (`uk-input` mit `readonly`, ohne übermittelten Feldnamen). Das ist eine auf diese Hauptkundennummer begrenzte Ausnahme zur Anzeigevorgabe `wc-field__value` in `_docs/grafik-und-designregeln.md`, Abschnitt „Formulare“, damit Schrift, Hintergrund, Höhe und Rahmen zu den benachbarten Feldern passen. Beim Speichern wird die Nummer nicht aktualisiert; fehlende, leere oder manipulierte Formularwerte sowie ältere Fehlerwiederherstellungen können sie nicht ersetzen. Die bisherige Nummernvergabe bei Neuanlage bleibt erhalten.

Im Stammdatenraster stehen auf Desktop zuerst **Kundenbezeichnung** und Hauptkundennummer, danach **Rechtlicher Name** und **Ergänzender Firmenname**, in der dritten Zeile **Kundenart**. Mobil stehen diese Felder in derselben Reihenfolge untereinander. Kundenbezeichnung, rechtlicher Name und Kundenart sind Pflichtfelder, auch bei Neuanlage. Bestehende Kunden ohne rechtlichen Namen müssen ihn beim nächsten manuellen Speichern ergänzen. Leere oder nur aus Leerzeichen bestehende Werte werden serverseitig abgewiesen; die anderen Eingaben bleiben für die Korrektur erhalten. Keine automatische Änderung bestehender Daten oder Importregeln.

Gemeinsam bereitstellen: `app/Views/customers/form.php`, `app/Services/CustomerFormService.php` und `app/Helpers/admin.php`. Der vorhandene `page_start()`-Helper reicht eine optionale Dachzeile an den gemeinsamen Header weiter. Keine Migration und keine CSS-/JS-Änderung erforderlich. Lokal umgesetzt, noch nicht produktiv bereitgestellt.

## Kundenformular: Stammdaten und Logistik

Unter **Unternehmen → Bearbeiten** stehen Hauptadresse und allgemeine Kontaktdaten im Bereich **Stammdaten**. **Logistik** fasst die bisherigen Logistikportale und Logistikanweisungen zusammen: SN-/TL-Kundennummern stehen vor der Lieferausstattung der Hauptadresse, Ladezeiten je Werktag einschließlich ergänzender Hinweise sowie Ladungssicherung mit Text und Bildern. Die gemeinsame View gilt auch für die Kundenanlage.

Die beiden bearbeiteten Bereiche verwenden `wc-accordion` und `wc-form-grid`. Stammdaten bleiben anfangs geöffnet, Logistik geschlossen. Verborgene SN-/TL-Adressreferenzen werden weiterhin unverändert mitgesendet. Der bestehende Direktlink `#customer-load-securing` öffnet den Logistikbereich; ungültige Felder öffnen weiterhin ihren Bereich. Feldnamen, Werte, Bildfunktionen, Berechtigungen und Speicherverarbeitung bleiben erhalten.

Bereitstellungsumfang siehe „Reiter und Speichern“; keine Migration. Regression: `php tests/customer_form_sections_test.php`, Layout-Fixture: `tests/support/customer_form_sections_page.php` (synthetische Daten, ohne Datenbank). Lokal umgesetzt, noch nicht produktiv bereitgestellt.

## Unternehmensliste nach Adresse filtern

Unter **Unternehmen → Suche & Filter** stehen PLZ, Ort, Land und Bundesland zur Verfügung. PLZ und Ort suchen nach Teilbegriffen in der Hauptadresse des Unternehmens; führende Nullen bleiben erhalten. Land wird über die gemeinsame Länder-Livesuche gewählt. Bundesländer/Regionen können auch ohne Land ausgewählt werden; nach einer Länderauswahl stehen nur passende Regionen zur Verfügung. Ein Länderwechsel entfernt eine nicht mehr passende Bundeslandauswahl. Unternehmen ohne zugeordnetes Bundesland erscheinen nur bei ungefilterter Bundeslandauswahl.

Die vier Filter werden miteinander und mit den bisherigen Filtern kombiniert. Livesuche, Sortierung, Alphabet, Seitenwechsel, gespeicherte Filter und **Ergebnis als Excel** übernehmen sie. **Suche zurücksetzen** entfernt sie wieder. Die Suche bezieht sich auf Unternehmensstammdaten, nicht auf zusätzliche Lade-/Lieferadressen.

Bereitstellung: `CustomerListService`, `AdminFilterRouteService`, `app/Views/customers/index.php` und `public/assets/admin/customer-list.js` (Version 3) sowie `public/assets/admin/mobile-entity-lists.css` (Version 15) gemeinsam ausliefern. Die Unternehmensebene der Filter liegt über den folgenden Aktionsbuttons, damit Auswahllisten anklickbar bleiben. Die vorhandenen Länder-/Bundeslandkataloge und `customers.region_id` werden genutzt; keine neue Migration oder Route.

## TL-/BMD-Nummer für Niederlassungen und Zusatzadressen

Unter **Unternehmen → Adressen → Bearbeiten** enthält der Bereich **Translogica** jetzt die **TL-/BMD-Nummer** der jeweiligen Niederlassung beziehungsweise Zusatzadresse. Vorhandene aktive TL-Zuordnungen werden geladen; führende Nullen bleiben erhalten. Die technische TL-Adressreferenz wird im aktuellen Formularstand als verborgenes Feld mitgeführt.

Die Nummer gehört zur ausgewählten Adresse, nicht automatisch zur Hauptadresse. Bereits bei einer anderen Adresse belegte TL-Kundennummern werden mit der bestehenden Eindeutigkeitsprüfung abgewiesen. Adressdaten, Shipping.net- und TL-Zuordnung werden gemeinsam in der vorhandenen Transaktion gespeichert. Ältere geöffnete Formulare ohne TL-Felder lassen die TL-Zuordnung unverändert. Inaktive TL-Zuordnungen erscheinen nicht wieder als vorbelegte Nummern.

Wird die sichtbare **TL-/BMD-Nummer** geleert, deaktiviert das Speichern die bisherige TL-Zuordnung dieser Zusatzadresse auch dann, wenn das verborgene Feld noch eine technische Adressreferenz enthält. Die inaktive Zuordnung bleibt für historische Bezüge erhalten. Die Hauptadress-Zuordnung und andere Niederlassungen bleiben unverändert; eine bereits dort hinterlegte Nummer muss nicht zusätzlich an der Niederlassung eingetragen werden. Diese Behandlung gilt für die Adressbearbeitung, nicht für Import- oder allgemeine Zuordnungsaufrufe. Korrektur bereitstellen: `app/Services/CustomerAddressEditService.php`; keine Migration.

Berechtigung: weiterhin `customers.edit`, POST mit CSRF-Prüfung. Keine neue Route, Migration oder externe Verbindung; kein Rückschreiben nach Translogica. Gemeinsam bereitstellen: `app/Services/CustomerAddressEditService.php`, `CustomerExternalNumberService.php`, `CustomerExternalMappingService.php` und `app/Views/customer-addresses/edit.php`. Die neue Option zum Aktualisieren der bestehenden Zuordnung wird ausschließlich für die Adressbearbeitung verwendet; andere Aufrufer behalten das bisherige Verhalten für mehrere Adressreferenzen.

Regression: `php tests/customer_address_translogica_mariadb_test.php` verwendet ausschließlich die isolierte lokale MariaDB mit temporären synthetischen Daten. `php tests/customer_address_translogica_view_test.php` prüft die Formularausgabe; `tests/support/customer_address_translogica_page.php` liefert eine datenbankfreie Layout-Fixture. Lokal umgesetzt, noch nicht produktiv bereitgestellt.

## Routen im Register Adressen

Der Adresszähler im Register und in der Übersicht zählt die Hauptadresse aus dem Kundenstamm plus alle Zusatzadressen. Ein Unternehmen ohne Zusatzadressen zeigt daher **1**.

SN- und TL-Adressnummern sind in Kundendetail, Adressliste und den Bearbeitungsformularen für Unternehmen und Zusatzadressen ausgeblendet. SN-/TL-Kundennummern bleiben sichtbar. Vorhandene Adressnummern werden in den Formularen unsichtbar mitgeführt; gespeicherte Zuordnungen und Import-/Umsatzlogik bleiben erhalten. Keine Datenbereinigung oder Migration. Bereitstellung: `app/Views/customers/show.php`, `app/Views/customers/form.php`, `app/Views/customer-addresses/index.php` und `app/Views/customer-addresses/edit.php` gemeinsam ausliefern.

Gespeicherte Unternehmensrouten stehen unter **Adressen**, unmittelbar nach der Adressliste. Der separate Reiter „Routen“ entfällt. Die Routen-Kachel in der Übersicht und bisherige Links mit `#customer-routes` oder `#customer-tab-routes` öffnen weiterhin diesen Bereich. Bei schmalen Fenstern bricht die Unternehmensregisterleiste um; horizontales Scrollen ist nicht erforderlich. Routenfunktionen und Berechtigungen bleiben unverändert.

## Einmalige Bereinigung inaktiver Unternehmen am 16.09.2026

Auf ausdrücklichen Auftrag wurden 15.019 inaktive Unternehmen ohne fachliche Nutzung samt zugehörigen UID-Prüfeinträgen, Umsatzdatensätzen und technischen Importbezügen entfernt. 420 inaktive Unternehmen mit Verknüpfungen blieben erhalten; aktive und gesperrte Unternehmen sowie fachliche Vorgänge wurden nicht verändert. Diese freigegebene Datenbereinigung erweitert nicht die reguläre Löschfunktion für Zusatzadressen.

Sicherungstabellen in `wenzel_db` mit Präfix `zz_cleanup_20260916_` enthalten die entfernten Zeilen und den vorherigen Stand der betroffenen UID-Prüfläufe. Nicht automatisch löschen oder als operative Importquelle verwenden. Schutzregeln, genaue Mengen, Validierung, SQL und Rücknahme sind im [Bereinigungsprotokoll](../_docs/bereinigung-inaktive-unternehmen-2026-09-16.md) dokumentiert. Erneute Quellimporte können gelöschte Unternehmen wieder anlegen; die Bereinigung ist keine dauerhafte Importsperre.

## Kundenanlage: UID oder Ausnahmegrund

Bei manueller Neuanlage über `/admin/customers/create` ist für Unternehmen sowie nicht zugeordnete/weitere Kundenarten eine UID erforderlich. Liegt keine UID vor, muss unter **UID / Ausnahmegrund** eine der Kategorien **Kleinunternehmer**, **Verwaltungsorganisation**, **Verein** oder **Privatperson** gewählt werden. Für ausdrücklich als Verein oder Privatperson geführte Kunden gilt die oben beschriebene Registersteuerung. Die Wahl deaktiviert UID-Eingabe und Registerprüfung. Der Grund wird in `customers.uid_absence_reason` gespeichert und in den Kundenstammdaten angezeigt. Dies ist eine vom Benutzer angegebene Kategorie, keine automatische steuerliche Einstufung.

Das Backend prüft dieselbe Regel vor Upload und Kundenspeicherung; ein direkter POST umgeht sie nicht. Eingaben bleiben bei Ablehnung erhalten. Wird später eine UID ergänzt, wird der bisherige Ausnahmegrund gelöscht. Soll eine vorhandene UID entfernt werden, ist ein Grund erforderlich. Historische Kunden ohne UID und ohne dokumentierten Grund bleiben bearbeitbar, damit das Update die Stammdatenpflege nicht blockiert. Die Regeln betreffen den manuellen Formularablauf einschließlich Anlage aus dem Newsletter; Importabläufe werden nicht nachträglich umklassifiziert.

Voraussetzung ist Migration `326_customer_uid_absence_reason.sql`. Ohne die Spalte darf ein gewählter Ausnahmegrund nicht stillschweigend verloren gehen; die Speicherung meldet die fehlende Migration.

## Adressdubletten bei Neuanlage

Während der Eingabe von Straße, PLZ, Ort und Land erfolgt eine Suche in den Hauptadressen sowie sämtlichen vorhandenen Zusatzadressen (unter anderem Niederlassungen, Lade- und Lieferadressen). Eindeutige Treffer sperren die Neuanlage zusätzlich serverseitig vor dem Speichern. Die vorhandene Sperre für eine bereits verwendete UID bleibt bestehen.

Als eindeutig gilt eine übereinstimmende vollständige Adresse einschließlich Land und gleicher Kunden-/rechtlicher Firmenname beziehungsweise Name der Zusatzadresse. Firmen- und Straßenzusätze müssen ebenfalls übereinstimmen. Groß-/Kleinschreibung, Umlaute/Umschreibung, übliche Straßenabkürzungen und Länderaliase werden normalisiert. Unterschiedliche Hausnummern und numerische Einheiten wie `8/1`, `8-1` und `81` werden nicht gleichgesetzt. Bei gleicher Anschrift, aber abweichendem Firmennamen oder Zusatz erscheint lediglich ein Hinweis. Unvollständige Adressen liefern keine vermeintlich eindeutige Dublette.

Treffer verlinken zum bestehenden Unternehmen, bei Zusatzadressen zum Adressreiter, jeweils in einem neuen Fenster/Tab. Das aktuelle Formular und Eingaben bei abgelehntem Speichern bleiben erhalten. Die Suche berücksichtigt auch vorhandene inaktive Unternehmen; sie legt keine neuen Daten an und führt keine automatische Zusammenführung durch. Der POST-Endpunkt `/admin/customers/address-duplicates` benötigt `customers.edit` und CSRF. Die serverseitige Prüfung bleibt wirksam, wenn JavaScript oder die Livesuche ausfallen.

## Zusatzadresse löschen

Die Aktion **Adresse löschen** steht mit der Berechtigung `customers.edit` an drei Stellen zur Verfügung:

- Unternehmen → Adressen → jeweilige Zusatzadresse
- Zentrale Adressverwaltung unter `/admin/customer-addresses`
- Bearbeitung einer bestehenden Adresse

Nach Bestätigung wird eine nicht verwendete Zusatzadresse dauerhaft entfernt. Die Hauptadresse aus dem Unternehmensstamm wird darüber nicht gelöscht. Ein abgebrochener Bestätigungsdialog führt keine Aktion aus. Die Löschung erfolgt ausschließlich per POST mit CSRF-Prüfung und kontrolliert die Zugehörigkeit der Adresse zum angegebenen Unternehmen serverseitig.

## Verknüpfte Adressen

Verweise aus Angeboten, Ansprechpartnern, Leads, Routen, Kundenzugängen, externen Systemzuordnungen oder Import-/Buchungshistorie verhindern die Löschung. Die Rückmeldung nennt den betroffenen Bereich. Auch inaktive Zuordnungen werden geschützt. Fremdschlüssel mit `ON DELETE SET NULL` oder `CASCADE` dürfen keine historischen Bezüge unbemerkt entfernen. Zusätzlich werden ältere Adressverweise ohne Fremdschlüssel erkannt, insbesondere die Abhol-/Lieferadressen in `customer_request_access_tokens` und Adressen in `customer_routes`.

Vor einer erneuten Löschung die genannten Verknüpfungen fachlich prüfen und gegebenenfalls über ihre jeweilige Verwaltung korrigieren. Historische Adressen mit weiterhin benötigten Verweisen bleiben erhalten. Die Löschfunktion verschiebt keine Zuordnung auf die Unternehmenshauptadresse und verändert keine Umsatzdaten.

## Betrieb und Nachvollziehbarkeit

Die Funktion verwendet die bestehende Datenbankstruktur; es ist keine Migration erforderlich. Die Referenzprüfung liest Metadaten aus `information_schema.COLUMNS` und `information_schema.KEY_COLUMN_USAGE`. Fehler während der Prüfung führen zum Abbruch, nicht zu einer ungeprüften Löschung. Änderungen laufen in einer Transaktion; technische Fehler gehen an den bestehenden globalen Fehlermonitor.

Erfolgreiche Löschungen werden als `customer.address_deleted` mit dem vorherigen Adressstand im bestehenden Änderungsprotokoll erfasst. Es gibt für diese Funktion keinen Papierkorb. Auf Produktionsdaten wurden bei der Entwicklung keine Löschungen ausgeführt.


## Kundenart in den Stammdaten

Bei Anlage und Bearbeitung ist **Stammdaten → Kundenart** ein Pflichtfeld. Startwerte sind **Unternehmen**, **Verein** und **Privatperson**. Die Kundenübersicht zeigt die gespeicherte Art. Bestehende Datensätze ohne Kundenart werden durch Migration 364 als **Unternehmen** eingeordnet. Bereits ausdrücklich zugewiesene Kundenarten bleiben erhalten. Bei manueller Neuanlage mit einer verwendeten UID wird automatisch **Unternehmen** (`company`) gesetzt – im Browser bei Eingabe/Übernahme der UID und serverseitig auch ohne JavaScript oder bei abweichendem POST. Ohne UID muss eine Kundenart gewählt werden. Eine durch Ausnahmegrund oder Kundenart deaktivierte UID wird nicht verwendet. Bestehende Kunden werden durch ihre UID nicht automatisch umklassifiziert.

Unter **Einstellungen → Grundeinstellungen → Kundenarten** (`/system/settings/customer-types`) lassen sich Bezeichnungen, Reihenfolge und Aktivierung pflegen sowie weitere Werte anlegen. Niedrigere Sortierwerte erscheinen zuerst. Die Verwaltung benötigt `settings.view` zum Lesen und zusätzlich `settings.edit` zum Speichern; Schreibzugriffe sind CSRF-geschützt. Übersicht sowie Desktop- und Mobilmenü verwenden denselben `SettingsNavigationCatalog` und dieselbe Mandantenaufbereitung.

Der Katalog und `customers.customer_type_code` gelten wie die übrigen Kundenstammdaten mandantenübergreifend. Stabile Codes erhalten Zuordnungen bei Umbenennungen. Inaktive Arten sind für neue Zuordnungen gesperrt, bleiben aber beim bisher zugeordneten Kunden sichtbar und unverändert speicherbar. Entfernen erfolgt über Deaktivierung; ein Löschen mit Verlust bestehender Zuordnungen ist nicht vorgesehen. Die leere Option **Bitte auswählen** erfüllt die Pflicht nicht; eine vorhandene Zuordnung kann im Formular nicht ersatzlos entfernt werden. Ältere Formulare ohne dieses Feld erhalten eine vorhandene gültige Zuordnung. Fehlt auch im Bestand die Art, ist eine Auswahl vor dem nächsten Speichern erforderlich. Ist **Unternehmen** deaktiviert, ist eine Neuanlage mit UID erst nach Reaktivierung dieser Art möglich.

**Virtuelle Holding** (seit 26.11.2026, alle Mandanten): Sie ist immer Konzernspitze. Sie kann bei anderen Unternehmen als Muttergesellschaft gewählt werden, hat selbst aber keine Muttergesellschaft. Ist beim Speichern eine übergeordnete Gesellschaft gesetzt, wird nicht gespeichert und die Meldung „Eine Virtuelle Holding kann keine Muttergesellschaft haben …“ erscheint (bestehender Fehlerweg der Unternehmensstruktur). Hierarchie, Umsatzmodul und Translogica-Import bleiben sonst unverändert. Migration 550 stellt einen vorher über die Einstellungen angelegten, noch unbenutzten Eintrag „Virtuelle Holding“ (Code `type_…`) auf `virtual_holding` um. Diese Kundenart nicht erneut über die Einstellungen anlegen, denn Ausblenden und Mutterregel greifen nur beim festen Code.

Kundenart und UID-Ausnahmegrund bleiben getrennt gespeichert. Seit der kundenartabhängigen Registersteuerung benötigen Vereine und Privatpersonen keine Eingaben in ausgeblendeten UID-Feldern; ein fehlender Ausnahmegrund wird bei fehlender UID passend ergänzt. Bei Unternehmen bleibt die ausdrückliche UID-/Ausnahmegrundprüfung bestehen. Andere Pflichtfelder, Dublettenprüfung und Berechtigungen bleiben erhalten.

Für Pflichtfeld und UID-Automatik gemeinsam bereitstellen: `app/Services/CustomerFormService.php`, `app/Views/customers/form.php`, `app/Views/customers/uid-absence.php` und `public/assets/admin/customer-creation-validation.js` (Version aus dem Dateiinhalt, seit 26.11.2026 statt fest „3“). Vorhandene Migration 363 ist Voraussetzung; es ist keine neue Migration erforderlich. Fehlende Kundenartenstruktur verhindert die Speicherung mit einem Migrationshinweis. Pflichtfeldfehler erhalten die übrigen Eingaben. Die automatisch bestimmte Art bleibt auch nach weiteren Validierungsfehlern erhalten. Registersteuerung, UID-Dublettenschutz und Berechtigungen gelten weiter.

### Bereitstellung der Kundenarten

Vor der Nutzung zuerst `_database/migrations/363_customer_types.sql`, danach `_database/migrations/364_customer_types_existing_companies.sql` ausführen. Die Migration legt `customer_types` an, ergänzt die nullable Spalte `customers.customer_type_code` und fügt die drei Startwerte hinzu. Wiederholte Ausführung erhält gepflegte Bezeichnungen, Aktivierungen und Zuordnungen. Migration 364 setzt beim vorhandenen Kundenbestand ausschließlich leere oder fehlende Kundenarten auf `company` (Unternehmen), unabhängig von Status oder Mandant. Sie ändert keine anderen Stammdaten und keinen Standardwert für künftige Neuanlagen. Regulär einmalig über den Migrationenlauf ausführen; ein manuelles erneutes Ausführen würde zwischenzeitlich neu hinzugekommene oder ausdrücklich geleerte Zuordnungen ebenfalls als Unternehmen einordnen. Keine Runtime-DDL, neuen Secrets oder externen Dienste. Ohne Migration ist das Auswahlfeld deaktiviert und die Katalogpflege gesperrt; direkte Zuordnungsversuche werden mit Migrationshinweis zurückgewiesen.

Bereitzustellen sind der neue `CustomerTypeService`, `CustomerTypeSettingsController`, die View `settings/customer-types.php` sowie die angepassten Routen, der Navigationskatalog, `CustomerFormService`, `CustomerShowService`, `CustomerVatRequirementService` und die Kunden-Views. Keine neuen CSS-/JS-Assets. Lokal implementiert und geprüft; noch nicht produktiv bereitgestellt.


### Bereitstellung der gegliederten Registerbereiche

Zusätzlich zum Kundenarten-Paket die neue `CustomerRegisterPolicy`, die angepasste `CustomerFormService` und `app/Views/customers/form.php`, die Teilviews `finance.php`, `uid-fields.php`, `uid-absence.php` sowie `public/assets/admin/customer-creation-validation.js` und `customer-form-tabs.js` gemeinsam bereitstellen. Beide geänderten Assets werden mit Version `v=2` eingebunden. Keine zusätzliche Datenbankmigration für die Bereichsgliederung; Kundenarten setzen Migration 363 und UID-Ausnahmegründe Migration 326 voraus. Migration 364 bleibt die separat beauftragte Bestandszuordnung. Lokal geprüft, noch nicht produktiv ausgerollt.
