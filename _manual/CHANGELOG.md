## 30.09.2026 – Verantwortliche als Initialen in der Leadübersicht

Die Spalte „Verantwortlich“ in `/system/leads` zeigt Initialen in Vorname-/Nachname-Reihenfolge, z. B. „WM“ für Werner Moritz. Der vollständige Name bleibt als zugänglicher Name und UIkit-Tooltip erhalten; der neutrale globale `Ui::button` macht ihn per Tastaturfokus und Klick/Antippen erreichbar, ohne den Zeilenlink auszulösen. Fehlende Verantwortliche erscheinen weiter als „—“. Namensdaten, Suche, Filter und Detailansicht bleiben unverändert. Die Darstellung nutzt `PersonNameService::initials()` und behandelt auch bereits formatierte Nachname-/Vorname-Labels und Umlaute. Tooltip-Inhalte werden als Text maskiert.

PHP-/JS-Syntax, Namen-, Leadzeitraum- und Verantwortlichenfiltertests sowie Design-System-Audit bestanden; Grafikcheck weiterhin 465 Bestandssignale. Desktop/Mobil mit synthetischen Daten bei 1440/780/390/320 px geprüft: Initialen, vollständiger Tooltip, Tastaturfokus, Klick ohne Navigation, mindestens 44 px Klickfläche, fehlende Zuordnung, Sonderzeichen und Leerzustand. Bestehende Browserregression erweitert; Browserprüfungen über den verbundenen Browser, Node-Browserskript nicht separat ausgeführt. Die bereits dokumentierten mobilen Tabellenprobleme mit langen Betreffen bleiben außerhalb dieses Auftrags offen. Keine vollständige Testsuite oder echte Touchgeräteprüfung.

Für die Bereitstellung `app/Services/PersonNameService.php` und `app/Views/leads/index.php` gemeinsam aktualisieren. Keine Migration oder Assetänderung. Lokal umgesetzt, noch nicht produktiv bereitgestellt.

## 30.09.2026 – Leadübersicht mit Details-Icon

In `/system/leads` entfallen die zeilenweisen Aktionen „Bearbeiten“ und „Löschen“. „Details“ verwendet das vorhandene Lupen-Icon als gemeinsamen `Ui::button`-Icon-Button mit Tooltip und zugänglichem Namen; Detailziel und Zeilenlink bleiben erhalten. Bearbeiten und Löschen in der Detailansicht bleiben unverändert. Die bestehende Auswertung-Verknüpfung wurde erhalten. Für die Bereitstellung genügt `app/Views/leads/index.php`; keine Migration und keine Assetänderung. Lokal umgesetzt, nicht produktiv bereitgestellt.

PHP-/JS-Syntax, Zeitraum-/Gruppierungs-, Verantwortlichenfilter- und Mail-Strukturtests sowie Design-System-Audit bestanden. Grafikcheck: 465 Bestandssignale. Browserprüfung mit synthetischen Daten bei 1920/1440/1024/780/390/320 px für aktive, gelöschte und leere Listen: keine Bearbeiten-/Löschen-Aktion, korrekter Details-/Zeilenlink, Icon ohne sichtbaren Text und 44 × 44 px Klickfläche. Desktop/Mobil visuell geprüft; Tastaturfokus und Enter-Navigation geprüft. Bestehende Browserregression erweitert; Prüfungen über den verbundenen Browser durchgeführt, das Node-Browserskript nicht separat ausgeführt. Keine vollständige Testsuite oder produktive Abnahme.

Offener Bestandsbefund außerhalb der Button-Änderung: Die Liste bleibt mobil eine horizontal scrollbare Tabelle; sehr lange Betreffe erzeugen hohe Zeilen, Statuslabels können ungünstig umbrechen. Keine Anpassung der Tabellenstruktur oder globalen Styles in diesem Auftrag; vollständige mobile Richtlinienkonformität wird daher nicht behauptet.

## 30.09.2026 – Kundenart verpflichtend und UID-Neuanlage als Unternehmen

Kundenart bei Anlage und Bearbeitung als Pflichtfeld gekennzeichnet und mit nativer sowie serverseitiger Validierung abgesichert. Die leere Option heißt „Bitte auswählen“. Bestehende gültige Zuordnungen bleiben bei älteren Formularen ohne Feld erhalten; fehlende Bestandszuordnungen müssen ergänzt werden. Eine explizit geleerte oder ungültige Art wird vor Speicherung abgewiesen, Eingaben bleiben zur Korrektur erhalten.

Bei manueller Neuanlage mit verwendeter UID setzt der Browser unmittelbar den stabilen Code `company` (Unternehmen), auch bei programmatischer Übernahme oder Wiederherstellung der UID. Der Server erzwingt dieselbe Zuordnung vor der Registersteuerung, unabhängig von fehlender/abweichender Kundenart im POST. Bereits gespeicherte Kunden werden nicht automatisch umklassifiziert. Deaktivierte, nicht übermittelte UID-Felder lösen keine Zuordnung aus; ohne UID ist eine Kundenart auszuwählen. Katalogaktivierung bleibt verbindlich: Eine deaktivierte Unternehmensart muss vor UID-Neuanlage reaktiviert werden. Keine Änderung von Importen, Bestandsdaten, UID-/Dublettenschutz oder Berechtigungen.

Bestehendes `wc-form-grid`/`wc-field` und `uk-select` verwendet; Feldposition bleibt erhalten. Gemeinsam bereitstellen: `CustomerFormService.php`, `customers/form.php`, `customers/uid-absence.php` und `customer-creation-validation.js?v=3`. Keine neue Migration; vorhandene Migration 363 ist Voraussetzung. Handbuch `24-unternehmensadressen.md` aktualisiert. Lokal umgesetzt, noch nicht produktiv bereitgestellt.

Prüfung: PHP-/JS-Syntax, Formularstruktur, Service-Tests mit echten Speichervorgängen, fehlender/geleerter Art, älteren Formularen, UID-Automatik trotz abweichender Art, umbenanntem Katalog, inaktivem Unternehmen, fehlendem Schema und Eingabewiederherstellung bestanden. Bestehende Identitäts-/Kundenarten-/Registertests bestanden. Browser bei 1440/800/390/320 px: Pflichtfeld, sofortige und programmatische UID-Zuordnung, Wiederherstellung, Ausnahmegrund, unveränderte Bestandsarten, Validierungsfokus über Reiter, lange Namen, leere Zustände, eingeschränkter Kontext und Formularabläufe bestanden. Desktop/Mobil visuell mit synthetischen Daten geprüft. Design-System-Audit bestanden; Grafikcheck unverändert 465 Bestandssignale. Keine vollständige Testsuite, produktive Abnahme oder externe VIES-Abfrage; zuvor dokumentierte ältere Strukturtestbefunde bleiben offen.

## 30.09.2026 – Ruhigere Formatierung der Lead-Auswertung

Die Live-Ansicht zeigte viele schwebende Zahlenbuttons, hohe Tabellenzeilen und unterschiedlich breite Datumsfelder. Die Auswertung verwendet nun flache, unterstrichene Zahlenlinks mit den vorhandenen UIkit-Link-/Abstandsklassen innerhalb der gemeinsamen `wc-table`. Nullwerte sind zurückhaltend dargestellt, Summen bleiben fett. Zahlenzellen verzichten auf doppelte Innenabstände; die Klickfläche bleibt bei den geprüften Breiten mindestens 44 × 44 px. Namen erhalten eine eigene Spaltenbreite. Datumsfelder verwenden gleich große Drittel des gemeinsamen `wc-form-grid`, Aktionen stehen auf Eingabehöhe. Keine neue CSS-Variante, keine Änderung globaler Styles oder fachlicher Abfragen.

Desktop und Mobil visuell mit synthetischen Daten geprüft; Browsermessungen bei 320/390/800/960/1200/1440 px ohne Seiten-/Tabellenüberlauf, einschließlich langer Namen und erreichbarer Zahlenlinks. Tastaturfokus und Aufruf der Unternehmensliste geprüft. PHP-Syntax, Lead-Regression, JS-Syntax und Design-System-Audit bestanden; Grafikcheck unverändert 465 Bestandssignale. Browserregression um Klickflächen/Schatten und gleich breite Datumsfelder ergänzt, in dieser Sitzung über den verbundenen Browser geprüft statt als eigenständiges Node-Skript ausgeführt. Keine vollständige Testsuite und keine produktive Abnahme der Änderung.

Bereitstellung: Für diese reine Formatierung `app/Views/leads/statistics.php` aktualisieren; vorhandene Drilldown-Implementierung vorausgesetzt. Keine Migration und kein Asset-Update. Lokal umgesetzt, nicht produktiv bereitgestellt.

## 30.09.2026 – Klickbare Leadanzahlen mit Unternehmensliste

Anzahlen und Summen der Lead-Auswertung öffnen eine neue Unternehmensübersicht, gefiltert nach Mitarbeiter, Lead-Art und bisherigem Zeitraum. Jedes Unternehmen erscheint einmal mit Kundennummer, Anzahl passender Leads, letztem Lead-Datum und Link zur Unternehmensseite. Gleichnamige Firmen bleiben getrennt, Nullwerte zeigen einen Leerzustand. Rücksprung über `page_back_action()` erhält Zeitraum und Mandant. Globale Buttons, Tabellen und Zeilenlinks verwendet; responsive Darstellung ohne neue CSS-/JS-Assets.

Neue GET-Route `/system/leads/statistics/companies` mit `customers.view`, bestehendem Controller, Erweiterung des Auswertungsdienstes und eigener View. Geteilte Sichtbarkeits- und Art-Prädikate verhindern Abweichungen zwischen Matrix und Detailabfrage. Datum und Statusumfang bleiben unverändert. Keine Migration, keine Änderung des Frontcontrollers. Handbuch `36-lead-auswertung.md` ergänzt; Controller, Service, beide Views und Routendatei gemeinsam bereitstellen.

PHP-/JS-Syntax, Aggregation/Unternehmensgruppierung, ungültige Filter, leere Zellen, Routenrechte und isolierte MariaDB-Mandantenregression bestanden. Browserprüfung mit synthetischen Daten bei 320/390/800/960/1200/1440 px: Klickpfad, Rücksprung, Mandantenparameter, Tastatur, lange Namen, Leerzustand und kein horizontaler Überlauf; Desktop/Mobil visuell geprüft. Design-System-Audit erfolgreich, Grafikcheck weiterhin 465 Bestandssignale. Browserregression erweitert. Lokal umgesetzt, nicht produktiv bereitgestellt; keine vollständige Testsuite.

## 30.09.2026 – Kundennummer im einheitlichen Formularfeldstil

Die schreibgeschützte Hauptkundennummer in der Kundenbearbeitung verwendet auf ausdrücklichen Nutzerwunsch denselben `uk-input`-Stil wie die benachbarten Felder. Schrift, Schriftstärke, Höhe, Innenabstand, Rahmen und Hintergrund stimmen überein. Natives `readonly` erhält den Schreibschutz; das Feld hat keinen übermittelten Namen. Der bestehende serverseitige Schutz bleibt unverändert. Leere Nummern zeigen weiterhin „Noch keine Kundennummer“ als Platzhalter.

Begrenzte, vom Nutzer gewünschte Ausnahme zu `_docs/grafik-und-designregeln.md`, Abschnitt „Formulare“ (`wc-field__value` für nicht editierbare Werte): ausschließlich dieses Feld verwendet das vorhandene Eingabemuster, um die beanstandete abweichende Formatierung zu beheben. Keine neuen Styles, keine Änderung der globalen Richtlinie oder unbeteiligter Anzeigen. Handbuch `24-unternehmensadressen.md` aktualisiert.

PHP-Syntax, Formularstruktur und Browserregression bei 1440/800/390/320 px bestanden: berechnete Feldformatierung verglichen, Schreibversuch ohne Wertänderung, keine Übermittlung der Nummer, leere/befüllte Zustände, Reiter und Header geprüft. Desktop/Mobil anhand synthetischer Screenshots visuell geprüft. Design-System-Audit bestanden; Grafikcheck unverändert 465 Bestandssignale. Keine vollständige Testsuite oder produktive Abnahme. Für diese Korrektur nur `app/Views/customers/form.php` bereitstellen; vorherige serverseitige Schutzänderung muss vorhanden sein. Keine Migration oder Assetänderung. Lokal umgesetzt, noch nicht produktiv bereitgestellt.

## 30.09.2026 – Hauptkundennummer in der Bearbeitung schreibgeschützt

Auf Nutzerkorrektur erscheint die Hauptkundennummer beim Bearbeiten als nicht editierbarer Wert über das gemeinsame `wc-field__value`-Muster. Position neben der Kundenbezeichnung bleibt erhalten. `CustomerFormService` ignoriert übermittelte Nummern bei bestehenden Kunden und nimmt die Spalte grundsätzlich nicht in das UPDATE auf; auch alte Fehlerwiederherstellungen können die angezeigte Nummer nicht ersetzen. Fehlende/leere POST-Werte löschen keine Nummer. Bestehende Nummernvergabe bei Neuanlage unverändert.

Service-Regression mit fehlender, leerer, fremder und bereits belegter Nummer sowie Fehlerwiederherstellung bestanden; Kundenarten-/Register- und Formularstrukturtests ebenfalls. Browserregression bei 1440/800/390/320 px mit Bearbeitung, Anlage, Leerzustand, eingeschränktem Kontext und langen Namen bestanden; Nummer wird in der Bearbeitung nicht übermittelt. Desktop/Mobil visuell anhand synthetischer Screenshots geprüft. PHP-Syntax, Diff-Prüfung und Design-System-Audit bestanden; Grafikcheck unverändert 465 Bestandssignale. Keine produktive Abnahme und keine vollständige Testsuite; zuvor dokumentierte ältere Strukturtestbefunde bleiben offen.

Handbuch `24-unternehmensadressen.md` ergänzt. `app/Views/customers/form.php` und `app/Services/CustomerFormService.php` gemeinsam bereitstellen; keine Migration oder Assetänderung. Lokal umgesetzt, noch nicht produktiv bereitgestellt.

## 30.09.2026 – Kundenbezeichnung, Pflichtname und Seitenkopf

Kundenformular auf Nutzerwunsch angepasst: **Kundenname** heißt **Kundenbezeichnung**. Desktopzeilen: Kundenbezeichnung zuerst neben der weiterhin bearbeitbaren Hauptkundennummer; danach rechtlicher Name und ergänzender Firmenname; danach Kundenart. Mobil gleiche Reihenfolge untereinander. **Rechtlicher Name** ist in Anlage/Bearbeitung nativ und serverseitig verpflichtend; direkte POSTs mit fehlenden, leeren oder nur aus Leerzeichen bestehenden Werten werden vor Upload/Speicherung abgewiesen. Eingaben werden zur Korrektur wiederhergestellt. Bestehende Datensätze und Importregeln werden nicht automatisch geändert.

Beim Bearbeiten ersetzt die Kundennummer die Dachzeile „Kunden“, die Kundenbezeichnung den Titel „Kunde bearbeiten“. Die separate Namens-/Nummernleiste entfällt. Ihre Speicheraktion steht im gemeinsamen Header nach dem bestehenden `page_back_action()`-Rücksprung; untere Speicheraktion bleibt erhalten. Gemeinsames `wc-form-grid`, `wc-field` und Standard-Header verwendet. `page_start()` um optionale Dachzeile erweitert, unveränderte Standardwerte für bisherige Aufrufe. Keine neue Fachlogik im Frontcontroller, keine CSS-/JS-Änderung und keine Migration.

Prüfung: PHP-/JS-Syntax, Formularstruktur, echte Service-Speicherung und Validierungsablehnung mit Datenwiederherstellung, Kundenarten-/Registerregression und Pflicht-Außendienst bestanden. Browserregression mit synthetischen Daten bei 1440/800/390/320 px: Header, Feldpositionen, Anlage/Bearbeitung, Leerzustand, eingeschränkter Kontext, lange Namen, Reiter, separate Formulare und Pflichtfeldfokus erfolgreich; Kundenanlage-/Registerbrowserregression ebenfalls bestanden. Desktop/Mobil anhand Screenshots visuell kontrolliert; lange mobile Header verwenden den globalen Scrollbereich. Design-System-Audit erfolgreich, Grafikcheck weiterhin 465 Bestandssignale. Zwei ältere Strukturtests bleiben wegen bereits überholter Erwartungen offen: `customer_form_new_structure_test.php` sucht ausgelagertes UID-Markup direkt in der Hauptview, `customer_order_access_test.php` erwartet die frühere Accordion-Darstellung/Bezeichnung. Keine vollständige Testsuite oder produktive Abnahme; Produktivseite über Webzugriff nicht erreichbar.

Handbuch `24-unternehmensadressen.md` aktualisiert. Gemeinsam bereitstellen: `app/Views/customers/form.php`, `app/Services/CustomerFormService.php`, `app/Helpers/admin.php`. Lokal umgesetzt, noch nicht produktiv bereitgestellt.

## 30.09.2026 – Finanzbereiche und Register nach Kundenart

Kundenbearbeitung im Reiter **Finanzen** in gleichrangige globale Sections für Register, Profil, Finanzdaten und Zahlungsbedingungen gegliedert. Vereinsregister/ZVR und Vereinssuche erscheinen ausschließlich bei **Verein**. UID, Ausnahmegrund, Firmenbuchnummer und OpenFirmenbuch erscheinen bei **Unternehmen** sowie als Rückfall für nicht zugeordnete/weitere Arten. Bei **Privatperson** werden alle Registerfelder ausgeblendet (ausdrückliche Nutzerentscheidung). Der Wechsel reagiert unmittelbar auf die Kundenart, auch bei Neuanlage. Neue Teilviews `finance.php` und `uid-fields.php`, `wc-section`/`wc-form-grid`, keine verschachtelten Sections oder lokalen Styles. Register-/Finanzfelder, Skontostaffeln, Tabnavigation, Rücksprung und Speicheraktionen bleiben erhalten; technische Versionsangabe aus dem sichtbaren UID-Hinweis entfernt.

`CustomerRegisterPolicy` erhält serverseitig verborgene Bestandswerte, auch bei alten oder manipulierten POSTs. Neue Vereine/Privatpersonen ohne UID und Ausnahmegrund erhalten den passenden Ausnahmegrund, damit unsichtbare UID-Pflichtfelder keine Speicherung verhindern. Die UID-Prüfung für Unternehmen bleibt bestehen. Verborgene Registerwerte werden beim Typwechsel nicht gelöscht. Client deaktiviert verborgene Felder und deren Validierung, blendet Prüfaktionen aus und ignoriert laufende VIES-Antworten bei inzwischen deaktivierter UID. Stabile Kundenart-Codes sichern das Verhalten bei Umbenennung und Deaktivierung.

Handbuch `24-unternehmensadressen.md` aktualisiert. PHP-/JS-Dateien gemeinsam bereitstellen, Assetversionen `customer-creation-validation.js?v=2` und `customer-form-tabs.js?v=2`; keine weitere Migration. Lokal umgesetzt, nicht produktiv bereitgestellt.

Prüfungen: PHP-/JS-Syntax, echte Service-Speicherung mit Typwechsel, Schutz verborgener Daten, Neuanlage von Verein/Privatperson ohne UID und unveränderte UID-Pflicht für Unternehmen; bestehende Kundenarten-, Anlage- und Formularstrukturtests bestanden. Neue Browserregression bei 1440/800/390/320 px mit Anlage/Bearbeitung, Leerzustand, eingeschränktem Kontext und allen Kundenarten; Sichtbarkeit, FormData, flache Sections, Wertbeibehaltung beim Wechsel, ausgeblendete UID-Validierung und Skontostaffeln bestanden. Bestehende Browserregressionen für sämtliche Formularreiter, erste ungültige Eingabe und Kundenanlage bestanden. Desktop/Mobil anhand synthetischer Screenshots visuell geprüft. Design-System-Audit erfolgreich; Grafikcheck weiterhin 465 Bestandssignale. Die verlinkte Produktivseite war über den Webzugriff nicht erreichbar; keine produktive Abnahme, externe Register-/VIES-Abfrage oder vollständige Testsuite.

## 30.09.2026 – „Je Mitarbeiter“ als Tabelle mit Lead-Art-Spalten

Auf Nutzerwunsch die Badge-Aufschlüsselung durch eine Kreuztabelle ersetzt: Mitarbeiter als Zeilen, Lead-Arten als Spalten, Gesamtspalte und Summenzeile. Fehlende Kombinationen werden mit 0 dargestellt. Die Auswertung steht über die volle Breite unter der Lead-Art-Übersicht. Unter 1200 px verwenden die Mitarbeiter jeweils eine zweispaltige Tabelle mit allen Arten, Anzahl und Summe. Bestehende globale Tabellenflächen und Kopfvarianten verwendet; keine neuen Styles oder Assets, keine Änderung an Berechnungen oder Berechtigungen.

Desktop/Mobil im verbundenen Chrome mit synthetischen Daten bei 320/390/800/960/1200/1440 px geprüft: lange Namen, umfangreiche Auswertung, Spaltenzuordnung und Summen, kein horizontaler Überlauf. PHP-Syntax, Berechnungsregression und Design-System-Audit bestanden; Grafikcheck weiterhin 465 Bestandssignale. Browserregression angepasst; Handbuch `36-lead-auswertung.md` aktualisiert. Nur `app/Views/leads/statistics.php` bereitstellen; lokal umgesetzt, noch nicht produktiv ausgerollt.

## 30.09.2026 – Lead-Auswertung kompakter und lesbarer formatiert

Nach Prüfung der Produktivseite die Formatierung der Lead-Auswertung korrigiert: kompakter Filter und Summenblock, helle Tabellenflächen mit kräftigen Überschriften, linksbündige Beschriftungen und rechtsbündige Zahlen. Lead-Arten und Mitarbeiter stehen auf breiten Bildschirmen nebeneinander; globale neutrale Badges bündeln die Arten je Mitarbeiter. Mobil werden kompakte Listen statt hoher, in Einzelzellen zerlegter Tabellen dargestellt. Standard-Header und Rücksprung bleiben erhalten. Ausschließlich bestehende `wc-*`-Komponenten und UIkit-Hilfsklassen, keine neuen Styles oder Assets.

Lokale Browserprüfung im verbundenen Chrome bei 320/390/800/960/1200/1440 px: lange Namen, umfangreiche Auswertung, leere Ergebnisse, Fehlerzustand, Mandantenparameter und Formularabsendung per Tastatur. Desktop/Mobil visuell geprüft, kein horizontaler Seiten-/Tabellenüberlauf. PHP-Syntax, Berechnungsregression und Design-System-Audit bestanden; Grafikcheck weiterhin 465 Bestandssignale. Browserfixture und Regression angepasst. Berechnung und Berechtigungen unverändert. Dokumentation: `36-lead-auswertung.md`. Nur `app/Views/leads/statistics.php` bereitstellen; lokal korrigiert, noch nicht produktiv ausgerollt.

## 30.09.2026 – Bestehende Kunden als Unternehmen einordnen

Auf Nutzerwunsch ordnet die Datenmigration `364_customer_types_existing_companies.sql` nach Migration 363 alle bestehenden Kunden ohne Kundenart als **Unternehmen** (`company`) ein. Fehlende, leere und nur aus Leerzeichen bestehende Werte werden erfasst. Bereits ausdrücklich gepflegte Kundenarten bleiben erhalten; andere Stammdaten und Vorgaben für künftige Neuanlagen bleiben unverändert. Regulär einmalig über den Migrationenlauf ausführen. Diese Ergänzung ersetzt die zuvor vorgesehene anfängliche Nichtzuordnung des Bestands.

Handbuch `24-unternehmensadressen.md` aktualisiert. MariaDB-Regression um Bestandszuordnung, Schutz ausdrücklich gepflegter Arten, Wiederholung und spätere Neuanlagen erweitert und auf isolierter lokaler MariaDB erfolgreich ausgeführt; PHP-Syntax und Diff-Prüfung bestanden. Keine Oberflächen- oder Assetänderung. Lokal vorbereitet; noch nicht auf Produktivdaten ausgeführt.

## 30.09.2026 – Kundenarten in Stammdaten und Einstellungen

Optionales Auswahlfeld **Kundenart** bei Kundenanlage/-bearbeitung sowie Anzeige in der Kundenzusammenfassung ergänzt. Startwerte: Unternehmen, Verein, Privatperson. Unter **Einstellungen → Grundeinstellungen → Kundenarten** sind Bezeichnung, Sortierung und Aktivierung wartbar; weitere Werte können angelegt werden. Stabile Codes sichern bestehende Zuordnungen bei Umbenennung, deaktivierte Werte bleiben nur für bereits zugeordnete Kunden auswählbar. Bestehende Kunden werden nicht automatisch klassifiziert; Formulare ohne das Feld erhalten vorhandene Werte. Der Katalog gilt wie die Stammdaten mandantenübergreifend. Die bestehende UID-Ausnahmeauswahl wurde um **Privatperson** ergänzt, damit eine entsprechende Neuanlage ohne UID möglich ist; keine automatische Aufhebung der UID-Prüfung durch die Kundenart.

Neue Logik in `CustomerTypeService`, `CustomerTypeSettingsController` und eigener View, deklarative GET-/POST-Routen mit `settings.view`/`settings.edit` und CSRF-Prüfung. Zentrale Navigation über `SettingsNavigationCatalog`. Globale Formular-, Karten-, Tabellen- und Headerkomponenten verwendet; der gemeinsame Einstellungsheader ergänzt den Rücksprung bereits automatisch, deshalb kein zusätzlicher Aufruf von `page_back_action()` in der neuen Einstellungs-View. Keine eigenen Styles oder Assetänderungen, keine Frontcontroller-Erweiterung.

Bereitstellung benötigt **Migration 363_customer_types.sql** (`customer_types`, nullable `customers.customer_type_code`) und die zugehörigen PHP-Dateien. Migrationswiederholung erhält gepflegte Werte und Zuordnungen. Ohne Schema ist die Auswahl deaktiviert; direkte Zuordnungsversuche werden verständlich abgewiesen. Handbuch `24-unternehmensadressen.md` enthält Betrieb, Berechtigungen und Bereitstellung. Lokal umgesetzt, noch nicht produktiv bereitgestellt.

Prüfungen: PHP-Syntax; Katalogpflege, Sortierung, ungültige Eingaben, aktive/inaktive Zuordnung, vollständige Kundenanlage/-bearbeitung, Löschen der Zuordnung, Erhalt älterer Formulare und Fehlerwiederherstellung; Controller-Lese-/Schreibrechte und CSRF; Migration und Wiederholbarkeit auf isolierter synthetischer MariaDB; Übereinstimmung von Einstellungsübersicht und Desktop-/Mobilmenü mit Mandantenaufbereitung. Browsertests bei 1440/800/390/320 px mit bearbeitbaren/gesperrten, leeren und fehlerhaften Zuständen, langen Bezeichnungen, Tastatur und FormData erfolgreich. Bestehende Formularbereichs- und UID-Anlageregressionen erfolgreich, einschließlich neuer Privatpersonen-Ausnahme. Formular und Einstellungen auf Desktop/Mobil visuell kontrolliert. Lange Kundenart-Bezeichnungen bleiben in der kompakten Kundenzusammenfassung über den gemeinsamen Tooltip mit Tastaturfokus vollständig zugänglich. Die Kundenzusammenfassung wurde ergänzend als isolierte Browser-Vorschau mit langem Kundenart-Text geprüft; der vorhandene lokale Webserver führt einen älteren Snapshot, daher keine vollständige HTTP-Abnahme der neuen Detailanzeige dort. Design-System-Audit erfolgreich; Grafikcheck meldet weiterhin 465 Bestandssignale. Keine Produktivmigration, produktive Abnahme oder vollständige Testsuite.

## 30.09.2026 – Lead-Auswertung nach Zeitraum, Art und Mitarbeiter

Neue schreibgeschützte Auswertung unter `/system/leads/statistics`, erreichbar über **Auswertung** in beiden Leadübersichten. Frei wählbarer Zeitraum einschließlich vollständigem Endtag; Datumsbasis Terminbeginn, ersatzweise Erstellungsdatum. Gesamtzahl, Anzahl/Anteil je Art und Aufschlüsselung je verantwortlichem Mitarbeiter über den gesamten berechtigten Bestand. Abgeschlossene Leads zählen mit, gelöschte nicht. Versendete Angebote werden separat gezählt; inaktive und nicht zugewiesene Verantwortliche bleiben berücksichtigt. Aktuelle Zuordnungen, keine historische Stichtagsrekonstruktion.

Eigener Controller, Service und View; deklarative Route mit `customers.view`. Im lokalen Mandantenmodus Wiederverwendung von `LeadReadFilter` und geprüftem Arbeitsmandanten. Keine Erweiterung des Frontcontrollers, keine Migration oder neuen Assets. Gemeinsamer Header mit `page_back_action()`, Filter-/Formularraster und responsive Tabellen. Bereitstellung und Berechnung in `36-lead-auswertung.md` dokumentiert.

PHP-Syntax, Aggregations-/Datumsregression, deklarative Routenrechte, bestehende Mandantenlisten-View und MariaDB-Integration mit synthetischen Daten bestanden. Neue Browserregression bei 1440/800/390/320 px einschließlich langer Namen, Leer-/Fehlerzuständen, Mandantenparameter und Tastaturabsendung bestanden; Desktop/Mobil visuell geprüft. Bestehende Leadfilter-Browserregression mit installiertem Chrome bestanden. Design-System-Audit erfolgreich, Grafikcheck weiterhin 465 Bestandssignale außerhalb der neuen View. Lokal umgesetzt, noch nicht produktiv bereitgestellt; keine vollständige Testsuite.

## 30.09.2026 – Kundenbearbeitung mit Reitern und Verbleib nach Speichern

Auf ausdrücklichen Nutzerwunsch ersetzen die globalen `wc-tabs` und `wc-section` die Hauptakkordeons des Kundenformulars. Reihenfolge und Inhalte bleiben erhalten; **Anfrage- & Bestellzugang** heißt **Zugänge**. Mobil scrollt die Reiterleiste horizontal. Das abgegrenzte Asset `customer-form-tabs.js?v=1` übernimmt Tastaturbedienung, ARIA-Zuordnung, Browser-Verlauf, bestehende Sprungziele und die Auswahl des ersten ungültigen Felds über ausgeblendete Reiter hinweg. Positionsdetails in Preislisten behalten ihr globales Accordion. Keine lokalen CSS-Sonderstile.

Der Header-Rücksprung heißt wie beauftragt **Zum Übersicht** und behält sein bisheriges Ziel (Kundendetail, bei Anlage Kundenliste). Beide Kunden-Speicherbuttons führen nach erfolgreicher Speicherung wieder zur Bearbeitung; eine serverseitige Liste erlaubter Reiter erhält die Auswahl. Gemeinsame Speicherbestätigung ergänzt. Separat absendbare Zugangs-/Preislistenformulare, Berechtigungen und fachliche Speicherung bleiben erhalten. Erfolg-/Fehlerhinweise dieser Formulare aktivieren **Zugänge**.

Prüfung: Formularstruktur, Feldwerte, UID-/Identitätsregression mit tatsächlichem Speichern und erlaubten/unzulässigen Reiterkennungen, Preislistenstruktur, Pflicht-Außendienst, PHP-/JS-Syntax und Diff-Whitespace bestanden. Browserregression bei 1440/800/390/320 px mit Bearbeitung, Anlage, Leerzustand, eingeschränkten Rechten und vorhandenen Zugängen/Preislisten; Tastatur, Sprungziele, Werteerhalt und getrennte Formulare geprüft. Native Mehrfachvalidierung über mehrere Reiter, wiederholtes Speichern und Fehler im separaten Zugangsformular geprüft. Desktop/Mobil visuell kontrolliert; kein Seitenüberlauf. Design-System-Audit erfolgreich; Grafikcheck weiterhin 465 Bestandssignale. Keine produktive Speicherung, vollständige Testsuite oder Uploadprüfung.

Gemeinsam bereitstellen: `app/Views/customers/form.php`, `app/Services/CustomerFormService.php` und `public/assets/admin/customer-form-tabs.js`. Keine Migration. Handbuch `24-unternehmensadressen.md` aktualisiert. Lokal umgesetzt, noch nicht produktiv bereitgestellt.

## 30.09.2026 – Kundenformular: Überschrift Stammdaten

**Stammdaten & Nummern** in der gemeinsamen Kundenformular-View in **Stammdaten** umbenannt. Beschreibung, Felder und globales `wc-accordion` bleiben erhalten. Handbuch `24-unternehmensadressen.md` aktualisiert; nur View bereitstellen, keine Migration oder Assetänderung. Lokal umgesetzt, noch nicht produktiv bereitgestellt.

PHP-Syntax und Formularregression bestanden. Bestehende Browserregression mit zusätzlicher temporärer Titelprüfung bei 1440/390/320 px erfolgreich; Überschrift auf Desktop und Mobil visuell geprüft. Design-System-Audit erfolgreich, Grafikcheck weiterhin 465 Bestandssignale. Keine produktive Abnahme oder vollständige Testsuite.

## 30.09.2026 – Kundenbearbeitung an gemeinsame Layoutmuster angeglichen

Die gemeinsame Kundenformular-View verwendet durchgängig `wc-accordion`, `wc-form-grid`/`wc-field` und `wc-actionbar`. Lokale Toolbar-/Accordion-/Footer-Styles mit eigenen Farben, Schatten und Rundungen entfallen. **Abbrechen** steht einmal im Standard-Seitenkopf über `page_back_action()`; beide Speicherbuttons bleiben dem Kundenformular zugeordnet. Firmenname und Kundennummer stehen in der gemeinsamen Aktionsleiste. Die vorhandenen, parallel bearbeiteten Feldgruppen und der Verzicht auf Feldzähler bleiben erhalten.

Anfrage-/Bestellzugänge behalten separate Formulare, Endpunkte und Bestätigungen. Preislisten bündeln Version/Quellangebot und Status/Aktion, verwenden die responsive globale Tabelle und das globale Accordion für Positionen; ein leerer Zustand ist ergänzt. Labels und Icon-Aktionen erhalten zugängliche Zuordnungen/Namen. Vorhandene Ansprechpartner-Livesuche erhält verfügbare E-Mail-/Telefonmetadaten; Kandidaten und Schreibsperren bleiben unverändert. Keine Änderung an Geschäftslogik, Berechtigungen, Routen oder Speicherung. Bereitstellung nur `app/Views/customers/form.php`, keine Migration oder geänderten CSS-/JS-Assets. Handbuch: `24-unternehmensadressen.md`. Lokal umgesetzt, noch nicht produktiv bereitgestellt.

Prüfung: PHP-Syntax, Formularstruktur/-werte/-gruppierung, Preislistenstruktur, Pflicht-Außendienst, Ladezeiten, Ladehinweise, Ladungssicherung und native Validierungsöffnung bestanden. Erweiterte Browserregression mit synthetischen Daten bei 1440/800/390/320 px für Bearbeitung, Anlage, leere Daten, eingeschränkte Rechte und vorhandene Zugänge/Preislisten bestanden; alle Bereiche geöffnet, kein Seiten-/Bereichsüberlauf, Tastatur und Sprungziele geprüft. Desktop/Mobil anhand von Screenshots visuell kontrolliert. Design-System-Audit erfolgreich; Grafikcheck meldet 465 Bestandssignale, keine in der Formular-View. `sales_assignment_views_structure_test.php` scheitert im unveränderten `offers/form.php` an „Assignment inputs must respect prepared permission“; der Kundenformular-Teil passiert. Keine vollständige Testsuite, produktive Speicherung, Bild-Uploads oder externe UID-/Registerabfragen geprüft.

## 30.09.2026 – Feldanzahl aus Kundenformular entfernt

Die Bereichsüberschriften der gemeinsamen Kundenformular-View zeigen keine Feldanzahl mehr. Zähl-Ausgabe und zugehörige JavaScript-Berechnung entfernt; das globale `wc-accordion` zeigt weiterhin Icon, Titel, Beschreibung und Chevron. Die fachliche Angabe „2 Zugänge“, Formularfelder und Bedienabläufe bleiben erhalten. Handbuch `24-unternehmensadressen.md` ergänzt. Bereitstellung nur von `app/Views/customers/form.php`, keine Migration oder Assetänderung; lokal umgesetzt, noch nicht produktiv bereitgestellt.

Syntax-, Formular-, Struktur- und Validierungsprüfungen sowie Browserregression mit synthetischen Daten bei 1440/390/320 px bestanden. Fehlende Feldzähler für Anlage, Bearbeitung, Leerzustand und eingeschränkten Benutzerkontext geprüft; Desktop-/Mobilüberschriften visuell kontrolliert. Globales Accordion-Muster erhalten. Design-System-Audit erfolgreich; Grafikcheck meldet weiterhin 465 Bestandssignale. Angefragte Produktivseite über den Webzugriff nicht erreichbar; keine produktive Abnahme, Speicherung oder vollständige Testsuite.

## 30.09.2026 – Logistik zusammengefasst und Finanzbereich umbenannt

Im Kundenformular werden **Logistikportale** und **Logistikanweisungen** unter **Logistik** zusammengefasst. Die SN-/TL-Kundennummern und verborgenen Adressreferenzen stehen jetzt im bestehenden Logistikbereich vor Lieferausstattung, Ladezeiten und Ladungssicherung. **Unternehmensprofil, Register & Finanzen** heißt **Finanzen**; sein Inhalt einschließlich Zahlungsbedingungen bleibt erhalten. Globale Muster `wc-accordion` und `wc-form-grid` weiterverwendet, keine neuen Styles. Andere Bereiche, Feldnamen, Werte, Berechtigungen und Speicherung unverändert. Bereitstellung nur der Formular-View, keine Migration; Handbuch `24-unternehmensadressen.md` aktualisiert. Lokal umgesetzt, noch nicht produktiv bereitgestellt.

PHP-Syntax, gerenderte Formular-, Struktur-, Ladezeiten- und Validierungsregression bestanden. Browserprüfung mit synthetischen Daten bei 1440/390/320 px erfolgreich: Feldzuordnung, neue Titel, erhaltene führende Nullen und verborgene Referenzen in FormData, lange/ leere Inhalte, Neuanlage und eingeschränkter Benutzerkontext, Tastatur, Validierungsöffnung sowie Sprungziel `#customer-load-securing`. Desktop und Mobil visuell ohne Überlauf geprüft. Design-System-Audit erfolgreich; Grafikcheck meldet 465 Risikosignale im aktuellen Gesamtbestand. Keine produktive Speicherung, Bild-Uploads oder vollständige Testsuite geprüft.

## 30.09.2026 – Zahlungsbedingungen im gemeinsamen Unternehmensprofil

**Zahlungsbedingungen** ist jetzt ein Unterabschnitt von **Unternehmensprofil, Register & Finanzen** statt eines eigenen Akkordeons. Netto-Zahlungsziel, Fakturenlauf und Skontostaffel verwenden das gemeinsame `wc-form-grid`; die zusätzliche Skonto-Fläche und deren Inline-Abstand entfallen. Vorhandene Werte, Feldnamen, Hinzufügen/Entfernen und Begrenzung der Skontostufen bleiben erhalten. Keine Änderung an Speicherung, Berechtigungen oder Routen. Dokumentation in `24-unternehmensadressen.md`; Bereitstellung nur der Formular-View, keine Migration oder neuen Assets. Lokal umgesetzt, noch nicht produktiv bereitgestellt.

PHP-Syntax, gerenderte Formularregression, Struktur-, Zahlungsbedingungen-Service- und Validierungsprüfung bestanden. Browserprüfung mit synthetischen Daten bei 1440/390/320 px: gemeinsame Feldzuordnung, erhaltene Zahlungswerte und zwei Skontostufen, Hinzufügen/Entfernen, tatsächliche FormData, Leerzustand, Neuanlage, eingeschränkter Benutzerkontext, Tastatur, Sprungziel und Öffnen bei ungültigem Zahlungsziel erfolgreich. Desktop und Mobil visuell geprüft, ohne Überlauf oder Feldüberlagerungen. Design-System-Audit erfolgreich; Grafikcheck weiterhin 471 Bestandssignale außerhalb des angepassten Musters. Keine produktive Speicherung oder vollständige Testsuite geprüft.

## 30.09.2026 – Unternehmensprofil, Register und Finanzen zusammengefasst

Im Kundenformular bilden **Register & Identifikation** und **Unternehmensprofil & Finanzen** jetzt einen gemeinsamen Bereich **Unternehmensprofil, Register & Finanzen**. Der anfangs geschlossene Bereich verwendet das globale `wc-accordion` und `wc-form-grid` gemäß Designrichtlinie. Alle Felder, Registeraktionen und Formularbindungen bleiben erhalten; bei Neuanlage bleibt die UID in den Stammdaten. Keine Änderung an Speicherlogik, Routen oder Berechtigungen. Bedienung und Bereitstellung in `24-unternehmensadressen.md`; lokal umgesetzt, noch nicht produktiv bereitgestellt.

PHP-Syntax, gerenderte Formularregression, Struktur- und Validierungsprüfung bestanden. Browserregression mit synthetischen Daten bei 1440/390/320 px: gemeinsame Felder ohne Dopplung, übermittelte Werte, führende Nullen, OpenFirmenbuch-Link, Neuanlage, Leerzustand und eingeschränkter Benutzerkontext; Enter/Leertaste, Sprungziel und Öffnen ungültiger Felder erfolgreich. Desktop und Mobil visuell geprüft, ohne Überlauf oder überlappende Felder. Design-System-Audit erfolgreich; Grafikcheck weiterhin 471 Bestandssignale. Lokale Stile unbeteiligter Formularbereiche bleiben außerhalb dieses Auftrags bestehen. Keine produktiven Registerabfragen, Speichervorgänge oder vollständige Testsuite geprüft.

## 30.09.2026 – Zusatzadressen ohne migrierte Namenszusatzspalte speichern

`CustomerAddressEditService` setzt `customer_addresses.name_addition` beim INSERT/UPDATE nur, wenn die Spalte vorhanden ist. Damit blockiert eine ausstehende Migration das Speichern ohne Zusatznamen und das Entfernen der TL-Nummer nicht mehr mit SQLSTATE 42S22. Nichtleere Zusatznamen werden vor fachlichen Schreiboperationen mit einem Hinweis auf `362_customer_address_name_addition.sql` abgewiesen, statt den Text still zu verwerfen. Migrierte Datenbanken und ältere Formulare behalten ihre bisherigen Speicherregeln. Anleitung und Bereitstellung in `24-unternehmensadressen.md`.

Fehler mit fehlender Spalte und synthetisch verweigertem ALTER in isolierter lokaler MariaDB reproduziert. Erweiterte Regression für Anlage, Bearbeitung, TL-Leeren, Ablehnung nichtleerer Zusatznamen ohne Teiländerungen und Speichern nach zweimaliger Migration erfolgreich; bestehende TL-, Berechtigungs-, CSRF-, Rollback- und Formularbestandstests ebenfalls bestanden. View-, Struktur-, Ladehinweis-, Klassenimport-, PHP-Laufzeit- und Syntaxprüfungen erfolgreich. Keine Änderung an View, Layout oder globalen Formularmustern; keine erneute visuelle Desktop-/Mobilprüfung in diesem Arbeitspaket. Keine vollständige Testsuite, produktive Datenbankprüfung, Migration oder Bereitstellung.

## 30.09.2026 – TL-Nummer an Zusatzadresse trotz verborgener Referenz entfernen

## 30.09.2026 – Weiterer Firmenname in der Adressbearbeitung

Optionales Feld **Weiterer Firmenname** neben **Name/Firma**, mobil darunter, mit gemeinsamem `wc-form-grid`/`wc-field`. Service speichert `customer_addresses.name_addition` beim Anlegen/Ändern und erhält den Bestand bei alten Formularen ohne Feld. Das zuvor vorhandene `name_addition` im Kundenstamm ist davon unabhängig. Idempotente Migration 362 und bestehender Schema-Service ergänzen die Adressspalte, wenn nötig. Keine Änderungen an Importen, Adressausgaben oder unbeteiligten Formulargruppen.

Syntax, Struktur- und View-Regression sowie isolierter MariaDB-Test erfolgreich (inklusive Speichern/Laden/Leeren, Altformular, wiederholter Migration, Rollback, Berechtigung und CSRF). Auf der angefragten Seite ist das Feld sichtbar; visuelle Prüfung bei 1440/390 px ohne Seitenüberlauf. Lange/ leere Werte und Sonderzeichen in der gerenderten Fixture geprüft. Kein produktiver Speichervorgang ausgeführt. Design-System-Audit erfolgreich; Grafikcheck meldet weiterhin bestehende Risikosignale im Gesamtbestand. Bereitstellungsumfang und Schemahinweis in `24-unternehmensadressen.md`.

Die Niederlassungs-/Zusatzadressbearbeitung deaktiviert beim Leeren der sichtbaren TL-/BMD-Nummer die dortige TL-Zuordnung. Eine weiterhin mitgesendete verborgene Adressreferenz löst dadurch nicht mehr „TL-Kundennummer ist für die Umsatzzuordnung erforderlich“ aus. Historische Referenzen, Hauptadress-Zuordnung und andere Niederlassungen bleiben erhalten. Die Korrektur ist auf `CustomerAddressEditService` beschränkt; allgemeine Zuordnungs-/Importvalidierung und ältere Formulare ohne TL-Felder behalten ihr Verhalten. Keine Migration; Bedienung und Bereitstellung in `24-unternehmensadressen.md`. Lokal umgesetzt, noch nicht produktiv bereitgestellt.

Regression in isolierter MariaDB: Fehler vor der Korrektur reproduziert, danach bestanden; Leeren nur des sichtbaren Felds bei erhaltener verborgener Referenz, unveränderte Hauptadresse/andere Niederlassung/Shipping.net, erneute Vergabe, Leeren beider Werte, Konflikte, Rollback bei erzwungenem Speicherfehler, Berechtigung, CSRF und alte Formulare. View-, Struktur-, Adresserweiterungs- und Ladehinweistests sowie Syntax erfolgreich. Bestehendes TL-Formularmuster `wc-form-grid`/`wc-field`/`wc-input` unverändert; synthetische Browserprüfung bei 1440/390 px einschließlich langer/leerer Werte und tatsächlicher FormData, Desktop/Mobil visuell geprüft ohne Überlauf im betroffenen Bereich. Design-System-Audit erfolgreich; Grafikcheck meldet weiterhin 471 Bestandssignale. Keine vollständige Testsuite oder produktive Endabnahme.

## 30.09.2026 – TL-/BMD-Nummer in der Niederlassungsbearbeitung

## 30.09.2026 – Kundenformular: Hauptadresse in Stammdaten, Logistikangaben gebündelt

Hauptadresse und allgemeiner Kontakt gehören jetzt zu **Stammdaten & Nummern**. **Logistikanweisungen** enthält Lieferausstattung, Wochenladezeiten mit Erklärung und ergänzendem Hinweis sowie Ladungssicherung mit Text und Bildern. Die zwei betroffenen Bereiche nutzen die globalen Komponenten `wc-accordion`/`wc-form-grid`. Bestehender Anker `#customer-load-securing`, Formularbindung und Validierungsöffnung bleiben erhalten. Übrige Bereiche und vorhandene Arbeitsänderungen bleiben unverändert.

Prüfung: neue gerenderte Formularregression für Zuordnung, eindeutige Felder, Werte, mehrere Zeitfenster und Anker; bestehende Struktur-, Validierungs-, Ladezeiten- und Ladungssicherungsprüfungen erfolgreich. Lokale Browserprüfung mit synthetischen Daten bei 1440/390 px: visuelle Kontrolle, lange/ leere Inhalte, ohne Seitenüberlauf, Enter/Leertaste, Ankeröffnung, Zeitfenster hinzufügen/entfernen, Pflichtfeldöffnung und deaktivierte Außendienstwahl. Kein produktiver Speichervorgang oder Bild-Upload geprüft. `design-system-audit.php` erfolgreich; Grafikcheck meldet 471 bestehende Risikosignale, darunter lokale Stile der unberührten Formularbereiche. Keine vollständige Richtlinienkonformität des Bestands behauptet.

Der bestehende Test `customer_default_delivery_equipment_test.php` scheitert bereits vor der betroffenen View-Prüfung an seiner SQL-Zeichenfolge in `CustomerAddressEditService`; dieser Service wurde in diesem Auftrag nicht verändert. Syntax und Diff-Whitespace geprüft. Bereitstellung nur der Formular-View, keine Migration; Dokumentation in `24-unternehmensadressen.md`. Lokal umgesetzt, noch nicht produktiv bereitgestellt.

Die Bearbeitung von Niederlassungen und Zusatzadressen lädt und speichert die jeweilige TL-/BMD-Nummer über die vorhandenen externen Adresszuordnungen. Bestehende Zuordnungen werden beim Bearbeiten aktualisiert, Nummernkonflikte abgewiesen und Fehler gemeinsam mit der Adress-/Shipping.net-Änderung zurückgerollt. Alte Formulare ohne TL-Felder erhalten bestehende Zuordnungen; deaktivierte Nummern bleiben im Formular leer. Hauptadresse und andere Niederlassungen werden nicht verändert. Die parallel im Arbeitsstand ausgeblendeten technischen Adressnummern bleiben verborgen erhalten.

Darstellung über das gemeinsame `wc-form-grid`, `wc-field` und `wc-input`, ohne neue CSS-Regeln. Aktuelle View in lokaler Fixture auf Desktop (1440 px) und Mobil (390 px) visuell geprüft; lange Werte zusätzlich bei 768/390/320 px und Leerzustand bei 320 px ohne Seitenüberlauf geprüft. Neue MariaDB-Regression für Anlage, Laden, Änderungen, Leeren beider TL-Werte, Konflikte, Rollback, Eigentümerprüfung, Berechtigung, CSRF, alte Formulare und unveränderte Mehrfachreferenzverarbeitung bestanden. Viewtest für führende Nullen, leere/lange Werte, Escaping und Labels bestanden; Struktur-, Ladezeiten-, Ladehinweis- und Löschviewtests ebenfalls erfolgreich. Klassenimport- und PHP-Laufzeitprüfungen (die beiden Composer-Check-Skripte direkt, da `composer` nicht im PATH), PHP-Syntax und Diff-Whitespace bestanden. Design-System-Audit erfolgreich; Grafikcheck weiterhin 471 Bestandssignale.

Offen außerhalb dieser Änderung: `customer_default_delivery_equipment_test.php` erwartet eine bereits vor dieser Änderung veraltete SQL-Spaltenfolge ohne `default_loading_note` und schlägt deshalb fehl. Keine vollständige Testsuite oder produktive Endabnahme. Bereitstellungsumfang und Bedienung in `24-unternehmensadressen.md`; keine neue Migration. Lokal umgesetzt, noch nicht produktiv bereitgestellt.

## 30.09.2026 – Adresszähler einschließlich Hauptadresse; externe Adressnummern ausgeblendet

Kundendetail und Übersicht zählen jetzt die stets separat dargestellte Hauptadresse zusätzlich zu den Zusatzadressen. Ohne Zusatzadressen erscheint **Adressen 1**. SN-/TL-Adressnummern entfallen in Kundendetail einschließlich externer Nummernübersicht, zentraler Adressliste sowie Unternehmens- und Zusatzadressformular. Kundennummern bleiben sichtbar; versteckte Formularwerte erhalten bestehende Adressnummern beim Speichern. Keine Änderung an Speicherung, Importen, Umsatzzuordnung, Berechtigungen oder Routen.

Die bestehenden globalen Tab-/Zähler-, Tabellen- und Formularmuster werden weiterverwendet; keine neuen Styles. Bereitstellungsumfang und Verhalten in `24-unternehmensadressen.md`. Lokal umgesetzt, noch nicht produktiv bereitgestellt.

Prüfung: PHP-Syntax und acht gezielte PHP-Regressionen erfolgreich. Lokale Browserprüfung bestätigt Zähler/Übersichtskennzahl, fünf Adressspalten, fehlende sichtbare Adressnummern und versteckte Werte in FormData bei 1440/390 Pixeln; bestehende Register-/Routenregression inklusive Berechtigungen bei 1440/900/390 Pixeln bestanden. Desktop/Mobil visuell geprüft. Bestehende mobile Adresstabelle bleibt intern horizontal scrollbar; kein zusätzlicher Tabellenumbau. Design-System-Audit erfolgreich; Grafikcheck meldet 471 Bestandsrisikosignale. Keine produktive Abnahme oder vollständige Testsuite; kein Speichern auf Produktivdaten.

## 30.09.2026 – Kompakte Detailzusammenfassung für Preisanfragen

Die doppelte Ausgabe von automatisch erzeugtem Streckentitel und identischer Route entfällt. Die neue View `app/Views/offers/price-request-detail-summary.php` zeigt **Preisanfrage #ID**, Status, Transportart, einmalige **Von**-/ **Nach**-Angaben und die bestehenden Antwortzahlen. Individuelle Titel bleiben erhalten und werden escaped ausgegeben; gespeichert wird nichts verändert. Fehlende Strecke und weitere Relationen behalten ihre Hinweise.

Der bisherige dunkle Zusammenfassungsbereich mit verschachtelter Antwortkarte weicht der bestehenden globalen Komponente `wc-focus-surface` gemäß Designrichtlinie „Fokusbereiche“. Adressspalten verwenden das vorhandene Routenraster der Preisanfragen-Übersicht. Keine neuen Styles, Farben, Routen oder Migrationen; Aktionen, Rücksprung, Preise und Gesprächsverlauf bleiben unverändert. Bereitstellung: `app/Services/OfferPriceRequestService.php` und die neue Summary-View gemeinsam ausliefern. Lokal umgesetzt, noch nicht produktiv bereitgestellt.

PHP-Regressionen für automatische/individuelle Titel, Escaping, einmalige Adressausgabe, Länder ohne ISO-Zusatz, fehlende/lange Strecken und zusätzliche Relationen bestanden. Browserprüfung bei 1440/1024/768/390/320 Pixeln bestätigt Ausrichtung, mobiles Stapeln, erhaltene Antwortzahlen und keinen Überlauf; Desktop und Mobil visuell geprüft. Bestehende Rücksprung-/Löschplatzierungs- und Berechtigungstests, PHP-Syntax und Diff-Whitespace erfolgreich. Grafikcheck meldet weiterhin 471 bestehende Risikosignale außerhalb der neuen View; keine pauschale Bestandsbereinigung.

## 30.09.2026 – Eindeutiger PHP-Versionsbereich

Die bisher offene Anforderung `>8.4` ist in `composer.json` und `composer.lock` durch `>=8.5.0 <8.6.0` ersetzt. Unterstützt wird die stabile Reihe PHP 8.5.x; technische Mindestversion ist 8.5.0, tatsächlich lokal geprüft ist 8.5.7 (CLI). Keine Freigabe für PHP 8.4, 8.6, spätere Hauptversionen oder Vorabversionen. Der Lockdatei-Inhaltshash wurde mit Composer aktualisiert; alle Paketversionen und Paketmetadaten bleiben unverändert.

`App\Core\PhpRuntime` bündelt die Laufzeitregel für System-Kompatibilitätsbericht und frühe CLI-Prüfung des Fracht-Snapshot-Reparaturwerkzeugs. Der Bericht verwendet die bestehende Statustabelle mit Text und Statuslabel. `tests/php_runtime_policy_test.php` prüft Mindest-/Obergrenze, Vorabversionen, Composer-/Lock-Konsistenz und den Laufzeitbericht; eingebunden über `composer check:php` und `composer check`. Installations- und Deploymenthandbuch unterscheiden Versionsbereich, nachgewiesenen Teststand und Freigabe künftiger Reihen.

Prüfung unter PHP 8.5.7: sieben gezielte Regressionstests, `composer check`, Composer-Validierung und Plattformprüfung anhand der Lockdatei erfolgreich; Versionsgrenzen zusätzlich gegen Composer Semver geprüft. Die Validierung meldet lediglich die bereits fehlende Lizenzangabe. PHP-Syntax und Diff-Whitespace erfolgreich. Bestehende Statustabelle mit globalen Styles und UIkit in einer lokalen Fixture bei 1440/390 Pixeln für unterstützte/nicht unterstützte Versionen geprüft und visuell angesehen; mobile Tabelle bleibt intern horizontal scrollbar, kein Seitenüberlauf. Der Grafikcheck meldet 471 bestehende Risikosignale im Gesamtbestand, keine pauschale Layoutbereinigung. Keine vollständige Testsuite, weitere PHP-Laufzeit oder produktive PHP-FPM-Abnahme.

Lokal umgesetzt, noch nicht produktiv bereitgestellt. Keine Migration oder Aktualisierung von Bibliotheken. Bereitstellungsumfang in `05-deployment-und-updates.md`.

## 30.09.2026 – PHP-8.5-Ressourcenfreigaben und Kompatibilitätstests

`MailOfferAiService`, `ContactSignatureAiService` und `OfferLoadingImportAiService` geben ihre cURL-Objektreferenzen ohne das seit PHP 8.5 veraltete `curl_close()` frei. `IntermodalMapService` verwendet für Kartenkacheln und Zeichenfläche entsprechend `unset()` statt `imagedestroy()`. HTTP-Status, Fehlerbehandlung, Bildinhalt und Fallbacks bleiben erhalten. Der bestehende PHP-8.5-Quelltest erfasst zusätzlich veraltete GD-, Fileinfo- und cURL-Share-Freigaben.

Der System-Kompatibilitätstest erwartete eine bereits entfernte Beschriftung in `Layout.php`. Er prüft nun die tatsächliche View-/Controller-Verknüpfung und den vorhandenen Link in den Backup-Einstellungen. Keine Änderung an Navigation oder Oberfläche. Neue Offline-Laufzeitregression prüft die drei KI-Transportmethoden mit erfolgreichen/fehlerhaften Antworten, freigegebenen cURL-Objekten sowie echte GD-Kachelkomposition pixelgenau und deren Fallbacks; Deprecations führen zum Testfehler.

Prüfung unter PHP 8.5.7: elf gezielte Regressionen (cURL/GD/Fileinfo-Quellprüfung, Ressourcenlaufzeit, QR-Code, System-Kompatibilität, drei KI-Services, Overpass, Transportdiagramm, mandantenbezogene Intermodal-PDFs und Navigation) sowie Klassenimporte erfolgreich, ohne Deprecation-Ausgaben. Syntax der sieben betroffenen PHP-Dateien und Diff-Whitespace ebenfalls erfolgreich. Keine vollständige Testsuite oder Live-API-/Produktivabnahme; keine Oberflächenänderung und daher keine Desktop-/Mobilprüfung erforderlich.

Bereitstellung und Prüfkommandos in `02-webserver-installation.md`. Vier Service-Dateien gemeinsam ausliefern; keine Migration, Konfigurationsänderung oder neue Runtime-URL. Lokal umgesetzt; noch nicht produktiv bereitgestellt.

## 30.09.2026 – Rücksprung auch im Seitenkopf der Preisanfrage-Detailansicht

Die Detailansicht `/system/offers/price-requests/show?id=…` registriert **Zurück zur Übersicht** vor `page_start()` über `page_back_action()`. Der bisherige Rücksprung in der fachlichen Aktionsleiste wurde dorthin verschoben. Desktopposition rechts und mobile Anordnung unter dem Titel kommen aus dem gemeinsamen Seitenheader. Bearbeiten, Ablehnen und der gegebenenfalls vorhandene Angebotslink bleiben erhalten. Löschen bleibt ausschließlich am Ende der Bearbeitungsseite.

PHP-Regression für Headerregistrierung, eindeutigen Rücksprung, erhaltene Aktionen und Berechtigungen bestanden. Der Browsercheck der gemeinsamen Header-Komponente prüft Desktop/Mobil, Hilfe und Anheften, Fokus und Überlauf bei fünf Breiten; zusätzlicher mobiler Screenshot ergänzt. Der allgemeine Grafikcheck meldet 471 bestehende Risikosignale im Bestand, einschließlich des dokumentiert zulässigen Standard-Headers; keine pauschale Bereinigung und keine Behauptung vollständiger Konformität der gesamten Detailseite. Bereitstellung: `app/Services/OfferPriceRequestService.php`; keine Migration oder neue Styles. Lokal umgesetzt, noch nicht produktiv bereitgestellt.

## 30.09.2026 – Verbindliche proaktive Layoutprüfung

`AGENTS.md` verpflichtet projektweit zur Richtlinienprüfung vor jeder Bearbeitung einer Oberfläche, einschließlich kleiner Korrekturen an bestehenden Seiten. Betroffene Layouts sind gegen `_docs/grafik-und-designregeln.md`, Referenzmuster und gemeinsame Komponenten zu prüfen. Abweichungen werden von der bearbeitenden Assistenz aktiv mit Quelle und Lösungsvorschlag benannt; bei Konflikten, fehlenden Mustern, unklaren Vorgaben oder zusätzlichem Änderungsumfang ist vor dem betroffenen Teil gezielt rückzufragen. Bereits vereinbarte Ausnahmen und Bestandsschutz bleiben erhalten.

Die Anweisung verlangt außerdem visuelle Desktop-/Mobilprüfung, einschlägige technische Prüfungen und einen ehrlichen Abschlussbericht über verwendete Muster, Prüfungen und offene Punkte. Die Designrichtlinie verweist auf diesen Arbeitsablauf. Reine Dokumentationsänderung; keine Runtime-, Deployment- oder Datenbankänderung.

## 30.09.2026 – Rücksprung der Preisanfragen-Bearbeitung im gemeinsamen Seitenkopf

**Zurück zur Übersicht** wird vor `page_start()` über die vorhandene globale Komponente `page_back_action()` registriert. Dadurch steht die Aktion im gemeinsamen Seitenkopf auf Desktop rechts und mobil unter dem Titel, zusammen mit den bestehenden Headeraktionen. Der zuvor lokal ergänzte Rücksprung am Seitenende und der separate Link in der fachlichen Aktionsleiste entfallen. Löschen bleibt als eigenständige letzte Aktion am Seitenende und weiterhin nur für Superadmins sichtbar.

Bereitstellung: `app/Services/OfferPriceRequestService.php` zusammen mit der bereits ergänzten View `app/Views/offers/price-request-delete.php`. Keine neue Footer-View, kein lokaler Ersatzstil und keine Migration. Regression prüft Registrierung vor dem Header, globale Komponente, Linkziel, Beschriftung und fehlenden Footer-Rücksprung; bestehende Lösch- und Berechtigungsprüfungen bleiben erhalten. Lokal umgesetzt, noch nicht produktiv bereitgestellt.

## 30.09.2026 – Preisanfragen ausschließlich am Ende der Bearbeitungsseite löschen

Zusätzlich ist das Anheften-Plus in den Übersichtskarten auf die Höhe der kleinen Aktionsbuttons begrenzt (`public/assets/admin/admin-pro.css`). Browserprüfung bei 1440/390/320 Pixeln einschließlich oberer Desktop-Ausrichtung erfolgreich.

Der Löschen-Button wurde aus Übersicht und Detailansicht entfernt. Er erscheint nur für Superadmins am Ende der Bearbeitungsseite, nach dem Speichern-Formular. Die neue View `app/Views/offers/price-request-delete.php` enthält ein eigenständiges POST-Formular mit Anfrage-ID, CSRF-Token und bisheriger Löschbestätigung. Bestehender Endpunkt und serverseitige Berechtigungsprüfung bleiben erhalten; keine Löschung als Test ausgeführt.

Bereitstellung: `app/Services/OfferPriceRequestService.php`, `app/Services/SpotPriceRequestRenderer.php` und die neue Lösch-View gemeinsam ausliefern. Keine Migration. PHP-Prüfungen für Platzierung, Sichtbarkeit, Bestätigung, CSRF und Routenberechtigungen bestanden; Übersicht im Browser auch mit Superadmin-Kontext ohne Löschformular geprüft. Lokal umgesetzt, noch nicht produktiv bereitgestellt.

## 30.09.2026 – Preisanfragen: Plus und Rückfragestatus rechts ausrichten

Das Plus zum Anheften steht auf Desktop und Mobilgeräten am rechten oberen Kartenrand. Auch der Rückfragestatus ist rechts ausgerichtet. Anfragekennung und Transportart bleiben links; die vorhandenen Aktionen haben eigenen Platz. Die Ausrichtung wird im Browser bei 1440/390/320 Pixeln geprüft.

## 30.09.2026 – Preisanfragen: kompakter Kopf und Anheften am Schreibtisch

Die Übersicht zeigt Anfragekennung und Transportart getrennt sowie beschriftete Von-/Nach-Spalten, mobil untereinander. Automatisch erzeugte Streckentitel werden nicht doppelt ausgegeben; individuelle Titel bleiben erhalten. Bearbeiten verwendet nur das Stift-Icon mit Tooltip und zugänglicher Beschriftung. Ein Plus oben rechts im Überschriftenblock verwendet die bestehende persönliche Schreibtisch-Speicherung; auch Detail-URLs werden erkannt. Die neue Referenzart `price_request` wird nur mit `offers.view`, gültigem Benutzer und ohne Mandantenkontext aufgelöst. Suche, Tagesagenda, Status, Rückfragelinks und übrige Aktionen bleiben erhalten.

Bereitstellung und Bedienung in `26-angebote-nach-typ.md`; sechs Anwendungsdateien gemeinsam ausliefern, keine Migration oder neue Route. Lokal umgesetzt, noch nicht produktiv bereitgestellt.

Prüfung: PHP-/SQLite-Regressionen für Benutzer-/Berechtigungsgrenzen, Mandantensperre, Kundenfallback, freie und gelöschte Anfragen; isolierter MariaDB-Test für persistierte Preisanfrage-Pins und bestehende Schreibtischabläufe bestanden. Browserprüfungen bei 1440/390/320 Pixeln bestätigen einmalige Adressausgabe, erhaltene individuelle Titel und Rückfragestatus, Stift-/Plus-Icons, Anheften ohne Duplikate, Neuladen und Wiederöffnen. Desktop und Mobilansicht visuell geprüft; Syntax und Diff-Whitespace ohne Fehler.

## 30.09.2026 – Rückfragestatus vollständig in der Preisanfragen-Übersicht

Die Übersicht zeigt je Anfrage **Offene Rückfrage** (gelb), **Rückfragen abgeschlossen** (grün) oder **Keine Rückfragen** (neutral), jeweils mit Direktlink zum Gespräch. Abschließen und erneutes Öffnen werden beim nächsten Laden sichtbar. Die Sammelabfrage im `PriceRequestConversationService` verwendet denselben gespeicherten Abschlusszustand wie die Detailansicht, liest keine Nachrichtentexte und bleibt auf die angezeigten Anfragen beschränkt. Bei Ladefehler bleibt die Warnung erhalten; kein vermeintlicher Leer- oder Abschlussstatus wird angezeigt.

Bereitstellung: `app/Services/PriceRequestConversationService.php`, `app/Http/Controller/OfferController.php`, `app/Views/offers/price-requests.php`, `app/Views/offers/price-request-conversation-badge.php` und `public/assets/admin/price-request-conversation.css` (Cacheversion 3). Keine Migration oder neue Route. Bedienung in `26-angebote-nach-typ.md` aktualisiert. Lokal umgesetzt, noch nicht produktiv bereitgestellt.

PHP-/SQLite- und isolierte MariaDB-Regressionen für leere, offene, abgeschlossene und erneut geöffnete Gespräche sowie Auswahlbegrenzung und Gleichheit mit der Detailansicht bestanden. Browserprüfung mit drei Statuskarten bei 1440/390/320 Pixeln einschließlich Links, erhaltenen Aktionen, Ladefehler und Überlauf bestanden; mobile Darstellung visuell geprüft. PHP-Syntax und Diff-Whitespace erfolgreich.

## 30.09.2026 – Antwortformular bei abgeschlossenen Rückfragen ausblenden

Die Gesprächs-View blendet bei Status **Abgeschlossen** das gesamte Antwortformular einschließlich Sendebutton aus. Verlauf, Abschlussangaben und **Rückfrage erneut öffnen** bleiben sichtbar. Nach erfolgreichem Wiederöffnen erscheint das Formular für berechtigte Bearbeiter wieder. Der Berechtigungshinweis erscheint weiterhin nur bei fehlendem Schreibrecht.

PHP-Regressionen und Controllerprüfungen bestanden. Browserprüfung bei 1440/390/320 Pixeln bestätigt Abschließen → Formular ausgeblendet → Wiederöffnen → Formular sichtbar und Nachricht absendbar. Nur synthetische lokale Daten verwendet. Bereitstellung betrifft `app/Views/offers/price-request-conversation.php`; keine Migration erforderlich. Lokal umgesetzt, noch nicht produktiv bereitgestellt.

## 30.09.2026 – Abschlussbutton auch für letzte Verfasser und Abschlussmail

Die Live-Ansicht der Preisanfrage 19 zeigte keinen Abschlussbutton, weil der angemeldete Benutzer die letzte Nachricht geschrieben hatte. Diese fachliche Einschränkung entfällt: Jeder angemeldete Bearbeiter mit `offers.view` und `offers.edit` kann den offenen Austausch ausdrücklich abschließen. Der Button bleibt unter dem Verlauf über dem Nachrichtenfeld; ein Hinweis erklärt die Bestätigung und Benachrichtigung aller anderen Beteiligten. Prüfung des aktuellen Nachrichtenstands, manueller Abschluss und ausdrückliches Wiederöffnen bleiben erhalten.

Nach erfolgreicher Speicherung des Abschlusses versendet `PriceRequestConversationNotificationService::notifyCompleted()` eine eigene inhaltsfreie Abschlussmail an Anfrage-Ersteller, zugeordnete Disponenten und bisherige Gesprächsverfasser, jeweils ohne den Abschließenden, dessen Adresse und Adressduplikate. Betreff und Mailtext bestätigen **Rückfragen beantwortet und abgeschlossen**, mit Link zum Gespräch. Wiederholte/abgewiesene Abschlussaktionen und erneutes Öffnen senden keine Abschlussmail. Versandfehler, ungültige Adressen oder fehlendes Absenderpostfach ändern den gespeicherten Abschluss nicht; die Seite zeigt einen Warnhinweis. Keine neue Migration über die bereits vorhandene 361 hinaus.

PHP-Tests für Abschluss durch letzte Verfasser, alle bisherigen Teilnehmer einschließlich Dritter/Vierter, fehlende/abweichende Abschlussbestätigung, getrennte Anfragen, inhaltsfreie Mail, keine Doppelmail und erhaltenen Abschluss bei Transport-/Absenderfehlern bestanden. Browserprüfung bei 1440/390/320 Pixeln bestätigt den Button beim letzten Verfasser, Abschluss unabhängig vom leeren Nachrichtenfeld, erneutes Öffnen und bestehendes Absenden. Syntax, Klassenimporte und Diff-Whitespace erfolgreich. Keine echten Abschlussnachrichten als Test versendet.

Produktiv bereitgestellt am 30.09.2026: ausschließlich die fünf betroffenen PHP-Dateien nach Vergleich mit dem Serverstand ausgetauscht und per SHA-256-Rücklesen verifiziert. Vorher-/Nachherfassungen, Manifest und Prüfergebnis liegen lokal unter `/private/tmp/weconnect-conversation-deploy-58piuipf/`. Live-Nachprüfung auf Preisanfrage 19 als Verfasser der letzten Nachricht bestätigt den sichtbaren Button **Rückfrage abschließen** unter dem Verlauf samt Abschlussmail-Hinweis. Kein Abschluss ausgelöst, keine produktiven Benachrichtigungen versendet.

## 30.09.2026 – Rückfragen ausdrücklich abschließen und alle Beteiligten informieren

Ersetzt die automatische Statusableitung der vorherigen Einträge: Der Gesprächsbereich bleibt während beliebig vieler Fragen und Antworten **Offen**. Erst **Rückfrage abschließen** setzt den gespeicherten Status auf **Abgeschlossen** und entfernt die Übersichtsmarkierung. Jeder Benutzer mit Bearbeitungsberechtigung kann als Empfänger übernehmen, auch ohne ursprüngliche Zuordnung; der Autor der letzten Nachricht kann seinen eigenen Beitrag nicht bestätigen. Ein veralteter Nachrichtenstand wird zurückgewiesen. Abschlussname und -zeit werden angezeigt. Weitere Nachrichten ändern den Abschluss nicht; **Rückfrage erneut öffnen** startet ausdrücklich einen neuen offenen Austausch. Preise, Anfragestatus und Gesprächsinhalte bleiben erhalten.

Neue deklarative POST-Route `/system/offers/price-requests/conversation-status` mit Anmeldung, `offers.view`, `offers.edit`, CSRF und bestehender Mandantensperre. Migration 361 legt `spot_price_request_conversation_completion` mit Anfragen-Fremdschlüssel und Löschkaskade an; die Laufzeit-Schemapflege ist idempotent. Bestehende Verläufe gelten bis zur ersten ausdrücklichen Bestätigung als offen. Die Übersicht liest denselben gespeicherten Abschlusszustand ohne Nachrichtentexte. Neue Tabelle in Backup/Restore aufnehmen; Service, Controller, Route und Views gemeinsam bereitstellen. Ablauf und Dateiumfang: `26-angebote-nach-typ.md` und `05-deployment-und-updates.md`.

Jede neue Nachricht benachrichtigt Anfrage-Ersteller, zugeordnete Disponenten und alle bisherigen Gesprächsverfasser außer dem aktuellen Absender. Dritte Teilnehmer bleiben auch für spätere Antworten im Empfängerkreis; andere Anfragen bleiben ausgeschlossen. Adressduplikate und die Adresse des Absenders werden übersprungen. Inhaltsfreie Benachrichtigung, bestehender Microsoft-Absender und Fehlerbehandlung bleiben erhalten. Abschlussaktionen selbst versenden keine Nachrichtenmail.

PHP-Regressionen für Hin-und-her-Austausch, beliebige/dritte Bearbeiter, ausgeschlossene Selbstbestätigung, veraltete Formulare, explizites Wiederöffnen, dauerhaft abgeschlossene Antworten, Autorensnapshot, getrennte Anfragen, CSRF/Berechtigungen, Detail-/Übersichtsstatus und Fehler bestanden. Benachrichtigungstests bestätigen dritten/vierten Teilnehmer, weitere Antworten an bisherige Verfasser, Adressdeduplizierung, Fremdanfragen-Ausschluss und ausschließlich simulierten Mailversand. MariaDB prüft Migration/Laufzeit in beiden Reihenfolgen, persistierten Abschluss, konkurrierende Nachrichten und Löschkaskade. Browserprüfungen bei 1440/390/320 Pixeln einschließlich eigenständigem Abschlussbutton bei leerem Pflichtfeld, erneutem Öffnen, Nachrichtensenden und Übersichtsmarkierung bestanden. Syntax, bestehende Struktur-/Berechtigungstests, Klassenimporte und Diff-Whitespace geprüft. Lokal umgesetzt; keine Produktivänderung und keine echten Benachrichtigungen.

## 30.09.2026 – Unbeantwortete Rückfragen in der Preisanfragen-Übersicht markieren

Die Übersicht zeigt bei offenen Rückfragen einen gelben Hinweis **Unbeantwortete Rückfrage** mit Direktlink zum Gespräch. Statusberechnung wie in der Detailansicht: Nachricht des Anfrage-Erstellers beantwortet vorherige Rückfragen; neuer Beitrag der Gegenseite öffnet den Status erneut. Preisstatus, Filter, Reihenfolge und vorhandene Aktionen bleiben erhalten. Leere Verläufe und fehlende Ersteller erzeugen keine Markierung; bei Ladefehler erscheint ein Hinweis statt einer stillschweigend vermeintlich vollständigen Statusanzeige.

`PriceRequestConversationService::unansweredRequestIds()` lädt die letzte Verfasser-ID nach Zeitpunkt und Nachrichten-ID für die angezeigten Anfragen gesammelt und verwendet die bestehende Statuslogik. Keine Nachrichtentexte in der Übersichtsabfrage und keine Abfrage pro Karte. Ausgabe über die neue View `price-request-conversation-badge.php`, aufgerufen vom bestehenden Kartenrenderer. `OfferController`, Service, `SpotPriceRequestRenderer`, Übersichts-View und Badge-View gemeinsam bereitstellen; vorhandenes Gesprächs-CSS Version 2 mitbenutzt. Keine neue Migration, Route oder externe Runtime-URL. Bedienung: `26-angebote-nach-typ.md`.

SQLite- und MariaDB-Regressionen für Eingrenzung auf angezeigte Anfragen, unbeantwortet/beantwortet/erneut offen, mehrere Disponenten, fehlenden Ersteller und chronologische Reihenfolge bestanden. Detail- und Übersichtsstatus stimmen überein. Browserprüfung mit echten Übersichts-/Karten-Views bei 1440/390/320 Pixeln prüft Markierung, unveränderte Aktionen, Gesprächslink, Verschwinden nach Antwort, Ladefehler und Überlauf; Screenshots geprüft. Bestehende Gesprächs-, Berechtigungs-, Strukturtests, Klassenimporte, PHP-Syntax und Diff-Whitespace erfolgreich. Nur synthetische lokale Daten verwendet. Lokal umgesetzt, noch nicht produktiv bereitgestellt.

## 30.09.2026 – Rückfragen direkt unter Transportdaten mit automatischem Status

Der Gesprächsbereich der Preisanfrage steht direkt unter den Transportdaten in der linken Spalte, auch mobil vor Preisantworten und Kontext. Die bestehende Spaltenausgabe liegt dafür in `app/Views/offers/price-request-detail-panels.php`; Ladungssicherung und Seitenbereiche bleiben enthalten.

Rückfragen zeigen **Unbeantwortet** oder **Beantwortet**, zusätzlich gibt es einen zusammengefassten Status im Gesprächskopf. Die bestehende Zuordnung des Mailversands ist maßgeblich: Ersteller der Preisanfrage = Innendienst; andere Verfasser = Gegenseite. Eine folgende Nachricht des Erstellers beantwortet die vorher offenen Rückfragen; spätere Beiträge der Gegenseite sind wieder offen. Andere Disponenten können diesen Status nicht gegenseitig schließen. Ableitung aus dem vorhandenen chronologischen Verlauf einschließlich Nachrichten-ID bei gleichen Zeitpunkten; keine zusätzliche Speicherung oder Migration. Keine Statusbehauptung bei leerem Verlauf, fehlendem Ersteller oder Ladefehler. Preisantworten und Anfragestatus bleiben unabhängig.

Bereitstellung: `OfferPriceRequestService`, `PriceRequestConversationService`, beide genannten Detail-/Gesprächs-Views und `price-request-conversation.css` (Cacheversion 2) gemeinsam aktualisieren. Bedienung: `26-angebote-nach-typ.md`. Lokal umgesetzt, noch nicht produktiv bereitgestellt.

Geprüft: Statuswechsel offen → beantwortet → neue offene Rückfrage, mehrere Disponenten, fehlender Ersteller, leerer Verlauf, Leserechte und Ladefehler; bestehende Nachrichten-, Controller-, Mail-, Berechtigungs- und Strukturtests sowie Klassenimporte bestanden. Browserregression mit echter Detailspalten-View bei 1440/390/320 Pixeln prüft Position unter Transportdaten, Statusanzeige, Überlauf, Klartextfeld, Pflichtfeld und tatsächlichen lokal abgefangenen POST. PHP-Syntax und Diff-Whitespace erfolgreich. Keine echten Nachrichten oder E-Mails versendet.

## 30.09.2026 – E-Mail-Hinweis bei neuen Rückfragen und Antworten

Erfolgreich gespeicherte Beiträge im Gesprächsbereich einer Preisanfrage lösen eine E-Mail an die Gegenseite aus: an den Ersteller bei Beiträgen anderer Benutzer, an die zugeordneten Disponenten bei Beiträgen des Erstellers. Keine Benachrichtigung an die eigene Benutzer-ID; gleiche Empfängeradressen werden zusammengefasst. Der neue `PriceRequestConversationNotificationService` lädt keinerlei Gesprächsinhalte. Die separate Mail-View enthält nur einen allgemeinen Hinweis, Anfrage-Nummer und Link zum geschützten Gesprächsbereich sowie die Aufforderung, ausschließlich in WeConnect zu antworten. Kein Rückfragetext, Auszug oder Preis in der Mail.

Versand über die vorhandene benutzerbezogene Microsoft-Absenderauswahl wie beim Angebotsversand (`M365SenderService`), ohne zusätzliche CC/BCC-Empfänger. Das ausgewählte Postfach wird als tatsächlicher Versandabsender übergeben, damit Abwesenheitsmeldungen dort ankommen können. Ohne verfügbares Benutzerpostfach bleibt der bestehende Systemmail-Fallback maßgeblich; persönliche Zustellung von Abwesenheitsmeldungen ist dann nicht gewährleistet. Versandfehler und fehlende Empfänger führen zu einer sichtbaren Warnung bei weiterhin gespeicherter Nachricht; kein erneuter Nachrichtenentwurf und kein automatischer Wiederholungsversand. Fehlerprotokollierung nur mit Anfrage-ID. Controller, neuer Benachrichtigungsservice, Gesprächs-View und Mail-View gemeinsam bereitstellen; keine neue Migration. Bedienung und Fehlerbehandlung: `26-angebote-nach-typ.md`.

PHP-Regressionen für beide Empfängerrichtungen, benutzerbezogenen Versandabsender, Anfrageabgrenzung, Ausschluss eigener/doppelter Empfänger, inhaltsfreie Mail, Gesprächslink, fehlende Adressen und Versandfehler bestanden. Controllerprüfungen sichern Versand erst nach erfolgreicher Speicherung und erhaltene Nachrichten bei fehlgeschlagener Mail oder nicht verfügbarem Absender ab. Bestehende Gesprächs-, Berechtigungs-, Syntax- und Klassenimportprüfungen erfolgreich; Browserregression bei 1440/390/320 Pixeln bestanden. Nur simulierter Mailtransport verwendet; keine echten E-Mails versendet. Lokal umgesetzt, noch nicht produktiv bereitgestellt.

## 30.09.2026 – Absenden von Rückfragen korrigiert

Auf der Live-Detailseite wurde das neue Nachrichtenfeld von der globalen EditorJS-Automatik ausgeblendet. Das weiterhin leere Pflichtfeld blockierte die native Browservalidierung, bevor das Formular abgesendet werden konnte. Die Gesprächs-View nimmt das Klartextfeld nun mit `data-editorjs="off"` ausdrücklich von dieser Automatik aus. Pflichtfeldprüfung, Längenbegrenzung und vorhandene Speicherung bleiben erhalten; andere Editorfelder bleiben unverändert.

Der erweiterte Browsertest lädt die echten EditorJS-Bibliotheken und den globalen Initialisierer. Er reproduzierte den Fehler vor der Korrektur und prüft danach sichtbare Eingabe, blockierte Leerabgabe sowie einen tatsächlichen Klick auf „Nachricht senden“ mit genau einem lokal abgefangenen POST inklusive Klartext, Anfrage-ID und CSRF bei 1440/390/320 Pixeln. Bereitstellung: nur `app/Views/offers/price-request-conversation.php` aktualisieren und die Detailseite neu laden; keine Migration. Lokal korrigiert; keine Produktivnachrichten versendet.

## 30.09.2026 – Gesamtpreisantworten ohne einzeln beauftragbare Positionspreise

Bei Preisart **Gesamtpreis** bleibt das Gesamtpreisfeld auch bei vorhandenen Positionswerten bearbeitbar. Die Eingabe verteilt den Gesamtpreis intern nach Anzahl; Positionsänderungen berechnen die Summe neu. Serverseitig hat ein ausdrücklich eingegebener Gesamtpreis Vorrang. Positionsantworten behalten ihre Vollständigkeits- und Währungsprüfung.

Die SPOT-Preisanfragesuche bietet die ausdrückliche Auswahl einer aktuellen abgegebenen persönlichen Preisantwort. Auswahl und Aktualität werden beim Übernehmen erneut geprüft; abgelehnte, offene, fremde oder durch geänderte Anfragedaten veraltete Antworten werden nicht übernommen. Die bisherige Übernahme gemeinsamer Transportdaten bleibt auswählbar. Antwortdaten werden gesammelt zu den angezeigten Anfragen geladen.

Übernommene Gesamtpreisantworten speichern eine gemeinsame `price_package`-Zuordnung an ihren SPOT-Zeilen. Alle Transportpositionen und Relationen bleiben erhalten. PDF und Angebotstext geben nur den Gesamtpreis dieser Gesamtleistung mit dem Hinweis auf ausschließlich gemeinsame Beauftragung aus; interne Positionspreise und Relationsteilpreise sind unabhängig von PDF-Schaltern verborgen. Die Zuordnung übersteht Normalisierung, Bausteinbearbeitung, erneutes Speichern und die erfasste Mandanten-PDF-Aufbereitung. Normale Positionsangebote bleiben unverändert. Keine Migration, keine neue Route oder externe Runtime-URL. Services, Renderer, Views und das Browserasset gemeinsam bereitstellen; `price-request-response.js` hat Cacheversion 2. Bereits gespeicherte Angebote und archivierte Dokumente werden nicht rückwirkend umgeschrieben. Bedienung und Bereitstellung: `26-angebote-nach-typ.md`.

Geprüft: PHP-Regressionen für direkte Gesamtpreiseingabe, Auswahl/Aktualität, LTL/Stückgut/FTL, mehrere Relationen, Rundung, CHF, Speichern/Laden, gemischte Angebote und alle PDF-Preisoptionen; bestehende SPOT-, FTL-, Anfrage-, Such- und Mandanten-PDF-Tests bestanden. Browserprüfungen für Eingabe und Antwortauswahl bei 1440/390 Pixeln sowie Angebotsdarstellung bei 1000/390 Pixeln bestanden, Screenshots geprüft. PHP-/JavaScript-Syntax, Klassenimporte und Diff-Whitespace erfolgreich. Der allgemeine `monolith_growth_guard_test.php` scheitert bereits im unveränderten HEAD an `OfferNoteService::` in `app/Views/offers/show.php`; dieser unabhängige Bestandsfehler wurde nicht geändert. Lokal umgesetzt, noch nicht produktiv bereitgestellt.

## 30.09.2026 – Interner Austausch zu Tagespreis-Preisanfragen

Die Detailseite bietet am Ende **Rückfragen an den Innendienst** mit chronologischem Gesprächsverlauf, Verfasser, Zeitpunkt, markierten eigenen Nachrichten und Eingabefeld für Rückfragen und Antworten. Schreiben setzt `offers.view` und `offers.edit` voraus; Leseberechtigte sehen den Verlauf. Nachrichten werden unabhängig von Preisantworten und Anfragestatus angehängt; nach dem POST erfolgt eine 303-Weiterleitung zum Gesprächsbereich. Fehler lassen den Entwurf erhalten. Kein automatischer Mailversand; neue Beiträge werden über **Aktualisieren** geladen.

Neuer benannter Controller, Service, View und abgegrenztes CSS; deklarative POST-Route mit bestehender Mandantensperre. Migration 360 bzw. Laufzeit-Schemapflege erzeugt `spot_price_request_messages`; Verfasser werden aus der Anmeldung übernommen, der Text wird auf 5.000 Zeichen begrenzt und HTML-sicher dargestellt. Fremdschlüssel entfernt beim endgültigen Löschen einer Anfrage deren Nachrichten. Bereitstellung und Bedienung: `26-angebote-nach-typ.md`.

PHP-Regressionen für Speicherung, getrennte Anfragen, Autoren, Validierung, erhaltene Preise/Status, Escaping, Fehler-/Leerzustände, Login, Berechtigungen, CSRF, Weiterleitung und Mandantensperre bestanden. Isolierter MariaDB-Test prüft Migration und Laufzeit-Schema in beiden Reihenfolgen, Unicode, parallele Transaktionen und Löschkaskade. Browserprüfung bei 1440/390/320 Pixeln einschließlich Formularwerten und Überlauf bestanden; bestehende Preisrequest-Struktur-/Berechtigungstests und Klassenimportprüfung erfolgreich. Lokal umgesetzt, noch nicht produktiv bereitgestellt.

## 30.09.2026 – Preisanfrage-Mail mit gegliederter Zusammenfassung

Der Platzhalter `{price_request.summary}` wird im Mailtext als formatierte Anfrageübersicht mit Kunde, Angebot, Art, gewünschter Preisart und vorhandenem Ladedatum ausgegeben. Je Relation folgen getrennte Abhol-/Zustelladressen und die jeweiligen Lade-/Entladezeiten. Firma, Straße, PLZ/Ort und ausgeschriebenes Land stehen in eigenen Zeilen, Wochentage sind hervorgehoben. Die Adresse wird nicht erneut in einer langen Zeitenüberschrift wiederholt. Weitere Stopps und freie Hinweise bleiben zugeordnet.

Die vorhandene Mailvorlage einschließlich Einleitung, Antwort-/Ablehnungslinks und Grußtext bleibt maßgeblich. Vorlagen ohne Zusammenfassungs-Platzhalter erhalten keinen zusätzlichen Abschnitt. Darstellung in `app/Views/offers/price-request-mail-summary.php`, Einbindung über `SpotPriceRequestRenderer::mailTemplateHtml()`; variable Inhalte werden erst nach der Vorlagenkonvertierung HTML-sicher eingesetzt. Beide Dateien gemeinsam bereitstellen, keine Migration oder Vorlagen-Neuspeicherung erforderlich.

PHP-Regressionen für Text-/HTML-/Editor-Vorlagen, LTL/Stückgut/FTL, mehrere Relationen/Stopps, manuelle Zeiten, fehlende Zeiten, erhaltene Links und HTML-Escaping bestanden. Lokale Mailvorschau bei 800/390 Pixeln geprüft; bestehende Adresszeitenregression, Syntax- und Klassenimportprüfung erfolgreich. Keine echten Mails versendet. Lokal umgesetzt, noch nicht produktiv bereitgestellt.

## 30.09.2026 – Optionale Lade- und Entladezeiten in Preisanfragen erfassen

Erstellen und Bearbeiten bieten je Adresse ein sichtbares, optionales Textfeld für Lade- bzw. Entladezeiten. Bekannte Zeiten und Hinweise können auch ohne Stammdatenvorgabe eingegeben werden. Vorhandene Angaben bleiben vorbelegt und bearbeitbar. Die Werte werden im bestehenden Anfrage-Snapshot gespeichert und in Transportdetails sowie Anfragemails ausgegeben; Kundenstammdaten bleiben unverändert. Adresswechsel, manuelle Adressänderung und Entfernen setzen die zugehörigen Zeiten weiterhin zurück.

Adresszeiten-View, `price-request-address-hours.js` und `SpotPriceRequestRenderer.php` gemeinsam bereitstellen; die Script-Version wurde für Browser-Caches erhöht. Keine Migration. PHP-Regressionen für LTL/Stückgut/FTL, optionale Leerwerte, Snapshot-Wiederherstellung, Detail-/Mailausgabe und Escaping bestanden. Browserprüfung bei 1440/390 Pixeln für Vorbelegung, manuelle Eingabe, zusätzliche/entfernte Stopps und FTL sowie bestehende Preisantworten bestanden; Syntax-, Struktur- und Klassenimportprüfung erfolgreich. Lokal umgesetzt, noch nicht produktiv bereitgestellt. Bedienung: `26-angebote-nach-typ.md`.

## 30.09.2026 – Lade- und Entladezeiten auf gleicher Höhe

Nebeneinander angezeigte Abhol- und Zustellstellen teilen sich die Zeilenhöhe für Adresse und Zeiten. Dadurch beginnen Lade- und Entladezeiten auch bei unterschiedlich langen Firmennamen oder Adressen auf gleicher Höhe; dies gilt ebenso für weitere Stopps. Auf schmalen Ansichten bleiben die Blöcke untereinander. Umsetzung mit CSS-Subgrid in der Adressview und `admin-pro.css`, ohne JavaScript oder Datenänderung. Browserprüfung bei 1440/1024/390/320 Pixeln einschließlich langer Firmennamen und mehrerer Stopps sowie PHP-Adresszeitenregression bestanden. Lokal umgesetzt, noch nicht produktiv bereitgestellt.

## 30.09.2026 – Adressen und Wochenzeiten in Preisanfragen übersichtlich darstellen

Die Transportdetails zeigen Abhol- und Zustellstellen als getrennte Adressblöcke. Firmenname, Straße, PLZ/Ort und ausgeschriebenes Land stehen in eigenen Zeilen; Lade- bzw. Entladezeiten folgen als Tabelle mit Wochentag und Zeitfenstern. Freie Hinweise bleiben beim zugehörigen Stopp erhalten. Mehrere Stopps sind nummeriert, fehlende Adressen und Zeiten ausdrücklich gekennzeichnet. Die Darstellung passt sich der verfügbaren Breite an.

Darstellung in `app/Views/offers/price-request-stops.php`, eingebunden über `SpotPriceRequestRenderer`; CSS in `admin-pro.css`. Keine Änderung an gespeicherten Daten, Formularen oder Anfragemails; keine Migration. PHP-Regressionen für LTL/Stückgut/FTL, mehrere Stopps, alte Adressfelder und HTML-Escaping sowie Browserprüfung bei 1440/1024/390/320 Pixeln bestanden. Syntax-, Struktur-, Service- und Klassenimportprüfungen erfolgreich. Bereitstellung: `26-angebote-nach-typ.md`. Lokal umgesetzt, noch nicht produktiv bereitgestellt.

## 30.09.2026 – Preisanfragen aus der SPOT-Aktionsfläche starten

Die Blockbearbeitung bietet oben **Preisanfrage anfragen** und **Preisanfrage laden**. Anfragen speichert den Baustein und öffnet das vorhandene Formular mit Transportdaten und Kundenkontext; Empfänger und Preisart werden dort gewählt. Angebotspreise werden nicht als Disponentenpreise vorbelegt. Die Anfrage wird beim Versand mit Angebot und Baustein verknüpft; danach erfolgt die Rückkehr zum Baustein. Die Ladeaktion verwendet unverändert die Suche mit Unternehmensfilter und Popup-Übernahme.

Geprüft: LTL-/Stückgut-/FTL-Vorbelegung, leere Bausteine, Kunden-/Ansprechpartnerkontext, Ausschluss vorhandener Preise, ungültige/deaktivierte/fremde Bausteine und Mandantensperre. Browserprüfung bei 1440/390 Pixeln für Aktionsfläche, aktuelle Formulardaten, Vorbelegung, Empfängerauswahl und POST-Übergabe bestanden; keine echten E-Mails versendet. Bestehende PHP-Regressionen, Syntax- und Klassenimportprüfung erfolgreich.

Vorbelegung und Prüfung des aktivierten SPOT-Bausteins liegen im neuen `OfferBlockPriceRequestService`; vorhandene Controller-, Speicher- und View-Struktur bleibt erhalten. Kein Versand beim bloßen Starten, keine neue Route, Migration oder externe URL. Bedienung: `26-angebote-nach-typ.md`. Lokal umgesetzt, noch nicht produktiv bereitgestellt.

## 30.09.2026 – Eingabe in der Kunden-Livesuche der Preisanfrage korrigiert

Im Erstellformular löste jeder Tastendruck den Auswahl-Rücksetzer aus, der zugleich den Suchtext leerte. Der seitenlokale Handler überschreibt das Suchfeld jetzt nicht mehr; Eingabe, Auswahltext und explizites Entfernen verwaltet weiterhin die gemeinsame Firmenauswahl. Die abhängige Ansprechpartner-Auswahl wird bei einer Suchänderung weiterhin zurückgesetzt und auf den ausgewählten Kunden begrenzt.

Browserregression für fortlaufende Eingabe, Ersetzen einer Auswahl, Suche nach Kundennummer, Maus-/Tastaturauswahl, Entfernen und Ansprechpartner bestanden, einschließlich bestehender Feldausrichtung bei 1440/1024/390 Pixeln. Der neue Eingabetest reproduzierte den Fehler vor der Korrektur. PHP-Syntax-, Struktur-, Berechtigungs- und Klassenimportprüfung bestanden. Bereitstellung: `26-angebote-nach-typ.md`. Keine Migration; lokal korrigiert, noch nicht produktiv bereitgestellt.

## 30.09.2026 – Preisanfragen beim Laden zuerst nach Unternehmen filtern

Die Suche im SPOT-Baustein startet mit den Preisanfragen des Unternehmens im Zielangebot. Eine direkte Kundenzuordnung hat Vorrang; fehlt sie, zählt der Kunde des verknüpften Angebots. „In allen Preisanfragen suchen“ erweitert die Suche auf alle nicht stornierten Anfragen, einschließlich freier Anfragen und anderer Unternehmen. Der Suchtext und der Übernahme-/Popup-Kontext bleiben beim Wechsel erhalten. Ohne Kundenbezug startet die Gesamtsuche; ohne Unternehmenstreffer bleibt der Hinweis zur bewussten Erweiterung sichtbar. Die Suche ist nicht mehr auf die ersten 100 Datensätze begrenzt.

Regressionen bestanden: SQL-Auswahl mit direkter/geerbter Zuordnung, über 100 Anfragen, fehlendem Unternehmen und leerem Ergebnis; Browserprüfung bei 1440/390 Pixeln mit Filterwechsel, erhaltenem Suchtext und unverändertem Übernahmeziel. Bestehende Berechtigungs-/Routentests, Preisantworttests und Klassenimportprüfung bestanden.

Darstellung und Livesuche liegen in einer eigenen View und Frontend-Assets, die Datenabfrage im `SpotPriceRequestSearchService`. Bestehende Berechtigungen, Sortierung und Übernahme bleiben erhalten. Keine Migration, keine neue Route und keine externe URL. Lokal umgesetzt, noch nicht produktiv bereitgestellt. Bereitstellung und Bedienung: `26-angebote-nach-typ.md`.

## 30.09.2026 – Preisanfragen: gewünschte Preisart, persönliche Kalkulation und Adresszeiten

Erstellung und Bearbeitung verlangen die gewünschte Preisart (Positionspreise/Gesamtpreis); Detailansicht und Anfragemail zeigen sie an. Die persönliche Antwort übernimmt diese Vorgabe und erlaubt weiterhin eine eigene Auswahl. Positionspreise sind auch beim Gesamtpreis nutzbar und werden mit der Anzahl summiert. Preisart und Einzelpreise werden im vorhandenen Antwort-Snapshot je Empfänger gespeichert; ungültige Preise, gemischte Währungen und veraltete Anfragedaten werden beim Speichern geprüft.

Aus Kundenstammdaten ausgewählte Lade-/Entladeadressen übernehmen vorhandene Wochenzeiten und ergänzende Hinweise. Die Hinweise bleiben je Stopp gespeichert und erscheinen im Formular, in den Transportdetails und in der Anfragemail. Adresswechsel oder manuelle Adressänderung entfernen überholte Hinweise. Keine Migration, keine externe URL. Bedienung und Bereitstellung: `26-angebote-nach-typ.md`. Lokal umgesetzt, noch nicht produktiv bereitgestellt.

Geprüft: PHP-Regressionen für LTL/Stückgut/FTL, Gesamtpreis/Positionspreise, JSON-Wiederherstellung je Antwort, Validierung, Pflichtauswahl, Adresszeiten mit Kundenbindung und HTML-Escaping. Browserregression für Preisantwort und Adressauswahl bei 1440/390 Pixeln sowie bestehende Feldausrichtung bei 1440/1024/390 Pixeln bestanden. Bestehende Rechte-, Struktur-, SPOT- und Mailangebotsprüfungen sowie Klassenimportprüfung erfolgreich.

## 30.09.2026 – Formularfelder der Tagespreis-Anfrage ausgerichtet

Die Beschriftung der Anfrageart berücksichtigt jetzt die Höhe der benachbarten Livesuche-Kennzeichnungen. Kunde, Ansprechpartner und Anfrageart stehen dadurch auf derselben Eingabehöhe. Das Erstellformular übernimmt die vorhandene Ansprechpartner-Beschriftung in die Livesuche, statt sie doppelt auszugeben. Browserregression bei 1440/1024/390 Pixeln mit ausgewähltem und entferntem Kunden bestanden. Lokal umgesetzt, noch nicht produktiv bereitgestellt; keine Migration erforderlich.

## 29.09.2026 – KI-Auswertung getrennt von der internen Angebotsnotiz

Neue Mailangebote speichern Auswertung, Rückfragen, Ursprungsmail und Vorlagenhinweis im separaten Klartextfeld `offers.ai_assistant_note`. Die interne Notiz wird nicht automatisch befüllt oder ergänzt. Die KI-Auswertung hat ein eigenes Eingabefeld und einen geschlossenen globalen Accordion-Bereich in der Angebotsansicht; sie löst den bestehenden Notizdialog nicht aus. Ältere Formulare ohne das Feld erhalten gespeicherte KI-Auswertungen. Bei erkannten früheren Mailnotizen ist eine bewusste Kopie in ein leeres KI-Feld möglich, ohne die interne Notiz zu verändern oder sofort zu speichern.

Vor Bereitstellung Migration 359 ausführen (nullable LONGTEXT, keine Bestandsverschiebung). Ohne Spalte wird ein Schreibversuch des KI-Feldes abgewiesen. Kein externer Dienst und keine neuen Secrets. Handbuch: `angebot-aus-mail.md`. Lokal umgesetzt, noch nicht produktiv bereitgestellt.

## 29.09.2026 – Interne Notiz aus Mailangebot bleibt gültiges Editor-Dokument

Beim Erstellen wurde der Vorlagenhinweis bisher als Klartext an die Editor.js-JSON-Notiz angehängt. Damit war die Notiz kein gültiges Editor-Dokument mehr und erschien als Roh-JSON. Der neue `MailOfferNoteService` ergänzt den Hinweis als Absatz und erhält vorhandene Blöcke, Formatierung und Metadaten. Die Angebotsansicht und das Bearbeitungsformular erkennen zusätzlich exakt dieses Altformat und stellen es lesbar bzw. editierbar dar; unverwandte Klartexte und ungültige Inhalte bleiben unverändert. Keine Datenbank-Massenänderung, keine Migration, kein externer Aufruf. Lokal korrigiert, noch nicht produktiv bereitgestellt. Regressionen: `mail_offer_note_test.php` und Erstellen mit echtem Editor-JSON im isolierten MariaDB-Test.

## 29.09.2026 – Verständliche Bestätigungen beim Mailangebot

Die Mailprüfung verwendet jetzt „Meine Ergänzungen klären die offenen Fragen.“ und „Angaben und Angebotsvorlage sind korrekt.“. Die manuelle Klärung erscheint nur bei Rückfragen, geänderter Klarstellung oder abweichender Vorlagenzuordnung; bei weiteren Eingaben wird sie zurückgesetzt. Der Server prüft die Voraussetzungen weiterhin unabhängig von JavaScript. Ohne JavaScript wird ein neu entstandener Klärungsbedarf nach dem Absenden angezeigt. Keine Änderung an Erstellung oder Versand. Die lokale Vorlage enthält keine wörtlichen `&#x20;`-Zeichen; die Beschriftungen werden zusätzlich im Browser geprüft. Lokal umgesetzt, kein Produktivdeployment.

## 29.09.2026 – Angebotsfreigabe: getrenntes Migrationspaket mit Workflow-Nachweis

Vorbereitetes Schema-Paket unter `_database/staged/tenant-offer-workflow/` für acht Freigabe-/Versandnachweistabellen aus den lokalen Schritten 036 und 053–058; unveränderte Quellen mit SHA-256-Manifest. Kein Import historischer Freigaben, keine Rollen-/Benutzerberechtigung und keine produktive Aktivierung. Neuer Integrationseinstieg prüft mit dem vorhandenen bewachten MariaDB-Workflow echte Runner-Ausführung, protokollierte Wiederholung, Bestandserhalt und vollständige Freigabe-/Archiv-/Versandabläufe. Paket- und bisherige Testvariante bestanden, Mailtransport simuliert.

Produktiver Nur-Lese-Abgleich bestätigt wesentliche Grundschlüssel, zeigt aber weitere fehlende Betriebsgrundlagen und die weiterhin lokale Begrenzung des neuen Angebotswegs. Daher keine Produktionsmigration ausgeführt. Voraussetzungen, konkreter Übernahmeumfang und Grenzen bei DDL-Teilfehlern dokumentiert; Produktivumgebung wird nicht auf lokal umgestellt. Die Entwürfe 209/210/430 bleiben wie beauftragt zurückgestellt.

## 29.09.2026 – Mailangebote ausschließlich aus vollständigen Vorlagen

Der Mailablauf verlangt jetzt eine aktive vollständige Angebotsvorlage aus dem bestehenden Bausteinsatz-Katalog. Freie Einzelbausteinauswahl entfällt. Sämtliche Vorlagenbausteine einschließlich der bestehenden Vorlagen-Pflichtbausteine werden übernommen; leere, unvollständige, deaktivierte oder seit der Bestätigung geänderte Vorlagen werden nicht stillschweigend verarbeitet. Die übrige manuelle Angebotserstellung bleibt unverändert.

Unter KI-Einstellungen → Angebot aus Mail sind FTL, LTL/Stückgut, Tagespreis/laufender Tarif, Zusatzleistungen sowie Pflichtangaben/Rückfragen separat definierbar und gemeinsam mit den Anweisungen versioniert. FTL ist betrieblich als Sattelzug oder Motorwagen mit Anhänger mit maximal 24 t Nutzlast definiert; das tatsächliche Ladungsgewicht bleibt eine Angabe der Kundenanfrage. Die KI erhält zusätzlich vollständige Vorlagenreferenzen ohne Vorlagenpreise. Keine neue Migration oder externe URL. Lokal umgesetzt, noch nicht produktiv bereitgestellt. Details: `angebot-aus-mail.md`.

Geprüft mit synthetischen Analyseantworten, vollständiger Vorlagenübernahme und Rollback in isolierter MariaDB sowie Browserprüfungen der Mailbearbeitung und KI-Definitionen auf Desktop/Mobil. Definitionen werden auch bei eigener Hauptanweisung übertragen; Versionsentwurf, Aktivierung, Rücknahme und Erhalt bei älteren Formularen sind abgedeckt.

## 29.09.2026 – Historische Angebotsarchive geprüft; Freigabeübergang abgegrenzt

Die Entwürfe 209/210/430 bleiben auf ausdrücklichen Nutzerwunsch offen und unverändert. Anschließend alle 1.068 registrierten PDF-Archive zu 514 Angeboten produktiv ausschließlich lesend auf Eigentumsbezug, Unveränderlichkeitskennzeichnung, Archivpfad, Verfügbarkeit, Größe, PDF-Header und SHA-256 geprüft: keine Abweichungen. Keine fachliche Vollabnahme aller PDF-Seiten und keine Änderung gespeicherter Archive.

Produktiv fehlt die neue Tabelle `tenant_offer_approval_documents`. 29 freigegebene und drei angeforderte Angebote für den Übergang erfasst; zwölf freigegebene Angebote ohne Ereignisarchiv `approved`. Keine automatische Adoption, Neufreigabe, Migration oder Übermittlung ausgeführt. Veraltete aktuelle Zusammenfassungen in den Projektunterlagen berichtigt; historische Fortschreibungen erhalten. Prüfbericht und konkreter nächster Migrations-/Übernahmeschritt: `_docs/angebot-archiv-freigabe-bestand.md`.

## 29.09.2026 – Token-Verwendungszweck im KI-Protokoll

Jede Anfrage zeigt zusätzlich zur Funktion eine verständliche Zweckbeschreibung, auch bei vorhandenen Einträgen und Fehlern. Alle fünf bekannten Vorgänge sind abgedeckt; Kostenabfragen werden als Aufrufe ohne Tokenverbrauch erklärt. Die Seite erläutert Eingabe-/Ausgabetokens, mitgesendeten Kontext und die fehlende Aufteilung auf einzelne Felder. Ein Link öffnet den OpenAI-Verbrauch; Handbuch und Oberfläche erklären die Grenze freier Zweckangaben sowie die mögliche Trennung über Projekte/API-Schlüssel. Keine neue Migration, keine Änderung der Provider-Payloads oder Speicherung von Inhalten. Lokal umgesetzt, nicht produktiv bereitgestellt.

Handbuch um die Einordnung von OpenAI-Webhooks ergänzt: Ereigniszustellung für asynchrone Aufträge, keine Erweiterung der Usage-Gruppierungen. Vier gezielte PHP-Regressionen, Syntax-/Klassenimportprüfung sowie Browserprüfung bei 1440/390 Pixeln einschließlich Filter und Seitennavigation bestanden. Keine echten OpenAI-Aufrufe; kein Webhook eingerichtet.

## 29.09.2026 – PDF-Frachtbeschreibung produktiv bereitgestellt und geprüft

Die Korrektur in `OfferFreightPdfRenderer.php` und `offers/freight/matrix-pdf.php` ist auf dem Server aktiv. Ausgangsdateien entsprachen dem getesteten Stand; Sicherung und SHA-256-Manifest unter `../private/pdf-matrix-description-20260929-163625/` relativ zu `~/httpdocs`. Zielhashes stimmen mit den lokal getesteten Dateien überein. Nach Neuladen zeigt Angebot 6 auf PDF-Seite 2 die unveränderten 20 Preise ohne JSON-Text; weiterhin acht Seiten. Der Frachtmatrix-Prüfpunkt von Angebot 6 ist geschlossen. Keine weitere Angebotsdatenänderung, kein Versand und keine Ersetzung von Versandarchiven. Vier fehlende Matrixstände in den Entwürfen 209/210/430 bleiben offen. Details: `_docs/angebot-fracht-einzelpruefung-3-6-16.md`.

## 29.09.2026 – Angebot aus Kundenmail mit KI-Prüfschritt

WeMail erhält den Button **Angebot aus Mail** an der geöffneten Nachricht. Eigener Controller und Services analysieren den Mailtext über den vorhandenen KI-Zugang, ordnen Kunden nur bei eindeutigen Adresstreffern zu, fragen unklare Leistungen nach und übernehmen bestätigte Bausteine in einen Angebotsentwurf. Transportdaten werden für SPOT und die bestehende Schnellpreisanfrage vorbelegt; Disponenten werden manuell per Livesuche ausgewählt. Kein automatischer Kunden-/Preisanfragenversand und keine KI-Preise. Die Originalmail wird über den bestehenden EML-Service archiviert; ein Archivfehler wird getrennt vom gespeicherten Entwurf angezeigt.

Der neue Erkennungsbereich verwendet die gemeinsame KI-Konfiguration, Anweisungsversionen und das bestehende Anfrageprotokoll. Benutzer-/Arbeitskontextbindung, CSRF, Postfachprüfung, begrenzte Sitzungslaufzeit und atomare Entwurfserstellung sind abgesichert. Der experimentelle Mandantenmodus bleibt für diesen noch globalen Mail-/Preisanfrageablauf gesperrt. Keine neue Migration oder externe Runtime-URL. Bedienung, Übermittlungsumfang, Grenzen und Bereitstellung: `angebot-aus-mail.md`. Lokal umgesetzt; kein Produktivdeployment und keine Live-Mail-/OpenAI-Aufrufe.

## 29.09.2026 – PDF-Frachtbeschreibung: Editor-JSON korrekt als Text ausgeben

Bei der nachgeholten PDF-Prüfung von Angebot 6 war oberhalb der vollständigen Matrix ein leerer Editor.js-Absatz als JSON sichtbar. Der gemeinsame Matrixrenderer wandelt Editor-Inhalte nun lokal mit der bestehenden Texthilfe um; das Template erhält Zeilenumbrüche und escaped weiterhin die Ausgabe. Leere Beschreibungen entfallen. Keine Daten- oder Preisänderung. Regressionstests für beide PDF-Wege, leere/gefüllte Beschreibungen, Escaping und Datenbankfreiheit sowie Matrixpreis-/Abmessungstests bestanden; echte PDF-Erzeugung im Renderertest erfolgreich. Produktive Bereitstellung und anschließende Sichtprüfung warten noch auf die erneute Plesk-Anmeldung.

Der aktualisierte Web-Gesamtlauf bestätigt 596 Angebote, 1.845 vollständige und 1.977 historische Positionen, keine manuellen Positionsbefunde. Weiter offen: vier fehlende Matrizen in den Entwürfen 209/210/430. Dokumentationswert bei Angebot 6 / 3 Paletten / Zone 1 von irrtümlich 63,11 auf den angezeigten Preis 63,21 EUR berichtigt; kein Angebotswert geändert. Nachweise: `_docs/angebot-fracht-einzelpruefung-3-6-16.md`.

## 29.09.2026 – Angebot 6: historischer Tarifstand getrennt

Die 20 Positionen der aktuellen Matrix verbleiben unverändert im aktiven Baustein 184; dessen Tarifauswahl entspricht nun Matrix 38 / Tarif 7. 55 ältere Positionen und Matrixkopf 37 wurden nach frischer privater Sicherung in den inaktiven historischen Baustein 8410 verschoben. Preise, Mengen, historische Zellen und Versandarchive erhalten; erlaubte Änderungen vor Commit vollständig geprüft. Keine Änderung am Recovery-Service.

Unabhängige Datenprüfung erfolgreich: Angebot 6 ohne offene Befunde. Global 592 Angebote, 1.845 vollständige und 1.977 inaktive Positionen, keine manuell zu prüfenden Positionen; vier fehlende Matrixstände verbleiben in den Entwürfen 209/210/430. PDF-Sichtprüfung nach Änderung und Web-Prüfseitenaktualisierung wegen abgelaufener Anmeldung und anschließend nicht erreichbarer Browsersteuerung noch offen. Der historische Baustein darf erst nach separater Wiederherstellung seiner leeren Matrix reaktiviert werden. Sicherung, Grenzen und nächste fachliche Entscheidungen: `_docs/angebot-fracht-einzelpruefung-3-6-16.md`, Betriebshinweise in `_manual/05-deployment-und-updates.md`.

## 29.09.2026 – KI-Anweisungen übersichtlich bearbeiten

Die KI-Einstellungsseite zeigt per Bereichsauswahl jeweils eine direkt bearbeitbare Anweisung mit aktiver Versionsnummer. Versionen, Zusatzregeln/Modelloptionen und gemeinsamer API-Zugang sind separat aufklappbar. Lange doppelte Erläuterungen entfallen. Unveränderte Funktionen: inaktive Entwürfe, historische Vorschau, Vorlage laden, Aktivierung, Haupt-/Bereichsschalter, Schlüsselverwaltung und Guthaben. Auswahl, Direktlinks, ungespeicherte Eingaben und Fehlerfokus bleiben auch bei Tastaturbedienung erhalten. Die Standardansicht enthält nur ein sichtbares Anweisungsfeld.

PHP- und Desktop-/Mobilbrowserregressionen bestanden; kein neues Datenbankschema und keine Änderung gespeicherter Anweisungen. Produktiver Stand am 29.09.2026 geprüft: Nach Freigabe des Browser-Dateizugriffs wurde das CLI-Prüfpaket im privaten Webspace-Verzeichnis abgelegt. `--check` meldete für alle sieben betroffenen Dateien `UNCHANGED` und `CHECK OK`; die produktiven Dateien entsprachen bereits bytegenau dem geprüften Paket, daher war kein erneutes Ersetzen erforderlich. Private Prüfsicherung und SHA-256-Manifest: `private/ai-ui-20260929-124304-a7fa3f/`. Live geprüft: vereinfachte Ansicht, Bereichswechsel, jeweils ein sichtbares Anweisungsfeld und eingeklappte Zusatzbereiche; Signatur-Version 3 und Lademittel-Version 5 weiterhin aktiv. Keine produktiven Anweisungen gespeichert oder aktiviert.

## 29.09.2026 – KI-Einstellungen: TEXT-Grenze behoben und Live-Daten wiederhergestellt

Produktiv war `contact_signature_ai_secret_config` auf exakt 65.535 Byte abgeschnitten (`JSON_VALID=0`). `offer_settings.setting_value` wurde über den vom Nutzer bereitgestellten phpMyAdmin-Zugang auf `LONGTEXT` erweitert. Migration **358** hält dieselbe wiederholbare Schemaänderung für weitere Installationen fest. Sie verändert keine gespeicherten Inhalte und kann bereits fehlende Bytes allein nicht wiederherstellen.

Vor der Reparatur wurde der beschädigte Wert unverändert als inaktiver Eintrag `contact_signature_ai_secret_config_recovery_20260929` in derselben geschützten Einstellungstabelle gesichert. Aktive Profile und vier Lademittel-Regelfassungen waren vollständig vorhanden; von Version 4 war nur die abgeleitete Volltextvorschau unvollständig. Diese wurde aus ihren vollständigen Regeln und dem belegten technischen Zusatz von Version 3 rekonstruiert; der vorhandene Vorschauanfang stimmte damit überein. Die bearbeitbare Vorschau stammt unverändert aus den Regeln. Aktive Version 4 anhand der identischen aktiven Regeln wieder zugeordnet. API-Schlüsselwert bytegenau und aktive Profile auf Gleichheit geprüft. Übernahme nur bei unverändertem Ausgangswert. Der reparierte Datensatz hatte 78.481 Byte und gültiges JSON. Anschließend die echte KI-Einstellungsseite geöffnet und unverändert gespeichert: Erfolgsmeldung, vorhandener API-Zugang und aktive Version 4 bestätigt.

Zusätzlich lokal abgesichert: `AiSettingsService` prüft vor jedem MySQL-Schreibvorgang die tatsächliche Spaltenkapazität in Byte und lehnt zu große Werte ohne Änderung ab. `AiSettingsDataException` ermöglicht konkrete geheimnisfreie Meldungen für beschädigtes JSON, falsche Formatversion und unzulässige Profilstruktur. Keine automatische Rücksetzung beschädigter Daten. PHP-Regressionssuite und isolierter MariaDB-Test bestanden; letzterer reproduziert das frühere stille Abschneiden im nicht-strikten Modus und prüft Schutz vor der Migration, Wiederholbarkeit, große Unicode-Fassungen und Aktivierung. Diese zusätzliche PHP-Absicherung ist lokal vorbereitet; in diesem Arbeitsschritt wurden produktiv nur Schema und der gesicherte KI-Datensatz geändert.

## 29.09.2026 – Angebot 166: bereitgestelltes Versandoriginal bestätigt historische Lücke

Das vom Nutzer bereitgestellte PDF `AN26-00165_sent_2026-07-22_15-12-13_c1fa3a247472_11ad97.pdf` wurde textlich und im gerenderten Frachtabschnitt geprüft. Es gehört zu AN26-00165 / Druckhaus Thalerhof, umfasst zehn Seiten und 568.268 Bytes. Berechnete SHA-256: `c1fa3a24747297ca712a333193cf3c9dbcd5c95142ae1409d588d209ff2b973e`. Nummer, Versandzeit, Dateiname und Größe entsprechen dem zuvor gelisteten Archivdokument 266; der Hash-Präfix entspricht der Archivanzeige.

Auf Seite 2 steht unter „1.2 Frachtkosten“ bereits „Keine Frachtkosten-Matrix vorhanden.“ Damit ist die fehlende Frachtmatrix auch im Versandoriginal vom 22.07.2026 belegt und nicht erst im aktuell erzeugten PDF sichtbar. Die weiteren Tabellen betreffen Zusatzleistungen und Zuschläge; daraus dürfen keine fehlenden Grundfrachtpreise abgeleitet werden. Dieses Original ist keine Quelle für eine automatische Preisrekonstruktion. Über Zeitpunkt oder Ursache eines möglichen früheren Datenverlusts sagt der Befund nichts aus.

Der fehlende Matrixstand bleibt als offener fachlicher Befund bestehen. Für eine Wiederherstellung ist eine andere belegte historische Preisquelle erforderlich; andernfalls bedarf es einer fachlichen Entscheidung über eine neue Kalkulation oder den vorgesehenen Bausteinumfang. Keine Angebots-, Preis- oder Archivdaten verändert. Das zuvor gelieferte AN26-00166 gehört zu einem anderen Angebot und wurde ausdrücklich nicht als Preisquelle verwendet.

## 29.09.2026 – Archiv-Download für Angebot 166: Codeprüfung

Den Downloadpfad über `TenantOfferArchiveController`, den im Legacy-Modus verwendeten `OfferController::pdfArchiveDownload()`, `OfferPdfArchiveService::download()` und `PdfResponse::stream()` geprüft. Kein belegter Anwendungsfehler als Ursache für die beobachtete Chrome-Meldung `ERR_BLOCKED_BY_CLIENT` gefunden; daraus folgt keine Aussage über die Erreichbarkeit oder den Inhalt des produktiven Originals. Die vorhandenen Tests `offer_pdf_archive_service_test.php` und `tenant_offer_archive_view_test.php` bestehen, einschließlich unveränderter Binärdaten, Prüfsummenabweichungen, beschädigter/fehlender Dateien, Angebotszuordnung und Mandantenschutz. Keine Runtime-Änderung oder weitere Bereitstellung vorgenommen. Der Inhalt der produktiven Versandarchive 264–266 bleibt bis zum regulären Zugriff beziehungsweise zur Bereitstellung eines Originals ungeprüft. Die zuvor wegen des Nutzungslimits der automatischen Freigabeprüfung ausgebliebene Deployment-Prüfsummenprüfung bleibt offen.

## 29.09.2026 – KI-Anweisungen direkt bearbeiten

Die vollständige fachliche KI-Anweisung ist jetzt je Erkennungsfunktion direkt bearbeitbar. Änderungen lassen sich als inaktive neue Version anlegen oder beim normalen Speichern aktivieren. Historische Fassungen bleiben unverändert und können mit „Als Vorlage bearbeiten“ in das Eingabefeld geladen werden. Anweisungstext, Zusatzregeln und Signaturoptionen werden gemeinsam versioniert; API-Zugang, Modell und Kundenkontext bleiben separat. Ein leeres Anweisungsfeld stellt den automatischen Standard wieder her.

Service-Tests bestätigen den tatsächlich verwendeten Anbieter-Payload, Standardrückfall, Wiederaktivierung und Validierung; Desktop-/Mobilbrowserprüfungen bestätigen Bearbeitbarkeit, Vorlagenübernahme und Formularübermittlung. Technische Schemas, Kontextgrenzen und serverseitige Prüfungen bleiben wirksam. Dokumentation aktualisiert, Frontend-Assetversion erhöht. Lokal umgesetzt; kein Produktivdeployment.

## 29.09.2026 – Fehlende Frachtmatrixstände: Diagnose und korrekte Warnanzeige

Die produktiven Angebote 166 (AN26-00165), 209 (AN26-00208), 210 (AN26-00209) und 430 (WEL26-00424) wurden anhand ihrer gespeicherten Bausteine, Positionen, Matrixköpfe, Dokumenteinträge, Versionsbezüge und aktuellen PDFs geprüft. Alle vier enthalten keine Fracht-Tarifpositionen und keine Matrixköpfe. Die fünf betroffenen aktiven `freight.table`-Bausteine sind 2352, 2969/2978, 2986 und 5084. Die aktuellen PDFs zeigen jeweils „Keine Frachtkosten-Matrix vorhanden“. Das ist bei diesen Bausteinen keine Verwechslung mit manuellen LTL/FTL-Preisen. Es wurde keine Datenreparatur ausgeführt und kein leerer Baustein deaktiviert.

209, 210 und 430 sind Entwürfe ohne gespeicherte Dokumente und ohne weitere Versionen derselben Angebotsfamilie. Bei 166 (Status heruntergeladen) ist noch die Basisbezeichnung „EUP * Österreich“ gespeichert; außerdem bestehen drei unveränderliche Versand-PDFs vom 22.07.2026 (Dokumente 264–266). Deren Inhalt ist noch nicht verifiziert: Chrome blockiert den regulären Download des Dokuments 266 mit `ERR_BLOCKED_BY_CLIENT`. Keine Sperre umgangen. Vor einer Rekonstruktion von 166 muss ein historisches Original auf tatsächlich enthaltene Preiswerte geprüft werden. Für die drei Entwürfe ist fachlich zu entscheiden, ob die leeren Matrixbausteine ausgefüllt oder regulär deaktiviert werden sollen; der Entwurfsstatus allein beweist nicht, dass sie unnötig sind.

Die Sysadmin-Prüfseite zeigte bei reinen Objektbefunden trotz fehlender Matrixstände fälschlich „Prüfung ohne offenen Befund abgeschlossen“, weil sie nur den Positionszähler auswertete. Die Zusammenfassung berücksichtigt jetzt alle Befunde und zeigt Objektbefunde zusätzlich als Warnung an. Einzelne Positionsbefunde, gemischte Befunde, exakt reparierbare Fälle und wirklich leere Berichte sind durch Render-Regressionen abgesichert. PHP-Syntax und Seitentest bestanden. Nur die View `app/Views/system/offer-freight-snapshot-recovery.php` wurde gesichert produktiv ausgetauscht; Angebot 166 zeigt dort nun nachweislich „Prüfbedarf gefunden“ und einen Objektbefund. Die bestehenden Befundzahlen bleiben unverändert: sechs Angebote, 110 Positionsbefunde und fünf Objektbefunde.

## 29.09.2026 – Benannte Versionen für KI-Anweisungen

Signatur- und Lademittelerkennung können eigene benannte Anweisungsversionen anlegen, ohne sie sofort zu aktivieren. Der bisherige Stand wird automatisch gesichert; Versionsliste und vollständige schreibgeschützte Vorschau zeigen die gespeicherten Fassungen. Aktivieren einer früheren Fassung erhält die Historie. Normale Änderungen aktiver Regeln erzeugen ebenfalls eine neue aktive Version. Modell, API-Zugang, Aktivierung und Kundenadressfreigabe bleiben außerhalb der Anweisungsversionen.

Speicherung in der bestehenden geschützten Version-2-Konfiguration; keine zusätzliche Datenbankmigration. CSRF, Superadmin-Zugriff und Formularrevision gelten auch für Versionsaktionen. Feste aktuelle Grundregeln und Validierungen bleiben wirksam. Service-Regressionen und Desktop-/Mobilbrowserprüfungen für Anlegen, Vorschau, Aktivierung/Rückkehr, Funktionstrennung und ungültige/veraltete Anforderungen bestanden. Betriebsdokumentation ergänzt. Lokal umgesetzt, noch nicht produktiv bereitgestellt.

## 29.09.2026 – Eigenes Protokoll für alle KI-Anfragen

Neues ausschließlich für Superadmins sichtbares **KI-Protokoll** unter **Einstellungen → Protokollierung** (`/system/settings/ai-request-log`). Die vier vorhandenen Anbieterpfade – Kontaktsignaturen, Lademittelimporte, Dashboard-Sprüche und OpenAI-Kosten – schreiben über einen gemeinsamen Service in `ai_request_logs`. Erfasst werden UTC-Zeitpunkt, Benutzer-/Arbeitsmandanten-ID, Funktion, Modell, Dauer, Ergebnis, tatsächlicher HTTP-Status, numerischer Fehlercode und verfügbare Tokenzahlen. Fehler einschließlich ungültiger Antworten werden erfasst, Kostenpagination pro Seite; Cachetreffer und lokale Ablehnungen lösen keinen Anfrageeintrag aus. Keine Speicherung von Eingabetexten, Prompts, Antworten, Schlüsseln oder freien Fehlermeldungen.

Neue idempotente Migration **357**. Filter und ID-basierte Seitennavigation mit 50 Einträgen, gemeinsamer Navigationseintrag für Übersicht/Desktop/Mobil, deklarative Superadminroute sowie benannter Controller, Service und View. Bei nicht verfügbarer DB oder aktiver Fachtransaktion werden sichere Metadaten in geschützten UTC-Tagesdateien unter `storage/logs/ai/` erhalten; Protokollausfälle verändern den KI-Ablauf nicht. Betrieb, Ausfallprüfung, Sicherung und Aufbewahrung in den Kapiteln 05/06 dokumentiert.

Verifiziert: alle vier Produktions-Transportzweige mit simulierten Anbieterantworten, Erfolg/HTTP-Fehler/Timeout/Ablehnung/ungültige Ausgabe, Tokenmetadaten, Kostenpagination/Cache, Geheimnisfreiheit und Speicherausfälle; isolierte MariaDB für Migration, Speicherung, Filter, Pagination, HTML-Escaping und Transaktionsfallback; Rollen-/Routentests und gemeinsame Desktop-/Mobilnavigation. Playwright prüft die echte View bei 1440/390 px, Filter und Seitennavigation; Darstellung visuell geprüft. Bestehende Signatur-, Lademittel-, Kosten-, KI-Einstellungs- und Loggingregressionen sowie Importprüfung bestanden. Keine echten KI-Aufrufe, kein Produktivdeployment; Migration 357 muss beim Deployment ausgeführt werden.

## 29.09.2026 – Getrennte KI-Fachregeln und Lademeter-Zuordnung

KI-Einstellungen besitzen eigene Bereiche für Signatur- und Lademittelerkennung: unabhängige Aktivierung, Modell und Zusatzregeln, separate Anweisungsvorschau; Kundenadresskontext für Lademittel abschaltbar. Gemeinsamer API-Key, Abrechnung, Hauptfreigabe und Berechtigungen bleiben erhalten. Bestehende Version-1-Konfiguration und `.env` werden übernommen; alte Zusatzregeln bleiben nur bei der Signatur. Version 2 wird erst beim Speichern geschrieben. Der Funktionskatalog ermöglicht weitere klar abgegrenzte Erkennungen.

Zusätzlich korrigiert eine feste quellenbasierte Regel leere oder falsche KI-Lademittelcodes bei ausdrücklich genannten Lademetern. `7 ldm // 4 to` wird dem passenden Lademeter-Katalogeintrag zugeordnet; Menge, Positionsgewicht und Durchgehend-Hinweis bleiben erhalten. Migration 356 ergänzt einen bislang fehlenden Standard ohne Abmessungen, ohne eigene Codes oder bewusst deaktivierte Einträge umzuschreiben. Fehlende oder mehrdeutige aktive Einträge erzeugen eine konkrete Meldung.

Regressionen für Bestandsübernahme, getrennte API-Payloads, Kontextabschaltung, Aktivierungen, Validierung, falsche KI-Codes, gemischte Quellen und Katalogmigration bestanden. Einstellungs- und Importbrowserprüfungen bei Desktop/Mobil bestanden. Betriebs-/Bedienungs-/Deploymentdokumentation ergänzt. Kein produktives Deployment und kein Live-KI-Qualitätstest.

## 29.09.2026 – Angebot 16: historische Matrixzeilen wiederhergestellt

Neuer reiner Planer `OfferFreightLegacyRowRecovery` und gezielter Wiederherstellungsweg im `OfferFreightSnapshotRecoveryService`: Vollständig belegte historische Raster können ihre fehlenden Angebotsmatrixzeilen aus gespeicherten Zell- und Positionstexten zurückerhalten. Der Plan prüft das gesamte Raster vor der ersten Änderung. Preise, Währungen, Zonen, Positionen und historische Quellzeilen-IDs werden nicht erfunden oder überschrieben. WP und Palettenzeilen bleiben getrennt; die nachfolgende Prüfung erkennt den wiederhergestellten Stand ohne erneute Änderung.

MariaDB-Regressionen einschließlich widersprüchlicher Altstände, unveränderter Preise, fehlender Quellzeilen und wiederholter Schreib-/Prüfläufe bestanden. PHP-Syntax, Sysadmin-Prüfseite und Anzeige-Regressionen bestanden. Nach erneuter Anmeldung wurden die beiden Service-Dateien gesichert ausgeliefert und per SHA-256 rückgeprüft. Der neue Einzellauf belegte genau 55 reparierbare Positionen; nach geschützter Sicherung wurde ausschließlich Angebot 16 repariert. Details und aktueller Status in [`angebot-fracht-einzelpruefung-3-6-16.md`](../_docs/angebot-fracht-einzelpruefung-3-6-16.md).

## 29.09.2026 – KI-Lademittelimport im SPOT-Baustein

Der vorhandene Lademittelimport der Bausteinbearbeitung erhält **Mit KI erkennen** für freie Mailtexte. Eine editierbare Vorschau übernimmt Anzahl, bestehende Lademittelart, Abmessungen, Höhe, Positionsgewicht und Beschreibung in die normale Positionstabelle. Erkennungsregeln umfassen wechselnde Mengenschreibweisen, mm/cm/m, kg/t/to, Stück-/Gesamtgewicht, Folgezeilen, Lademeter, Bund, EWP, Stellplätze sowie Hinweise wie „durchgehend“ oder „ca.“. Keine automatische Speicherung; vorhandene Positionen und der lokale Import bleiben erhalten.

Zusätzliche Absender-/Empfängervorschläge verwenden ausschließlich die serverseitig ermittelten Adressen des Angebotskunden. Eindeutige Ortszuordnung kann den Kunden als Absender ergänzen. Vorhandene Adressen verlangen explizites Ersetzen im Dialog, weitere Stopps bleiben erhalten. Unvollständige Antworten, ungültige Zahlen, unbekannte Katalogcodes, mehrdeutige Kundenzuordnungen und zwischenzeitliche Formulareingaben werden abgefangen. Neuer Controller/Services und deklarative POST-Route mit `offers.edit`, CSRF, Sitzungslimit und unveränderter Mandantenfreigabegrenze; keine Erweiterung des Frontcontrollers oder Übergangs-Handlers.

Gemeinsame KI-Konfiguration wird wiederverwendet. Betriebs-, Bedienungs- und externe Quellen-Dokumentation ergänzt; keine Migration. Service-/Kontext-/Controller-/Routentests sowie Desktop-/Mobilbrowserprüfungen mit allen sieben gelieferten Beispielen und bestehende lokale Importregressionen bestanden. Browserprüfungen umfassen die echte View und den bestehenden Speicherparser. Anbieterantworten sind simuliert; kein Live-KI-Qualitätstest und kein Produktivdeployment in diesem Arbeitspaket.

Angebot 16 (AN26-00015) produktiv abgeschlossen: Elf fehlende Matrixzeilen angelegt, 55 vorhandene historische Zellen zugeordnet, keine neuen Preiszellen erzeugt. Der unmittelbare Sicherungsvergleich bestätigt unveränderte Angebots-, Baustein-, Positions- und Matrixkopfdaten sowie unveränderte Preise, Währungen, Zonen und Positionsbezüge aller 55 Zellen. Die unabhängige Nachprüfung meldet 55 vollständige Positionen und 0 offene oder reparierbare Befunde. Das neu erzeugte achtseitige PDF zeigt auf Seite 2 wieder alle elf Preiszeilen einschließlich WP mit fünf Zonen. Der bereits zuvor vorhandene rohe JSON-Text oberhalb der Matrix ist ein separater Darstellungsbefund und wurde durch diese Datenreparatur nicht verändert.

Der anschließende produktive Nur-Lese-Gesamtlauf umfasst 591 Angebote, 35 aktive Matrixbausteine und 3.767 Positionen: 1.735 vollständig, 1.922 inaktiv-historisch, 110 manuell zu prüfen, 0 exakt reparierbar und 0 fehlende Matrix-Mandantenzuordnungen. Sechs Angebote bleiben offen: 3 und 6 mit jeweils 55 Positionsbefunden sowie 166/209/210/430 mit zusammen fünf objektbezogenen fehlenden Matrixständen. Für 3 und 6 stehen die fachlichen Entscheidungen weiterhin aus. Kein globaler Schreiblauf.

## 29.09.2026 – Einzelprüfung der verbleibenden Frachtfälle 3, 6 und 16

Produktive Daten lesend geprüft und aktuelle PDFs visuell abgeglichen: Bei Angeboten 3 und 16 fehlen im Frachtabschnitt die Preiszeilen tatsächlich. Beide haben je 55 gespeicherte Positionen und leere aktuelle Matrixstände. Bei 3 liegen die 55 verwaisten Zellpreise jeweils 3,00 EUR über den Positionspreisen; der fachlich gültige Preisstand ist offen. Bei 16 stimmen alle Preise überein, aber die ursprünglichen Quellzeilen fehlen und die allgemeine Positionsbeschreibung unterscheidet die Palettenzeilen nicht. Eine sichere Rekonstruktion benötigt zusätzliche, getestete Zeilenzuordnung. Angebot 6 zeigt 20 Preise für 1/2/3 Paletten und WP; 55 zusätzliche Positionen eines anderen Tarifstands bleiben fachlich zuzuordnen. Keine automatische Reparatur, Preisänderung oder Ausbuchung historischer Positionen durchgeführt. Befundzahlen unverändert.

Befunde, Angebotslinks, technische Ursachen und Abnahmekriterien: [`angebot-fracht-einzelpruefung-3-6-16.md`](../_docs/angebot-fracht-einzelpruefung-3-6-16.md). Dies ist eine Diagnose und Dokumentationsfortschreibung, keine abgeschlossene Reparatur. Keine Runtime-Datei geändert oder ausgeliefert.

## 29.09.2026 – Frachtprüfung: historische Zelltexte und gültiger aktueller Stand

Die Frachtprüfung unterscheidet jetzt zeilenbezogene historische Zonentexte von echten Zonenwidersprüchen. Beschriftungen der Form `Zone N · …` dürfen sich nur dann unterscheiden, wenn Zonennummer und Währung einheitlich sind und genau eine aktuelle Zelle derselben Quellzone mit exakt dem gespeicherten Positionstext verknüpft ist. Preis-, Zeilen-, Tarif- und Duplikatprüfungen bleiben wirksam; für fehlende Verknüpfungen wird keine Beschriftung abgeleitet. Bereits im ausgewählten Matrixstand verknüpfte Positionen werden gegen diese aktuelle Zelle geprüft. Verwaiste ältere Kopien liefern in diesem Fall keine Ersatzwerte und blockieren die gültige aktuelle Verknüpfung nicht mehr. Historische Zellen bleiben unverändert erhalten.

Produktiv ausschließlich lesend bestätigt: 373 weitere Positionen sind vollständig, ohne Datenreparatur. Alle 346 bisherigen `ambiguous_saved_zone`-Meldungen entfallen; außerdem 27 durch verwaiste Altzellen verursachte Meldungen bei den Angeboten 53 und 125. Der Gesamtlauf umfasst weiterhin 589 Angebote, 35 aktive Matrixbausteine und 3.767 Positionen: 1.680 vollständig, 1.922 inaktiv-historisch, 165 zur Einzelprüfung, 0 exakt reparierbar und 0 fehlende Matrix-Mandantenzuordnungen. Sieben Angebote bleiben offen: 3 und 16 mit je 55 `conflicting_orphan_line_link`, 6 mit 55 `tariff_snapshot_mismatch`, sowie 166/209/210/430 mit zusammen fünf objektbezogenen `missing_matrix_snapshot`. Die 165 Positionsbefunde und fünf Objektbefunde sind getrennt zu zählen.

Regressionen auf isolierter MariaDB prüfen unveränderte Daten in Prüf- und Schreibmodus, mehrere obsolete Altzellen, echte Zonen-/Währungs-/Preisabweichungen, unbewiesene Beschriftungen, fehlende und doppelte aktuelle Verknüpfungen sowie die bisherigen Reparaturfälle. Service-Syntax, Prüfseiten- und Anzeige-Regressionen bestanden. Ausschließlich `app/Services/OfferFreightSnapshotRecoveryService.php` wurde mit vorheriger Dateisicherung produktiv ausgetauscht und per SHA-256 rückgeprüft. Keine Migration und kein produktiver Schreiblauf.

## 29.09.2026 – OpenAI-Kostenabfrage an erfolgreiche Vergleichsabfrage angeglichen

Die bereitgestellte API-Antwort weist 0.0006856 USD im Tages-Bucket 29.09.2026–30.09.2026 UTC aus. Der Beginn 01.09.2026 schließt diese Kosten ein; die lokale Wiedergabe der vollständigen Antwort bestätigt die korrekte Berechnung von 19.9993144 USD Restguthaben. Damit ist die frühere Vermutung eines zu späten Startdatums für diesen Fall widerlegt.

`OpenAiCreditService` lässt den optionalen, bisher auf die aktuelle Uhrzeit gesetzten `end_time` weg und gleicht die Zeitabgrenzung an die funktionierende Vergleichsabfrage an. Organisationsweite Summierung, vollständige Pagination, feste Startgrenze und Zehn-Minuten-Cache bleiben erhalten. Eine Abfrageversion im Cachefingerabdruck verwirft alte Einträge automatisch. Regressionen prüfen die anonymisierte Antwortform mit langem Dezimalwert, dem bis zum nächsten UTC-Tag reichenden aktuellen Bucket sowie die Ablösung eines alten Nullsaldos. Betriebshandbuch aktualisiert. Der tatsächliche Einfluss der Endgrenze auf die produktive Nullantwort ist ohne vergleichenden Live-Abruf noch nicht bewiesen; kein Serverzugriff oder Deployment im Rahmen dieser Korrektur.

## 29.09.2026 – Angebote 186 und 307: eindeutige Frachtzuordnungen abgeschlossen

Die beiden letzten eindeutig reparierbaren Angebote 186 (AN26-00185) und 307 (AN26-00038-V2) wurden nach jeweils eigener geschützter Sicherung einzeln korrigiert. Je Angebot wurden 25 technische Matrixzeilen ergänzt und 225 vorhandene historische Preiszellen dem richtigen Matrixstand zugeordnet, ohne neue Preiszellen anzulegen. Die unmittelbaren Datenvergleiche bestätigen unveränderte Angebots-, Baustein-, Tarifpositions- und Matrixkopfdaten sowie unveränderte Preise, Währungen, Zonen und Positionsbezüge. Beide unabhängigen Nur-Lese-Einzelprüfungen melden 225 vollständige Positionen und jeweils 0 offene Befunde oder Mandantenzuordnungen. Die PDFs wurden vor und nach der Korrektur kontrolliert: Angebot 186 umfasst sechs Seiten, Angebot 307 neun Seiten; beide zeigen die vollständige Matrix mit 25 Zeilen × 9 Zonen.

Abschluss dieser Einzelfallserie am 29.09.2026: Der produktive Nur-Lese-Gesamtlauf prüft 589 Angebote, 35 aktive Matrixbausteine und 3.767 Positionen. Davon sind 1.307 vollständig, 1.922 inaktiv-historisch und 538 manuell zu prüfen; es verbleiben 0 exakt reparierbare Positionen und 0 fehlende Matrix-Mandantenzuordnungen. Die manuellen Befunde bleiben unverändert: 346 `ambiguous_saved_zone`, 137 `conflicting_orphan_line_link`, 5 objektbezogene `missing_matrix_snapshot` und 55 `tariff_snapshot_mismatch`. Diese technischen Befunde sind einzeln mit dem gespeicherten Angebotsinhalt abzugleichen und bedeuten nicht pauschal fehlende PDF-Inhalte. Keine automatische Übernahme uneindeutiger Werte und kein globaler Schreiblauf.

## 29.09.2026 – KI-Assistent bei kundengebundener Ansprechpartner-Anlage

Die Formularseite `/system/customer-contact/edit?customer_id=…` bietet jetzt dieselbe lokale Signaturerkennung und Aktion „Mit OpenAI erkennen“ wie die direkte Neuanlage. Der Assistent steht auch beim Ergänzen bestehender Ansprechpartner zur Verfügung. Er verwendet die gemeinsamen KI-Bedienelemente, Einstellungen, den vorhandenen geschützten Endpunkt und das bestehende JavaScript. Die KI ergänzt nur leere Kontaktfelder; Unternehmens-/Kontakt-ID, Kontaktrollen und Notizen bleiben erhalten. Gespeichert wird weiterhin ausdrücklich über das bestehende Formular.

Validierung: Chrome-/Playwright-Regressionen für direkte Anlage, Angebotsanlage sowie kundengebundene neue und bestehende Kontakte bestanden (synthetische Antworten, kein OpenAI-Aufruf). Geprüft wurden Feldschutz, unveränderte Zuordnungen, manuelle Änderungen während der Anfrage, veraltete Antworten, Fehler und lokale Erkennung. Routen-/Berechtigungs-/CSRF-Prüfungen, bestehende Erfassungs-/Speicherregressionen, PHP-Syntax und Klassenimporte bestanden. Die Erweiterung liegt in `app/Views/customer-contacts/edit.php`; keine neue Route, Migration oder Konfiguration. Gemeinsame KI-Komponenten müssen bei der Bereitstellung vorhanden sein. Lokal umgesetzt; noch nicht produktiv bereitgestellt.

## 29.09.2026 – Rechnerisches OpenAI-API-Restguthaben

Der bisherige reine Abrechnungslink in den KI-Einstellungen wird um Restguthaben, verbrauchte Organisationskosten, Ausgangsguthaben und Aktualisierungszeit erweitert. `OpenAiCreditService` ruft die offizielle Costs API mit separatem serverseitigem Admin-Key ab und verarbeitet alle Tages-Buckets samt Pagination. Berechnung mit zwölf Dezimalstellen in Ganzzahlen, Anzeige normalerweise mit vier Stellen. Fehlende Konfiguration und API-/Cachefehler lassen die Einstellungsseite nutzbar; keine Teilbeträge oder veralteten Salden als aktuelle Guthaben. Schlüssel/Authorization und API-Antworttexte werden nicht protokolliert oder an den Browser übertragen.

Konfiguration über `App\Core\Env`: `OPENAI_ADMIN_API_KEY`, `OPENAI_PREPAID_INITIAL_CREDIT` (Standard 20.00) und verpflichtender tatsächlicher Kostenbeginn `OPENAI_CREDIT_START_DATE` (00:00 UTC). Geschützter Dateicache nach bestehendem Projektmuster mit zehn Minuten Laufzeit auch für Fehler, Sperre und atomarem Schreiben; Git-Ausnahme für Laufzeitdateien. Kein Frontcontroller-Ausbau, keine neue Route, Menüänderung, Migration oder zusätzliche Abhängigkeit. Die vorhandenen Projekt-Keys und die Kontakterkennung bleiben erhalten. Dokumentation erläutert Aufladungen, Cachebetrieb und die Abweichungsmöglichkeiten zum tatsächlichen OpenAI-Kontostand.

Regressionen decken den Beispielverbrauch 0.0006856 USD, vollständige Pagination, leere/mehrere Buckets, Dezimal- und Exponentialzahlen, negative Salden, Cacheablauf, Konfigurationswechsel, Fehler/Schlüsselredaktion, Berechtigungen sowie Desktop-/Mobilansicht ab. Keine Live-Abfrage mit einem echten Admin-Key durchgeführt; die produktive Aktivierung erfordert die serverseitige Konfiguration.

## 29.09.2026 – Angebot 394: technische Zuordnung abgeschlossen

Angebot 394 (WEL26-00388) ist fachlich vollständig und jetzt auch technisch vollständig zugeordnet. Nach geschützter Einzelfallsicherung wurden fünf fehlende Matrixzeilen ergänzt und die fünf vorhandenen historischen Preiszellen übernommen; keine neue Preiszelle wurde erzeugt. Der direkte Vergleich mit der Sicherung bestätigt unveränderte Angebots-, Baustein-, Tarifpositions- und Matrixkopfdaten sowie unveränderte Preise, Währungen, Zonen und Positionsbezüge. Die unabhängige Nur-Lese-Nachprüfung liefert fünf vollständige Positionen, 0 reparierbare Positionen, 0 manuelle Befunde und 0 fehlende Matrix-Mandantenzuordnungen. Das anschließend neu erzeugte vierseitige PDF zeigt weiterhin alle fünf Frachtpreise.

Der anschließende produktive Gesamtlauf blieb lesend: 589 Angebote, 35 aktive Matrixbausteine, 3.767 Positionen; davon 857 vollständig, 450 exakt reparierbar in den unveränderten Angeboten 186 und 307 (je 225), 1.922 inaktiv-historisch und 538 manuell zu prüfen. Keine fehlenden Matrix-Mandantenzuordnungen und kein globaler Schreiblauf.

## 29.09.2026 – Eigene KI-Einstellungen mit Abrechnungslink

Neue installationsweite Seite `/system/settings/ai` für Superadmins/Sysadmins: Aktivierung, Modell, verdeckte API-Schlüsselverwaltung, automatische Anrede, Telefon-/Mobilformatierung, zusätzliche Erkennungsregeln und vollständige Anweisungsvorschau. Die bisherige `.env` bleibt bis zum ersten Speichern die Vorgabe; vorhandene Schlüssel werden weder ausgelesen noch automatisch kopiert. Neu eingegebene Schlüssel werden mit AES-256-GCM geschützt über `APP_KEY` gespeichert. Explizite Quellenwahl, Deaktivierung ohne ungewollten `.env`-Rückfall, Formularrevision, CSRF und geschütztes Audit sind umgesetzt. Die Startseiten-KI bleibt unverändert.

Der gemeinsame `SettingsNavigationCatalog` versorgt Übersicht sowie Desktop- und Mobilmenü mit identischem Eintrag. Neue GET-/POST-Routen sind deklarativ mit Superadmin-Zugriff registriert. Controller, Service, Verschlüsselung und View liegen unter `app/`; kein Frontcontroller-Ausbau, keine Migration. Wie vom Nutzer gewünscht wird für das verfügbare Guthaben ausschließlich direkt zur OpenAI-Abrechnung verlinkt; kein manueller oder geschätzter Saldo und kein weiterer Admin-Key.

Validierung: Speicherung auf isolierter SQLite-Datenbank, verschlüsselte Schlüsselrotation, leere/ungültige Eingaben, konkurrierende Formularstände, Priorität gespeicherter Einstellungen, tatsächliche Wirkung beider Erkennungsschalter, Login-/Rollen-/CSRF-Schutz, Ausgabemaskierung, geschütztes SQL-Audit, einheitliche Navigation einschließlich Mandantenaufbereitung sowie Desktop-/Mobilansicht im isolierten Chrome-Browser bestanden. Die produktive Bereitstellung dieser neuen Einstellungsseite steht noch aus. Gemeinsam ausliefern: `AiSettingsController`, `AiSettingsService`, `AiSettingsSecret`, `ContactSignatureAiService`, View `settings/ai.php`, `customer-contacts/signature-ai-controls.php`, `app/Http/routes.php` und `SettingsNavigationCatalog`.

## 29.09.2026 – Angebot 378: gespeicherte Frachtmatrix zugeordnet

Angebot 378 (AN26-00038-V3) ist fachlich vollständig: Das produktive PDF enthält sieben Seiten und eine Frachtmatrix mit 13 Zeilen × 9 Zonen. Nach geschützter Einzelfallsicherung wurden 13 technische Matrixzeilen angelegt und 117 vorhandene historische Zellen eindeutig zugeordnet; keine neue Preiszelle wurde erzeugt. Der Vergleich mit der Sicherung bestätigt unveränderte Preise, Währungen, Zonen und Positionsbezüge sowie unveränderte Angebots-, Tarifpositions- und Matrixkopfdaten. Bei den Bausteindaten unterschied sich nach der PDF-Kontrolle ausschließlich `updated_at` von Baustein 4591. Die unabhängige Nur-Lese-Prüfung bestätigt 117 vollständige Positionen und jeweils 0 reparierbare, manuell zu prüfende oder mandantenseitig offene Positionen. Das neu erzeugte PDF zeigt weiterhin alle 117 Preise.

Der anschließende lesende Gesamtlauf umfasst 589 Angebote, 35 aktive Matrixbausteine und 3.767 Positionen: 852 vollständig, 455 exakt reparierbar in den drei unveränderten Angeboten 186 (225), 307 (225) und 394 (5), 1.922 inaktiv-historisch und 538 manuell zu prüfen. Fehlende Matrix-Mandantenzuordnungen: 0. Kein globaler Schreiblauf.

## 29.09.2026 – Telefonnummern und automatische Anrede bei OpenAI-Erkennung

Die OpenAI-Erkennung schlägt bei eindeutig zuordenbaren ausgeschriebenen Vornamen nun Frau oder Herr vor. Eine ausdrücklich vorhandene Anrede hat Vorrang; uneindeutige/unbekannte Namen und Initialen bleiben leer. Divers wird nur bei ausdrücklicher Angabe übernommen. Bereits im Formular gewählte Anreden bleiben erhalten. Die Extraktionsanweisung enthält Beispiele und die Abgrenzung zur unveränderten Erkennung der übrigen Kontaktangaben.

Telefon- und Mobilnummern werden nach der Extraktion zusätzlich serverseitig normalisiert: `+43(0)3882-2552-0` wird `+43 3882 2552-0`. Optionale internationale `(0)`, `00`-Präfix, Klammern und Trennzeichen werden bereinigt; Durchwahl sowie nationale/verpflichtende führende Nullen bleiben erhalten. Unbekannte Gruppierungen werden nicht ergänzt. Service-Regressionen prüfen das konkrete Beispiel, Mobilnummern, internationale/nationale Varianten und wiederholte Formatierung. Keine Migration oder neue API-Einstellung erforderlich; die lokale Erkennung ohne OpenAI bleibt unverändert.

Die Service-, Controller-, Routen- und Formularregressionen sowie der Chrome-/Playwright-Lauf für beide Erfassungsformulare bestanden. Der Browserlauf bestätigt insbesondere die Übernahme einer erkannten Anrede und den Erhalt einer manuell ausgewählten Anrede. Ein produktiver Vergleichsaufruf mit „Anna Muster“ ohne ausdrückliche Anrede ließ die Anrede noch leer; die produktive Bereitstellung des geänderten `app/Services/ContactSignatureAiService.php` und die anschließende Live-Abnahme stehen für diese Verbesserung noch aus. Kein Testkontakt gespeichert.

## 29.09.2026 – OpenAI-Kontakterkennung produktiv erfolgreich geprüft

Nach Aktivierung des API-Guthabens wurde die produktive Ansprechpartner-Anlage erneut mit derselben synthetischen Signatur geprüft. Der Live-Aufruf war erfolgreich: Die Oberfläche bestätigt neun ergänzte Kontaktfelder; Anrede, Titel, Vorname, Nachname, Position und Abteilung sind im Formular sichtbar. Die vorherige Kontingentmeldung trat nicht mehr auf. Kein Ansprechpartner wurde gespeichert und keine echten Kontaktdaten wurden für den Test übertragen. Damit ist der zuvor ausstehende Live-Extraktionstest abgeschlossen.

## 29.09.2026 – Produktiver Ersttest der OpenAI-Kontakterkennung

Nach Einrichtung des OpenAI-Projekts und der serverseitigen `.env` wurde die produktive Ansprechpartner-Anlage im Browser geprüft: Die neue Aktion ist sichtbar und aktiviert. Ein einzelner Live-Aufruf mit ausschließlich synthetischen Kontaktdaten erreicht die OpenAI-Integration, wird jedoch mit einer Kontingent-/Limitmeldung abgelehnt. Die Modellfreigabe für `gpt-4.1-mini` ist vorhanden; die API-Abrechnung muss vor einem erfolgreichen erneuten Funktionstest eingerichtet werden. Eingabetext und leere Kontaktfelder bleiben erhalten. Es wurde kein Ansprechpartner gespeichert, keine Abrechnung geändert und kein Schlüssel ausgelesen. Die erfolgreiche Live-Extraktion steht noch aus.

## 29.09.2026 – OpenAI-Erkennung für neue Kunden-Ansprechpartner

Die direkte Ansprechpartner-Anlage und die bestehende Anlage aus Angeboten besitzen zusätzlich zur lokalen Signaturerkennung die Aktion „Mit OpenAI erkennen“. Ein gemeinsames Frontend-Asset verarbeitet beide Einstiege. Der neue `ContactSignatureController` schützt zwei deklarative POST-Routen mit den bisherigen Bearbeitungsrechten und CSRF; die bestehenden Mandantenfreigaben bleiben erhalten. `ContactSignatureAiService` überträgt nur den eingefügten Text über die Responses API mit strengem Feldschema, `store: false`, Text-/Antwortgrenzen und festen Zeitlimits. Das Ergebnis ergänzt ausschließlich leere Felder; bestehende oder inzwischen manuell bearbeitete Werte werden erhalten. Die Firmenauswahl und das abschließende Speichern bleiben beim Benutzer.

Die Funktion ist standardmäßig deaktiviert. Die drei neuen `.env`-Schlüssel, Projekt-API-Key, Modellfreigabe, API-Abrechnung, Datenkontrollen, cURL-Voraussetzung und Störungsbehebung sind in `06-integrationen.md` und `env.example` dokumentiert; die neue Runtime-URL steht in `_docs/externe-quellen.md`. Kein Zugriff auf die Zugangsdaten der Startseiten-KI, keine Migration, kein produktives Deployment und kein kostenpflichtiger Live-API-Aufruf in diesem Arbeitspaket.

Validierung: Service- und Controller-Regressionen, POST-/Berechtigungs- und Mandantenmetadaten, die bestehenden Ansprechpartner-Erfassungsprüfungen, deklarative Routerprüfung, Monolith-Wachstumsschutz, PHP-/JavaScript-Syntax und Klassenimporte bestanden. Ein isolierter Chrome-/Playwright-Lauf prüfte beide tatsächlichen Formular-Views mit synthetischen API-Antworten einschließlich leerer Eingabe, Feldschutz, Quelltextänderung, Fehleranzeige und weiterhin nutzbarer lokaler Erkennung. Keine echten Kontaktdaten oder API-Schlüssel verwendet.

## 29.09.2026 – Produktive Angebotszuordnung ausgeführt

Die schreibgeschützte phpMyAdmin-Prüfung bestätigt 584 Angebote, 65 Frachtmatrizen zu 26 Angeboten, keine verwaiste Matrix, keine nichtpositive Matrix-/Angebots-ID und genau einen Wenzel-Mandanten mit ID 1. Ursache des abgebrochenen Frachtstand-CLI-Laufs ist die fehlende Spalte `offers.tenant_id`.

Migration `355_offer_tenant_ownership.sql` wurde am 29.09.2026 einzeln auf `wenzel_db` ausgeführt. Alle 584 Angebote und 65 Frachtmatrizen gehören jetzt Wenzel; Nullwerte und Mandantenabweichungen sind jeweils 0. Beide Eigentums-Fremdschlüssel sowie beide verpflichtenden unsigned-Spalten sind vorhanden. Kunden, Ansprechpartner, Adressen und Beziehungen blieben gemeinsam. Die Migration ist mit SHA-256 `494abfd3bd45e93fe81d24a797a89b75ae1c1ec2e20129df3b1146ed734a6cdb` als Batch 2 in `schema_migrations` protokolliert; andere historische Migrationen wurden weder ausgeführt noch baseline-gebucht.

`OfferTenantOwnershipService` hält neue Legacy-Angebote sowie Kopien/Versionen während der Übergangsphase zugeordnet. Der Recovery-Service erkennt ein fehlendes Schema vor Transaktionsbeginn und nennt die erforderliche Migration. MariaDB-Nachweise für Migration und Recovery sowie Erfassungs-/Kopierregressionen bestanden.

Der produktive Sysadmin-Gesamtlauf wurde anschließend ausschließlich lesend ausgeführt: 584 Angebote, 54 aktive Frachtblöcke und 3.767 Frachtpositionen wurden geprüft. 75 Positionen sind vollständig, 1.922 sind inaktive historische Positionen und 1.770 benötigen eine fachliche Prüfung. Es gibt 0 exakt reparierbare Positionen und 0 fehlende Matrix-Mandantenzuordnungen. Die 1.794 technischen Befunde verteilen sich auf `ambiguous_saved_zone` 346, `conflicting_line_link` 237, `missing_matrix_snapshot` 24, `missing_saved_zone` 1.132 und `tariff_snapshot_mismatch` 55. Deshalb wurde kein Schreib- oder Reparaturlauf gestartet.

Die Sysadmin-Prüfseite fasst den Arbeitsbestand nun zusätzlich nach Angebot und Befundart zusammen. Je Gruppe zeigt sie Befundanzahl, Anzahl unterschiedlicher Positionen und reine Objektbefunde. Betroffene Angebote öffnen sich direkt in der Angebotsansicht oder in einer ausschließlich lesenden Einzelprüfung; diese zeigt für das gewählte Angebot alle technischen Befunde ohne die 500er-Begrenzung der Gesamtansicht. Die Priorisierung erfolgt nach Befundanzahl. Der Recovery-Bericht stellt dieselbe Aggregation maschinenlesbar als `affected_offers` und `review_groups` bereit.

Die beiden geänderten Laufzeitdateien wurden anschließend produktiv bereitgestellt und nach dem Austausch per SHA-256 gegen den geprüften lokalen Stand verglichen. Die produktive Gesamtansicht weist 36 betroffene Angebote und 43 Angebots-/Befundgruppen aus. Ein produktiver Einzelaufruf zeigte alle 226 Befunde des gewählten Angebots ohne Kürzung. Die Aufrufe blieben lesend; weder Datenbankmigration noch Reparaturlauf waren erforderlich.

Jede Gruppe besitzt zusätzlich den Button „Angebot öffnen“. Er öffnet die zugehörige Angebotsansicht mit `target="_blank"` in einem neuen Fenster beziehungsweise Tab und trennt sie damit von der weiterhin im aktuellen Tab ausgeführten Einzelprüfung. `noopener noreferrer` verhindert einen Rückgriff des neuen Fensters auf die Prüfseite. Die View wurde produktiv bereitgestellt und per SHA-256 rückgeprüft; die Gesamtansicht zeigt den Button in allen 43 Angebots-/Befundgruppen.

`OfferFreightSnapshotReviewDisplayService` ergänzt die Sysadmin-Gruppen um Angebotsnummer, gemeinsames Unternehmen und Angebotstitel. Der Dienst übernimmt ausschließlich die im technischen Recovery-Bericht enthaltenen Angebots-IDs, dedupliziert sie und lädt keine weiteren Angebote. Der technische CLI-Bericht bleibt ohne Unternehmensdaten. Ausgabe und Links werden maskiert; fehlende Stammdaten besitzen einen neutralen Fallback. Service-, Controller-, View- und SQLite-Regressionen sichern Datenbegrenzung, Mehrfachgruppen, leere Berichte und Sonderzeichen ab. Service, Controller und View wurden gemeinsam produktiv bereitgestellt und per SHA-256 rückgeprüft; alle 43 Gruppen zeigen Angebotsnummer, Unternehmen, interne ID und den sicheren Angebotsbutton ohne Serverfehler.

Die Gruppenansicht nennt für jede technische Befundart einen konkreten fachlichen Prüfschritt. In der technischen Einzelzuordnung öffnet „Fracht prüfen“ den betroffenen Frachtblock anhand der bereits geprüften Angebots- und Block-ID in einem neuen Tab. Die Diagnose selbst bleibt ohne POST-, Übernahme- oder Reparaturaktion; bestehende Berechtigungen der Frachtseite bleiben maßgeblich. Die View wurde produktiv bereitgestellt und per SHA-256 rückgeprüft; Fachhinweise sowie sichere Frachtlinks sind im produktiven Gesamtbericht sichtbar.

Angebotsstatus und Angebotsdatum ergänzen die fachliche Zuordnung der Prüfgruppen. Der Status verwendet die bestehende gemeinsame Angebotsstatusdarstellung; das Datum wird strikt geprüft und deutsch formatiert. Dadurch lassen sich operative Entwürfe und laufende Angebote von abgeschlossenen oder historischen Beständen unterscheiden, ohne die technische Befundpriorisierung zu verändern. Service und View wurden produktiv bereitgestellt und per SHA-256 rückgeprüft; alle 43 Gruppen zeigen einen Status und ein formatiertes Angebotsdatum, ohne fehlende Unternehmenszuordnung oder Serverfehler.

Die schreibgeschützte **Angebots-Frachtprüfung** ist für Sysadmins im gemeinsamen Einstellungsbereich unter **System** verlinkt. Derselbe zentrale `SettingsNavigationCatalog` versorgt Einstellungsübersicht, Desktop-Menü und Mobilmenü; Benutzer ohne Sysadmin-Recht erhalten den Eintrag nicht. Die technische Route wird außerdem als Einstellungsdetail erkannt und bietet den einheitlichen Rückweg **Zurück zu den Einstellungen**. Route und bestehende Sysadmin-Prüfung der Zielseite bleiben unverändert. Katalog und Rücknavigation wurden produktiv bereitgestellt und per SHA-256 rückgeprüft; die produktive Sysadmin-Ansicht bestätigte den Eintrag in Übersicht, Desktop-Menü und Mobilmenü sowie den Rückweg auf der Prüfseite. Keine Migration oder Konfigurationsänderung.

Die Frachtstand-Prüfung berücksichtigt bei der Bausteinklassifizierung jetzt die gespeicherte Editor-Konfiguration des zugehörigen Bausteinkatalogs. Manuelle LTL/FTL-Bausteine wie `freight.tl` mit Editor `freight_spot` benötigen keine Tarif-/Zonenmatrix und werden deshalb nicht mehr als `missing_matrix_snapshot` gemeldet. Die operative Bausteinprüfung, Bearbeitung und PDF-Ausgabe bleiben unverändert. Ein MariaDB-Regressionsfall sichert den vollständigen manuellen LTL/FTL-Baustein ohne Matrix; die allgemeine Bausteinklassifikation prüft denselben Fall zusätzlich ohne Datenbank. Der Service wurde produktiv bereitgestellt und per SHA-256 rückgeprüft. Angebot 585 weist anschließend 0 aktive Matrixbausteine und 0 Befunde auf. Der erneute Gesamtlauf prüfte 588 Angebote und reduzierte den Bestand auf 24 betroffene Angebote in 25 Gruppen; `missing_matrix_snapshot` sank von 24 auf 5. Vier verbleibende Befunde sind in der Angebotsansicht tatsächliche, noch offene Frachtkosten-Tabellen; der fünfte gehört zu einem gesperrten historischen Angebot und bleibt bewusst zur Einzelprüfung stehen. Keine Datenänderung oder Migration.

Die Einzelprüfung für Angebot 567 trennt nun den sichtbaren, vollständig nutzbaren Angebotsinhalt von der internen Matrixkonsistenz. Alle 60 Frachtpositionen besitzen gespeicherte Zone und Preis sowie eine eindeutige Zellverknüpfung. Die Zellen verwiesen jedoch auf eine Zeilen-ID außerhalb ihres jeweiligen Matrixstands, während die richtige Zeile über den gespeicherten `source_price_row_id` eindeutig im selben Matrixstand vorhanden war. Der PDF-Bestandsweg konnte den Inhalt über die gespeicherten Angebotspositionen darstellen; ein eigenständig validierter Mandanten-PDF-Snapshot verlangt dagegen die lokale Zeilenbindung. Der bestätigungspflichtige CLI-Lauf setzt ausschließlich `offer_matrix_row_id` atomar auf die bereits vorhandene richtige Zeile um; Zone, Preis, Position, Matrix und Angebotsinhalt bleiben unverändert. Eine bereits belegte Zielkombination aus Matrixzeile und Zone verhindert die automatische Umsetzung. Der MariaDB-Test prüft Analyse, bedingtes Update, Kollisionsschutz, Zählwert und idempotenten Wiederholungslauf. Service, Browseransicht und CLI wurden produktiv bereitgestellt und per SHA-256 rückgeprüft. Der produktive Lauf für Angebot 567 wurde anschließend ausgeführt. Die unabhängige Nur-Lese-Prüfung bestätigt 60 vollständige, 0 reparierbare und 0 manuell zu prüfende Positionen sowie 0 fehlende Matrix-Mandantenzuordnungen.

Der Recovery-Bericht gruppiert exakt reparierbare Positionen jetzt zusätzlich nach Angebot und Reparaturart. Die Sysadmin-Seite zeigt Angebotsnummer, Unternehmen, Titel, Status, Datum, Änderungsumfang und die lesende Einzelprüfung; der technische JSON-Bericht liefert `repairable_offers`, `repair_candidates` und `repair_groups`. Inaktive Positionen werden ausdrücklich als historischer Bestand deaktivierter Bausteine erklärt: Sie erscheinen nicht im aktuellen PDF, bleiben aber für Nachvollziehbarkeit, Kopieren, Versionieren und eine mögliche Reaktivierung unverändert erhalten.

Der produktive Gesamtlauf identifizierte 402 ausschließlich als `relink_matrix_row` klassifizierte Positionen in drei Angeboten: Angebot 180 mit 225, Angebot 577 mit 117 und Angebot 535 mit 60 Positionen. Die drei bestätigungspflichtigen Läufe wurden einzeln ausgeführt; jeder änderte ausschließlich die Matrixzeilen-Verknüpfung. Die jeweiligen Nur-Lese-Nachprüfungen bestätigen 225/225, 117/117 und 60/60 vollständige Positionen ohne Reparatur- oder Prüfbedarf. Der abschließende Gesamtlauf prüfte 589 Angebote und 3.767 Frachtpositionen: 537 vollständig, 1.922 inaktiv-historisch, 1.308 manuell zu prüfen, 0 exakt reparierbar und 0 fehlende Mandantenzuordnungen. Die verbleibenden Befunde betreffen 20 Angebote und lauten `ambiguous_saved_zone` 346, `missing_matrix_snapshot` 5, `missing_saved_zone` 907 und `tariff_snapshot_mismatch` 55. Service, Anzeige und CLI wurden produktiv bereitgestellt und per SHA-256 rückgeprüft.

Angebot 227 ist im produktiven Sieben-Seiten-PDF fachlich vollständig. Seine 225 aktiven Positionen waren jeweils eindeutig mit einer gespeicherten Zelle aus einem nicht mehr vorhandenen älteren Matrixkopf verbunden; Zone, Zonennummer, Bezeichnung, Währung und Preis stimmten exakt mit der gespeicherten Angebotsposition überein. Der Recovery-Service erkennt solche verwaisten Zellen jetzt trotz fehlendem Elternkopf, verlangt genau eine Herkunftsmatrix je Baustein und übernimmt sie nur bei vollständiger Wertgleichheit. Widersprüche bleiben unter eigenen Prüfcodes manuell. Der bestätigte Einzellauf legte 25 fehlende Matrixzeilen an, übernahm die 225 vorhandenen Zellen ohne Zellneuanlage und korrigierte anschließend deren eindeutig bestimmbare Zeilenverweise. Die Nur-Lese-Nachprüfung bestätigt 225 vollständige aktive und 261 unveränderte inaktive historische Positionen, 0 reparierbare Positionen, 0 manuelle Befunde und 0 fehlende Mandantenzuordnungen.

Dabei wurde ein produktionsspezifischer Werkzeugfehler sichtbar: `AuditedPDO` schreibt nach einer Mutation den Auditbeleg und verändert dadurch den allgemeinen `lastInsertId()`-Wert. Neue Matrixzeilen wurden korrekt angelegt, ihre ID wurde im ersten Durchlauf aber nicht korrekt in die übernommenen Zellen geschrieben. Der Service verwendet für neue Matrixzeilen und -zellen nun das vorhandene `lastInsertIdForTable()` mit PDO-Fallback. Der MariaDB-Test simuliert absichtlich einen falschen allgemeinen Insertwert und prüft vollständige, idempotente Zeilen-/Zellzuordnung. Die korrigierten Laufzeitdateien wurden produktiv bereitgestellt und per SHA-256 verifiziert.

Der anschließende produktive Gesamtlauf blieb lesend: 589 Angebote, 35 aktive Frachtblöcke und 3.767 Positionen; 735 vollständig, 1.922 inaktiv-historisch, 572 exakt reparierbar in vier Angeboten und 538 manuell zu prüfen in 17 Angeboten. Die vier nicht ausgeführten Einzelfälle sind Angebot 186 mit 225, Angebot 307 mit 225, Angebot 378 mit 117 und Angebot 394 mit 5 Positionen. Die manuellen Befunde lauten `ambiguous_saved_zone` 346, `conflicting_orphan_line_link` 137, `missing_matrix_snapshot` 5 und `tariff_snapshot_mismatch` 55. Es bestehen weiterhin 0 fehlende Matrix-Mandantenzuordnungen; ein globaler Schreiblauf wurde nicht ausgeführt.

Der erste manuelle CLI-Aufruf verwendete `/usr/bin/php8.3` und wurde von Composers Plattformprüfung vor dem Anwendungs- und Datenbankstart abgebrochen, weil der installierte Abhängigkeitsstand PHP 8.5 verlangt. Für diesen Plesk-Host ist `/opt/plesk/php/8.5/bin/php` zu verwenden. Das Werkzeug prüft die Mindestversion nun selbst vor dem Bootstrap und gibt bei einer älteren CLI-Version eine kurze ausführbare Anweisung statt eines Composer-Stacktraces aus.

## 28.09.2026 – Produktivprüfung historischer Angebots-Frachtstände im Browser

Da auf dem Produktivhost kein PHP-CLI verfügbar ist, steht der bestehende schreibgeschützte Frachtstand-Prüflauf zusätzlich unter `/system/system/offer-freight-snapshot-check` bereit. Nur Sysadmins können die Seite öffnen. Der Lauf verwendet dieselbe Produktivverbindung wie die Anwendung, startet den Recovery-Service ausschließlich mit `apply=false` und zeigt nur Zählwerte, technische IDs und Befundcodes. Eine Angebots-ID kann den Lauf begrenzen; ohne ID wird der gesamte Angebotsbestand geprüft. Die Seite besitzt ausschließlich eine deklarative GET-Route und keine Reparatur-, POST- oder Schreibfunktion. Fehlerdetails werden serverseitig protokolliert und nicht im Browser ausgegeben; Antworten werden nicht zwischengespeichert.

Bereitstellen: `app/Http/Controller/OfferFreightSnapshotRecoveryController.php`, `app/Views/system/offer-freight-snapshot-recovery.php`, `app/Http/routes.php` und `app/Services/OfferFreightSnapshotRecoveryService.php`. Keine Migration oder Konfigurationsänderung. `tests/offer_freight_snapshot_recovery_page_test.php` prüft Route, Sysadmin-Schranke, ausschließlich lesenden Serviceaufruf, fehlende Schreibaktion und sichere Ausgabe. Der bestehende MariaDB-Test bleibt für die fachliche Recovery-Logik maßgeblich. Die Produktivprüfung wurde am 29.09.2026 durchgeführt; ihr Ergebnis ist oben protokolliert.

## 28.09.2026 – Randabstand der externen Auftragsnummern

Die Karte „Auftragsabwicklung / Externe Auftragsnummern“ in der Angebotsdetailansicht übernimmt den gemeinsamen Innenabstand der benachbarten Kontaktkarten. Die lokale Überschreibung mit 14 Pixeln entfällt; die CSS-Assetversion wurde erhöht. Browserregression prüft gleiche Innenabstände und Beschriftungspositionen, befüllte und leere Karten sowie Bearbeitungs- und Leseansicht bei 320 bis 1440 Pixeln. Hinzufügen und Entfernen bleiben geprüft.

Bereitstellen: `app/Views/offers/external-orders.php` und `public/assets/admin/offer-external-orders.css`. Keine Migration oder Konfigurationsänderung. Lokal umgesetzt und geprüft; Produktivbereitstellung steht aus.

## 28.09.2026 – LTL-Formularfelder einheitlich ausgerichtet

Die Stückgut-/LTL-Positionen verwenden die UIKit-Klasse `uk-table-middle` nicht mehr. Deren priorisierte vertikale Zentrierung hatte Felder ohne Zusatztext gegenüber Lademittelauswahl mit Checkbox und Preis mit Hinweis nach unten verschoben. Alle Hauptfelder einer Zeile beginnen jetzt an derselben Oberkante; Checkbox und Preishinweis stehen darunter. Gilt für gespeicherte und neu angelegte Relationen.

`app/Views/offers/block-edit.php` bereitstellen; keine Migration oder neue Konfiguration. Die bestehende LTL-Browserregression prüft zusätzlich gemeinsame Ober-/Unterkanten bei sieben Breiten von 320 bis 1920 Pixeln sowie weiterhin fehlenden horizontalen Überlauf, Speichern, Duplizieren, Preisverteilung und Import. Lokal umgesetzt; Produktivbereitstellung steht aus.

## 28.09.2026 – Gewichtsgrenze bei LTL-Pauschalpreisen

Bei aktivierter Option **Preis bis x Lademittel** erscheint das Positionsgewicht im PDF und Textauszug als **Gewicht: bis … kg**. Im gleich formatierten PDF-Abschluss lautet das Beispiel jetzt **Bis 7 Lademeter – Bis 5.000 kg – 1.644,00 EUR**. Gespeicherte Gewichte und Berechnungen bleiben unverändert; ohne Checkbox wird kein „bis“ ergänzt. Fehlende Gewichte bleiben leer beziehungsweise als Strich dargestellt.

`app/Views/OfferFreightSpotRenderer.php` bereitstellen; keine Migration oder Konfigurationsänderung. Die LTL-Regression prüft Positions-/Gesamtgewicht, aktive und inaktive Checkbox, Textauszug sowie fehlende und explizite Nullgewichte. Beispiel-PDF erneut gerendert und visuell geprüft. Lokal umgesetzt; keine Produktivbereitstellung.

## 28.09.2026 – LTL-Eingabe ohne horizontalen Scrollbalken

Die Stückgut-/LTL-Positionsmaske passt ihre Felder an die tatsächlich verfügbare Breite an. Breite Ansichten bleiben tabellarisch; schmalere Ansichten verwenden vier, zwei oder eine Spalte mit Feldbeschriftungen. Starre Spalten-/Eingabemindestbreiten und der horizontale Scrollcontainer wurden entfernt. Preis, vollständige Pauschalpreis-Checkbox und Entfernen-Button bleiben erreichbar. Gespeicherte, neue, duplizierte und importierte Positionen nutzen dieselbe Darstellung.

Bereitstellen: `app/Views/offers/block-edit.php`, `app/Views/offers/spot/ltl-position.php` und das neue Asset `public/assets/admin/offer-ltl-positions.css`. Keine Migration. Browserregression bei 1920/1440/1280/1024/768/390/320 Pixeln prüft geometrisch fehlenden horizontalen Überlauf und vollständig enthaltene Felder sowie Speichern/Öffnen, Duplizieren, Preisverteilung und Import. Desktop-, Tablet- und Mobilansicht visuell geprüft. Lokale Umsetzung; Produktivbereitstellung steht aus.

## 28.09.2026 – LTL-Pauschalpreis bis zur angegebenen Lademittelmenge

Neue Checkbox **Preis bis x Lademittel** unter dem Lademittel jeder Stückgut-/LTL-Position. Der eingegebene Preis gilt bei Aktivierung pauschal bis zur Anzahl; Relations- und Gesamtsummen zählen ihn einmal. Der PDF-Andruck lautet beispielsweise **Bis 7 Lademeter**. Im Abschluss stehen **Stückgut / LTL – Gesamtgewicht – Gesamtpreis** über den gleich groß und fett formatierten Werten **Bis 7 Lademeter – 5.000 kg – 1.644,00 EUR**. Die Gewichte stammen aus dem Relationsgesamtgewicht oder der Summe der Positionsgewichte. Bestehende Einzelpreisberechnung, Gewichtseingabe und Preisausgabeschalter bleiben erhalten. Die Checkbox wird in den vorhandenen Positions-JSON-Daten gespeichert und bei erneutem Öffnen, Duplizieren sowie im Mandanten-PDF berücksichtigt. Keine Migration.

LTL-Positionsdarstellung liegt in einer gemeinsamen View für gespeicherte und neue Positionen; die Live-Preisverteilung in einem abgegrenzten Frontend-Asset. Der Lademittelimport erkennt eine nicht aktivierte Checkbox weiterhin als leere Startposition; Assetversion erhöht. Kapitel 01, 05 und Helpdeskartikel aktualisiert. PHP-Regressionen prüfen Pauschalberechnung, Abwahl, JSON-Roundtrip, gemischte Positionen, Gesamtpreis-/Gewichtsverteilung, Preissichtbarkeit, identische Abschlussformatierung und Escaping. Browserprüfung bei 1440/390 Pixeln prüft die echte Bausteinview einschließlich Speichern/Öffnen, Duplizieren, Entfernen und Import. PDF mit den genannten Beispielwerten gerendert und visuell geprüft. Bestehende SPOT-/FTL-/Mandanten-PDF- und Importprüfungen bestanden. Der ältere FTL-Browsertest benötigt nach dem Anlegen einer weiteren Relation das erneute Aufklappen der ersten Relation; der Ablauf besteht mit diesem zusätzlichen Bedienungsschritt. Lokal umgesetzt; keine Produktivbereitstellung und keine Änderung am Live-Angebot.

## 28.09.2026 – Gespeicherte Altpositionen im Mandanten-PDF angeschlossen

Der interne Mandanten-PDF-Pfad verarbeitet jetzt auch die getrennt gespeicherten Angebotsabschnitte, Angebotspositionen und Abhol-/Lieferorte. Positionstyp, Beschreibung, Menge, Einheit, Einzelpreis, Summe und Optionalstatus stammen ausschließlich aus dem erfassten Angebotsstand; Standortländer werden in derselben Snapshot-Transaktion ausgeschrieben und an den PDF-Fingerabdruck gebunden. Ungültige Angebotsbezüge, doppelte IDs, fehlende Abschnitte oder Ländernamen sowie unzulässige Werte brechen die vollständige Ausgabe ab.

Gespeicherte Fracht-Tarifzeilen und Preisänderungsprotokolle werden als Herkunftsnachweis der Angebotsmatrix geprüft, nicht ein zweites Mal ausgegeben. Jede vorhandene Tarifzeile muss eindeutig durch eine Zelle der für das Dokument ausgewählten gespeicherten Matrix vertreten sein. Dadurch erscheinen Preise nur einmal; unvollständig überführte historische Matrixstände werden nicht mit möglicherweise veralteten Zeilen ergänzt, sondern verständlich abgewiesen. `tests/tenant_offer_pdf_legacy_content_test.php` prüft Ausgabe, ausgeschriebene Länder, Matrixbindung, fehlende/fehlerhafte Bezüge, echte PDF-Bytes und null Live-Datenbankzugriffe. Die vollständige Mandanten-PDF-Suite bestand. Keine Migration oder Produktivbereitstellung.

## 28.09.2026 – Seitenbreite der Angebotsbaustein-Bearbeitung

Das Formular unter `/system/offers/block-edit/` begrenzt seine Rasterspalte auf die verfügbare Inhaltsbreite. Breite LTL-/FTL-Positionstabellen weiten dadurch weder die Formularbereiche noch die Speicherleiste auf; vorhandene Tabellen-Scrollbereiche bleiben erhalten. Die CSS-Korrektur ist auf das Bausteinformular begrenzt. Keine Migration oder Konfigurationsänderung.

`tests/offer_block_width_browser_test.js` reproduziert den bisherigen Überlauf und prüft Formularbereiche, Seitenüberlauf und die fünf Speicheraktionen bei 1887, 1440, 1024, 768 und 390 Pixeln. Der bestehende Relations-Browsertest und der PHP-Strukturtest der Bausteinbearbeitung bestanden ebenfalls. Lokal umgesetzt; noch keine Produktivbereitstellung.

## 28.09.2026 – Mandanten-PDF unterstützt Intermodal

Intermodalbausteine werden im internen Mandanten-PDF aus dem erfassten Angebotsstand ausgegeben. Unterstützt sind der schnelle FTL-Terminalmodus mit bis zu 50 Relationen, vollständigen Lade-/Abladestellen, Preisen und Transportdiagrammen sowie der klassische Modus mit Abholung, Zustellung, Terminalfolge, gespeicherter Bahnverbindung und optionaler Karte. Ländernamen, Mandantenfarben und lokale LKW-/Lok-Standardsymbole werden an den PDF-Fingerabdruck gebunden. Die Karte entsteht ohne OSRM, OSM-Kacheln, Overpass, Cache- oder Datenbankzugriff aus den gespeicherten Stationskoordinaten und dem gespeicherten Gleisverlauf.

Struktur-, Text-, Relations-, Stopp-, Segment- und Koordinatengrenzen werden vor dem Rendern geprüft; fehlende erfasste Länder oder Symbole sowie ungültige Bahnstände brechen die vollständige Ausgabe ab. Die bisherige operative Intermodalbearbeitung und ihre Live-Vorschau bleiben unverändert. `tests/tenant_offer_pdf_intermodal_test.php` prüft beide Erfassungsarten, Preise, Länder, Symbolbytes, den Einfluss der gespeicherten Gleisgeometrie, echte PDF-Bytes, Fehlergrenzen und null Live-Datenbankzugriffe. Sämtliche vorhandenen Intermodal-PHP-Regressionen bestanden; das synthetische zweiseitige A4-Dokument wurde mit Poppler gerendert und visuell geprüft. Lokal umgesetzt; keine Migration oder Produktivbereitstellung.

## 28.09.2026 – Mandanten-PDF unterstützt Lagerlogistik

Lagerlogistikbausteine werden in der neuen Mandanten-PDF-Komposition vollständig aus dem erfassten Angebots- und Katalogstand ausgegeben: Standort, gespeicherte Auftragsmail, Verfügbarkeit, Hinweise, aktive Module, Beschreibungen, Mengen, Lagerarten, Einheiten und Preise. Der Renderer erhält Modul-/Einheitsbezeichnungen, Lagerarten und Standorte ausdrücklich; während der PDF-Ausgabe erfolgen keine globalen Einstellungs- oder sonstigen Live-Geschäftsdatenabfragen. Ungültige Strukturen, fremde oder fehlende Katalogstände und mehr als 200 Module brechen die gesamte Ausgabe ab.

Migration `354_tenant_warehouse_catalogs.sql` legt den Lagerlogistikkatalog mandantenbezogen ab und übernimmt den vorhandenen globalen Bestand ausschließlich für Wenzel. Andere Mandanten erhalten keinen Wenzel-Fallback und müssen vor Verwendung ausdrücklich eingerichtet werden. Die bestehende Seite „Einstellungen → Lagerlogistik“ bearbeitet den aktiven Arbeitsmandanten, kennzeichnet einen noch nicht eingerichteten Katalog und schützt Speichern durch Mandantenbindung, Versionsvergleich und Änderungsprotokoll. Die Migration überschreibt bei Wiederholung keinen vorhandenen Mandantenstand. `TenantOfferPdfPreparation` bindet den Katalog innerhalb derselben Snapshot-Transaktion an den PDF-Fingerabdruck. Reine Katalogparser und die bestehenden Lagerlogistikservices akzeptieren dafür einen expliziten Katalog; der Legacy-Ablauf bleibt kompatibel.

Regressionen prüfen Wenzel-only-Übernahme und Wiederholung auf der isolierten MariaDB, Mandantengrenzen, Vorlagenfallback, gespeicherte Mailadresse, inaktive Module, benutzerdefinierte Bezeichnungen, Mengen-/Strukturgrenzen, echte PDF-Bytes und null Live-Datenbankzugriffe. Die einseitige synthetische PDF wurde mit Poppler gerendert und visuell geprüft. Die Einstellungsseite wurde für den aktiven Mandanten bei 1440 und 390 Pixel ohne horizontalen Überlauf im Browser geprüft. Lokale Umsetzung; Migration und Deployment auf Produktivsystemen stehen aus.

## 28.09.2026 – Leads: Vorstellung senden

Neuer Menüpunkt „Vorstellung senden“ in der gemeinsamen Desktop-/Mobilnavigation unter Leads und neue Seite `/system/leads/introduction`. Die Seite bietet die globale Firmen- und Ansprechpartner-Livesuche, allgemeine Unternehmensadresse als Alternative zum Ansprechpartner und ausschließlich Vorstellungsvorlagen. Der bestehende Newsletter-Ablauf erstellt einen offenen Mail-Lead und öffnet den Kampagneneditor; Versand und Planung bleiben dort. Beim Firmenwechsel wird die Kontaktauswahl gelöscht. Vorbereitungsfehler führen auf die neue Seite zurück. Die vorhandenen Einstiege aus Kunden und Ansprechpartnern bleiben erhalten.

Zugriff erfordert `customers.view`, `customers.edit` und `newsletters.manage`. Die neue Vorbereitung prüft zusätzlich den Kunden im aktuellen Mandantenkontext. Keine Migration oder Konfiguration. Kapitel 01 aktualisiert. PHP-Regression prüft Menürechte, beide Menüvarianten und Routendeklarationen; Browserregression prüft Auswahl, Kundenwechsel, allgemeine Empfängeradresse, Formularvalidierung, leere Vorlagen und Fehlerausgabe bei 1280/390 Pixeln. Vorlagen-, Kontaktvorstellungs-, Navigations- und Klassenimportprüfungen bestanden. Der ältere Gesamttest `newsletter_system_test.php` scheitert bereits am unveränderten Bestand: Er erwartet die Newsletter-Menüberechtigung noch in `Layout.php` statt im `NavigationCatalog`. Lokal umgesetzt; keine Produktivbereitstellung und kein echter Mailversand.

## 28.09.2026 – Mandanten-PDF unterstützt Seefrachtbausteine

Der interne Mandanten-PDF-Pfad rendert gespeicherte `sea_freight`-Bausteine jetzt aus dem erfassten Angebotsstand. Relationen, Zollstopps, zentrale Lademittelbezeichnungen, Carrier, Incoterm-Definitionen, separate Kosten, Gültigkeit und Legende werden aus dem im Baustein beziehungsweise seiner erfassten Vorlage gebundenen Snapshot normalisiert. Der Renderer erhält die Basisschriftgröße ausdrücklich aus dem erfassten Mandantendesign; der bisherige globale Live-Zugriff auf die PDF-Einstellung entfällt in diesem Pfad.

Seefrachtdaten werden vor der Ausgabe nach JSON-Größe, Verschachtelung, Knotenzahl, Katalog- und Relationsanzahl geprüft. Ungültige oder zu umfangreiche Inhalte brechen die gesamte PDF-Ausgabe ab. Keine Migration oder Konfigurationsänderung. `tests/tenant_offer_pdf_sea_freight_test.php` prüft Relationen, Kataloge, Kosten, Vorlagenfallback, erfasste Schriftgröße, echte PDF-Bytes, Fehlergrenzen und null Live-Datenbankzugriffe. Bestehende Seefracht- und Logistikrenderer-Regressionen bestanden; die synthetische PDF wurde gerendert und visuell geprüft. Lokal umgesetzt; keine Produktivbereitstellung.

## 28.09.2026 – Mandanten-PDF unterstützt Tagespreis-, LTL-, FTL- und Tourbausteine

Der interne Mandanten-PDF-Pfad rendert gespeicherte `freight_spot`-Bausteine jetzt vollständig aus dem erfassten Angebotsstand. Dazu gehören Leistungszeitraum, Regellaufzeit, LTL-/Stückgut- und FTL-Relationen, Positionen, Einzel- und Gesamtpreise, Leistungsmerkmale, Beschreibungen, relationsbezogene Seitenumbrüche sowie getrennte Tourtarife mit Lade- und Entladestellen. Nicht unterstützte Lagerlogistik-, Intermodal- und Seefrachtbausteine sowie separate Altpositionen bleiben weiterhin vollständig gesperrt.

Die für Relationen und Touren benötigten Ländernamen werden in derselben lesenden Snapshot-Transaktion wie der übrige PDF-Stand erfasst und durch dessen Fingerabdruck gebunden. Der Renderer erhält diesen Katalog ausdrücklich; er liest weder den aktuellen Länderkatalog noch andere Geschäftsdaten nach. Spotdaten werden vor der Ausgabe nach Struktur, Typ, Größe, Positions-, Tour- und Stoppanzahl begrenzt. Fehlende Ländernamen oder ungültige Daten brechen die gesamte Ausgabe ab.

Keine Migration oder Konfigurationsänderung. `tests/tenant_offer_pdf_freight_spot_test.php` prüft echte PDF-Bytes, FTL-Positionen, Touren, erfasste Ländernamen, Größenlimits, Fehlerfälle und null Live-Datenbankzugriffe. Bestehende FTL-, Tour-, Dokument-, Destinations- und Rendererregressionen bleiben maßgeblich. Die zweiseitige synthetische PDF wurde gerendert und visuell geprüft; eine vollständig passende Tour bleibt beim Seitenwechsel zusammen. Lokal umgesetzt; keine Produktivbereitstellung.

## 28.09.2026 – Angebots-Papierkorb unter Verwalten

In der globalen Angebotsübersicht steht „Papierkorb“ jetzt im aufklappbaren Bereich „Verwalten“ statt in der Hauptaktionszeile. Ziel und bestehende Zugriffsregeln bleiben erhalten; der gesonderte Mandanten-Papierkorb bleibt unverändert. `app/Views/offers/index.php` bereitstellen, keine Migration oder Konfigurationsänderung. Kapitel 01 und die Browserregression für Desktop/Mobil sowie Zugriff ohne Außendienst-Verwaltungsrecht angepasst. Lokal umgesetzt; Livebereitstellung durch Upload.

## 28.09.2026 – Seitenbuttons auf Höhe der Seitengrößenauswahl

Die mobile Paginierung bis 640 Pixel zeigt Trefferzahl und Feldbeschriftung oben sowie Seitenbuttons und Seitengrößenauswahl auf gleicher Höhe darunter. Beide Bedienbereiche haben mindestens 44 Pixel Höhe. Bei Platzmangel sind die Seitenbuttons innerhalb der linken Spalte horizontal verschiebbar; das Auswahlfeld bleibt rechts sichtbar. PHP- und dynamisch erzeugte Paginierungen verwenden dieselbe Darstellung.

`public/assets/design-system/wc-design-system.css` bereitstellen; die vorhandene dateibasierte Asset-Versionierung verwenden. Keine Migration oder Konfigurationsänderung. Kapitel 01 angepasst. Browserregression prüft gemeinsame Ober-/Unterkante, kompakte Höhe, Erreichbarkeit des letzten Seitenbuttons, Überlauf sowie Desktop-/Tabletbestand bei 320/390/474/640/768/1280 Pixeln. Lokal umgesetzt; die Livebereitstellung erfolgt durch den Upload.

## 28.09.2026 – Veralteten CSS-Cache der Angebotsübersicht umgehen

Der Upload war vollständig: Ein Abruf von `mobile-entity-lists.css` mit neuer Query-Adresse entsprach per SHA-256 dem lokalen Stand. Die feste URL `?v=15` lieferte dagegen nachweislich einen älteren Cloudflare-Cachetreffer mit vier Stunden Cachelaufzeit. Deshalb blieben Buttons einspaltig und die Ausrichtung veraltet.

`app/Views/offers/index.php` verwendet jetzt den CSS-Inhaltshash als Versionskennung. Die lokale Browserregression prüft die daraus gebildete URL sowie das mobile Layout. Deploymenthinweis in Kapitel 05 ergänzt. Für diese Korrektur die aktualisierte Angebotsview bereitstellen; das zugehörige CSS muss ebenfalls vorhanden sein. Keine Migration oder Konfigurationsänderung. Die kompakte Paginierung aus dem vorherigen Arbeitspaket wurde auf der Live-Seite bestätigt; die neue Hash-Versionierung ist zunächst lokal umgesetzt.

## 28.09.2026 – Kompaktere mobile Paginierung

Bis 640 Pixel steht „Einträge pro Seite“ oberhalb des Auswahlfelds rechts neben der Trefferzahl. Die Seitenlinks bleiben in einer gemeinsamen Zeile darunter, mit Umbruch bei Platzmangel. Die gemeinsame Komponente unterstützt sowohl separate Labels im PHP-Renderer als auch das umschließende Label der dynamischen Ansprechpartnerliste. Desktop-/Tabletaufteilung und Bedienverhalten bleiben erhalten.

`public/assets/design-system/wc-design-system.css` bereitstellen; die vorhandene Asset-Versionierung übernimmt die Aktualisierung. Keine Migration oder Konfiguration. Browserregression bei 320/390/474/640/768/1280 Pixeln für den PHP-Renderer, dynamische Paginierung und echte Ansprechpartneransicht bestanden; mobile Labelposition, gemeinsame obere Zeile, Höhe und Überlauf geprüft und visuell kontrolliert. Bestehende Kunden-/Ansprechpartner-Paginierungstests bestanden. Lokal umgesetzt und geprüft; noch nicht produktiv bereitgestellt.

## 28.09.2026 – Folgeaktionen nach bestätigtem Angebots-PDF-Versand mandantenbezogen

Ein bestätigter PDF-Kundenversand legt jetzt atomar mit Angebotsstatus, Versandarchiv und Audit ein abgeschlossenes mandantenbezogenes Lead-Ereignis sowie dauerhafte Informationsaufträge für aktuelle Angebots-Außendienstzuordnungen an. Das gilt ebenso, wenn ein ungewisser Versand nach externer Prüfung als versendet bestätigt wird. Wiederholte Aufrufe erzeugen weder Lead noch Informationsauftrag doppelt.

Migration `058_local_tenant_offer_sent_followups.sql` ergänzt `tenant_offer_sent_notifications`. Empfänger, Betreff und Nachrichtentext-Hash werden gespeichert, Nachrichtentext und PDF nicht. Vor dem Transport werden Benutzer, Mitgliedschaft, Zuordnung, `action.offers.view`, persönliche Präferenz `offer_sent`, Kundenempfänger und bestätigter Versand erneut geprüft. Versand erfolgt erst nach dem Commit ausschließlich über Mandantenabsender und Mandantentransport; globale Vorlagen und globale Mail-/Microsoft-Fallbacks werden nicht verwendet.

`tools/process-tenant-offer-sent-notifications.php` verarbeitet höchstens 50 noch nicht begonnene `pending`-Aufträge je Lauf. `sending` und `uncertain` werden nicht automatisch wiederholt. MariaDB-Workflow einschließlich Opt-out, Worker, ungewissem Transport, Rollback und Klärungs-Replay sowie echte responsive Browserprüfung des Lead-Ereignisses bestanden. Migration 058 lokal installiert; keine reale Nachricht, Produktivmigration oder Produktivbereitstellung.

## 28.09.2026 – Mobile Angebotsaktionen ausgerichtet

„Suche & Filter“ ist in der Angebotsübersicht vertikal zentriert. Die mobilen Ansichts- und Aktionsbuttons einschließlich „Angebot anlegen“ sowie die Filteraktionen stehen in zwei Spalten; längere Beschriftungen dürfen umbrechen. „Auswertung“ steht links in einer gemeinsamen unteren Zeile mit „Verwalten“ rechts, auch am Desktop. Bestehende Ziele, Analyseberechtigung, Mandantengrenzen und Filterzustände bleiben erhalten.

`app/Views/offers/index.php` und `public/assets/admin/mobile-entity-lists.css` gemeinsam bereitstellen; CSS-Version in der Angebotsview auf 15 erhöht. Keine Migration oder Konfigurationsänderung. Bedienhinweis in Kapitel 01 aktualisiert. Browserregression prüft Zentrierung, zwei gleich breite Spalten, Buttonhöhen und Überlauf bei 320/390/474/600/760 Pixeln, Analyseberechtigung, Mandantenvarianten sowie Filterbedienung und Verwaltungsaktionen auf Desktop und Mobil. Noch nicht produktiv bereitgestellt.

## 28.09.2026 – Benutzermenü am Ende der mobilen Navigation

Das vollständige Benutzermenü steht mobil als letzter aufklappbarer Hauptpunkt „Benutzermenü“. Die bisherigen separaten persönlichen Links oberhalb der Hauptnavigation und das Benutzericon in der mobilen Aktionsleiste entfallen. Benutzerdaten, Microsoft-Mailkonten, Adressbuch-Synchronisierung, weitere berechtigte Benutzerfunktionen und Abmelden bleiben innerhalb der Gruppe erreichbar. Desktop und Mobil verwenden dieselbe Liste mit denselben Berechtigungen; der aktive Benutzerbereich startet geöffnet. Auf dem Desktop bleibt das Benutzericon erhalten.

`app/Admin/Layout.php`, `app/Views/navigation/mobile-groups.php` und `public/assets/admin/navigation-panel.js`/`.css` gemeinsam bereitstellen. Bestehende Asset-Versionierung verwenden; keine Migration oder Konfigurationsänderung. Kapitel 01 aktualisiert. PHP-Menü-/Berechtigungsregression einschließlich aktiver Benutzergruppe sowie Einstellungsnavigation bestanden. Browserprüfungen bei 320–600 Pixeln mit Touch/Tastatur, Mandantenumschaltung und responsiver Rückkehr zum Desktop sowie bestehende Desktop-Panel- und Einstellungsnavigationstests bestanden. Mobile Darstellung visuell geprüft. Noch nicht produktiv bereitgestellt.

## 28.09.2026 – Dashboard: verlinkte Einträge in „Heute dran“

Jeder Eintrag in „Heute dran“ ist als ganzer Bereich verlinkt; die separaten Öffnen-/Prüfen-Buttons entfallen. Das Schreibtisch-Plus bleibt separat bedienbar am rechten Rand auf Höhe der Bezeichnung. Lange Bezeichnungen umbrechen daneben, auch mobil. Die gemeinsame Komponente gilt ebenso im lokalen Mandanten-Arbeitsbereich; Ziele und Anheftbarkeit bleiben erhalten. Design-System-Beispiel und Kapitel 33 aktualisiert.

`public/assets/admin/workspace.js`, `public/assets/design-system/wc-design-system.css` und das Design-System-Beispiel gemeinsam bereitstellen. Keine Migration oder Konfigurationsänderung. Browserregression bei 320/390/640/768/1000/1440/1920 Pixeln bestanden: Bereichslinks, Tastatur, eigenständiges Anheften, Position des Plus, lange Bezeichnungen, weitere Einträge sowie Leer-/Fehlerzustände. Dashboard-Strukturtest, JavaScript-/PHP-Syntax und Diff-Prüfung bestanden. Noch nicht produktiv bereitgestellt.

## 28.09.2026 – Dezentes mobiles Hauptmenü und kompakte Navbar

Die mobilen Hauptpunkte verwenden dunkle, kompakte Zeilen mit kleinen Icons und eingerückten Unterpunkten anstelle heller Inhaltskarten. Dashboard, WeMail und Umsätze erscheinen als gleichwertige direkte Hauptpunkte. Kunden, Leads, Angebote, Einstellungen und Tools bleiben aufklappbar; der aktive Bereich startet geöffnet.

In der mobilen Navbar bleiben Logo, Mandantenumschaltung und Hauptmenü-Schalter. Die übrigen Aktionsicons wechseln ins Hauptmenü. Die originalen DOM-Elemente einschließlich ihrer Ereignisbindung werden beim Wechsel zum Desktop an ihre bisherigen Positionen zurückgesetzt. Das Einstellungsicon öffnet mobil die vorhandene Einstellungsgruppe. Suche und Schreibtisch schließen zuerst das Menü und übernehmen danach den Fokus. Berechtigungen, Ziele und Mandantenumfang bleiben erhalten.

`app/Admin/Layout.php`, `app/Views/navigation/mobile-groups.php` sowie `public/assets/admin/navigation-panel.css` und `.js` gemeinsam bereitstellen; vorhandene Asset-Versionierung verwenden. Keine Migration oder Konfigurationsänderung. Browserregression bei 320–600 px für Navbar, Mandantenmenü, Aktionsicons, Benutzer- und Einstellungsmenü, direkte Umsatznavigation, Touch/Tastatur, responsive Rückverschiebung sowie echte Suche/Schreibtisch-Komponenten bestanden. Bestehende Scroll- und Desktop-Navigationspaneltests sowie PHP-Menü-/Berechtigungs- und Einstellungsübersichtsvergleiche bestanden. Noch nicht produktiv bereitgestellt.

## 28.09.2026 – Vollständige Ländernamen am Feiertags-Badge

Die Länder-Badges der Dashboard-Feiertage zeigen per Tooltip den vollständigen deutschen Ländernamen, bei Ländergruppen alle Namen. Die Namen stammen aus `CountryDisplayService`; Länderkennungen und mobile Platzierung bleiben erhalten. Der Tooltip ist über Maus und Tastaturfokus erreichbar; die Namen stehen zusätzlich als zugängliche Beschriftung bereit. `app/Views/DashboardHolidayRenderer.php` bereitstellen, keine Migration oder Konfigurationsänderung. Browserregression prüft Einzel- und Gruppen-Tooltips bei 390/1440 Pixeln sowie das bestehende responsive Layout. PHP-Syntax-, Ländernamen- und Dashboard-Strukturprüfung bestanden. Noch nicht produktiv bereitgestellt.

## 28.09.2026 – Länder-Badges im Dashboard korrigiert

Die Länder-Badges der kommenden Feiertage sind wieder vertikal und horizontal zentriert. Bis 760 Pixel stehen sie rechts neben dem Datum, der Feiertagsname darunter. Lange Ländergruppen umbrechen bei Platzmangel vollständig unter das Datum. Die zweispaltigen Feiertagskarten im mobilen Hochformat und die Desktop-Tabellenspalten bleiben erhalten.

`app/Views/DashboardHolidayRenderer.php` und `public/assets/admin/admin-pro.css` gemeinsam bereitstellen; vorhandene Asset-Versionierung verwenden. Keine Migration oder Konfigurationsänderung. Bedienhinweis in Kapitel 01 ergänzt. Browserregression bei 320/390/430/640/760/768/1440 Pixeln sowie 600 Pixeln im Querformat bestanden, einschließlich Badge-Zentrierung, Überlauf, Platzierung und Desktop-Spaltenreihenfolge. Schmale Ansichten zusätzlich visuell geprüft; Dashboard-/Feiertags-Strukturtests und PHP-Syntaxprüfung bestanden. Noch nicht produktiv bereitgestellt.

## 28.09.2026 – Angebotsfreigabebenachrichtigungen mandantenbezogen abgesichert

Freigabeanforderungen und vollständig erteilte Angebotsfreigaben legen ihre Benachrichtigungsaufträge jetzt atomar mit Freigabe, unveränderlichem PDF-Bezug und Workflow-Audit an. Anforderungen gehen an die ausdrücklich gewählten berechtigten Prüfer; die erteilte Gesamtfreigabe an den Anforderer und aktuelle Angebots-Außendienstzuordnungen. Gleiche Adressen werden je Ereignis dedupliziert. Direkt vor dem Versand werden aktiver Benutzer, Mandantenmitgliedschaft, persönliche Benachrichtigungspräferenz und aktuelles Objekt-/Aktionsrecht erneut geprüft.

Migration `057_local_tenant_offer_approval_notifications.sql` ergänzt `tenant_offer_approval_notifications`. Die Tabelle speichert Mandant, Angebot, Workflow-Auftrag, Benutzerempfänger, Betreff, Nachrichtentext-Hash und Transportstatus, aber keinen Nachrichtentext. Versand erfolgt nach dem Commit ausschließlich über Mandantenabsender und Mandantentransport; globale Mail-/Microsoft-Fallbacks und globale HTML-Vorlagen werden nicht verwendet. Mailfehler rollen die fachliche Freigabe nicht zurück. `sending` und `uncertain` werden nicht automatisch wiederholt.

Der neue reine CLI-Worker `tools/process-tenant-offer-approval-notifications.php` verarbeitet minütlich noch nicht begonnene `pending`-Aufträge, begrenzt auf 50 pro Lauf. Betriebs-, Deployment-, Integrations-, Benutzer-, Domain- und Mandantendokumentation wurden ergänzt. MariaDB-Workflow, persönliche Abwahl, Empfängerdeduplizierung, Transaktionsrollback, Worker, bestehende Freigabeservices, deklarative Routen und responsive Browseransicht werden ohne reale Nachricht geprüft. Migration lokal installiert; keine Produktivmigration oder Produktivbereitstellung.

## 28.09.2026 – Weitere Dashboard-Bereiche mobil kompakt

Feiertagseinträge und die Superadmin-Kacheln im Datendashboard stehen im Hochformat bis 640 Pixel in zwei Spalten. Lange Länderlisten umbrechen innerhalb des Eintrags; große Kennzahlen verwenden eine angepasste Schriftgröße. Die Treibstoffpreisübersicht zeigt bis 640 Pixel nur den obersten aktuellen Eintrag mit allen Preisarten; die Desktopansicht behält fünf Einträge. Der Link zur vollständigen Treibstoffpreisseite und Cache-/Fehlerhinweise bleiben sichtbar.

`DashboardHolidayRenderer.php`, `DashboardReferenceRenderer.php` und `public/assets/admin/admin-pro.css` gemeinsam bereitstellen. Keine Migration, Datenänderung oder neue Berechtigung. Bedienhinweis in Kapitel 01 ergänzt. Browserregression der echten Dashboard-View mit dem gemeinsamen Tabellen-Script bei 320/390/430/640/768/1440 Pixeln sowie 600 Pixeln im Querformat bestanden; Dashboard-/Feiertags-Strukturtests und PHP-Syntaxprüfung bestanden. Noch nicht produktiv bereitgestellt.

## 28.09.2026 – Persönliche Menüeinträge bereinigt

„Signaturgenerator“ und „Kompatibilitätsprüfung“ aus dem Benutzermenü entfernt; der Signaturgenerator entfällt auch im persönlichen Bereich des mobilen Menüs. Dort heißt „Adressbuch-Synchronisierung“ jetzt „Adressbuch-Sync“. Zielseiten, Berechtigungen und die vollständige Bezeichnung im Benutzermenü bleiben erhalten. `app/Admin/Layout.php` bereitstellen; keine Migration oder Konfigurationsänderung. DOM-Regression prüft beide Menüvarianten einschließlich Berechtigungen und zugänglicher Linkbezeichnungen. Noch nicht produktiv bereitgestellt.

## 28.09.2026 – Mobile Hauptmenüpunkte aufklappbar

Kunden, Leads, Angebote, Einstellungen und Tools stehen im mobilen Hauptmenü als native `wc-accordion`-Gruppen. Der aktive Bereich ist beim Laden geöffnet; alle anderen starten geschlossen. Touch, Enter und Leertaste schalten die Gruppen unabhängig voneinander um. Unterpunkte, Reihenfolge, Mandantenaufbereitung, Berechtigungen und Neuer-Tab-Links bleiben erhalten. Die Darstellung liegt in `app/Views/navigation/mobile-groups.php`; diese View gemeinsam mit `app/Admin/Layout.php` und `public/assets/admin/navigation-panel.css` bereitstellen. Keine Migration oder neue Einstellung. Browserprüfung bei 320–600 px mit Touch/Tastatur und Vergleich aller mobilen Unterpunkte zur Desktopnavigation bestanden; Einstellungsübersicht und beide Menüvarianten sowie Berechtigungs- und Aktivzustände per PHP-Regression geprüft. Noch nicht produktiv bereitgestellt.

## 28.09.2026 – Navbar für Smartphone-Breiten

Bis 600 px verwendet die Navbar zwei kompakte Reihen: Logo und Hauptmenü oben, die vorhandenen Aktionen darunter. Logo und Schaltflächen überlappen sich auch bei 320 px nicht; alle Aktionsflächen einschließlich Hauptmenü sind mindestens 44 × 44 px groß. Das Mandantenmenü öffnet innerhalb der Bildschirmbreite. Menüeinträge, Berechtigungen, Desktopdarstellung und fixierte Kopfzeile bleiben erhalten. `public/assets/admin/navigation-panel.css` und `app/Admin/Layout.php` gemeinsam bereitstellen; die bestehende Asset-Versionierung aktualisiert den CSS-Cache. Keine Migration oder Einstellungsänderung. Browserregression mit geladenem Logo und echtem Mandantenmenü bei 320/360/375/390/430/600 px sowie bestehende Navbar-Scroll- und Navigationspaneltests bestanden. Einstellungsübersicht und beide Menüvarianten per Regression verglichen. Noch nicht produktiv bereitgestellt.

Der zusätzliche bestehende `submenu_navigation_browser_test.js` bricht an der Erwartung von null Logout-Links mit Neuer-Tab-Klasse ab (tatsächlich zwei). Mit unverändertem `Layout.php` aus HEAD ebenfalls reproduziert; unabhängig von dieser mobilen Layoutkorrektur.

## 28.09.2026 – Dashboard-Kennzahlen mobil zweispaltig

Im Hochformat bis 640 Pixel stehen die Kennzahlen-Kacheln des Dashboards in zwei Spalten, beginnend mit „Meine Angebote“ und „Offene Angebote“. Kompakte Innenabstände und flexible Text-/Iconumbrüche halten die Inhalte auch bei 320 Pixeln sichtbar. Die letzte Kachel bleibt eine halbe Zeile breit. Bereitstellung: `public/assets/admin/admin-pro.css` aktualisieren; vorhandene Asset-Versionierung übernimmt die Cache-Aktualisierung. Keine Migration oder Konfigurationsänderung. Browserregression mit der echten Dashboard-View bei 320/390/430/640/768/1440 Pixeln sowie im Querformat bestanden; Dashboard-Strukturtest bestanden. Noch nicht produktiv bereitgestellt.

## 28.09.2026 – Interner Angebotsversand je Mandant abgesichert

„Angebot intern senden“ läuft im Mandantenmodus über `TenantOfferInternalDelivery`, einen benannten Controller und eine eigene wc-Oberfläche. Zulässig sind nur aktive Mitglieder des aktuellen Mandanten mit gültiger E-Mail-Adresse und aktuellem PDF-Leserecht am konkreten Angebot. Der Absender benötigt weiterhin `offers.mail` und `action.offers.internal.send`. Freie Empfängeradressen, globale Mail-/Microsoft-Fallbacks und die globale Benutzerkopie werden in diesem Ablauf nicht verwendet. Angehängt wird das erneut geprüfte Mandanten-PDF; der Nachrichtentext enthält einen authentifizierten Angebotslink.

Migration `056_local_tenant_offer_internal_deliveries.sql` speichert den Versandversuch vor externem I/O mit Mandant, Angebot, Akteur, Empfänger, Inhalts- und PDF-Hash. Nachrichtentext und PDF-Bytes werden nicht in der Tabelle gespeichert. Replay sendet nicht erneut; `sending`/`uncertain` blockiert weitere Versuche an denselben Empfänger. Der vorhandene Scope `offers.delivery.reconcile` Stufe 3 ermöglicht eine begründete Klärung ohne weiteren Transport oder Änderung des Kundenversandstatus. Keine automatische Rechtevergabe.

Migration lokal installiert. Vollständige MariaDB-Angebotsworkflowprüfung, deklarative Routenprüfungen und echter lokaler Browserablauf einschließlich Empfängerlivesuche, lokaler Versandsperre, Klärung sowie 1440/390-Pixel-Ansichten bestanden. Keine reale Nachricht, Produktivmigration oder Produktivbereitstellung.

## 28.09.2026 – Navbar bleibt beim Scrollen stehen

Die gemeinsame Navbar bleibt auf Desktop, Tablet und Mobilgeräten am oberen Fensterrand, während der Seiteninhalt darunter durchscrollt. Ihr ursprünglicher Platz im Layout bleibt erhalten. `public/assets/admin/navigation-panel.css` verwendet dafür Sticky-Positionierung und begrenzt horizontalen Überlauf auf Seiten mit Navbar per `clip`, damit kein zusätzlicher Scrollcontainer das Anheften verhindert. Dropdowns bleiben unter der Navbar, das mobile Offcanvas-Menü darüber.

Bei der Bereitstellung das aktualisierte Stylesheet übernehmen; die vorhandene Asset-Versionierung lädt den neuen Stand. Keine Migration oder Konfigurationsänderung. Regression: `tests/navbar_scroll_browser_test.js` prüft Scrollposition, Überlagerung, Startabstand, Dropdownposition und mobiles Menü bei 1440, 1024 und 390 Pixeln. Neuer Scrolltest und bestehender `navigation_panel_browser_test.js` bestanden. `submenu_navigation_browser_test.js` scheitert bereits mit unverändertem Stylesheet an zwei bestehenden Logout-Neutab-Links (erwartet: keine); unabhängig von der Scrolländerung. Noch nicht produktiv bereitgestellt.

## 28.09.2026 – Angebots-Kundenlinks über Mandantenmail versenden und klären

Ein neu angelegter sicherer Angebots-Kundenlink kann im einmaligen Tokenbildschirm an den fest zugeordneten Ansprechpartner gesendet werden. Absender und Transport stammen aus den Einstellungen des aktiven Mandanten. Der Versuch wird vor externem I/O protokolliert; pro Link gibt es höchstens einen Versuch, Wiederholungen derselben Anfrage senden nicht erneut. Token und Nachrichtentext werden nicht gespeichert.

Migration `055_local_tenant_offer_customer_link_deliveries.sql` ergänzt Versandstatus und begründete Klärungsbelege. Unklare Ausgänge sperren eine Wiederholung und können mit `offers.delivery.reconcile`, `action.offers.link.send` und aktuellem Objektzugriff als versendet oder nicht versendet bestätigt werden. Bestätigter Versand archiviert erneut den unveränderten PDF-Stand ohne weiteren Transport; nach bestätigt fehlgeschlagenem Versand ist ein neuer Link erforderlich. Die lokale Oberfläche sperrt echten Versand. MariaDB mit isoliertem Transport, Replay-, Mandanten-, Rechte-, Integritäts- und Klärungsfällen sowie Routen- und Browserprüfung bestanden. Keine Produktivbereitstellung oder reale Nachricht.

## 28.09.2026 – Unternehmen: Suche nach PLZ, Ort, Land und Bundesland

Die Unternehmensliste erhält vier kombinierbare Adressfilter für die Hauptadresse. PLZ und Ort unterstützen Teilbegriffe; Land nutzt die gemeinsame Länder-Livesuche, Bundesländer werden nach Land eingeschränkt. Die Filter bleiben bei Livesuche, Sortierung, Alphabet, Seitennavigation, Filterwiederherstellung und Excel-Export erhalten. Bestehende Zugriffs- und Mandantenregeln werden weiterverwendet. Keine Migration, neue Route oder Frontcontroller-Änderung. Bedienung und Bereitstellung in Kapitel 24 dokumentiert. PHP-Regressionen für Filterkombinationen, Eingabeprüfung, Paginierung und Export, die bestehende MariaDB-Mandantenregression sowie Browserregression der neuen Filter bei 1440/390 px bestanden. Die übrigen bestehenden Browserprüfungen bestehen mit protokollierter statt blockierender Designprüfung; eine durch die zusätzliche Filterzeile verdeckte Außendienst-Auswahl ist mit einer auf die Unternehmensliste begrenzten CSS-Ebenenkorrektur abgesichert. Die bestehende allgemeine Browserprüfung scheitert an ihrer Design-Erwartung (keine Hintergründe), die mobile Listenstrukturprüfung an einer Datumsformat-Erwartung in der unveränderten Angebotsliste. Noch nicht produktiv bereitgestellt.

## 28.09.2026 – Längenzuschläge: Linie unter dem Tabellenkopf

Die PDF-Ausgabe des Bausteins `surcharge.length` erhält direkt unter „von / bis / Tarif“ dieselbe dünne Trennlinie wie die Mehrkostentabelle. Tabellen- und Staffelvarianten in beiden Ausgabewegen verwenden die bestehende gemeinsame Tabellenansicht. Neue Regression für Linienposition, erhaltene Werte, Spaltenausrichtung, unveränderte andere Tabellen und PDF-Seitenzahl sowie bestehende Mehrkosten-/Staffel-PDF-Tests und PHP-Syntaxprüfung bestanden. Der zusätzliche `fuel_surcharge_block_only_test.php` scheitert an der fehlenden Zeichenfolge „Baustein pflegen“ in hier unveränderten Einstellungsdateien. Bereitstellung und Neuerzeugung bestehender PDFs in Kapitel 26 beschrieben; keine Migration. Noch nicht produktiv bereitgestellt.

## 28.09.2026 – Zusatzleistungen: Parameter „je Buchung“

Die zentrale Leistungsverwaltung unter Einstellungen bietet den Parameter „je Buchung“ für Zeitfenster-Buchung und andere passende Zusatzleistungen. Der EUR-Aufpreis bleibt bei Katalogübernahme und angebotsspezifischem Speichern erhalten; Angebots-/PDF-Ausgabe und Kundenpreislisten verwenden „je Buchung“. Migration `353_offer_service_per_booking.sql` und die Schema-Nachrüstung ergänzen `per_booking`, ohne bestehende Leistungszuordnungen zu ändern. Bedienung und Bereitstellung in Kapitel 26. Regressionen für Parameterauswahl, Katalogübernahme, Speichern, Ausgabe und Preislisten sowie bestehende Leistungs-/Mandanten-PDF-Tests bestanden. Migration auf isolierter MariaDB einschließlich Wiederholung und Bestandserhalt geprüft; PHP-Syntax und Klassenimporte geprüft. Noch nicht produktiv bereitgestellt.

## 28.09.2026 – Textimport für Lademittel in SPOT-Relationen

Die Stückgut-/LTL-Relation bietet neben „Position hinzufügen“ einen Button „Lademittel importieren“. Der Dialog erkennt Menge, Länge, Breite, Höhe (cm) und Gewicht (kg), zeigt eine Vorschau und verhindert Teilimporte bei fehlerhaften Zeilen. Gewichte gelten wahlweise je Zeile oder je Lademittel. Importierte Positionen ergänzen den Bestand; eine einzelne leere Anfangsposition wird genutzt. Bei bestehender Gesamtgewichtsverteilung erfolgt nach Hinweis die Umstellung auf Positionsgewichte. Neue und duplizierte Relationen verwenden denselben Import. Dauerhafte Speicherung erfolgt über den vorhandenen Baustein-Speicherablauf.

View, neue Import-Teilansicht und beide Frontend-Assets gemeinsam bereitstellen; keine Migration oder neue Route. Bedienung, Formate und Rücknahme in Kapitel 26. Parser- und Browserregression bei 1440/390 px einschließlich Übernahme durch die bestehende PHP-Speicheraufbereitung bestanden; bestehende Relations-, SPOT-Service-, Gesamtpreis-, PDF-Abmessungs-, Länderoptions- und Strukturtests bestanden. Noch nicht produktiv bereitgestellt.

## 28.09.2026 – Standardlogo am Mailende auf Mail-Variante umgestellt

Allgemeine und persönliche Mail-Signaturen sowie `{company.logo_url}` lösen die bisherigen Standard-Logo-Adressen und Mail-PNGs auf die öffentliche Variante `/asset/mail-logo` auf. Damit nutzen Kundenmails, interne Mails, Leadmails, Newsletter-Signaturen und WeMail die unter Markenmedien hinterlegte Version „Logo für Mail“. Eigene Firmen-/Mandantenlogos, leere Logoangaben, ausgeschaltete Signaturen und gespeicherte Einstellungen bleiben erhalten. Ohne hochgeladene Mail-Variante gilt weiterhin das bisherige Mail-PNG; keine automatische Bildbearbeitung. Der Mailkopf wird nicht umgestellt.

`MailLogoService`, `MailSignatureService`, `SignatureTemplateService` und `OfferMailTemplateDataService` gemeinsam mit der Markenmedien-Erweiterung bereitstellen. Keine Migration. Regression für Standardpfade und absolute URLs, allgemeine/persönliche Signaturen, Logohöhe, eigene Firmenlogos und deaktivierte Signaturen bestanden; bestehende Signatur-, Firmen-, Angebotsversand-, Leadmail- und WeMail-Tests bestanden. Kapitel 20/25 aktualisiert. Noch nicht produktiv bereitgestellt.

## 28.09.2026 – Grauen Außenhintergrund für alle Mails entfernt

Die bisher auf „Neues Angebot“ begrenzte Änderung gilt jetzt für den gemeinsamen Systemmail-Rahmen einschließlich Kunden-Linkmail, PDF-Versand, internen Mails und Kopien. Auch die eigenen Rahmen der öffentlichen Formularbestätigung/-meldung und klassischer Newsletter haben keinen grauen Außenhintergrund mehr. Bewusst hinterlegte Inhaltsblöcke, Kopf-/Fußbereiche, Links und Signaturen bleiben erhalten. Die betroffene Darstellung der Formular- und Newsletterrahmen liegt in `PublicRequestMailRenderer` bzw. `NewsletterMailRenderer` unter `app/Views/`.

`SystemMailRenderer`, die beiden neuen Renderer, `SystemMailTemplateService`, `OfferSalesNotificationService`, `PublicRequestMailService` und `NewsletterService` gemeinsam bereitstellen; keine Migration oder Einstellungsänderung. Anleitung in Kapitel 20. Neue Rahmenregression sowie Vorlagen-, Angebotsversand-, Außendienst-, Formularversand-, Transport- und Newsletter-Personalisierungs-/URL-Tests bestanden. Der bestehende `newsletter_system_test.php` scheitert an einer unveränderten Quelltext-Erwartung `Auth::can('newsletters.manage')` in `app/Admin/Layout.php`; unabhängig von der Maildarstellung. Noch nicht produktiv bereitgestellt.

## 28.09.2026 – Markenmedien: Logo für Mail

Zusätzliche Version von Logo Standard unter Markenmedien: PNG-/JPEG-Upload bis 5 MB mit Prüfung des tatsächlichen Bildtyps, sofortige Vorschau auf hellem und dunklem Grund und öffentliche Mail-Logo-Adresse. Die Signaturauswahl bietet „Design: Logo für Mail“; vorhandene Logoauswahlen bleiben erhalten. Der neue explizit öffentliche Endpunkt `/asset/mail-logo` liefert `main_logo_mail` aus dem vorhandenen Branding-Speicher, andernfalls das bisherige Mail-PNG. Der bearbeitete Markenmedien-Bereich verwendet den globalen Accordion-Stil. Keine Migration oder neuen externen Dienste. Deployment und Auswahl einschließlich firmenspezifischer Vorrangregeln in Kapitel 25 dokumentiert. PHP-Syntax, Design-/SVG-/Asset-/Signatur-/Routenregressionen sowie lokaler HTTP-/Browsertest für Upload, Ablehnung ungültiger Dateien, Speichern, öffentlichen Abruf und Vorschau bei 1440/390 px bestanden. Noch nicht produktiv bereitgestellt.

## 28.09.2026 – „Neues Angebot“ ohne grauen Außenhintergrund

Die Außendienstinformation nach Kundenversand wird ohne grauen Außenhintergrund erzeugt. Die Option wird ausschließlich für diese Nachricht gesetzt; andere Systemmails, Kopf, Inhalt, Signatur/Logo und Fußzeile bleiben unverändert. `app/Services/OfferSalesNotificationService.php`, `app/Services/SystemMailTemplateService.php` und `app/Views/SystemMailRenderer.php` gemeinsam bereitstellen. Keine Migration oder Einstellungsänderung. PHP-Syntax sowie Vorlagen-, Außendienstversand- und Angebotsversandregression bestanden, einschließlich erneuter Rahmenaufbereitung und deaktiviertem Systemmail-Rahmen. Noch nicht produktiv bereitgestellt. Bedienhinweis in Kapitel 20.

## 28.09.2026 – Mehrere Abteilungen für Disponenten und Innendienst

Zusätzliche Abteilungen werden je Ansprechpartner getrennt für Disposition und Innendienst gepflegt. Die Hauptabteilung bleibt erhalten; zusätzliche Zuordnungen vergeben keine Rollen. Die Verantwortlichkeitsübersicht zeigt beide Rollen je Abteilung. Angebote speichern die verwendete Abteilung je Kontaktrolle; Bereichsleitung und Auftragsmail folgen der ausgewählten Disponentenabteilung, Kontaktdarstellung und PDF verwenden die gespeicherte Abteilung. Die interne Auswahl bietet eine Livesuche innerhalb der bisherigen Kandidaten. Bestehende Zuordnungen bleiben bei späteren Stammdatenänderungen erhalten. Kontakt- und Angebotszuordnungen werden atomar gespeichert; Schema-Prüfungen unterbrechen keine laufende Schreibtransaktion durch DDL.

Migration `352_contact_department_roles.sql` vor Bereitstellung ausführen (zusätzliche Kontaktrelation und Angebotsabteilung einschließlich Bestandsübernahme). SQL-Migration auf isolierter MariaDB einschließlich Wiederholung und Rollback geprüft; funktionale Regression für beide Rollen, Matrix, Bereichsleitung, Auftragsmail und PDF sowie Browserprüfung bei 1400/390 px bestanden. Weitere Betriebs- und Rollbackhinweise unter `_manual/05-deployment-und-updates.md`. Noch nicht produktiv bereitgestellt.

## 28.09.2026 – Accordion-Stil als verbindlicher globaler Designstandard

Der vorhandene Stil `wc-accordion` mit hinterlegtem Kopf, fachlichem Icon und Chevron ist für neue und beauftragt überarbeitete Inhaltsbereiche verbindlich. Designkatalog, `_docs/grafik-und-designregeln.md` und `AGENTS.md` benennen denselben Standard. Bestehende Seiten werden schrittweise bei Überarbeitungen angepasst; keine flächendeckende Migration oder pauschale Umformatierung von `details`-basierten Auswahlelementen. Die globale CSS-Komponente bleibt die technische Quelle. Zur Anzeige der präzisierten Vorgabe `app/Views/settings/design-system.php` bereitstellen; keine Migration, neue Einstellung oder Asset-Version erforderlich. Noch nicht produktiv bereitgestellt.

## 28.09.2026 – Einheitliche Accordion-Darstellung der Ansprechpartnerseite

Bearbeitung, PDF/Foto/Signatur, persönliche Verantwortlichkeiten und Ansprechpartnerliste verwenden den gemeinsamen `wc-accordion`-Stil mit hinterlegtem Kopf, Icon, Chevron und Inhaltsabstand. Bisherige Startzustände und native Tastaturbedienung bleiben erhalten. Die Initialisierung der früheren Tabnavigation toleriert nun die vorhandene Seitennavigation; dadurch laufen Sprunglink- und Validierungsöffnung wieder ohne JavaScript-Abbruch. Die drei Views `settings/contacts.php`, `settings/contact-settings-editor.php`, `settings/contact-settings-person-responsibilities.php` sowie `contact-settings.css` (Version 3) und `contact-settings-tabs.js` (Version 4) gemeinsam bereitstellen. Keine Migration. Syntax, Kontakt-E-Mail-Test und neue Browserregression bei 1400/390 px für Darstellung, Chevron, Tastatur, Formularwerte, Sprunglinks, Validierung und Formularübermittlung bestanden. Noch nicht produktiv bereitgestellt.

## 28.09.2026 – Telefon und Mobil in gemeinsamer Formularzeile

Im Ansprechpartnerformular beginnt Telefon unterhalb der beiden E-Mail-Felder eine neue Zeile, gemeinsam mit Mobil. Auf schmalen Bildschirmen bleibt die einspaltige Darstellung erhalten. `app/Views/settings/contact-settings-editor.php`, `app/Views/settings/contacts.php` und `public/assets/admin/contact-settings.css` (Version 2) gemeinsam bereitstellen; keine Migration. Noch nicht produktiv bereitgestellt.

Prüfung beider Formularänderungen: PHP-Syntax, bestehender Test zur zweiten E-Mail-Adresse und gezielter Browsertest bei 1400/390 px bestanden (Feldpositionen, deaktivierter Stil, Bereichsaktualisierung, erhaltener interner Bereichswert, Tooltip per Maus/Tastatur/Touch). Der alte `contact_settings_tabs_browser_test.js` scheitert bereits an der unveränderten Erwartung von vier ARIA-Tabs; die aktuelle Navigation verwendet Seitenlinks.

## 28.09.2026 – Abgeleiteter Bereich als deaktiviertes Feld mit Tooltip

„Bereich der Abteilung“ wird im Ansprechpartnerformular im bestehenden deaktivierten Feldstil dargestellt. Der Hinweis „Wird über die Abteilung festgelegt.“ steht wie bei der zweiten E-Mail-Adresse am Info-Icon oberhalb des rechten Feldrands. Automatische Aktualisierung bei Abteilungswechsel und bestehender interner Bereichswert bleiben erhalten. `app/Views/settings/contact-settings-editor.php` bereitstellen; keine Migration oder neuen Assets erforderlich. Noch nicht produktiv bereitgestellt.

## 28.09.2026 – Zweite E-Mail-Adresse: Hinweis als Tooltip

In der Ansprechpartnerbearbeitung steht der bisherige Hilfetext als Tooltip an einem per Tastatur erreichbaren Info-Icon oberhalb des rechten Feldrands. `app/Views/settings/contact-settings-editor.php` bereitstellen; keine Migration oder neuen Assets erforderlich. PHP-Syntax, bestehender Test zur zweiten E-Mail-Adresse und Browserregression bei 1400/390 px für Position, Maus, Tastatur, Touch und erhaltene Eingabe bestanden. Noch nicht produktiv bereitgestellt.

## 28.09.2026 – Chevron-Klickkorrektur mit neuer Asset-Version

Direkter Klick auf den SVG-Pfeil auf der geöffneten Produktivseite mit JavaScript-Version 7 erneut ohne Zustandswechsel reproduziert. Die lokale Korrektur verhindert die doppelte Verarbeitung durch den Relationskopf; zusätzliche Browserregression klickt direkt auf die SVG-Polyline. Asset-Version auf 8 erhöht, damit eine zuvor unter Version 7 geladene Fassung nicht weiterverwendet wird. `public/assets/admin/offer-relation-collapse.js` und `app/Views/offers/block-edit.php` gemeinsam bereitstellen. Noch nicht produktiv bereitgestellt.

## 28.09.2026 – Accordion-Verhalten und bündiger Relationskopf korrigiert

Direkte Klicks auf das Chevron werden nur einmal verarbeitet: Der Iconwechsel entfernte zuvor das Klickziel, wodurch das Ereignis im Kopf erneut umschaltete. Beim Öffnen einer Relation schließt die zuvor geöffnete, einschließlich Wechsel zwischen LTL und FTL sowie neu angelegter/duplizierter Relationen. Die erste Relation bleibt beim Laden geöffnet. Native Formularvalidierung darf mehrere fehlerhafte Relationen öffnen, damit das erste ungültige Feld fokussierbar bleibt. Der hellgraue Kopf schließt links, rechts und oben bündig mit der Karte ab; 16 px Innenabstand bleiben erhalten. Das Chevron sitzt in einer mindestens 48 × 48 px großen Klickfläche mit vertikaler Trennlinie und anschließend 16 px Abstand zum Text. Der Relationstext bleibt ebenfalls anklickbar. `offer-relation-collapse.js` (Version 8), `.css` (Version 10) und `app/Views/offers/block-edit.php` gemeinsam bereitstellen; keine Migration. Browserregressionen bei 1440/390 px für exklusiven Wechsel, neue/duplizierte Relationen, Tastatur, mehrere ungültige Felder, bündige Kopfkanten, Icon-Abstand, PDF-Auswahl und Speichern bestanden; Syntax und Darstellung geprüft. Noch nicht produktiv bereitgestellt.

## 28.09.2026 – Einheitliche Höhe, hellgrauer Relationskopf und klare Adressflächen

Die PDF-Seitenumbruch-Auswahl im SPOT-Relationskopf verwendet dieselbe kompakte Höhe wie die benachbarten Aktionsbuttons. Der gesamte Relationskopf ist mit Innenabstand hellgrau hinterlegt, auch bei zugeklappten, neuen und duplizierten FTL-/LTL-Relationen. Die einzelnen Absender-/Empfänger-Adressflächen erhalten rundum 16 px Innenabstand, hellgrauen Hintergrund und einen dezenten Rahmen; ihre Außenkanten bleiben bündig zum Relationsinhalt. `public/assets/admin/offer-relation-collapse.css` und `app/Views/offers/block-edit.php` (CSS-Version 9) gemeinsam bereitstellen; keine Migration. Browserregressionen bei 1440/390 px um Höhenvergleich, Hintergrundfarbe und Innenabstände der Adressflächen ergänzt. Bedienung siehe Kapitel 26. Noch nicht produktiv bereitgestellt.

## 28.09.2026 – Relations-Accordion mit UIkit-Chevrons

Die Relationsköpfe in der SPOT-Bausteinbearbeitung öffnen und schließen ihren Inhalt als Accordion. Statt sichtbarer Auf-/Zuklappen-Texte zeigen sie `chevron-right` beziehungsweise `chevron-down`. Tastaturbedienung, Screenreader-Beschriftung und Verknüpfung mit den Inhaltsbereichen sind vorhanden. Nur die erste Relation startet geöffnet; neue/duplizierte Relationen und ungültige Felder öffnen weiterhin automatisch. PDF-Auswahl und Relationsaktionen bleiben separat bedienbar. `offer-relation-collapse.js` (Version 6), `.css` (Version 8) und `app/Views/offers/block-edit.php` gemeinsam bereitstellen; keine Migration. Beide Browserregressionen für Accordion und PDF-Seitenumbruch bei 1440/390 px bestanden, einschließlich Icons, Kopfklick, Enter/Leertaste, Startzustand, Duplizieren, Validierung und Speichern. Darstellung visuell und Syntax geprüft. Noch nicht produktiv bereitgestellt.

## 28.09.2026 – PDF-Seitenumbruch im Relationskopf

Die Auswahl für den PDF-Seitenumbruch steht ohne sichtbares Label zwischen „Zuklappen“/„Aufklappen“ und „Duplizieren“. Tooltip und Screenreader-Name bleiben erhalten. Die Auswahl bleibt zugeklappt bedienbar; die bisherige graue Fußzeile entfällt. Gilt auch für neue und duplizierte FTL-/LTL-Relationen. `offers/spot/relation-page-break.php`, `offers/block-edit.php` und `offer-relation-collapse.js`/`.css` gemeinsam bereitstellen (JS-Version 5, CSS-Version 7); keine Migration. Browserregression bei 1440/390 px für Position, Bedienung bei zugeklappter Relation, neue/duplizierte Relationen und Speichern sowie Syntaxprüfungen bestanden. Bedienung siehe Kapitel 26. Noch nicht produktiv bereitgestellt.

## 28.09.2026 – Nur erste Relation beim Öffnen aufgeklappt

Die SPOT-Bausteinbearbeitung öffnet beim Laden nur die erste Relation in der angezeigten Reihenfolge und klappt alle weiteren zu, auch bei gemischten LTL-/FTL-Bausteinen. Der Schließen-Button heißt „Zuklappen“. Neue und duplizierte Relationen sowie ungültige Formularfelder öffnen sich weiterhin automatisch. `public/assets/admin/offer-relation-collapse.js` und `app/Views/offers/block-edit.php` (JavaScript-Version 4) gemeinsam bereitstellen; keine Migration. Browserregression bei 1440/390 px für FTL-, LTL-, gemischte und leere Bausteine, Neuladen, Duplizieren, Hinzufügen, Formularvalidierung und Speichern sowie Syntaxprüfungen bestanden. Bedienung siehe Kapitel 26. Noch nicht produktiv bereitgestellt.

## 28.09.2026 – PDF-Seitenumbruch als durchgehende Fußzeile

Die hellgraue Fläche für „Seitenumbruch im PDF“ reicht über die gesamte Breite bis an den unteren Rand der SPOT-Relationskarte. Das Auswahlfeld bleibt kompakt. Gilt für bestehende, neue und duplizierte FTL-/LTL-Relationen auf Desktop und Mobilgeräten. `public/assets/admin/offer-relation-collapse.css` und `app/Views/offers/block-edit.php` (CSS-Version 6) gemeinsam bereitstellen; keine Migration. Browserregression bei 1440/390 px für bündige Seiten-/Unterkanten, neue und duplizierte Relationen sowie Speichern bestanden. Noch nicht produktiv bereitgestellt.

## 28.09.2026 – Kompakte Relationsaktionen

Die SPOT-Bausteinbearbeitung zeigt Entfernen als Papierkorb-Icon und Duplizieren nur als Kopieren-Icon, jeweils mit Tooltip und Screenreader-Beschriftung. Die Schaltfläche zum Öffnen heißt „Aufklappen“. Gilt für bestehende, neue und duplizierte FTL-/LTL-Relationen. Beide Views (`offers/block-edit.php`, `offers/spot/ftl-relation.php`) und `offer-relation-collapse.js` gemeinsam bereitstellen; JavaScript-Version erhöht, keine Migration. Browserregression bei 1440/390 px für Icon-Beschriftungen, Aufklappen, Duplizieren, Entfernen und Speichern sowie Syntaxprüfungen bestanden. Bedienung siehe Kapitel 26. Noch nicht produktiv bereitgestellt.

## 28.09.2026 – FTL-Relationskopf mit Strecke und Preis

Der FTL-Relationskopf zeigt „FTL | Relation N“ in einer Zeile, die Strecke darunter fett und anschließend den berechneten „Preis der Relation“. Die Summe aus Anzahl × Positionspreis aktualisiert sich bei Eingaben und Positionsänderungen und bleibt zugeklappt sichtbar. Neue und duplizierte Relationen verwenden dieselbe Darstellung. Beide Views (`offers/block-edit.php`, `offers/spot/ftl-relation.php`) und `offer-relation-collapse.js`/`.css` gemeinsam bereitstellen; Asset-Versionen erhöht, keine Migration. Browserregression bei 1440/390 px für Darstellung, Preisberechnung, Positionsänderungen, Duplizieren und Formularübermittlung sowie Syntaxprüfungen bestanden. Bedienung siehe Kapitel 26. Noch nicht produktiv bereitgestellt.

## 28.09.2026 – Adressbereiche ohne zusätzliche Einrückung

Im SPOT-Bausteineditor stehen „Absender / Abholstellen“ und „Empfänger / Zustellstellen“ einschließlich ihrer Adressfelder bündig zum Relationsinhalt. Seitliche Innenabstände der verschachtelten Adresskarten entfallen für bestehende, neue und duplizierte LTL-/FTL-Relationen. `public/assets/admin/offer-relation-collapse.css` und `app/Views/offers/block-edit.php` (CSS-Version erhöht) gemeinsam bereitstellen; keine Migration. Noch nicht produktiv bereitgestellt.

## 28.09.2026 – PDF-Seitenumbruch hellgrau hinterlegt

Der kompakte Bereich „Seitenumbruch im PDF“ am Ende der SPOT-Relationen erhält einen hellgrauen Hintergrund mit Innenabstand und abgerundeten Ecken. Gilt auch für neue und duplizierte Relationen auf Desktop und Mobilgeräten. `public/assets/admin/offer-relation-collapse.css` und `app/Views/offers/block-edit.php` (CSS-Version erhöht) gemeinsam bereitstellen; keine Migration. Browserregression bei 1440/390 px bestanden. Noch nicht produktiv bereitgestellt.

## 28.09.2026 – Ladezeiten-Hinweise ohne Editor-JSON

Die ergänzenden Lade-/Entladehinweise werden im Angebotsformular vor der Anzeige aus Editor.js-Daten in lesbaren Text umgewandelt. Gilt für Haupt- und Zusatzadressen sowie initiales Laden und Adresssuche; einfache Texte bleiben erhalten. Regression mit dem gemeldeten JSON-Beispiel, formatierten Absätzen, Listen und leerem Editor ergänzt. `app/Services/OfferAddressScheduleService.php` bereitstellen; keine Migration oder Änderung gespeicherter Daten. Noch nicht produktiv bereitgestellt.

## 28.09.2026 – Freitext zu Ladezeiten an Kundenadressen

Hauptadresse und Zusatzadressen erhalten „Ladezeiten – ergänzende Hinweise“. Der mehrzeilige Text wird zusätzlich zu den Wochenzeitfenstern im Hinweis zur gewählten Empfängeradresse bei der Angebotserstellung angezeigt, auch ohne feste Zeitfenster. Migration `351_customer_address_loading_note.sql` ergänzt `default_loading_note` als nullable TEXT in `customers` und `customer_addresses`; die bestehende Schema-Nachrüstung berücksichtigt beide Spalten ebenfalls. Services und Views gemeinsam bereitstellen. PHP-Regressionen für Hinweise, Adresszuordnung, Altschema und sichere Formularausgabe sowie Browserregression bei 1440/390 px bestanden; PHP-Syntax und Klassenimporte geprüft. Bedienung und Bereitstellung siehe Kapitel 26. Noch nicht produktiv bereitgestellt.

## 28.09.2026 – Globaler Innenabstand für Hinweisfelder

UIkit-Hinweisfelder erhalten zentral über `--w-alert-padding` in `public/assets/admin/admin-pro.css` 16 px Innenabstand auf allen Seiten, einschließlich der Lade- und Entladezeiten im Angebotsformular. Gilt auch für Varianten ohne UIkit-Initialisierung auf Desktop und Mobilgeräten. CSS bereitstellen; das Adminlayout versioniert die Datei automatisch. Designregeln und Kapitel 26 ergänzt; keine Migration. Noch nicht produktiv bereitgestellt.

## 28.09.2026 – Eigener Einstellungspunkt für Angebots-Ablehnungsgründe

„Ablehnungsgründe“ unter Grundeinstellungen ergänzt: Anlegen, Umbenennen, Sortieren und Aktivieren/Deaktivieren über den bestehenden Katalog. Übersicht und Desktop-/Mobilmenü verwenden den gemeinsamen Navigationseintrag. Die bisherige Pflege unter „Angebotsstati“ bleibt bestehen und nutzt dieselben Formularfelder. Angebotsstatus und historische Ablehnungsangaben werden durch die neue Seite nicht verändert. Berechtigung `offers.templates`, CSRF-Prüfung und bestehende Schema-Voraussetzungen bleiben erhalten. Keine neue Migration; Bedienung und Bereitstellung siehe Kapitel 26. Noch nicht produktiv bereitgestellt.

## 28.09.2026 – Hinweis bei fehlenden Adresszeiten

Das Angebotsformular zeigt für gewählte Haupt- und Zusatzadressen ohne Zeiten einen ausdrücklichen Hinweis. Während der Adressabfrage, bei Ladefehlern und ohne Kunden bleibt dieser ausgeblendet. Browserregression für Adresswechsel und leere Haupt-/Zusatzadressen ergänzt. View und `public/assets/admin/offer-create-livesearch.js` gemeinsam bereitstellen (Asset-Version erhöht); keine Migration. Bedienung siehe Kapitel 26. Noch nicht produktiv bereitgestellt.

## 28.09.2026 – Beschriftung der Adresszeiten präzisiert

Im Angebotsformular lautet die Überschrift nun „Lade- & Entladezeiten der gewählten Adresse“. Reine Textänderung in `app/Views/offers/form.php`; noch nicht produktiv bereitgestellt.

## 28.09.2026 – PDF-Seitenumbruch kompakt am Relationsende

Die Auswahl „Seitenumbruch im PDF“ steht bei Stückgut/LTL und FTL hinter den Positionen und deren Hinzufügen-Button, mit begrenzter Breite und kleiner Darstellung. Gilt auch für neue und duplizierte Relationen. Views und `offer-relation-collapse.css` gemeinsam bereitstellen; keine Migration. Bedienung siehe Kapitel 26. PHP-Syntax, PDF-Regression und Browserregression bei 1440/390 px für Position, Breite, Duplizieren und Speichern bestanden. Noch nicht produktiv bereitgestellt.

## 28.09.2026 – Bereich bei fehlender Auftragsmail im PDF erhalten

Auftragskontakte ohne Abteilungsmail zeigen die Bereichs-/Abteilungsbezeichnung neben dem bisherigen Ersatztext. Die Prüfung erfolgt je Abteilung, sodass vorhandene Auftragsmails anderer Abteilungen den Hinweis nicht mehr unterdrücken. Bestehende individuelle Ersatztexte bleiben erhalten; kein QR-Platzhalter für fehlende Mail. Regressionen für fehlende, inaktive, leere und gemischte Auftragsmails erweitert. Keine Migration; Bedienung siehe Kapitel 26.

## 28.09.2026 – Einspaltige Detailansicht ohne durchscheinende Übersicht

Die gemeinsame Detailansicht erhält im Overlay-Modus einen deckenden Hintergrund. Die darunterliegende Übersicht wird währenddessen ausgeblendet und ihr Scrollen gesperrt. Schließen und Rückkehr zur Zweispaltenansicht stellen die Übersicht wieder her. Reine CSS-Korrektur in `public/assets/admin/offer-pane.css`; keine Migration. Browserregression für Größenwechsel, Eingabeerhalt, Wiederherstellung nach Neuladen und Schließen sowie die bestehenden Tests für Detailnavigation und Rückkehr zur Übersicht bestanden. Noch nicht produktiv bereitgestellt. Bereitstellung und Bedienung siehe Kapitel 26.

## 28.09.2026 – Lade- und Entladezeiten bei der Angebotsadresse

Das Angebotsformular zeigt unter der Empfängeradresse die gespeicherten Zeitfenster je Werktag: Kundenzeiten für die Hauptadresse, eigene Zeiten für die gewählte Zusatzadresse. Ohne eigene Zeiten bleibt der Hinweis leer; kein Rückgriff auf die Hauptadresse bei gewählter Niederlassung. Kundenwechsel und Entfernen löschen alte Hinweise sofort; verspätete Suchantworten werden verworfen. Gemeinsamer lesender Service für Formular und bestehende Adresssuche einschließlich Mandantenpfad. Keine Migration und keine Erweiterung der zulässigen Adressauswahl. PHP-Regressionen und Browserregression bei 1440/390 px bestanden. Noch nicht produktiv bereitgestellt; Dateien und Bedienung siehe Kapitel 26.

## 28.09.2026 – Vorige Angebotsversionen öffnen

## 28.09.2026 – Angebotsbausteine in der rechten Detailspalte

- Frachtkostenerfassung mit Angebots- und Baustein-ID in die vorhandene Detailnavigation aufgenommen; allgemeine Bausteineinstellungen verwenden weiterhin denselben Mechanismus.
- Direkte Baustein- und Frachtseitenaufrufe zeigen bei ausreichender Breite das Angebot links und den Editor rechts. Neuladen stellt die Detailseite einschließlich Parametern und Sprungmarken wieder her.
- Schmale Fenster und gesperrter Sitzungsspeicher behalten die eigenständige Seite; „In neuem Tab öffnen“ bleibt ausdrücklich als vollständige Ansicht verfügbar. Keine Migration oder Berechtigungsänderung.
- Browserregressionen für Maus/Tastatur, Direktaufrufe, Wiederherstellung, Rücknavigation, vollständige Ansicht und ungültige bzw. Download-/Aktions-URLs erweitert.


Unter „Bearbeitung & Freigabe“ öffnet „Die vorigen Angebote zeigen“ eine Liste früherer und späterer sichtbarer Versionen derselben Angebotsfamilie. Auswahl öffnet die jeweilige Angebotsansicht; ohne weitere Versionen wird der Button ausgeblendet. Lesender Service und eigene Teilansicht, keine neue Route oder Migration. Regression für Versionsreihenfolge, Familien-/Mandantengrenze, Papierkorb, Links und sichere Textausgabe. Bereitstellung siehe Kapitel 26; noch nicht produktiv bereitgestellt.

## 28.09.2026 – PDF-Seitenumbrüche je SPOT-Relation

Stückgut-/LTL- und FTL-Relationen erhalten eine gespeicherte Auswahl für Seitenumbrüche vor, nach oder auf beiden Seiten. Die Einstellung gilt für die gesamte Relation mit allen Positionen, bleibt beim Duplizieren erhalten und verwendet die bestehende segmentierte PDF-Ausgabe. Benachbarte Nach-/Vor-Umbrüche werden zusammengefasst; der Relationskopf wird auf der neuen Seite wieder ausgegeben. Kein Umbau des Frontcontrollers, keine Migration, keine Änderung bestehender Angebotswerte. Bereitstellungsdateien und Bedienung in Kapitel 26. Regression prüft JSON-Rundlauf, alle Modi für Stückgut/LTL/FTL, mehrere Positionen, Kopf-Wiederholung und echte mPDF-Seitenzahlen. PHP-Regressionen und Browserprüfung bei 1440/390 px für Auswahl, Duplizieren, Zuklappen und Formularübermittlung bestanden; PDF-Sichtprüfung abgeschlossen. Produktivbereitstellung noch ausstehend.

## 28.09.2026 – Fehlende Frachtmatrix in Angebot 577 nachgetragen

Produktive Einzelfallkorrektur über phpMyAdmin: Matrixkopf und 117 gespeicherte Preiswerte aus Angebot 378/Baustein 4577 nach Angebot 577/Baustein 8226 kopiert. Transaktion mit Vorbedingungen und vollständiger Anzahlprüfung; anschließend 117 identische Datensätze und die sichtbare Matrix mit 13 Zeilen × 9 Zonen bestätigt. Ursprungsangebot unverändert; kein Neuimport aktueller Tarife, kein PDF-Versand. Details in Kapitel 26. Diese Datenkorrektur ersetzt nicht die Bereitstellung der bereits vorbereiteten Kopierkorrektur.

## 28.09.2026 – Relationen im Angebotsbaustein zuklappen

LTL-/Stückgut- und FTL-Relationen in der SPOT-Bausteinbearbeitung lassen sich einzeln zu- und aufklappen. Nummer, Strecke und Relationsaktionen bleiben sichtbar. Eingaben werden auch zugeklappt gespeichert; neue und duplizierte Relationen starten geöffnet. Ungültige Formularfelder öffnen ihre Relation für die Browservalidierung. Der Klappzustand gilt für die aktuelle Seitenansicht und verändert keinen Bearbeitungsstatus. `app/Views/offers/block-edit.php` und beide Assets `offer-relation-collapse.js`/`.css` gemeinsam bereitstellen; keine Migration. Browserregression für Desktop/Mobil, Tastatur, Duplizieren, Validierung und Speicherung ergänzt.

## 28.09.2026 – Frachtmatrizen bei neuen Angebotsversionen erhalten

Der bisherige Angebotsablauf kopiert bei „Neue Version anlegen“ und „Duplizieren“ jetzt auch gespeicherte Fracht-Tarifzeilen, Matrizen, Matrixzeilen, Zellen und Preisaufschläge. Angebotsinterne Verweise zeigen auf die neuen Datensätze; gespeicherte Preise bleiben unabhängig vom aktuellen Tarifkatalog erhalten. Die Übernahme läuft in der bestehenden Kopiertransaktion und bricht bei fremden Referenzen vollständig ab. `OfferCloneService.php` und den neuen `OfferFreightCloneService.php` gemeinsam bereitstellen; keine Migration. Bereits unvollständig angelegte Versionen werden nicht automatisch nachgefüllt. Vorgehen in Kapitel 26; Regressionen für Folgeversionen, Duplikate, Preis-Isolation und Rollback ergänzt.

## 25.09.2026 – Freigegebene Ausschreibungsunterlagen als Paket

Downloadlink an der aktuellen genehmigten Freigaberunde ergänzt. Vor Ausgabe werden Mandant, Runde, Leserechte, fachlicher Stand, gespeichertes Dokumentmanifest und Dateiintegrität erneut geprüft. ZIP enthält nur die finalen Dokumente; bestehende Größen-/Dateigrenzen gelten. ZIP-Service unterstützt hierfür die Transaktion des aufrufenden Freigabeservices, ohne sie selbst abzuschließen. Datenbank- und Mehrbenutzer-HTTP-Regressionen ergänzt. Keine neue Migration, externe Zustellung, Statusänderung oder Produktivbereitstellung; Betriebshinweise in Kapitel 29.

## 25.09.2026 – Fokusbereich auf der Design-Musterseite ergänzt

`/system/settings/design-patterns` zeigt den globalen hellblauen Fokusbereich jetzt als eigenen Abschnitt mit Sprunglink, dem Beispiel „Enthaltene Leistung“ und verbindlichen Verwendungshinweisen. Die bestehende globale Komponente wird ohne eigene Stilvariante verwendet. View bereitstellen; keine Migration. Browserregression prüft den tatsächlich gerenderten Abschnitt, Navigation, Farben, Tastaturfokus und die Darstellung bei 390 bis 1920 px.

## 25.09.2026 – Lead-Überblick als Aktionsfläche

„Lead im Überblick“ auf der Lead-Detailseite verwendet die gemeinsame dunkle Aktionsfläche statt des hellblauen Fokusbereichs. Aktionen, Berechtigungen und Inhalte bleiben erhalten. `app/Admin/lead_detail_view.php` und `public/assets/admin/lead-detail-design-system.css` gemeinsam bereitstellen; keine Migration. Browserregression prüft Aktionshintergrund, helle Texte und Umbruch auf Desktop und Mobilgeräten.

## 25.09.2026 – Globaler Fokusbereich als hellblaue Inhaltsfläche

`wc-focus-surface` verwendet jetzt das Hellblau und den Randakzent der Datensatzmarkierungen mit dunkler Schrift, verstärktem linkem Rand und ohne Verlauf oder Flächenschatten. Der fachliche Inhalt ist damit von den weiterhin dunklen Aktionsflächen unterscheidbar. Gilt gemeinsam für enthaltene Leistungen, Lead-Überblicke und Newsletter-Status. Lead-spezifische Textfarben sind angepasst; Designregeln und Musterseite aktualisiert. Designsystem-CSS, `admin/leads.css` und Designsystem-View gemeinsam bereitstellen, Browserseiten neu laden; keine Migration oder Änderung der Funktionen. Browserprüfungen sichern Farben, Kontrast, Token-Vererbung und responsive Darstellung.

## 25.09.2026 – Enthaltene Leistung als Fokusbereich

Im Laufzeiten-Baustein werden Auswahl und Beschreibung der enthaltenen Leistung mit der vorhandenen globalen `wc-focus-surface` hervorgehoben. Keine eigenen Farben oder verschachtelten Vorschaukarten. Filter, zulässige Leistungen, Auswahl und Speicherung bleiben unverändert. View `offers/service-options/transit-form.php` bereitstellen und Seite neu laden; keine Migration. Renderer- und Browserregression sichern Struktur, Kontrast und mobile Darstellung ab.

## 25.09.2026 – Deaktivierte Formularfelder beruhigt

Deaktivierte Eingaben verwenden im gemeinsamen Designsystem eine dezente graue Fläche, einen feinen Rahmen und gut lesbare Schrift ohne zusätzliche Transparenz. Deaktivierte Auswahlfelder zeigen keine Dropdown-Pfeile mehr; die Länder-Livesuche blendet im deaktivierten Zustand das Suchsymbol aus. Damit entfällt auch das gekachelte Pfeilmuster der Leistungsfilter. `public/assets/design-system/wc-design-system.css` bereitstellen und Seiten neu laden; keine Migration. Browserregression prüft Darstellung, Feldsperre und erneute Aktivierung auf Desktop und Mobilgeräten.

## 25.09.2026 – Funktionsleiste in den Texteditor integriert

Die Variablenleiste schließt bündig mit dem Editorrahmen ab und verwendet die gemeinsamen Flächen- und Rahmenfarben. Die kompakte Variablen-Schaltfläche erhält einen grünen Aktivzustand; Blockwerkzeuge bleiben innerhalb der Editorfläche. Variablenauswahl und Textverarbeitung bleiben unverändert. `public/assets/admin/editor-variables.css` bereitstellen und offene Seiten neu laden; keine Migration. Browserregression prüft Desktop-/Mobilgeometrie, Blockmenü und Variableneinfügen einschließlich Rückgängig.

## 25.09.2026 – Hauptadresse für Abholung und Lieferung auswählbar

Die Kundenadress-Livesuche im Destinationen-Baustein berücksichtigt jetzt auch die Hauptadresse des ausgewählten Angebotskunden. Zuvor blieb die Trefferliste bei Kunden ohne zusätzliche Adressen leer. Bestehende Zusatzadressfilter, Zugriffsrechte und frei bearbeitbare Adress-Snapshots bleiben erhalten. Suchlogik in `CustomerAddressSearchService` ausgelagert; Controller, Service und Adressformular gemeinsam bereitstellen. Keine Migration. Service-Regressionen prüfen Hauptadresssuche, Kundenbegrenzung und Ausschlüsse; Browserregression prüft die Übernahme beider Adressseiten mit synthetischer Hauptadress-ID. Ablauf und Bereitstellung in Kapitel 26 dokumentiert.

## 25.09.2026 – Formularfelder der Frachtmatrix ausgerichtet

In der Bausteinbearbeitung sind Land, Zonenmodell, Lademittel und Gewicht / Matrix oben bündig ausgerichtet. Der Hinweis unter Land verschiebt die übrigen Felder nicht mehr. View bereitstellen und Seite neu laden; keine Migration. Browserregression prüft die Ausrichtung mit Länder-Livesuche auf Desktop sowie die gestapelte Darstellung auf Mobilgeräten.

## 25.09.2026 – Frachtseite als Schritt nach der Frachtkosten-Tabelle

Weiter-Aktionen in Frachtmatrix-Bausteinen öffnen zuerst die bausteinbezogene Frachtseite. Dort führt „Speichern und weiter“ nach dem Speichern zum nächsten aktiven Baustein oder am Ende zur Angebotsübersicht; ohne Matrix steht ein Weiter-Link bereit. Bestehende Speichern-/Schließen-Aktionen bleiben erhalten. Navigationsservice, betroffene Controller, Speicherservices und Views gemeinsam bereitstellen; keine Migration. Regressionen für Ziele, letzten Baustein, Matrixspeicherung und Angebots-/Bausteinbegrenzung ergänzt. Ablauf in Kapitel 26 dokumentiert.

## 25.09.2026 – Hinweisblock zu dynamischen Kundendaten entfernt

In der Bausteinbearbeitung entfällt der Hinweis „Dynamische Kundendaten“ samt Erklärungstext. Stammdatenvorschau, Kundenstamm-Bearbeitung und dynamische Datenübernahme bleiben erhalten. View bereitstellen, Seite neu laden; keine Migration. Bestehende Strukturregression angepasst.

## 25.09.2026 – Vollständige Variablenauswahl im Kooperationsvorschlag

Der Textvorschlag zur Kooperationsvereinbarung bietet alle Variablen des einleitenden Standardtexts einschließlich eigener aktiver Variablen sowie der bisherigen drei Platzhalter. Gemeinsamer Katalog statt separater eingeschränkter Auswahl; bestehende PDF-Auflösung bleibt erhalten. Service und Bausteinverwaltungs-View bereitstellen, offene Editoren neu laden; keine Migration. Katalogregression prüft Vollständigkeit, Metadaten, Altvariablen, Duplikate und inaktive Variablen. Betriebshinweise in Kapitel 04 ergänzt.

## 25.09.2026 – Bausteinkopf als globale Aktionsfläche

Der obere Bereich mit Bausteintitel (z. B. „Einleitung“) und Aktionen verwendet die globale Detailseiten-Aktionsfläche aus dem Designkatalog einschließlich gemeinsamem Hintergrundverlauf. View bereitstellen und Bearbeitungsseiten neu laden; keine Migration. Browserregression prüft Verlauf, Titelkontrast, mobile Umbrüche und bestehende Aktionen.

## 25.09.2026 – Texthilfen aus allen Angebotsbausteinen entfernt

Der Bereich „Texthilfen & Variablen“ mit Mustertext-Auswahl und Variablenübersicht entfällt in der gemeinsamen Bausteinbearbeitung für alle Bausteintypen. Variablen bleiben direkt über die Editor-Werkzeugleiste verfügbar. View bereitstellen und offene Bearbeitungsseiten neu laden; keine Migration. Layout- und Browserregression entsprechend angepasst.

## 25.09.2026 – Geladene Einleitung vor automatischem Überschreiben geschützt

Beim ausdrücklichen Laden des Bausteinstandards wird für Einleitungsbausteine die aktuelle Angebotsart im neuen Snapshot festgehalten. Damit ersetzt die automatische Einleitung den gerade geladenen Inhalt beim Redirect oder späteren Öffnen nicht erneut. Ein tatsächlicher Wechsel zwischen Standard- und Tagespreisangebot übernimmt weiterhin die zugehörige automatische Einleitung. Regression reproduziert Laden und wiederholte Seitenpflege für beide Angebotsarten sowie den anschließenden Profilwechsel. `OfferBlockTemplateService.php` bereitstellen; keine Migration. Bereits überschriebene Inhalte anschließend über „Bausteinstandard laden“ erneut übernehmen.

## 25.09.2026 – Bausteinstandard direkt laden

Der Button „Bausteinstandard laden“ ist in der Bausteinbearbeitung direkt in der oberen Aktionsleiste sichtbar, statt im eingeklappten Bereich „Bausteinvorlage“. Bestehender POST-Ablauf mit CSRF-Schutz und Rückfrage vor dem Ersetzen bleibt erhalten. View bereitstellen und geöffnete Bearbeitungsseiten neu laden; keine Migration. Browserregression für Desktop/Mobil sowie Abbrechen und bestätigtes Laden ergänzt.

## 24.09.2026 – Ausschreibungsfreigaben im persönlichen Schreibtisch

„Heute dran“ um persönlich zugewiesene offene Ausschreibungsfreigaben ergänzt. Eigene Gruppe mit Regel, Einreichfrist und direktem Prüfzugang; bestehende Gruppen bleiben erhalten. Aktuelle Mandanten-/Dokument-/Freigaberechte gelten auch für diese Hinweise. Maximal 20 Einträge, weitere unter „Meine Freigaben“. Beim erneuten Abruf entfallen abgeschlossene oder nicht mehr berechtigte Entscheidungen. Datenbank-, Mehrbenutzer-API- und responsive Frontendtests ergänzt. Betriebshinweise in Kapiteln 29 und 33; keine Migration, externe Nachricht oder Produktivbereitstellung.

## 24.09.2026 – Einstellungsmenü entspricht der Einstellungsübersicht

Die Übersicht `/system/settings/offers` ist verbindliche Referenz für Desktop- und Mobilmenü. Gemeinsame Menüview zeigt alle Katalogeinträge einschließlich Logout; mobil sind die vollständigen Einstellungsgruppen erreichbar. Einträge, Ziele, Bezeichnungen und Reihenfolge bleiben aus dem bestehenden Katalog und der Mandantenaufbereitung abgeleitet. Globale Regel in AGENTS.md und Regression für beide Menüvarianten ergänzt. Layout und neue Menüview gemeinsam bereitstellen; keine Migration.

## 24.09.2026 – Persönliche Übersicht offener Ausschreibungsfreigaben

„Meine Freigaben“ in Ausschreibungsübersicht und Freigabeseite ergänzt. Eigene offene Entscheidungen mit aktueller Berechtigung, Suche nach Ausschreibung/Unternehmen und Seitennavigation. Abgegebene Entscheidungen, abgeschlossene Runden und entzogene Rechte entfernen die Einträge aus Liste und Trefferzahl. Eigener Service, Controller und View mit deklarativer geschützter GET-Route. Datenbank-, Routen- und Mehrbenutzer-Browsertests ergänzt; Betriebshinweise in Kapitel 29. Keine neue Migration, Produktivbereitstellung oder externe Nachricht.

## 24.09.2026 – Außendienstvariablen vervollständigt

Außendienst – Name, Funktion, Anrede, Nachname und Vorname im zentralen Variablenverzeichnis und den passenden Editor-Auswahlen ergänzt. Anrede, Nachname und Vorname werden in Angebotstexten und Angebots-Mails aus dem zugeordneten Kontakt aufgelöst, einschließlich einfacher/doppelter Klammern und bestehendem Innendienst-Fallback. Regressionen prüfen Werte, ausgeblendete Kontaktbausteine, Fallback und Kataloge. Keine Migration; Betriebshinweise in Kapitel 04.

## 24.09.2026 – Zugang zur Angebotsstruktur wiederhergestellt

Fehlenden Eintrag „Angebotsstruktur“ unter Einstellungen → Grundeinstellungen im gemeinsamen Navigationskatalog wiederhergestellt. Damit ist der bestehende Zugang wieder in Einstellungsübersicht und Einstellungsmenü enthalten. Route, Berechtigungen und Strukturverwaltung bleiben unverändert. Regression prüft den Eintrag bei ein- und ausgeschalteter Mandantenverwaltung. Keine Migration; Navigationskatalog bereitstellen und Seite neu laden. Bestandsschutz und Beschränkung auf ausdrücklich beauftragte Änderungen in AGENTS.md festgehalten.

## 24.09.2026 – Kunden-Adressauswahl im Destinationen-Baustein vereinheitlicht

Abhol- und Lieferadresse verwenden die gemeinsame Livesuche mit Firmenkürzel, Adressdetails, Auswahlmarkierung, Entfernen-Funktion und Tastaturbedienung. Der bestehende Suchendpunkt samt Kundenfilter und ausgeschlossenen Adresstypen bleibt erhalten. Entfernen oder manuelles Bearbeiten löst die Auswahlmarkierung, ohne Adressfelder zu löschen; unbestätigte Suchtexte verhindern das Speichern manueller Adressen nicht. View und Frontend-Assets gemeinsam bereitstellen, offene Bearbeitungsseiten neu laden; keine Migration. PHP-Renderer- und Browserregressionen ergänzt.

## 24.09.2026 – Variablen direkt aus der Editor-Werkzeugleiste einfügen

Gemeinsamer Button „{ } Variablen“ für unterstützte Jodit- und Editor.js-Felder ergänzt. Suchbarer, gruppierter Dialog mit Bezeichnungen, Platzhaltern und Erklärungen; Einfügen an der Cursorposition, Ersetzen markierten Texts und Tastaturbedienung. Feldbezogene Kataloge verhindern unpassende Variablen; Newsletter ergänzen aktuelle Empfängerfelder und Signaturvariablen. Mail-/Vorlagen-, Angebots-, Brief- und Signaturansichten angebunden. Bestehende Auflösung und Speicherformate bleiben erhalten. PHP-Katalog-/Mailregressionen und Browserprüfungen mit beiden Editor-Bibliotheken ergänzt. Service, Views und Assets gemeinsam bereitstellen; offene Seiten neu laden, keine Migration. Betriebshinweise in Kapitel 04.

## 24.09.2026 – Angebotsstatusfarben einstellbar

„Warte auf Freigabe“ und „Heruntergeladen“ verwenden standardmäßig Orange beziehungsweise Blau. Farbauswahl je Status unter Einstellungen → Angebotsstati ergänzt; automatische kontrastreiche Schriftfarbe und validierte Hexwerte. Gemeinsame Darstellung für Angebotslisten, Papierkorb, Kundenansicht und Dashboard. Speicherung in `offer_settings` ohne Migration. Betriebshinweise in Kapitel 26; Regressionen für Speicherung, Standardfarben, ungültige Werte und bestehende Tooltips.

## 24.09.2026 – Kundenmail einem Angebot zuordnen

Optionale Angebots-Livesuche im Formular „Mail an Kunde“ ergänzt. Der gespeicherte Angebotsbezug bleibt beim Wiederöffnen und Versand erhalten, lässt sich entfernen und wird beim Kundenwechsel zurückgesetzt. Bestehende kundenbezogene Auswahl und Mandantenleseregeln werden verwendet; fremde oder fehlende Angebote werden beim Speichern abgewiesen. Regressionen für Vorbelegung, Entwurfsbestand, Entfernen und Kundenzuordnung ergänzt. Betriebshinweise in Kapitel 04; keine Migration.

## 24.09.2026 – Trennlinie unter Treibstoffstaffel-Überschriften

Treibstoffzuschläge zeigen im PDF eine dünne durchgehende Linie unter den Staffelüberschriften (z. B. Dieselpreise, von, bis, Aufschlag). Die Linie liegt für mPDF simpleTables an der Überschriftentabelle; Kopf und Daten verwenden übereinstimmende Spaltenbreiten. Bestehende und mandantenbezogene PDF-Ausgabe angepasst, andere Tabellen bleiben unverändert. Renderer, gemeinsame Tabellenview und Mandantenadapter gemeinsam bereitstellen; bestehende PDFs neu erzeugen. Beide Ausgabewege durch Regressionstests und ein gerendertes Test-PDF geprüft.

## 24.09.2026 – Tourlinien auch im PDF darstellen

Der Rahmen um Lade-/Entladestellen entfällt. Startpunkt, Lade-/Entladestellen und Endpunkt erhalten jeweils links eine dünne vertikale Linie. Die Linie unter Abrechnung, Leistungsmerkmale und Tarif liegt an einer eigenen Überschriftentabelle, damit sie auch im produktiven mPDF-Modus simpleTables sichtbar ist. Spaltenbreiten und Textausrichtung bleiben aufeinander abgestimmt. Gemeinsame Ausgabeview bereitstellen und bestehende PDFs neu erzeugen; keine Migration. Regressionstest und visuelle PDF-Prüfung mit simpleTables durchgeführt.

## 24.09.2026 – Tour-Abrechnung: Spaltenüberschriften ausrichten

Abrechnung und Leistungsmerkmale sind linksbündig, Tarif rechtsbündig zu den jeweiligen Inhalten ausgerichtet. Unter der gemeinsamen Überschriftenzeile verläuft eine dünne durchgehende Linie. Gemeinsame Angebots-/PDF-View aktualisiert und Darstellungsvorgaben durch Regressionstest abgesichert; bestehende PDFs bei Bedarf neu erzeugen.

## 24.09.2026 – Start vor und Ende nach den Tourdaten

In der Tourerfassung steht der Startpunkt vor den Tourdaten und der Endpunkt direkt nach dem Block der Lade- und Entladestellen, vor Leistungsmerkmalen, Tarif und weiteren Angaben. Angebots-, Text- und PDF-Ausgabe verwenden dieselbe Reihenfolge. Views und Tour-Renderer gemeinsam bereitstellen; offene Erfassungen neu laden und bestehende PDFs bei Bedarf neu erzeugen. Keine Datenmigration. Regressionstests sichern die Reihenfolge für gespeicherte und neue Touren sowie die Ausgabe.

## 24.09.2026 – Freigabeverlauf an Ausschreibungen

Aktuelle und frühere Freigaberunden aufklappbar unter „Freigabe“ ergänzt: jeweilige Regel, Ergebnis, Anfordernder, Prüfer, Begründungen sowie Beginn-, Abschluss- und Entscheidungszeitpunkte. Zehn Runden pro Seite; aktueller Mandanten-/Dokumentlesezugriff erforderlich. Eigener lesender Service und View, keine Änderung am Freigabestatus. Datenbank- und Mehrbenutzer-Browsertests prüfen Berechtigungen, Seitengrenzen, frühere Entscheidungen und Desktop/Mobil. Betriebshinweise in Kapitel 29 ergänzt. Keine neue Migration oder Produktivbereitstellung.

## 24.09.2026 – Monate in der kundenbezogenen Angebotsauswertung vergleichen

Die Zeitraumauswahl unterstützt jetzt Jänner bis Dezember für Einzelzeiträume, Monatsvergleiche und denselben Monat verschiedener Jahre. Leere Kennzahlen erklären die Beschränkung auf versendete Angebote und die getrennte Umsatzdatenbasis. Service und View gemeinsam bereitstellen; keine Migration oder neue Berechtigung. Regressionen prüfen alle Monatsgrenzen, Dezember/Jahreswechsel, Schaltjahr, ungültige Eingaben sowie Versandkohorten und Ergebniszahlen.

## 24.09.2026 – Touradressen wie FTL erfassen

Definierte Lade-/Entladeadressen einer Tour verwenden einzelne Felder für Bezeichnung/Firma, Straße, Land, PLZ und Ort. Die Abschnittsköpfe bieten Absender-/Empfängerauswahl und Hinzufügen; Länder bleiben Livesuchen mit unverändert zulässigen ISO-Werten. Kundenadressübernahme befüllt die einzelnen Felder. Straße, PLZ und Ort werden für neue strukturierte Adressen geprüft; führende PLZ-Nullen bleiben erhalten. Bereichsangaben bleiben separat möglich, beim Speichern werden inaktive Adresswerte entfernt. Alte Freitextadressen bleiben im Feld „Bisherige Adresse“ erhalten, bis strukturierte Angaben oder eine Stammdatenadresse sie ersetzen. Angebots-/PDF-Ausgabe unterstützt beide Formate. Keine Datenmigration; Tour-Service, Renderer, Views und CSS/JS gemeinsam bereitstellen und offene Bearbeitungsseiten neu laden. PHP- und Browserregressionen für strukturierte Adressen, Bestandserhalt, Auswahl, Speichern/Wiederladen und Bildschirmbreiten ergänzt.

## 24.09.2026 – Start- und Endpunkt jeder Tour

Touren erhalten zwei eigene Pflichtfelder für Startpunkt und Endpunkt (z. B. Wenzel Werndorf). Beide Orte dürfen identisch sein und werden getrennt von Lade-/Entladestellen sowie optionalem Datum/Uhrzeit gespeichert. Angebots-, Text- und PDF-Ausgabe zeigen beide Orte. Die serverseitige Speicherung und Angebotsprüfung verlangen die Angaben; bestehende Touren bleiben lesbar, zeigen fehlende Orte als „Nicht angegeben“ und müssen beim nächsten Speichern ergänzt werden. Keine automatische Vorbelegung oder Datenmigration. Tour-Service, Renderer und Views gemeinsam bereitstellen; offene Bearbeitungsseiten neu laden, bestehende PDFs bei Bedarf neu erzeugen. Regressionen für Pflichtangaben, Rundtour, Speicherung/Wiederladen, Altbestand, Escaping und Darstellung ergänzt.

## 24.09.2026 – Ausgeschriebene Ländernamen in Adressen

Gemeinsame Länderanzeige für Touren, Destinationen, Kunden- und Leadadressen, Adressauswahlen, Routen, Kalendertexte sowie Angebots- und Karten-PDFs. Beispielsweise erscheint Österreich statt AT, ohne angehängtes Kürzel. Katalogbezeichnungen bleiben berücksichtigt; unbekannte Werte bleiben sichtbar. ISO-Werte in Speicherung, Formularen, Filtern und Schnittstellen bleiben erhalten. Karten- und Routenanzeigen im Browser ebenfalls angepasst. PHP-Dateien und die aktualisierten Frontend-Assets gemeinsam bereitstellen, geöffnete Seiten neu laden und bestehende PDFs bei Bedarf neu erzeugen. Keine Migration oder neue Konfiguration.

## 24.09.2026 – Schreibtisch auch angedockt ein- und ausschalten

Das Navbar-Icon schaltet den Schreibtisch jetzt bei jeder Fensterbreite ein und aus. Schließen und Escape blenden ihn auch bei ausreichend Platz aus; die Entscheidung bleibt während des Seitenaufrufs bei Layoutänderungen erhalten. Beim nächsten Seitenaufruf gilt wieder die automatische Platzprüfung. Karten auf Wunsch dezenter gestaltet: hellgrauer Hintergrund, feine Rahmen, neutrale Typkennzeichnung und keine Schatten. Browserregressionen und Kapitel 33 angepasst; keine Migration.

## 24.09.2026 – Schreibtisch automatisch anzeigen und Karten gestalten

Der persönliche Schreibtisch bleibt bei ausreichend freiem Platz rechts neben Hauptinhalt oder geteiltem Detailbereich automatisch sichtbar. Ein Desktop-Icon in der Navbar öffnet/schließt ihn auf schmalen Ansichten und fokussiert ihn im angedockten Zustand. Angeheftete Einträge erhalten Karten mit Typ-Icon, Farbakzent und separater Aktionszeile. Browserregressionen prüfen Breitenübergänge, Navbar, dauerhaftes Andocken, Detailbereich, Sortieren und Speicherung. Kapitel 33 aktualisiert. Frontend-Assets und Navbar-View gemeinsam bereitstellen; keine Migration oder neue externe Quelle.

## 24.09.2026 – Ausschreibungsfreigaben mit mehreren Benutzern abgenommen

Lokaler Browsernachweis mit zwei normalen Benutzersitzungen für „X von X“, begründete Ablehnung, neue „1 von X“-Runde und vorzeitige Freigabe. Prüfer mit Mandanten-Leserechten und separatem Freigaberecht, sofortiger Rechteentzug, CSRF-/Benutzerbindung, veraltete Formulare und wirkungslose Wiederholung einer alten Entscheidung geprüft. Der gesamte Mehrbenutzerablauf einschließlich interner Preisabfragen und Anhänge besteht. Dokumentation in Kapitel 29 und der Ausschreibungs-Endabnahme ergänzt. Nur Test-Fixture/-Abdeckung erweitert; keine neue Migration, externe Zustellung oder Produktivbereitstellung.

## 24.09.2026 – Tourbeschreibung im PDF als lesbarer Inhalt

Die gemeinsame Tourausgabe verarbeitet Editor.js-Beschreibungen mit der vorhandenen bereinigten HTML-/Textaufbereitung. Leere Editor-Dokumente blenden die Beschreibungszeile aus; Absätze und Listen erscheinen als Inhalt statt als JSON. Bestehende Klartextbeschreibungen bleiben unterstützt. Regressionen für leere und gefüllte Editordaten, Klartext und HTML-Bereinigung ergänzt. Renderer und Tour-Ausgabeview gemeinsam bereitstellen und betroffene PDFs neu erzeugen; keine Datenmigration erforderlich.

## 24.09.2026 – Kundenadresse in gespeicherten Touren sichtbar übernehmen

Touradressfelder sind jetzt ausdrücklich Klartextfelder. Der globale Editor.js hatte sie beim erneuten Öffnen gespeicherter Touren durch einen separaten Editor ersetzt: Die Kundenadressübernahme aktualisierte nur das verdeckte Originalfeld; beim Speichern konnte der Editor den übernommenen Wert wieder überschreiben. Die gemeinsame Stopp-View schließt gespeicherte und neu hinzugefügte Touradressen von dieser Umwandlung aus. Browserregression mit den echten globalen Editor-Skripten reproduziert den Fehler vor der Korrektur und prüft danach Sichtbarkeit, Adressübernahme, Länderanzeige und gespeicherte Ausgabe. `app/Views/offers/spot/tour-stop.php` bereitstellen und bereits offene Bearbeitungsseiten neu laden; keine Migration oder Konfigurationsänderung.

## 24.09.2026 – Leistungsfilter für Touren und FTL sichtbar machen

Laufzeiten und Zusatzleistungen zeigen Empfängerland, Frachtart und Typkategorie als schreibgeschützte Auswahlfelder. Die automatische Ermittlung berücksichtigt reale LTL-/FTL-Relationen und Touren; Touren zählen als FTL, ihr eindeutiges Entladeland ersetzt einen fehlenden Destinationseintrag. Leere Standardzeilen beeinflussen den Filter nicht. Regressionen für Tour Österreich/FTL, Katalogwechsel von Zusatzleistung zu Laufzeit, gruppengetrennte Ermittlung, gemischte Relationen, Übernahme und PDF-Daten ergänzt. Betriebshinweise in Kapitel 26; keine Migration erforderlich.

## 24.09.2026 – Freigaberegel je Angebot und Ausschreibung

„1 von X“ oder „X von X“ wird am einzelnen Vorgang festgelegt. Bestehende Angebotsfreigaben regressionsgeprüft und Beschriftung/Anzeige vereinheitlicht. Ausschreibungen erhalten eine interne Freigabeoberfläche mit Prüfer-Livesuche, gespeicherten Runden, Entscheidungen/Begründungen und Bindung an finale Dokumentversionen. Aktuelle Rechte, Mandant, unveränderter Inhalt, veraltete Formulare, Wiederholungen und atomare Speicherung werden geprüft. Ablehnung öffnet den vorherigen Bearbeitungsstand; Zustimmung hält den Stand gesperrt und bewirkt keine externe Einreichung.

Lokale Migration `046_local_tenant_tender_approvals.sql`; neue konfigurierbare Berechtigung `tenders.approval` ohne automatische Rollenvergabe. Betriebshinweise in Kapitel 29, Fachnachweise in der Ausschreibungs-Endabnahme. Datenbank-, Angebotsworkflow-, Routen- und Browsertests einschließlich Desktop/Mobil bestanden. Keine Produktivbereitstellung oder externe Zustellung.

## 24.09.2026 – Tourgestaltung, Preisformat und Kundenadressübernahme

Tour-Erfassung an FTL-Karten angepasst; Kundenadresse an jeder Lade-/Entladestelle per Button übernehmbar, einschließlich Auswahl mehrerer Stammdatenadressen und Aktualisierung der Länder-Livesuche. Bestehender geschützter Adressendpunkt und zulässige Länder bleiben maßgeblich. Angebots-/PDF-Ausgabe mit FTL-Kopf, Lade-/Entladebereichen, Tarif-/Merkmalstabelle und hervorgehobenem Gesamtpreis; gemeinsame Währungsformatierung. Einzelne Touren ohne „Tour 1 ·“, mehrere weiterhin nummeriert. PHP- und Browserregression für Ausgabe, Berechnung, Adressübernahme, Speichern/Wiederladen und fünf Bildschirmbreiten erweitert. Keine Migration erforderlich.

## 24.09.2026 – Alle Angebotsbausteine rechts öffnen

Die gemeinsame Detailnavigation erkennt nun auch direkte Baustein-Bearbeitungslinks (einschließlich Mehrkosten und Mautzuschlägen). Bekannte Detailrouten funktionieren mit und ohne abschließenden Schrägstrich. Angebots- und Baustein-ID werden weiterhin geprüft; Aktionslinks bleiben normale Navigation. Browserregression für Maus, Tastatur, rechte Positionierung, Neuladen, Schließen, ungültige URLs und kleine Fenster ergänzt. `public/assets/admin/offer-pane.js` bereitstellen; keine Migration oder Konfiguration erforderlich.

## 24.09.2026 – Irreführenden Hinweis zu Frachtkosten entfernt

Den Hinweisblock „Spot-Angebotswerte“ einschließlich des Vergleichs mit der Schnell-Preisanfrage aus dem Frachtkosteneditor entfernt. Frachtkosten für LTL, FTL und Tour sind keine Tagespreise. Keine Migration oder Konfigurationsänderung erforderlich.

## 24.09.2026 – Zeitabhängige Touren im Frachtbaustein

Frachtkosten LTL/FTL (Tagespreis / `freight_spot`) um mehrere Touren mit Lade-/Entladestellen als Adresse oder Bereich ergänzt. Eigener Service, Views und Frontend-Assets für Eurotarif je angefangene Stunde, halbe Stunde oder berührtem Kalendertag; optionaler Zeitraum mit Berechnung in Europe/Vienna. ADR, B2C, Aviso, Lademitteltausch und Ladebordwand werden je Tour gespeichert und ausdrücklich ausgegeben. Vorhandene LTL-/FTL-Positionen und deren Summen bleiben getrennt.

Speicherung im bestehenden Baustein-JSON, Wiederladen, Angebotsprüfung und gemeinsame PDF-/Textausgabe angebunden. Regressionen für Rundung, Mitternacht, Zeitumstellung, Validierung, negative/positive Parameter, HTML-Escaping, JSON-Roundtrip sowie dynamische Stellen und fünf Bildschirmbreiten ergänzt. Bestehende Fracht- und FTL-Browsertests bestanden. Keine Migration oder Produktivbereitstellung.

## 24.09.2026 – Syntaxfehler im Toureneditor behoben

In `app/Views/offers/spot/tour.php` fehlte der Abschluss der Schleife für Lade- und Entladestellen. Dadurch brach der Spot-Bausteineditor bereits beim Rendern der Vorlage für neue Touren mit „unexpected end of file“ ab, auch ohne gespeicherte Touren. Schleifenabschluss ergänzt; Renderregression für leere und gespeicherte Touren sowie einmalige Tarif-/Merkmalsausgabe ergänzt (`php tests/offer_freight_tour_view_test.php`). Zur Fehlerbehebung die korrigierte View bereitstellen; keine Datenbankmigration oder Konfigurationsänderung erforderlich.

## 24.09.2026 – Tour-Erfassung im FTL-Design

Der Tour-Bereich verwendet denselben Verlaufskopf, Hinzufügen-Button mit Pluszeichen und gestrichelten Leerzustand wie FTL. Die Beschreibungstexte in den Kopfbereichen Stückgut/LTL und FTL entfallen für eine geringere Höhe. Bestehende Tour-Erfassung und Berechnung bleiben unverändert. Browserregression prüft den gemeinsamen Stil und das Ein-/Ausblenden des Leerzustands beim Hinzufügen und Entfernen. Keine Migration erforderlich.

## 24.09.2026 – Zuschläge nach hierarchischer Angebotsstruktur sortieren

Die Angebotsdarstellung berücksichtigt beim Sortieren den Hauptbereich einer Unterbereichsnummer. Zuschläge im Bereich 30/330 erscheinen dadurch vor Kontakt im Bereich 50. Die Sortierzuordnung bleibt erhalten, obwohl Mehrkosten/Zuschläge im Dokument eigenständige Hauptpunkte sind. Gemeinsame Logik für Angebotsansicht und PDF; Regression für FTL mit nachträglicher Maut, ausgewählten/nicht ausgewählten Mehrkosten und umsortiertem Hauptbereich ergänzt. Vorlagenauswahl und bestehende Angebotsdaten werden durch diese Codeänderung nicht geändert. Keine Migration; beide Strukturservices gemeinsam bereitstellen.

## 24.09.2026 – Angebotsübersicht links beim Rückweg aus Bausteindetails

„Zurück zur Übersicht“ aus einem links geöffneten Bausteineditor lädt die Angebotsübersicht im Hauptbereich. Bei ausreichender Bildschirmbreite wird der gespeicherte Baustein rechts geöffnet; auf kleinen Bildschirmen bleibt die normale Seitennavigation erhalten. Die einmalige Übergabe erfolgt im aktuellen Browser-Tab, wird auf Angebotsbezug und lokale URLs geprüft und benötigt keine Migration oder Konfiguration. Browserregression für Maus, Tastatur, Neuladen, Schließen und nicht verfügbaren Browserspeicher ergänzt.

## 24.09.2026 – Leadfilter umbrechen nach verfügbarer Breite

Die Leadübersicht verwendet für ihre Filter einen eigenen Containerumbruch (vier, zwei oder eine Spalte). Die globale Einspaltenregel erzeugt damit keine implizite zweite Spalte mehr durch übergreifende Felder. CSS-Version erhöht; Browserregression prüft 13 Fensterbreiten und sieben eingeschränkte Inhaltsbreiten einschließlich Feldgrenzen und unveränderter Ansprechpartner-Entfernung. Keine Migration oder Konfigurationsänderung.

## 24.09.2026 – Status von Angebotsversand-Leads bearbeiten

Die Lead-Detailansicht zeigt „Status & Wiedervorlage“ auch für automatisch erstellte „Angebot gesendet“-Leads. Benutzer mit `customers.edit` können über die bestehende Statusverarbeitung speichern; geschützte Versand-Stammdaten bleiben unverändert. Formular in eine eigene View ausgelagert und Renderregression für Angebotsversand, manuelle Leads, Rechte und gelöschte Leads ergänzt. Keine Migration oder Konfigurationsänderung erforderlich.

## 24.09.2026 – Lesende Freigabevorprüfung für Ausschreibungen

Vorprüfung an der Ausschreibungsdetailseite ergänzt: finale Dokumente einschließlich Dateiintegrität und Uploadbeleg sowie belegte Abschlüsse der Preisabfragen. Fehlende Unterlagen, offene/unbelegte Vorgänge und Abschlussstatus ohne Ergebnisantwort werden erkannt. Bestehende Mandanten-/Leserechte gelten; kein Statuswechsel oder Freigabeversand.

MariaDB- und Browserregression ergänzt, Betrieb und Projektunterlagen aktualisiert. Mehrprüfer-Entscheidungsregel zur Klärung gestellt; keine automatische Festlegung. Keine Migration, tatsächliche Freigabeerteilung oder Produktivbereitstellung.

## 24.09.2026 – Palettentausch in Angebots-Leistungsmerkmalen

Stückgut-, LTL- und FTL-Angebote zeigen bei deaktiviertem Kontrollkästchen „Palettentausch“ unter Leistungsmerkmale ausdrücklich „Kein Palettentausch“. Bei aktiviertem Kontrollkästchen bleibt „Lademitteltausch“ erhalten. Die gemeinsame PDF-/Textausgabe berücksichtigt den gespeicherten Zustand und vermeidet doppelte oder veraltete Optionshinweise aus Beschreibungen. Keine Migration oder Konfigurationsänderung erforderlich. Regressionstest: `php tests/offer_freight_spot_pallet_exchange_test.php`.

## 24.09.2026 – TypeError beim Öffnen der Newsletter-Ansichten behoben

Die neun Newsletter-Ansichten sowie drei Hilfe-Ansichten rufen `page_start()` wieder mit Titel und Untertitel auf. Der ungültige `null`-Wert für den booleschen Kompaktmodus und das nicht unterstützte vierte Argument wurden entfernt. Damit lassen sich insbesondere neue Leadkampagnen wieder bis zum Seitenlayout öffnen. Keine Migration oder Konfigurationsänderung erforderlich.

Regressionstest `php tests/page_start_view_contract_test.php` prüft die tatsächlichen Views und den gemeinsamen Helper bis zur Layout-Grenze, einschließlich neuer Firmenvorstellung, bestehendem Entwurf und versendeter Kampagne.

## 24.09.2026 – Interne Preisabfragen mit getrennten Benutzersitzungen abgenommen

Zusätzlicher Browserregressionstest mit normalen Ersteller-/Empfängerkonten und einem im Mandantenscope gesperrten Benutzer. Anlage, Bereitstellung, Antwortanhang, Download, Ergebnisübernahme und getrennte Historienakteure erfolgreich geprüft. CSRF-Sitzungsbindung, signierter Benutzerbezug und sofortiger Rechteentzug bei geöffnetem Formular separat nachgewiesen.

Temporäre Konten, Rollen, Vorgänge und Dateien werden im isolierten synthetischen Testbestand angelegt und bereinigt. Projektunterlagen und Testbetrieb dokumentiert. Keine neue Migration, Produktivänderung oder Freigabe externer Abläufe.

## 24.09.2026 – Kontakte beim Speichern mit Outlook abgleichen

Kontaktanlage und -bearbeitung starten nach dem Einreihen unmittelbar die bestehende, gesperrte Queue-Verarbeitung für den gespeicherten Kontakt. Cron-Wiederholungen und Empfängerberechtigungen bleiben erhalten. Persönlicher Outlook-Status wird farbig in Kontaktliste und Livesuche angezeigt, einschließlich ausstehender Änderungen und Fehlern. Regressionen für Kontaktbegrenzung, Worker-Sperre, Statuspriorität und Speicheranbindung ergänzt; keine Migration oder neue externe Runtime-Quelle.

## 24.09.2026 – Interne Preisabfragen begründet zurückziehen

Offene intern bereitgestellte Anfragen können unter bestehenden Schreibrechten mit Pflichtbegründung zurückgezogen werden. Signierter Gesprächsstand verhindert veraltete Entscheidungen; Status und Beleg werden atomar gespeichert. Antworten, Anhänge und Historie bleiben lesbar. Weitere Antworten und Ergebnisübernahmen sind gesperrt, aktive Hinweise entfallen; Empfängerfilter „Zurückgezogen“ ergänzt.

Datenbank- und Browserregression für Rechte/Mandant, Konflikte, Audit-Rollback, Wiederholung, erhaltene Inhalte und Folgeaktionssperren ergänzt. Betrieb und Mandantenunterlagen aktualisiert. Keine Migration, Wiedereröffnung, externe Versandänderung oder Produktivbereitstellung.

## 23.09.2026 – Ergebnishinweise für Ersteller interner Preisabfragen

Schreibtischgruppe „Preisabfragen · Ergebnisübernahme ausstehend“ und Posteingangsauswahl „Meine Anfragen mit Antwort“ ergänzt. Zeigt eigene erstellte Anfragen mit Antwort des zugeordneten Empfängers bis zum Abschluss. Aktuelle Mandanten-/Leserechte und Anlagebeleg bestimmen die Auswahl; mehrere Antworten erzeugen keine doppelten Hinweise. Ergebnisübernahme behält ihre bisherigen Rechteprüfungen.

Datenbank- und Browserregression für Erstellerzuordnung, Rechteentzug, Pagination, Hinweiswechsel und Abschluss ergänzt. Betrieb und Mandantenunterlagen aktualisiert. Keine Migration, E-Mail-/Push-Zustellung oder Produktivbereitstellung.

## 23.09.2026 – Interne Preisabfragen auf dem persönlichen Schreibtisch

„Heute dran“ zeigt persönlich zugeordnete interne Preisabfragen mit ausstehender eigener Antwort. Separate Gruppe mit Rückmeldefrist und direktem Gesprächslink; nach Antwort entfällt der Hinweis. Aktuelle Mandanten-/Empfänger-/Leserechte und Arbeitsbereich werden geprüft. Hinweise werden aus dem Workflow abgeleitet, ohne doppelte Benachrichtigungseinträge oder Zustellungsbehauptung.

MariaDB-, Controller-, HTTP- und responsive Browserregression ergänzt. Keine E-Mail, Hintergrundjobs, neue Migration oder Produktivbereitstellung. Betrieb und Mandantenunterlagen aktualisiert.

## 23.09.2026 – Sichtbare Historie interner Preisabfragen

Lesende Historienansicht mit Aktion, Zeitpunkt und aktuellem Benutzernamen ergänzt, erreichbar an jeder lokal belegten Preisabfrage einschließlich Entwurf/Storno. Bestehende Schreib-/Änderungsbelege werden unter aktuellem Mandanten- und Ausschreibungsleserecht angezeigt. Keine Rohpayloads, Antworttexte, Dokumentdaten oder Zugangstoken; 25 Ereignisse je Seite.

Regressionen für Ereignisreihenfolge, Replay, Rechteentzug, Mandanten-/Elternzuordnung und Seitennavigation sowie Browserablauf ergänzt. Betrieb und Mandantenunterlagen aktualisiert. Keine neue Migration oder Produktivbereitstellung.

## 23.09.2026 – Persönlicher Posteingang für interne Preisabfragen

„Meine Preisabfragen“ an Ausschreibungsübersicht und Preisabfrageseite ergänzt. Zeigt persönlich zugeordnete offene oder abgeschlossene Anfragen im aktiven Mandanten mit Suche, Fristsortierung und Seitennavigation. Zugriff und Zählung prüfen aktuelle Leserechte sowie passende Mandanten-/Elternbezüge; keine Zugangstoken oder Dokumentdaten in der Liste. Bestehende Unterhaltung bleibt der Einstieg zum Antworten.

MariaDB- und Browserregression für Empfänger-/Mandantengrenzen, Rechteentzug, Statuswechsel, Suche und Pagination ergänzt. Betrieb und Mandantenunterlagen aktualisiert. Keine neue Migration, automatische Benachrichtigung oder Produktivbereitstellung.

## 23.09.2026 – Dateien direkt an interne Preisabfrage-Antworten anhängen

Antwortformular um direkten Mehrfach-Upload mit Dokument-Schreibrecht ergänzt. Vorhandene und neue Anhänge kombinierbar, maximal zehn insgesamt. Gemeinsame Datei-/Inhaltsprüfung und geschützte Ablage; Antwort, Dokumente, feste Links und Belege werden gemeinsam gespeichert. Fehler rollen Datenbankänderungen zurück und bereinigen nicht referenzierte neue Dateien. Wiederholung legt keine Duplikate an.

MariaDB-, HTTP-Eingangs- und Browserregression einschließlich Größenlimits, ungültigem zweiten Upload, Audit-Rollback, Download und Ergebnisübernahme ergänzt. PHP-Grenzen sichtbar und dokumentiert; keine Serverkonfigurationsänderung, neue Migration oder Produktivbereitstellung.

## 23.09.2026 – Dokumentanhänge an internen Preisabfrage-Antworten

Neue Textantworten können bis zu zehn bereits hochgeladene Dokumentstände derselben Ausschreibung enthalten. Antwort, feste Zuordnungen, Prüfsummen und Audit werden atomar gespeichert. Aktuelle Dokumentrechte und Dateiintegrität werden beim Antworten und bei Ergebnisübernahme geprüft; verwendete Stände sind gegen Entfernen und Versionierung geschützt. Neue Dateien zunächst über die Dokumentseite hochladen.

Lokale Migration `044_local_tenant_tender_reply_documents.sql`, Betrieb und Mandantenunterlagen ergänzt. MariaDB- und Browserprüfungen einschließlich bytegleichem Download, Rechteentzug, beschädigter Datei, Replay und Rollback bestanden. Kein Versand und keine Produktivbereitstellung.

## 23.09.2026 – Ergebnisübernahme aus internen Preisabfragen

Eine konkrete Antwort des zugeordneten Empfängers kann unter aktuellen Schreibrechten als Ergebnis übernommen werden. Signierter Nachrichtenbezug und Gesprächsversion verhindern falsche Zuordnungen und veraltete Entscheidungen. Ergebnisflag, Antwort-ID, Bearbeiter, Zeitpunkt, Abschlussstatus und Änderungsbeleg werden atomar gespeichert. Abgeschlossene Unterhaltungen bleiben lesbar; weitere Antworten und Ergebniswechsel sind gesperrt.

MariaDB- und Browserprüfungen bestanden, einschließlich Audit-Rollback und wiederholter Übermittlung. Keine neue Migration, kein Versand und keine automatische Kalkulationsänderung. Betrieb und Abnahme aktualisiert. Nicht produktiv bereitgestellt.

## 23.09.2026 – Mandantenvariablen in der zentralen Variablenverwaltung

Vorhandene `company.*`-Platzhalter für Angebots-Mailvorlagen mit Beispielen, Herkunft und Pflegehinweis in der zentralen Übersicht ergänzt. Firmenname-Alias und beide Klammer-Schreibweisen dokumentiert. Keine Änderung der Auflösung, Zugriffsrechte oder Datenhaltung; keine Migration. Katalog- und View-Regression ergänzt. Keine Produktivbereitstellung.

## 23.09.2026 – Ansprechpartner auf eigener Seite anlegen

Die zentrale Ansprechpartnerliste öffnet über „Ansprechpartner anlegen“ die eigene Seite `/system/customer-contact/create`. Firmen-Livesuche und Signaturübernahme bleiben verfügbar. GET und POST benötigen `customers.edit`; nach dem Speichern erscheint wieder die Liste, Fehlermeldungen führen zur Anlageseite. Keine Migration erforderlich.

## 23.09.2026 – WeCombi-Firmendaten von Wenzel getrennt

Migration 350 ordnet WeCombi-Firmensignaturen dem Mandanten WeCombi zu und entfernt die Wenzel-Kopie nach gesicherter Übernahme. Explizite Firmenidentitätszuordnung verhindert erneute Anzeige durch alte Ressourcenfreigaben. Vorhandene Zielwerte und historische Angebote bleiben erhalten; veraltete Wenzel-Formulare werden abgewiesen. Transfer, Wiederholung und Mandantentrennung in MariaDB geprüft; lokal Migration 045 bereitgestellt. Keine Produktivbereitstellung.

## 23.09.2026 – Firmendaten in die Mandantenpflege verschoben

Zentrale, Niederlassungen, PDF-Kontaktvorgaben und Unternehmenssignaturen werden jetzt je Mandant gepflegt. Alte Einstellungs-Karte entfernt, alter GET-Pfad weitergeleitet und globale POST-/Service-Schreibwege nach Migration gesperrt. Migration 349 übernimmt Bestandswerte nur für Wenzel; keine Vererbung fremder Firmenidentitäten. Angebotsbezogene Kontakt-/Signaturauflösung verwendet den Angebotsmandanten. Signierte Formulare, Rechteprüfung, Versionskonflikte und atomare Historie ergänzt. Lokal Migration 044 und Webkopie bereitgestellt; Datenbank-, Browser- und echte HTTP-Prüfungen bestanden. Betrieb und Rückbau in Kapitel 35; keine Produktivbereitstellung.

## 23.09.2026 – Interne Preisabfragen bereitstellen und beantworten

Lokalen Übergang vom Entwurf zur internen Bearbeitung und append-only Textantworten ergänzt. Vor Bereitstellung werden Empfänger- und Dokumentrechte erneut geprüft; keine automatische Rechtevergabe oder Zustellungsbehauptung. Antworten bleiben dem zugeordneten Empfänger mit aktuellem Schreibrecht vorbehalten. Signierte Versionen, Replay-Belege und atomare Protokollierung schützen beide Vorgänge.

MariaDB-Tests mit getrenntem Empfänger und Ersteller sowie Browserablauf Entwurf → Bereitstellung → Antwort bestanden. Bestehende Tabellen nach Migration 043 genügen; keine neue Migration, kein E-Mail-/Benachrichtigungsversand und keine Produktivbereitstellung. Betrieb und offene Fachschritte dokumentiert.

## 23.09.2026 – Überflüssigen Block in der Einstellungsübersicht entfernt

Zusätzliche Überschrift „Einstellungsmenü“ samt Beschreibung entfernt. Die fachlichen Einstellungsgruppen bleiben direkt unter dem Seitenkopf erreichbar. Bestehende Browserregression an die kompakte Übersicht angepasst.

## 23.09.2026 – Einrichtungsvorlagen und Basiswerte lokal integriert

Lokalen Migrationsstand 042/043 geprüft und zugehörige Verwaltungsdateien in der synthetischen Webkopie aktualisiert. Neuer HTTP-Integrationstest prüft echte Anmeldung, Basis-/Mandantenformulare, Vorlagenauswahl und Ablehnung manipulierter Schreibanfragen ohne Einstellungsänderungen. Erfolgreich ausgeführt. Wenzel-Initialisierung im Betriebshandbuch vereinheitlicht. Keine Produktivbereitstellung.

## 23.09.2026 – Preisabfrage-Entwürfe bearbeiten und stornieren

Lokale Entwürfe können bearbeitet oder unter Erhalt der Dokumentzuordnung storniert werden. Vorausgefülltes Formular, signierter Entwurfs-/Arbeitsbereichsbezug, aktuelle Empfänger-/Dokumentrechte und revisionsbasierte Konfliktprüfung ergänzt. Versand-/Antwortaktivität sowie geschützte Ausschreibungsstände sperren die Entwurfsaktionen. Atomare Vorher-/Nachher-Belege und Replay-Prüfung sichern Änderungen.

Migration lokal 043. MariaDB- und Browserprüfungen für Bearbeitung, Storno, Konflikte, Rechte und Audit-Rollback bestanden; Handbuch und Abnahmenachweis aktualisiert. Kein Versand, keine Wiedereröffnung oder physische Löschung, keine Produktionsbereitstellung.

## 23.09.2026 – Einstellungsmenü über Zahnrad

Eigenes Zahnrad in der Navbar für Benutzer mit `offers.templates` ergänzt, einschließlich gruppierter Einstellungslinks und Aktivmarkierung. Desktop und Mobil verwenden dasselbe Menü; der Einstellungslink wurde aus den persönlichen Menüs entfernt. Bestehende Zugriffsregeln bleiben maßgeblich. DOM- und Browserregressionen angepasst; keine Migration.

## 23.09.2026 – Konfigurierte Abschlussstati in „Heute dran“

Tagesübersicht wertet bei Angeboten und Ausschreibungen `is_final`, bei Leads `is_closed` sowie den Abschlusszeitpunkt aus. Feste Abschlusslisten entfernt; eigene und deaktivierte Abschlussstati berücksichtigt. Offene persönliche Angebotsfreigaben bringen abgeschlossene Angebote nicht zurück. Ausschreibungsstatusverwaltung erläutert die vorhandene Checkbox „Abgeschlossen“ einschließlich „Nicht angeboten“. Keine Migration oder automatische Änderung bestehender Statusdefinitionen. Betrieb in Kapiteln 27 und 33; Regressionen für Konfigurationswechsel, Wiederöffnung, Suchbarkeit und Mandantengrenzen. Keine Produktivbereitstellung.

## 23.09.2026 – Basiswerte für Mandanten ohne eigene Vorgaben

Fehlende eigene Unternehmensvorgaben erben die gemeinsame Basis; die Basis wird bei erstmaliger Migration 348 mit aktuellen Wenzel-Werten initialisiert. Eigene Werte einschließlich 0 Tagen bleiben maßgeblich. Die Mandantenanlage benennt die Option ohne Kopie als „Basiswerte verwenden“. Kombination aus Basisvererbung und ausdrücklich kopierten Vorlagen durch Datenbankregressionen abgesichert. Betrieb in Kapitel 35; keine Produktivbereitstellung.

## 23.09.2026 – Grundwert-Reiter mit Mandantenvererbung

Unternehmensvorgaben um einen gemeinsamen Grundwert und explizite Wahl zwischen Vererbung und eigenen Mandantenwerten ergänzt. Bestehende Vorgaben bleiben erhalten; gemeinsame Werte initial 30/30 Tage. SYSADMIN-Verwaltung, Grundwerthistorie, transaktionale Speicherung und Versionsprüfung für beide Ebenen. Migration 348, lokal 043; globale Gestaltungs-/Vererbungsregel und Betriebshandbuch ergänzt. MariaDB- und Browserprüfungen einschließlich Quellwechsel erfolgreich. Keine Produktionsbereitstellung.

## 23.09.2026 – Wenzel-Grundkonfiguration als Einrichtungsvorlage

Eigenständige, eingefrorene Einrichtungsvorlage ergänzt. Migration 347 übernimmt beim Deployment die aktuellen Wenzel-Unternehmensvorgaben, das effektive Design und die Menüpräferenzen. Die Mandantenanlage bietet die Vorlage mit Abwahl an; Werte, Herkunftsbeleg und Bereichshistorien werden atomar gespeichert. Bestehende Mandanten bleiben unverändert, neue bleiben deaktiviert. Keine Kopie von Rechten, Zugängen, Nummernkreisen oder Geschäftsdaten. Wiederverwendbarer Service als Grundlage für einen späteren Einrichteassistenten; noch kein Assistent und keine automatische Synchronisierung. Lokal Migration 042; Datenbank-, Controller- und Browserregressionen sowie bestehende Registry-/SYSADMIN-Tests bestanden. Betrieb, Grenzen und Rückbau in Kapitel 35. Keine Produktivbereitstellung.

## 23.09.2026 – Interne Preisabfrage-Entwürfe für Ausschreibungen

Mandantenbezogene Entwurfsliste und Anlage mit Empfänger-Livesuche, Betreff/Text, Rückmeldefrist und konkreten Dokumentständen ergänzt. Aktuelle Mandanten-/Empfänger-/Dokumentrechte, signierter Formularbezug, Versionsprüfung und transaktionaler Replay-Beleg sichern die Anlage. Dokumentverknüpfungen bleiben erhalten und verhindern Entfernen vorgemerkter Stände.

Migration lokal 042. MariaDB- und Browserprüfungen bestanden. Kein Versand, keine öffentlichen Rückmeldungen oder Benachrichtigungen; Bearbeitung/Storno, Antworten/Anhänge und vollständiger Preisabfrageablauf bleiben offen. Betrieb in Kapitel 29 und Teilabnahme dokumentiert. Keine Produktionsbereitstellung.

## 23.09.2026 – Aktiver Mandant in Einstellungen hellblau

Gemeinsame Mandantenumschaltung kennzeichnet den aktiven Mandanten hellblau mit den bestehenden Auswahl-Tokens, dunkler Schrift und `aria-current`. Auf Unternehmensvorgaben, Design/Musterseiten, Menüstruktur und operative Mandanteneinstellungen angewendet. Regel in `_docs/grafik-und-designregeln.md` aufgenommen. Keine Änderung der Auswahl- oder Speicherlogik.

## 23.09.2026 – Lineare Versionierung von Ausschreibungsdokumenten

Im lokalen Pilot „Neue Version“ ergänzt. Separate Datei und Uploadbeleg je Stand, feste Dokumentgruppe, signierter Vorgängerbezug und transaktional eindeutige Versionsfolge. V1/V2/V3 bleiben einzeln und im ZIP lesbar; nur der jüngste zulässige Stand kann fortgeschrieben werden. Geschützte oder bereits verwendete Dokumente bleiben gesperrt. Versionsfolgen sind vom Entfernen ausgeschlossen.

Migration lokal 041; MariaDB- und Browsernachweise für Inhalte, Rechte, Verzweigungsschutz, Replay, Rollback und Desktop/Mobil bestanden. Betrieb und Grenzen in Kapitel 29, Abnahmenachweis aktualisiert. Keine Produktivbereitstellung.

## 23.09.2026 – Kompakte mandantenbezogene Unternehmensvorgaben

Unternehmensvorgaben auf einen kompakten Seitenkopf, bündige globale Mandantenreiter mit Abstand, zwei Eingabefelder, einen kurzen Hinweis und eine Speichern-Aktion reduziert. Gemeinsame Headerkomponente um eine optionale kompakte Variante ergänzt; andere Seiten behalten ihre bisherige Höhe. Keine Migration oder Änderung der Speicherlogik.

## 23.09.2026 – Unternehmens-Standardwerte: Formular gestrafft

Den zusätzlichen Block „Standardwerte für Unternehmen“ einschließlich Beschreibung, zweitem Einstellungslink und oberem Speichern-Button entfernt. Das Formular beginnt direkt mit den Eingabefeldern; gespeichert wird über „Standardwerte speichern“ unterhalb der Felder.

## 23.09.2026 – Unternehmens-Standardwerte je Mandant

Zahlungsziel und Fakturenlauf aus der globalen Verwaltung in einen eigenen Controller und mandantenbezogenen Speicher ausgelagert. Mandantenreiter, signierter Formularbezug, Rechte-/Versionsprüfung und transaktionales Audit ergänzt. Migration 346 erhält die bisherigen Wenzel-Werte; andere Mandanten starten mit 30 Tagen. Kundenvorbelegung und Angebotsbedingungen berücksichtigen den jeweiligen Mandanten; bestehende kundenspezifische Werte bleiben erhalten. Lokaler Initialisierer ergänzt Migration 041. Betrieb und Rollback in Kapitel 35. Datenbank- und Laufzeitregressionen ergänzt; keine Produktionsbereitstellung.

## 23.09.2026 – Kompakte Ausschreibungskategorien

Große Einzelkarten durch eine gemeinsame bearbeitbare Kategorienübersicht mit Aktiv-/Inaktiv-Zählern ersetzt. Neuanlage separat; mobile Darstellung mit beschrifteten Feldern. Bestehende Formularziele, CSRF, Berechtigungen und Validierung beibehalten. Globale Designkomponenten ohne neue Styles oder Assets verwendet. PHP-Regressionen und Browserprüfung bei fünf Breiten einschließlich zeilenbezogener Formulardaten ergänzt. Betrieb in Kapitel 27; keine Migration, keine Produktionsbereitstellung.

## 23.09.2026 – Ausschreibungsdokumente nachvollziehbar entfernen

Lokaler Entfernungsablauf ergänzt: Datei und Uploadbeleg bleiben erhalten; Liste, Direktdownload und ZIP schließen entfernte Dokumente aus. Signierter Formularbezug, aktuelle Schreibrechte, Versionsvergleich und idempotenter Entfernungsbeleg sichern den Vorgang. Bereits verwendete Dokumente, Altbestände ohne Uploadbeleg sowie Ergebnis-/Archiv- und Freigabe-/Abgabestände bleiben geschützt.

Migration lokal 040. MariaDB- und Browserprüfungen für Rechte, Verwendungen, Konflikte, Audit-Rollback, Wiederholungen und Download-Sperren bestanden. Kapitel 29 und Abnahmenachweis aktualisiert. Keine physische Löschung, keine Wiederherstellungsoberfläche und keine produktive Bereitstellung.

## 23.09.2026 – ZIP-Gruppendownload für Ausschreibungen

Mandantenbezogener ZIP-Download je Dokumentgruppe mit bestehenden Leserechten ergänzt. Einzel- und Gruppendownload verwenden dieselbe Dateiprüfung. Dokument-IDs erhalten gleichnamige Dateien; beschädigte Dateien brechen das komplette Archiv ab. Mengen-/Größengrenzen sowie temporäre Dateibereinigung ergänzt. Dokumentseite im bestehenden Design-System erweitert.

Datenbanktests prüfen tatsächliche ZIP-Inhalte, Gruppentrennung, Rechte, Größen-/Mengengrenzen und Fehlerbereinigung; lokaler Browser prüft Download und Mandantengrenzen. PHP-ZIP erforderlich, keine Migration. Betrieb in Kapitel 29, Abnahmenachweis aktualisiert. Keine Produktionsbereitstellung.

## 23.09.2026 – Mandantenbezogene Ausschreibungsdokumente

Lokale Dokumentseite mit Liste, Einzelupload und Download ergänzt. Eigene konfigurierbare Dokumentrechte, signierter Arbeitsbereichsbezug, Inhaltsprüfsumme, Upload-Replay-Schutz und transaktionale Belege. Dateizugriff prüft Ausschreibungszuordnung, Pfad, Symlinks und Größe; neue Dateien zusätzlich SHA-256. Uploads in Freigabe-/Abgabeständen gesperrt. Fehler rollen Daten und unreferenzierte neue Dateien zurück.

Migration lokal 039; Datenbank- und Browserprüfungen einschließlich bytegleichem Download, Rechte-/Mandantengrenzen und Dateimanipulation bestanden. Desktop/Mobil visuell geprüft. Kein Produktionsrollout, keine externen Nachrichten. ZIP-Gruppen, Löschen, fachliche Versionierung und Antwortanhänge bleiben offen. Betrieb in Kapitel 29, Nachweis in `_docs/ausschreibungen-endabnahme-mandantenfaehigkeit.md`.

## 23.09.2026 – Ausschreibungsregister im lokalen Mandantenpilot

Mandantenbezogene Liste, Suche, Anlage, Detail und Basisbearbeitung in eigenem Controller/Service/Views ergänzt. Gemeinsame Firmen und aktive Ansprechpartner, bestehende konfigurierbare Datenrechte, signierter Arbeitsbereichsbezug, Versionskonflikte und idempotente Schreibbelege. Geschäftsdaten und Audit werden atomar gespeichert; Freigabe-/Abgabestände sind vor manueller Änderung geschützt.

Ungeprüfte Legacy-Routen einschließlich Portale, öffentlicher Tokenwege und Reminder sind im Pilot gesperrt; direkte bisherige Schreib-/Detail-/Mail-/Reminder-Serviceeinstiege ebenfalls. Neue lokale Auditmigration 038; keine Produktionsmigration, keine externen Nachrichten, keine Frontcontrolleränderung. Browser- und MariaDB-Nachweise sowie Grenzen in `_docs/ausschreibungen-endabnahme-mandantenfaehigkeit.md`, Betrieb in Kapitel 29. Vollständige Ausschreibungs-Fachabnahme bleibt offen.

## 23.09.2026 – Design und Menüstruktur je Mandant für SYSADMIN

Mandantenbezogene Designbearbeitung und Muster-/PDF-Vorschau produktionsfähig hinter `TENANT_PERMISSION_UI` und `TENANT_DESIGN_UI`. Aktive globale SYSADMINs sehen und bearbeiten alle Mandanten sowie das Grunddesign ohne zusätzliche Einzelzuordnung. Andere Benutzer behalten ihre Designfreigaben. Mandantenkontext, Marken-/Firmenname und Farben bleiben in Vorschauen erhalten.

Neue SYSADMIN-Menüverwaltung: bestehende Einträge benennen, gruppieren, sortieren und ausblenden; ungespeicherte Vorschau, explizites Speichern und Standard-Rücksetzung. Keine eigenen Ziele oder neuen Fachrechte. Gemeinsame Menükataloge versorgen Verwaltung und Oberfläche; Desktop-/Mobilnavigation und Einstellungsübersicht verwenden dieselben Anpassungen. Rollenwiderruf, CSRF, signierter Formularbezug, Versionskonflikte und transaktionale Historie sichern Änderungen. SYSADMIN-Einstieg bleibt separat erreichbar.

Regressionen bestanden: isolierte MariaDB (Design und Menü einschließlich SYSADMIN/Widerruf, Mandantentrennung, Konflikten und Audit-Rollback), Menücontroller (CSRF, signierter Bezug, Vorschau/Speichern, Replay), Struktur-/Viewtests und Browserprüfungen für Desktop/Mobil sowie die Musterseite bei fünf Bildschirmbreiten.

Migrationen 344/345, lokal zusätzlich 037. Bereitstellung, Grenzen und Rückbau in Kapitel 35. Keine Änderungen am Frontcontroller. Noch nicht produktiv bereitgestellt.

## 23.09.2026 – Globaler Stil für Hilfsicons

Schreibtisch-Plus und Hilfe-Fragezeichen verwenden die gemeinsame Design-System-Komponente `wc-helper-icon`. Der bisherige helle Hover-Hintergrund ist jetzt die dauerhafte Grundfläche; Hover dunkelt sie neutral ab. Größe, Tastaturfokus und Anordnung unter Kopfaktionen bleiben erhalten. Globale Gestaltungsregel und Farb-Tokens dokumentiert; Browserregression prüft Grundfläche, Hover und Fokus.

## 23.09.2026 – Hilfe und Schreibtisch-Plus unter Kopfaktionen

Wenn der Seitenkopf weitere Aktionen wie „Zur Übersicht“ oder „Zu den Einstellungen“ enthält, stehen Hilfe-Fragezeichen und Schreibtisch-Plus gemeinsam in einer eigenen Zeile darunter. Ohne weitere Aktionen bleibt die kompakte Icon-Zeile erhalten. Der Hilfe-Seitenkopf-Browsertest prüft die Anordnung auf fünf Bildschirmbreiten.

## 23.09.2026 – Dezentes Hilfe-Icon im Seitenkopf

Das Hilfe-Fragezeichen übernimmt die dezente Darstellung des Plus-Symbols für „Mein Schreibtisch“: kleines graues Zeichen ohne grünen Kreis und Schatten, mit identischer Klickfläche sowie Hover- und Tastaturfokus-Rückmeldung. Responsive Größen und Darstellung werden im bestehenden Hilfe-Seitenkopf-Browsertest geprüft. Keine Migration oder Konfigurationsänderung erforderlich.

## 23.09.2026 – Mandantenbezogene Design-Musterseite

Die Design-Musterseite lädt berechtigungsgeprüfte Mandantenprofile statt fest auf das Grunddesign umzuleiten. Mandantenreiter, geerbte Farben, Firmen-/Markenname und lesender Produktionszugriff über die bestehenden Flags ergänzt. Globale Designrechte ersetzen keine Profilfreigabe. Ungültige/fremde Scopes und Ansichtswechsel werden abgewiesen. Migration 344 erstellt fehlende Tabellen und Profile ohne automatische Rechte; Freischaltung und Rückbau in Kapitel 35. Die Designbearbeitung bleibt lokal. Noch nicht produktiv bereitgestellt.

## 23.09.2026 – Seitenkopf mit eingeschalteter Hilfe korrigiert

Zurück-Aktion, Hilfe und Anheften stehen gemeinsam im Aktionsbereich des Seitenkopfs. Die separat eingefügte Anheften-Schaltfläche zog bisher die übrigen Aktionen neben den Titel. Die gemeinsame Gruppe bleibt auf Desktop rechts ausgerichtet und bricht auf kleinen Bildschirmen um; Hilfe und Anheften behalten ihre kompakten Abmessungen. Gilt auch für Seiten ohne bisherige Kopfaktionen. Keine Migration oder Konfigurationsänderung erforderlich.

Regression: neuer `tests/help_header_browser_test.js` mit aktivierter/deaktivierter Hilfe und zunächst leerem Aktionsbereich bei 1920, 1280, 1024, 768 und 390 px bestanden. Bestehender Workspace-Browsertest und Hilfe-Modultest ebenfalls bestanden.

## 23.09.2026 – FTL-Relationen wieder duplizierbar

Im Angebotsbaustein Frachtkosten SPOT ist „Relation duplizieren“ im FTL-Relationskopf wieder verfügbar, auch bei neu angelegten und bereits kopierten Relationen. Die Kopie übernimmt aktuelle Adressstopps, Beschreibung, Optionen und sämtliche Frachtpositionen einschließlich Preisen und sonstiger Beladung. Kopien bleiben unabhängig bearbeitbar; Relations- und Positionsindizes werden neu vergeben. Keine Migration erforderlich.

Regression: Browsertest für Kopieren, unabhängiges Bearbeiten, weitere Positionen, erneutes Kopieren, Entfernen und Formularübertragung erweitert. Strukturtest und Beladungstest auf die ausgelagerten FTL-Views ausgerichtet.

## 23.09.2026 – Sysadmin als höchste Mandantenverwaltungsinstanz

Aktive globale Sysadmins verwalten Mandanten, Mitgliedschaften, Datenrechte, Aktionsrechte, Außendienstumfang und Rollenentwürfe ohne zusätzliche Delegation oder eigene Mandantenmitgliedschaft. Neue und deaktivierte Mandanten sind administrierbar; eigene Zuordnungen und Rollen ebenfalls. Gemeinsame Authority prüft die aktuelle globale Rolle mit Rollencode/-name `sysadmin`, bei Schreibzugriffen unter Transaktionssperren. Andere Benutzer behalten die bisherigen Delegationsgrenzen und den Selbstschutz. UI berücksichtigt die Sysadmin-Ausnahme.

Migration 343 (lokal 035) bindet Aktionsrechte-Auditbearbeiter an das Benutzerkonto statt an eine Mitgliedschaft; historische Daten bleiben erhalten. Fehlende Angebots-Konfigurationszeilen werden beim ersten Sysadmin-Schreiben deaktiviert angelegt. Keine operative Mandantenfreigabe oder automatische Rollen-/Mitgliedschaftsvergabe. Bereitstellung und Rückbau in Kapitel 35. Noch nicht produktiv bereitgestellt.

Neue isolierte MariaDB-Regression für Sysadmins bestanden; bestehende Regressionen für produktive Migration, Registry, Mitgliedschaften, delegierte Datenrechte, Außendienstumfang und Rollenentwürfe ebenfalls bestanden.

## 23.09.2026 – JSON-Adressstände und gespeicherte Importentscheidungen geprüft

Untersuchte JSON-Pfade getrennt eingeordnet: `customer_address_maps.rows_json` enthält normalisierte Adresstexte/Koordinaten und optional ursprüngliche Tabelleneingabe, keine lebenden lokalen Adress-IDs. `AddressMapSnapshotService::normalize()` übernimmt nur definierte Inhalte. Neuer Test `address_map_reference_snapshot_test.php` bestätigt, dass mitgelieferte customer_address_id/address_id/customer_id nicht in den Kartenstand gelangen, JSON-Rundlauf und Quelltabellen-Rekonstruktion die gespeicherten Inhalte erhalten. Eine nachträgliche Fremdschlüsselbindung dieses Textstands wäre fachlich falsch.

Shippingnet-Berichts-/Vorschau-JSON enthält dagegen Ziel-IDs. `ShippingnetDecisionService::apply()` liest Quelle und Stammdaten erneut, sperrt den Stammdatenstand auf MySQL und vergleicht dessen Hash vor Ausführung; der Plan prüft Zieladresse und Unternehmenszugehörigkeit. Erweiterte Regression `shippingnet_decision_test.php`: nach Vorschau geänderte Adressstraße oder Unternehmenszuordnung wird abgewiesen, Mapping/Importbericht bleiben unverändert und die Transaktion endet sauber. Nicht mehr vorhandene Zieladresse wird bei neuer Planung abgewiesen. Die Dateiqueue berechnet den Plan über den aktuellen Repository-Stand erneut; bestehende Queue-Regression bestanden.

Prüfungen liefen mit synthetischen lokalen Fixtures und simuliertem VIES-Aufruf, ohne externe Systeme, Mail oder operative Importe. Keine Änderung am Laufzeitcode oder Schema. Belegt sind diese Karten-/Entscheidungswege, keine vollständige Inventur aller JSON-Payloads, keine zusätzliche MariaDB-Parallelitätsprüfung für den Import und keine Freigabe mandantenbezogener Microsoft-/Shippingnet-Integrationen. Weitere Metadaten, Hintergrundjobs und externe Zugriffswege bleiben Teil des Gesamtprojekts.

## 23.09.2026 – Gemeinsame Einstiegsdomain für mehrere Mandanten

Migration 342 ersetzt den eindeutigen Domainindex durch einen Suchindex; lokaler Pilot entsprechend Migration 034. Mandantenpflege und Hilfetext erlauben gemeinsame Domains. Domainauflösung liefert alle zugeordneten Mandanten, Arbeitsbereich und Login filtern weiterhin nach Mitgliedschaft/Freigabe; mehrdeutige Einzelauflösung liefert keinen Mandanten. Öffentliche Wenzel-Links behalten die explizite Token-/Angebotsbindung. Bestehende Einrichtungssperren bleiben wirksam. Deployment/Rückbau in Kapitel 32 und 35 dokumentiert; noch nicht produktiv ausgeführt.

## 23.09.2026 – MSSQL-Fehlerprotokoll: geprüfte Typangleichung und Adressbindung

Lokale Migration 033 (`tenant-mssql-address-links.sql`) gleicht `mssql_address_number_errors.customer_address_id` von BIGINT UNSIGNED an den tatsächlichen INT-UNSIGNED-Adressschlüssel an und ergänzt `fk_mssql_address_error_address` mit RESTRICT für DELETE/UPDATE im selben ALTER. Die Migration aktiviert für diese Verbindung explizit STRICT_ALL_TABLES und stellt den vorherigen SQL-Modus nach Erfolg wieder her. Überläufe dürfen auch bei zuvor permissivem Modus nicht geklemmt werden. Ungültige konkrete Referenzen einschließlich 0 führen zum Abbruch; NULL für Hauptadresse/fehlenden Zusatzadressbezug bleibt zulässig. Diagnosetexte werden nicht geändert.

Neue Fälle in `tests/support/mssql_address_migration_cases.php`, ausgeführt über `customer_address_concurrency_mariadb_test.php mssql`: ursprünglicher strikter und leerer SQL-Modus, 0, nicht vorhandene IDs, UINT-Überlauf und maximaler BIGINT, unveränderter Altwert/Diagnosetext sowie unveränderter BIGINT-Spaltentyp nach fehlgeschlagenem ALTER. Erfolgsfälle prüfen maximale gültige UINT-Adresse und NULL einschließlich Moduswiederherstellung. Ungültige spätere UPDATEs und direkte Löschungen verwendeter Adressen werden abgewiesen. Echter Löschservice und zwei Prozesse prüfen beide Sperrreihenfolgen sowie Schreiber-Rollback. Import-Parallelität und vorhandene Löschregression ebenfalls bestanden. Ein zunächst verbliebener Grenzwert-Testdatensatz wurde vor dem anschließenden Parallelitätsteil bereinigt.

Migration 033 lokal angewendet, Wiederholung ohne weitere Migration. Inventur meldet jetzt alle 13 erfassten lokalen Adressspalten mit Fremdschlüssel bzw. bekannter generierter Referenzbindung und keine verwaisten Werte. Dies ist auf die bekannten Spalten und synthetischen Daten begrenzt; keine Produktionsinventur oder Prüfung beliebiger JSON-/anders benannter Verweise. Keine Microsoft-/Importverbindung aufgerufen und keine Produktivbereitstellung.

Betrieb: Fehlerhafte Altwerte müssen vor einem erneuten Migrationsversuch fachlich geklärt werden; keine automatische Reparatur. Bei Abbruch vor der letzten SET-Anweisung bleibt die Migrationsverbindung im strengeren SQL-Modus, bis sie geschlossen wird; der lokale CLI-Installer beendet den Prozess bei Fehler. Rückbau: zuerst den benannten Fremdschlüssel entfernen, danach bei Bedarf wieder auf BIGINT UNSIGNED erweitern; damit entfällt der zusätzliche Referenzschutz. Die Runtime-Schemahilfe erzeugt Altschemata weiterhin separat; die lokalen Migrationen sind für den geprüften Endstand vollständig auszuführen.

Prüfung: Domain- und Loginregressionen sowie isolierte MariaDB-Tests für Registry, produktive Migration und Arbeitsmandantenwechsel bestanden, einschließlich gemeinsamer Domain, expliziter Auswahl und Mitgliedschaftsentzug. Syntax und Diff-Prüfung bestanden. Die zusätzlichen Angebotstests melden bestehende Fehler zur Kundenbindung: `tenant_offer_url_test.php` und `tenant_public_offer_mariadb_test.php` schlagen bei fremder Kundenzuordnung fehl. Der öffentliche Test scheitert ebenso mit der bisherigen Domainprüfung; dieser Befund ist nicht durch die gemeinsame Domain verursacht. HTTP-Test angepasst, aber nicht ausgeführt.

## 23.09.2026 – SQL-Bestandszuordnung aller Benutzer zu Wenzel

Separates Wartungsskript `_database/maintenance/assign_existing_users_to_wenzel.sql` ergänzt fehlende aktive Wenzel-Mitgliedschaften für alle bestehenden Benutzer nach Migration 340. Vorhandene Mitgliedschaften, Kontosperren, Rollen und Freigaben bleiben erhalten. Wiederholbar; Abschlussabfrage zeigt fehlende Zuordnungen. Kein automatischer Lauf durch den Migrationsrunner und kein personenbezogener Audit-Eintrag. Durchführung und Rückbauhinweise in Kapitel 35 ergänzt. Gegen die Tabellenstruktur geprüft; nicht auf einer Datenbank ausgeführt.

## 23.09.2026 – Adressbindung der Shippingnet-Importhistorie

Lokale Migration 032 (`tenant-import-address-links.sql`) ergänzt `fk_sn_import_rows_customer_address` auf `shippingnet_company_import_rows.customer_address_id` mit RESTRICT für DELETE/UPDATE. Quellinformationen, Status und historische Zeilen werden nicht geändert. NULL bleibt für Importzeilen ohne lokale Zusatzadresse erlaubt. Ungültige vorhandene IDs stoppen das ALTER; keine automatische Korrektur oder Entfernung von Importhistorie.

Parallelitätstest um Ziel `import` erweitert: Migration mit ungültigem Altverweis abgewiesen, Quelltext bei abgebrochener und erfolgreicher Migration erhalten, NULL-Zuordnung möglich, ungültiges UPDATE abgewehrt. Echter Löschservice und zwei MariaDB-Prozesse prüfen Schreiber zuerst, Schreiber-Rollback und Löschung zuerst mit beobachteten Zeilensperren. Test und vorhandene Adresslöschregression bestanden. Migration lokal ausgeführt; Wiederholung ohne weitere Migration. Lesende Inventur bestätigt den neuen Fremdschlüssel.

Verbleibender Befund aus der bekannten Spalteninventur: `mssql_address_number_errors.customer_address_id`. Die Schreibstelle in `MssqlContacts::syncAddressNumberError()` erhält eine tatsächlich gefundene lokale Zusatzadresse bzw. NULL für die Hauptadresse; sie dokumentiert Nummernabweichungen, nicht absichtlich ungültige lokale Adress-IDs. Die Spalte ist BIGINT UNSIGNED, `customer_addresses.id` dagegen INT UNSIGNED. Typangleichung einschließlich Überlauf-/Altbestandsprüfung und anschließender Fremdschlüsselabsicherung bleibt offen. Der lokale Testbestand dieser Tabelle ist leer; das belegt keine Produktionsdatenqualität.

Kein externer Import oder Microsoft-/Shippingnet-Zugriff ausgeführt, keine Produktivbereitstellung. Rückbau von 032 entfernt nur den benannten Fremdschlüssel und damit seinen Parallelitätsschutz; Quelldaten bleiben unverändert. Die Inventur erfasst bekannte Adressspalten, keine pauschale Vollständigkeitsgarantie für beliebig benannte oder in JSON gespeicherte Referenzen.

## 23.09.2026 – Adressreferenz-Inventur und abgesicherte Routenendpunkte

Neues Werkzeug `tools/local-test/audit-address-links.php`: prüft ausschließlich den markierten synthetischen lokalen MariaDB-Bestand, liest in einer READ ONLY-Transaktion Schema und Summen, gibt keine Token-/Personen-/Adressinhalte aus. Erfasst benannte Kundenadressspalten und die beiden bekannten Kundenzugangsprojektionen; dies ist keine vollständige Entdeckung beliebig benannter oder in JSON gespeicherter Referenzen.

Bestand vor Erweiterung: vier ungebundene Spalten – `customer_routes.sender_customer_address_id`, `customer_routes.recipient_customer_address_id`, `mssql_address_number_errors.customer_address_id`, `shippingnet_company_import_rows.customer_address_id`. Keine verwaisten oder Nullwert-0-Referenzen in diesen lokalen Testtabellen. Dies ist keine Aussage über Produktionsdaten.

Migration 031 (`tenant-route-address-links.sql`) ergänzt RESTRICT-Fremdschlüssel für beide Routenendpunkte. Die vorhandene Routenpflege schreibt fehlende Zusatzadressen als NULL; diese bleiben erlaubt. Ungültiger Altbestand lässt das gemeinsame ALTER scheitern und wird nicht automatisch geändert. Routen bleiben gemeinsame Daten; keine neue Mandantenzuordnung. Lokale Migration ausgeführt, Wiederholung ohne weitere Migration. Bestandsprüfung danach bestätigt die beiden neuen Fremdschlüssel.

Parallelitätstest um `sender` und `recipient` erweitert: echte Migration, abgewiesene verwaiste Altwerte/UPDATEs, NULL-Auswahl, beide konkurrierenden Reihenfolgen und Schreiber-Rollback. Beide Varianten bestanden, ebenso vorhandene Kundenzugangs- und Adresslöschtests. Mehrere Läufe erreichten zunächst das dreisekündige Limit der Sperrbeobachtung. Die Diagnose zeigte den Worker im Zustand `Statistics`. Die winzigen Testtabellen verwenden nun persistente, vorab per ANALYZE ermittelte Statistiken ohne automatische Neuberechnung, damit die Prüfung gezielt Zeilensperren beobachtet. Anschließend bestanden zwei aufeinanderfolgende Absenderläufe und der Empfängerlauf. Diese Statistikoptionen gelten nur für die temporären Testtabellen; keine entsprechende Änderung am Anwendungsschema.

Offen: fachliche Prüfung der beiden verbleibenden Bezüge in Importhistorie/Fehlerprotokoll vor geeigneter Absicherung; Produktionsinventur und Bereitstellung. Keine Produktivänderung oder Nutzdatenkorrektur. Rückbau von 031 entfernt nur `fk_customer_routes_sender_address` und `fk_customer_routes_recipient_address`, verliert aber den zusätzlichen Referenzschutz.

## 23.09.2026 – Kundenzugangsadressen per Fremdschlüssel abgesichert

Lokale Migration 030 (`tenant-access-address-links.sql`) ergänzt persistierte generierte Referenzspalten für `customer_request_access_tokens.pickup_address_id` und `delivery_address_id`. Der Ausdruck `NULLIF(...,0)` erhält den bestehenden Wert 0 für die Unternehmens-Hauptadresse; NULL bleibt ebenfalls unverändert. Konkrete Adress-IDs werden mit `ON DELETE RESTRICT ON UPDATE RESTRICT` an die gemeinsamen `customer_addresses` gebunden. Die technische Projektion ist keine weitere Adresskopie und benötigt keine Mandantenzuordnung. Bestehende Prüfung der Unternehmenszugehörigkeit im Konfigurationsservice bleibt erforderlich und unverändert.

Die Migration ändert keine Nutzdaten. Nicht vorhandene konkrete Alt-Adressen lassen das gemeinsame ALTER scheitern; es gibt keine automatische Reparatur, Löschung oder Deaktivierung von Kundenzugängen. Vor einer späteren Produktivbereitstellung sind solche Altverweise gezielt zu prüfen. Produktive Migration/Deployment bleiben offen; keine Laufzeit-DDL-Erweiterung und kein externer Aufruf.

`customer_address_concurrency_mariadb_test.php pickup` und `... delivery` prüfen jeweils die echte Migration, Ablehnung verwaister Altwerte, Erhalt von 0/NULL, Ablehnung ungültiger UPDATEs sowie direkter Löschung einer verwendeten Adresse. Beide Prozessreihenfolgen und der Schreiber-Rollback sind mit tatsächlich beobachteten InnoDB-Sperrwartezeiten geprüft. Vorhandene Angebots-Parallelitäts- und Löschschutztests bestehen ebenfalls. Migration 030 lokal einmal ausgeführt, Wiederholung ohne weitere Migration. Nur isolierte synthetische Datenbanken verwendet.

Damit sind die zuvor offenen Kundenzugangs-Abhol-/Zustellbezüge im lokalen Schema abgesichert. Weitere Legacy-Adressspalten ohne Fremdschlüssel sind damit nicht pauschal freigegeben; deren Bestandsprüfung bleibt separat offen. Rückbau nur durch Entfernen der beiden benannten Fremdschlüssel vor den generierten Spalten; Originalspalten und ihre 0/NULL-Semantik dabei erhalten. Ein Rückbau entfernt den zusätzlichen Parallelitätsschutz.

## 23.09.2026 – Fehlende statische 503-Fehlerseite ergänzt

`public/_error/503.html` ergänzt die bereits in `public/.htaccess` konfigurierte Fehlerseite. Damit kann Apache die Einrichtungssperre ohne PHP-/Datenbankzugriff verständlich anzeigen, statt beim fehlenden ErrorDocument erneut zu scheitern. Die GlobalMind-Sperre und die Freigabeanforderungen bleiben unverändert. Regression `tests/tenant_domain_test.php` prüft zusätzlich, dass das konfigurierte Fehlerdokument als lesbare statische deutsche HTML-Datei vorhanden ist. Deploymenthinweise in Kapitel 32. Lokal vorbereitet; keine produktive Bereitstellung oder Serverkonfigurationsänderung.

## 23.09.2026 – Gleichzeitige Adresslöschung und Fremdschlüssel-Zuordnung geprüft

Neuer reproduzierbarer Integrationstest `tests/customer_address_concurrency_mariadb_test.php` auf der geschützten lokalen MariaDB: Zwei unabhängige PHP-Prozesse/Verbindungen konkurrieren um eine gemeinsame Adresse. Die Reihenfolge wird durch tatsächlich beobachtete InnoDB-Sperrwartezeiten bestätigt; der Test verwendet den echten `CustomerAddressDeleteService` und einen Angebotsbezug eines anderen Mandanten mit `ON DELETE SET NULL`.

Drei Fälle bestanden: (1) Zuerst gespeicherte Zuordnung: Löschung wartet und verweigert anschließend die Löschung, Adresse und Angebotsbezug bleiben erhalten. (2) Zurückgerollte Zuordnung: die wartende Löschung kann die unbenutzte Adresse entfernen. (3) Löschung zuerst: der parallele INSERT wartet und wird nach der Löschung mit Fremdschlüsselfehler 1452 abgewiesen; kein verwaister Vorgang entsteht. Bestehende Löschschutzregression ebenfalls bestanden.

Test erstellt ausschließlich eine zufällig benannte synthetische Datenbank, prüft Laufzeitmarker/Socket-only/Event-Scheduler und entfernt die Datenbank wieder. Keine Änderung am Laufzeitcode oder Produktivschema. Aufruf: `php tests/customer_address_concurrency_mariadb_test.php`; benötigt die lokale Test-MariaDB, PHP-Prozessstart und Leserecht auf InnoDB-Sperrmetadaten. Zeitlimits begrenzen Worker und Sperrwarteprüfung.

Grenze: Belegt ist das Verhalten für Fremdschlüsselbindungen, nicht für parallele Legacy-Verknüpfungen ohne Fremdschlüssel (beispielsweise die in Migration 264 nur indizierten Abhol-/Zustelladressen von Kundenzugängen). Deren reine Vorab-Verwendungsprüfung ersetzt keine Datenbankbindung oder abgestimmte Schreibsperre. Bestandsprüfung und gezielte Absicherung dieser Legacy-Pfade bleiben offen. Keine Produktivbereitstellung.

## 23.09.2026 – Löschschutz gemeinsamer Adressen über Mandantengrenzen geprüft

Die bestehende Adresslöschung prüft Referenzen unabhängig vom Mandanten. Dieses Verhalten ist bei gemeinsamen Stammdaten erforderlich und wurde unverändert beibehalten. `customer_address_delete_test.php` deckt jetzt zusätzlich ein ausgeblendetes Angebot in Mandant 2, einen Lead in Mandant 3 und historische Umsatzdaten in Mandant 4 an derselben gemeinsamen Adresse ab. Jeder verbleibende Bezug verhindert die Löschung; die Verknüpfungen und Stammdaten bleiben unverändert. Erst nach Entfernen aller Bezüge kann der bestehende Test die unreferenzierte Adresse löschen. Hauptdatensätze der Unternehmen bleiben erhalten.

Die Fälle laufen mit SQLite sowie dem vorhandenen Adapter für den MySQL-Metadatenzweig. Löschservice-, Controller- und Niederlassungsauswahlregression bestanden. Keine Änderung am Laufzeitcode, keine Migration, keine Produktivdatenlöschung und keine externe Synchronisation. Dies ist kein Nachweis gleichzeitiger Schreibzugriffe in MariaDB; insbesondere parallele Legacy-Schreibwege ohne Fremdschlüssel sind damit nicht zusätzlich abgesichert.

## 23.09.2026 – Einheitliche Auswahl aktiver gemeinsamer Niederlassungen

`CustomerAddressService::branches()` und `isValidBranch()` berücksichtigen nun `is_active`, soweit die Spalte vorhanden ist. Deaktivierte Niederlassungen werden weder angeboten noch für neue Angebots-/Ansprechpartnerzuordnungen akzeptiert. Die Bindung an das gewählte Unternehmen und den Adresstyp Niederlassung bleibt bestehen; kein Mandantenprofil ist erforderlich. Historische Empfängerauflösung (`applyOfferRecipient`) bleibt unverändert, damit gespeicherte Angebote ihre Adresse weiterhin darstellen können. Beim erneuten Speichern mit einer inzwischen inaktiven Niederlassung ist eine aktive Auswahl bzw. das Entfernen der Zuordnung erforderlich. Alte Schemas ohne Aktivspalte bleiben kompatibel; NULL wird wie im Lead-Lookup als aktiv behandelt.

Geprüfte Pflegewege: Kontaktbearbeitung und Adressbearbeitung laden/schreiben gemeinsame Stammdatensätze und prüfen die Unternehmens-ID. Diese Prüfung ergab keinen Anlass für mandantenspezifische Kopien. Die Erweiterung betrifft ausschließlich die bislang abweichende Niederlassungsauswahl. Regression `customer_branch_selection_test.php` prüft aktive/inaktive und fremde Adressen, falschen Typ, Statuswechsel, historische Darstellung sowie Schema-Kompatibilität. Bestehende Angebots-Kontaktregression, PHP-Syntax und lokale Angebots-Browserregression bestanden. Lokale Testkopie aktualisiert. Keine Migration, externen Synchronisationen oder Produktivbereitstellung.

## 23.09.2026 – Gemeinsame Muttergesellschaftssuche von operativen Statusfiltern getrennt

`CustomerLookupService::search()` verwendet für `/system/customers/search` auch im Mandantenmodus die bestehende gemeinsame Stammdatenabfrage. Diese liefert ausschließlich ID, Firmenname, Nummer, Ort und Anzeigetexte; keine Betreuung, Konditionen oder internen Notizen. Unternehmensbeziehungen können damit unabhängig vom mandantenspezifischen Sperr-/Archivstatus gepflegt werden. Benutzerrecht `customers.view`, gültiger Arbeitsbereich, Ausschluss der eigenen Firma sowie Trefferbegrenzung bleiben bestehen. Bestehende Suchfelder und Shippingnet-Kennungen der Stammdatensuche bleiben erhalten.

Die operative `TenantCustomerSearch` wurde in diesem Arbeitspaket nicht verändert; Angebots-/Lead-Auswahlen behalten ihre Statussperren. Regression am tatsächlichen Stammdaten-Endpunkt bestätigt gemeinsame Kandidaten trotz Sperr-/Archivstatus, Selbstausschluss und ausschließlich gemeinsame Ergebnisfelder. Hierarchieregression prüft Vorfahren/Nachfahren ohne Zusatzprofil, dieselbe Beziehung nach Mandantenwechsel und Zyklusverhinderung. Kundenprofil- und Lookup-/Reporting-MariaDB-Regressionen bestanden, einschließlich privater Werte und getrennter XLSX-Auswertungen. Keine Migration oder Produktivbereitstellung; lokale Testkopie aktualisiert.

## 23.09.2026 – Tagespreise: separat schaltbarer Gesamtpreis je Relation

Stückgut/LTL erhält eine dritte unabhängige PDF-Preisoption „Gesamtpreis je Relation“. Die Ausgabe steht direkt unter den zugehörigen Positionen und berücksichtigt Positionsmengen sowie eingegebene Relationsgesamtpreise. Bestehende Angebote bleiben unverändert, bis die neue Option aktiviert wird. Speicherung, normalisiertes Laden und Textausgabe berücksichtigen die Einstellung. Keine Migration erforderlich. Regressionen für alle acht Kombinationen der drei Preisoptionen, beide Frachtarten, mehrere Relationen, leere/Nullpreise und gespeicherte Einstellungen ergänzt.

## 22.09.2026 – Vorgänge auf gemeinsamen Kunden ohne Pflicht-Zusatzprofil

Lokale Migration 029 (`tenant-shared-customer-links.sql`) ersetzt die zusammengesetzten Kundenprofil-Fremdschlüssel bei Angeboten, Leads, Ausschreibungen, Kundendokumenten und Umsatzfakten durch Fremdschlüssel auf `customers(id)`. Die eigenständigen Mandanten-Fremdschlüssel und Bindungen an zugehörige Vorgänge bleiben erhalten. Keine Datenkopie, keine Änderung von Vorgangsmandanten oder privaten Konditionen/Notizen. Mandantenbezogene Skontostaffeln und Auditdaten bleiben an ihr Zusatzprofil gebunden. Bestehende Migrationen wurden nicht umgeschrieben.

`TenantCustomerRelation::belongsToRow()` prüft jetzt die gemeinsame Kundenexistenz; alle Aufrufer behalten ihre eigenständigen Mandanten-/Aktionsfilter. Reine Pflicht-Profil-Joins wurden aus Angebots-/Lead-Lesern, Objektberechtigung, Papierkorb, URL-Auflösung und öffentlicher Angebotsauflösung entfernt. Token-, Domain-, Rollen-, Objektumfang- und Papierkorbprüfungen bleiben bestehen. `TenantOfferAccess::customer()` und die Lead-Schreibprüfung verwenden optionale Zusatzprofile; ausdrückliche operative Statussperren bleiben wirksam. Ohne Zusatzprofil werden keine privaten Legacy-/Fremdmandantenwerte ergänzt. Das gemeinsame Kundenlogo benötigt ebenfalls kein Zusatzprofil.

Prüfung: Kundenprofil-/Migrationsregression bestätigt Vorgänge an gemeinsamen Kunden ohne Zusatzprofil sowie Ablehnung nicht vorhandener Kunden und Mandanten. Angebots-Workflowprüfung einschließlich PDF-Bildern, Lookup-/Reporting-/XLSX-Regression und die fünf Kundendetailbereich-Regressionen bestanden. Lead-Anlage/Lesen ohne Zusatzprofil und Zugriffssperre aus anderem Mandanten geprüft. Der lokale Angebots-Browsertest verwendet jetzt absichtlich keinen Zusatzprofildatensatz und besteht einschließlich Anlage, Bearbeitung, Kopieren/Versionieren und PDF-Erfassung. Fehlende eigene interne Notiz wird leer zurückgegeben, weiterhin nur mit passendem Recht. Alte Tests auf angeblich mandantenfremde gemeinsame Kunden wurden entsprechend berichtigt; Fremdvorgänge bleiben gesperrt.

Migration 029 lokal einmal ausgeführt, Wiederholung: null weitere Migrationen. Lokale Testkopie aktualisiert; keine Produktivbereitstellung oder weitere Mandantenaktivierung. Bei späterer Bereitstellung Migration 029 und Anwendungscode gemeinsam planen; kein einfaches Schema-Rollback nach Anlage von Vorgängen ohne Zusatzprofil, weil die alten zusammengesetzten Fremdschlüssel diese Daten ablehnen würden. Die frühere offene Pflicht-Kundenprofilbindung ist für die hier genannten Vorgangswege behoben. Weiter offen bleiben die separat dokumentierten fachlichen Erweiterungen, Firmenkontakt-Pflege und operative PDF-/Versandfreigabe.

## 22.09.2026 – Gemeinsame Unternehmenssuche ohne Pflicht-Mandantenzuordnung

`TenantCustomerSearch` setzt keinen Datensatz in `customer_tenant_relations` mehr voraus. Der weiterhin nach Arbeitsmandant gebundene LEFT JOIN liefert nur dessen optionale Betreuungswerte; fehlende Werte bleiben leer und werden nicht aus anderen Mandanten oder Legacy-Feldern übernommen. Der bisher irreführende Parameter `requireRelation` heißt jetzt `enforceOperationalStatus`. Ausdrückliche Sperr-/Archivstatus bleiben in operativen Auswahlen wirksam.

`TenantLeadLookupScope` prüft die Existenz des gemeinsamen Unternehmens und ausdrückliche operative Sperren statt einer Pflicht-Mandantenbeziehung. Damit funktionieren direkte und übergreifende Ansprechpartner-Suche sowie Kunden-/Niederlassungsadressen ohne zusätzliche Mandantenzuordnung. Aktive Ansprechpartner bleiben auf den ausgewählten Kunden beschränkt; inaktive Adressen bleiben ausgeschlossen. Angebotsauswahl, Arbeitsmandant und Aktionsrechte bleiben gesondert geprüft.

Prüfung: isolierte MariaDB-Regressionen `tenant_customer_relations_mariadb_test.php` und `tenant_lookup_reporting_mariadb_test.php` bestanden. Abgedeckt sind Suche per Text/ID, fehlende private Standardbetreuung, gemeinsame Kontakte/aktive Niederlassungsadressen, unbekannte Kunden, weiterhin getrennte Angebote, Statistiken und beide XLSX-Exporte sowie Arbeitsbereichs- und Statusprüfungen. Syntax geprüft. Keine Migration oder Produktivbereitstellung; lokale Testkopie aktualisiert.

Noch offen: Die Fremdschlüssel von Vorgängen und zusätzliche Leser/Schreibprüfungen setzen teilweise weiterhin `customer_tenant_relations` voraus. Die neue gemeinsame Suchbarkeit allein hebt diese Bedingungen nicht auf; Anlage/Bearbeitung eines Vorgangs ohne Zusatzdatensatz ist daher noch nicht durchgängig möglich. Nächster Schritt ist die koordinierte Umstellung dieser Datenbankbindungen und Aufrufer mit eigenen Regressionen. Gemeinsame Stammdaten und ihre Beziehungen werden nicht kopiert.

## 22.09.2026 – Auch Unternehmensbeziehungen sind gemeinsam

Projektvorgabe korrigiert: Unternehmen, Ansprechpartner, Adressen und deren Beziehungen/Zuordnungen sind mandantenübergreifend gemeinsam. Die pauschale Bezeichnung „mandantenbezogene Kundenbeziehung“ wurde in der aktuellen verbindlichen Klarstellung ersetzt. Frühere Festlegungen zu mandantenbezogenen Zusatzangaben und Geschäftsvorgängen bleiben separat beschrieben. Technischer Anpassungsbedarf an beziehungsabhängigen Zugangsfiltern ist im Auswirkungsregister erfasst; noch keine Laufzeitänderung oder Migration.

## 22.09.2026 – Gemeinsame Unternehmensstammdaten bestätigt

Unternehmen, Ansprechpartner und Adressen bleiben gemeinsame Stammdaten aller Mandanten. Mandantenbezogene Beziehungen und Geschäftsdaten bleiben getrennt. Die Abgrenzung zum eigenen Firmenkontaktprofil für Angebots-PDFs wurde in den Projektunterlagen und im lokalen Betriebshandbuch ausdrücklich dokumentiert; keine Umstellung oder Kopie der Kundenstammdaten.

## 22.09.2026 – Firmenkontaktprofil im erfassten Mandanten-PDF

`tenant_company_contacts` trennt Zentrale und Niederlassungen nach Mandant. Die lokale Migration 028 übernimmt ausdrücklich gespeicherte aktive Altwerte ausschließlich für Wenzel; fehlende Werte erzeugen kein Standardprofil. Keine Vererbung über Angebotsfirmen, Grunddesign oder andere Mandanten. Die Migration läuft nur über den geschützten lokalen Installer; einmal ausgeführt, Wiederholung ohne weitere Migration.

`TenantOfferPdfCompanyContact` erfasst das Profil nur bei einem Firmenkontakt-Baustein innerhalb der vorhandenen Lesetransaktion. Fehlende Profile, ungültiges JSON, leere Firmennamen und ungültige Feld-/Listenstrukturen werden abgewiesen. Der Stand enthält die Mandantenkennung und wird vom vorhandenen Fingerabdruck umfasst. Ausgabe über die bestehende Firmenkontakt-View mit erfasster Mandantenschrift; keine Live-Einstellungen und keine Ersatzwerte aus Signatur-/Absenderdaten. Zusätzlicher Inhalt in gesperrten Platzhaltern bleibt abgewiesen.

Prüfung: Regression für Wenzel-Übernahme, fremde/fehlende Profile, unveränderte erfasste Werte, Feldvalidierung, Niederlassungen und PDF ohne Live-Datenbankzugriff bestanden. Ansprechpartner- und bestehende Kontakt-Renderer-Tests, Syntaxprüfung und lokale Angebots-Browserregression bestanden; zweispaltige PDF visuell geprüft. Testkopie aktualisiert. Keine Produktivbereitstellung. Pflege-/Kopieroberfläche für diese Profile, Buchungskontakte und operative PDF-/Archiv-/Versandwege bleiben offen. Die bisherige globale Kontaktpflege aktualisiert das neue Profil nicht automatisch.

## 22.09.2026 – Detailbereich im lokalen Testsystem entsperrt

Die lokale CSP blockierte mit `frame-src 'none'` und `frame-ancestors 'none'` auch eigene Detailansichten. Beide Direktiven verwenden jetzt `'self'`; externe Einbettungen bleiben gesperrt. Nur der lokale Hilfsrouter wird angepasst. Bestehende Testkopien benötigen den aktualisierten Router und ein Neuladen der Hauptseite. Keine Migration oder Produktivbereitstellung. `offer_pane_browser_test.js` prüft den Detailbereich nun unter der tatsächlichen lokalen CSP. Betriebsanleitung: Kapitel 29. PHP-Syntax, Browserregression unter der lokalen CSP und `git diff --check` bestanden. Der laufende lokale Router wurde gezielt aktualisiert; der ausgelieferte HTTP-Header bestätigt beide Direktiven mit `self`.

## 22.09.2026 – Globale Tabellenmuster und Paginierung

Die Design-Musterseite zeigt die eigenständige Paginierung mit aktiver Seite, deaktivierter Richtung, Seitengröße und Auslassung sowie Standard-, Sortier- und angeschlossenen Tabellenkopf. Neue gemeinsame Klassen `wc-table-heading`, `wc-table-heading__title` und `wc-table__sort` ergänzen das globale Design-System. Die hellblaue Datensatzmarkierung ist einschließlich Tastaturfokus und mobiler Tabellenzellen zentral definiert; `wc-record-highlight` zeigt einen ausdrücklich markierten Datensatz.

Verbindliche Definitionen stehen in `_docs/grafik-und-designregeln.md`. Bereitstellung: Muster-View und gemeinsames CSS zusammen aktualisieren; dessen Assetversion wird im Layout automatisch über den Änderungszeitpunkt gebildet. Keine Migration oder Berechtigungsänderung. Die Musterlinks navigieren innerhalb der Referenzseite und führen keine fachlichen Aktionen aus.

Prüfung: PHP-Syntax und Browserregression bei 1920, 1440, 1024, 768 und 390 px bestanden; Tabellenanschlüsse, Fokusmarkierung und Paginierung geprüft. Desktop-Tabellen und mobile Paginierung visuell kontrolliert. Der Grafikrichtlinien-Check meldet weiterhin bestehende repositoryweite Risikosignale. Keine Produktivbereitstellung.

## 22.09.2026 – Erfasste Ansprechpartner im PDF-Kontaktbaustein

`TenantOfferPdfPersons` rendert ausschließlich explizite Angebots-Kontaktzuordnungen aus dem erfassten Stand. Angebotsweite `contact_pdf_roles_json` haben Vorrang; ein ausdrücklich leeres Array verwendet individuelle Sichtbarkeiten. Bei historischen Angeboten ohne Rollenstand werden gespeicherte Baustein-Rolleneinstellungen berücksichtigt. Fehlende/ungültige Sichtbarkeiten, unbekannte Rollen, fremde Zuordnungen und fehlende Kontaktstände werden abgewiesen. Die bestehende Gruppierung dedupliziert Personen anhand ihrer höchsten sichtbaren Rolle. Es werden keine globalen Kontaktlisten, Profilkontakte oder Verfasser automatisch ergänzt.

Die Kontaktprojektion erfasst zusätzlich Namen und Sortierung der direkt referenzierten Bereiche/Abteilungen. Nicht vorhandene direkte Zuordnungen bleiben leer; kaputte referenzierte Gruppen führen zum Abbruch. Mehrfach-Bereichsrollen werden nicht zusätzlich aufgelöst. Der Ansprechpartner-Renderer erhält die erfasste Mandanten-Grundschrift statt einer globalen Schriftabfrage. Der Kontakt-Überbaustein ist als struktureller Container angeschlossen; Firmen-/Buchungskontakte und zusätzlicher Text in gesperrten Ansprechpartner-Platzhaltern bleiben ausdrücklich nicht unterstützt.

Die Regression deckte außerdem einen unnötigen Live-Zugriff in der Kontakt-Typprüfung auf: `isCompany/isPersons/isBooking` luden zuvor sämtliche effektiven Bausteindaten und damit Lagerlogistik-Einstellungen. Sie verwenden jetzt unmittelbar die bereits maßgebliche Klassifizierung anhand des konkreten Bausteins. Die Typbedeutung bleibt unverändert; keine fachliche Datenauflösung zur Strukturklassifizierung.

Tests: `tenant_offer_pdf_persons_test.php` prüft Sichtbarkeit, Rollen-Vorrang, Deduplizierung, Gruppierung, ungültige/fremde Bezüge und echte PDF-Ausgabe ohne Live-Abfragen einschließlich Strukturberechnung. Bestehende Kontaktansicht-/Kontaktgruppen-/Struktur-/Signaturtests bestehen. Test-PDF visuell kontrolliert. Lokale Browserfixture prüft zusätzlich die erfassten Gruppierungsfelder. Keine Migration; lokale Testkopie aktualisiert. Firmen-/Buchungskontakte, weitere Spezialbausteine und operative PDF-/Archiv-/Versandwege bleiben offen. Keine Produktivbereitstellung.

## 22.09.2026 – Einstellungsdetails und richtlinienkonforme Aktionsfläche

Einstellungsdetailseiten erhalten über den gemeinsamen Seitenkopf den Button „Zurück zu den Einstellungen“. Die Einstellungslinks der Übersicht `/system/settings/offers` öffnen bei ausreichender Breite im vorhandenen rechten Detailbereich; auf schmalen Ansichten erfolgt normale Seitennavigation. Im Detailbereich bleibt der Zurück-Button erhalten und schließt ihn unter Beachtung ungespeicherter Änderungen. Abmelden und andere nicht als Einstellungsdetail markierte Links werden nicht zusätzlich abgefangen.

Die Aktionsfläche der Einstellungsübersicht steht ohne zusätzliche Formularumrandung bündig mit Seitenkopf und Inhalt und verwendet die gemeinsame dunkle Aktionsdarstellung. Bereitstellung: `app/Admin/SettingsNavigation.php`, `app/Admin/Layout.php`, `app/Views/settings/offers.php` und `public/assets/admin/offer-pane.js` zusammen mit dem aktuellen gemeinsamen Design-System. Die Assetversionierung im Layout erfolgt automatisch über den Änderungszeitpunkt der Datei. Keine Migration und keine neuen Berechtigungen.

PHP- und Browserregressionen prüfen Rücknavigation, Aktionsdarstellung, bündige Kanten, rechten Detailbereich, Wiederherstellung nach Neuladen, Schutz ungespeicherter Änderungen und mobile Navigation bei 2680, 1920, 768 und 390 px. Screenshots visuell geprüft. Keine Produktivbereitstellung.

## 22.09.2026 – Freigegebene verknüpfte Leistungsbezeichnungen im PDF-Stand

Der Ressourcenbestand unterstützt jetzt `service` für `offer_service_options`. Die lokale Migration `027_local_tenant_offer_services.sql` ordnet bestehende Katalogleistungen Wenzel zu; andere Mandanten erhalten keine automatische Freigabe. Später angelegte Leistungen benötigen eine ausdrückliche Ressourcenzuordnung. Diese Zuordnung ist noch keine repositoryweite Absicherung aller alten Katalogoberflächen.

`TenantOfferPdfServiceReferences` erfasst innerhalb der PDF-Snapshot-Transaktion ausschließlich ID und Titel der in gespeicherten Leistungszeilen verknüpften Katalogleistungen, nach Eigentums-/Freigabeprüfung. Maximal 500 unterschiedliche Bezüge. Der Stand enthält Mandantenherkunft und fließt in den Fingerabdruck ein. Fehlende oder unfreigegebene Bezüge sowie fehlende Titel führen zum Abbruch. Es werden keine Preise, Katalogketten oder vollständigen Serviceauswahlen automatisch übernommen. Wie bisher ist die verknüpfte Bezeichnung ein Zusatz zum gespeicherten Preis, keine Neukalkulation.

Der gemeinsame Preisrenderer akzeptiert optional eine explizit erfasste Referenzbezeichnung. Die interne Leistungsansicht verwendet diesen Weg; dadurch entfällt die bisherige Live-Katalogabfrage beim Rendern. Mandanten-/ID-Herkunft wird nochmals geprüft. Bestehende Aufrufer behalten ihr Verhalten. Titeländerungen verändern ältere erfasste Stände nicht; die aktuelle Freigabe wird bei jeder neuen Erfassung geprüft. Ein operativer Ausgabeweg muss seine Zugriffsprüfung weiterhin selbst durchführen und ist noch nicht aktiviert.

Tests: `tenant_offer_pdf_service_references_test.php` prüft Migration, Wenzel-Eigentum, ausdrückliche Freigabe/Entzug, unveränderte Titelstände, falsche Herkunft, Escaping und echte PDF-Ausgabe ohne Live-Abfragen. Leistungsstaffel-/Leistungsrenderer-Regressionen bestehen. Test-PDF visuell kontrolliert. Migration 027 ausschließlich lokal ausgeführt; GlobalMind und WeCombi bleiben deaktiviert. Keine Produktivmigration. Vollständige Katalogauflösung, Freigabeoberfläche für Leistungen, weitere Spezialbausteine und operative PDF-/Archiv-/Versandwege bleiben offen.

## 22.09.2026 – Gespeicherte Leistungsstaffeln in der internen PDF

`TenantOfferPdfServiceScales` prüft strukturierte Leistungsstaffeln vor Ausgabe. Unterstützt sind gespeicherte Zeilenlisten und JSON-Zeilenlisten mit Bezeichnung, Laufzeit, Preistext und Hinweis sowie deren bestehenden Aliasnamen. Widersprüchliche Aliaswerte, unbekannte Felder, verschachtelte Werte, ungültiges UTF-8 und übergroße Bestände führen zum Abbruch. Grenzen: 2000 Zeilen, 4000 Bytes je Feld und 2 MiB Staffeltext; die bestehende Gesamtgrenze des Leistungsstands gilt zusätzlich. Eine ausdrücklich leere `scale_rows`-Liste hat Vorrang vor alten `scale_json`-Werten. Pipe-/Editor-Importtexte bleiben gesperrt. Preistexte werden unverändert escaped ausgegeben, nicht neu kalkuliert.

Der interne Leistungsadapter übergibt einen expliziten Staffelrenderer an die gemeinsame Leistungsansicht. Laufzeiten verwenden die bestehende dreispaltige Darstellung; Zusatzleistungen erhalten dieselbe Darstellung unter ihrer Leistungszeile über die volle Tabellenbreite. Gruppen mit jeweils höchstens drei Staffelzeilen ermöglichen Seitenwechsel bei langen Beständen. Bestehende Aufrufer ohne diesen Renderer behalten ihr Verhalten. Keine Live-Katalog-, Tarif-, Schrift- oder Markendatenabfragen.

Tests: `tenant_offer_pdf_service_scales_test.php` prüft Aliasnamen, JSON, leere Listen, unbekannte/widersprüchliche Felder, Escaping, beide Leistungsansichten und mehrseitige PDF-Ausgabe. In der langen Test-PDF sind alle 120 Staffelzeilen genau einmal im extrahierten Text vorhanden. Normale Darstellung und Folgeseite visuell geprüft. Bestehende Leistungsservice-/Renderer- und Destinationsregressionen bestehen. Keine Migration; lokale Testkopie aktualisiert. Verknüpfte Katalogleistungen, Kontakt- und weitere Spezialbausteine sowie operative PDF-/Archiv-/Versandwege bleiben offen. Keine Produktivbereitstellung.

## 22.09.2026 – Obere Trennlinie am Tabellenkopf

Tabellen mit vorgelagerten Elementen erhalten zusätzlich zu geraden oberen Ecken eine obere Trennlinie im gleichen Stil wie die untere Linie des grauen Lead-Kopfbereichs. Gemeinsames Asset `public/assets/design-system/wc-design-system.css` bereitstellen; keine Migration. Browserregression prüft Linienbreite, -stil und -farbe sowie das Entfallen der Linie ohne vorgelagerte Elemente bei sechs Bildschirmbreiten.

## 22.09.2026 – Gespeicherte Laufzeiten und Zusatzleistungen in der PDF

`TenantOfferPdfServices` ergänzt ausdrücklich gespeicherte Leistungsdaten. Zusatzleistungen benötigen die bestehende Kennzeichnung als Angebotsstand (`offer_snapshot`/`offer_specific` bzw. entsprechende Angebotskennzeichnung). Titel, Laufzeit, Beschreibung, Preisart, Aufpreis, Mindestbetrag, Enthalten-Status und Länder werden aus den gespeicherten Zeilen übernommen. Keine automatische Auswahl aus zentralen Katalogen oder aktuellen Tarifen. Fehlende Zeilen bei ausgewähltem Katalog, verknüpfte Preisleistungen und Leistungsstaffeln bleiben ausdrücklich gesperrt.

Die bestehende Leistungsansicht akzeptiert optional erfasste Schriftgrößen und einen expliziten Beschreibungsrenderer. Der neue Adapter verwendet die Mandanten-Grundschrift und den geprüften Textadapter; bisherige Aufrufer behalten ihre Einstellungen. Damit entfallen globale Schrift-/Markenabfragen beim internen Rendern. Ungültige Preisarten, nichtnumerische Beträge, fehlerhafte Status-/Länderwerte, fehlende Leistungsbezeichnungen und übergroße Bestände brechen ab. Grenze: 500 Leistungen und 2 MiB Daten. Benötigte Ländernamen werden gemeinsam mit den Destinationsländern in derselben Snapshot-Transaktion erfasst und an den Fingerabdruck gebunden.

Tests: `tenant_offer_pdf_services_test.php` prüft Preise/Mindestbeträge, enthaltene Leistungen, Länder, Editor-Beschreibung mit Platzhaltern, Laufzeiten, Ländernamenerfassung, nicht unterstützte Bezüge und echte PDF-Ausgabe ohne Live-Abfragen. Bestehende Leistungsservice-/Renderer- sowie Destinations-/Staffelregressionen bestehen. Test-PDF visuell geprüft. Keine Migration, lokale Testkopie aktualisiert. Leistungsstaffeln, Katalogauflösung, Kontakt- und weitere Spezialbausteine sowie operative PDF-/Archiv-/Versandwege bleiben offen. Keine Produktivbereitstellung.

## 22.09.2026 – Gerade Tabellenköpfe unter vorgelagerten Elementen

Das gemeinsame Designsystem entfernt die oberen Eckradien von Tabellencontainern, wenn innerhalb derselben Fläche Elemente davor stehen, etwa die Zeitraum-Buttons der Leadliste. Tabellen ohne vorgelagerte Inhalte und die unteren Ecken behalten ihre Rundung. `public/assets/design-system/wc-design-system.css` bereitstellen; keine Migration oder Konfigurationsänderung. Designrichtlinie und Browserregression für gefüllte und leere Leadlisten angepasst.

## 22.09.2026 – Leadliste: kompakte Tabellenfläche

Die doppelte Überschrift „Leadübersicht“ mit Eintragszahl entfällt. Die Liste verwendet die gemeinsame Tabellenkarte ohne zusätzlichen Innenabstand; Zeitraum-Sprünge stehen kompakt links und entfallen bei leerer Liste. Die Gesamtzahl bleibt in der gemeinsamen Paginierung verfügbar. View `app/Views/leads/index.php` und `public/assets/admin/leads.css` (Version 17) gemeinsam bereitstellen. Keine Migration oder Konfigurationsänderung. Browserregression `lead_list_layout_browser_test.js`: gefüllte und leere Liste bei 320 bis 1920 px, bündige Flächen, volle Tabellenbreite und kein Seitenüberlauf. Bestehende Zeitraumtests bestehen.

## 22.09.2026 – Angebotsübersicht: Verwaltung rechts unten

Die Aktionsfläche bündelt „Einstellungen“, „Außendienst übernehmen“ und „Außendienst-Änderungsanforderungen“ unter dem aufklappbaren Button „Verwalten“ rechts unten. Der bisherige separate Einstellungsbutton und „Außendienst verwalten“ entfallen. Außendienstaktionen behalten ihre Berechtigungsprüfung, Bestätigung und CSRF-geschützte POST-Verarbeitung; der Mandantenmodus erhält keine zusätzlichen Verwaltungsaktionen. View `app/Views/offers/index.php` und `public/assets/admin/mobile-entity-lists.css` gemeinsam bereitstellen (Assetversion 14). Keine Migration oder Konfigurationsänderung. Browserregression prüft Position, Tastaturbedienung, mobile Darstellung und Berechtigungen.

## 22.09.2026 – Abhol-/Lieferadressen im internen PDF-Stand

`TenantOfferPdfDestinations` ergänzt strukturierte Abhol- und Lieferadressen mit der bestehenden zweispaltigen PDF-Ansicht. Es werden gespeicherte Adresstexte oder bereits erfasste freigegebene Vorlagenwerte verwendet; keine aktuellen Kundenadressen aufgelöst. Beide Adresshälften müssen vorhanden sein. Verschachtelte Werte, ungültige Länderkürzel, überlange Texte und zusätzliche unbekannte Adresshälften werden abgewiesen. Die bisherige Normalisierung bleibt erhalten, einschließlich AT als Standard bei leerem Land.

`TenantOfferPdfCountries` erfasst innerhalb derselben Snapshot-Transaktion ausschließlich die benötigten Ländernamen aus den gemeinsamen Länderstammdaten. `destination_countries` fließt in den PDF-Fingerabdruck ein; spätere Stammdatenänderungen verändern ältere Stände nicht. Fehlende Ländernamen führen zum Abbruch. Der Renderer verwendet ausschließlich diesen Bestand und die vorhandenen Pfeilsymbole, ohne globale Symboldateien oder externe Quellen nachzuladen. Einleitungs-/Nachtext, Nummerierung und Seitenumbrüche bleiben Teil der gemeinsamen Komposition.

Tests: `tenant_offer_pdf_destinations_test.php` prüft beide Adressen, Vorlagenwerte auch bei leerem Instanz-JSON, Ländernamenerfassung, Transaktionspflicht, unveränderte frühere Stände, Escaping, ungültige Daten und echte PDF-Ausgabe ohne Live-Renderabfragen. Bestehende Destinations-, Tabellen- und Staffeltests bestehen. Test-PDF visuell geprüft. Keine Migration; lokale Testkopie aktualisiert. Leistungs-/Kontakt- und weitere Spezialbausteine sowie operative PDF-/Archiv-/Versandwege bleiben offen; keine Produktivbereitstellung.

## 22.09.2026 – Anheften-Plus in Ansprechpartnerzeilen

Der reservierte Abstand für die Anheften-Aktion hat jetzt Vorrang vor tabellenspezifischen Zellabständen. Dadurch überlagert das Plus den Bearbeiten-Button in Ansprechpartnerzeilen nicht mehr, auch nach der Livesuche und auf schmalen Bildschirmen. Gemeinsame Designsystem-CSS bereitstellen; keine Migration. Browserregression: `contact_pin_layout_browser_test.js`.

## 22.09.2026 – Strukturierte Staffelbausteine in der internen PDF

`TenantOfferPdfScale` ergänzt strukturierte Staffeln einschließlich Treibstoffzuschlag. Instanzwerte und bereits erfasste freigegebene Vorlagenwerte werden mit der bisherigen Initialisierungsregel ausgewertet. `scale_rows_touched` verhindert die Wiederherstellung ausdrücklich geleerter Zeilen. Es werden keine aktuellen Treibstoffwerte, Tarifdaten oder globalen Einstellungen nachgeladen. Einleitungs-/Nachtext, Nummerierung und Seitenumbruchregeln bleiben in der gemeinsamen Komposition.

Die gemeinsame Tabellenprüfung wurde als `TenantOfferPdfTable::renderGrid()` wiederverwendbar gemacht. Staffelzeilen müssen explizite Zelllisten sein; überzählige Zellen, verschachtelte Werte, ungültige Überschriften und Bearbeitungsmarkierungen brechen ab. Null- und negative Werte bleiben erhalten. Leere Überschriftenlisten verwenden die bisherigen fachlichen Standardüberschriften. Treibstoff-Zusatzinfos (Quelle, Anpassungszeitpunkt, freie Felder) werden mit der bestehenden Ansicht ausgegeben; Quellenadressen sind ausschließlich Text, ohne Abruf.

Alte Text-/Editor-Importformate innerhalb von Staffelzeilen bleiben bewusst gesperrt und müssen vor Ausgabe in strukturierte Zeilen überführt werden. Reiner Pipe-Staffeltext wird nicht zusätzlich zur Tabelle gedruckt. Bei explizit geleerter Staffel wird er ebenfalls unterdrückt, damit gelöschte Werte nicht als Text wieder erscheinen. Ohne strukturierte Zeilen und ohne Löschmarkierung führt ein solcher Pipe-Importtext zum Abbruch. Andere fachliche Spezialbausteine bleiben unverändert gesperrt.

Tests: `tenant_offer_pdf_scale_test.php` prüft Vorlagenwerte, explizites Leeren, Null-/Negativwerte, Zusatzinfos, Textreihenfolge, ungültige Zeilen, Legacy-Abweisung und echte PDF-Ausgabe ohne Live-Abfragen. Tabellen-, Matrix-, Signatur- und bestehende Bausteinrenderer-Regressionen bestehen. Test-PDF visuell kontrolliert. Keine Migration, lokale Testkopie aktualisiert; keine operative PDF-/Archiv-/Versandfreigabe und keine Produktivbereitstellung.

## 22.09.2026 – Einheitlicher Verlauf nach Muster Aktionsbereich

Der Designsystem-Token `--wc-surface-action-background` verwendet den dunkelblauen Verlauf mit blauem Lichtakzent aus „Aktionsbereich“ der Design-Musterseite. Aktions-, Filter- und Fokusbereiche einschließlich Leadfilter sowie Design-Bereich und Public-Hero-Muster übernehmen diese Vorgabe; auch Detail-Aktionsbereiche verwenden den gemeinsamen Token ohne statusabhängige Hintergrundvarianten. `wc-design-system.css` bereitstellen, keine Migration oder Konfigurationsänderung. Designrichtlinie aktualisiert; Browserregression vergleicht die Flächen mit dem tatsächlichen Muster-Aktionsbereich bei fünf Bildschirmbreiten.

## 22.09.2026 – Hellblaue Auswahl bei geöffneten Datensätzen

Die Zeilenmarkierung eines im Detailbereich geöffneten Datensatzes verwendet ebenfalls Hellblau (`#e7f2ff`). Die bisherige separate grüne Zellfläche überdeckte die gemeinsame Tabellenmarkierung, unter anderem in der Leadübersicht. `public/assets/admin/offer-pane.css` bereitstellen; die bestehende Assetversionierung aktualisiert den Browsercache automatisch. Keine Migration oder Konfigurationsänderung. Browserregression: `record_highlight_browser_test.js` prüft zusätzlich Auswahl, Hover und Entfernen der Auswahl bei mobiler und Desktopbreite.

## 22.09.2026 – Ansprechpartner-Paginierung wie in der Kundenliste

Die Ansprechpartnerliste zeigt beide Paginierungen als eigenständige helle Bereiche außerhalb der Tabellenkarte. Trefferbereich, Seitengröße und Navigation verwenden weiterhin die gemeinsame Komponente; auch die Livesuche behält diese Anordnung. Die zusätzliche sichtbare Kontaktanzahl oberhalb der Tabelle entfällt zugunsten der Trefferzahl in der Paginierung. View gemeinsam mit dem bestehenden Designsystem bereitstellen; keine Migration oder Konfigurationsänderung. Struktur- und Browserregression prüfen initiale und nachgeladene Navigation.

## 22.09.2026 – Allgemeine Tabellenbausteine in der internen PDF

`TenantOfferPdfTable` verbindet allgemeine Tabellen mit der Dokumentkomposition. Gespeicherte Instanzwerte haben Vorrang; fehlende bzw. leere Tabellenwerte verwenden entsprechend dem bisherigen Tabellenverhalten ausschließlich die bereits erfassten und freigegebenen Vorlagenwerte. Die gemeinsame Tabellenansicht wird wiederverwendet. Es erfolgen keine Live-Vorlagen-, Tarif- oder Einstellungsabfragen. Einleitungs-/Nachtext, Überschrift und Seitenumbruchregeln bleiben Teil der gemeinsamen Komposition; Frachtmatrizen verwenden weiterhin ihren eigenen Renderer.

Strikte Prüfung vor Ausgabe: Überschriften und Zeilen müssen Listen sein, maximal 32 Spalten und 2000 Zeilen; Werte sind skalare UTF-8-Werte mit maximal 20000 Bytes je Zelle und 2 MiB insgesamt. Kürzere Zeilen erhalten leere Zellen. Überzählige Zellen, verschachtelte Werte, fehlende Überschriften bei vorhandenen Zeilen oder ungültige Daten führen zum Abbruch, statt Inhalte stillschweigend wegzulassen. Nullwerte und negative Beträge werden unverändert dargestellt. Zellinhalte werden escaped und entsprechend dem bisherigen Tabellenverhalten nicht als Platzhalter oder HTML ausgeführt.

Tests: `tenant_offer_pdf_table_test.php` prüft gespeicherte/erfasste Standardwerte, Vorrang, Null-/Negativwerte, Escaping, Textreihenfolge, ungültige Zeilen, längere Tabellen mit Seitenwechsel und null Live-Abfragen. Struktur-, Matrix-, Kundenvariablen-, Signatur- und bestehende Bausteinrenderer-Regressionen bestehen. Synthetische Test-PDF visuell kontrolliert. Keine Migration, lokale Testkopie aktualisiert. Staffel-, Leistungs-, Kontakt- und weitere Spezialbausteine sowie operative PDF-/Archiv-/Versandwege bleiben offen; keine Produktivbereitstellung.

## 22.09.2026 – Hellblaue Datensatzmarkierung

Gemeinsame Tabellenmarkierungen verwenden jetzt Hellblau statt Grün: Hover, Tastaturfokus verlinkter Zeilen und die temporäre Hervorhebung beim Rücksprung zu einem Datensatz. Fachliche Statusfarben bleiben unverändert. Designrichtlinie aktualisiert. Beide Stylesheets `admin-pro.css` und `wc-design-system.css` gemeinsam bereitstellen; keine Migration oder Konfigurationsänderung. Browserregression: `record_highlight_browser_test.js`.

## 22.09.2026 – Kundenkontakt-Platzhalter aus dem PDF-Stand

`TenantOfferPdfCustomerContacts` bündelt Zuordnung, Reihenfolge und Deduplizierung der erfassten Kundenkontakte für Deckblatt und Textvariablen. Expliziter Hauptkontakt steht zuerst, danach folgen primäre Zuordnungen, Sortierung und ID. Fremde Angebotszuordnungen, fehlende Kontakte und abweichende Kunden-IDs werden abgewiesen. Es erfolgt keine Live-Suche nach zusätzlichen Ansprechpartnern.

`TenantOfferPdfCustomerVariables` ergänzt Kontaktname, Kontakt-E-Mail, Nachname, kurze/formelle Anrede und Briefanrede samt bisherigen deutschen/englischen Aliasnamen und einfachen/doppelten Klammern. Mehrere Ansprechpartner werden gemeinsam angeredet; ohne Ansprechpartner gilt die bestehende allgemeine Anrede. Die bestehende fachliche Anredelogik wird wiederverwendet: `OfferTextVariableService::salutationFormal()` akzeptiert optional bereits erfasste Kontakte und verzichtet damit auf die Live-Auflösung. Bisherige Aufrufer behalten ihr Verhalten. Werte werden weiterhin kontextgerecht escaped; Angebotstitel werden nicht als akademischer Kontakttitel verwendet.

Die Prüfung direkter Benutzerplatzhalter hat die bisherige Aufgabenliste präzisiert: `user.name`, `user.email` und `user.signature` sind im Mail-Vorlagenkontext definiert, nicht im bestehenden Angebots-PDF-Platzhalterbestand. Für PDFs wird daher keine neue implizite Bedeutung als aktueller Benutzer oder Angebotsverfasser eingeführt. Ihre mandantenbezogene Umsetzung gehört zum späteren Versand-/Mailkontext; in der internen PDF bleiben sie ausdrücklich nicht unterstützt.

Tests: `tenant_offer_pdf_customer_variables_test.php` prüft Hauptkontakt, mehrere Kontakte, Deduplizierung, Aliasnamen, Escaping, fehlende/abweichende Zuordnungen, allgemeine Anrede und echte PDF-Ausgabe ohne Datenbankzugriffe. Bestehende Deckblatt-, Text-, Signatur-, Karten-, Kundenkontakt- und Textvariablenregressionen bestehen. Test-PDF visuell kontrolliert. Keine Migration; lokale Testkopie aktualisiert. Spezialbausteine, Inline-Signaturen und operative PDF-/Archiv-/Versandwege bleiben offen. Keine Produktivbereitstellung.

## 22.09.2026 – Versand-Erfolgskarte vorerst entfernt

Die Dashboard-Karte „Versendete Angebote“ mit Tagesbestwert beziehungsweise Durchschnittsvergleich wird vorerst nicht mehr geladen oder angezeigt. Die Berechnungslogik bleibt für eine spätere Wiederaufnahme erhalten. Die normalen Angebotskennzahlen und Erfolgskarten für angenommene Angebote bleiben bestehen. Keine Migration oder Konfigurationsänderung erforderlich. Regression: `dashboard_offer_achievement_test.php`.

## 22.09.2026 – Public-Hero-Muster mit Aktionsverlauf

Der Bereich „Public Hero“ auf der Design-Musterseite verwendet nun den gemeinsamen Verlauf `--wc-surface-action-background` statt der einfarbig dunklen Fläche. Designrichtlinie ergänzt; Browserregression vergleicht sowohl Design-Bereich als auch Public Hero mit der Aktionsfläche bei fünf Bildschirmbreiten. `design-patterns.css` und die Musterseiten-View gemeinsam bereitstellen; die Assetversion wurde auf 5 erhöht. Keine Migration oder neue Konfiguration erforderlich.

## 22.09.2026 – Aktionsverlauf für den Design-Bereich festgehalten

Der „Design-Bereich“ der Design-Musterseite verwendet über seine bestehende Klasse `w-actionbar` bereits den gemeinsamen Verlauf `--wc-surface-action-background`. Dieses Verhalten ist jetzt ausdrücklich in der Designrichtlinie verankert. Die Browserregression `design_patterns_width_browser_test.js` prüft zusätzlich den identischen Verlauf gegenüber der Aktionsfläche bei Desktop-, Tablet- und Mobilbreiten. Keine zusätzliche CSS-Sonderregel, Migration oder Konfigurationsänderung erforderlich.

## 22.09.2026 – Paginierung als eigenständiger Bereich in der Designrichtlinie

Die Leadübersicht („Meine Leads“) ist jetzt das verbindliche Referenzmuster für Paginierungen: eigener heller Bereich zwischen Filter-/Aktionsfläche und Liste, außerhalb der Inhaltskarte, mit bündigen Kanten und globalen Abständen. Trefferzahl und Seitengröße stehen links, Navigation rechts; eine zusätzliche untere Paginierung bleibt ebenfalls eigenständig. Mobile Umbrüche, aktive/deaktivierte Zustände und nachgeladene Ergebnisse sind berücksichtigt. Die bisherige Richtlinie zur eingebetteten flachen Werkzeugzeile wurde ersetzt und die Prüfcheckliste ergänzt. Reine Dokumentationsänderung; keine Migration oder Änderung der Oberfläche.

## 22.09.2026 – Gemeinsamer Verlauf für Filter- und Fokusbereiche

Die globalen Komponenten `wc-filter-surface` und `wc-focus-surface` verwenden denselben dunklen Verlauf wie die Aktionsfläche `w-actionbar`. Alle drei beziehen den Hintergrund aus `--wc-surface-action-background` im zentralen Designsystem. Bestehende Textfarben, Eingabeflächen und responsive Anordnung bleiben erhalten. Designrichtlinien aktualisiert; Bereitstellung der `wc-design-system.css` mit vorhandener Dateizeit-Versionierung genügt. Keine Migration oder Konfigurationsänderung erforderlich. Browserregression: `surface_gradient_browser_test.js`.

## 22.09.2026 – Kundennummer in der Ansprechpartnerübersicht

Unter `/system/customer-contacts` entfällt der Vorsatz „Kundennr.“ sowohl in der initialen Liste als auch in der Livesuche. Kundennummer und Ort werden weiterhin angezeigt. Keine Migration oder Konfigurationsänderung erforderlich. Bestehender Ansichtstest um die Darstellung ohne Vorsatz ergänzt.

## 22.09.2026 – Verknüpfte Benutzertexte und kombinierte PDF-Signaturen

`TenantOfferPdfUserSignatures` erfasst Signaturtexte verknüpfter Benutzer gesammelt für die tatsächlich erfassten Angebotskontakte, innerhalb derselben Snapshot-Transaktion. Die gemeinsame aktive Mitgliedschaftsregel (`TenantAccess::ACTIVE_MEMBERSHIP_SQL`) und die Kontakt-Mandantenzuordnung begrenzen die Auswahl. Fremde, gesperrte oder deaktivierte Benutzer sowie entzogene Mitgliedschaften werden ausgeschlossen. Bei mehreren zulässigen Benutzern gilt Name/ID als stabile Reihenfolge. Es werden nur Benutzer-ID, Kontakt-ID, Mandant und Text in den Stand übernommen. Keine automatische Benutzer-/Kontaktzuordnung, keine Schemaänderung und kein Mailadress-Fallback.

Der erfasste Benutzertext hat Vorrang vor dem Kontakt-Signaturtext. Ein nach Normalisierung leerer Benutzertext verwendet weiterhin den erfassten Kontakttext. Die Herkunft wird beim Rendern gegen Mandant und Kontakt geprüft; ältere Stände ohne ausdrücklich erfassten Benutzer-Signaturstand werden für Signaturen abgewiesen und müssen neu erfasst werden. Signaturtexte sind gemeinsam mit dem übrigen Stand an den Fingerabdruck gebunden. Während der Ausgabe erfolgen keine Live-Abfragen.

Die kombinierten Platzhalter `{wenzel.signature}`, `{wenzel_signature}` und `{wenzel_signatur}` (auch doppelte Klammern) verwenden die vorhandene zweispaltige Signaturansicht. Nur für PDF sichtbare Rollen-Kontakte werden aufgenommen, gleiche Kontakte dedupliziert. Beide Textspalten beginnen auf einer gemeinsamen Höhe; unterschiedliche Grafikhöhen und Versätze bleiben erhalten. Ein einzelner sichtbarer Kontakt wird einspaltig ausgegeben; ohne sichtbaren Kontakt erscheint nur die Grußformel, ohne globale Kontaktvorgabe. Explizite Rollenplatzhalter behalten ihr unabhängiges Sichtbarkeitsverhalten.

Tests: `tenant_offer_pdf_user_signatures_test.php` prüft Transaktionspflicht, aktive Konten/Mitgliedschaften/Mandanten, Kontaktentzug, fremde Zuordnung, Reihenfolge und unveränderliche Stände. Erweiterter Signaturtest prüft Benutzer-Vorrang, Herkunft, Deduplizierung, Sichtbarkeit, gemeinsame Grafikbox und echte PDF-Ausgabe ohne Datenbankzugriffe. Text-/Karten-/bestehende Signaturregressionen bestehen; kombinierte Test-PDF visuell geprüft. Lokale Angebots-Browserregression prüft die erweiterte Erfassung mit MariaDB. Keine Migration und keine operative PDF-/Archiv-/Versandfreigabe. Direkte Benutzerplatzhalter (`user.signature`), Inline-Signaturen und weitere Spezialbausteine bleiben offen.

## 22.09.2026 – Neutrale Dachzeile im gemeinsamen Seitenkopf

Der gemeinsame Seitenkopf benennt in der Dachzeile den fachlichen Bereich: etwa „Leads“ über „Meine Leads“, „Kunden“ oder „Angebote“. Die zentrale Zuordnung liegt in `App\Admin\PageHeaderContext`; „WeConnect“ bleibt nur Rückfall für unbekannte Bereiche. Explizite fachliche Dachzeilen bleiben erhalten. Designkatalog, Designrichtlinien und Testvorlagen sind angeglichen. Keine Migration oder Konfigurationsänderung erforderlich. Regression: `page_header_kicker_test.php`.

## 22.09.2026 – Rechter Detailbereich für alle internen Detailseiten

Der gemeinsame rechte Bereich öffnet jetzt die bestehenden Detail- und Bearbeitungsseiten aus allen internen Bereichen, einschließlich Ansprechpartnern und Preisanfragen. Die explizite Routenliste umfasst Kunden, Adressen, Angebote, Leads, Ausschreibungen, Dokumente, Newsletter, Benutzer, Rollen, Verbesserungsvorschläge und Umsatzbuchungen. Auch Links außerhalb von Tabellen und automatisch erkannte Tabellenzeilen verwenden ihn. Bestehende Objekt-IDs und Kunden-/Mandantenparameter bleiben erhalten. Anlage-, Aktions- und Downloadlinks behalten ihre bisherige Navigation.

Die Breitenregel (derzeit 2680 CSS-Pixel), Neuladen/Wiederherstellung, neuer Tab und Schutz ungespeicherter Eingaben gelten gemeinsam. Bei schmaleren Fenstern bleibt die normale Navigation bestehen; ein bereits offener Bereich wird zur Überlagerung. Die Einbindung erfolgt zentral über das vorhandene Frontend-Asset, ohne zusätzliche Route oder Änderung fachlicher Berechtigungen. `row-link.js` erhält Dateizeit-Versionierung. Gemeinsam ausliefern: `offer-pane.js`, `offer-pane.css`, `row-link.js`, `app/Admin/Layout.php` und die Ansprechpartnerlisten-View. Keine Migration oder neue Konfiguration. Regressionen: `detail_pane_global_browser_test.js`, `entity_pane_browser_test.js`, `offer_pane_browser_test.js`.

## 22.09.2026 – Rollen-Signaturen aus dem erfassten PDF-Stand

Die interne PDF-Kontaktprojektion erfasst jetzt zusätzlich Kontakt-Signaturtext, Grafikhöhe (mm/Legacy-px) und vertikalen Versatz. `TenantOfferPdfSignature` rendert Innendienst-/Außendienst-Signaturen aus expliziten Angebotszuordnungen und erfassten SVG-Bytes. Die vorhandenen Signaturansichten und Maßregeln werden wiederverwendet; Schriftgröße und Textfarbe stammen aus dem Mandantendesign. Bildgröße, Fingerabdruck, bereinigtes SVG und fehlende externe Verweise werden geprüft. Keine Live-Benutzer-, Kontakt- oder Dateiabfragen und keine automatische Verfasserzuordnung während des Renderns.

Ein ausdrücklich gesetzter Rollenplatzhalter ist unabhängig von der Sichtbarkeit des separaten Kontaktblocks. Ohne Außendienst wird der explizit zugeordnete Innendienst verwendet. Fehlt auch dieser, bricht die Ausgabe ab. Bei mehreren Rollenkontakten gilt die stabile Reihenfolge Sortierung/Name/ID. Leerer erfasster Kontakt-Signaturtext verwendet dessen erfasste Kontaktdaten; ein fehlender Textstand wird abgewiesen. Eine ausdrücklich als nicht vorhanden erfasste Signaturgrafik erlaubt reine Textausgabe, ein fehlender oder beschädigter Bildstand nicht.

`TenantOfferPdfRichText` verbindet Rollen-Signaturen mit der Dokumentkomposition. Unterstützt sind die deutschen/englischen Rollen-Aliasnamen als eigene Klartextzeile oder als alleiniger Platzhalter in einem Editor.js-Absatz, mit einfachen/doppelten Klammern. Signaturen innerhalb von Fließtext, Überschriften oder Listen bleiben gesperrt. Kombinierte Signaturen, Benutzer-Signaturen und der bisherige Vorrang von Signaturtexten verknüpfter Benutzer sind noch nicht angeschlossen. Dieser Teilstand ersetzt daher noch keine operative Signaturausgabe.

Tests: `tenant_offer_pdf_signature_test.php` prüft echte PDF-Ausgabe, SVG-Integrität, Escaping, Rolle/Fallback, ausgeblendeten Kontaktblock, Maße, Fehlerfälle, Editor-Reihenfolge und null Datenbankzugriffe. Bestehende Text-, Karten- und Signaturregressionen bestehen. Test-PDF visuell kontrolliert. Der lokale Angebots-Browsertest prüft zusätzlich die Erfassung geänderter Signaturtexte/-höhen, deren Fingerabdruck und unveränderte ältere Stände. Keine Migration, keine operative PDF-/Archiv-/Versandfreigabe und keine Produktivbereitstellung.

## 22.09.2026 – Seitennavigation ohne verschachtelte Kartenoptik

Die globale Paginierung erscheint innerhalb bestehender `wc-card`-, `w-card`- und UIkit-Karten als flache Werkzeugzeile ohne eigenen Rahmen, Schatten, Hintergrund oder seitliches Innenpolster. Das behebt die zusätzliche Kartenoptik oberhalb und unterhalb der Ansprechpartnerliste einschließlich nachgeladener Suchergebnisse. Eigenständig platzierte Paginierungen behalten ihre Fläche. Designrichtlinien ergänzt; Asset-Cache-Busting erfolgt über die vorhandene Dateizeit-Versionierung. Browser-Regression prüft Kartenkontexte, dynamische Ergebnisse, Tastaturzugriff und Überlauffreiheit bei 320, 390, 768 und 1280 px. Keine Migration oder Konfigurationsänderung erforderlich.

## 22.09.2026 – Erfasste Lagepläne in der internen Angebots-PDF

`TenantOfferPdfMapPages` validiert die erfassten Lagepläne nochmals gegen Mandant und Angebotskunde, eindeutige Karten-IDs, normalisierte Adresszeilen sowie PNG-Typ, Größe und Fingerabdruck. Grenzen entsprechen der Erfassung: höchstens 100 Karten, 10 MiB je Bild, 40 MiB insgesamt und 4096 Pixel je Dimension. Die Prüfung erfolgt vor PDF-Ausgabe. Keine Dateien, Kartendienste oder Geschäftsdaten werden dafür nachgeladen; Zugriffsrechte müssen weiterhin bei der internen Stand-Erfassung geprüft werden.

`TenantOfferPdfRenderer` hängt die Karten in erfasster Reihenfolge an, jeweils auf einer neuen Seite. Der vorhandene `AddressMapPdfService::write()` und die gemeinsame Kartenansicht werden wiederverwendet. Optionale Breiten- und Farbparameter erhalten das bisherige Verhalten bestehender Aufrufer. Neue Mandanten-PDFs verwenden die erfassten dunklen Flächen-/Oberflächenfarben, die bestehende Dokumentenschrift, Briefpapier und Fußzeilen. Bilder sind auf 180 mm Breite und 130 mm Höhe begrenzt; Legenden können auf Folgeseiten weiterlaufen. Nicht eingezeichnete Standorte einschließlich Hinweis bleiben erhalten.

Tests: `tenant_offer_pdf_map_pages_test.php` prüft echte PDFs, eigene Kartenseiten, mehrere Karten, Hochformat, 120 Adresszeilen, Mandanten-/Kundenabweichungen, doppelte IDs, fehlerhafte Bilder, Escaping, Farben und null Datenbankzugriffe. Bestehende Karten-PDF- und Lead-PDF-Regressionen bestehen. Synthetische Karten im Quer- und Hochformat visuell geprüft; letzte Adresse der langen Legende im PDF-Text nachgewiesen. Die frühere Abweisung sämtlicher Karten entfällt; andere nicht unterstützte Inhalte bleiben gesperrt. Keine Migration, keine operative PDF-/Archiv-/Versandroute und keine Produktivbereitstellung.

## 22.09.2026 – Kürzung langer Namen global zugelassen

Die Designrichtlinien erlauben global das Kürzen langer Personen-, Kontakt-, Firmen-, Unternehmens- und Ortsnamen mit Auslassungszeichen in Bedienoberflächen. Ein Umbruch ist dafür optional. Vollständige Werte bleiben in den Daten und zugänglich per Tooltip oder Detailansicht erhalten, auch für Tastatur- und Touch-Bedienung. Tabellenregeln, responsive Vorgaben und Prüfcheckliste wurden entsprechend angepasst; PDF-Vorgaben bleiben bestehen. Reine Dokumentationsänderung; keine Migration oder Konfigurationsänderung erforderlich.

## 22.09.2026 – Standard-Seitenheader in Designrichtlinien aufgenommen

Die verbindlichen Designrichtlinien unter `_docs/grafik-und-designregeln.md` definieren den hellen Seitenheader der Ansprechpartnerübersicht mit Kicker, Titel, Untertitel und rechts angeschnittenem Wenzel-Icon als zulässiges gemeinsames Standardmuster. Globale Flächenradien, Headerhöhen (160 px am Desktop, 220 px bis 960 px), zentrale Markenwerte und zugängliche lange Inhalte sind festgehalten. Die Verbote dekorativer Großflächen und Hintergrundgrafiken sowie die Prüfcheckliste berücksichtigen diese begrenzte Ausnahme. Reine Dokumentationsänderung; keine Migration oder Konfigurationsänderung erforderlich.

## 22.09.2026 – Zusammenhängende Zeiträume in der Leadübersicht

Die Einträge jeder geladenen Listenseite werden in „Aktuell / heute“, „Zukünftig“ und „Vergangen“ gruppiert; jeder belegte Zeitraum erhält genau eine Überschrift und ein eindeutiges Sprungziel. Heute und vergangene Aktivitäten sind absteigend, zukünftige Termine aufsteigend nach dem angezeigten Datum sortiert. Die bestehende Auswahl der Datensätze und Seiteneinteilung bleibt erhalten; die Gruppenzähler beziehen sich auf die aktuelle Seite.

`LeadListPeriodService` vereinheitlicht Gruppierung, Zählung und Datumsgrundlage. Wiedervorlagen aus Folgeaktivitäten verwenden das von der Abfrage ermittelte früheste Wiedervorlagedatum. Anzeige und Tagesgrenzen verwenden Europe/Vienna, einschließlich Sommerzeitwechsel und älterer Outlook-Zeitwerte. Keine Migration oder Konfigurationsänderung erforderlich. Regression prüft gemischte Einträge, gerenderte Überschriften/Sprungziele, Sortierung, Wiedervorlagen und Tagesgrenzen.

## 22.09.2026 – Interne Angebots-PDF aus dem erfassten Mandantenstand

`TenantOfferPdfDocument` verbindet Deckblatt, kanonische Struktur/Nummerierung, unterstützte Texte und gespeicherte Frachtmatrizen. `TenantOfferPdfRenderer` erzeugt daraus echte PDF-Bytes mit erfasstem Design, Kopf-/Fußzeilen, Seitenumbrüchen und Briefpapier aus den erfassten Bytes. Der Renderer prüft den Fingerabdruck; dieser ist eine Integritätsprüfung und ersetzt keine Zugriffsprüfung. Aufrufer dürfen ausschließlich intern autorisierte Datenstände übergeben. Während der Ausgabe erfolgen keine Live-Geschäftsdatenabfragen. Statische Schriftdateien und ein ausdrücklich übergebenes mPDF-Temporärverzeichnis werden weiterhin benötigt.

Der Umfang ist bewusst begrenzt: angehängte Lagepläne, separate Altpositionen/Preisaufschläge/Standorte und nicht unterstützte Spezialbausteine oder Platzhalter brechen die Ausgabe ab. Ungültiges Briefpapier wird nicht durch ein Dokument ohne Briefpapier ersetzt. Weitere fachliche Platzhalter, Signaturen, Medien und Spezialbausteine sind noch anzuschließen. Keine HTTP-Ausgaberoute, Archivierung oder Versandfunktion aktiviert; keine Migration oder Produktivbereitstellung.

Prüfung: `tenant_offer_pdf_document_test.php` erzeugt eine echte zweiseitige PDF, prüft Inhaltsreihenfolge, Seitenzahl, Briefpapierimport, Fingerabdruck, Abweisung nicht unterstützter Daten und null Datenbankabfragen. Text-, Matrix-, Deckblatt- und bestehende PDF-Renderer-Regressionen bestehen. Beide Testseiten mit Poppler gerendert und visuell kontrolliert.

## 22.09.2026 – Kunden und Leads im rechten Detailbereich

Kunden- und Leadlisten verwenden jetzt denselben rechten Detailbereich wie Angebote: ab der berechneten Breite von derzeit 2680 CSS-Pixeln öffnen Details und Zeilenaktivierung rechts. Schließen, neuer Tab, Wiederherstellung nach Neuladen, Bearbeitungsansicht und Schutz ungespeicherter Eingaben gelten für alle drei Listen. Die Kunden-Livesuche erhält den gespeicherten Detailzustand. Bestehende Routen und Zugriffsprüfungen bleiben maßgeblich; keine Migration erforderlich. Browser-Regression für Kunden/Leads sowie bestehende Angebotsprüfung.

## 22.09.2026 – Anwendungsadressen von /admin auf /system umgestellt

Sämtliche internen Routen, Navigationslinks, Formularziele und JavaScript-Endpunkte verwenden `/system`. Alte `/admin`-URLs werden mit HTTP 307 und unverändertem Querystring weitergeleitet; Methode und POST-Body bleiben erhalten. Authentifizierungsabläufe sind deklarativ an die vorhandenen Prüfungen angebunden. Alle 694 bisherigen Routendefinitionen wurden auf gleiche Zugriffsregeln und Mandantenfreigaben verglichen. Bestehende Microsoft-Redirect-URIs bleiben für die Entra-Kompatibilität erhalten. Deployment, Ausnahmen und Regression: Kapitel 34.

Technische Bootstrap-Ausnahme gemäß Architekturregel: `app/bootstrap.php` führt vor Session/CSRF die zentrale URL-Normalisierung aus; `public/index.php` passt ausschließlich die vorhandene Pfadnormalisierung und das bestehende 404-Linkziel an. Keine neue Fachlogik im Frontcontroller oder den Übergangs-Handlern; dort wurden lediglich URL-Literale umbenannt. Technische Quell- und Assetverzeichnisse behalten ihre Namen. Keine Migration, keine Änderung von Rollen oder externen App-Registrierungen; keine Produktivbereitstellung.

## 22.09.2026 – Wenzel-Icon als Hintergrund im Seitenheader

Die gemeinsamen Seitenheader zeigen das originale Wenzel-Icon rechts als übergroßes hellgraues Hintergrundmotiv. Die lokale SVG übernimmt die vorhandene Icon-Geometrie; Texte, Bedienelemente und die scrollbar erreichbaren langen Inhalte bleiben unverändert zugänglich. Browser-Regression prüft Hintergrund, Headerhöhe und Tastaturzugriff von 320 bis 1920 px. Keine Migration erforderlich.

## 22.09.2026 – Verlauf der Listen-Aktionsfläche wiederhergestellt

Das gemeinsame Designsystem erhält wieder den definierten Hintergrundverlauf der Aktionsfläche statt einer überschreibenden Vollfarbe. Damit erscheint der Verlauf auch in der Angebotsübersicht mit `scope=mine`. Browser-Regression prüft den berechneten Verlauf bei Desktop- und Mobilbreite. Keine Migration oder Konfigurationsänderung erforderlich.

## 22.09.2026 – Zweite Angebotsansicht nach Neuladen wiederherstellen

Die geöffnete Angebotsansicht wird im aktuellen Browser-Verlaufseintrag gespeichert und beim Neuladen erneut geöffnet, einschließlich Mandant, URL-Fragment und unterstützter Unteransicht. Explizites Schließen entfernt den Zustand. Andere Verlaufseintragsdaten bleiben erhalten; es werden keine Formularinhalte oder schreibenden Aktionen wiederhergestellt. Browser-Regression prüft Neuladen, Bearbeitungsansicht, kleinere Fenster, Schließen und unzulässige Wiederherstellungsziele.

## 22.09.2026 – Einheitliche Flächenradien und rahmenloser Angebotsbereich

Karten, Seitenheader sowie Listen- und Angebotsaktionsflächen verwenden den gemeinsamen Radius `--wc-radius-surface` statt unterschiedlicher Radiusstufen oder fest eingetragener 22 px. Der zusätzliche Rahmen des rechten Bereichs entfällt. Transparente eingebettete Seiten teilen den Elternhintergrund; große Angebots-/Kartenschatten werden an die gemeinsame Darstellung angepasst. Browser-Regression prüft Transparenz, Rahmenfreiheit und Reaktion auf geänderte globale Radien.

## 22.09.2026 – Angebotsheader ohne zusätzliche Leiste und globale Headerhöhe

Im rechten Angebotsbereich entfällt die vorgeschaltete Leiste „Angebot“. „In neuem Tab öffnen“ ersetzt ausschließlich dort den Übersichtsbutton; ein Schließen-Symbol steht daneben. Die normalen Einzelansichten behalten ihren Übersichtsbutton. Seitenheader erhalten eine gemeinsame Höhe von 160 px am Desktop bzw. 220 px bis 960 px, mit scrollbar erreichbaren langen Inhalten. Browser-Regression prüft Buttonposition, gleiche Headerhöhe, Eingabeschutz und Tastaturzugriff.

## 22.09.2026 – WeMail: HTTP 411 beim Antworten behoben

Der gemeinsame Graph-cURL-Transport setzt bei POST ohne Nutzdaten `Content-Length: 0`. Damit sind Antwort-/Weiterleitungsentwürfe und deren Versand korrekt gerahmt. Ein lokaler HTTP-Regressionstest reproduziert die bisher fehlende Längenangabe und prüft die vier Graph-Aktionen, JSON-Byte-Längen sowie POST/PATCH/GET/DELETE bei Handle-Wiederverwendung. Betriebshinweise in Kapitel 03; keine Migration oder Änderung der Microsoft-Berechtigungen.

## 22.09.2026 – Schreibtisch neben dem zweiten Seitenbereich

Bei geöffnetem Angebotsbereich erscheint der Schreibtisch automatisch daneben, sobald seine 292 px Breite und die globalen Abstände tatsächlich passen (aktuell ab 3012 CSS-Pixeln). Andocken und Rückkehr zum Fly-in berücksichtigen Größenänderungen sowie manuelles Öffnen und Schließen. Browser-Regression prüft die exakte Grenze 3011/3012 px, Abstände und Sichtbarkeit. Keine Migration.

## 22.09.2026 – Zusätzliche Schnellzugriffsbuttons entfernt

Die Textbuttons „Schnellsuche“ und „Mein Schreibtisch“ samt ihrer Zeile sowie der Link „Neuanlageprotokoll“ in der Kundenübersicht entfallen. Die Suche bleibt über das Navigationsicon und Strg/Cmd+K erreichbar. JavaScript setzt die entfernten Buttons nicht mehr voraus; der Schreibtisch öffnet weiterhin beim Anheften oder Ziehen. Die bestehende Superadmin-Protokollroute und Auditdaten bleiben erhalten. Keine Migration erforderlich.

## 22.09.2026 – Lead-Menü vereinfacht

Die Überschrift „Import & Eingang“ und der Untertext „Zuletzt aktualisierte offene Leads“ entfallen. „Dokumente“ steht in der zweiten Menüspalte vor den Importlinks. Ziele und Berechtigungen bleiben erhalten; keine Migration erforderlich.

## 22.09.2026 – Angebotsbereich, globale Seitenabstände und Schreibtisch-Fly-in

Die Angebotsliste öffnet Details ab der berechneten Breite von 2680 CSS-Pixeln rechts, während die Liste erhalten bleibt. Beide Bereiche haben 1280 px Inhalt, Außenränder und Zwischenraum jeweils 40 px. Globale responsive Abstandsvariablen gelten auch zwischen Navigation und Seitenheader sowie auf kleineren Fenstern. Der Schreibtisch startet geschlossen als Fly-in ohne eigene Spalte. Vorhandene Angebotsrouten und Zugriffsprüfungen werden wiederverwendet; keine Migration oder Änderung der Sicherheitsheader. Bedienung, Grenzen und Tests in Kapitel 33.

## 22.09.2026 – WeMail als Navigationsicon

WeMail steht als abgerundetes Mail-Icon direkt rechts neben der Schnellsuche. Der bisherige Desktop-Textlink entfällt; Berechtigung `customers.edit`, Ziel `/mail`, benanntes WeMail-Fenster und mobiler Menüeintrag bleiben erhalten. Regression prüft Position, Berechtigung sowie Desktop- und Mobilgeometrie.

## 22.09.2026 – Einheitliche Navigationsaktionen

Schnellsuche, Mandantenumschalter und Benutzermenü bilden rechts in der Navigation eine gemeinsame Gruppe mit 6 px Abstand. Alle drei verwenden 44 px hohe abgerundete Rechtecke. Das Benutzermenü bleibt auch mobil sichtbar; der mobile Menüknopf steht davor. Browser-Regression prüft Form, Abstände und Ausrichtung.

## 22.09.2026 – Textbausteine aus dem geprüften PDF-Stand

`TenantOfferPdfText` rendert normalen Text und einen ausdrücklich unterstützten Editor.js-Umfang: Absätze, Überschriften, Listen/Unterlisten, Checklisten und Trennlinien. `renderBlock()` verbindet die Ausgabe mit der erfassten Bausteinstruktur; deaktivierte, fehlende und noch nicht unterstützte Spezialbausteine werden abgewiesen. Bestehende Editor.js-Formatierung und Seitenumbruchmarker werden wiederverwendet. Keine globalen Variablen-, Kontakt-, Signatur- oder Dateiabfragen während der Textausgabe.

Platzhalter für Angebotsnummer, Titel, Projekt, Datum, Gültigkeit, Version und Empfängername werden aus dem Stand ersetzt, mit den vorhandenen einfachen/doppelten Klammern und gebräuchlichen deutschen/englischen Aliasnamen. Unbekannte Platzhalter, darunter noch nicht angeschlossene Benutzer-/Signaturvariablen, führen zum Abbruch. Ersetzte Werte werden im Editorinhalt escaped; Klartext bleibt Klartext und kann auch durch einen JSON-förmigen Kundenwert nicht nachträglich zum Editor-Dokument werden. Medien-/aktive HTML-Inhalte und unbekannte Editorbausteine werden nicht stillschweigend ausgelassen. Größen-/Verschachtelungsgrenzen begrenzen die Verarbeitung.

Listen laden ausdrücklich kein globales Markenbild. Der gemeinsame Editor.js-Helfer akzeptiert optional eine validierte Aufzählungsfarbe; der neue Adapter verwendet die Primärfarbe des erfassten Mandantendesigns. Bestehende Aufrufer behalten ihre bisherige Standardfarbe. Bild-/Link-Attribute gelangen nicht in den Textoutput; Inlineformatierung verwendet weiterhin den vorhandenen Sanitizer.

Tests: `tenant_offer_pdf_text_test.php` prüft Platzhalter, Plaintext-/Editor-Escaping, verschachtelte Listen, Mandantenfarbe, manuelle Umbrüche, deaktivierte Bausteine, nicht unterstützte Inhalte und null Datenbankzugriffe. Bestehende Editor.js-Sicherheits-, Angebotsinhalts- und Lead-Mail-Regressionen bestehen. Synthetische zweiseitige PDF mit mPDF erzeugt, mit Poppler gerendert und beide Seiten visuell geprüft.

Anschlussgrenze: Dies ist ein Textadapter für einzelne Bausteine. Vollständige Dokumentkomposition, weitere fachliche Platzhalter, Signaturen, Medien und Spezialbausteine sind noch offen. Keine operative PDF-/Archiv-/Versandroute geöffnet. Keine Migration oder Produktivbereitstellung; lokale Webkopie aktualisiert.

## 22.09.2026 – Ansprechpartnerliste ohne Sucherklärung und mit einheitlicher Paginierung

Die Zwischenüberschrift „Ansprechpartner suchen“ samt Erklärung entfällt. Auch die Paginierung der Livesuche verwendet jetzt die globale Darstellung mit dunkler aktiver Seite, zugänglichen Beschriftungen und den bestehenden Seitengrößen 25/50/100. Trefferzahl und Navigation oberhalb und unterhalb der Liste bleiben erhalten. Keine Migration erforderlich.

## 22.09.2026 – Schnellsuche auf Seitenbreite

Der globale Suchdialog übernimmt Breite und linke Kante des Seiteninhalts einschließlich responsiver Seitenabstände. Die bisherige Begrenzung auf 700 px entfällt. Browser-Regression prüft die Ausrichtung und Breite von 390 bis 2560 px sowie Suche und Filter. Keine Migration erforderlich.

## 22.09.2026 – Seiten grundsätzlich links ausgerichtet

Der gemeinsame Seitencontainer richtet Inhalt, Logo und Navigation links aus. Die zusätzliche Zentrierung bei geöffnetem Schreibtisch entfällt. Containerbreite und mobile Innenabstände bleiben erhalten. Browser-Regressionen prüfen die Ausrichtung bei verschiedenen Fensterbreiten sowie beim Schließen des Schreibtischs. Keine Migration erforderlich.

## 22.09.2026 – Ansprechpartner-Liste ohne Löschicon

Das Papierkorb-Icon entfällt aus der Ansprechpartner-Liste und ihren dynamischen Livesuche-Treffern. Löschen bleibt in der Detail-/Bearbeitungsansicht verfügbar. Dadurch entfällt die Überschneidung mit dem Plus zum Anheften. Verwaiste CSRF-Ausgabe der entfernten Listen-Löschaktion bereinigt; Synchronisierungsformulare behalten ihren Schutz. Regression prüft Listenaktionen und den bestehenden Detail-Löschablauf.

## 22.09.2026 – Position der Ansprechpartner-Aktionsfläche

Die gemeinsame Aktionsfläche mit Livesuche, Statusfiltern und Anlageaktion steht jetzt auf Seitenebene oberhalb der Ergebniskarte und Seitennavigation. „Alle Kontakte einreihen“ ist bei bestehender Berechtigung eine sekundäre Aktion in derselben Fläche. DOM-Regression prüft Position außerhalb der Karte, Reihenfolge und Zuordnung der Synchronisierungsaktion.

## 22.09.2026 – Ansprechpartner ohne dauerhaften Synchronisierungshinweis

Der dauerhafte Hinweis „Adressbuch-Synchronisierung aktiv.“ einschließlich Erklärung und Kontoadresse entfällt in der Ansprechpartner-Übersicht. Die Aktion „Alle Kontakte einreihen“, Synchronisierungslogik und ereignisbezogene Erfolgs-/Fehlermeldungen bleiben erhalten. Keine Migration. PHP-/DOM-Regression geprüft.

## 22.09.2026 – Mandantenvorschau und Suche in der Navigation

Bei deaktivierter Mandantenfunktion erscheint jetzt ein deaktivierter Umschalter „WZ“ mit Hinweis „demnächst verfügbar“. Er ändert weder Sitzung noch Arbeitsmandant. Der bereits aktivierte Mandantenbetrieb bleibt unverändert. Das Suchicon neben dem Umschalter öffnet die bestehende globale Schnellsuche; ohne verfügbaren Schreibtisch bleibt es deaktiviert. Desktop und Mobilansicht verwenden dieselben Bedienelemente. Keine Migration oder neue Konfiguration. Regression: Navigations-DOM sowie Schnellsuche im Browser.

## 22.09.2026 – Strukturregeln mandantenbezogen im PDF-Stand erfasst

`TenantOfferPdfRules` liest innerhalb der bestehenden lesenden Snapshot-Transaktion ausschließlich aktive Strukturregeln mit Eigentum oder ausdrücklicher Freigabe für den Mandanten. Der Ressourcenbestand unterstützt dafür `structure_rule`. Die lokale Migration `026_local_tenant_offer_structure.sql` ordnet vorhandene Regeln einmalig Wenzel zu; andere Mandanten erhalten keine automatische Freigabe. Neue Regeln nach dieser Migration benötigen ebenfalls eine ausdrückliche Ressourcenzuordnung. Bestehende Rechte-/Freigabedaten werden nicht pauschal erweitert.

Die fachliche Normalisierung der Hierarchie liegt gemeinsam in `OfferStructureService::canonicalRules()`. Sie arbeitet mit übergebenen Daten, ergänzt keine globalen Default-Regeln und löst keine Schema- oder Datenkorrektur aus. Legacy-Verbraucher verwenden weiterhin ihre bisherige Regelbeschaffung und dieselbe Normalisierung. Die PDF-Vorbereitung erfasst jetzt `structure_rules` sowie die daraus berechnete Struktur und Nummerierung; beides fließt in ihren Fingerabdruck ein. Die bisher dokumentierte Anschlusslücke bei der Regelerfassung ist damit geschlossen.

Fehlt eine benötigte Bereichs-/Überbereichsregel im freigegebenen Regelsatz, bricht `TenantOfferPdfStructure` ab. Ein bloßer technischer Standardwert ersetzt keine Mandantenfreigabe. Leere Regelsätze, doppelte Bereiche und übergroße Regelbestände werden ebenfalls abgewiesen. Keine implizite Freigabe über einen gemeinsamen Kunden oder eine freigegebene Bausteinvorlage.

Tests: neue MariaDB-Fälle in `tests/support/tenant_offer_pdf_rule_cases.php` prüfen Wenzel-Eigentum, explizite Freigabe an einen zweiten Mandanten, Entzug, Ausschluss fremder Regeln, unveränderte frühere Stände und lesende Transaktion. Strukturtest um entzogene Bereichsregel erweitert. Gesamte MariaDB-Angebotsworkflowprüfung, lokale Angebots-Browserprüfung einschließlich PDF-Vorbereitung, Struktur-/Nummerierungs-/Matrixregressionen bestehen.

Lokaler Betrieb: `php tools/local-test/prepare-tenant-foundation.php` führt Migration 026 ausschließlich nach Prüfung der synthetischen Laufzeitmarkierungen aus. Zweiter Lauf bestätigt null weitere Migrationen. Temporäre Migrationsdatei wird entfernt. Anschließend lokale Webkopie mit `python3 tools/local-test/prepare-web-copy.py --refresh` aktualisiert. Keine Produktivmigration und keine neue operative Mandantenaktivierung. Für Produktion ist weiterhin eine gesonderte Migration/Abnahme erforderlich.

Offen bleiben Text-/Spezialbausteine, vollständige Dokumentkomposition und operative PDF-/Archiv-/Versandrouten. Regel-Freigaben verwenden derzeit die interne Ressourcenregistrierung; eine eigene Verwaltungsoberfläche für Strukturregel-Freigaben ist noch nicht angeschlossen.

## 22.09.2026 – Reine Bausteinstruktur und Nummerierung für den PDF-Stand

Die bestehende Hierarchie-/Sortierlogik aus `OfferStructureService` ist in `OfferStructureLayout` ausgelagert. Sie verwendet einen ausdrücklich übergebenen Regelsatz. Der bisherige Service delegiert an dieselbe Implementierung mit seinen bisherigen Regeln; keine zweite abweichende Hierarchielogik. `OfferBlockNumberingService::visibleNumbers()` akzeptiert diesen expliziten Strukturkontext. `OfferBlockDataService::structureChildData()` liest nur die benötigten Kindzuordnungen; die bislang indirekt ausgelöste Expansion von Lagerlogistikdaten und globalen Einstellungen entfällt bei der Strukturberechnung.

`TenantOfferPdfStructure` prüft den internen Angebotsstand, bereitet Bibliotheksmetadaten ausschließlich aus erfassten/freigegebenen Katalogzeilen auf und berechnet Einheiten, sichtbare Nummern, geordnete Bausteine und Frachtbaustein-IDs. Deaktivierte Bausteine werden ausgeschlossen. Fehlende/fremde Eltern-/Kindbezüge, doppelte IDs, beschädigtes JSON, fehlende Katalogdaten und aktive Bausteine ohne strukturelle Ausgabe führen zum Abbruch. Der bisherige technische Zahlungsbedingungenbaustein bleibt entsprechend der bestehenden Fachregel unsichtbar.

`TenantOfferPdfMatrices::renderForStructure()` verbindet diese Reihenfolge mit der bereits geprüften Matrixauswahl und -darstellung. PDO-Wächter bestätigen für die Struktur und die kombinierte Matrixpipeline null Lese-/Schreibzugriffe; insbesondere keine Schema-/Hierarchiereparatur während der Ausgabe. Unterschiedliche explizite Regelsätze bleiben zwischen Aufrufen getrennt.

Wichtige Anschlussgrenze: `structure_rules` ist ein erforderlicher expliziter Teil des übergebenen internen Renderstands. Die bisherige `TenantOfferPdfPreparation` erfasst diesen Regelsatz noch nicht automatisch. Seine mandantenbezogene Freigabe/Standbindung ist vor dem operativen Anschluss umzusetzen; der neue Adapter fällt bei fehlenden Regeln nicht auf globale Einstellungen zurück. Deshalb bleibt die vollständige PDF-Ausgaberoute weiterhin gesperrt. Auch Text-/Spezialbausteine und vollständige Dokumentkomposition sind offen.

Tests: `tenant_offer_pdf_structure_test.php` (Hierarchie, Nummerierung, Regelisolation, Katalogauflösung, ungültige Bezüge, null Datenbankzugriffe); erweiterte `tenant_offer_pdf_matrices_test.php` (Struktur bis Matrixdarstellung). Bestehende Hierarchie-, Angebotsnummerierungs-, Bausteinnummerierungs-, Sortier-/Persistenz-, Katalogreihenfolge-, Kontaktstruktur- und Fracht-PDF-Renderer-Tests bestehen. Keine Migration oder Produktivbereitstellung; lokale Webkopie aktualisiert.

## 22.09.2026 – Einstellungen im Usermenü

„Einstellungen“ führt jetzt aus dem Usermenü (Initialen oben rechts) zur bestehenden Einstellungsübersicht. Mobil liegt der Link im persönlichen Benutzerbereich. Der bisherige Hauptmenüblock und die separate mobile Einstellungsliste entfallen. Sichtbarkeit folgt dem bestehenden Übersichtsrecht `offers.templates`, auch bei Rollenansicht; die Zugriffsregeln der Zielseiten bleiben bestehen. Keine Migration. DOM- und Browserregression prüfen Platzierung, Sichtbarkeit, Aktivmarkierung und Navigation.

## 22.09.2026 – Ansprechpartneranlage in der Aktionsfläche

Auf der Ansprechpartner-Übersicht steht „Ansprechpartner anlegen“ jetzt in der gemeinsamen Aktionsfläche mit Livesuche und Statusfiltern. Der Button führt weiterhin zum bestehenden Anlageformular. Keine Migration erforderlich; DOM-Regression prüft Platzierung und Formularziel.

## 22.09.2026 – Einheitliche Submenü-Kopfzeilen und dreispaltige Tools

Kunden und Leads zeigen die Menübezeichnung mit Beschreibung nun in einer eigenen Zeile über die volle Menübreite, analog zu Angebote. Erst darunter beginnen Menüpunkte, Import/Eingang und die dynamischen Einträge. Tools erhält ebenfalls eine volle Kopfzeile und drei ausgewogene Spalten; vorhandene Berechtigungen und die Reihenfolge der verbleibenden Links bleiben erhalten. Der Menüeintrag MSSQL-Firmenkontrolle entfällt sowohl am Desktop als auch im mobilen Menü. Die Fachroute selbst bleibt unverändert.

Keine Migration. Layout und `navigation-panel.css` gemeinsam ausliefern. DOM- und Browsertests prüfen volle Titelbreite, Spalten unter dem Titel, drei Tool-Spalten, Entfernung des MSSQL-Eintrags sowie weiterhin eingehaltene Rechte und Seitenbreiten.

## 22.09.2026 – Schnellsuche mit Artfiltern und festem oberen Rand

Die globale Schnellsuche bietet oben die Filter Alle, Kunden, Kontakte, Leads, Angebote und Ausschreibungen. Der Suchendpunkt akzeptiert den optionalen Parameter `type`; ohne Parameter werden wie bisher alle Arten gesucht. Ungültige oder mehrfach übergebene Arten werden abgewiesen. Die bisherigen Rechte- und Mandantenfilter gelten für jede Auswahl weiterhin.

Das Suchfenster beginnt mit festem oberen Abstand und wächst ausschließlich nach unten. Suchfeld und Filter bleiben sichtbar, nur der Trefferbereich scrollt. „Mein Schreibtisch“ richtet seine Oberkante am Seitenheader mit Seitentitel aus; beim Scrollen bleibt er unter der Hauptnavigation erreichbar. Größenänderungen werden nachgeführt. Keine Migration oder neuen externen Ressourcen.

Geprüft durch `workspace_controller_test.php` (alle Filter, ungültige Arten, unveränderte Zugriffsregeln), `workspace_search_browser_test.js` (Desktop/Mobil, konstante Suchfeldposition, Scrollen, leere Ergebnisse und Headerausrichtung) und bestehende Schreibtischregression.

## 22.09.2026 – Leads-Submenü mit drei Spalten

Links stehen die bisherigen Lead-Menüpunkte, in der zweiten Spalte „Import & Eingang“ und rechts „Aktuelle Leads“. Angezeigt werden die drei zuletzt aktualisierten offenen, sichtbaren Leads; bei gleicher Aktualisierung entscheidet die höhere ID. Abgeschlossene, stornierte, gelöschte und über einen individuellen geschlossenen Status beendete Leads entfallen. Mandanten- und Benutzerzugriffe werden über den bestehenden `LeadReadFilter` geprüft.

Der neue GET-Endpunkt `/admin/navigation/leads` verlangt `customers.view` und den aktuellen Arbeitsbereich. Beim Öffnen werden die Einträge neu geladen; fehlende Berechtigung, Ansichtswechsel und veraltete Arbeitsbereiche liefern keine Lead-Daten. Keine Verlaufsaufzeichnung für Leads, keine Migration. Regression: Drei-Spalten-Browserprüfung, bestehende Navigation, Controller-/Routenprüfungen und MariaDB-Test für Aktualisierungsreihenfolge, Begrenzung, Abschluss und Rechteentzug.

## 22.09.2026 – Submenüs in Seitenbreite und letzte Kundenaufrufe

Die Haupt-Untermenüs Kunden, Leads, Angebote, Tools und Einstellungen folgen links und rechts dem tatsächlichen Inhaltsbereich. Menübezeichnung und direkte Menüpunkte beginnen links; die Einstellungen und Angebotsgruppen behalten ihre fachliche Gliederung. Die separate Aktion „In neuem Tab öffnen“ und die mobile Navigation bleiben verfügbar.

Im Kundenmenü erscheinen bis zu drei zuletzt geöffnete Unternehmen und drei Ansprechpartner. Erfasst werden Unternehmensansicht/-bearbeitung, Ansprechpartnerbearbeitung und direkte Ansprechpartner-Anker im Kundenakt. Der Verlauf enthält nur IDs in der PHP-Sitzung, getrennt nach Benutzer und Mandant (Legacy separat), und endet mit der Sitzung. Wiederholte Aufrufe rücken nach vorne. Namen, Metadaten und Links werden bei jeder Anzeige über die bestehenden Zugriffsfilter neu geladen; archivierte/gelöschte oder nicht mehr berechtigte Kontakte entfallen. Ansichtswechsel/Impersonation zeigen keinen persönlichen Verlauf. Die neuen GET-/POST-Routen `/admin/navigation/recent` verlangen `customers.view`; POST zusätzlich CSRF und beide Methoden den aktuellen Arbeitsbereich.

Keine Datenbankmigration, neuen Secrets oder externen Runtime-URLs. Bereitstellung siehe Abschnitt „Submenüs in Seitenbreite“ in `05-deployment-und-updates.md`. Regressionen: `recent_navigation_test.php`, `recent_navigation_controller_test.php`, `navigation_panel_browser_test.js`, bestehende Submenütests, deklarative Routen-/Mandantenregeln und `workspace_mariadb_test.php` für die wiederverwendeten Datenfilter.

## 22.09.2026 – Gespeicherte PDF-Matrizen eindeutig den Bausteinen zuordnen

`TenantOfferPdfMatrixSelection` und `TenantOfferPdfMatrices::renderForBlocks()` ergänzen den Matrixadapter um die Auswahl aus bereits erfassten Ständen. Der Aufrufer übergibt die Frachtbaustein-IDs ausdrücklich in der zuvor ermittelten Dokumentreihenfolge; der Adapter erhält diese Reihenfolge. Er berechnet noch keine neue globale Bausteinstruktur oder Nummerierung.

Auswahl entsprechend dem bisherigen gespeicherten Matrixpfad: direkte Bausteinzuordnung hat Vorrang, innerhalb der Kandidaten neuester `updated_at`-Stand, bei Gleichstand höchste ID. Nur ohne direkte Matrix wird eine unzugeordnete gespeicherte Angebotsmatrix anhand der im Baustein gespeicherten Tarifreferenz gewählt. Es gibt keinen Rückfall auf aktuelle Tarifpreise. Dieselbe unzugeordnete Matrix darf nicht implizit für mehrere Bausteine verwendet werden; eine solche Mehrdeutigkeit verlangt eine ausdrückliche Zuordnung. Fehlende Matrix, fremde/defekte Bezüge, doppelte Baustein-IDs oder ungültige Zeitstände führen zum Abbruch. Deaktivierte Bausteine bleiben ausgeschlossen. Eine fehlerhafte neueste Matrix wird nicht durch ältere Preise ersetzt.

Nur die Zeilen/Zellen der gewählten Matrizen werden an den bestehenden reinen Renderer übergeben. Eine effektive Legacy-Bausteinzuordnung gilt ausschließlich für den abgeleiteten Renderinput; weder Datenbank noch originaler Snapshot werden verändert. Der ursprüngliche Fingerabdruck wird nicht als Fingerabdruck der abgeleiteten Daten weitergereicht. Keine Live-Datenbankabfragen.

Regression in `tests/tenant_offer_pdf_matrices_test.php`: direkte/neueste Auswahl, ID-Gleichstandsregel, Aufruferreihenfolge mit zwei Bausteinen, ältere Zuordnung ohne Baustein-ID, Mehrdeutigkeit, doppelte/unbekannte IDs, deaktivierte Bausteine, unveränderter Quellstand und kein Rückfall bei ungültigen neueren Preisen. PDO-Wächter bestätigt null Abfragen.

Offen bleiben Ermittlung der vollständigen Bausteinstruktur aus dem Datenstand, Text-/Spezialbausteine, Legacy-Frachtzeilen und vollständige PDF-Komposition. Die Änderung öffnet keine HTTP-Route und erzeugt keine operativen PDF-Archive. Keine Migration oder Produktivbereitstellung.

## 22.09.2026 – Gespeicherte Angebotsmatrizen ohne Live-Tarifzugriff rendern

`TenantOfferPdfMatrices::render()` verarbeitet den intern erfassten PDF-Datenstand und liefert pro gespeicherter Angebotsmatrix ihre ID, Bausteinzuordnung und HTML über die bestehende `OfferFreightPdfRenderer`-Darstellung. Preise, Zeilen und Zonen stammen ausschließlich aus `offer_freight_matrices`, `offer_freight_matrix_rows` und `offer_freight_matrix_cells` im Stand. Aktuelle Tarifpreise, globale Katalogbeschriftungen oder Legacy-Frachtzeilen werden nicht nachgeladen. Die Matrixdarstellung ist ein interner Adapter, noch keine vollständige PDF-Ausgaberoute und noch nicht in die Dokumentreihenfolge eingebaut.

Prüfungen: Angebots-/gegebenenfalls expliziter Mandantenbezug, Bausteinzuordnung, Zeilen-/Zellenbezüge, doppelte Zellen, Zonenbeschriftungen und Währung. Nullpreise sind sichtbar, negative Preise bleiben erhalten, fehlende Zellen ergeben einen Gedankenstrich; NULL/ungültige gespeicherte Preise werden abgewiesen. Leere Matrizen und widersprüchliche Währungen werden nicht stillschweigend ausgegeben. Deaktivierte Bausteine werden nicht gerendert. Kundenbezogene Grunddaten aus dem gespeicherten Baustein haben Vorrang vor den ergänzenden Matrixwerten; Dimensionen aus den gespeicherten Assistentenfeldern bleiben berücksichtigt. Die Währung steht ausdrücklich über der Tabelle.

`tests/tenant_offer_pdf_matrices_test.php` prüft die Ausgabe, Grunddatenvorrang, Escaping, Referenzfehler, Mandantenabweichung, beschädigtes JSON und vollständiges Schema. Ein PDO-Wächter bestätigt null Datenbankzugriffe; abweichende Katalogpreise ändern die Ausgabe nicht. Synthetische Matrix mit Nullpreis, negativem Preis und fehlender Zelle mit mPDF erzeugt, mit Poppler gerendert und visuell geprüft. Der vorhandene Fracht-PDF-Renderer bleibt unverändert.

Offen: fachliche Auswahl und Reihenfolge bei mehreren Matrixständen je Baustein, Legacy-Frachtzeilen, ergänzende erfasste PLZ-Beschriftungen sowie Inhaltsbausteine und vollständige Dokumentkomposition. Der Adapter gibt einzelne Matrizen zurück und trifft noch keine implizite Auswahl eines neuesten Standes. Keine neue Migration, keine operative PDF-/Versandfreigabe und keine Produktivbereitstellung.

## 22.09.2026 – PDF-Deckblatt aus erfassten Empfängern und Kontakten

`TenantOfferPdfCover` verwendet die vorhandene Deckblatt-View mit ausdrücklich aufbereiteten Werten aus `TenantOfferPdfPreparation`. Empfänger/Niederlassung, Adresse, Hauptkontakt und weitere zugeordnete Kundenkontakte stammen aus dem geprüften Stand. Kontakte werden anhand ihrer ID dedupliziert; der Hauptkontakt steht zuerst. Interne Innendienst-/Außendienstkontakte erscheinen ausschließlich bei entsprechender expliziter Rollen- und PDF-Sichtbarkeitszuordnung (`show_on_pdf`, nur bei NULL/fehlendem Wert `show_on_offer`). Kein Rückfall auf Autoren, globale Kontaktlisten oder aktuelle Benutzer. Mehrere sichtbare Kontakte derselben Deckblattrolle werden deterministisch nach Sortierung, Name und ID auf einen Kontakt reduziert, entsprechend dem bisherigen einzelnen Rollenplatz.

Der Ländername wird innerhalb der Snapshot-Transaktion aus dem gemeinsamen Länderkatalog erfasst; ohne verfügbaren Namen bleibt der gespeicherte Ländercode erhalten. Der Renderer lädt diesen Katalog nicht erneut. Das Kundenlogo verwendet die bereits geprüften Bildbytes als Data-URI; Größe, MIME-Allowlist und Inhaltsprüfsumme werden abgeglichen. Keine Pfad-/Netzzugriffe im Deckblattadapter. Datum/Gültigkeit werden als TT.MM.JJJJ ausgegeben; fehlendes Datum bleibt leer, ungültiges Datum führt zum Abbruch. Explizite Datumswerte in der gemeinsamen View vermeiden den bisherigen Uhrzeit-Fallback für den neuen Pfad; alte Aufrufer bleiben kompatibel.

Die gemeinsame Standvalidierung liegt in `TenantOfferPdfLayout::assertStand()` und wird von beiden Adaptern genutzt. Das erzeugte `cover_html` gehört zum PDF-Fingerabdruck. Es enthält in diesem Schritt noch keine Einleitung oder Signatur und erzeugt allein keinen automatischen Seitenumbruch; die spätere Inhaltskomposition übernimmt diese Entscheidung.

Tests: `tenant_offer_pdf_cover_test.php` prüft Kontaktzuordnung und PDF-Sichtbarkeit einschließlich Legacy-Sichtbarkeitsfeld, Deduplizierung, Niederlassung, Logo-Bytes, Datum, Ländername, Escaping, fehlende/fremde Kontakte und ungültige Bildstände. Layout-, bestehende Dokument-/Generierungsrenderer- und PDF-Datenservice-Tests sowie die vollständige synthetische MariaDB-Angebotsworkflowprüfung bestehen. Eine synthetische Deckblatt-PDF wurde mit mPDF erzeugt, über Poppler gerendert und visuell geprüft.

Abschluss: Auch der lokale Angebots-Browserablauf einschließlich vollständiger PDF-Vorbereitung besteht. PHP-Syntax, Dokumentationsprüfung und `git diff --check` ohne Befund.

Betrieb: lokale Webkopie aktualisiert, keine Migration oder Produktivbereitstellung. Die vollständige Angebotsausgabe mit Inhaltsbausteinen, Kalkulationstabellen, Einleitung/Signaturen und Archivierung bleibt offen. Der neue Adapter ist keine Freigabe alter PDF-/Versandrouten.

## 22.09.2026 – Seitenbreite der Design-Musterseite

Die Design-Musterseite bleibt innerhalb des gemeinsamen Admin-Containers (maximal 1360 px einschließlich Seitenabständen). Ihre automatische Rasterspalte hatte sich an der Mindestbreite der Beispiele orientiert und die Inhaltsblöcke über den Seitenkopf hinaus verbreitert. Das Raster verwendet jetzt `minmax(0, 1fr)`; Musterbeschriftungen und Header-Beispiele umbrechen innerhalb der verfügbaren Breite. Diagramme und Tabs behalten ihre vorgesehenen lokalen Scrollbereiche. CSS-Assetversion auf 4 erhöht; keine Migration, Konfigurationsänderung oder Produktivbereitstellung.

Regression: `tests/design_patterns_width_browser_test.js` rendert die echte View mit synthetischen Daten und prüft bei 1920, 1440, 1024, 768 und 390 px die bündigen Abschnittsgrenzen sowie überstehende Inhalte. PHP-Syntax und Design-System-Audit erfolgreich.

## 22.09.2026 – Kundenoberfläche an Designvorgaben angeglichen

Gemeinsamer Admin-Seitenheader und Aktionsleisten verwenden kompakte, einfarbige Flächen ohne dekorative Kreise, Verläufe und große Schatten. Die Korrektur erfolgt im zentralen Design-System und betrifft alle Adminseiten mit diesen Komponenten. Die Kundenliste nutzt das dort dokumentierte erweiterte Filterraster mit bündigen Labels, getrennten Filteraktionen und vollbreiter Hauptaktionszeile; die Außendienst-Livesuche bleibt erhalten. Die Dachzeile der Unternehmensdetails lautet „Unternehmen“. Asset-Version der Kundenliste erhöht; zentrale Assets besitzen bereits dateibasiertes Cache-Busting. Keine Migration oder Konfigurationsänderung.

Prüfung: Kundenliste im Browser bei 1440, 900 und 390 px mit echter Picker-Initialisierung, kombinierter Filterung, Export und Leerzustand; Desktop/Mobil visuell geprüft. Angebotslisten-Browserregression sowie Kundenexport-, Pagination-, Tags-, Livesuche- und Detailstrukturtests erfolgreich. Design-System-Audit und PHP-Syntax erfolgreich. Der Grafikrichtliniencheck meldet weiterhin bekannte repositoryweite Bestandssignale; keine vollständige Bereinigung anderer Oberflächen. Keine Produktivbereitstellung.

## 22.09.2026 – PDF-Seitenlayout aus dem Mandanten-Datenstand

`TenantOfferPdfLayout` erzeugt Schrift-/Überschriften-CSS, Kopftext und Fußzeile ausschließlich aus dem erfassten Design und Empfänger-/Angebotsstand. Keine Datenbank-, Uhrzeit-, Datei- oder globalen Einstellungsladevorgänge im Adapter. Mandant, Angebots-ID, Empfängerbezug, vollständiges Design und Angebotsdatum werden validiert. Ein leeres Datum bleibt leer; ein leerer Fußtext wird nicht durch globale Texte ersetzt. Platzhalter für Nummer, Kunde und Datum unterstützen deutsche/englische Namen und einfache/doppelte Klammern. Texte werden HTML-escaped; mPDF-Seitenzahlen bleiben erhalten. Die private Vorbereitung nimmt das Layout in ihren Fingerabdruck auf.

Die bestehende Styles-View gab bislang das aufgebaute CSS nicht aus. Sie gibt es jetzt aus; vorhandene Renderer erhalten dadurch ihr vorgesehenes Stylesheet. Die gemeinsame Fußzeilen-View akzeptiert die explizite Mandanten-Textfarbe, mit unverändertem Legacy-Standard bei alten Aufrufern. Die bestehenden Templates werden weiterverwendet.

Noch nicht mandantenkonfigurierbare Geometrie ist ausdrücklich als Rendererregel festgelegt: Seitenränder 15 mm links/rechts, 20 mm oben/unten; Matrix-Zellenabstand 2 mm, Signaturschrift entspricht der Grundschrift. Es gibt keinen Rückfall auf globale Layoutwerte. Weitere Blockdarstellung, abgeleitete Kontakte, Kalkulationstabellen und Signaturen müssen noch vom alten Renderer entkoppelt werden; dies aktiviert noch keine vollständige Angebots-PDF-Erzeugung, Archivierung oder Versandroute.

Prüfung: `tests/tenant_offer_pdf_layout_test.php` prüft zwei getrennte Designs, wiederholbar gleiche Ergebnisse, leere Werte, Escaping, Datum-/Mandanten-/Empfängerfehler und tatsächlich ausgegebenes CSS ohne Datenbank. Mit `TENANT_LAYOUT_TEST_PDF=/private/tmp/weconnect-tenant-layout-test.pdf` erzeugt der Test optional eine ausdrücklich synthetische zweiseitige mPDF-Datei; beide Seiten wurden mit Poppler gerendert und visuell geprüft (Schrift, Tabelle, Sonderzeichen, Kopf-/Fußzeile und Seitenzählung). Bestehende PDF-Dokument-/Renderer-/Generierungs-/Strukturtests bestehen. Keine neue Migration, kein Produktivdeployment; lokale Webkopie aktualisiert.

Abschluss: Auch die vollständige synthetische MariaDB-Angebotsworkflowprüfung und der lokale Angebots-Browserablauf einschließlich PDF-Vorbereitung bestehen. Dokumentationsprüfung und `git diff --check` ohne Befund.

## 22.09.2026 – Zugeordnete Lagepläne im Angebots-PDF-Datenstand

`TenantOfferPdfMaps` erfasst ausdrücklich über `offer_address_maps` zugeordnete Lagepläne innerhalb der bestehenden lesenden Snapshot-Transaktion. Angebotsaktionsrecht und Objektumfang werden geprüft; bei zugeordneten Plänen ist zusätzlich die konfigurierbare Dokumenten-Lesestufe erforderlich. Jeder Plan muss zum aktiven Mandanten und Angebotskunden gehören. Fehlende/fremde Beziehungen werden nicht stillschweigend ausgelassen. Keine neuen festen Rollenrechte.

Die gespeicherten Adresszeilen werden über die vorhandene Normalisierung validiert. Zulässig sind ausschließlich bestehende 48-stellige Hex-Dateinamen mit PNG-Endung unter `storage/customer_address_maps`; der gemeinsame Dateileser weist Traversal, Symlinks, fehlende und nicht reguläre Dateien ab. PNG-Kennung/Bildformat und maximal 4096 × 4096 Pixel werden geprüft. Grenzen: 100 zugeordnete Pläne, 10 MiB pro Bild, 40 MiB Bilddaten insgesamt; Überschreitung bricht ab statt zu kürzen. Der Datenstand enthält Titel, normalisierte Adresszeilen, geprüfte Bildbytes und SHA-256, keine Speicherpfade oder Bearbeitungsrohtexte. `TenantOfferPdfPreparation` bindet diese Daten in den gemeinsamen Fingerabdruck ein. Keine Kachel-/Netzzugriffe und keine globale Dateisuche.

Regression: `tests/support/tenant_offer_pdf_map_cases.php` im synthetischen MariaDB-Angebotsworkflow prüft Mandant/Kunde, Angebots- und Dokumentenrechteentzug, fehlende Zuordnung, manipulierte Dateinamen, ungültige JSON-/PNG-Daten, Symlinks und unveränderte frühere Datenstände. Die bestehende lokale Browserprüfung ruft die gesamte PDF-Vorbereitung mit auf.

Betriebsgrenze: Dies ergänzt die Eingabedaten, noch keine neue PDF-Ausgabe oder Archivierung. Renderer, weitere Anhänge/Abhängigkeiten, Freigabeoberfläche und Versand bleiben offen. Vorhandene historische Lagepläne benötigen eine eindeutige Mandantenzuordnung; keine automatische Freigabe über den gemeinsamen Kunden. Tabellen aus Migration 319 sowie die bestehende Mandantenzuordnung der Lagepläne werden vorausgesetzt. Keine neue Migration oder Produktivbereitstellung.

## 22.09.2026 – Gemeinsame Mandantenabfragen und deklarative Routenfreigaben

Die Architekturhinweise zu Kundenabschnitten und Angebotszugriffen umgesetzt:

- `TenantCustomerScopedList` führt COUNT und begrenzte Liste mit demselben Filter aus; Leads, Angebote, Ausschreibungen und Dokumente verwenden die gemeinsame Ausführung. Umsatz bleibt eine eigene Aggregation. `CustomerDetailSections` bündelt die bisherigen Abschnittsdaten außerhalb der großen Seitenzusammenstellung.
- `TenantCustomerRelation::belongsToRow()` definiert die gemeinsame Beziehungsprüfung. Archivierte Beziehungen werden dadurch nicht nachträglich aus historischen Daten ausgeschlossen. `TenantAccess::ACTIVE_MEMBERSHIP_SQL` vereinheitlicht aktive Benutzer, Mitgliedschaften und Mandantenfreigabe; der bisherige explizite Fehler bei Angebotszugriff bleibt erhalten.
- Kunden- und Leadcontroller verwenden den gemeinsamen Workspace-Kontext. `TenantCustomerQuerySource` bestimmt private Spalten, Projektion und LEFT JOIN für Kundenliste und Hierarchie; fehlende Beziehungen geben keinen Legacy-Status preis. Die Leadsuche verwendet gemeinsame Suchkriterien mit ihren bisherigen abweichenden fachlichen Filtern.
- Mandantenfreigaben stehen als `tenantReady: true` unmittelbar an den geprüften Routen. Neue Angebotsrouten bleiben standardmäßig im Pilot gesperrt; HEAD übernimmt die GET-Regel. Die separate Pfadliste entfällt. `LegacyOfferAccess` bündelt die Sperre alter Abläufe und ihre Fehlermeldung; Statistikberechtigungen liegen in `TenantOfferReportScope`.
- Die drei Ebenen bleiben bewusst erhalten: Router prüft die Freigabe des HTTP-Ablaufs, Services sperren auch direkte Legacy-Aufrufe, Berichte prüfen Aktion und Objektumfang. Keine Ebene ersetzt die andere. Der globale Papierkorbschutz `offers.view` bleibt zusätzlich bestehen.
- Ressourcenfreigaben und Kundenüberlagerungen werden gesammelt abgefragt. Angebotskopien deduplizieren Tarif-/Zonenreferenzen je Kopiervorgang und prüfen Freigaben neu; kein langlebiger Berechtigungscache. Ein Renderer wird pro Angebotsliste wiederverwendet. Kunden-POSTs verwenden die signierte Formularversion; die verbindliche Versionsprüfung innerhalb der Schreibtransaktion bleibt erhalten.

Nachweise: `tenant_batch_queries_test.php` prüft 100 Ressourcen und 100 Kunden jeweils mit einer Abfrage; 100 Tarifzeilen benötigen zwei Elternabfragen und eine Freigabeabfrage. Widerruf und Rollback bleiben geprüft. `tenant_route_policy_test.php` prüft geschlossene Standardrouten, HEAD und direkte Servicesperren. Die Kunden-MariaDB-Regression prüft zusätzlich den mandantenbezogenen Hierarchiestatus und fehlende Beziehungen. Die acht fachlichen MariaDB-Suiten für Kundenbeziehungen, Kundenangebote/-leads/-dokumente/-ausschreibungen/-umsatz, Angebotsworkflow und Lookup/Reporting bestehen. Syntaxprüfung aller 77 geänderten/neuen PHP-Dateien erfolgreich.

Abschlussprüfung: Kunden- und Angebots-Browsertests bestehen (Anlage/Bearbeitung, veraltete und manipulierte Formulare sowie Mandantengrenzen). Dokumentationsprüfung und `git diff --check` ebenfalls erfolgreich.

Betrieb: keine Migration, keine neuen Konfigurationswerte und keine Produktivbereitstellung. Nur die synthetische lokale Webkopie wurde aktualisiert. Der bestehende lokale Pilot bleibt an `APP_ENV=local` und `TENANT_OFFER_READS=1` gebunden.

## 22.09.2026 – Mandantenkontext vereinheitlicht, Papierkorb-RBAC beibehalten

`TenantOfferController`, `TenantOfferTrashController`, `TenantOfferStatusController` und `TenantOfferCommentController` verwenden für den Mandanten-/Workspacebezug nun `TenantCustomerRelation::context()`. Die gemeinsame Methode unterstützt explizite URL-Mandanten sowie bereits signaturgeprüfte Formularmandanten und Workspace-Revisionen. Signierte Schreibbefehle übernehmen ihren Mandanten niemals aus der URL. Fehlender/unzulässiger Zugriff bleibt 403, ein abweichender zugänglicher Arbeitsmandant oder eine veraltete Formularrevision 409. Der unabhängige reine Lesepilot ohne Workspace-Oberfläche behält seine bisherige explizite Mitgliedschaftsprüfung; alle bisherigen Aufrufer nutzen weiterhin standardmäßig den aktuellen Workspace.

Die GET-Route `/admin/offers/trash` verlangt wieder ausdrücklich das globale `offers.view`. Zusätzlich bleiben die Mandantenrechte `view`/`trash.view`, Objektumfang und Wiederherstellungsrechte im Papierkorbservice bestehen. Globale und Mandantenrechte sind kumulativ; die Umstellung ersetzt den bisherigen RBAC-Schutz nicht.

Im Angebotsformular und im Writer wird `requireAction(create)` nur für Neuanlage separat aufgerufen. Bei Bearbeitung übernimmt `editable()` bereits Aktions-, Objekt- und Sperrprüfung. Der Writer prüft weiterhin innerhalb seiner serialisierbaren Transaktion und vor der Replay-Abfrage; die sicherheitsrelevante Wiederprüfung beim Speichern wurde nicht entfernt. Der Detailcontroller nutzt eine eigene Variable für den Statuskontext, damit die gemeinsame Workspace-Revision beim Signieren von Status-/Kommentar-/Papierkorbformularen erhalten bleibt.

Regressionen: `tenant_lookup_reporting_mariadb_test.php` prüft fehlende/ungültige/fremde URL-Mandanten, signierten Mandanten trotz abweichender URL, veraltete Workspace-Revision, fehlenden Workspace, separaten Lesepilot und widerrufene Mitgliedschaft. `router_declarative_permissions_test.php` verlangt `offers.view` am Papierkorb. Lokale HTTP-Tests für Status, Kommentar und Papierkorb prüfen die tatsächlichen signierten Formularabläufe; der Angebots-Browsertest prüft reguläre Anlage/Bearbeitung, Konflikte und Kopieren/Versionieren. Keine Migration und keine Produktivbereitstellung.

Abschluss: Die genannten MariaDB-, Routen- und Browserprüfungen sowie `python3 tests/tenant_offer_status_http_test.py`, `python3 tests/tenant_offer_comment_http_test.py` und `python3 tests/tenant_offer_trash_http_test.py` bestehen. Syntax und `git diff --check` ohne Befund. Zwei im unabhängigen Review erkannte Kompatibilitätsregressionen (überschriebene Workspace-Revision, 403 statt 409 bei zugänglichem Fremd-Workspace) wurden vor Abschluss behoben und nachgeprüft. Lokale Webkopie aktualisiert.

## 22.09.2026 – Schalter, Login-Ablehnungen und Lookup-Antworten korrigiert

- Angebots-Lesecontroller verwendet `OfferReadMode` (`APP_ENV=local`, `TENANT_OFFER_READS=1`) statt des unabhängigen Administrationsschalters `TENANT_PERMISSION_UI`. Ein abgeschalteter Rechte-Editor blockiert somit nicht mehr die Angebotsanzeige; deaktivierter Lesepilot bleibt 404.
- Kundeninterne Notiz verlangt weiter `customers.view`, gültigen Arbeitsmandanten, nutzbare Kundenbeziehung und `action.offers.customer_note.view`; zusätzliche Anlage-/Bearbeitungsrechte sind für dieses Lesen nicht erforderlich. Andere Angebots-Lookups behalten ihre bisherigen Schreibrechte.
- Erwartete Login-Ablehnungen besitzen den Typ `TenantLoginDenied`. Passwort und 2FA zeigen HTTP 403 mit verständlicher Meldung; Gerätebestätigung liefert dieselbe Ablehnung als JSON statt technischer Fehlermeldung. Die bestehende Bereinigung authentifizierter und ausstehender Sessiondaten bleibt erhalten. `_direct_bootstrap.php` und der Frontcontroller erhalten keine neue Fachlogik.
- `BrowserTestAccessService::consume()` prüft die Mandantenfreigabe innerhalb der Transaktion vor `used_at`. Ablehnung rollt zurück und lässt den Token unbenutzt; IP-Bindung, Ablauf, Widerruf, aktives Konto und Einmaligkeit bleiben Voraussetzung. Der HTTP-Endpunkt zeigt die Freigabemeldung und protokolliert den Ablehnungsgrund.
- Adresskarte, Tender-Portal und interne Transportanfrage bilden fehlenden/falschen Arbeitsmandanten über `CustomerLookupResponse` auf 403 ab. JSON behält `items` beziehungsweise `data` als leere Liste; Seitenantworten enthalten eine HTML-escapte Meldung. Kein Rückfall auf globale Kundendaten, technische Fehler werden weitergereicht.
- Kundenansicht: Lead-Zähler liest `data-total`, Angebotszähler `data-offer-total` (ohne Ausschreibungen). Damit stimmen Gesamtzahlen auch bei nur teilweise geladenen Zeilen. Angebots- und Gültigkeitsdatum nutzen auf Desktop und Mobil einheitlich `TT.MM.JJJJ`.

Validierung: `php tests/tenant_lookup_reporting_mariadb_test.php` mit neuen Fällen in `support/tenant_access_regression_cases.php` prüft unabhängige Flags, Notizlesen ohne Schreibrechte, fremde Kunden/fehlendes Notizrecht, alle drei JSON-Lookups, HTML-Escaping und nicht verschluckte technische Fehler sowie Token-Ablehnung ohne Verbrauch, anschließende zulässige Nutzung und Replay/IP-Abweisung. `python3 tests/tenant_login_http_test.py` fordert jetzt ausdrücklich 403 mit Freigabemeldung und bestätigt den erfolgreichen Login nach Wiederherstellung der Testmitgliedschaft. `node tests/customer_counter_offer_dates_test.js` führt die tatsächlichen Filter-Skripte mit unterschiedlichen geladenen/Gesamtzahlen aus und prüft das gerenderte Datumsformat. Bestehende Customer-Livesearch-, Microsoft-2FA-, 2FA-Rate-Limit- und deklarative Routentests (687) bestehen. PHP-Syntax geprüft. Kein Live-Microsoft- oder Hardware-WebAuthn-Anmeldevorgang; diese Integrationen wurden nicht extern ausgelöst.

Nur lokale synthetische Testinstallation aktualisiert. Keine Migration, Produktivbereitstellung oder Mandantenaktivierung.


Review-Nachtrag: Der direkte `id`-Zweig der internen Transport-Kundenauswahl las zunächst weiterhin globale Kundenkontakte. `InternalTransportRequestService::customer()` prüft nun ebenfalls Workspace und nutzbare Beziehung, einschließlich des Aufrufs bei Formularvalidierung. Nicht verfügbare Kunden ergeben 404; fehlender/falscher Workspace 403. Die Erfassungsseite behandelt diesen erwarteten Fehler ebenfalls. Regressionen umfassen direkte eigene/fremde Kunden-IDs und fehlenden/falschen Workspace; der bestehende `internal_transport_request_test.php` bestätigt den unveränderten Legacy-Ablauf. Keine weiteren konkreten Befunde im unabhängigen Review.

Abschluss: Der erweiterte MariaDB-Test besteht nach der ID-Korrektur. `node tests/offer_list_compact_browser_test.js` mit lokalem Chrome bestätigt Desktop-/Mobil-Layout und einzeilige vierstellige Datumsdarstellung. `git diff --check` ohne Befund; lokale Webkopie abschließend aktualisiert.

## 22.09.2026 – Gemeldete Mandantenlücken in Lookups und Potenzialfeldern

`LeadLookupController::contactSearch()` und `customerContext()` verlangen im lokalen Mandantenmodus den gültigen Arbeitsmandanten. Kontaktsuchen (auch ohne Kunden-ID) und Adressen setzen eine nutzbare Kundenbeziehung voraus; gesperrte/archivierte Beziehungen sind ausgeschlossen. `TenantLeadLookupScope` begrenzt die Angebotsauswahl zusätzlich auf `OfferReadFilter` einschließlich Aktionsrecht, eigener/zugeordneter Angebote und Papierkorb-Ausschluss. Die bisherigen ergänzenden Wenzel-Adressen werden nur mit nutzbarer Beziehung des Arbeitsmandanten angeboten. Fehlender/falscher Arbeitsmandant: 403; nicht verfügbarer Kundenkontext: 404 ohne Daten.

`TenantCustomerSearch` verlangt die Beziehung jetzt standardmäßig, auch beim Laden einer Auswahl anhand ihrer ID. Damit sind alle vier operativen Aufrufer eingeschränkt. Gemeinsame Kundenidentitäten bleiben im Datenmodell erhalten; der explizite interne Modus `requireRelation=false` bleibt möglich, wird von diesen Aufrufern jedoch nicht verwendet. Der frühere Suchstandard einschließlich blockierter bzw. nicht zugeordneter Kunden ist hiermit abgelöst.

`OfferSalesPotentialAccess` sperrt Vertriebspotenzial im Mandantenmodus zentral für Formularanzeige und Verarbeitung manipulierter POSTs, entsprechend der vorhandenen Listen- und separaten Bearbeitungssperre. Bestehende Werte werden bei normalen Bearbeitungen ohne Potenzialfelder nicht gelöscht. Eine spätere Freigabe braucht eine eigene Mandanten-Aktionsberechtigung; globale Rollenrechte reichen derzeit nicht. Der bisherige Nicht-Mandantenmodus bleibt erhalten.

**Statistikmeldung nicht bestätigt:** Der Aufruf in `OfferTypeStatisticsController::tenantAccess()` ist eine Zugangsprüfung. `OfferTypeStatisticsService::options()` und `classifiedOffers()` wenden den Scope selbst an; Bericht, Detail, Jahrestrend und beide XLSX-Ausgaben verwenden diese Abfragen. Keine spekulative Änderung am Statistikcontroller.

Regression: `php tests/tenant_lookup_reporting_mariadb_test.php` prüft echte Controller/SQL und Inhalte beider XLSX-Dateien mit zwei Mandanten, gemeinsamem Kunden, eigenen/zugeordneten/fremden/versteckten Angeboten, Kontaktsuche, falschem/fehlendem Workspace, gesperrter Beziehung und Rechteentzug. Der Test ersetzt nur den Login-Einstieg durch eine authentifizierte Fixture; globale Berechtigungen und Mandantengrenzen bleiben real. `php tests/tenant_customer_relations_mariadb_test.php` prüft Suchtext und direkte ID; `php tests/offer_sales_potential_test.php` prüft Anzeige, gefälschten POST, Werterhalt und Legacy-Berechtigung. Nur synthetische lokale Datenbanken; keine Migration und keine Produktivbereitstellung. Alle neuen Mandantengates hängen wie der bestehende Pilot an `APP_ENV=local` und `TENANT_OFFER_READS=1`; dies ist keine produktive Aktivierung der Mandantenfähigkeit.

Abschlussprüfung: PHP-Syntax, `git diff --check`, bestehende Kunden-Lookup- und Statistik-/Detail-/Vergleichs-/XLSX-Tests sowie `router_declarative_permissions_test.php` (687 Routen) bestanden. `php tests/tenant_offer_workflow_mariadb_test.php` besteht ebenfalls. Der Browserlauf `PLAYWRIGHT_CHANNEL=chrome NODE_PATH=/private/tmp/weconnect-ui-tests/node_modules node tests/tenant_offer_write_browser_test.js` bestätigt fehlende Potenzialfelder, HTTP 422 mit `sales_potential_forbidden` für manipulierten POST und anschließend erfolgreiche reguläre Anlage/Bearbeitung/Kopie/Version/Export. Die lokale Webkopie wurde aktualisiert. Ein unabhängiger Review meldete keine konkrete Umgehung oder Regression.

## 22.09.2026 – Kundenlogos und Kontaktbilder im PDF-Dateistand

`TenantOfferPdfImages` bindet das gespeicherte Logo des Angebotskunden sowie Fotos und SVG-Signaturen ausdrücklich zugeordneter interner Kontakte in die bestehende PDF-Vorbereitung ein. Kundenbeziehung, Mandantenbezug und aktive Kontaktfreigabe werden geprüft. Es werden keine weiteren Personen aus globalen Kontaktlisten ergänzt. Die späteren Anzeige-/Signaturrollen bleiben gesonderte Rendererregeln; das Erfassen eines Bildes ist keine Freigabe, es im Kunden-PDF anzuzeigen.

Akzeptiert werden die bestehenden Uploadkonventionen unter `storage/customers/logos`, `storage/contacts/photo` und `storage/contacts/signature`. Anders abgelegte Altdateien benötigen eine gesonderte Zuordnung/Übernahme; keine Suche in globalen Ersatzverzeichnissen. `TenantOfferAssetFile` übernimmt die bereits getesteten Prüfungen auf relativen Pfad, reguläre Datei, Symlinks, Dateiidentität und Größe nun gemeinsam für Briefpapier und Bilder. Bilder maximal 5 MiB; Rasterformate PNG/JPEG/WebP müssen zu Endung, MIME-Erkennung und Bildkennung passen und dürfen höchstens 4096 × 4096 Pixel aufweisen. SVG-Inhalte werden bereinigt; verbleibende externe Ressourcenverweise führen zum Abbruch. Die Ausgabe enthält geprüfte Bytes als Base64, MIME-Angabe, Größe, Inhalts- und Quellprüfsumme, keine Dateipfade. Die Werte sind Bestandteil des PDF-Fingerabdrucks.

Regressionsfälle in `support/tenant_offer_pdf_image_cases.php`: Kundenlogo/Foto/Signatur, Ausschluss nicht zugeordneter Kontakte, fehlende Kundenbeziehung, Kontaktfreigabeentzug, falsche Dateiendung, Symlink, externe SVG-Referenz und geänderte Signaturbytes. Die gesamte synthetische MariaDB-Workflowprüfung sowie der lokale Browserablauf einschließlich PDF-Vorbereitung bestehen. PHP-Syntax und deklarative Routen geprüft; Webkopie aktualisiert. Keine Migration und keine Produktivbereitstellung.

**Offen:** Anhänge/Lagepläne, weitere fachliche Renderer-Abhängigkeiten sowie die vollständige Ausgabe anhand des vorbereiteten Standes. Neue PDF-Erzeugung, Archivschreiben, Freigabeoberfläche und Versand bleiben gesperrt. Keine visuelle PDF-Abnahme in diesem Schritt; geprüft wurden Dateidaten und Zugriffsgrenzen.

## 22.09.2026 – Angebotsanlage nur als optionale Vorabinformation

- Ohne persönliche Vorgabe wird nur die Außendienstinformation nach Kundenversand aktiviert; die zusätzliche Meldung beim Anlegen eines Angebots ist standardmäßig aus. Beide Ereignisse bleiben unabhängig unter **Mein Profil → Persönliche Einstellungen** sowie in der Benutzerverwaltung wartbar. Beschriftungen und Hilfetexte erklären Zeitpunkt und Standard.
- Bereits gespeicherte Werte bleiben erhalten. Bei zuvor gespeicherter Aktivierung die Vorabinformation in den Einstellungen ausschalten. Keine Migration oder Produktivänderung; Angebotskopien verwenden dieselbe Präferenz.
- Regressionstest prüft Standardwerte, tatsächliche Unterdrückung der Anlagemail, Checkbox-Darstellung sowie separates Aktivieren und Deaktivieren. Betriebshinweise in Kapitel 20 aktualisiert.

## 22.09.2026 – Angebotsinfomail mit klarem Mailkopf

- Außendienstinformation nach Kundenversand: Standard-Badge „Neues Angebot“, Kundenname als Überschrift und Angebotsbezeichnung auf einer eigenen Zeile. Der technische Mailbetreff bleibt erhalten. Der frühere Standard-Badge wird auch bei gespeicherter Einstellung aktualisiert; individuelle Texte bleiben bestehen.
- Der Systemmail-Rahmen unterstützt dafür optionale, getrennte Kopfzeilen. Andere Mailarten behalten ihre bisherige Darstellung. Versandereignisse und Empfänger werden nicht geändert; keine Migration erforderlich.
- Regressionstests prüfen Kopfzeilen, HTML-Escaping, fehlende Bezeichnungen, einmalige Rahmung und den bestehenden Versandablauf. Betriebsbeschreibung: Kapitel 20.

## 22.09.2026 – Briefpapier und Designlogo als PDF-Dateistand erfasst

`TenantOfferPdfAssets` ergänzt die interne PDF-Vorbereitung um den konkreten Inhalt des Firmenbriefpapiers und des selbstenthaltenen Mandantendesign-Logos. Die Dateiwerte (MIME-Angabe, Größe, SHA-256 und Base64-Inhalt) fließen in den gemeinsamen Fingerabdruck ein; der spätere Renderer soll diese Bytes verwenden und nicht erneut einen veränderlichen Pfad laden. Absolute Dateipfade werden nicht im Ergebnis ausgegeben. Das Designlogo wird erneut gemäß bestehendem Designkatalog validiert, einschließlich der Regeln für selbstenthaltene SVGs.

Briefpapier benötigt eine für den Mandanten eigene oder ausdrücklich freigegebene Firmenkonfiguration und den vorhandenen Uploadpfad `storage/offer-company-letterheads/company-<company_id>-offer-<YYYYMMDDHHMMSS>.pdf`. Kein Rückfall auf globale Branding-Dateien. Ein leerer konfigurierter Pfad ergibt kein Briefpapier; ein nicht leerer, aber unzulässiger/fehlender Pfad führt zu einem Fehler. URLs, absolute/fremde Pfade, Traversal und Symlinks in Pfadkomponenten werden abgewiesen. Es werden nur reguläre Dateien bis 20 MiB gelesen; Dateiidentität und Größe werden vor/nach dem Öffnen beziehungsweise Lesen geprüft. Die PDF-Kennung ist erforderlich. **Die Importierbarkeit und vollständige PDF-Struktur müssen weiterhin vom späteren Renderer geprüft werden**; die synthetischen Byte-Fixtures sind ausdrücklich keine visuellen PDF-Abnahmedokumente.

Prüfungen bestanden: MariaDB-Workflowtest mit neuer `support/tenant_offer_pdf_asset_cases.php` (eigene/fremde Firmenbezüge, ausdrückliche Freigabe/Entzug, Dateiaustausch und unveränderter alter Stand, Inline-Logo, fehlendes Briefpapier ohne Fallback, URL-/Pfad-/Symlink-/fehlende-/ungültige-/übergroße Dateien); lokaler Browserablauf einschließlich PDF-Vorbereitung, Routenprüfung und Syntax. Temporäre Testdateien und Wegwerfdatenbank werden entfernt. Webkopie aktualisiert, keine Migration und keine Produktivbereitstellung.

**Offen:** Dateiressourcen aus Kundenlogos, Kontaktfotos/-signaturen, weiteren Branding-Schlüsseln, Anhängen und Lageplänen sind damit noch nicht vollständig zugeordnet. Auch weitere Renderer-Kataloge und Ausgabeoptionen sind weiter anzuschließen. Neue PDF-Erzeugung, Archivschreiben, Freigabeoberfläche und Versand bleiben gesperrt. Der bestehende Archivdownload wird nicht verändert.

## 22.09.2026 – Referenzierte PDF-Katalogstände erfasst

`TenantOfferPdfCatalogs` ergänzt die interne PDF-Vorbereitung um referenzierte Angebotsvorlagen, Bausteinbibliothekszeilen, automatisch zugeordnete Textvorlagen, Tarife und Zonenmodelle. Bekannte Bezüge werden auch aus verschachtelten JSON-Daten und Bibliotheksvorgaben verfolgt. Für jeden Katalogeintrag wird Eigentum oder ausdrückliche Mandantenfreigabe separat geprüft; eine freigegebene Vorlage erteilt keine automatische Freigabe für ihre abhängigen Tarife. Herkunfts-Zonen/-Preiszeilen ohne direkt gespeicherte Tarif-ID werden über ihren tatsächlichen Katalogparent aufgelöst.

Tarifzonen, Tarifpreiszeilen und Preise werden ausschließlich für verwendete Tarife gespeichert. Jede Preiszeile muss auf eine Zone und Preiszeile desselben Tarifs verweisen. Alle erfassten Werte fließen in den Fingerabdruck von `TenantOfferPdfPreparation` ein. Nicht referenzierte Tarife bleiben ausgeschlossen. Wiederholte beziehungsweise zyklische bekannte Referenzen werden nur einmal geladen. Schutzgrenzen: höchstens 2.048 referenzierte Katalogobjekte und 50.000 Zeilen je Tarif-Kindtabelle; Überschreitung führt zu einem Fehler, nicht zu einer gekürzten Ausgabe. Beschädigte JSON-Daten werden abgewiesen. Ausschließlich lesend innerhalb der bestehenden Snapshot-Transaktion; keine Katalogänderung und kein Datei-/Netzzugriff.

Tests: `tenant_offer_workflow_mariadb_test.php` mit neuer `support/tenant_offer_pdf_catalog_cases.php` prüft abhängige Ressourcen, Ausschluss unbenutzter Tarife, konkrete Preisänderungen bei unverändertem früherem Stand, indirekte Preiszeilenherkunft, Freigabeentzug, fremde Preis-/Zonenbezüge, beschädigtes JSON und Referenzzyklen. Lokaler Angebots-Browserablauf einschließlich PDF-Vorbereitung, Routenprüfung und PHP-Syntax geprüft. Webkopie aktualisiert. Keine Migration oder Produktivbereitstellung.

**Offen:** Dies erfasst bekannte Katalogbezüge, ersetzt noch nicht die vollständige Renderer-Datenauflösung. Weitere fachliche Kataloge/Gruppierungen, Anhänge/Briefpapier, abgeleitete Kontakte und die Ausgabe ohne globale Laufzeitabfragen müssen weiter angeschlossen werden. Neue PDF-Erzeugung, Archivschreiben, Freigabeoberfläche und Versand bleiben gesperrt.

## 22.09.2026 – Empfänger- und Kontaktwerte im vorbereiteten PDF-Stand

`TenantOfferPdfParties` ergänzt die interne PDF-Vorbereitung um konkrete Ausgabedaten: gemeinsame Kundenadresse, gegebenenfalls ausdrücklich ausgewählte Niederlassungsadresse, ausgewählte Kundenkontakte, ausdrücklich zugeordnete aktive interne Mandantenkontakte und freigegebene Firmen-/Absenderangaben. Der Aufruf benötigt die bestehende Snapshot-Transaktion; `TenantOfferPdfPreparation` übernimmt die Autorisierung und bindet die aufgelösten Werte in den Fingerabdruck ein. Eine spätere Kontaktänderung verändert damit den neuen PDF-Stand; ein bereits zurückgegebener Stand bleibt unverändert.

Die Auswahl ist feldweise begrenzt. Interne Kundennotizen, Dateipfade und globale Kontakt-/Mailbox-Standards werden nicht in diese Ausgabeprojektion übernommen. Nicht zugeordnete Personen bleiben ausgeschlossen, auch wenn sie für den Mandanten grundsätzlich zulässig sind. Sichtbarkeits- und Rolleneinstellungen verbleiben in den gespeicherten Zuordnungen; deren endgültige Umsetzung im Renderer ist damit noch nicht vorweggenommen. Eine gewählte Empfängeradresse muss wie im bisherigen Angebotsablauf eine Niederlassung des Angebotskunden sein; unpassende Adressen führen zu einem Fehler statt zum stillen Rückfall auf die Hauptadresse. Erforderliche Stammdatenspalten werden geprüft; optionale Anzeigeangaben bleiben optional.

Geprüft im lokalen Browser-/Fixtureablauf: unveränderter Angebotsinhalt bei Vorbereitung, geänderte Kontakt-E-Mail verändert den PDF-Fingerabdruck, alter Stand bleibt erhalten, unzugeordneter interner Kontakt wird ausgeschlossen, Niederlassung wird korrekt aufgelöst und Rechnungsadresse an ihrer Stelle abgewiesen. Bestehende Fälle für Kontaktfreigabeentzug/fremden Kundenkontakt sowie Anlage/Bearbeitung/Kopie/Version/Export bestehen weiterhin. Teständerungen werden zurückgesetzt. PHP-Syntax und deklarative Routenprüfung bestehen. Webkopie aktualisiert; keine Migration und kein Produktivdeployment.

**Offen:** Diese Daten sind für den neuen Renderer vorbereitet, werden noch nicht als neue Angebots-PDF ausgegeben. Bibliotheks-/Tarifinhalte, abgeleitete Kontaktrollen, Dateianhänge/Briefpapier und deren vollständige Standbindung sowie Renderer, Archivschreiben, Freigabeoberfläche und Versand bleiben umzusetzen.

## 22.09.2026 – Zusammengesetzte Kalkulationsbezüge und PDF-Eingangsdaten geprüft

`TenantOfferCalculationAccess` prüft gespeicherte Kalkulationsbezüge vor dem Kopieren und bei der neuen PDF-Datenvorbereitung. Baustein-/Abschnitts-/Matrix-/Zeilenreferenzen müssen im selben Angebot liegen; explizite abweichende Mandantenzuordnungen werden abgewiesen. Eine Matrixzelle darf keine Zeile einer anderen Matrix verwenden, auch wenn beide Matrizen zum selben Angebot gehören. Bei verknüpfter Frachtzeile müssen die Bausteine zusammenpassen. Zonen und Preiszeilen müssen zum ausgewählten Ursprungstarif gehören; bloße Freigabe beider Tarife reicht nicht. Verschachtelte JSON-Bezüge, ältere Tarif-Aliase und bekannte Kindbausteinlisten werden geprüft. Mandanteneigentum beziehungsweise ausdrückliche Ressourcenfreigaben werden aktuell ausgewertet.

`TenantOfferClone` ruft diese Prüfung innerhalb seiner Schreibtransaktion vor dem Anlegen der Kopie auf. Damit werden inkonsistente Quellbezüge nicht in neue Angebote übernommen. Neue `TenantOfferPdfPreparation::capture` verbindet Angebots-Aktions-/Objektrecht, gespeicherten Inhaltsstand, bekannte Kalkulationsbezüge und validiertes Mandantendesign in einer gemeinsamen schreibgeschützten, wiederholbar lesbaren Transaktion. Zusätzlich prüft sie freigegebene Firmenkonfiguration/Vorlage, interne Kontaktzuordnungen sowie Haupt-/weitere Kundenkontakte und Empfängeradresse gegen den Angebotskunden. Fehlende Inhalts-Tabellen werden für diese Vorbereitung abgewiesen. Kein Aufruf des alten PDF-Renderers, keine automatischen Kontaktbausteine, kein Datei-/Netzzugriff und kein Versand. Der zurückgegebene Stand ist intern und enthält einen Fingerabdruck; er ist kein öffentlicher PDF-/JSON-Endpunkt.

Prüfungen bestanden: `tenant_offer_workflow_mariadb_test.php` mit `support/tenant_offer_calculation_cases.php` (fremde Angebotsbestandteile, Zeile einer anderen Matrix im gleichen Angebot, zum Tarif unpassende Zone/Preiszeile, abweichende Mandantenzuordnung, ausdrückliche Ressourcenfreigabe und Entzug); lokale Browserregression für Anlage/Bearbeitung/Kopie/Version und Export. Die zugehörige synthetische Fixture ruft die PDF-Vorbereitung auf und prüft unveränderten Inhaltsfingerabdruck sowie geschlossene Transaktion; zusätzliche Fälle für Fremdmandant, entzogene interne Kontaktfreigabe und fremden Kundenhauptkontakt werden abgewiesen und zurückgesetzt. Bestehende Legacy-Kopie, Routen und PHP-Syntax geprüft. Webkopie aktualisiert, keine Migration oder Produktivbereitstellung.

**Weiterhin offen:** Diese Eingangsdaten sind noch nicht an einen vollständigen mandantenbezogenen PDF-Renderer angeschlossen. Die Auflösung aller Bibliotheksinhalte, abgeleiteten Kontakte, JSON-Spezialfelder und Dateianhänge/Logos/Briefpapiere sowie deren Standbindung muss ergänzt werden. Die Prüfung bekannter gespeicherter Bezüge ist keine Freigabe des alten Renderers. Neue PDF-Erzeugung, Archivschreiben, Freigabeoberfläche und Versand bleiben gesperrt. Bestehende Archivlesewege bleiben unverändert verfügbar.

## 22.09.2026 – Persönliche Angebotserfolge im Dashboard

Kompakte Erfolgskarten unter der Begrüßung für versendete/angenommene Angebote des Vortags: neuer Tagesbestwert im erfassten persönlichen Bestand oder Anzahl über dem vorherigen 28-Tage-Durchschnitt. Vergleich einschließlich Nulltagen sichtbar, ausreichend alte Vergleichsdaten erforderlich, keine erfundenen Rekorde bei Erstnutzung. Eigener Service und Teilansicht; Benutzer-/Funktionsbezug des Dashboards, Angebotsleserecht und Sperre der globalen Auswertung im Mandantenpilot. Keine Migration, keine externen Aufrufe. Service-, Berechtigungs-, Dashboardstruktur- und Browsertests bestanden, mobile Ansicht visuell geprüft. Handbuch 26 ergänzt. Noch nicht produktiv bereitgestellt.

## 22.09.2026 – Doppelte Übersicht-Aktion entfernt

In den Ausschreibungsdetails entfällt „Übersicht“ in der Aktionsfläche. Der Button „Zur Übersicht“ im Seitenkopf bleibt der zentrale Rückweg. Keine Migration; noch nicht produktiv bereitgestellt.

## 22.09.2026 – Kalkulationsänderungen in Angebots-Standprüfung einbezogen

`TenantOfferContentSnapshot` liest Angebotszeile, Kontaktzuordnungen, Freigabezeilen, Abschnitte/Positionen, Bausteine, Frachtzeilen, Matrizen samt Zeilen/Zellen, Preisanpassungen und Angebotsorte in stabiler Reihenfolge. Eigenständige Aufrufe verwenden eine wiederholbar lesbare Read-only-Transaktion; innerhalb eines Schreibworkflows bleibt dessen Transaktion unangetastet. Der Dienst ist ein interner Leser für bereits autorisierte Abläufe, kein neuer öffentlicher Datenendpunkt. Fehlende optionale Tabellen werden im Stand explizit als fehlend erfasst. Er ruft weder PDF-Renderer noch automatische Bausteinergänzungen auf und verändert keine Angebotsdaten.

`TenantOfferWriter::version` und `TenantOfferApproval` verwenden diesen Inhaltsstand. Damit führen auch reine Baustein-/Matrixzellenänderungen zu einem Konflikt bei veralteten Bearbeitungs-, Kopier-/Versionierungsbestätigungen oder Freigabeentscheidungen. Bisher konnten solche Änderungen ohne Änderung der Angebotsgrundzeile unbemerkt bleiben. Der Fingerabdruck umfasst gespeicherte Angebotsinhalte, noch keine vollständige Ausgabeauflösung aller externen Katalog-, Datei- und Designabhängigkeiten.

Beim Kopieren prüft `TenantOfferCloneChildren` nun auch die alten JSON-Felder `freight_matrix_id` und `matrix_id`, die im bestehenden PDF-Ablauf Tarifkatalog-IDs bezeichnen, gegen Mandanteneigentum/ausdrückliche Freigabe. Beschädigtes oder nicht objekt-/arrayförmiges Baustein-JSON wird abgewiesen und nicht unverändert weitergetragen. Die gesamte Kopie bleibt transaktional.

Prüfungen bestanden: MariaDB-Workflowregression mit neuer `support/tenant_offer_snapshot_cases.php` (Baustein-/Zelländerungen ohne Grunddatenänderung, Ausschluss fremder Matrizen, keine Schreibwirkung, Transaktionsbesitz, veraltete Freigabe, nicht freigegebene Tarif-Aliasreferenzen, beschädigtes JSON); echter lokaler Browser für Anlage/Bearbeitung/Kopie/Version/Export einschließlich Änderung einer Matrixzelle zwischen Bestätigung und POST (409); Legacy-Kopie und Freigabe, deklarative Routen und Syntax. Die Browserfixture legt jetzt eine eigene ausdrücklich Wenzel zugeordnete Firmenkonfiguration an und entfernt sie wieder, statt einen früheren Testbestand vorauszusetzen. Optional `PLAYWRIGHT_CHANNEL=chrome` für vorhandenes Chrome. Lokale Webkopie aktualisiert.

**Offen:** Dies ist ein Schritt zur reinen PDF-Datenaufbereitung und zugleich eine Korrektur bestehender Schreib-/Freigabeprüfungen. Vollständige mandantenbezogene Renderer-Datenauflösung, neue PDF-Erzeugung/Archivierung, Freigabeoberfläche und Versand bleiben gesperrt. Kein Produktivdeployment und keine neue Migration.

## 22.09.2026 – Darstellung der technischen Fehlerseite korrigiert

Die Fehlerreferenz wird über einen festen Platzhalter innerhalb der Fehlerkarte ausgegeben statt als zusätzliches Flexelement neben der Karte. Lange Referenzen brechen auf Mobilgeräten um. Alle vier ausgelieferten statischen 500-Vorlagen verwenden das vorhandene Wenzel-Logo direkt als eingebettetes SVG mit weißer Schrift; kein Zugriff auf den nicht zuverlässig verfügbaren Branding-Dateipfad nötig. HTTP-Regression für echte Fehlerantworten und JSON sowie Browsertests aller Vorlagen bei 1440/390/320 px bestanden; Desktop und Mobilansicht visuell geprüft. Deploymenthinweis in Handbuch 23 ergänzt. Keine Migration, keine Produktivbereitstellung.

## 22.09.2026 – Zur Übersicht im Ausschreibungskopf

Die Ausschreibungsdetailansicht erhält den gemeinsamen Zurück-Button „Zur Übersicht“ direkt im Seitenkopf. Der bisherige Link in der Aktionsleiste bleibt verfügbar. Keine Migration; noch nicht produktiv bereitgestellt.

## 22.09.2026 – Ampelfilter für Ausschreibungen

Kritisch, Demnächst, Im Zeitplan und Abgeschlossen sind in der Übersicht als kombinierbare Filter aktiv. Erneuter Klick oder „Alle“ entfernt die Ampelauswahl. Serverseitige Filterung vor Trefferzählung und Seitennavigation entspricht der bestehenden Ampellogik einschließlich konfigurierter Abschlussstatus; bei Abgeschlossen wird der standardmäßige Ausschluss gewonnener Ausschreibungen aufgehoben. Livesuche und normale Links übernehmen die Auswahl. SQL-/Grenzwerttests und Browserregression bestanden. Keine Migration und keine Produktivbereitstellung. Den erneut gemeldeten historischen Umsatzfehler `RevenueRenderer::flash()` mit den vorhandenen Renderer- und Modulregressionen nochmals geprüft: lokale Korrektur besteht.

## 22.09.2026 – Lokalen Testbestand wiederaufgebaut und PDF-Designbezug vorbereitet

Die vorhandene temporäre Webdatenbank war unvollständig (nur noch 46 sichtbare Tabellen; `ready.json` und `ACCESS.txt` fehlten). Ihre Konfiguration wurde unter `/private/tmp/weconnect-web-<UID>/recovery-20260922-080342/` gesichert. Eine neue synthetische Webdatenbank wurde mit `prepare-web-database.php` angelegt, anschließend wurden die 25 Mandantenmigrationen und die vorhandenen Wenzel-Testkonfigurationen für Rollen, Arbeitsbereich, Design, Mail/Nummernkreise, Status, Kommentare, Papierkorb und Leads eingerichtet. Keine alten Produktivdaten importiert; die alte Testdatenbank wurde nicht gelöscht. Wenzel bleibt der einzige operative Testmandant. Zugangsdaten der neuen Testinstanz stehen ausschließlich in der privaten `ACCESS.txt`; bestehende lokale Anmeldungen können eine Neuanmeldung benötigen.

Reproduzierbarkeitskorrektur in `prepare-tenant-offer-pilot.php`: Bei Neuinstallation läuft Migration 024 vor der Zuordnung der synthetischen Kunden. Deshalb werden fehlende Kunden-Mandantenbeziehungen nun innerhalb derselben Seed-Transaktion vor der Angebotszuordnung angelegt. Bestehende Beziehungen werden nicht überschrieben; Fremdschlüssel bleiben aktiviert. Die Einrichtung wurde auf der frischen Testdatenbank erfolgreich ausgeführt. Produktivmigrationen und deren Prüfsummen wurden nicht verändert.

Die zuletzt entwickelte Archivoberfläche ist jetzt in der lokalen Webkopie vorhanden und über „PDF-Archiv“ beim synthetischen Beispielangebot erreichbar. Neuer `tenant_offer_archive_browser_test.js`: echte lokale Anmeldung, Detail-Einstieg, Leerzustand bei 1440/390 px, kein horizontaler Überlauf, fremder/fehlender Kontext, nicht vorhandenes Dokument und weiterhin gesperrte neue PDF-Erzeugung. Erfolgreich mit installiertem Chrome (`PLAYWRIGHT_CHANNEL=chrome NODE_PATH=/private/tmp/weconnect-ui-tests/node_modules node tests/tenant_offer_archive_browser_test.js`). Mobile Darstellung zusätzlich visuell geprüft. Kein Archivbeispiel mit Kundendaten angelegt.

`TenantOfferPdfDesign` stellt einen ausdrücklich mandantenbezogenen Designstand für eine berechtigte PDF-Aktion am Angebot bereit. Gemeinsames Grunddesign und eigenes Profil werden in einer Abfrage mit Revisionen gelesen, gemäß bestehendem Designkatalog validiert und zusammen mit Mandantenkennung und SHA-256-Fingerabdruck zurückgegeben. Absichtlich leere Werte bleiben leer. Kein Zugriff auf globale `offer_settings`/`design_settings`, keine implizite Übernahme vom Wenzel-Profil und keine Design-Administrationsrechte für reine PDF-Nutzung erforderlich. Fehlendes Grund-/Mandantenprofil und nicht zulässige externe Logos werden abgewiesen.

**Noch nicht abgeschlossen:** Der Designstand ist als Dienst vorbereitet, noch nicht an den vollständigen Angebotsrenderer angeschlossen. Neue Angebots-PDFs, deren Archivierung, Freigabeoberfläche und Versand bleiben gesperrt. Die Prüfung der reinen PDF-Datenaufbereitung und aller Baustein-/Tarif-/Dateireferenzen steht weiter aus. MariaDB-Regressionssuite einschließlich neuer `support/tenant_offer_pdf_design_cases.php` besteht (zwei Mandanten, getrennte Rechte, explizite Vererbung, Leerwerte, Revisionen, fehlende Profile, externe Logos). Routenprüfung und PHP-Syntax bestehen. Keine Produktivbereitstellung.

## 22.09.2026 – Umsatzplanung für Ausschreibungen und kompaktere Übersicht

Ausschreibungen erhalten erwarteten Umsatz in EUR, Zeitraum (Jahr/Monat/Woche/einmalig) und Abschlusswahrscheinlichkeit (10/25/50/75/100 %). Gemeinsame Validierung und Euro-Kurzform mit Angeboten. Felder bei Anlage/Bearbeitung, kompakte Anzeige in Übersicht/Detail und separater statusunabhängiger Bearbeitungsweg. Eigenes Recht `tenders.sales_potential`, zusätzliche Rolle `tender_sales_potential`; Außendienst entsprechend Angebotsplanung vorbelegt, Ausschreibungs-Lese-/Schreibrechte bleiben erforderlich. Migrationen 338 und 339. Keine Ausgabe im Kundenportal oder externen Dokumenten.

Übersicht: Papierkorb entfernt, Öffnen rechts als Bleistift-Icon mit zugänglicher Beschriftung, schmalere Bezeichnungsspalte. Service-, Berechtigungs-, Angebotsregressions- und Browsertests ergänzt. Handbuch 27 und Deploymenthinweise aktualisiert. Nicht produktiv bereitgestellt.

## 22.09.2026 – Angebots-PDF-Archiv mandantenbezogen lesend angeschlossen

`TenantOfferArchive` prüft aktiven Benutzer, Mandantenmitgliedschaft, Arbeitsfreigabe, Angebotsumfang und die getrennten konfigurierbaren Aktionen `archives.view` beziehungsweise `archives.download`. Archivzeilen werden ausschließlich über das geprüfte Angebot gelesen; ausgeblendete Angebote sowie fremde Dokument-/Angebotskombinationen werden abgewiesen. Keine pauschale Zuordnung anhand der Firmenauswahl. Die Liste zeigt nur als unveränderlich gekennzeichnete PDF-Archive und gibt keine Dateipfade aus.

Download verlangt eine vorhandene SHA-256-Prüfsumme, übereinstimmende Dateigröße (maximal 64 MiB) und PDF-Kennung. Der zugelassene bestehende Pfad lautet `storage/offer_pdf_archive/YYYY/MM/<offer_id>/<datei>.pdf`; fremde Angebotsverzeichnisse, Traversal und symbolische Links werden abgewiesen. Fehlende/abweichende Metadaten erfordern eine gesonderte Bestandsprüfung, sie werden nicht automatisch repariert. Nach erfolgreicher Prüfung wird der Download gemeinsam mit der aktuellen Zugriffsprüfung transaktional protokolliert. Bei Auditfehlern werden keine Bytes ausgegeben. Sichere Downloadnamen, `no-store` und `nosniff` im Controller.

`TenantOfferArchiveController` bedient die bestehenden deklarativen Pfade `/admin/offers/pdf-archives` und `/admin/offers/pdf-archive-download`; der Download enthält explizit `offer_id`, Dokument-`id` und `tenant`. Der Pilot erlaubt diese beiden Pfade jetzt. Einstieg „PDF-Archiv“ in der Angebotsansicht nur mit Archivleserecht; Download-Schaltfläche nur mit Downloadrecht. Eigene View mit vorhandenen UI-Komponenten und responsiver Tabelle. Außerhalb des Piloten bleiben die bisherigen Controllerabläufe erhalten. Indirekte alte Archiv-Lese-/Schreib-/Downloadaufrufe werden im Pilot vor Dateizugriffen gesperrt, auch bei übergebenen PDF-Bytes.

**Abgrenzung:** Dies schließt vorhandene Archive lesend an. Neue PDF-Erzeugung, neue Archivstände, Freigabeoberfläche und Versand sind weiterhin offen. Vorhandene PDFs behalten ihr historisches Erscheinungsbild; sie werden nicht mit aktuellem Mandantendesign neu erzeugt. Globale Renderer-/Design-/Katalogzugriffe und schreibende PDF-Vorbereitung müssen für neue PDFs noch ersetzt werden. Keine Migration, keine Produktivbereitstellung. Die temporäre Webkopie hat derzeit keine `ready.json`; sie wurde in diesem Schritt nicht neu aufgebaut oder aktualisiert. Der neue Einstieg ist deshalb noch nicht in einer laufenden lokalen Weboberfläche verifiziert.

Geprüft: synthetischer MariaDB-Workflowtest mit `support/tenant_offer_archive_cases.php` (Fremdmandant/-angebot, verstecktes Angebot, fehlende Unveränderlichkeit, getrennte Rechte, Pfad-/Symlink-/Prüfsummenfehler, Audit-Rollback), neue Archiv-View-Regression (Maskierung, Links, Downloadrecht, Leerzustand), bestehende Detailansicht, Legacy-Archivregression einschließlich Pilotsperren, deklarative Routen (685), strenger Design-System-Audit und PHP-Syntax. Synthetische Dateien und Wegwerfdatenbank werden bereinigt.

## 22.09.2026 – Mandantenbezogene Freigabeentscheidungen als Dienst vorbereitet

`TenantOfferApproval` speichert Anforderungen und Entscheidungen mit explizitem Benutzer-/Mandanten-/Angebotsbezug. Konfigurierbare Einzelaktionen und Objektumfang gelten auch für zugeordnete Entscheider; keine Rollenfestverdrahtung und kein Administrator-Override. Auswählbar sind nur aktive interne Mandantenkontakte mit expliziter Verknüpfung zu einem aktiven Mitglied, das mindestens eine Entscheidungsaktion am Angebot ausführen darf. Bei jeder Entscheidung werden das tatsächlich ausgeführte Aktionsrecht, Mitgliedschaft, Kontaktfreigabe und offene Zuordnung erneut geprüft. Namen-/E-Mail-Übereinstimmungen begründen keine Zuständigkeit.

Modi `all` und `any`, Teilentscheidungen, Ablehnung und Abschluss verbleibender Zuständigkeiten sind umgesetzt. Versandte/abgeschlossene Angebote lassen keine neue Anforderung zu. Fingerprint über Angebotszeile und Freigabezeilen, einmaliger Auftragsschlüssel, SERIALIZABLE-Transaktion und vollständige Vorher-/Nachher-Protokollierung sichern Konflikte und Rollback ab. Frühere Runden bleiben im Workflowprotokoll erhalten. Keine Schemaänderung; verwendet Migration 025 und das vorhandene Freigabeschema, ohne Laufzeit-DDL.

**Noch keine Freigabeoberfläche angeschlossen:** Der Dienst erzeugt weder PDF-Archiv noch Benachrichtigungen und wird noch nicht über HTTP angeboten. Die bestehenden Freigaberouten bleiben im Pilot gesperrt. Zusätzlich weist `OfferApprovalActionService` indirekte Altaufrufe im Pilot vor Schema-/Versandänderungen ab. Vor Öffnung der Oberfläche müssen mandantenbezogene, unveränderliche PDF-Artefakte, dauerhafte Benachrichtigungsaufträge sowie signierte HTTP-Formulare und die zulässige Kontakt-Livesuche angeschlossen werden. Auch Kalkulationsbearbeitung, weitere PDF-/Versand-/Integrationswege bleiben im Gesamtauftrag offen. Kein Deployment und keine Aktivierung weiterer Mandanten.

Prüfungen bestanden: `tenant_offer_workflow_mariadb_test.php` einschließlich `support/tenant_offer_approval_cases.php` (isolierte synthetische Wegwerfdatenbank; all/any, Fremdmandanten, fehlende Benutzerzuordnung, Rechte-/Mitgliedschafts-/Kontaktentzug, fehlende Zuständigkeit, Konflikte/Wiederholung und erzwungener Auditfehler mit vollständigem Rollback); `offer_approval_workflow_service_test.php` einschließlich indirekter Altaufrufsperre; deklarative Routenprüfung (685 Routen) und PHP-Syntax. Die fehlende Kennzeichnungsdatei des laufenden lokalen Testservers wurde erst nach Prüfung von Benutzerbesitz, exaktem temporärem Datenpfad, Socket-only-Betrieb und deaktivierten Events wiederhergestellt. Die Webkopie wurde in diesem Schritt nicht aktualisiert.

## 21.09.2026 – Mandantenbezogenes Kopieren und Versionieren lokal angeschlossen

Eigener Controller mit GET-Bestätigung und signiertem POST; Quellobjekt, Kundenbeziehung, Vorlagen, Kontakte, Aktions-/Anlagerecht und Versionsfamilie werden im selben Mandanten geprüft. Nummer aus Mandantenkreis, neue immutable Erstellerzuordnung, Entwurfsstatus und atomarer Audit. Kopiert auch Abschnitte/Positionen, vollständige Frachtmatrizen mit neuen Zeilen-/Zell-/Angebotsbezügen, Bausteinstrukturen und interne Zuordnungen. Browsertest prüft Kopie und Version mit echten gespeicherten Kalkulationsdaten und Wiederholungsschutz. Der Gesamtauftrag bleibt für vollständige Kalkulationsbearbeitung, Freigaben, PDFs, Versand und weitere Altwege offen. Kein Deployment.

## 21.09.2026 – Angebotsanlage, Bearbeitung und Auswertungsgrenze im lokalen Mandantenpilot

Migration 025 führt Eigentümer und ausdrückliche Freigaben für Angebotsressourcen sowie ein transaktionales Workflowprotokoll ein. Auf Benutzerentscheidung gehören vorhandene Firmenkonfigurationen, Angebots-/Text-/Bausteinvorlagen, Bausteine, Frachttarife und Zonenmodelle zunächst Wenzel. Andere Mandanten erben nichts. Neue Ressourcen benötigen eine ausdrückliche Zuordnung.

Anlage/Bearbeitung laufen lokal über `TenantOfferFormController` und `TenantOfferWriter`: bestehendes Formular, konfigurierbare Aktions-/Objektrechte, eigener Nummernkreis, verwendbare Kundenbeziehung, mandantenzulässige Kontakte und Vorlagen, CSRF/HMAC, Arbeitsbereichsrevision, Konfliktprüfung und gemeinsame Transaktion einschließlich Audit. Status/Freigabe/Ersteller werden nicht über manipulierte Formularwerte geändert. Kein globaler Kontaktstandard, keine automatische Ursprungsmail oder Kundenaktivitätsbenachrichtigung. Die Außendienstzuordnung wird ausschließlich über vorhandene explizite Benutzer-Kontaktverknüpfung und aktive Mandantenmitgliedschaft in den Objektumfang übernommen.

Angebote-nach-Typ-Auswertungen einschließlich beider XLSX-Exporte filtern Daten und Filteroptionen nach Mandant, Sichtumfang und Aktionsrechten. Der Router sperrt im lokalen Pilot noch nicht angeschlossene Angebots-Altpfade auch beim direkten URL-Aufruf. **Der Gesamtauftrag ist noch offen:** vollständige Kalkulations-/Bausteinbearbeitung, Kopieren/Versionieren, Freigaben, PDF-Erzeugung/-Archiv, Versand und weitere Export-/Integrationswege sind noch nicht freigegeben. Die bestehende PDF-Erzeugung schreibt unter anderem automatisch Kontaktbausteine und darf daher nicht ungeprüft als Leseaktion geöffnet werden.

Geprüft: MariaDB-Abgrenzung, Ressourcenfreigabe/-entzug, fremde Bestandteile/Versionsbezüge, Sperrstatus, Berechtigungen; echter lokaler Browser für Anlage/Bearbeitung, Livesuchen, veraltete/manipulierte Formulare, erzwungenen Auditfehler mit vollständigem Rollback, Alt-URL-Sperren und XLSX-Ausgabe. Legacy-Formular-/Kontakt-/Auswertungs-/XLSX-Tests und deklarative Routenprüfung bestanden. Nur lokale synthetische Installation; keine Produktivbereitstellung.

## 21.09.2026 – Auftragsnummern kompakt dargestellt

Bereich „Auftragsabwicklung / Externe Auftragsnummern“ mit reduziertem Innenabstand. System und Nummer stehen pro Eintrag in einer Zeile; Entfernen per beschriftetem ×-Icon. Systemauswahl, Eingabe und Plus-Button bilden eine gemeinsame kompakte Zeile. Zugängliche Feld- und Buttonnamen bleiben erhalten. Desktop-/Mobilregression ergänzt.

## 21.09.2026 – Mehrere externe Auftragsnummern je Angebot

Auftragsabwicklung zeigt eine Liste mit Shipping.net- und Translogica-Nummern. System wählen, Nummer hinzufügen oder einzelnen Eintrag entfernen; bestehende Shipping.net-Nummern bleiben erhalten. Gleiche Nummer im selben System wird nicht doppelt angelegt. Schreiben mit `offers.edit`, CSRF und Änderungsprotokoll; weiterhin unabhängig von Angebotssperren, ausgeblendete Angebote und Mandantenpilot ohne Schreibzugriff. Migration 337 ergänzt `external_order_numbers_json`; Änderungen sperren den Angebotsdatensatz gegen konkurrierende Schreibvorgänge. Service-, MariaDB-Migrations- und Browserregressionen inklusive mobiler Ansicht und Lesemodus bestanden. Nicht produktiv bereitgestellt.

## 21.09.2026 – Gemeinsame Kunden und getrennte Mandantenbeziehungen (lokaler Pilot)

Lokale Migration 024 ergänzt `customer_tenant_relations`, mandantenbezogene Skontostaffeln, interne Kontaktzuordnungen und ein transaktionales Änderungsprotokoll. Nachgewiesene Wenzel-Kunden werden ausschließlich Wenzel zugeordnet. Kundenanlage/-bearbeitung, Detailansicht, Liste, Firmen-Livesuche und Kunden-XLSX-Export verwenden im lokalen Mandantenpilot die aktuelle Beziehung für Status, Konditionen, Betreuung und interne Angaben. Gemeinsam bleiben Unternehmensidentität und Stammdaten. Kundenpotential ist ausschließlich als leere Datenfelder vorbereitet, ohne Oberfläche oder automatische Berechnung.

Signierter Arbeitsmandant, Versionsprüfung und atomare Speicherung verhindern falsche Zuordnungen und stille Überschreibungen. Angebots-/Lead-/Dokument-/Ausschreibungs-/Umsatzbezüge prüfen jetzt die Beziehung statt einer exklusiven Kunden-Mandanten-ID. Bestehende globale Berechtigungen bleiben erforderlich; keine festen Rollensonderrechte ergänzt. MariaDB-Prüfungen für zwei Mandanten, Suche/Export, Fremdschlüssel, Rechteentzug und Rollback sowie echter Browserablauf für Anlage/Bearbeitung und Formularschutz bestanden. Einzelheiten und verbleibende Altwege: Handbuch 29. Keine Produktivmigration, kein Deployment und keine operative GlobalMind-Freigabe.

## 21.09.2026 – Download-Tooltip nutzt das Zugriffsprotokoll

Live-Ursache bei Angebot 544 bestätigt: Status „Heruntergeladen“, aber kein `downloaded_at`; der Zugriff ist im öffentlichen PDF-Protokoll gespeichert. Die Angebotsliste ergänzt den letzten protokollierten Zeitpunkt mit einer Sammelabfrage ausschließlich für die bereits freigegebene Ergebnisseite. Keine Datenänderung und kein Zugriff auf globale Protokolle im Mandantenpilot. Mobile Tooltip-Badges liegen über dem Kartenlink. Service- und Hover-Regression ergänzt.

## 21.09.2026 – Fehler beim Öffnen des Umsatzmoduls behoben

Fehler `RevenueRenderer::flash()` (ERR-20260921-193006-35bb9d3d) behoben: Meldungen werden vom Controller an die Views und die Modulnavigation übergeben; der veraltete Methodenaufruf entfällt. Fehlenden Auth-Import ergänzt. Erfolgs-/Fehlermeldungen werden einmalig verbraucht, Zuordnungsnavigation bleibt an `revenue.manage` gebunden. Renderer-Regression für alle Navigationsbereiche, Rechte und Meldungen ergänzt. Keine Migration.

## 21.09.2026 – Annahmezeitpunkt am Angebotsbadge

Auch „Angenommen“ zeigt Datum und Uhrzeit als Tooltip. Verwendet `accepted_at`, ersatzweise den Zeitpunkt einer ausdrücklich angenommenen Kundenantwort. Ohne gespeicherten gültigen Zeitpunkt kein Tooltip. Regressionen für Priorität, Altstatus und fehlende Werte ergänzt.

## 21.09.2026 – Downloadzeitpunkt am Angebotsbadge

Das Badge „Heruntergeladen“ zeigt in der Angebotsliste den gespeicherten letzten Downloadzeitpunkt als Tooltip (Datum und Uhrzeit), auch bei Tastaturfokus. Fehlende oder ungültige Zeitstempel erzeugen keinen Tooltip. Darstellung und bestehende Freigabe-Tooltips durch Regressionstests abgesichert.

## 21.09.2026 – Leadliste und konfigurierbare Lead-Rollenstandards

Zentrale Leadliste lokal an `TenantLeadController`/`TenantLeadReader` angebunden: identische Mandanten-/Objektprüfung wie Vorschau und Detail, Suche nach Betreff/Kunde/Nummer, Statusfilter, gefilterter Gesamtzähler und Cursorseiten mit 50 Zeilen. Freigegebene Standards für Administrator, Innendienst, Disponent und Außendienst als änderbare Datenbankwerte im bestehenden Wenzel-Rechtssystem hinterlegt. Keine Rollenprüfung im operativen Code, keine neuen Benutzerzuordnungen oder persönlichen Ausnahmen. Lokaler Initialisierer ergänzt fehlende Werte einmalig und verweigert das Überschreiben abweichender Konfiguration. Handbuch 29, Projektunterlagen und Funktionsregister aktualisiert; keine Produktivbereitstellung.

## 21.09.2026 – Ganze Angebotszeile öffnet die Detailansicht

Angebotsübersicht einschließlich „Meine Angebote“ erhält ein explizites Zeilenziel über die gemeinsame Tabellen-Navigation. Klick und Tastatur öffnen das jeweilige Angebot; Mandantenbezug und separate PDF-, Bearbeiten- und Freigabelinks bleiben erhalten. Browserregression ergänzt.

## 21.09.2026 – Umsatzplanung unter Kommunikation

Umsatzplanung innerhalb der Aktionsfläche direkt unter „Kommunikation“ in derselben Spalte angeordnet. Überschrift auf „Umsatzplanung“ verkürzt; Werte, Bearbeitung und Rechte bleiben erhalten. Strukturtests angepasst.

## 21.09.2026 – Einfache Leads mandantenbezogen anlegen und bearbeiten

Lokaler Schreibablauf für offene Anfragen: Kundenauswahl mit gemeinsamer Livesuche und Mandantenfilter, Anlage mit festem Arbeitsmandanten sowie Bearbeitung von Betreff/Beschreibung. Neues explizites Bereichsschreibrecht **leads** erforderlich; keine automatische Übernahme der Angebotsrollen. Signierter Formular-/Arbeitsbereichsbezug, transaktionale Rechte-/Zuordnungsprüfung, Schutz vor veralteten Formularen, Wiederholungsschutz und atomare Historie. Migration 023 ergänzt das Audit. Bestehende importierte, Kalender- und Mail-Leads bleiben in diesem Ablauf gesperrt. Datenbank-, HTTP-/Browser-, Design- und Strukturprüfungen bestanden; temporäre synthetische Testrechte/-leads entfernt. Handbuch 29, Projektunterlagen und Funktionsregister aktualisiert. Keine Produktivbereitstellung.

## 21.09.2026 – Umsatzpotenzial in der Angebots-Aktionsfläche

Bereich „Umsatzpotenzial & Wahrscheinlichkeit“ in die bestehende Aktionsfläche verschoben und an deren Darstellung angepasst. Kompakte Werte, Bearbeitungszugang und Berechtigungen bleiben erhalten; keine separate Karte unter den Informationskarten. Struktur- und Berechtigungsregressionen geprüft.

## 21.09.2026 – Eigener Umsatzpotenzial-Bereich in Angebotsdetails

Detailansicht erhält unter den Informationskarten einen eigenen Bereich „Umsatzpotenzial & Wahrscheinlichkeit“ mit kompakten Werten und zugehöriger Bearbeitungsaktion. Berechtigte können auch leere Werte dort erfassen; nach Speicherung führt die Rückkehr direkt zum Bereich. Sichtbarkeit und Bearbeitung bei gesperrten Angeboten bleiben berechtigungsgebunden. Darstellungstests ergänzt.

## 21.09.2026 – Umsatzplanung trotz Angebotssperre bearbeitbar

Separate Controller-/Service-/View-Strecke für interne Umsatzplanung mit expliziten Angebots- und Planungsrechten, CSRF und Audit-Ereignis `offer.sales_potential.saved`. Links in Detailansicht und Sperrhinweis, auch bei leeren Planungswerten. Speichert nur Umsatz, Zeitraum und Wahrscheinlichkeit; Status, Inhalt und Sperren bleiben unverändert. Versteckte Angebote und der begrenzte Mandantenpilot bleiben ausgeschlossen. Regressionen für Status-/Versandsperren, Feldbegrenzung, Rechte und Validierung ergänzt; Handbuch 26 aktualisiert. Keine zusätzliche Migration, nicht produktiv bereitgestellt.

## 21.09.2026 – Aktionsbuttons bündig zur Status-Badge

Aktionsbuttons in der Angebotsübersicht verteilen sich gleichmäßig auf die 150 px breite Status-Badge. Auch mit Freigabeaktion bleibt es eine Reihe; die Freigabeaktion ist als beschriftetes Icon mit Tooltip zugänglich. Browserregression prüft gleiche Buttonbreiten und bündige Außenkanten.

## 21.09.2026 – Umsatzpotenzial in normaler Schrift, Inhaber abgekürzt

Umsatzpotenzial und Wahrscheinlichkeit werden in normaler Schriftstärke angezeigt. Spaltenüberschrift „Inhaber“ auf „Inh.“ gekürzt. Darstellungstests angepasst.

## 21.09.2026 – Angebotsbezeichnung auf 50 sichtbare Zeichen begrenzt

In Angebotsübersicht und mobilen Karten wird die Angebotsbezeichnung auf maximal 50 Zeichen einschließlich Auslassungszeichen gekürzt. Projektname bleibt separat vollständig, vollständiger Angebotstitel per Tooltip verfügbar. Keine Änderung an gespeicherten Titeln. Grenzfälle 49/50/51 Zeichen und Umlaute im Browsertest abgedeckt.

## 21.09.2026 – Umsatzpotenzial mit senkrechtem Trennstrich

Kompakte Werteanzeige auf „€ 300T pro Jahr | 25%“ angepasst. Das Trennzeichen erscheint nur, wenn Umsatz und Wahrscheinlichkeit vorhanden sind. Formatierungstest aktualisiert.

## 21.09.2026 – Kunde und Angebotsbezeichnung in zwei Zeilen

Angebotsliste und mobile Karten zeigen den Kunden in der ersten Zeile und „Projekt | Angebotsbezeichnung“ darunter. Fehlende Bestandteile erzeugen kein überflüssiges Trennzeichen. Darstellungstests angepasst.

## 21.09.2026 – Umsatzpotenzial in kompakter Euro-Kurzform

Angebotsliste, mobile Karten und Detailanzeige verwenden beispielsweise „€ 300T pro Jahr / 25%“. Beträge ab 1.000 EUR erscheinen in Tausend (T), auf höchstens zwei Nachkommastellen gerundet; überflüssige Nullen entfallen. Fehlende Werte und zugehörige Trennzeichen bleiben leer. Gespeicherte Beträge und genaue Formulareingaben bleiben unverändert. Formatierungsregressionen ergänzt.

## 21.09.2026 – Direkte Leadansicht im Mandantenpilot

Priorität auf Kunden, Angebote und Leads; Umsatzimporte zurückgestellt. Vorhandener Lead-Detailpfad delegiert lokal an `TenantLeadController` und `TenantLeadReader`. Gemeinsamer `LeadReadFilter` für Unternehmensvorschau und Detail: Mandant/Kunde, explizites Leserecht, Kontakt-/Adresskonsistenz, Angebotsobjektrecht und Ausschreibungsrecht. Links aus der Kundenübersicht enthalten den Mandanten; Inhalt wird als Text escaped, verknüpfte Angebote nur über ihren geprüften Detailpfad geöffnet. POST auf diesem Detailpfad ist im Pilot gesperrt. Gezielte Datenbank-, View-, HTTP-/Browser-, Struktur- und Designprüfungen bestanden; bestehende veraltete Erwartung im allgemeinen Routentest in Handbuch 29 dokumentiert. Keine Migration oder automatische Rechtevergabe. Handbuch 29 und Projektunterlagen aktualisiert; nicht produktiv bereitgestellt.

## 21.09.2026 – Umsatzplanung ohne wiederholte Beschriftungen

Angebotsliste, mobile Karten und Detailanzeige zeigen ausschließlich vorhandene Umsatzwerte samt Zeitraum und darunter die Wahrscheinlichkeit. Die Beschriftungen „Erwartetes Umsatzpotenzial“ und „Abschlusswahrscheinlichkeit“ entfallen dort; Eingabefelder behalten ihre Labels. Darstellungsregression ergänzt.

## 21.09.2026 – Fehlende Umsatzplanung leer anzeigen

Fehlende Umsatzpotenzial- und Wahrscheinlichkeitswerte bleiben in Angebotsliste, mobilen Karten und Detailansicht leer. Keine Platzhalter oder Beschriftungen für fehlende Werte; vorhandene Teilangaben und ausdrücklich erfasste Nullbeträge bleiben sichtbar. Regressionen für leere, teilweise und Nullwerte ergänzt.

## 21.09.2026 – Angebots-Umsatzplanung mit eigener Berechtigung

Migration 336 ergänzt `offers.sales_potential` und die im Benutzer auswählbare Zusatzrolle „Angebots-Umsatzplanung“. Standardfreigabe für Außendienst; bestehender Superadmin-/Sysadmin-Zugriff und Rollenansicht berücksichtigt. Angebotsliste und mobile Karten zeigen für Berechtigte Umsatzpotenzial samt Zeitraum und darunter Wahrscheinlichkeit. Detailansicht, Formular und Speicherprüfung sind ebenfalls abgesichert; unberechtigte direkte Schreibversuche werden vor Änderungen abgewiesen. Allgemeine Angebotsrechte und der begrenzte Mandantenpilot bleiben bestehen. Berechtigungs-, Rechteentzugs-, Speicher- und Browserregressionen bestanden. Handbuch 26 ergänzt; Migrationen 335 und 336 erforderlich, nicht produktiv bereitgestellt.

## 21.09.2026 – Einheitliche Statusbreite in der Angebotsübersicht

Status-Badges in Desktopliste und mobilen Angebotskarten sind einheitlich 150 px breit und zentriert. Lange Bezeichnungen umbrechen innerhalb des Badges. Bestehende Farben und Freigabe-Tooltips bleiben erhalten. Keine Migration erforderlich; CSS-Version aktualisiert.

## 21.09.2026 – Angebotsübersicht kompakter ausgerichtet

Personenspalten Inhaber, AD und D mit reduziertem horizontalem Abstand. Kunde, optionale Projektbezeichnung und Angebotsbezeichnung stehen in dieser Reihenfolge in einer gemeinsamen Spalte. Status und Aktionen teilen sich eine Spalte: Status oben, Buttons darunter in einer Reihe. „gültig bis“ verwendet das kurze Datum `05.10.26` und bleibt einzeilig. Der allgemeine Tipptext der Firmen-Livesuche entfällt im Angebotsfilter; Auswahl- und Fehlermeldungen bleiben verfügbar. Bestehende Rechte und mobile Angebotskarten bleiben erhalten. Browserprüfungen für kompakte Liste, optionale Projekte, Freigabeaktionen, Filterausrichtung und gemeinsame Firmen-Livesuche bestanden; keine Migration nötig, nicht produktiv bereitgestellt.

## 21.09.2026 – Umsatzvorschau im Unternehmensakt mandantenbezogen

Migration 022 ergänzt die Mandantenzuordnung für `revenue_facts` über verifizierte Wenzel-Kunden. `TenantCustomerRevenue` prüft explizites Leserecht **revenue**, Mitgliedschaft/Freigaben und Kunden-, Adress- und Importquellenbezüge für Jahresauswahl, Zähler und Summen. Umsatz, Kosten und Deckungsbeitrag werden je Währung und Quelle getrennt ausgewiesen. Kein globaler Konzern-/Jahresspeicherpfad oder Buchungs-/Exportlink im lokalen Pilot. Datenbank-, View-, Struktur-, Design- und Browserprüfungen bestanden; Handbuch 29 ergänzt. Keine automatische Rechtevergabe und keine Produktivbereitstellung.

## 21.09.2026 – Umsatzplanung und Abschlusswahrscheinlichkeit in Angeboten

Anlegen/Bearbeiten und interne Detailansicht um erwarteten Umsatz in EUR, Zeitraum wie bei Leads und optionale Abschlusswahrscheinlichkeit erweitert. Gemeinsame Lead-Validierungs- und Formatierungsregeln; Speicherung atomar mit den Angebotsstammdaten. Ältere Formulare bewahren vorhandene Werte, Kopien und Versionen übernehmen sie. Migration `335_offer_sales_potential.sql` erforderlich; Handbuch 26 ergänzt. Speicher-/Validierungs-, Kopier-/Versions-, Lead- und Architekturregressionen sowie Browsertest für Eingabe, erneutes Laden, Leeren und mobile Darstellung bestanden. Keine Änderung an Preisen, Kunden-PDF oder Erfolgsstatistik. Lokal umgesetzt, nicht produktiv bereitgestellt.

## 21.09.2026 – Dokumentübersicht im Unternehmensakt mandantenbezogen

Migration 021 ergänzt Mandantenzuordnung für Unternehmensdokumente und Adresskarten; einmalige Zuordnung nur über verifizierte Wenzel-Kunden. `TenantCustomerDocuments` filtert Metadaten und Zähler nach explizitem Leserecht `documents`, Mitgliedschaft/Freigabe, Kunden-/Kontaktbezug und gegebenenfalls Angebotsobjektrecht. Widerrufene Dokumente bleiben unsichtbar. Pilotübersicht lädt keine Dateipfade, öffentlichen Tokens, Inhalte, Kartenkoordinaten oder Downloadprotokolle und bietet keine alten Datei-/Bearbeitungslinks. Datenbank-, Struktur- und Designregressionen bestanden. Keine automatische Rechtevergabe oder produktive Bereitstellung; Handbuch 29 ergänzt.

## 21.09.2026 – Lead-Übersicht im Unternehmensakt mandantenbezogen

Migration 020 ergänzt die Lead-Mandantenzuordnung mit verifizierter Wenzel-Kundenzuordnung. `TenantCustomerLeads` filtert Liste/Zähler nach explizitem Leserecht `leads`, Kundenzuordnung und Löschstatus. Verknüpfte Angebote benötigen zusätzlich das Angebots-/Objektleserecht; verknüpfte Ausschreibungen das Mandanten-Leserecht `tenders`. Widersprüchliche Kontakt-/Adressbezüge werden ausgeschlossen. Gemeinsamer SQL-Leserechtefilter für Ausschreibungen und Leads extrahiert. Pilotvorschau zeigt nur Datum, Betreff und Status samt Suche, keine globalen Detail-/Versandaktionen. Datenbank-, Browser-, View-/Design- und bestehende Strukturprüfungen bestanden; keine automatische Rechtevergabe oder Produktivbereitstellung.

## 21.09.2026 – Ausschreibungsübersicht im Unternehmensakt mandantenbezogen

Migration 019 ergänzt die Mandantenzuordnung an Ausschreibungen und übernimmt im synthetischen lokalen Bestand ausschließlich verifizierte Wenzel-Kundenzuordnungen. `TenantCustomerTenders` liest eine begrenzte Übersicht ohne Portalzugänge, Dateien oder globale Ansprechpartnerdaten. Liste und Zähler prüfen aktive Mitgliedschaft, Mandant, Arbeitsbereich und explizites Mandanten-Leserecht `tenders` einschließlich persönlicher Ausnahmen. Der gemeinsame Angebots-/Ausschreibungszähler im lokalen Unternehmensakt ist damit gefiltert. Keine automatische Rechtevergabe; keine Detail-/Bearbeitungslinks in dieser Pilotübersicht. Datenbank-, Struktur- und Designprüfung bestanden. Keine produktive Bereitstellung; Details in Handbuch 29.

## 21.09.2026 – Angebotsliste im Unternehmensakt mandantenbezogen

Im lokalen Angebots-Pilot lädt `CustomerShowService` Angebote über `TenantCustomerOffers`: derselbe Aktions-/Objektfilter wie in der Angebotsübersicht, gleicher Kundenmandant, Papierkorbausschluss und gefilterter Gesamtzähler. `CustomerController` bindet an den aktuellen Arbeitsmandanten und weist widersprüchliche Mandantenparameter ab. Separate Pilot-Teilansicht mit Suche und mandantengebundenem Detailverweis; keine alten PDF-/Bearbeiten-/Papierkorb-Aktionen innerhalb dieser Liste. Adressen/Routen bleiben unverändert. Datenbank-, Browser-, Struktur- und Designprüfung bestanden. Leads, Ausschreibungen, Dokumente und Umsätze sind noch nicht isoliert; keine Produktivbereitstellung.

## 21.09.2026 – Unternehmensrouten unter Adressen

Separaten Routenreiter in der Unternehmensansicht entfernt und vorhandenen Routenbereich direkt nach der Adressliste angeordnet. Übersichtskachel, alte Anker und gespeicherte Routen-Auswahl öffnen Adressen. Unternehmensregister umbrechend statt horizontal scrollend. Keine Änderung an Datenumfang, Routenfunktionen oder Berechtigungen; Handbuch 24 aktualisiert. Browsertest mit alten Routenlinks, gespeicherter Auswahl und 1440/900/390 px Breite sowie bestehende Strukturprüfung bestanden. Lokal umgesetzt, nicht produktiv bereitgestellt.

## 21.09.2026 – Mandantendomains bei Anmeldung und Sitzungsprüfung

Neue lokale `TenantLoginAccess`-Prüfung für Passwort-/2FA-/Gerätesitzung, Microsoft-Anmeldung und Browser-Testzugang. `Auth::check()` prüft die Mandantenfreigabe erneut; entzogene Mitgliedschaft sperrt laufende Sitzungen und neue Anmeldungen trotz korrektem Passwort. Fachlogik liegt im neuen Service, direkte Auth-Einstiege delegieren nur. Policy-, echte lokale Login-/Widerrufs- und vorhandene Authentifizierungsregressionen bestanden. Synthetische Mitgliedschaft wiederhergestellt; keine neue Migration, kein Deployment und keine GlobalMind-Freigabe. Handbuch 32 aktualisiert.

## 21.09.2026 – Interne Angebotslinks mit Mandantenbezug

`ApplicationUrlService::offer` verwendet im lokalen Mandantenpilot den neuen `TenantOfferUrl`-Service: Angebots-/Kundenmandant, gespeicherte Domain, aktive Freigaben und Papierkorbausschluss; explizite Mandantenkennung im Ziel. Fehlende Zuordnung liefert keinen Link. Lokale synthetische Links bleiben auf Loopback, ungeprüfte Host-/APP_URL-Werte beeinflussen sie nicht. URL-, Vorlagen-, Erinnerungs- und Freigabebenachrichtigungsregressionen bestanden. Keine Versandfreigabe oder produktive Umstellung; Details in Handbuch 32.

## 21.09.2026 – Arbeitsmandant an gespeicherte Einstiegsdomain gebunden

Lokaler `TenantWorkspace` filtert verfügbare Arbeitsmandanten anhand der konfigurierten Domain. Fremde Wechsel und unbekannte Hosts werden abgewiesen; Mitgliedschaft und Freigaben bleiben erforderlich. Sitzungs-/Formularrevision an Host und aufgelöste Zuordnung gebunden. Domainänderungen entziehen den bisherigen Kontext, ohne stillen Mandantenwechsel. Neutrale Loopback-Testhosts bleiben erhalten. Datenbank- und lokale HTTP-Regressionen geprüft; kein Deployment und keine Aufhebung der GlobalMind-Sperre. Details in Handbuch 32.

## 21.09.2026 – Einstiegsdomain in der Mandantenpflege

Auf Nutzerwunsch ist die Domain je Mandant unter Einstellungen → Mandanten & Rechte → Mandantenpflege editierbar. Migration 018 speichert `entry_domain` eindeutig und belegt Wenzel/GlobalMind vor. Hostauflösung und kanonische Basisadressen verwenden diese Einstellung statt einer festen Zuordnung im PHP-Code. Validierung, Versionsschutz und atomare Historie einschließlich Domainänderungen; neue Mandanten-ID nach Insert unabhängig von AuditedPDO ermittelt. UI folgt den bestehenden Designkomponenten. Lokale Datenbank-, HTTP-, Domain-, öffentliche-Link- und Designprüfungen bestanden; Teständerungen zurückgesetzt. GlobalMind-Einrichtungssperre bleibt bestehen; keine Produktivbereitstellung. Details in Handbuch 32.

## 21.09.2026 – GlobalMind-Domain und lokale öffentliche Angebotslinks

`weconnect.global-mind.at` fest GlobalMind zugeordnet; Betreiber bestätigt gemeinsamen Server und Document Root `public`. Einrichtungssperre vor Anmeldung/DB-Zugriff und Apache-Dateiauslieferung vorbereitet. Technisch notwendiger früher Hostschutz im gemeinsamen Bootstrap; keine neue Fachlogik im Frontcontroller. Kanonische URL-Auflösung ergänzt, globale URL-Erzeugung noch nicht migriert. Betrieb, nginx-Grenze und Freigabekriterien in [Handbuch 32](32-mandantendomains.md).

Migration 017 und explizite Token-/Mandanten-/Angebotsbindung für eine lokale Wenzel-Lesevorschau. Falsche Domain, deaktivierte Bindung und Papierkorb sperren den Zugriff; alte öffentliche Schreib-/Download-/Fotowege und Token-Erzeugung im Pilot blockiert. Domain-, MariaDB-, HTTP-, Legacy- und Designprüfungen bestanden. Keine produktive Bereitstellung oder Infrastrukturänderung.

## 21.09.2026 – Angebotspapierkorb je Mandant

Lokales Verschieben, mandantengefilterte Papierkorbliste/Suche und Wiederherstellen mit getrennten Aktionsrechten, Objektumfang, signierter Aktions-/Arbeitsmandantenbindung und Versionsschutz. Migration 016 und atomare Papierkorbhistorie. Keine physische Löschung, keine automatische Absicherung öffentlicher Links oder weiterer Folgewege. Datenbank-/HTTP-/Legacy-/Designregression bestanden; Beispielangebot wiederhergestellt. Betriebsdetails in Handbuch 29. Keine produktive Bereitstellung.

## 21.09.2026 – Rumänische VIES-Adressen erkennen

Rumänische Ortsname–PLZ–Straße-Anordnung ergänzt. Gemeindepräfix und Straßenkennzeichnung entfernt, sechsstellige PLZ sowie Gebäude-/Wohnungszusätze erhalten. VIES-UID liefert den Länderkontext; Widersprüche bleiben prüfpflichtig. Live- und gespeicherte Vergleiche berücksichtigen das Format. Format- und VIES-Regressionen mit dem gemeldeten Beispiel ergänzt; Kapitel 21 aktualisiert.

## 21.09.2026 – Globale Lupe und rechtlicher SN-Firmenname

Unternehmenssuche blendet die Lupe bei befülltem Feld global aus. Shipping.net AddressName1 dem rechtlichen Namen zugeordnet: Vergleich, Einzelübernahme am Unternehmen, Neuanlage und Auffüllen fehlender Werte angepasst; VIES-Korrekturen behalten Vorrang. Regressionen und Handbuch aktualisiert.

## 21.09.2026 – Richtiger Firmenname in der SN-Unternehmensauswahl

ID-Platzhalter durch tatsächlichen WeConnect-Namen ersetzt. Vorauswahl, Vergleichswechsel und Übernahmen aktualisieren Suchfeld und Auswahlkarte; doppelte Optionen desselben Unternehmens entfernt. Regressionen und Kapitel 21 ergänzt.

## 21.09.2026 – Nicht zutreffende VIES-Felder

Shipping.net-Kundennummer und ergänzender Firmenname sind keine VIES-Felder. Anzeige auf „Nicht zutreffend“ gesetzt und von dynamischer VIES-Befüllung/Fehleranzeige ausgenommen. Darstellungsregression und Kapitel 21 angepasst.

## 21.09.2026 – Mandantenbezogene Angebotskommentare

Lokales Kommentieren mit Aktions-/Objektprüfung, signiertem Arbeitsmandantenbezug, Schutz vor doppelter Übermittlung und atomarem Audit. Separate mandantengebundene Speicherung (Migration 015, Flag `TENANT_OFFER_COMMENTS`), gemeinsame Anzeige mit bestehenden Angebotskommentaren. Keine Lead-/Kalender-/Benachrichtigungsfolge im Pilot. Echte lokale Audit-Anbindung, Datenbank-, HTTP-, bestehende Kommentar- und Designregression geprüft; Grenzen in Handbuch 29. Keine produktive Bereitstellung.

## 21.09.2026 – VIES-Entscheidungen, Adresserhalt und getrennte Namensfelder

Explizite Änderungsvorschau und sofortiges transaktionales Speichern für Neuanlage, VIES-Korrektur, Erhalt der bisherigen Hauptadresse als Niederlassung, SN-Niederlassung und bestehende Adresszuordnung. Vorhandene Niederlassungen wiederverwenden, Shipping.net-Zuordnungen mitführen, gültige serverseitige VIES-Prüfung sowie Schutz vor veralteten/replayten Vorschauen. Neuer geschützter POST-Endpunkt, Audit und Importsperre; keine Migration. Folgeimporte überschreiben befüllte abweichende Hauptdaten nicht automatisch.

Schreibweisen-/Rechtsform-Erkennung und mehrzeilige Adresse mit ausgeschriebenem Land ergänzt. Kundenname (SN AddressName1), rechtlicher Name (VIES) und ergänzender Firmenname (SN AddressName2–4) getrennt. Service-, Controller-, Rollback-, Import- und Browsertests ergänzt; Kapitel 21 aktualisiert. Lokal umgesetzt, nicht produktiv bereitgestellt.

## 21.09.2026 – Vorbereitende Angebotsstatus mandantenbezogen ändern

Lokaler Schreibbaustein für Entwurf/Angelegt/In Prüfung mit Arbeitsmandantenbindung, Aktions-/Objektprüfung, Versionsschutz und atomarem Audit. Migration 014 und Flag `TENANT_OFFER_STATUS_WRITES`; Versand-/Freigabe-/Abschlussstatus weiterhin gesperrt. Bestehender Ablauf außerhalb des Mandantenpiloten bleibt erhalten. Datenbank-/HTTP-/Workflow-/Designregression; Details und Grenzen in Handbuch 29. Keine produktive Aktivierung.

## 21.09.2026 – Benutzerzuordnung je Mandant

Lokale Mitgliedschaftspflege mit Aktiv-/Sperrstatus und vorhandenen Mandantenrollen, Einstieg aus Mandantenpflege und Benutzer. Separate Registry-Berechtigung, Selbstschutz, CSRF, signierter Versionsbezug, fremde Rollen gesperrt und atomare Änderungshistorie. Migration 013, Datenbank-/HTTP-Regression und Designprüfung. Mitgliedschaft aktiviert keinen Mandanten; persönliche Rechteausnahmen bleiben erhalten. Details in Handbuch 29. Keine produktive Bereitstellung.

## 21.09.2026 – Gemeinsamer Adressvergleich und Ländererkennung

Shipping.net, WeConnect und VIES in einer Tabelle zusammengeführt; CSV-Originalwerte bei Abweichungen in derselben Zelle. Einheitliche Adressdarstellung, Länder-Aliase/PLZ-Präfixe und Konflikterkennung ergänzt. Aktuelle VIES-Prüfung für alle zuordenbaren Ergebnistypen, Originalantwort bei nicht eindeutig zerlegbaren Adressen erhalten. Regressionen und Kapitel 21 angepasst. Keine Migration; lokal umgesetzt.

## 21.09.2026 – Drei Spalten beim SN-Importvergleich

Shipping.net-CSV-Originalwerte, aufbereitete Importdaten und aktuelle WeConnect-Stammdaten in jeder Ergebniszeile gegenübergestellt. Aufbereitung separat markiert; Originalfelder werden in neuen Berichten erhalten. Fehlende Originalfelder alter Berichte ausdrücklich gekennzeichnet. Mobile Darstellung und Regressionen ergänzt; Kapitel 21 aktualisiert. Keine Migration, lokal umgesetzt.

## 21.09.2026 – Neueste SN-CSV zuerst

Dateiauswahl im SN-Unternehmensabgleich nach Änderungszeit absteigend sortiert; bei Zeitgleichheit Dateiname natürlich absteigend. Chronologische Worker-Verarbeitung bleibt erhalten. Regressionstest ergänzt, Kapitel 21 aktualisiert.

## 21.09.2026 – VIES-Vergleich bei manueller SN-Zuordnung

Aktuelle Prüfung der Import-UID für sichtbare manuelle Fälle ergänzt: Gegenüberstellung von Import, WeConnect und VIES mit Status, Abfragezeit und Wiederholung. Geschützter POST-Endpunkt, serverseitige Importquelle und keine automatische Änderung oder Zuordnung. Bestehender VIES-Dienst, keine Migration. Betriebsablauf in Kapitel 21 dokumentiert. Lokal umgesetzt; keine produktive Bereitstellung.

## 21.09.2026 – Kompakte Benutzer- und Mandantenanzeige

Benutzerknopf auf Initialen reduziert, Mandantenanzeige auf WZ/GM/WC. Vollständige Namen weiterhin als Tooltip, barrierefreie Beschriftung und im Menü. Keine Änderung der Freigaben oder Mitgliedschaften. Lokale HTTP-Regression um die kompakte Darstellung ergänzt.

## 21.09.2026 – Arbeitsmandant in der Kopfzeile

Lokale Kopfzeilenanzeige und Umschalter mit aktiven Mitgliedschaften und separater operativer Freigabe, Mandantenstartseite, signiertem POST-/Revisionsschutz, Warnung bei ungespeicherten Änderungen und alten Tabs. Angebotslesewege prüfen den Arbeitsmandanten zusätzlich. Migration 012 und Flag `TENANT_WORKSPACE_UI`; nur Wenzel freigegeben. Datenbank-, HTTP-, Browser- und Navigationsregression geprüft. Keine produktive Bereitstellung; Grenzen und Installation in Handbuch 29.

## 2026-09-21 – Globale Länder-Livesuche und FTL-Anfragen

## 21.09.2026 – Mailversand und Nummernkreise je Mandant

Lokale Mandantenprofile für Mailversand mit Vorschauübernahme vom primären Mandanten Wenzel, ohne Übernahme von Kennwörtern/OAuth-Verbindungen. Separate Präfixe/Formate/Zähler für Angebote, Kunden und Kooperationen; transaktionale Reservierung mit Kollisionsprüfung und expliziten Mandanten-APIs. Rechte, CSRF, signierter Kontext, Revisionsprüfung, verschlüsselte mandantengebundene SMTP-Kennwörter und atomare Historie. Migration 011, Flag `TENANT_OPERATION_UI`, lokaler Schlüssel `TENANT_MAIL_KEY`. Datenbank-/HTTP-/Parallelitätsprüfungen, bestehende Versand-/Nummernregression und Designprüfung bestanden. Keine externen Nachrichten, kein produktives Deployment; OAuth und bestehende Fachaufrufer noch anzubinden. Kapitel 29 aktualisiert.

- Länder-Einzelauswahlen automatisch mit Livesuche, Tastaturbedienung, dynamischen Optionen und Pflichtfeld-/Reset-Unterstützung erweitert.
- Interne FTL-Anfragen erfassen Warenbeschreibung, Warenwert und Transportdetails ohne Colli-/Positionsdaten. Prüfung, Speicherung, Lead, Mail und Detaildarstellung angepasst; keine Migration erforderlich.
- Formular- und Browserregressionen ergänzt. Lokale Änderungen; keine produktive Bereitstellung durchgeführt. Details in Handbuch 30 und 31.

# Änderungsprotokoll Betriebshandbuch

## 21.09.2026 – Mandantenbezogene Designverwaltung

Lokale Grunddesign-/Mandantenprofile mit Reitern, eigenen/geerbten Werten, Logo-Upload, Gruppenkopie, Vorschauvergleich und wiederherstellbaren Ständen ergänzt. Eigene profilbezogene Designrechte; CSRF, Kontextbindung, Quellen-/Zielprüfung, Revisionsschutz und atomare Historie. Synthetischen Wenzel-Ausgangsstand gesichert; Migration 010 und Flag `TENANT_DESIGN_UI`. Bestehende globale Werte unverändert, Vorschau isoliert pro Request. Datenbank-, HTTP-, Browser- und Designregression geprüft. Muster-/PDF-Bildschirmvorschau lokal verfügbar; operative/PDF-Laufzeitintegration und produktives Deployment noch offen. Kapitel 29 aktualisiert.

## 21.09.2026 – Livesuche für Kunden- und interne Ansprechpartner

Gemeinsame Auswahlkomponente um Kontakte erweitert und native Einzelauswahlen für Kunden-Ansprechpartner, interne Wenzel-Ansprechpartner, Empfänger und Verantwortliche zentral angeschlossen. Suchbare Namen und vorhandene Kontaktangaben, gleiche Darstellung wie Firmenauswahl, Aktualisierung bei Firmenwechsel und dynamischen Kontaktlisten. Interne Transportanfrage übernimmt weiter den gewählten Empfänger als Lead-Bearbeiter; Kontakt entfernen stellt die allgemeinen Kundendaten wieder her. Pflichtfelder, deaktivierte Einträge und vorhandene ID-/Leerwertsemantik bleiben erhalten. Globale Vorgabe und Kapitel 31 ergänzt. Keine Migration; lokal umgesetzt, nicht produktiv bereitgestellt.

## 21.09.2026 – Globale Firmen-Livesuche im Lead-Stil

Gemeinsame Firmenauswahl zentral im Admin-Layout ergänzt: automatische Treffer, Firmenkürzel und Metadaten, markierte Auswahl, Entfernen, Tastaturbedienung und Schutz vor überholten Antworten. Interne Transportanfrage sowie bestehende Sonderlösungen für Muttergesellschaft, Umsatz, Logistikübernahme, Adresskarte, WeMail, Ausschreibungen, Spot und Shippingnet angeschlossen. Native Firmenlisten werden innerhalb ihrer zulässigen Kandidaten durchsuchbar; Angebots-/Portalgestaltung vereinheitlicht. Globale Vorgabe in AGENTS.md, Betrieb und gemeinsame Auslieferung in Kapitel 31 dokumentiert. Keine Migration oder neue Berechtigung; lokal umgesetzt, nicht produktiv bereitgestellt.

## 21.09.2026 – Bausteinreihung aus der Angebotsstruktur

Bausteinverwaltung zeigt zentrale Strukturnummern. Gemeinsame Sortierung für Angebotsansicht und neue PDFs priorisiert die Angebotsstruktur vor historischen/manuellen Positionen; individuelle Reihung bleibt innerhalb desselben Bereichs erhalten. Kontaktabschnitte im PDF folgen ebenfalls der Konfiguration. Regression für geänderte Haupt-/Unterbereiche, Filter, alte Nummern und PDF-Aufbereitung ergänzt. Kapitel 01 aktualisiert. Keine Migration; lokal umgesetzt, noch nicht produktiv bereitgestellt.

## 21.09.2026 – Mandantenpflege in den Einstellungen

Lokale Übersicht, Anlage deaktivierter Mandanten und Namensänderung unter `/admin/settings/tenants` ergänzt. Kürzel nach Anlage unveränderlich; keine Aktivierung, Löschung, Mitgliedschafts- oder Rechtevergabe. Eigene explizite Registry-Administratorenberechtigung, CSRF, signierter Formularbezug, Revisionsprüfung und transaktionales Audit. Lokale Migration 009; Installer vergibt nur dem geprüften synthetischen `local-admin` den Registry-Zugriff. MariaDB- und HTTP-Regression sowie Designprüfung bestanden. Kein produktives Deployment.

## 21.09.2026 – Zentrale Oberflächenadministration für Mandantenrechte

Einstellungen → Mandanten & Rechte und zusätzlicher Einstieg beim Benutzer ergänzt. Übersicht verbindet Rollen, Benutzer-Ausnahmen, Datenstufen und Außendienstumfang. Neue wirksame Aktionsverwaltung für alle 39 Angebotsfunktionen, getrennt vom Entwurfseditor; Rollenwerte und persönliche Ausnahmen mit Berechtigungsvorschau, Selbstschutz, CSRF, signiertem Kontext, Konfliktschutz und atomarem Audit. Lokale Migration 008 und isolierte Codekopie aktualisiert. Datenbank-/HTTP-Regression sowie Design-/Klassenprüfung bestanden. Nur lokale Angebotsrechte; Mandanten-/Mitgliedschaftsanlage und produktive Umstellung weiterhin offen.

## 21.09.2026 – Internes Anfrageformular im Tools-Menü

Menüeintrag „Interne Transportanfrage“ von Leads nach Tools verschoben, für Desktop und mobile Navigation. Berechtigungen und Direktpfad bleiben erhalten; der zusätzliche Button in der Leadübersicht bleibt verfügbar. Kapitel 30 aktualisiert, Navigationsregression geprüft. Lokal umgesetzt, noch nicht produktiv bereitgestellt.

## 21.09.2026 – Internes Transportanfrageformular mit Lead-Zuordnung

Neues internes Formular unter Leads mit Kundensuche, Kunden-Ansprechpartnern und Empfängerauswahl aus Wenzel-Ansprechpartnern. Stückgut, LTL, FTL, See-, Luftfracht, Schiene/Intermodal, Lager und Sonstiges mit mehreren Ladungspositionen und passenden Zusatzdaten. Ausgewählter Bearbeiter wird verantwortlicher Benutzer des offenen Anfrage-Leads; Ersteller bleibt protokolliert. Ausschließlich interner Versand, keine Kundenbestätigung. Bestehende Anfrageablage wiederverwendet, interne Herkunft in Metadaten und Ansicht gekennzeichnet. Eigenständiger Controller/Services/View/Assets, deklarative Rechte und CSRF, Wiederholungsschutz. Service-/Controller-/Browserregression und bestehende öffentliche Formularregression bestanden. Keine neue Migration oder externe Runtime-URL. Kapitel 30 ergänzt; lokal umgesetzt, noch nicht produktiv bereitgestellt.

## 21.09.2026 – Angebotskommentare lokal mit eigenem Leserecht

Separater TenantOfferCommentReader verbindet Angebotsleserecht, Kommentare-Leserecht und Objektumfang direkt in SQL. Nur ursprüngliche Angebotskommentar-Leads mit passender Kunden-/Angebotszuordnung; gelöschte Einträge und allgemeine Leads ausgeschlossen. Keine internen Notizen, Metadaten oder Folgeaktivitäten. Bis zu 50 Einträge mit Hinweis auf weitere, sichere Klartextausgabe. Gemeinsamer Filter unterstützt getrennt gebundene Aktionsprüfungen. Datenbank-/View-Regression und Design-Audit bestanden; Projektunterlagen und Kapitel 29 ergänzt. Keine neue Migration oder Produktivänderung.

## 21.09.2026 – Mandantenbezogene Bausteinübersicht und Frachtpositionen

Lokale Angebotsdetails um aktive Bausteinbezeichnungen in Dokumentreihenfolge und gespeicherte Frachtpositionen ergänzt. Beide Abfragen verwenden erneut den vollständigen Mandanten-/Objekt-/Aktionsfilter. Bausteinverweise von Frachtpositionen müssen aktiv und demselben Angebot zugeordnet sein. Keine internen JSON-/Kalkulationsdaten, Tarifbibliothek, Notizen oder Neuberechnung. Vollständige Bausteininhalte und operative Aktionen bleiben offen. Regression und Betriebs-/Projektunterlagen erweitert; keine Migration und keine Produktivänderung.

## 21.09.2026 – Mandantenbezogene Angebotsdetails um Positionen erweitert

Separater lesender Detaildienst und Designsystem-View zeigen Projekt, Kundennummer, Datumsangaben, Währung und gespeicherte Angebotspositionen. Kopf und Positionen jeweils direkt durch Mandant, Objektumfang und Aktionsrecht gefiltert; keine alten Wartungs-/Entsperraktionen, internen Kalkulationsfelder oder Token. Keine Neuberechnung oder unvollständige Gesamtsumme. MariaDB-/HTTP-/View-Regression und Design-Audit bestanden. Keine neue Migration, Aktivierung weiterhin nur lokal; Bausteine, Frachttarife und weitere Aktionsbereiche bleiben offen. Projektunterlagen und Kapitel 29 ergänzt.

## 21.09.2026 – Kompakte Portalübersicht mit aufklappbaren Details

Portalzeilen zeigen im geschlossenen Zustand ausschließlich Portalbezeichnung und Kunde. Native Details-/Summary-Elemente öffnen alle bisherigen Informationen und Aktionen per Maus oder Tastatur, auch ohne JavaScript. Responsive Darstellung und sichtbarer Tastaturfokus; Passwortabruf weiterhin ausschließlich über die eigene Aktion. Portalview und `tender-portals.css?v=2` gemeinsam ausliefern, keine Migration. Browserregression um geschlossene Startansicht, Tastaturbedienung und Desktop-/Mobilansicht erweitert. Lokal umgesetzt, noch nicht produktiv bereitgestellt.

## 21.09.2026 – Portalpasswort in Ausschreibungen wieder anzeigen

TypeError beim POST auf `/admin/tenders/credentials` behoben: Der Controller übergibt die bestehende PDO-Verbindung beim Entschlüsseln; der Credential-Service verwendet bei ausgelassenem PDO-Parameter wieder `Database::pdo()` statt des wirkungslosen `$pdo ?? $pdo`. Gleichen Fallback beim Verschlüsseln korrigiert. Keine Änderung am Verschlüsselungsformat oder Schlüssel, keine Neueingabe bestehender Passwörter nötig. Regression für Anzeigen, Kopieren, unlesbare/fehlende Passwörter, Berechtigung und CSRF sowie Service-Aufrufe ohne explizites PDO. Lokal umgesetzt, noch nicht produktiv bereitgestellt.

## 21.09.2026 – Ausschreibungsportale automatisch aufnehmen

Anlegen und Bearbeiten einer Ausschreibung registriert deren Link samt Kunde und verschlüsseltem Portalzugang in der Portalliste. Wiederverwendung nach Kunde, Host/Port und Benutzername; vorhandene Einstellungen bleiben erhalten. Neue Einträge ohne Login-Erinnerung, Zuständigkeit vom aktiven Ausschreibungseigentümer oder speichernden Benutzer. Gemeinsame Transaktion verhindert teilweise Speicherung; Formularhinweis bei ungültigem Link oder fehlender Migration 318. Datenbankverbindung bei der Passwortverschlüsselung im Schreibservice explizit übergeben. Kein Massenimport, keine neue Migration. Service-/Schreibregressionen bestanden; Kapitel 04/05 aktualisiert. Lokal umgesetzt, noch nicht produktiv bereitgestellt.

## 21.09.2026 – Ausschreibungsfortschritt bei Abschluss korrigiert

Als Abschluss konfigurierte Ausschreibungsstati (standardmäßig Fertig, Abgegeben, Gewonnen, Verloren und Abgebrochen) zeigen jetzt unmittelbar 100 % Fortschritt. Bisher trug der Abschlussstatus lediglich 20 Prozentpunkte zur Checkliste bei, sodass abgegebene Ausschreibungen beispielsweise bei 40 % blieben. Offene Stati behalten die bisherige Berechnung. Regression prüft Standard- und eigene Abschlussstati, fehlende Unterlagen, offene Preisanfragen sowie Wiederöffnung. Keine Migration oder Datenkorrektur nötig; lokal umgesetzt, noch nicht produktiv bereitgestellt. Details in Kapitel 27.

## 18.09.2026 – Standard-Trailer für FTL aus der Transportverwaltung

Transportverwaltung um die Auswahl „Standard-Trailer für FTL“ ergänzt. Nur aktive Trailer sind zulässig; Speicherung über die bestehende POST-Route mit transport.manage und CSRF. Die Einstellung transport_default_ftl_vehicle_id in offer_settings referenziert das Fahrzeug. Neue FTL-Relationen und weitere Frachtpositionen im Angebotsbaustein übernehmen dessen Bezeichnung; gespeicherte oder manuell angepasste Werte bleiben bestehen. Ohne gültige Auswahl gilt Standard-Planentrailer. Keine Migration. Service-/Renderer-Regression und Browserprüfung bestanden; lokal umgesetzt, noch nicht produktiv bereitgestellt.

## 18.09.2026 – Gemeinsamer PDF-Kopf für gleiche LTL-/FTL-Relationen

Aufeinanderfolgende identische LTL-, Stückgut- und FTL-Relationen erhalten im PDF nur einen Relationskopf. Verglichen werden Transportart sowie sämtliche normalisierten Abhol- und Zustelladressen in ihrer Reihenfolge; eine Änderung erzeugt einen neuen, fortlaufend nummerierten Kopf. Positionsdaten, Preise, gespeicherte Relationsidentitäten und Gesamtgewichte bleiben erhalten. Die FTL-Direkteingabe trennt Relationen und Frachtpositionen: „Weitere Frachtposition hinzufügen“ ergänzt innerhalb der aktuellen Relation ausschließlich Anzahl, Trailer, Beladung (einschließlich Sonstiges-Text) und Positionspreis. Adressen, Beschreibung und Merkmale werden einmal je Relation erfasst. „Relation hinzufügen“ legt eine leere Relation mit einer ersten Position an. Die neuen Teilviews unter offers/spot und das Asset offer-ftl-positions.js bilden dieselbe Struktur für vorhandene und neu angelegte Relationen ab. Speicherung unterstützt verschachtelte Positionen und alte flache Formulare; gemeinsamer Relationsschlüssel erhält die Zuordnung beim Wiederöffnen. PDF gruppiert diese Positionen in einer Tabelle. Renderer-Regressionen und isolierter Browsertest ergänzt; lokale PDF-Sichtprüfung mit synthetischen Daten. Keine Migration; noch nicht produktiv bereitgestellt.

## 18.09.2026 – Zusatzleistungen übernehmen und bearbeiten repariert

Die gemeinsame Editor.js-Formularübermittlung erhält jetzt Name/Wert und Formularziel des angeklickten Submit-Buttons auch nach dem asynchronen Speichern. Dadurch geht die Übernahme-Aktion nicht mehr verloren. Der Übernahme-Button verwendet den Verzeichnispfad mit abschließendem Slash, um POST-Verluste durch Webserver-Weiterleitungen zu vermeiden. Asset-Version im Admin-Layout aktualisiert. Isolierter Browsertest mit echtem Editor.js prüft Übernahme, editierbare Preisfelder, anschließendes Speichern und Weiternavigation mit/ohne JavaScript; bestehende Service-, Renderer- und Editor-Regressionen bestanden. Keine Datenmigration; lokal umgesetzt, noch nicht produktiv bereitgestellt. Auslieferungshinweise in Kapitel 05.

## 17.09.2026 – Bestehende Angebots-Lesewege lokal an Mandantenrechte angeschlossen

Vorhandene Listenlogik in OfferListPageService ausgelagert; OfferReadController übernimmt die bestehenden GET-Einstiege für Liste/Detail. Lokaler Schalter TENANT_OFFER_READS, expliziter Mandant, gleiche Rechtefilter für Treffer, Zähler und Auswahlwerte, bestätigte Eigen-Regel sowie mandantentreue Navigation. Kein altes Filtergedächtnis im lokalen Mandantenmodus. Detail zunächst als reine Grunddatenansicht ohne bisherige Wartung/Entsperrung. Aktionslinks im lokalen Listenmodus begrenzt; übrige direkte Wege bleiben unverändert und müssen separat abgesichert werden. MariaDB-/HTTP-Regression, bisheriger Modus und Listenstrukturtests bestanden; Desktop/Mobil geprüft. Betriebshandbuch und Projektregister aktualisiert. Keine Produktivänderung.

## 17.09.2026 – Außendienst-Umfang lokal einstellbar

Drei mandantenbezogene Modi umgesetzt: nur eigene, alle lesen/eigene bearbeiten, alle lesen/bearbeiten. Eigen gemäß Nutzerentscheidung: selbst erstellt oder ausdrücklich als Außendienst zugeordnet. Separate belegte Erstellerzuordnung statt ungeprüfter Übernahme des veränderbaren Alt-Feldes. Neue Controller, Services und Designsystem-Views; lesende Angebotsprüfung verbindet Mandanten-/Objektfilter und Rechte in SQL. Lokale Migrationen 006/007, administrierte Einstellung mit CSRF, Signatur, Version und Audit. MariaDB-/HTTP-Regression, Aktionsresolver-Regression und Designprüfung bestanden. Funktionsinventar: 668 Registrierungen, 463 Funktionen. Projektunterlagen und Kapitel 29 ergänzt. Bestehende operative Angebotswege noch nicht angeschlossen; keine Produktivänderung.

## 17.09.2026 – Bestätigte Angebotsaktionsrechte lokal auswertbar

Nutzer bestätigt die vier weiteren Rollenstandards zusätzlich zu Disponent. Gemeinsamer 39er-Katalog, separater Aktionsresolver und typisiertes Berechtigungsergebnis ergänzt. Eine SQL-Abfrage kombiniert aktuelle Zugangsvoraussetzungen, Datenstufen, Rollenaktionswerte und persönliche Ausnahmen; persönliche Sperren, fehlende Rechte und gesperrte Bereiche bleiben wirksam. Keine globale Admin-Ausnahme. Drei additive lokale Tabellen, geprüfter Installer für 195 bestätigte Ausgangswerte ohne Benutzerzuweisung; Wiederholung ohne neue Werte. Matrix und Kapitel 28/29 aktualisiert. 195 Rollen-/Aktionskombinationen sowie Entzug, Ausnahmen und Schema-Grenzen getestet. Operative Routen, Objektprüfung und administrativer Änderungsweg für wirksame Aktionswerte sind noch nicht angeschlossen. Keine Produktivänderung.

## 17.09.2026 – Angebotsrollen lokal als Funktionsentwürfe einstellbar

Eigener Controller, Service, deklarativer 39er-Katalog und View für Rollenentwürfe ergänzt. Zwei separate lokale Tabellen mit versioniertem Audit; keine operativen Aktionsgrants. Disponentenstandard gemäß Nutzerfestlegung dokumentiert und als Ausgangswert hinterlegt, übrige Rollen bleiben Vorschläge. Eigene Rollen gesperrt, explizite Delegation, aktuelle Zugangsvoraussetzungen, CSRF, Formularsignatur und Konfliktschutz geprüft. Lokale Fixture legt fünf unzugewiesene Fachrollen an. MariaDB-/HTTP-Regression, bestehende Rechte-UI, Design-Audit sowie Desktop-/Mobilprüfung bestanden. Funktionsinventar auf 665 Routen/461 Controller-Funktionen aktualisiert. Kapitel 29 beschreibt Aufbau, Abschaltung und Grenzen. Keine Produktivänderung.

## 17.09.2026 – Produktive Rollen für Angebote lesend abgeglichen

Nach erneuter phpMyAdmin-Anmeldung alle 80 Ergebniszeilen der vorbereiteten SELECT-Abfrage erfasst. Sieben Rollen bestätigt, zusätzliche Fachrolle Disponent ergänzt. JSON-Beleg, Ist-Permission-Matrix und Ableitung für alle 39 Angebotsaktionen dokumentiert; Kennungen offers.mail/offers.send bei allen vier bearbeitenden Fachrollen vorhanden. Zielrechte für Disponent bewusst offen; bestehende Vorschläge bleiben unbestätigt. Projektverweise und Kapitel 28 aktualisiert. Vollständigkeit, Rechteanzahl und Dokumentverweise geprüft. Keine Benutzer-/Zugangsdaten erhoben und keine Datenbank- oder Anwendungsänderung.

## 17.09.2026 – Wenzel-Rollenmatrix für Angebotsaktionen vorbereitet

39 Angebotsaktionen vier vorläufigen Fachrollen als ausdrücklich unbestätigte Vorschläge gegenübergestellt. Heutige Codeprüfungen und acht Abweichungen dokumentiert, darunter Papierkorb/Entsperren mit Leserecht, unterschiedliche Versandkennungen, Kundennotiz- und Freigabeprüfungen. Lesende SQL-Abfrage für tatsächliche Rollen vorbereitet; Live-Abgleich wegen abgelaufener phpMyAdmin-Sitzung offen. Projektauftrag, Funktionskatalog, Auswirkungsregister und Kapitel 28 verknüpft. Ausschließlich Dokumentation; keine Rollen, Datenbanken oder Anwendung verändert.

## 17.09.2026 – Funktionskatalog für granulare Mandantenrechte

Projektunterlagen um konkrete Systemfunktionen für die Rechtevergabe erweitert: 663 Routenregistrierungen, 460 Controller-Funktionen, 128 statische Formular-Aktionswerte und 95 ergänzende Backend-Fundstellen. Angebotsaktionen ausdrücklich einzeln beschrieben; weitere Fachbereiche, Verwaltung, öffentliche Zugänge und Jobs eingeordnet. Datenstufen und Aktionsfreigaben getrennt; heutige Router-Sammelrechte und noch offene Durchsetzung klar benannt. Offline-Erhebung und Dokumentgenerator ergänzt; Projektauftrag, Bestandsmatrix, Auswirkungsregister A01 und Kapitel 28 verknüpft. Keine Änderung der Anwendung, Datenbank oder vergebenen Rechte.

## 17.09.2026 – Mandantenrechte an verbindliches Systemdesign angepasst

Neue Rechteansicht auf zentrale wc-Sections, Ui-Dropdowns, neutrale Ui-Buttons und Status-Badges umgestellt; Inline-Styles und rohe UIkit-Formulare entfernt. Dauerhafter Prototyp-Hinweis bleibt im Inhalt, Speicherbestätigung verwendet die globale Toast-Komponente. Opt-in-Komponente wc-table--responsive ergänzt: beschriftete Zellen wechseln auf kleinen Bildschirmen in eine Einspaltenansicht. Design-Audit, Formular-HTTP-Regression und Desktop-/Mobilprüfung durchgeführt.

## 17.09.2026 – Lokale Oberfläche für Mandantenrechte

GET-/POST-Routen, eigener Controller, Lese-Service und View für Rollenstandards, persönliche Ausnahmen und scoped Änderungshistorie ergänzt. Zugriff nur mit APP_ENV=local, TENANT_PERMISSION_UI=1, Anmeldung und expliziter Verwaltungsdelegation; Ansichtswechsel gesperrt. CSRF und sitzungsgebundene, zeitlich begrenzte Formularsignatur schützen Kontext und Ziel. Erwartungswertkonflikte liefern 409. Optionale synthetische Wenzel-UI-Fixture, Regressionen und echte HTTP-Tests samt Browserprüfung erfolgreich. Kapitel 29 dokumentiert Aktivierung, Grenzen und Abschaltung. Keine operative Mandantentrennung oder Produktivaktivierung.

## 17.09.2026 – Administrative Rechteänderungen mit Audit im lokalen Prototyp

Backend-Dienst für persönliche Ausnahmen und Rollenstandards ergänzt: explizite Delegation je Mandant/Bereich mit Höchststufe, Schutz vor direkten und rollenbasierten Selbständerungen, Prüfung veralteter Eingaben und transaktionales Audit mit Vorher/Nachher und UTC-Zeit. Separate lokale Tabellen für Delegation und Historie; keine automatischen Verwaltungsfreigaben und noch kein HTTP-Anschluss. MariaDB-Tests prüfen Zugriffssperren, Wiederherstellung, Konflikte sowie vollständigen Rollback bei Auditfehler. Kapitel 29 ergänzt Betrieb und offene UI-/Delegationsabläufe.

## 17.09.2026 – Mandantenbezogene Rechteauswertung im lokalen Prototyp

Fünf lokale Tabellen für Bereiche, Rollen, Rollenstandards, Rollenzuordnungen und persönliche Ausnahmen ergänzt. Neuer TenantPermissionResolver ermittelt höchste Rollenstufe und exakt begrenzte persönliche Übersteuerung, mit gemeinsamer Prüfung aller Zugangssperren. Keine globale Rechteübernahme oder HTTP-Aktivierung. Typisierte Stufen und nachvollziehbare Rollenherkunft; MariaDB-Regressionen für Rechtekombinationen, Widerruf und Trennung bestanden. Lokaler Installer erweitert, Wiederholung ohne Migration und bestehende HTTP-Abläufe geprüft. Kapitel 29 dokumentiert Reproduzierbarkeit und offene Verwaltungs-/Audit-/Aktionsrechte. Produktivsystem unverändert.

## 17.09.2026 – Freigabedetails im Status-Tooltip der Angebotsliste

Beim Angebotsstatus „Warte auf Freigabe“ zeigt der Tooltip die einzelnen Freigebenden mit „Freigegeben“, „Noch offen“ beziehungsweise „Abgelehnt“. Gilt auch für „Meine Angebote“, „Meine Freigaben“ und die mobile Statusdarstellung; der Status ist für Tastaturfokus erreichbar. `OfferListApprovalService` lädt ausschließlich die wartenden Angebote der aktuellen Ergebnisseite gesammelt, `OfferStatusRenderer` erzeugt den HTML-sicher maskierten Tooltip. Controller, neuer Service und Renderer gemeinsam ausliefern. Keine Migration, neuen Rechte oder Konfiguration. Regression für gemischte Entscheidungen, fremde Angebote, fehlende Kontakte, leere Auswahl, Status-Aliase und HTML-Escaping ergänzt.

## 17.09.2026 – PDF übernimmt aktuelle Strukturzuordnung der Bausteinbibliothek

`OfferPdfDataService` lädt `offer_blocks.structure_area_key` als `library_structure_area_key` mit. Damit verwendet die PDF-Aufbereitung dieselbe aktuelle Bibliothekszuordnung wie die Angebotsansicht; zugeordnete Seefracht-Subbausteine mit veralteter Instanz-Area bleiben im Logistik-Überbaustein und erhalten dessen Unterpunktnummer. Ohne die optionale Spalte bleibt die bisherige Ableitung verfügbar. Keine Datenkorrektur oder Migration erforderlich; Service ausliefern. Regression für eine alte `general`-Instanz mit aktueller Bibliothekszuordnung `sea`, Parent-Zuordnung und PDF-Unterpunkt sowie bestehende Legacy-Schema- und Logistik-PDF-Tests bestanden.

## 17.09.2026 – Einheitliche Spaltenbreiten für Minitabellen

Angebots-Minitabellen verwenden zentral feste Breiten: zwei Spalten mit 25 % / 75 %, bei mehr Spalten gleichmäßige Aufteilung. Explizite Zellbreiten verhindern in mPDF die bisherige inhaltsabhängige Verschiebung zwischen getrennten Tabellen. Längere Texte umbrechen innerhalb ihrer Spalte. Keine Benutzereinstellung oder Migration erforderlich; `app/Views/OfferMiniTableRenderer.php` ausliefern. Regression mit drei Tabellen unterschiedlicher Textlänge ergänzt. Tatsächliche mPDF-Ausgabe visuell und anhand identischer X-Koordinaten der zweiten Spalte geprüft.

## 17.09.2026 – Minitabellen in Angebotstexten

Freie Angebotstexte einschließlich Einleit- und Ausleittext wandeln `Bezeichnung | Wert` in der PDF-HTML-Ausgabe wieder in rahmenlose Minitabellen um. Aufeinanderfolgende Pipe-Zeilen werden zusammengefasst; Klartext und Editor.js-Absätze mit Zeilenumbrüchen werden unterstützt. Leere Zellen, Nullwerte, Inline-Formatierung und angrenzender Fließtext bleiben erhalten; Seitenumbrüche trennen Tabellen. Die Eingabe bleibt Text. Umsetzung in `OfferMiniTableRenderer`, angebunden über `OfferContentRenderer`; beide Klassen gemeinsam ausliefern. Seefracht-Teilansicht enthält einen Eingabehinweis. Keine Migration, Konfiguration oder externe Abhängigkeit. Regressionen für beide Textformate, Formatierung, HTML-Escaping und Seitenumbrüche ergänzt.

## 17.09.2026 – Seefracht: Einleit- und Ausleittext wieder bearbeitbar

Im Angebotsbaustein Seefracht stehen Einleit- und Ausleittext wieder mit Rich-Text-Editor zur Verfügung, zusammengefasst im zunächst eingeklappten Bereich „Zusatzinformationen“. Im Angebot erscheinen sie weiterhin vor beziehungsweise nach den Seefrachtdaten. Die bisherige Sonderbehandlung als unsichtbare Formularfelder entfällt. Gespeicherte Inhalte werden übernommen; Speicherformat und PDF-Ausgabe bleiben unverändert. Bei Auslieferung `app/Views/offers/block-edit.php` und die neue Teilansicht `app/Views/offers/sea-freight-additional-texts.php` gemeinsam aktualisieren; keine Migration oder Konfigurationsänderung erforderlich. Render-Regression prüft beide Editorfelder, Inhaltserhalt und den gemeinsamen eingeklappten Bereich.

## 17.09.2026 – Lokaler Prototyp der Mandantenbasis

Mandantenregister und Benutzerzugehörigkeiten als additive lokale SQL-Struktur ergänzt. Separater TenantAccess prüft aktiven Benutzer, explizite aktive Zugehörigkeit und aktivierten Mandanten bei jedem Aufruf; keine Session-/Provider-Ableitung und kein Sysadmin-Bypass. Alle drei Mandanten bleiben standardmäßig gesperrt. Nur synthetischer Testadministrator erhält Wenzel-Zugehörigkeit. SQL liegt bewusst außerhalb produktiver Migrationen; kein HTTP-Anschluss, keine operative Datenmigration. MariaDB-Regressionen einschließlich Widerruf, Sperren, FK und Bestandserhalt bestanden; lokale Installation und protokollierte Wiederholung geprüft. Kapitel 29 beschreibt Aufbau und nächste Integrationsgrenzen.

## 17.09.2026 – Getrennte lokale WeConnect-Webinstallation

Private Codekopie und frische lokale `.env` unter `/private/tmp/weconnect-web-<UID>` eingerichtet; 208 Tabellen aus Strukturmetadaten einschließlich ergänzter Defaults/CHECKs mit synthetischen Kunden, Angebot und Testadministrator aufgebaut. Eigener DB-Benutzer nur für diese Datenbank. Start auf 127.0.0.1:8088 unter macOS-Sandbox mit gesperrtem ausgehendem IP-Verkehr und begrenzten Dateirechten; lokaler Hilfsrouter, eigene Sessions, CSP und Testbanner. Kein Produktiv-Bootstrap geändert. Reproduzierbare Aufbau-/Refresh-Skripte, echte HTTP-Login-/Schreib-/CSRF-Tests und Isolationstest ergänzt und bestanden; Browseransicht geprüft. Dashboard-Weiterleitung bei fehlendem Microsoft-Konto als Grenze dokumentiert. Kapitel 29 aktualisiert; keine Produktionsdaten, Secrets oder Verbindungen übernommen und kein produktiver Schreibzugriff.

## 17.09.2026 – Isolierter lokaler MariaDB-Testserver und Reparaturprobelauf

MariaDB 10.11.18 per Homebrew installiert; separate Socket-Instanz ohne TCP, Events oder Autostart unter `/private/tmp/weconnect-mariadb-<UID>` eingerichtet. `tools/local-test/mariadb.sh` startet, prüft und stoppt diese Instanz ohne Produktivkonfiguration. Vollständige DDL der drei Reparatur-Zieltabellen und leeren zugehörigen Triggerbestand lesend erhoben. Neuer MariaDB-Integrationstest wendet ausschließlich 085/289/303 auf synthetische Daten an und prüft Bestandserhalt, NULL-Initialisierung, Indizes, FK-Verhalten, echten Auftragsnummer-Service und Wiederholung. Test bestanden, Fixture mit `--keep` lokal erhalten; Prüfmanifest und JSON-Beleg abgelegt. Kapitel 29 dokumentiert Betrieb und Grenzen (macOS, Patchstand, kleine Datenmenge, keine vollständige Webanwendung). Keine produktive Änderung oder Baseline-Buchung.

## 17.09.2026 – Mandantenfähigkeit: Schema-Metadaten gesichert und Offline-Migrationsprüfung

Kernmetadaten erneut lesend über phpMyAdmin erhoben und als JSON samt reproduzierbarer SELECT-Abfrage gesichert. Neues CLI `tools/migration-inventory.php` mit eigener Klasse `App\Database\MigrationInventory` prüft lokale Protokoll-Checksummen und direkte Tabellen-/Spaltennamen ohne Bootstrap oder Datenbankzugriff. Prüfliste für alle 342 SQL-Dateien erzeugt: vier passende Protokolleinträge, 338 unprotokollierte Dateien; vier Namensabweichungen fachlich eingeordnet. Bericht und Kapitel 28 ergänzen Grenzen, konkrete Reparatur-Prüfpunkte und Betriebsablauf. Regressionen für dynamisches SQL, Datenänderungen, unvollständige Belege, Prüfsummenabweichungen und fehlende Dateien bestanden. Keine produktive Schemaänderung, Migration oder Baseline-Buchung.

## 17.09.2026 – Mandantenfähigkeit: lesender Live-Abgleich

Produktivmetadaten über phpMyAdmin und aggregierten Dateibestand über Deployment-FTP erhoben. 222 Tabellen einschließlich aller 204 statisch inventarisierten Namen; 18 Ergänzungen klassifiziert. 415 Einstellungsschlüssel und vier protokollierte Migrationen gegenüber 342 lokalen SQL-Dateien festgestellt. Dateibestand als JSON-Beleg abgelegt, vier Deployment-Dateien per Hash verglichen. Live-Bericht, Bestandsmatrix, Auswirkungsregister und Kapitel 28 ergänzt. Vollständiger Schemaexport nicht dauerhaft gesichert; Referenzintegrität, Cronpläne und effektive Serverregeln bleiben offen. Keine Schema-/Datenänderung, Migration, Cronausführung oder Freischaltung.

## 17.09.2026 – Mandantenfähigkeit: Bestandsmatrix und Auswirkungsregister

Statische Bestandsaufnahme auf Quellcodebasis `21a351f`: 204 Tabellennamen mit G/M/F-Zuordnung und Codebelegen, 657 HTTP-Registrierungen der Hauptanwendung plus 4 des Kontakttools, 80 physische PHP-Dateien unter `public/` und 2 Root-Fallbacks sowie 236 statische Einstellungsschlüssel/-präfixe. Dateiablagen, Suche, Exporte, öffentliche Tokenlinks, Microsoft-Anbindungen und Hintergrundjobs eingeordnet. Auswirkungsregister mit 24 offenen Einträgen, Prüfkriterien und datenerhaltenden Rückwegen angelegt. Kapitel 28 dokumentiert Übergabe und noch erforderlichen Abgleich mit realem Schema, Dateibestand, Serverregeln und Cronplänen. Der Schemaauszug vom 30.06.2026 ist ausdrücklich kein aktueller Produktionsnachweis. Ausschließlich Dokumentation; keine fachlichen Änderungen, Migration, Produktivabfragen oder Freischaltung weiterer Mandanten.

## 17.09.2026 – Ausschreibungsnummer ohne Beschriftung

Die erste Spalte der Ausschreibungsliste zeigt nur die verlinkte Zahl; die sichtbare Beschriftung „Nummer“ entfällt. Der beschreibende Linktext für Screenreader bleibt erhalten. Browserregression angepasst.

## 17.09.2026 – Verwaltung der Ausschreibungskategorien

Einstellungen → Ausschreibungskategorien mit Anlegen, Umbenennen, Sortierung und Aktivierung. Migration 333 speichert den zentralen Katalog mit bisherigen stabilen Schlüsseln; zusätzliche Kategorien erscheinen automatisch in Formularen, Listenfiltern, Auswertungen und Excel. Inaktive Kategorien bleiben für bestehende Zuordnungen und Auswertungen erhalten. Eigener Controller, deklarative Rechte analog zur Statusverwaltung, CSRF und Validierung; keine Fachlogik im Frontcontroller. Ohne Migration ist die Verwaltung gesperrt, bisherige Standardkategorien bleiben lesbar. Tests für Katalogänderungen, inaktive Zuordnungen, dynamische Exporte, Rechte und Browserdarstellung ergänzt.

## 17.09.2026 – Spot-Ausschreibung

Neue Ausschreibungskategorie `spot` mit Bezeichnung „Spot-Ausschreibung“ in Erfassung, Übersicht, Filtern und Auswertung einschließlich Excel. „Ohne Kategorie“ leitet bekannte Kategorien zentral aus dem Katalog ab; Excel-Spaltenbreiten passen sich der Kategorieanzahl an. Speicherung, Filterabgrenzung und Export regressionsgeprüft. Keine zusätzliche Migration über 332 hinaus.

## 17.09.2026 – Kategoriefilter und Nummer in der Ausschreibungsliste

Kategorieanzeige ohne Präfix, zusätzlicher validierter Kategoriefilter einschließlich „Ohne Kategorie“, in Livesuche und Pagination integriert. Bestehende Ausschreibungs-ID als verlinkte erste Spalte „Nummer“, nicht mehr neben dem Erstellungsdatum. Keine neue Migration oder Nummernvergabe. SQL- und Browserregressionen ergänzt.

## 17.09.2026 – Ausschreibungsart in der Übersicht

Die Ausschreibungsliste zeigt unter jedem Titel die gespeicherte Ausschreibungsart (Jahres-/Projektausschreibungen beziehungsweise Ohne Kategorie). Vorhandene Listendaten reichen aus; keine zusätzliche Abfrage oder Migration. Browserregression für alle drei Anzeigen, Livesuche und mobile Breite ergänzt.

## 17.09.2026 – Direkte Sysadmin-Mail bei HTTP 500

Nach Fehlererfassung und Fehlerantwort startet der globale Monitor nun einen Versandversuch über die bestehende Sysadmin-Queue. Technische Bootstrap-Erweiterung in `app/bootstrap.php`: Registrierung eines Shutdown-Callbacks, keine neue Route oder Fachlogik im Frontcontroller. PHP-FPM schließt die HTTP-Antwort vor dem Versand ab. Cron bleibt für frühe Bootstrapfehler und Wiederholungen erforderlich. Freigegebene POST-Objekt-IDs ergänzen die Diagnose bei Speicherfehlern; Nutzdaten und Secrets werden weiterhin maskiert. Tests für den tatsächlichen Bootstrap-/Shutdown-Pfad mit Exception, Fatal, HTTP 500, erfolgreichem Request und Versandfehler bestanden, ohne echte Testmails.

## 17.09.2026 – Fehlerbehandlung beim Speichern von Ausschreibungen

Als Reaktion auf gemeldeten Speicherfehler `ERR-20260917-082400-161ebf40` den fehlenden Migrationsstand lokal reproduziert und abgesichert: TenderWriteService prüft die Kategoriespalte vor SQL-Schreibzugriffen; fehlende Migration 332 liefert einen verständlichen Formularhinweis (422) mit erhaltenen Eingaben. Aufrufe ohne ID beziehungsweise mit gelöschtem Datensatz liefern 400/404 statt einer unbehandelten Exception. Regressionen mit echtem PDO für fehlende Spalte, unveränderte Daten, Formularrückgabe und Rechte. Die konkrete Produktionsreferenz konnte ohne Serverbericht nicht abschließend zugeordnet werden.

## 17.09.2026 – Ausschreibungskategorien und Gültigkeitsdatum

Migration 332 ergänzt die freiwillige Ausschreibungskategorie (Jahres-/Projektausschreibung); Bestandsdaten bleiben unzugeordnet. Validierte Speicherung im neuen TenderWriteService, Auswahl im Formular und Anzeige in den Basisdaten. Ausschreibungsauswertung mit Kategoriefilter, Status-/Erfolgsbilanz, Kundentabelle sowie geschützten XLSX-Downloads einschließlich PLZ/Ort. Details und Deploymentreihenfolge in Kapitel 27.

Die Angebots-Detailauswertung und ihr Excel-Export zeigen zusätzlich `offers.valid_until` als „Gültig bis“. Fehlende/ungültige Daten bleiben leer beziehungsweise „–“. Regressionsprüfungen für Speicherung, Filter, Rechte, Excel-Daten und Browserdarstellung ergänzt.

## 17.09.2026 – PLZ und Ort in Statistik-Excel-Exporten

Kundenauswertung und Angebotsliste exportieren PLZ und Ort als separate Spalten nach dem Kunden. Quelle sind die aktuellen Kundenstammdaten; fehlende Werte bleiben leer. PLZ behalten führende Nullen. Summen, Filterbereiche und Regressionstests an die zusätzlichen Spalten angepasst.

## 17.09.2026 – Tooltips für gedrehte Statistiküberschriften

Die vertikalen Spaltenüberschriften in Kategoriekennzahlen, Zeitraumvergleich und Kundentabelle zeigen ihre vollständige Bezeichnung als horizontalen UIkit-Tooltip bei Mauszeiger oder Tastaturfokus. Native Titel dienen als Fallback. Browserregression prüft Darstellung und Tastaturbedienung.

## 17.09.2026 – Excel-Exporte der Angebotsauswertung

Kundentabelle und gefilterte Angebotsliste erhalten eigene XLSX-Downloads. Alle aktiven Filter bleiben erhalten; der Listenexport umfasst alle Treffer über Seitengrenzen hinweg. Typisierte Zahlen/Datumswerte, Textschutz für Angebotsnummern und Freitext, Summenformeln der Kundentabelle, fixierte Überschriften und Spaltenfilter. Eigenständige Exportservices verwenden die vorhandene PHP-ZipArchive-Konvention; temporäre Dateien werden entfernt. Explizite Berechtigungen und Regressionen für Filter, vollständige Downloads, Datentypen, Formeltextschutz und HTTP-Header.

## 17.09.2026 – Kundenliste am Seitenende

„Angebote nach Kunde und Kategorie“ steht nun am Ende der Angebotsauswertung, nach Diagrammen und Ablehnungsgründen.

## 17.09.2026 – Angebote aus Kategoriekennzahlen öffnen

Positive Kategorie-, Versand- und Statuszahlen führen zur gefilterten Angebotsliste unter `/admin/offers/statistik/angebote`. Dieselbe Abfrage und Typ-/Statuslogik sichern die Übereinstimmung mit den Kennzahlen einschließlich Mehrfachquartalen und Sachbearbeitern. Liste mit Links zur Angebotsansicht, 50 Einträgen je Seite und Rückkehr zu den gewählten Filtern. Explizite Rechte `offers.view` und `offers.analytics`; Regressionen für zwei Seefrachtangebote, drei stornierte Tagespreise, Kategorien/Status, Doppelblöcke, Pagination und Berechtigungen.

## 17.09.2026 – HTTP-500 der Microsoft-Login-Einstellungen behoben

`SystemAdministrationController::oauthLogin()` initialisiert `$pdo` vor Kalenderabfrage, Webhook-URL und Einstellungssnapshot. Regression reproduzierte zuvor die undefinierte Variable beim GET-Aufruf; danach erfolgreiche Ausgabe mit/ohne Kalenderverbindung, unveränderte Berechtigung `system.view` und kein Client-Secret im HTML. Keine Migration oder Entra-Konfigurationsänderung erforderlich.

## 17.09.2026 – Angebotskategorien je Kunde

Neue Kundenliste mit eindeutiger Gesamtzahl und Anzahl je Angebotskategorie sowie Summenzeile. Gültig für alle aktiven Zeitraum-, Quartals-, Sachbearbeiter- und Kundenfilter des Hauptzeitraums. Mehrfachtypen werden je Kategorie einmal gezählt, fehlende Kunden nicht verworfen und gleichnamige Kunden nicht zusammengeführt. Alphabetische Darstellung mit vertikalen Kennzahlüberschriften; Regressionen zu Summen, Filtern und sicherer Darstellung.

## 17.09.2026 – Mehrere Quartale und Sachbearbeiter auswerten

Quartalsbuttons schalten einzelne Quartale hinzu/ab; nicht ausgewählte Zwischenquartale bleiben ausgeschlossen. Jahreswechsel und Vorjahresvergleich behalten die Quartalsmenge bei, Halbjahre setzen zwei Quartale, „Ganzes Jahr“ löscht die Einschränkung. Sachbearbeiter unterstützt mehrere Personen mit gebundenen SQL-Parametern und ohne Doppelzählung. Berichts- und Vergleichsüberschriften benennen die Quartale explizit. Regressionen prüfen Lücken, Grenzen, Mehrfachpersonen, Filterkombinationen und den weiterhin vollständigen Jahresverlauf.

## 17.09.2026 – Zeitraumvergleich für Angebote nach Typ

Optionaler Vergleich mit dem gleichen Vorjahreszeitraum oder freien Datumsgrenzen. Gesamt- und Kategoriezahlen einschließlich Status und beider Erfolgsquoten werden gegenübergestellt; Mengenänderungen absolut/relativ, Quotenänderungen in Prozentpunkten. Gleiche Personen-/Kundenfilter, kalendergerechte Monatsenden, klare Nullnenner und Validierung. Eigenständiger Vergleichsservice und View-Teil; Tests für Q1/2026 gegen Q1/2025, Schaltjahre, Filter und Darstellung.

## 17.09.2026 – Jahr und Teilzeitraum kombinierbar

Die Schnellwahl trennt Jahr und Teilzeitraum. Quartale/Halbjahre beziehen sich auf das gewählte Jahr; ein Jahreswechsel erhält den gewählten Teilzeitraum. „Ganzes Jahr“ hebt die Einschränkung auf. Separate aktive Markierungen und Regressionen für Vorjahr + Q1/Halbjahr sowie Jahreswechsel ergänzt.

## 17.09.2026 – Schnellwahl für Angebotsstatistik

Buttons für Vorjahr, aktuelles Jahr, Q1–Q4 sowie erstes/zweites Halbjahr wenden den Zeitraum direkt an. Quartale und Halbjahre gelten für das aktuelle Jahr; Sachbearbeiter und Kunde bleiben ausgewählt. Aktiver Zeitraum markiert, Datumsgrenzen und Eingabevalidierung durch Regressionen abgesichert.

## 17.09.2026 – Ganzes Kalenderjahr als Standardzeitraum

„Angebote nach Typ“ startet ohne Datumsfilter mit Zeitraum „Jahr“ und dem vollständigen aktuellen Kalenderjahr (01.01.–31.12., Europe/Vienna). Zurücksetzen stellt dieselbe Voreinstellung her. Explizite Datumsfilter bleiben erhalten; Regressionen prüfen Standardauswahl und gerenderte Formularwerte.

## 17.09.2026 – Monatsverlauf immer über ein vollständiges Jahr

„Erfolgsquote im Monatsverlauf“ und die zugehörige Monatstabelle zeigen stets Januar bis Dezember des Jahres des Von-Datums, mit vollständigen Jahresdaten und weiterhin wirksamen Sachbearbeiter-/Kundenfiltern. Die übrigen Kennzahlen behalten ihren Zeitraumfilter. Regressionen prüfen zwölf Monate, Daten außerhalb des gewählten Zeitraums und jahresübergreifende Auswahl.

## 17.09.2026 – Vertikale Überschriften der Kategoriekennzahlen

Die Kennzahlenspalten unter „Angebote nach Typ“ verwenden dieselbe vertikale Leserichtung wie die Statusauswertung. Kategoriebezeichnungen bleiben horizontal; CSS-Version und Browserregression aktualisiert.

## 17.09.2026 – Angebote nach Typ mit Erfolgsbilanz

Neue Auswertung `/admin/offers/statistik` mit expliziten Rechten `offers.view` und `offers.analytics`, eigenem Controller, Service und View. Aktivierte Angebotsbausteine bestimmen die Kategorien über die zentrale Typ-Erkennung. Eindeutige Gesamtzahlen, Mehrfachzuordnungen, Status, Versand, beide Erfolgsquoten und historische Ablehnungsgründe werden getrennt ausgewiesen. Kalender-/freie Zeiträume sowie Sachbearbeiter- und Kundenfilter; vier lokale HTML/CSS/SVG-Diagramme ohne externe Abhängigkeiten. Keine Schemaänderungen beim Abruf. Regressionstests und Betriebsbeschreibung unter [26-angebote-nach-typ.md](26-angebote-nach-typ.md).

## 17.09.2026 – Gleiche Ausrichtung kurzer und langer Kontaktseiten

Live-Vergleich bei 1800 Pixel Viewport: beide Karten 1120 Pixel breit, Kontaktseite wegen vertikaler Scrollleiste jedoch um 7,5 Pixel versetzt. Die Signaturseite reserviert den Scrollbereich dauerhaft (`overflow-y: scroll`, `scrollbar-gutter: stable`). Dadurch bleibt die verfügbare Seitenbreite unabhängig von der Inhaltshöhe gleich. CSS-Version für Browseraktualisierung erhöht.

## 17.09.2026 – Hinweismeldungen in normaler Seitenbreite

Hinweis- und Fehlerkarten der Signaturseite nutzen die volle Breite des gemeinsamen Seitencontainers statt einer separaten 820-Pixel-Begrenzung. Kopfzeile, Meldung und Fußzeile schließen bündig ab. Mobile Innenabstände bleiben erhalten; CSS-Version aktualisiert.

## 17.09.2026 – Zweite E-Mail-Adresse für Ansprechpartner (Kontakttool 1.2.1)

Optionales Feld `email_secondary` in der Ansprechpartnerverwaltung einschließlich Validierung, Speichern, Listenanzeige und Suche. Migration 331 sowie schemaergänzender Adminservice; keine Schemaänderung durch öffentliche Requests. Kontaktauflösung über erste ODER zweite E-Mail-Adresse, Mehrdeutigkeit bleibt gesperrt. QR-Code und Download bevorzugen die zweite Adresse; beide Adressen werden angezeigt/exportiert. ID-Link-Vorschlag zurückgenommen, Links bleiben reine E-Mail-Pfade. Regressionen prüfen persönliche Adressen bei gemeinsamem Postfach, feldübergreifende Kollisionen, Aktiv-/Löschstatus, Eingabe, Darstellung und Download.

## 17.09.2026 – Downloadhinweis linksbündig

Den Hinweis „vCard herunterladen · Apple Kontakte & Outlook“ unter dem Downloadbutton links ausgerichtet. CSS-Version für die Aktualisierung im Browser angepasst.

## 17.09.2026 – Mandantenbranding im Kontakttool 1.1.0

Logo aus aktivem `branding_assets.main_logo` sicher als Daten-URI eingebettet; bestehende statische Logo-Datei nur noch Fallback. Mandantenfarben, Schriftfamilie, primäre Buttonfarben inklusive Hover/Fokus aus `design_settings` übernommen. Firmenname aus zentralen Firmenkontaktdaten ersetzt feste Wenzel-Beschriftungen. Neuer `SignatureBrandingService` prüft CSS-Werte, erlaubte Dateipfade und Bildformate; SVG wird bereinigt. Regressionen prüfen Logo, Farbübergabe, Mandantentrennung und unsichere Eingaben. Versionsanzeige auf 1.1.0 erhöht.

## 17.09.2026 – Mandantenwebseite und Kontakttool-Version im Footer

Die Fußzeile verlinkt die Website aus den zentralen Firmenkontaktdaten, auch auf Start-/Hinweisseiten. Nur gültige HTTP(S)-Ziele werden ausgegeben. Ohne hinterlegte Website entfällt der Link. Eigene Kontakttool-Version `1.0.0`, zentral in `SignatureContactService::TOOL_VERSION`. Regressionen zu Footer-Link und Versionsanzeige ergänzt.

## 17.09.2026 – SVG-QR-Code auf der Kontaktseite

Die erste Spalte enthält unter den Personendaten einen lokal erzeugten SVG-QR-Code zur jeweiligen Kontaktseite auf `https://signatur.wenzel-logistics.eu/<email>`. Verwendet den vorhandenen QR-Code-Renderer und die bestehende Composer-Bibliothek; keine externen QR-Dienste. Weißer Rand für die Lesbarkeit, klickbarer Kontaktlink und Alternativtext. Regressionen prüfen Zieladresse, SVG-Format und Position. CSS-Version aktualisiert.

## 17.09.2026 – Direkter PHP-Einstieg für vCard-Downloads

Downloadbuttons verwenden `index.php?contact=<email>&download=1`, damit die Datei auch ohne funktionierende Kontaktpfad-Rewrites erreichbar ist. Validierung und aktive Kontaktfilter bleiben identisch. Anlass: Die Signatur-Domain `.eu` lieferte beim Kontaktpfad HTTP 403 mit HTML statt vCard, während `index.php` erreichbar war. Lokale Regressionen für direkte Downloads und ungültige Parameter ergänzt; serverseitige 403-Ursache bleibt separat zu prüfen.

## 16.09.2026 – Feldanordnung der Signatur-Kontaktseite

Profilfelder in festen Zeilen angeordnet: Anrede; Vorname/Nachname; Funktion/Position; Unternehmen/Adresse; Webseite. Fehlende Werte verschieben die übrigen Felder nicht in andere Gruppen. CSS-Version aktualisiert; Regression prüft die Reihenfolge der gerenderten Feldbeschriftungen.

## 16.09.2026 – Anrede auf der Kontaktseite

Kleingeschriebene Anreden werden für die öffentliche Ansicht und den vCard-Export mit großem Anfangsbuchstaben ausgegeben (z. B. `herr` → `Herr`). Keine Änderung gespeicherter Stammdaten; Regressionen für Darstellung und Export ergänzt.

## 16.09.2026 – Personenbezogener vCard-Dateiname

Kontaktdateien heißen `NachnameVorname.vcf`; beide Downloadlinks und der HTTP-Header verwenden dieselbe Namensbildung. UTF-8-Dateinamen mit ASCII-Fallback sowie Entfernung von Pfad-/Steuerzeichen. Regressionen für Namen, Umlaute, fehlende Namensfelder und HTTP-Download angepasst.

## 16.09.2026 – Öffentliche Kontaktfelder reduziert

Abteilung, Bereich und organisatorische Rolle aus Signaturseite und vCard entfernt. Der öffentliche Kontaktservice lädt diese Zuordnungen nicht mehr. Bestehende interne Daten sowie Position/Funktion bleiben erhalten. Regressionen prüfen die fehlende Ausgabe auch bei befüllten Zuordnungen.

## 16.09.2026 – Kontaktpfade über den Haupt-Frontcontroller

Öffentliche `/signatur`-Routen auch im Hauptrouter registriert. Damit funktionieren Kontaktlinks und Downloads, wenn das Hosting verschachtelte Pfade an `public/index.php` statt an den separaten Signatur-Einstieg weiterleitet. Der Controller setzt den Basispfad für diese Routen explizit und liefert dieselben Datenschutzheader. HTTP-Regressionen prüfen zusätzlich den Hauptrouter mit `SCRIPT_NAME=/index.php`. Keine Fachlogik im Frontcontroller ergänzt.

## 16.09.2026 – Wenzel-Grün auf der Signaturseite

Rote Akzente durch das Wenzel-Grün `#82bb26` aus der vorhandenen Logo-SVG ersetzt. Downloadbuttons verwenden dunkle Schrift für guten Kontrast, Textlinks einen dunkleren Grünton. CSS-Version im Seitenlink aktualisiert, damit Browser die neue Gestaltung nach Deployment laden.

## 16.09.2026 – Signatur-Logo ohne dynamische Rewrite-Abhängigkeit

Die Kontaktseite lädt das zugeschnittene Wenzel-Logo aus `public/signatur/logo.svg`. Damit funktioniert die Logoanzeige auch, wenn dynamische Unterpfade auf dem Hosting noch nicht korrekt geroutet werden. Apache-Freigabe, Nginx-Beispiele und HTTP-Regressionen für beide Mountpfade angepasst. Die neue SVG-Datei muss mit deployt werden; Kontaktpfade benötigen weiterhin funktionierende Rewrites.

## 16.09.2026 – Signaturseite auch unter der WeConnect-Hauptdomain

Zusätzlicher Betrieb unter `https://weconnect.wenzel-logistics.com/signatur/`: mountabhängige Pfadverarbeitung sowie Logo-, CSS-, Startseiten- und Downloadlinks. Relative Apache-Rewrites ohne feste RewriteBase; Nginx-Ergänzung in Kapitel 25. Beide URL-Varianten durch HTTP-Regressionen mit isolierter Datenbank und simuliertem serverseitigem SCRIPT_NAME geprüft. Kein Eingriff in den Haupt-Frontcontroller und keine Migration.

## 16.09.2026 – Öffentliche digitale Visitenkarte auf der Signatur-Subdomain

Neuer eigenständiger Einstieg `public/signatur/` für `signatur.wenzel-logistics.com`, mit deklarativ isolierten öffentlichen Routen, benanntem Controller, lesendem Kontaktservice und eigener responsiver View. Aktive, nicht gelöschte Wenzel-Ansprechpartner werden über ihre E-Mail im Pfad angezeigt, einschließlich vorhandener Portraits, Kontaktdaten und zentraler Firmenadresse. vCard-3.0-Download mit kompatiblen Portraits, UTF-8 und sicherer Maskierung. Logo/Hinweis ohne Parameter, neutrale 404/503-Zustände, kein Login und keine Migration. Regressionen für Datenabgrenzung, Portraitpfade, Sonderzeichen, Download, Header und Routentrennung. Einrichtung von DNS/TLS, Document Root und Apache/Nginx sowie Importgrenzen in Kapitel 25. `public/index.php` bleibt unverändert; keine Monolith-Ausnahme notwendig. Produktive Domain-Konfiguration und echter Kontaktimport sind separat am Zielsystem zu prüfen.

## 16.09.2026 – Dauerhafte Backup-Protokolle auf eigener Seite

Eigene Superadmin-Seite `/admin/settings/backups/logs`, verlinkt am Ende der Backup-Einstellungen: dauerhaft gespeicherte Läufe ohne Altersbegrenzung, 50 je Seite, neueste zuerst, Ergebnis, Ziel, Mailversand und aufklappbare Fehler-/Dateidetails. Der Reporting-Endpunkt speichert Meldungen vor dem Mailversand und aktualisiert danach dessen Status, unabhängig vom Backup-Ergebnis. Automatische Tabelle `backup_report_history`, eindeutiger Lauf je Ziel und Übernahme der letzten bisherigen Cron-Rückmeldung ohne Überschreiben vorhandener Details. Ältere nicht gespeicherte Läufe sind nicht rekonstruierbar. Regressionen zu dauerhafter Speicherung älterer Läufe, Seitennavigation, Wiederholungen, Mailfehlern, Fallback, Zugriff und gerenderter Anzeige; Betriebsdetails in Kapitel 04. Kein Backup oder Mailversand zur Prüfung ausgelöst.

## 16.09.2026 – Backup-Konfiguration: Dateimodus farblich prüfen

Die Statusanzeige für `.backup.env` ist bei exakt Modus `600` grün und sonst rot. Der tatsächliche Modus beziehungsweise ein Hinweis bei nicht ermittelbaren Rechten wird angezeigt; Schreibbarkeit und Speicherfreigabe bleiben unabhängig davon. Fehlende Dateien und Symlinks erhalten keinen grünen Status. Regressionen prüfen Rechteänderungen einschließlich Stat-Cache und fehlende Dateien. Keine Änderung produktiver Dateirechte.

## 16.09.2026 – Importierte Lead-Mails als HTML

Gespeicherte HTML-Mails erscheinen bei unveränderten Import-Einträgen im Bearbeitungsverlauf und bei passender Originalbeschreibung in den Lead-Details mit Mailkopf, Formatierung, Tabellen und Links. Isolierte Darstellung ohne Skriptausführung, Text-Fallback bei fehlendem HTML oder bearbeiteten Inhalten. Neue Importe betten verfügbare CID-Bilder ein; spätere EML-/Anhangimporte erhalten den vorhandenen Mailinhalt. Betriebsdetails in Kapitel 03. Regressionen zu Zuordnung, Lead-Abgrenzung, bearbeiteten Texten, HTML-Sicherheit, Bildern und mobiler Darstellung; keine Migration oder produktiver Import.

## 16.09.2026 – Lead-Verlaufsmarkierungen und Aktionsfläche

Ergebnis-Markierungen werden im Bearbeitungsverlauf nicht mehr angezeigt. Ergebnisauswahl und Schnellwahl entfallen auch beim Anlegen und Bearbeiten von Verlaufseinträgen. Auch die Wiedervorlage-Eingabe entfällt in beiden Verlaufsformularen. Der Button „Folgetermin anlegen“ wird im Bearbeitungsverlauf nicht mehr angezeigt. Vorhandene Ergebniswerte und Wiedervorlagen bleiben bei reinen Textänderungen gespeichert; abgeschlossene Leads werden dabei nicht erneut geöffnet. Bestehende Wiedervorlagen bleiben im Verlauf sichtbar; das Ergebnisfeld in den Lead-Stammdaten bleibt unverändert. „Stammdaten bearbeiten“ steht jetzt direkt in der Aktionsfläche und öffnet wie bisher die Bearbeitung im Details-Reiter; Berechtigungen und Sperren gelten unverändert. Keine Datenmigration erforderlich.

## 16.09.2026 – Freigegebene Bereinigung inaktiver Unternehmen

Produktiv 15.019 inaktive Unternehmen ohne fachliche Nutzung entfernt, einschließlich ausdrücklich freigegebener UID-Prüfhistorie, 2.817 Umsatzdatensätzen und technischer Adressimport-/Systemnummernbezüge. 420 verknüpfte inaktive, 265 aktive und ein gesperrtes Unternehmen bleiben erhalten. Schutzprüfung anhand produktiver Referenzen, vollständige Sicherung in `zz_cleanup_20260916_*`, erfolgreicher Transaktionstest mit Rollback und anschließender Commit; Fremdschlüssel blieben aktiviert. Acht UID-Läufe gesichert und Ergebniszähler neu berechnet, Lauf-/Versandstatus unverändert. Nachkontrolle bestätigt Sicherungsmengen, fehlende Restverweise und korrekte Ergebniszähler. Auftrag, SQL, Mengen und Rücknahme im [Bereinigungsprotokoll](../_docs/bereinigung-inaktive-unternehmen-2026-09-16.md), Betriebshinweis in Kapitel 24. Keine Anwendungsänderung, kein Deployment und kein erneuter Berichtsversand.

## 16.09.2026 – UID-Prüfung optional auf aktive Unternehmen beschränken

Neuer Schalter „Nur aktive Unternehmen prüfen“ in den Prüfeinstellungen. Ohne Aktivierung bleibt die Auswahl unverändert; aktiviert werden nur Unternehmen mit Kundenstatus `active` und hinterlegter UID geprüft. Länderpläne und Blacklist gelten zusätzlich. Manuelle und automatische Läufe sowie technische Wiederholungen verwenden dieselbe Auswahl; Fortschritt und Länderzahlen berücksichtigen sie. Änderungen greifen bei weiteren Verarbeitungsschritten laufender Prüfungen, vorhandene Ergebnisse bleiben erhalten. Gezielte Einzelprüfungen am Kunden bleiben möglich. Neue Einstellung `monthly_vat_check_active_only`, keine Migration oder zusätzliche Route. Regressionen zu Statusauswahl, Cron/Länderplan, Wiederholung, Altberichten, Konfigurationswechsel und Formularzustand ergänzt; keine produktiven Registerabfragen oder Auslieferung.

## 16.09.2026 – Mandantenplanung: Gemeinsame Microsoft-365-Umgebung

Projektauftrag auf Entwurf 2.7 ergänzt: Global-Mind-Benutzer sind laut Auftraggeber in derselben Microsoft-365-Umgebung wie Wenzel integriert; die bestehende Anbindung bildet die Grundlage. Keine zusätzliche Microsoft-Organisation für diese Einbindung geplant. Eine Anmeldeidentität je Person, ausdrückliche Firmenmitgliedschaften und getrennte Kontaktprofile/Rechte in WeConnect; die gemeinsame Microsoft-Umgebung gewährt keine zusätzlichen Firmenrechte. Integrationsabnahme ergänzt. Nur Planung, keine Änderung an Anmeldung, Entra oder Microsoft-Berechtigungen.

## 16.09.2026 – Mandantenplanung: Offene Quellenzuordnung

Projektauftrag auf Entwurf 2.6 korrigiert und ergänzt: Wenzel und WeCombi nutzen beide Translogica und Shipping.net; Global Mind derzeit nur Translogica. Mehrere Quellen je Mandant und mehrere Mandanten je Quelle bleiben konfigurierbar. Eine spätere Shipping.net-Nutzung durch Global Mind benötigt keine Programmänderung, sondern geprüfte Quellenfreigabe, externe Mandantenkennzeichen und Importzuordnungen. Keine automatische Übernahme fremder Nummern oder Umsätze. Ausschließlich Planungsdokumentation geändert.

## 16.09.2026 – Mandantenplanung: Quellenfreigabe je Firma

Projektauftrag auf Entwurf 2.5 ergänzt: Shipping.net aktuell für Wenzel und WeCombi, Global Mind ausschließlich Translogica; Wenzel verwendet ebenfalls Translogica. Eine Translogica-Anbindung für WeCombi bleibt unbestätigt. Konfigurierbare Quellenmatrix für Import und Nummernpflege vorgesehen; keine automatische Übertragung gemeinsamer Nummern oder Änderung bisheriger Wenzel-Bestandszuordnungen. Nur Planung, keine technische Umsetzung.

## 16.09.2026 – Mandantenplanung: UID-Gruppierung und getrennte Umsatzquellen

Projektauftrag auf Entwurf 2.4 präzisiert: UID als vorrangiges Gruppierungsmerkmal für Shipping.net-Adressen; unklare oder UID-lose Fälle bleiben gesondert. Auftraggeber bestätigt vollständig getrennte Translogica-/Shipping.net-Umsätze. Gemeinsame Auswertung nach geprüfter Mandantenzuordnung und einheitlicher Betrags-/Periodendefinition; keine falsche Dublettenbildung durch gleiche Nummern verschiedener Quellen. Mandantenkennzeichnung der Umsatzdaten ist eine noch anhand der Lieferformate zu bestätigende Annahme. Nur Planungsdokumentation, bestehende Importe unverändert.

## 16.09.2026 – Mandantenplanung: Adress-/Umsatzquellen und externe Nummern

Projektauftrag auf Entwurf 2.3 erweitert: Translogica als führendes System mit lesendem Herstellerview-Zugriff, Shipping.net mit CSV, BMD als Empfänger des Translogica-Adressexports. Bezeichnungen Geschäftspartnernummer (Shipping.net) und TL-/BMD-Nummer festgehalten; gemeinsame und mandantenspezifische Zuordnungen mit sichtbarer Geltung vorgesehen. Adresshierarchie, vorsichtiger Umgang mit Lieferadressen und Schutz bestätigter Korrekturen ergänzt. Gruppierung der Shipping.net-Adressen, View-Details und mögliche Umsatzüberschneidungen bleiben offen. Keine ungeprüfte Summierung oder Mandantenzuordnung allein anhand gemeinsamer Kundennummern. Importhandbücher verweisen auf die Planung; bestehender Importbetrieb unverändert, keine technische Umsetzung.

## 16.09.2026 – Mandantenplanung: Herkunft der Kontaktanlage

Projektauftrag auf Entwurf 2.2 ergänzt: Kunden-Ansprechpartner dokumentieren anlegenden Benutzer, Anlage-Mandant und Zeitpunkt mit Anzeige im Kontaktdetail. Herkunft bleibt bei späteren Änderungen erhalten; gemeinsame Nutzung und Rechte werden dadurch nicht verändert. Alternative Anlagewege und parallele Fenster sind berücksichtigt. Bestandskontakte werden nachvollziehbar Wenzel zugeordnet; unbekannte historische Ersteller/Zeitpunkte werden nicht durch Migrationsangaben ersetzt. Ausschließlich Planung und Abnahmekriterien geändert, keine technische Umsetzung.

## 16.09.2026 – Mandantenplanung: Benutzeranschriften je Firma

Projektauftrag auf Entwurf 2.1 präzisiert: Benutzer erhalten je Mandant eigene geschäftliche Kontaktangaben einschließlich Dienstanschrift. Vorgesehene Profilpflege: Firmenanschrift verwenden oder abweichende Dienstanschrift hinterlegen, mit sichtbarer Herkunft und klarer Trennung je Firma. Dies gehört bereits zur ersten Mandanten-/Benutzeroberfläche. Keine Übernahme aus fremden Firmenprofilen, keine Änderung historischer Dokumentstände. Nur Planung und Abnahmekriterien aktualisiert; keine technische Umsetzung.

## 16.09.2026 – Mandantenplanung: Weiterbetrieb verbindlich

Projektauftrag Mandantenfähigkeit auf Entwurf 2.0 ergänzt: Wenzel muss während der Einführung weiterarbeiten können. Geplant sind kompatible Erweiterungen, fortsetzbare Bestandszuordnung bei laufenden Schreibvorgängen, Schutz offener Formulare/Sitzungen, abgestimmte Worker-Übergänge und kontrollierte Mandantenaktivierung. Rückwege müssen zwischenzeitliche Daten und Mandantentrennung erhalten; ein altes Datenbankbackup oder eine ungetrennte Altanwendung sind dafür kein regulärer Rückfallweg. Last-/Sperrprüfungen, Überwachung und Abnahmekriterien ergänzt. Unvermeidbare Unterbrechungen bedürfen gesonderter Abstimmung. Ausschließlich Planungsdokumentation geändert, keine Umsetzung oder Produktivumstellung.


## 16.09.2026 – Monolith-Kernzerlegung 22b–25 abgeschlossen

Frontcontroller von 1.481 auf 123 Zeilen und von 85 auf eine technische Funktion reduziert. Neun Übergangs-Handler, `RouteHandlerService` und `RevenueModule` entfernt. Hilfe, Diagnose/Importprozesse und Umsatz erhalten benannte HTTP-/Service-/View-Grenzen. Globale Fachhelfer durch verbindungsbezogene Einstellungs-/Metadaten-, Filter-/Pagination-, Cron-/Asset-/URL- und Formatklassen ersetzt; alle produktiven Aufrufer umgestellt und entfernte APIs durch Tokenprüfung abgesichert.

Datenabfragen aus Ausschreibungsrenderern, Angebots-/Matrixansichten und Adminseiten ausgelagert; öffentliche Ausschreibungsaktionen mit Transaktions-/Wiederholungsregression geprüft. Kontakt-/Destinations- und Intermodal-PDFs erhalten vorbereitete Darstellungswerte. Build-Check auf tatsächliche Moduldateien und SHA-256 umgestellt. Bestehende SQL-Suchparameter für Verbesserungsvorschläge eindeutig benannt; Metadaten-/Einstellungscaches nach PDO-Verbindung getrennt.

**Begründete technische Bootstrap-Ausnahme:** Der vorhandene Request-Audit-Aufruf stand hinter dem beendenden Routerdispatch und war für Controllerpfade unerreichbar. Der Kompatibilitätsaufruf steht jetzt vor dem Dispatch; die Methode ist derzeit bewusst ohne Wirkung. Die bestehende Auditierung durch den DB-Mutationslayer bleibt unverändert. Dies ist technische Bootstrap-Bereinigung ohne neue Fachroute oder Geschäftslogik; Fehler bleiben abgefangen. Architekturtest sichert die Reihenfolge. Die statische 500-Fehlerantwort bleibt als technischer Fallback erhalten.

Validierung: PHP-Regressionen einschließlich neuer Hilfe-, Infrastruktur-, Umsatz-, Ausschreibungs- und Architekturtests; reale PDF-Erzeugung, Unicode, Rechte/CSRF, Rollback, Filter und öffentliche Downloads. Veraltete Strukturtests auf die benannten Klassen und vorhandenen Teilviews angepasst; bestehende Lead-Queue im Präferenztest mit isolierter Queue-Tabelle berücksichtigt. Der lokale cURL-Testserver benötigt Ausführung außerhalb der Sandbox. Syntax-/Klassenimportprüfung und Auslieferungsanleitung aktualisiert. Keine produktiven Mails/Datenänderungen, kein Deployment; keine eigene Migration oder Schlüsseländerung für die Zerlegung.

## 16.09.2026 – UID-Prüfläufe und Queue abbrechen

Superadmins können einzelne UID-Prüfläufe oder die gesamte aktuelle UID-Queue abbrechen. CSRF-geschützter POST-Endpunkt im deklarativen Router, Abbruchlogik in `MonthlyVatCancellationService`, wiederverwendbare Formular-View. Der Worker beachtet den Abbruch zwischen Registeranfragen; bereits gestartete Anfragen dürfen ihre Ergebnisse sichern, weitere Prüfungen und automatische Abschlussmails entfallen. Nebenläufige Abschluss-/Fehlerpfade können den Abbruchstatus nicht überschreiben. Ergebnisse bleiben abrufbar, der Cron startet abgebrochene Pläne im selben Monat nicht neu; ein manueller Neustart ist möglich. Keine zusätzliche Migration. Regressionen prüfen Abbruch vor und während der Verarbeitung, Fortschritt, Sammelabbruch und Neustartverhalten.


## 16.09.2026 – Frei konfigurierbare UID-Prüfpläne mit eigenen Berichten

Beliebig viele benannte EU-Prüfpläne mit Länderlisten, monatlichem Prüftag, Aktivierung und eigenen Berichtsempfängern. Vorlagen: Österreich, Deutschland, Rest EU; weitere Pläne wie Italien frei ergänzbar. Rest EU wird automatisch als EU-Ländermenge ohne die Länder eigener (auch pausierter) Pläne berechnet. Überschneidungen zwischen eigenen Plänen sind erlaubt. Die Länder-Blacklist bleibt zusätzlich wirksam.

Migration `330_monthly_vat_country_scopes.sql` speichert Planname, Länder und Empfänger je Lauf dauerhaft. Cron startet Pläne unabhängig voneinander und gegen parallele Starts gesperrt; manuelle Starts setzen nur den gewählten laufenden Plan fort. Berichte zeigen den Plannamen und senden ausschließlich an dessen gespeicherte Empfänger. Umsetzung in Services, benanntem Controller und Views/Frontend-Asset; keine Erweiterung des Frontcontrollers oder der Übergangs-Handler. PHP-Regressionen und Browserprüfung decken Planverwaltung, Rest-EU-Zuordnung, Länderfilter, Berichte und Persistenz ab.


## 16.09.2026 – Lead-Mails bündeln und unverändertes Speichern erkennen

Automatische Lead-Benachrichtigungen werden pro Lead und Empfänger bis fünf Minuten nach der letzten Änderung gesammelt. Es werden ausschließlich interne Benutzer benachrichtigt, niemals Kundenadressen. Outlook-Teilnehmereinladungen sind auf ausdrücklich eingetragene Teilnehmer der Leadart Termin beschränkt. Überlappende Empfängerrollen erhalten eine Zusammenfassung; unverändertes Speichern von Stammdaten, Status, Verlauf und Mailentwürfen löst keine Nachricht aus. Fachlicher Vorher-/Nachher-Vergleich liegt in `LeadChangeSnapshotService`, Queue und Versand in `LeadNotificationQueueService`, Cronzugang im benannten Controller und deklarativen Router. Keine Erweiterung des Frontcontrollers oder der Übergangs-Handler.

Betrieb: Migration `329_lead_notification_queue.sql` und minütlichen Cron `public/cron/lead-notifications/index.php` vorsehen; Anleitung in `04-betrieb-und-backup.md`. Versandfehler bleiben mit Fehlertext in der Queue. Regressionstests decken Wartezeit, Zusammenfassung, Empfänger-Deduplizierung, unveränderte Inhalte, Präferenzen, Zuständigkeitswechsel und erneute Zustellung ab.


## 15.09.2026 – Kunden ohne Verknüpfungen deaktivieren

- Einmalige Datenmigration `328_deactivate_unlinked_customers.sql`: ausschließlich aktive Kunden ohne Angebote, Leads, Ausschreibungen und Ansprechpartner auf `inactive` setzen; Änderungszeit aktualisieren. Jede vorhandene Verknüpfung zählt, auch archivierte oder ausgeblendete Datensätze. Keine Reaktivierung und keine automatische Dauerregel.
- Regression prüft alle 64 Kombinationen aus Kundenstatus und den vier Verknüpfungen, NULL-Zuordnungen sowie wiederholte Ausführung. Hinweise für Vorschau, Backup und Rücknahme im Betriebshandbuch.
- Lokal vorbereitet; konfigurierte lokale und entfernte Datenbank nicht erreichbar. Keine produktive Ausführung und keine bestätigte Anzahl geänderter Kunden.


## 15.09.2026 – Projektauftrag Mandantenfähigkeit (Planungsentwurf)

- Navigation und Funktionsfreischaltungen je Mandant ergänzt. Sichtbarkeit folgt Freischaltung und Benutzerrechten; direkte Aufrufe, Abhängigkeiten und Auswirkungen auf Bestandsabläufe sind zu berücksichtigen. Keine automatische Deaktivierung bestehender Wenzel-Funktionen. Nur Planungsdokumentation.
- Kundenstatus, Konditionen und Potential verbindlich je Kunde/Mandant festgelegt; betroffene Ansichten und Auswertungen berücksichtigen den Firmenbezug. Vorhandene Werte bleiben Wenzel zugeordnet, keine automatische Kopie an neue Mandanten. Nur Planungsdokumentation.
- Benutzerkontaktprofile je Mandant ergänzt: getrennte geschäftliche Kontaktangaben und Signaturen bei gemeinsamem Login. Vorgangsmandant bestimmt das verwendete Profil; Kontaktadresse und Sendeberechtigung bleiben getrennt. Informationsmails verwenden die Adresse des Empfänger-Firmenprofils (Wenzel-Betreuer über Global-Mind-Angebot: Wenzel-Adresse). Nur Planung.
- Portalliste als mandantenbezogenen Bereich ergänzt: eigene Portalzugänge, Kundenverknüpfungen, Zuständigkeiten und Login-Erinnerungen. Dokumentfreigaben erweitern keine Portalrechte; bestehende Einträge bleiben Wenzel zugeordnet. Nur Planungsdokumentation.
- Rollenstandards und individuelle Übersteuerungen ergänzt: Vererbung, ausdrücklicher Entzug, wirksame Rechte, Wiederherstellung des Standards und administrative Grenzen. Schreibrechte umfassen automatisch Info/Lesen. Konkrete Rollenwerte werden vor Umsetzung abgestimmt; bisherige Wenzel-Rechte stehen unter Bestandsschutz.
- Informationsmails ergänzt: Ereignisse, Ursprungs-/Empfängermandant, dynamische Kundenbetreuer oder ausgewählte Benutzer, gerichtete Regeln, Rechteprüfung und Bestandsverhalten. Festgelegt sind die Benutzerstufen nur Info, Leserecht und Schreibrecht. Schreibberechtigte erhalten automatisch alle Informationen ihres berechtigten Umfangs; keine zusätzlichen Lösch-/Administrationsrechte. Nur Planung, kein Mailversand oder Implementierung.
- Anforderungen für Wenzel Logistics GmbH, Global Mind und WeCombi in `_docs/projektauftrag-mandantenfaehigkeit.md` zusammengefasst. Gemeinsamer Kundenstamm, getrennte Betreuung und Vorgänge, gerichtete Dokumentrechte, Design-/Textkonzept, Bestandsschutz, Phasen und Abnahmekriterien beschrieben.
- Klärungen eingearbeitet: historische Ausschreibungen nur ausdrücklich freigeben; Ansprechpartner gemeinsam; Länderbeschränkungen nur für Transportländer; Fremdrechte durch Sysadmin und ausdrücklich berechtigte Administratoren. Verbleibende Planungsdetails und zusätzliche Ideen ausdrücklich getrennt. Nur Dokumentation erstellt; keine Freigabe oder Durchführung der Mandantenimplementierung, Datenmigration oder Produktivumstellung.

## 15.09.2026 – WeMail: Graph-Parallelitätslimit bei eingebetteten Bildern

- `GraphClient::multiGet` lädt höchstens zwei URLs gleichzeitig pro Aufruf, mit unveränderten Ergebnisschlüsseln. Dies begrenzt sowohl Nachricht/Anhangliste als auch Bilddetails in WeMail und der Lead-Mailvorschau. Bei fortbestehendem HTTP 429 bleiben erfolgreiche Antworten verfügbar; weitere Abrufgruppen werden mit einem verständlichen Hinweis ausgelassen.
- cURL erfasst `Retry-After` getrennt pro Antwort, auch bei parallelen Abrufen; zurückgesetzte Handles übernehmen keine alten Header. `GraphReadRetryService` wiederholt ausschließlich JSON-GETs bei 429/503, höchstens zweimal, unter Beachtung von Sekunden/HTTP-Datum, Zeitbudget und Cron-Deadline. Ohne Header Wartezeit 1/2 Sekunden. Zu lange Wartezeiten werden nicht verkürzt. POST/PATCH/DELETE und unklare Transportfehler werden nicht wiederholt.
- Lokale Tests für neun Inline-Bilder in Inbox und Vorschau, Teilerfolg, dauerhafte Drosselung, Deadline und unveränderte Schreibaktionen bestanden. Echter lokaler HTTP-/cURL-Test bestätigt maximal zwei parallele Abrufe und getrennte Retry-Header. Graph-, WeMail-Oberflächen-/Versand-/Ansprechpartner- und Architekturregressionen bestanden. Der bestehende Firmenzuordnungstest scheitert bereits mit dem bisherigen GraphClient an der erwarteten Namensdarstellung; unabhängig von dieser Änderung.
- Keine Migration, neuen Berechtigungen oder externen Runtime-Adressen. `GraphClient`, `GraphHttpTransport`, `CurlGraphHttpTransport` und neuer Retry-Service gemeinsam ausliefern. Lokal umgesetzt; nicht deployt, keine produktiven Mailaktionen ausgelöst.

## 15.09.2026 – Leadbericht: kompakter Kopf und eigenes Designlayout

- Umlaute und weitere Unicode-Buchstaben im erzeugten PDF-Dateinamen und Titel erhalten. Beide Lead-PDF-Endpunkte senden `filename*` in UTF-8 sowie einen portablen ASCII-Ersatznamen (ä/ö/ü → ae/oe/ue, ß → ss). Dateinamen auf 200 Bytes begrenzen, Endung und Dokument-Suffix erhalten.
- PDF-Metadatentitel auf den tatsächlichen Ausgabedateinamen setzen, einschließlich „-mit-dokumenten.pdf“ beim kombinierten Export. Viewer-Präferenz `DisplayDocTitle` aktivieren; beide Varianten mit `pdfinfo` geprüft.
- Leeren Dokumentbereich im Lead-PDF vollständig ausblenden. Erstellungszeit und Absender als echte Fußzeile auf jeder Berichtsseite ausgeben; automatischer Mindestabstand verhindert Überschneidungen mit dem Inhalt. Angehängte Dokumentseiten behalten ihr eigenes Layout.
- Grüne senkrechte Linie links neben Verlaufstexten entfernt; der Text steht ohne den bisherigen zusätzlichen linken Einzug.
- Berichtskopf mit „Leadbericht“, darunter nur die Leadbezeichnung und Leadstatus oben rechts. Stammdaten ohne doppelten Status; Wiedervorlage in der Feldtabelle. Oberer Standardrand 15 mm; der bisherige feste Umbruch vor dem Bearbeitungsverlauf entfällt.
- Teilnehmer erst bei mehr als einer unterschiedlichen Person ausgeben; Organisator und Einladungen über E-Mail bzw. interne Referenz deduplizieren. Pro Lead „Seitenumbruch nach den Teilnehmern“ in Anlage/Bearbeitung und Stammdateneditor, nur bei sichtbarer Teilnehmerliste wirksam. Migration `327_lead_report_options.sql`, Standard aus; Speicherung in der bestehenden Leadtransaktion und im Audit.
- Eigener Bereich „Leadbericht“ unter Einstellungen → Design & PDF: vier Seitenränder, Schriftart, fünf Schriftgrößen sowie Bereichs-/Tabellenabstände. `LeadPdfDesignService` speichert begrenzte Werte unter `lead_pdf_*` in `offer_settings`; vorhandenes Berichtsbriefpapier bleibt im Bereich Dokumente wartbar. Beide Leadexporte verwenden das Layout, Anhänge behalten ihre eigene Gestaltung.
- Regressionen für Migration, Speicherung, alte Formulare, Teilnehmerzählung, Sonderzeichen, Seitenumbrüche und echte PDF-Koordinaten. Beispiel-PDFs mit langen Bezeichnungen und geänderten Einstellungen gerendert und visuell geprüft; bestehende Dokument-/Adresskartenexporte geprüft. Browserprüfung für Eingabe/Speichern, Checkbox und ausgerichtete Formularfelder auf Desktop und Mobil bestanden. Keine neue Route oder Fachlogik im Monolith. Lokal umgesetzt; Migration und Deployment stehen noch aus.

## 15.09.2026 – Kundenanlage: UID-Pflicht mit Ausnahmen und Adresssperre

- Bei manueller Neuanlage UID verlangen oder einen expliziten Ausnahmegrund (Kleinunternehmer, Verwaltungsorganisation, Verein) speichern. Neue nullable Spalte über Migration 326, Anzeige/Pflege in Kundenstammdaten, Löschen des Grundes beim Ergänzen einer UID. Bestehende Kunden ohne UID bleiben bearbeitbar; Entfernen einer vorhandenen UID benötigt einen Grund.
- Neue Dienste für UID-Regel und Adressabgleich. Livesuche und serverseitige Sperre eindeutiger Adressdubletten gegen Haupt- und Zusatzadressen; Hinweis bei nur gleicher Anschrift. Länderaliase, Umlaute, Groß-/Kleinschreibung und Straßenabkürzungen berücksichtigen; numerische Haus-/Einheitentrenner erhalten. Keine Zusammenführung und keine neue Fachlogik im Monolith.
- Explizit geschützter POST-Endpunkt mit CSRF, Trefferlinks in neuem Fenster und Erhalt der Formulareingaben bei Ablehnung. Bestehende UID-Dublettenprüfung beibehalten und deren Formularwiederherstellung ergänzt.
- Funktions- und Browsertests sowie bestehende Formular-/Adress-/Architekturprüfungen. Migration und Deployment noch ausständig; keine Änderungen an produktiven Kundendaten.

## 15.09.2026 – Länder-Blacklist für monatliche UID-/VAT-Prüfungen

- Unter Einstellungen → Monatliche UID-/VAT-Prüfung Länder einzeln ausschließen, Nicht-EU-Länder per Schnellwahl markieren oder die Auswahl aufheben. Alphabetische Liste einschließlich inaktiver Katalogländer, vorhandener UID-Länder und Nordirland; Unternehmenszahlen je UID-Land. Berechtigung bleibt Superadmin, Speichern weiterhin mit CSRF-Prüfung.
- `MonthlyVatCountryPolicyService` kapselt Konfiguration, Ländernormalisierung und Auswahl. UID-Länderkennzeichen hat Vorrang vor Unternehmensland; EL/GR und UK/GB werden zusammengeführt, XI bleibt separat. Neue JSON-Einstellung `monthly_vat_check_excluded_countries`, ohne Auswahl unverändertes Verhalten. Alte offene Formulare ohne das neue Feld überschreiben die Blacklist nicht.
- Monatsprüfung, manueller Monatslauf, Fortsetzen und technische Wiederholungen überspringen ausgeschlossene Unternehmen vor Registeranfrage und Ergebnisspeicherung. Fortschrittszahlen berücksichtigen noch erlaubte Kandidaten und bereits gespeicherte Ergebnisse. Historische Ergebnisse und gezielte Einzelprüfungen bleiben unverändert. Änderungen gelten für folgende Verarbeitungsschritte; bereits laufende Registeranfragen werden nicht abgebrochen.
- Regressionen für Auswahl/Speicherung, Aliasländer, Länderwechsel während eines Laufs, vollständig ausgeschlossene Läufe, Cron, technische Wiederholungen und seitenweise Kandidatensuche. Browserprüfung für Schnellwahl, individuelle Ausnahmen, Leeren und Desktop/Mobil bestanden. Keine DDL-Migration oder neue externe Dienste; lokal geprüft, noch nicht deployt.

## 15.09.2026 – Sicherheitsbefunde: Login, SVG, Schlüssel und CSRF

- TASK-011: Direkte Login-/2FA-/Geräteprüfseiten zeigen nur eine Fehlerreferenz; Exception und Stacktrace verbleiben im Serverlog. Runtime-Diagnostik auch bei APP_DEBUG nicht öffentlich ausgeben; PHP-Version aus Login-Footer entfernt.
- NEW-SEC-01: Signatur-, Kontaktbild- und Logo-Uploads in `CustomerContactImageService` ausgelagert; SVG-Bereinigung, echte Größen-/MIME-/Bildprüfung. Historische SVGs über Kontakt-Asset- und Kundenlogo-Route ebenfalls bereinigt; Sandbox-CSP für die Route und statische SVGs ergänzt. Beide `.htaccess` explizit versioniert.
- NEW-SEC-03: Neue Kundenschlüssel ausschließlich aus APP_KEY; bestehende Schlüssel authentifiziert unter APP_KEY verpackt statt im Klartext in der DB. Bestehende Kundencodes, Suchhashes und abhängige Integrationszugänge bleiben lesbar. Kontrolliertes CLI-Upgrade und dokumentierter Rückweg; gültiger APP_KEY vor Deployment zwingend.
- NEW-SEC-02/DUP-01: Gemeinsame CSRF-Klasse mit dünnen direkten Adaptern; leere Tokens und Auth-Pfadvarianten abgesichert, JSON-/Header-Tokens und Sitzungsablauf erhalten.
- NEW-SEC-04 teilweise: Strukturelle CSP wird erzwungen; Skript-/Ressourcenrichtlinie bleibt Report-Only. Eine vollständige XSS-Skriptpolicy benötigt noch die Migration von Inline-Skripten/Ereignisattributen.
- Regressionen für Fehlerausgabe, Upload-Inhalte, historische verschlüsselte Integrationsdaten, CSRF und Browser-Policy ergänzt. Monolith auf 1.481 Zeilen / 85 benannte Funktionen reduziert, Architekturgrenze nachgeführt. Lokal geprüft; nicht deployt. Keine neue Fachlogik im Frontcontroller.

## 15.09.2026 – Monolith-Paket 22a: Verbesserungsvorschläge

- Zwei Übergangs-Handler (276 Zeilen) und fünf globale Verbesserungshelfer (43 Zeilen) entfernt. Direkter Controller, Create-Service, Repository, Screenshot-/URL-Dienste und vorbereitete Fehler-View ersetzen den alten Ablauf. Vorhandene Antwort-/Bild-/Benachrichtigungsdienste bleiben eingebunden; Aufrufer umgestellt.
- Vorschlags-ID wird ohne störende SQL-Audit-Inserts ermittelt und innerhalb der eigenen Transaktion geprüft. Audit-/Mailfehler nach dem Commit dürfen die erfolgreiche Anlage nicht als fehlgeschlagen darstellen. Uploadfehler bleiben optionale Warnungen; Insert-/Prüffehler bereinigen ausschließlich die neue Screenshotdatei. Rücksprungprüfung auf echte Adminpfade begrenzt, Dateigröße aus tatsächlichen Bytes geprüft, Screenshotantwort um `nosniff` ergänzt.
- Lokale Regressionen für Unicode/Altformate, Metadaten, fehlende optionale Spalten, Datei-/Symlinkgrenzen, Rollback, unabhängige Mailfehler und Präferenzen. Echte HTTP-/Multipart-Tests prüfen Anmeldung, CSRF, Sysadmin-Zugriff und unveränderte Bildbytes. Keine produktiven Nachrichten versendet.
- Neuer Stand: `public/index.php` 1.533 Zeilen / 87 benannte Funktionen; neun Übergangs-Handler / 544 Zeilen. Architekturgrenze und Zerlegungsplan aktualisiert. Keine Migration, noch nicht deployt.

## 14.09.2026 – Einheitliche Monats- und Kundenauswertung

- „Nach Kunde“ übernimmt die kompakte Monatsdarstellung: feste Tabellenbreite, senkrechte Statusüberschriften und beschriftete Werte je Kunde bei schmalem Inhaltsbereich. „Gesamt“ steht in beiden Tabellen ebenfalls senkrecht.
- Gemeinsame CSS-Komponente; Kundennamen erhalten mehr Platz und umbrechen vollständig, Bearbeitungs-/Kundenlinks bleiben erhalten. CSS-Version 4; View und Styles gemeinsam bereitstellen, keine Migration.
- Browserregression prüft beide Tabellen auf fünf Ansichtsbreiten mit allen Statusspalten, langer Zusatzbezeichnung und langem Kundennamen: kein horizontales Scrollen, keine überlaufenden Zellen, senkrechte Gesamtüberschriften und mobile Beschriftungen.

## 14.09.2026 – Monatsauswertung ohne Überbreite

- „Nach Monat“ verwendet eine Tabelle mit fester Breite und senkrechten Statusüberschriften. Mindestbreiten der allgemeinen Auswertungstabelle greifen für diesen Bereich nicht mehr.
- Bei schmalem Inhaltsbereich wechseln Monatswerte in beschriftete Zeilen, ohne horizontales Scrollen. Zahlen und Statusbezeichnungen bleiben vollständig erhalten. Die Kundentabelle behält ihre bisherige Darstellung.
- CSS-Version 3 und gemeinsame Report-View zusammen ausliefern; keine Migration. Browserregression mit allen Standardstatus und einer langen Zusatzbezeichnung prüft fünf Ansichtsbreiten (390–1440 Pixel), Tabellen-/Seitenbreite sowie lesbare mobile Beschriftungen. Fachliche Zählung unverändert.

## 14.09.2026 – Auswertung nach Außendienst des Kunden

- Angebots- und Ausschreibungsauswertung um „Alle Kunden“ / Auswahl eines bestimmten Außendienstkontakts erweitert. Maßgeblich ist die aktuelle Zuordnung im Kundenstamm; alle Datensätze der zugehörigen Kunden im Zeitraum werden gezählt.
- Gemeinsamer Katalog mit der Unternehmensliste, alphabetisch im Format Nachname, Vorname. Inaktive Kontakte mit Kundenzuordnung bleiben gekennzeichnet auswählbar. Statussummen, Monats-/Kundentabellen und fehlende Datumsangaben verwenden denselben Filter.
- Vier ausgerichtete Filterfelder und separate Aktionszeile; CSS-Version 2. PDO- und Browserregressionen ergänzt. Keine zusätzliche Migration.

## 14.09.2026 – Statusauswertung für Angebote und Ausschreibungen über alle Kunden

- Neuer Einstieg „Auswertung“ in beiden Übersichten. Frei wählbarer Zeitraum mit Anzahl/Anteil je aktuellem Status und Aufschlüsselung nach Monat sowie Kunde.
- Angebote nach Angebotsdatum; Ausschreibungen wahlweise nach Erstellungsdatum (Vorgabe) oder Abgabefrist. Keine Umsatzbasis. Annahme-/Ablehnungszeitpunkt verändert die Datumsauswahl nicht; fehlende Bezugsdaten und ausgeschlossene Papierkorbeinträge sind erklärt.
- Getrennter Controller, wiederverwendbarer Abfrageservice, gemeinsame View/CSS und explizit geschützte Routen. Migration 325 ergänzt `tenders.analytics`, Angebote verwenden `offers.analytics`. Bestehende kundenbezogene Versandkohorten-Auswertung bleibt erhalten.
- PDO-, Berechtigungs- und Browserregressionen ergänzt; Monats-/Tagesgrenzen, Status-Aliase, inaktive Sonderstatus, fehlende Kundendaten und mobiles Layout geprüft.

## 14.09.2026 – Bearbeiten als reine Icon-Aktion

- Am rechten Ende der Verantwortungszeilen wird ausschließlich das Bleistift-SVG angezeigt. Der sichtbare Text entfällt; Tooltip „Bearbeiten“ und die abteilungsspezifische barrierefreie Beschriftung bleiben erhalten.
- Matrix-View und CSS-Version 7 gemeinsam bereitstellen; keine Migration. Bestehende Browserregression prüft reine Icon-Darstellung, Tooltip und Navigation.

## 14.09.2026 – Bleistift-Icon ohne JavaScript-Abhängigkeit

- Das Bleistift-Symbol der Bearbeiten-Aktion wird direkt als SVG aus der gebündelten UIkit-Iconbibliothek ausgegeben. Es benötigt keine nachträgliche UIkit-Initialisierung. Feste Maße und `currentColor` sichern die sichtbare Darstellung neben dem Text.
- Gemeinsame Icon-View, Matrix-View und CSS-Version 6 zusammen ausrollen. Keine Migration. Browserregression blockiert ausdrücklich die UIkit-JavaScript-Dateien und prüft das sichtbare SVG sowie Bearbeitung und mobile Darstellung.

## 14.09.2026 – Bearbeiten-Aktion am rechten Zeilenende

- In der Verantwortungsübersicht steht „Bearbeiten“ mit UIkit-Bleistift-Icon in einer eigenen, rechtsbündigen Aktionsspalte nach den Disponenten. Die Abteilungszelle enthält nur die Stammdaten. Mobil bleibt die Aktion am Ende des Eintrags.
- Bestehendes Bearbeitungsziel und Verfügbarkeit bleiben erhalten. Matrix-View und `contact-responsibility-matrix.css?v=5` gemeinsam bereitstellen; keine Migration. Browserregression prüft Position, Icon, Navigation und mobile Darstellung.

## 14.09.2026 – Migration 323: Fremdschlüsselnamen ohne Kollision

- Die neue Abteilungsleitungs-Migration hatte drei Constraint-Namen aus dem früheren Bereich-/Abteilungs-Entwurf übernommen. Wenn dessen Tabellen bereits existieren, scheitert MySQL mit Fehler 1005 / errno 121, da Fremdschlüsselnamen innerhalb des Schemas eindeutig sein müssen.
- Alle drei Fremdschlüssel der Migration 323 verwenden nun eindeutige, vom aktuellen Tabellennamen abgeleitete Namen. Die korrigierte Migration kann erneut ausgeführt werden; bestehende Tabellen und Daten werden nicht gelöscht oder umgeschrieben. Danach Migration 324 ausführen, falls noch ausständig.
- Regression prüft die Namenskollision gegenüber dem alten Entwurf sowie die Migrationen und fachlichen Zuordnungen mit isolierten Testdaten.

## 14.09.2026 – Einfache Pflege nach Bereich → Abteilung → Bereichsleitung

- Die Matrix wird als kompakte Übersicht mit genau einer Zeile je Abteilung gepflegt. Reihenfolge bleibt Bereich, Abteilung, Bereichsleitung, Disponenten. „Bearbeiten“ öffnet nur die gewählte Abteilung mit Bereichsauswahl und optionaler Leitung. Wiederholte lange Personen-Checkboxlisten entfallen. Disponenten werden anhand ihrer Mitarbeiter-Abteilung angezeigt; Namen bleiben zur Bearbeitung verlinkt.
- Migration 324 ergänzt eine eindeutige Bereichszuordnung pro Abteilung. Explizit gepflegte Abteilungen bestimmen den Bereich ihrer Disponenten unabhängig von alten Mitarbeiter-Bereichsrollen. Ungeklärte Altdaten werden nicht automatisch zusammengeführt; bisherige Ableitungen gelten bis zur ersten Speicherung. Damit ersetzt diese fachliche Klarstellung die vorherige Möglichkeit derselben Abteilung in mehreren Bereichen.
- `DepartmentResponsibilityService` speichert Bereich und Leitung atomar mit Prüfung aktiver Stammdaten, Abteilungssperre und Versionsvergleich. Eine Person kann mehrere Abteilungen leiten, leere Leitung bedeutet keinen Andruck. Bereichswechsel, inaktive Bereiche und PDF-Deduplizierung sind berücksichtigt. Stammdatenpflege eines Bereichs verändert keine alten Rollenrelationen.
- Persönliche Verantwortlichkeiten zeigen die abgeleitete Abteilungsstruktur; die konkurrierende Pflege individueller Bereichszuordnungen entfällt nach Migration. Bei Änderung der Mitarbeiter-Abteilung aktualisiert sich die Bereichsanzeige im Formular.
- Regressionen prüfen Migration, eindeutigen Bereich, Verschieben, Konflikte und Rollback nach einem simulierten Schreibfehler sowie Kontakt-/PDF-Verhalten. Browserprüfung umfasst kompakte Pflege, gemeinsame/optionale Leitung, Suche, bündige Felder, mobile Hierarchie und Reiterintegration. Neue Frontend-Assets verwenden die globalen Design-Tokens.

## 14.09.2026 – Ansprechpartner-Einstellungen in Reitern zusammengefasst

- Vier Reiter gliedern die bisher lange Seite: Ansprechpartner, Abteilungen & Auftragsmail, Verantwortlichkeiten und Rollen. Die erklärenden Kacheln und die doppelte Überschrift entfallen. Der Rückweg führt zur Einstellungsübersicht.
- Beim Bearbeiten steht die gewählte Person vor der eingeklappten Liste. Person/Kontakt und Zuordnung/Funktion verwenden das globale Formularraster mit bündigen Feldern. PDF-Standard, Foto, Signatur und deren Maße sind gemeinsam aufklappbar. Persönliche Verantwortlichkeiten stehen beim Ansprechpartner mit eigener Speicheraktion; die globale Vier-Spalten-Matrix bleibt im eigenen Reiter.
- Bestehende Hash-Links und Bearbeitungsparameter öffnen den richtigen Reiter. Reiterwechsel erhält Eingaben und unterstützt Browser-Zurück/Vorwärts sowie Tastatursteuerung. Ungültige Felder in eingeklappten Bereichen werden vor der Browservalidierung sichtbar gemacht. Ohne JavaScript bleiben alle Bereiche erreichbar.
- „Mitarbeiter anlegen“ öffnet tatsächlich einen neuen Datensatz statt ein bereits geladenes Bearbeitungsformular mit dessen ID wiederzuverwenden. Fehlerhafte bestehende DIV-Verschachtelung der Personenliste korrigiert.
- Darstellung in benannte Views aufgeteilt, Reiter-/Listensteuerung und Layout in eigene Assets ausgelagert. Keine neue Route, Datenbankänderung oder Fachlogik im Frontcontroller. Bestehende Speicheraktionen, Datei-Uploads und Löschrechte bleiben erhalten.

## 14.09.2026 – Bereichsleitung fachlich an die Abteilung gebunden

- Klarstellung: Die intern so bezeichnete Bereichsleitung ist organisatorisch die Abteilungsleitung. Auswahl und PDF behalten den Namen „Bereichsleitung“; dieselbe Abteilung hat in allen Bereichen dieselbe Leitung. Eine Person kann weiterhin mehrere Abteilungen leiten.
- Der noch lokale Migrationsentwurf 323 verwendet nun `wenzel_department_lead_scopes` und `wenzel_department_leads` ohne Bereichsschlüssel. Diese Fassung ersetzt den zuvor dokumentierten Entwurf mit Bereich-/Abteilungs-Scopes. Bestehende Mitarbeiter-Abteilungen und bereichsbezogene Disponenten werden nicht umgeschrieben.
- Matrix zeigt die gemeinsame Auswahl in jeder Bereichsmaske und erläutert deren globale Wirkung. Übersichten führen keine fremden Abteilungen allein wegen einer globalen Leiterzuordnung auf. Vier Spalten, alphabetische Namen und Bearbeitungslinks bleiben erhalten.
- Gemeinsame Abteilungen werden beim Speichern gesperrt; Versionswerte erkennen zwischenzeitliche Änderungen aus anderen geöffneten Masken. Konflikte und ungültige Zuordnungen rollen die gesamte Speicherung zurück. Keine Bereichsleitung bedeutet weiterhin keinen Andruck, auch bei alten gespeicherten Angebotskontakten.
- Regressionen für Zuordnung und Änderung über zwei Bereiche, unabhängige Abteilungen/Disponenten, leere Leitung, Konflikterkennung und PDF-Deduplizierung ergänzt. Keine neue Fachlogik im Frontcontroller.

## 14.09.2026 – Eine Bereichsleitung für mehrere Abteilungen

- Bereichsleiter können je Bereich für mehrere Abteilungen ausgewählt werden, unabhängig von ihrer eigenen Mitarbeiter-Abteilung. Die dritte Spalte bietet dafür alle aktiven, nicht gelöschten Ansprechpartner alphabetisch an. Disponenten bleiben nach ihrer Mitarbeiter-Abteilung gegliedert. Vier-Spalten-Darstellung und Bearbeitungslinks bleiben erhalten.
- Migration `323_department_area_leaders.sql` ergänzt explizite Bereich-/Abteilungs-Scopes und die zugehörigen Leiterrelationen. Leere Scopes speichern bewusst „keine Bereichsleitung“ und verhindern einen Rückfall auf alte Zuordnungen. Unkonfigurierte Kombinationen zeigen zunächst die bisherigen Zuordnungen; es werden keine Mitarbeiter-Abteilungen verändert oder neue Verantwortlichkeiten automatisch verteilt.
- `DepartmentAreaLeadService` validiert Abteilungen und aktive Kontakte und speichert Bereich, Leiterrelationen und Disponenten atomar. Ungültige Werte rollen auch bereits geschriebene Teilzuordnungen zurück. Altes Rollenmodell erhält die Vereinigungsmenge zur weiteren Rollenklassifikation; konfigurierte Abteilungszuordnungen bleiben bei alten Formularen erhalten. Keine Schema-DDL innerhalb der Speichertransaktion.
- Angebots-/PDF-Ableitung nutzt die explizite Leitung der Kombination Bereich und Disponenten-Abteilung. Mehrfach gewählte identische Personen werden weiterhin genau einmal ausgegeben. Einzelne Abteilungen können unabhängig geleert werden, andere Zuordnungen bleiben bestehen. Inaktive/gelöschte Leiter werden ausgeschlossen, ohne Ersatz zu erfinden. Die Bereichsleitung am Ansprechpartner verweist auf die Matrix statt auf eine unzureichende reine Bereichsauswahl.
- Regressionen prüfen echte Migration, Auswahl und Wiederladen einer Person für zwei Abteilungen, unveränderte Mitarbeiter-Abteilung, leere Auswahl, Rückwärtskompatibilität, Rollback, PDF-Deduplizierung und inaktive Leiter. Browser prüft vier Spalten, mehrfach auswählbare Personen, Speichern ohne Leitung sowie Bearbeitungslinks. Rollen-, Angebots-/PDF- und Architekturtests erfolgreich; Darstellung visuell geprüft.

## 14.09.2026 – Verantwortungsmatrix wieder in vier Spalten, Ansprechpartner verlinkt

- Eingabe und Übersicht zeigen am Desktop wieder vier Spalten von links nach rechts: Bereich, Abteilung, Bereichsleitung, Disponenten. Aktionen zur Bereichszuordnung stehen in der ersten Spalte; keine zusätzliche Aktionsspalte. Bei schmalen Mobilansichten bleibt die Reihenfolge beim Stapeln erhalten.
- Namen in der Rollenauswahl und Matrixübersicht verlinken direkt auf die Bearbeitung des jeweiligen Ansprechpartners. Der Link öffnet einen neuen Tab (`target=_blank`, `rel=noopener`), sodass noch nicht gespeicherte Matrixauswahlen erhalten bleiben. Ein Klick auf den Namen verändert die Checkbox nicht.
- Reine Darstellung in den beiden Matrix-Views und CSS-Version 2; keine Änderung an Zuordnungen, Pflichtfeldern, Migrationen oder PDF-Ableitung. Ohne Bereichsleitung weiterhin kein Andruck.
- Browserprüfung für exakt vier ausgerichtete Spalten in beiden Ansichten, mobile Reihenfolge, Öffnen des korrekten Ansprechpartner-Tabs mit unveränderter Auswahl und Speichern ohne Bereichsleitung erfolgreich. Visuelle Prüfung der aktualisierten Matrix sowie bestehende fachliche Regressionen erfolgreich.

## 14.09.2026 – Verantwortungsmatrix nach Bereich und Abteilung

- Eingabe und Übersicht unter Einstellungen → Wenzel-Ansprechpartner → Verantwortlichkeiten folgen „Bereich → Abteilung → Bereichsleiter → Disponent“. Innerhalb eines Bereichs sind die aktiven Ansprechpartner nach ihrer hinterlegten Abteilung gruppiert, Namen alphabetisch als Nachname, Vorname. Auch im Personenformular steht Bereich vor Abteilung. Rollenfelder stehen am Desktop auf gleicher Höhe, mobil in der vorgegebenen Reihenfolge untereinander.
- Bereichsleiter sind optional. Mehrere ausgewählte Leiter gelten gemeinsam für die Disponenten derselben Abteilung in diesem Bereich. Eine leere Auswahl wird gespeichert und in der Matrix mit „Nicht zugeordnet – kein Andruck“ beschrieben. Ansprechpartner ohne aktive Abteilung bleiben zur Bereinigung bearbeitbar, liefern jedoch keinen automatisch abgeleiteten Bereichsleiter.
- `OfferContactAreaService::leadContextsForDispatchers()` prüft nun Bereich und Abteilung desselben gewählten Disponenten gemeinsam. Leiter anderer Abteilungen, fehlende/inaktive Abteilungen und gelöschte Kontakte werden ausgeschlossen. Kein Rückfall auf einen beliebigen Leiter des Bereichs. Die vorhandene PDF-Ableitung entfernt dadurch auch veraltete gespeicherte Leiter aus der Ausgabe, wenn keine passende Matrixzuordnung mehr besteht.
- Bestehendes Datenmodell bleibt erhalten: Abteilung kommt aus `wenzel_contacts.department_id`, fachliche Rollen aus `wenzel_contact_area_roles`. Keine neue Migration, Route oder Berechtigung. `ContactResponsibilityMatrixService` bereitet die Gruppen und Auswahlwerte vor; ausgelagerte Views und eigenes CSS stellen die Matrix dar. Datenbankabfragen für die Matrix entfallen aus der Kontakt-View.
- Regressionen mit echten Abfragen/Speicherung prüfen Abteilungs- und Bereichsgrenzen, mehrere Leiter, leere Auswahl, inaktive/gelöschte Kontakte, veraltete PDF-Zuordnungen und Namenssortierung. Browser prüft Gruppierung, ausgewählte Werte, Desktop-/Mobilanordnung und Speichern mit bzw. ohne Leiter. Bestehende Rollen-, Kontakt-, PDF-Prioritäts-/Auswahl- und Architekturtests bestanden; lokale Matrix visuell geprüft.

## 14.09.2026 – Terminende im Lead mit einer Stunde vorbelegen

- Bei Eingabe bzw. Änderung von Beginn (Datum und Uhrzeit) wird Ende auf Beginn plus eine Stunde vorbelegt. Gilt in Lead-Anlage/Bearbeitung und im Stammdatenformular. Neue Leads mit vorbelegtem Beginn und leerem Ende erhalten den Vorschlag bereits beim Öffnen; bestehende Datensätze bleiben beim Öffnen unverändert.
- Ein leeres Ende oder ein vorhandener Ein-Stunden-Vorschlag folgt dem Beginn. Sobald das Ende manuell geändert wird, bleiben weitere Startänderungen ohne automatische Überschreibung. Ein gespeichertes abweichendes Ende wird ebenfalls erhalten. Wird das Ende geleert, greift der Vorschlag bei der nächsten Startänderung wieder. Formular-Zurücksetzen stellt das Ausgangsverhalten wieder her.
- Berechnung verwendet die eingegebene lokale Datum-/Uhrzeit ohne Umrechnung in die Browserzeitzone. Minuten bleiben erhalten, Monats-/Jahreswechsel und Schaltjahre werden berücksichtigt; 23:30 wird zu 00:30 am Folgetag. Unvollständige Eingaben verändern das Ende nicht.
- Gemeinsames Frontend-Asset `lead-appointment-defaults.js`, eingebunden über eine View in beiden Formularen. Keine Migration, zusätzliche Route oder Änderung der serverseitigen Datumsprüfung. Browserregressionen prüfen Erstellung/Bearbeitung/Stammdaten, manuelle Korrektur, Leeren/Reset, Kalendergrenzen, verschiedene Browserzeitzonen und tatsächlich übermittelte Formularwerte. Bestehende Eingabeintegritäts- und Architekturprüfung bestanden.

## 14.09.2026 – Lead-Potential im PDF und formatierte Umsatzeingabe

- Leadberichte zeigen bei hinterlegtem Umsatz und mindestens einer Angebotsart einen eigenen Bereich „Potential“ zwischen „Stammdaten“ und „Teilnehmer“. Überschrift, grüne Trennlinie und Feldtabelle verwenden die vorhandene PDF-Gestaltung. Ausgegeben werden „Erwarteter Umsatz im Zeitraum“ (EUR mit pro Jahr/Monat/Woche) und „Art der Angebote“ mit allen gewählten Arten. 0 zählt als definierter Umsatz; bei fehlenden Angaben bzw. alten Leads bleibt der Bereich ausgeblendet. Gilt auch für den Export mit Dokumenten und Adresskarten.
- `LeadSalesPotentialService::pdfSummary()` bereitet die Werte auf; `LeadPdfService` übergibt sie an `LeadPdfRenderer`. Keine neuen Datenbankabfragen, Routen oder Migrationen über die vorhandene 321 hinaus. Gerendertes PDF visuell geprüft; Regressionen sichern Bedingung, Reihenfolge, alle Zeiträume/Arten, Umlaute und beide tatsächlichen PDF-Exporte ab.
- Das gemeinsame Umsatzfeld in Lead-Anlage, Bearbeitung und Stammdaten zeigt beim Tippen Tausenderpunkte. Beim Verlassen werden zwei Nachkommastellen ergänzt, z. B. `1.234.567,50`. Cursorposition beim Bearbeiten und Löschen an Tausenderpunkten bleibt nutzbar; Dezimalpunkt-Taste wird als Komma behandelt. Eingefügte Zahlen mit Dezimalpunkt oder deutschem Format werden unterstützt. Kein Runden oder Abschneiden ungültiger Eingaben; höchstens 13 Stellen vor und zwei nach dem Komma. Leeren bleibt möglich.
- Neues Asset `lead-sales-potential.js`, Eingabe als Textfeld mit Dezimaltastatur; Servernormalisierung akzeptiert jetzt auch gruppierte ganze Beträge wie `25.000`. Bestehende exakte Speicherung als Dezimalbetrag bleibt erhalten. Browserprüfung für Liveformatierung, Zwischenablage, Nachkommastellen, Cursor/Löschen, Grenzen, responsive Darstellung und Speicherung erfolgreich; vorhandene Lead-, PDF-/Adresskarten- und Architekturtests bestanden.

## 14.09.2026 – Bilder in Antworten auf Verbesserungsvorschläge

- Im Antwortformular können PNG-, JPEG- und WebP-Bilder ausgewählt oder per Strg+V / ⌘V aus der Zwischenablage eingefügt werden. Vorschau und Entfernen vor Versand; reine Text-Zwischenablage funktioniert weiterhin wie gewohnt. Höchstens fünf Bilder, je 5 MB, zusammen 10 MB.
- Bilder werden als echte Mailanhänge über den bestehenden konfigurierten Mailtransport mitgesendet und im Antwortverlauf angezeigt. Bei fehlgeschlagenem Versand bleiben protokollierte Bilder am fehlgeschlagenen Versuch erhalten; vor erneutem Versand müssen sie erneut ausgewählt/eingefügt werden. Betreff und Nachricht bleiben nach dem Fehler erhalten.
- Migration `322_improvement_reply_images.sql` ergänzt `attachments_json`. Private Bilddateien liegen unter `storage/improvement_suggestions/replies/`; Zugriff nur über die neue Route `GET /admin/settings/improvement-suggestions/reply-image` mit `settings.view` und zusätzlicher Sysadmin-Prüfung. Keine öffentlichen Bildlinks und keine externen Bilddienste.
- Server prüft echte Uploads, Anzahl, Byte- und Pixelgrenzen und Bildinhalt. GD dekodiert und kodiert die Bilder neu; WebP wird zu PNG. Zufällige Dateinamen, keine Verwendung von Benutzerpfaden; Dateien werden bei Speicher-/Protokollierungsfehlern vor erfolgreicher Anlage des Antwortversuchs bereinigt.
- Bestehenden Antwortversand und Schema-Initialisierung aus `public/index.php` nach `ImprovementSuggestionReplyService` ausgelagert (112 Zeilen entfernt); neue Bildlogik in `ImprovementReplyImageService`, Darstellung in Views und eigenem Frontend-Asset. Statusbenachrichtigungen verwenden denselben ausgelagerten Versand.
- Regressionen: Bildvalidierung und Neukodierung, private Pfade und Zugriffsschutz, Textversand vor Migration, Browser-Zwischenablage, Dateiauswahl, Entfernen, Größen-/Anzahllimits und Mobilansicht sowie echter HTTP-Multipart-Upload mit simuliertem Mailtransport, Bildverlauf und Fehlerfällen. Bestehende Antwort-/Benachrichtigungs- und Architekturtests bestanden; keine produktive Antwort gesendet.

## 14.09.2026 – Erwarteter Lead-Umsatz und Angebotsarten

- Lead-Anlage, Bearbeitungsseite und Inline-Stammdaten erhalten optionalen erwarteten Umsatz in EUR und den Zeitraum pro Jahr (Vorgabe), pro Monat oder pro Woche. Tagespreise, Angebote und Ausschreibungen sind unabhängig als Checkboxen auswählbar. Die Lead-Details zeigen Betrag samt Zeitraum und die gewählten Arten.
- Migration `321_lead_sales_potential.sql` ergänzt `expected_revenue` (DECIMAL(15,2)), `expected_revenue_period` und `offer_types_json`. Bestehende Leads erhalten keinen erfundenen Umsatz; alle Angebotsarten bleiben zunächst leer. Die Angaben sind manuelle Erwartungen und werden nicht aus importierten Umsätzen abgeleitet oder auf andere Zeiträume hochgerechnet.
- Validierung und Speicherung liegen in `LeadSalesPotentialService`, Darstellung in Views unter `app/Views/leads/`. Lead-Stammdaten und neue Felder werden gemeinsam transaktional gespeichert. Leerer Betrag bleibt NULL, 0 ist ein gültiger Betrag; höchstens zwei Nachkommastellen. Nur definierte Zeiträume/Arten sind zulässig, Mehrfachwerte werden dedupliziert. Nicht beteiligte ältere Formulare erhalten bestehende Werte; explizites Abwählen leert die Auswahl. Audit enthält die neuen Angaben.
- Vor Migration bleiben die bisherigen Leadmasken nutzbar; die neuen Felder werden erst bei vollständigem Schema angeboten. Keine neue Route, Berechtigung oder Cronaufgabe. Normale Lead-Berichte und Kalenderdaten werden durch diese Felder nicht erweitert.
- Regressionen: Migration, Betragsformate und Grenzen, alle 24 Zeitraum-/Checkbox-Kombinationen, Leeren, unveränderte Fremdleads, Rollback zusammen mit Stammdaten, vorbereitete Ansicht und Einbindung beider Speicherpfade. Browserprüfung für Feldhöhe am Desktop, mobile Darstellung, Mehrfachauswahl, Formularübertragung und Leeren erfolgreich.

## 14.09.2026 – Hauptansprechpartner im Angebot eindeutig benennen

- In der Angebotsdetailansicht heißt die Kennzeichnung des primären Angebots-Ansprechpartners jetzt „Hauptansprechpartner“. „Hauptkontakt“ bezeichnet weiterhin die Markierung im Kundenstamm, einschließlich der entsprechenden Hinweise in der Kontaktsuche.
- Reine Textänderung in `app/Views/offers/show.php`; keine Zuordnungsänderung oder Migration. Regression prüft beide unterschiedlichen Bezeichnungen.

## 14.09.2026 – Hauptkontakt in der Kunden-Ansprechpartnerliste sichtbar

- Die Kundenakte lud `customer_contacts.is_primary` bereits, zeigte die Kennzeichnung im Ansprechpartner-Reiter jedoch nicht an. Neben dem Namen erscheint jetzt bei vorhandener Hauptkontakt-Markierung ein Stern mit dem Text „Hauptkontakt“, auch für Benutzer mit Leseberechtigung.
- Reine Darstellung: keine Änderung der Zuordnung oder Kontaktwerte und keine neue Aktion/Route. Bestehende Inaktiv-Kennzeichnung und alphabetische Namensdarstellung bleiben erhalten. Kunden-View und `app/Views/customer-contacts/primary-badge.php` gemeinsam bereitstellen; keine Migration.
- Regressionen prüfen numerische/String-Markierungen, Kontakte ohne Markierung und Einbindung neben dem Namen; bestehender Kundenstrukturtest erfolgreich.

## 14.09.2026 – Lead-PDF mit Dokumenten enthält zugeordnete Adresskarten

- Ursache: `LeadPdfService::withDocuments()` verarbeitete nur `lead_documents`; Verknüpfungen aus `lead_address_maps` wurden bisher nicht berücksichtigt. Der kombinierte Export lädt nun ausschließlich die Karten des angefragten Leads und fügt sie nach den hochgeladenen PDFs als vollständige PDF-Seiten an – auch wenn keine Dokumente hochgeladen wurden.
- Karten verwenden denselben Export wie der Karten-PDF-Button: gespeichertes PNG, Kartenname, Kundenname, vollständige Standortliste mit Fortsetzungsseiten und zentrales Angebotsbriefpapier. Kein erneuter Geocoding-/Kachelabruf. Karten-PDFs werden zusätzlich als eingebettete Dateien aufgenommen, ohne vorhandene Upload-Anhänge zu verdrängen. Der normale Leadbericht bleibt unverändert.
- Temporäre Karten-PDFs werden nach Ausgabe und bei Fehlern entfernt. Fehlende/ungültige Kartenbilder oder fehlendes Briefpapier brechen den kombinierten Export mit benannter Karte und bestehender Fehlerreferenz ab; keine unbemerkte Ausgabe ohne Karte. Audit ergänzt `appended_map_count`.
- Gemeinsam bereitstellen: `LeadPdfService` und `AddressMapSnapshotService`. Keine weitere Migration; für bereits angelegte Lead-Zuordnungen gilt weiterhin Migration 320. Regressionen mit echtem mPDF: zwei zugeordnete Karten, andere Leads ausgeschlossen, 125 Standortzeilen, Upload-PDF und eingebettete Dateien, Export ohne Uploads sowie Bereinigung bei Ausfall einer späteren Karte. Siebenseitiger Testexport gerendert und visuell geprüft.

## 14.09.2026 – Aktuelle Kundenkarte beim Speichern aktualisieren

- „Beim Kunden speichern“ sendet die ID der geladenen bzw. erstmals gespeicherten Karte. Bearbeiten der Standorttabelle, erneutes Verorten und Umbenennen behalten diese ID; wiederholtes Speichern aktualisiert denselben Kunden-Eintrag. „Neue Karte“ startet ausdrücklich einen zusätzlichen Eintrag. Die Karten-ID wird in der Browseradresse gehalten, damit Neuladen wieder die aktuelle Karte öffnet.
- Der Snapshot-Service ersetzt Name, Rohdaten und PNG transaktional. Kundenzugehörigkeit wird vor dem Rendern und unter Datensatzsperre geprüft; unbekannte/fremde IDs erzeugen keinen Ersatz-Eintrag. Bei einem Datenbankfehler bleibt die bisherige Karte einschließlich PNG erhalten und die neue Bilddatei wird entfernt. Nach Commit wird das alte Bild aufgeräumt. Erstellungsdatum/-benutzer bleiben erhalten; der bestehende Audit-Eintrag protokolliert den speichernden Benutzer.
- Lead- und Angebotszuordnungen bleiben bestehen und verwenden bei späterer Ausgabe die aktualisierte Karte. Bereits erzeugte PDF-Dateien werden nicht umgeschrieben. Automatische Änderungen durch spätere Kundenstammdatenänderungen erfolgen weiterhin nicht.
- Noch nicht gespeicherte Änderungen werden beim direkten PDF-Export aus den aktuellen verorteten Zeilen ausgegeben; die gespeicherte ID darf dafür erst nach erfolgreichem Speichern wieder verwendet werden. Keine neue Migration. Controller, Snapshot-Service, Tool-View und `address-map.js?v=5` gemeinsam bereitstellen.
- Tests: Aktualisieren ohne zusätzlichen Datensatz, Umbenennen/Rohdaten, Bildaustausch und SQL-Rollback, Kundenabgrenzung, erhaltene Zuordnungen sowie Browserabläufe für wiederholtes Speichern, Bearbeiten/Verorten, PDF vor dem Speichern, Neuladen und ausdrücklich neue Karte.

## 14.09.2026 – Kundenkarten einem Lead zuordnen

- Kunde → Dokumente → Adresskarten: „Lead zuordnen“ bietet die noch nicht verknüpften, nicht gelöschten Leads desselben Kunden an. Im Lead unter Dokumente lassen sich Kundenkarten ebenfalls auswählen, öffnen, als PDF exportieren und aus dem Lead entfernen. Der Dokumentenzähler berücksichtigt zugeordnete Karten.
- Neue Migration `320_lead_address_maps.sql` nach Migration 319 ausführen. Neue Controller/Service/Views und deklarative Routen; Anzeigen erfordert `customers.view`, Zuordnen/Entfernen zusätzlich `customers.edit` und CSRF. Kundenzugehörigkeit und Löschstatus werden serverseitig geprüft, doppelte Zuordnungen verhindert und Änderungen protokolliert.
- Zuordnung und Kartenlöschung sperren denselben Kartendatensatz. Auch Lead-Verwendungen verhindern die Löschung im Kundenstamm. Entfernen einer Zuordnung erhält Bild und Rohdaten; andere Leads und Angebote bleiben unverändert. Kein automatischer Anhang im Leadbericht-PDF.
- Regressionen prüfen Kundenabgrenzung, gelöschte/fehlende Leads, wiederholte Zuordnung, fehlende Bilddatei mit Rollback, Lese-/Bearbeitungsansicht, Erhalt anderer Verwendungen sowie Löschschutz. Browserprüfung für Pflichtauswahl, Zuordnen/Entfernen per POST, PDF-Aktion und Leserechte.

## 14.09.2026 – Adresskarte im Kundenstamm löschen

- Kunde → Dokumente → Adresskarten enthält je Karte „Karte löschen“ für Benutzer mit `customers.edit`. Die Bestätigung benennt die dauerhafte Löschung einschließlich Rohdatentabelle. CSRF-geschützter POST mit Karten- und Kunden-ID; anschließend Rückkehr zum Dokumentenreiter mit Ergebnis-/Fehlermeldung.
- Nur unzugeordnete Karten werden gelöscht. Bestehende Angebotsverwendungen sperren die Löschung mit Hinweis auf Angebot → Dokumente. Kundenzugehörigkeit wird serverseitig geprüft. Löschung und Angebotszuordnung sperren denselben Kartendatensatz, damit eine gleichzeitige Zuordnung nicht verwaisen kann.
- PNG wird vor dem Datenbank-Delete innerhalb des privaten Ordners temporär umbenannt, bei Datenbankfehler zurückbenannt und nach erfolgreichem Commit entfernt. Rohdaten verschwinden mit dem Karten-Datensatz; Löschung wird protokolliert. Kein Eingriff in produktive Karten durch diesen Arbeitsschritt.
- Regressionen: fremder Kunde, verwendete Karte, erfolgreiche Löschung von Daten und PNG, Rücknahme bei simuliertem Datenbankfehler sowie Bestätigen/Abbrechen im Browser und fehlender Löschbutton bei Leseberechtigung. Keine neue Migration.

## 14.09.2026 – Karten-PDF mit Kundenname und bearbeitbarer Rohdatentabelle

- Auch der direkte Export einer noch nicht gespeicherten oder umbenannten Karte übergibt die gewählte Kunden-ID; der PDF-Kontext lädt den Namen aus den Kundenstammdaten. Gespeicherte Karten verwenden weiterhin ihre gespeicherte Kundenzuordnung. Ohne Kundenwahl wird kein Kundenname ergänzt.
- Karten speichern zusätzlich die ursprüngliche Eingabetabelle (einschließlich zusätzlicher Spalten und Schreibweisen) mit Standardland. `rows_json` enthält dafür ein versioniertes Objekt aus `version`, `rows` und `source`; vorhandene reine Zeilenlisten bleiben lesbar und erhalten beim Laden eine rekonstruierte TSV-Tabelle. Keine neue Migration erforderlich. Aus Kundenadressen erstellte Karten erhalten ebenfalls eine bearbeitbare Tabelle des gespeicherten Standes.
- Laden setzt Datenquelle auf Liste, stellt Rohdaten und Länder-Vorgabe wieder her und zeigt den gespeicherten Kartenstand an. Nach Tabellenänderungen werden Speichern/PDF bis zur erneuten Verortung gesperrt; der Server prüft zusätzlich die Übereinstimmung zwischen Rohdaten und Kartenzeilen. Erneutes Speichern erzeugt einen neuen Stand; bestehende Angebotszuordnungen bleiben erhalten.
- Zusammen bereitstellen: `AddressMapSnapshotService`, `AddressMapController`, Karten-JavaScript und Tool-View (`address-map.js?v=4`). Der aktualisierte Snapshot-Service muss auch für Angebots-PDFs bereitstehen, damit das neue Datenformat gelesen wird. Tests decken direkte/gespeicherte Kundenzuordnung, Rohdaten-Rundlauf, ältere Karten, veraltete Tabellen, Laden/Bearbeiten/erneutes Speichern und den tatsächlichen Kundenandruck in mPDF ab.

## 14.09.2026 – Gespeicherte Karten im Dokumentenreiter des Kunden

- Ursache live nachvollzogen: Karten waren beim Kunden gespeichert und im Tool auswählbar, fehlten aber im Dokumentenreiter und dessen Zähler. Die Kundenansicht lädt nun die vorhandenen Karten über `AddressMapSnapshotService` und zeigt sie unter Dokumente mit Speicherzeit, „Karte öffnen“ und CSRF-geschütztem „PDF“-Export an. Bestehende gespeicherte Karten erscheinen ohne erneutes Speichern.
- Der Dokumentenzähler enthält Kartenstände; der Leerhinweis für Anschreiben/Uploads behauptet nicht mehr, es gebe gar keine Dokumente. Nach dem Speichern/Laden bietet das Kartentool einen direkten Link zum Dokumentenreiter des richtigen Kunden in einem neuen Fenster.
- Bereitstellung: `CustomerShowService`, Kundenansicht samt neuer Partial-View `customers/address-maps.php`, Karten-JavaScript und Tool-View (`address-map.js?v=3`). Keine zusätzliche Migration. Regressionen sichern Kundenabgrenzung, sichtbare gespeicherte Karten, PDF-Aktion mit CSRF, Dokumentenzähler und Speicherbestätigung. Keine produktiven Stammdaten verändert und keine Karten erneut gespeichert.

## 14.09.2026 – Kompaktere Standortliste im Karten-PDF

- Vertikale Zellabstände der Standortliste von 2 mm auf 0,75 mm reduziert, Zeilenhöhe auf 1,15 gesetzt. Schriftgröße 9 pt und horizontale Abstände bleiben erhalten. Gilt für den direkten Kartenexport und die Kartenanlage im Angebots-PDF.
- Regression prüft die tatsächliche Tabellenhöhe in mPDF; mehrseitiges PDF-Prüfmuster visuell kontrolliert. Bereitstellung: `app/Views/tools/address-map-pdf.php` aktualisieren; keine zusätzliche Migration.

## 14.09.2026 – Adresskarten: Standortnamen, PDF und Verwendung im Angebot

- Optionaler Spaltenkopf „Name des Standortes“ (auch Standortname/Standort) wird unabhängig von der Spaltenreihenfolge erkannt. Standortbezeichnungen bleiben in Popups, Ergebnisliste, Speicherung und PDF erhalten; der ausdrücklich benannte Standort hat Vorrang vor einer zusätzlichen allgemeinen Name-/Firma-Spalte.
- „PDF“ erstellt eine Übersicht mit nummerierten Kartenpunkten und Standortliste auf dem zentralen Angebotsbriefpapier des Standardunternehmens. Schrift und Seitenränder kommen aus den PDF-Einstellungen. Fehlendes Briefpapier wird ausdrücklich gemeldet. Die Karte verwendet alle ermittelten Einträge, unabhängig von Anzeigefiltern; nicht verortete Zeilen bleiben in der Liste gekennzeichnet. Mehrseitige Listen wiederholen Tabellenkopf und Briefpapier.
- Statisches Kartenbild aus der bestehenden Kachelquelle mit GD, begrenztem Bildausschnitt und vorhandener Kachelablage. Unvollständig geladene Karten werden nicht als erfolgreiche Exporte gespeichert. Bilddaten gehen über mPDF-Bildvariablen ein, damit echte, größere Kartenbilder nicht das PCRE-HTML-Limit überschreiten. Kein Bildschirmfoto und keine Übermittlung von Standortnamen an Kartendienste.
- „Beim Kunden speichern“, Kundenauswahl auch bei Excel-Listen, Auswahl/Laden gespeicherter Karten und direkter Einstieg aus dem Adressreiter des Kunden. Neue Speicherung erzeugt einen unveränderlichen Stand aus Adresszeilen und PNG; keine Änderung an Kundenstammdaten. Migration `319_customer_address_maps.sql`; private Bildablage `storage/customer_address_maps`.
- Unter Angebot → Dokumente können Karten des Angebotskunden ausgewählt und wieder entfernt werden. Die normale PDF-Erzeugung einschließlich Mail-Anhang übernimmt diese als zusätzliche Seiten mit dem Briefpapier des anbietenden Unternehmens. Bestehende Angebotssperren bleiben wirksam; kundenfremde Zuordnung wird abgewiesen. Angebote referenzieren den ausgewählten Kartenstand und benötigen für dessen Ausgabe keinen externen Kartenabruf.
- Lesen/Export: `customers.view`; Speichern: `customers.edit`; Angebotszuordnung: `offers.edit` plus `customers.view`, jeweils mit CSRF bei POST. Benannte Controller, Services, Views und deklarative Routen; keine Erweiterung des Frontcontrollers.
- Geprüft: Parser/Umlaute, Kundenabgrenzung, unveränderte Adress-Snapshots, Angebotssperren, Zuordnung/Entfernung, reale Marker-Pixel, fehlende Kacheln, echte mPDF-Ausgabe mit wiederholtem Prüfbriefpapier und echten OSM-Kacheln, Browserablauf mit Speichern/Laden/Download/Fehleranzeige, Desktop/Mobil und bestehende Angebots-PDF-/Architekturregressionen. Keine produktive Bereitstellung durch diesen Arbeitsschritt.

## 14.09.2026 – Adresskarte: unsichtbare Punkte korrigiert

- Live nachvollzogen: 17 erfolgreich verortete Einträge, aber eine 0 Pixel breite Marker-Zeichenfläche. Die globale Responsive-Regel `canvas { max-width:100% }` aus `admin-pro.css` begrenzte den Canvas auf die intrinsisch 0 Pixel breite Leaflet-Zeichenebene.
- Eine auf die Adresskarte begrenzte CSS-Ausnahme lässt Canvas-/SVG-Renderer ihre von Leaflet berechneten Abmessungen behalten. Kein Eingriff in Kundendaten, PLZ-Zuordnung oder globale Responsive-Regeln. Die View lädt `address-map.css?v=2`.
- Browserregression lädt jetzt auch die echten Admin-Styles, reproduziert den Fehler vor der Änderung und prüft anschließend Breite und tatsächlich gezeichnete Pixel beider Testorte bei Desktop-/Mobilansicht sowie Filter und Popups. Bereitstellung: CSS und View gemeinsam aktualisieren; keine Migration. Noch keine produktive Bereitstellung durch diesen Arbeitsschritt.

## 14.09.2026 – Neues Tool „Adresskarte“

- Unter Tools → Adresskarte (`/admin/tools/address-map`) lassen sich alle Adressen eines Kunden oder bis zu 10.000 aus Excel eingefügte Zeilen gemeinsam darstellen. Enthalten sind Hauptadresse, Niederlassungen, Lade-/Zustelladressen und sonstige Adressarten. Keine Begrenzung auf die 60 Treffer der bisherigen Routensuche.
- Excel-TSV, Semikolon-/Komma-Listen und einfache PLZ-Ort-Zeilen; mit Kopfzeile beliebige Spaltenreihenfolge für PLZ, Ort, Land, Name und Straße. Ohne Kopfzeile PLZ/Ort/Land oder Land/PLZ/Ort. Führende Nullen bleiben erhalten. Das Land jeder Zeile hat Vorrang; fehlende Land-Werte verwenden das wählbare Standardland Österreich. Unbekannte Länder und unvollständige Zeilen bleiben als Prüfbedarf sichtbar.
- Lokale GeoNames-PLZ-/Ortsdaten statt Einzel-Geocoding jeder Adresse: einmaliger HTTPS-Download je Land nach `storage/cache/address-map`, Dateisperre, atomare Übernahme, Größen-/Formatprüfung und Wiederverwendung. Es werden nur Ländercodes, keine Kunden-/Adresslisten an GeoNames übermittelt. Länder ohne verfügbare Daten bleiben sichtbar. Keine Hauskoordinaten: Karte, Popup und Ergebnisliste kennzeichnen jede Verortung als ungefähre PLZ-/Ortsposition. GB/CA/NL verwenden die in den Standarddaten verfügbaren PLZ-Bezirke.
- Leaflet aus lokalen Assets und bestehende Kartenkachel-Einstellung `intermodal_tile_url`. Länder werden einzeln mit Fortschritt verarbeitet; Stoppen beendet nach dem laufenden Land. Filter für Land und Ergebnis, 100 Tabellenzeilen je Seite, Zoom auf Eintrag/alle Punkte. Identische Positionen haben einen gemeinsamen Marker mit allen Einträgen im Popup. Ortskonflikte und Mehrdeutigkeit werden nicht stillschweigend als Treffer behandelt.
- Neue deklarative Routen mit `customers.view`, CSRF für beide POST-Aktionen, getrennte Controller/Services/Views/Assets. Keine neue Datenbankmigration, kein Speichern oder Ändern von Kundenstammdaten. Regressionen für Parser/Länder, Kundenabgrenzung, 75 zusätzliche Adressen, PLZ-Matching, Maus-/Popup-/Filterablauf und Mobilansicht; echter AT-Download und Cache mit öffentlichen Ortsdaten geprüft. Keine produktive Bereitstellung durch diesen Arbeitsschritt.

## 14.09.2026 – Portal-Kundensuche wie in der Angebotsanlage

- Die Portalanlage verwendet die Gestaltung der Angebots-Livesuche: Suchsymbol, Treffer-Dropdown mit Firmenname, Kundennummer/PLZ/Ort und gegebenenfalls Adressprüfhinweis sowie Auswahlkarte mit Stammdatenlink in neuem Fenster und Entfernen-Aktion. Pfeiltasten/Enter, Escape, Mausauswahl, Lade-/Leer-/Fehlerzustände und Löschen einer veralteten Zuordnung beim Weitertippen sind unterstützt. Das Dropdown ist am Eingabefeld verankert und überlagert dessen Klickfläche nicht.
- `CustomerLiveSearchService` übernimmt die bisherige Unternehmensabfrage aus `OfferLookupService`; Angebote und Portale verwenden damit dieselben Suchfelder, kombinierten Suchbegriffe, Sortierung und maximal 20 Treffer. Beim Fokussieren sind auch ohne Suchtext Vorschläge verfügbar. Archivierte Unternehmen werden nicht neu vorgeschlagen; eine bestehende Zuordnung bleibt beim Bearbeiten sichtbar. Die jeweiligen Endpunkte behalten ihre bisherigen Berechtigungen.
- Gemeinsame Gestaltung aus `offer-create-livesearch.css`, Portal-Anbindung in `tender-portals.js?v=2` und ergänzende Positionierung in `tender-portals.css`. Regressionen prüfen echte PHP-Suchergebnisse aus isolierten Testdaten, Pflichtauswahl/Kunden-ID, Maus/Tastatur, Metadaten, Umlaute, kombinierte Suche, archivierte Kunden und Desktop/Mobil. Keine Migration und keine produktive Bereitstellung durch diesen Arbeitsschritt.

## 11.09.2026 – Kundenauswahl in der Portalliste anklickbar

- Live nachvollzogen: Die Suche liefert Treffer, der Hinweis „Kunden auswählen.“ überlagert jedoch deren Klickfläche. Ursache waren vier sichtbare Elemente innerhalb des dreizeiligen gemeinsamen Formular-Subgrids. Treffer und Status stehen jetzt zusammen im dritten Rasterelement; Labels und Eingabefelder bleiben bündig.
- Browserregression prüft die tatsächliche Klickfläche, die Position des Hinweises unter den Treffern und die Übernahme der Kunden-ID per Maus und Tastatur bei Desktop-/Mobilansicht. Vor der Korrektur fehlgeschlagen, danach erfolgreich. Service- und Syntaxprüfung ebenfalls erfolgreich.
- Bereitstellung: `app/Views/tenders/portals/index.php` aktualisieren; keine Migration oder Skriptänderung erforderlich. Eine bereits geöffnete Portalseite nach Bereitstellung neu laden, vorher ungespeicherte Eingaben sichern. Keine produktiven Portaldaten durch die Prüfung verändert.

## 11.09.2026 – Ausschreibungsportale, Ansprechpartner-Aktion und Intermodal-PDF

- Neue Portalliste unter `/admin/tenders/portals`, im Ausschreibungsmenü und -Cockpit verlinkt: Kunde mit Livesuche und Stammdatenlink, Portal-Link in neuem Fenster, Benutzername, verschlüsseltes Passwort, zuständiger Benutzer, Aktivstatus und optionales Login-Intervall. Eigenständiger Controller und Services; Migration `318_tender_portals.sql`. Bestehende ausschreibungsspezifische Portalzugänge werden nicht verändert oder automatisch kopiert.
- Neue Login-Erinnerungen per E-Mail und im persönlichen Dashboard. Ein Versand je Termin; Dashboard-Hinweis bleibt bis „Login durchgeführt“ bestehen. Die Bestätigung setzt den nächsten Termin anhand des Intervalls ab heute. Geschützter Cron `/cron/tender-portal-reminders`, Datenbank-Lease gegen parallelen Versand, eine Stunde Pause nach Mailfehlern. Neue Benutzerpräferenz `notifications.tender_portal_login`; eine deaktivierte E-Mail-Präferenz lässt die Dashboard-Erinnerung bestehen.
- Zugangsdaten verwenden die vorhandene AES-256-GCM-Verschlüsselung mit expliziter PDO-Verbindung. Passwortanzeige nur per CSRF-geschütztem POST mit `tenders.credentials.reveal`, ohne Cache, mit Audit und zeitlich begrenzter Browseranzeige. Passwörter erscheinen weder im Listen-HTML noch in Erinnerungsmails oder Auditdaten. Bearbeitung mit Revisionsprüfung verhindert unbeabsichtigtes Überschreiben paralleler Änderungen.
- In der Ansprechpartner-Übersicht führt ein grüner Button „Ansprechpartner anlegen“ oberhalb der Liste zum vorhandenen Formular. Die Pflichtanrede bleibt erhalten.
- Intermodal im FTL-Terminalmodus: je Relation eine schematische PDF-Grafik mit vier Stationskreisen und LKW–Lok–LKW. Namen, Straße, Land/Ort stammen aus den gespeicherten Relationen; mehrere Adressen werden als erste Beladestelle/letzte Entladestelle mit Hinweis auf weitere Stopps dargestellt, vollständige Adressdaten stehen weiterhin in der FTL-Relation. Keine Karten- oder Routinganfragen. Lange Einzelwörter umbrechen, ohne Stationsspalten zu verschieben.
- Das gemeinsame Datei-Auswahlfeld berücksichtigt mobil seine Innenabstände in der Gesamtbreite; dadurch ragt der Button nicht mehr über das Formular hinaus.
- Unter Design → PDF-Ausgabe → Intermodal-Icons können LKW und Lok ersetzt werden. Vor-/Nachlauf teilen das LKW-Symbol. Vorhandener SVG-sicherer Upload bis 1 MB, Standardsymbole lokal gebündelt, proportionale Größenbegrenzung; ungültige/fehlende Dateien fallen im PDF auf Standardsymbole zurück. Berechtigung `settings.design`; Standardsymbole können zum Wiederherstellen heruntergeladen und erneut hochgeladen werden.
- Regressionen für Speicherung, Verschlüsselung, Pflichtfelder, konkurrierende Änderungen, Erinnerungszyklen/Leases/Retry/Benutzerpräferenzen, Ansprechpartner-Aktion, Icon-Upload und tatsächliche mPDF-Ausgabe. Lokale Implementierung; keine produktive Migration, Bereitstellung, echten Logins oder E-Mail-Versendungen durch diesen Arbeitsschritt.

## 11.09.2026 – Anrede bei neuer Ansprechpartner-Anlage verpflichtend

- Die separate Ansprechpartner-Anlage aus einem Angebot verlangt nun eine Anrede im Formular und serverseitig in `OfferCustomerContactCreateService`. Leerwerte, unbekannte Werte und nicht skalare Eingaben werden vor dem INSERT abgewiesen; zulässig sind die angebotenen Werte Frau, Herr und Divers. Der bestehende Controller zeigt den Validierungsfehler mit HTTP 422 und erhält die Formulareingaben.
- Auch nach Übernahme einer Signatur bleibt die Anrede Pflicht. Die Texterkennung in der Angebotsanlage und allgemeinen Ansprechpartner-Anlage zeigt bei fehlender Anrede einen Hinweis zur manuellen Auswahl. Ohne erkannte Anrede wird eine vorhandene Auswahl nicht überschrieben. Die allgemeine Ansprechpartner-Anlage prüfte die Pflichtangabe bereits serverseitig.
- Service, beide Ansprechpartner-Views und `offer-contact-signature-parser.js?v=2` gemeinsam bereitstellen. Keine Migration, neue Route oder Änderung bestehender Kontakte. Regressionen prüfen abgewiesene Eingaben ohne Datenänderung, zulässige Anreden sowie Pflichtprüfung nach Texterkennung und Erhalt einer manuellen Auswahl im Browser. Keine produktive Bereitstellung in diesem Arbeitsschritt.

## 11.09.2026 – Intermodal: vollständige FTL-Maske, nur Terminalauswahl

- Ersetzt die zuvor entwickelte eigene Intermodal-Eingabemaske. Die Darstellung und Bedienung werden jetzt direkt aus `SpotPriceRequestRenderer::ftlFormHtml()` / `formScript()` übernommen. Absender/Empfänger, mehrere Adressen, weitere FTL-Relationen, Anzahl, Trailer, Beladung, Beschreibung, Preis und Zusatzoptionen entsprechen vollständig FTL. Einziger sichtbarer Zusatz: Start- und Zielterminal je Relation.
- `IntermodalQuickEntryService` lädt ausschließlich aktive Terminalstammdaten. Keine Bahnverbindung erforderlich, keine Prüfung von Streckenverläufen oder Terminalkoordinaten, keine Geocodierung beim Speichern. Karten- und Bahnverbindungsfelder werden nicht mehr geladen. Die gemeinsame FTL-Kundenadressauswahl nutzt den serverseitig ermittelten Angebotskunden und den bestehenden berechtigten Endpunkt.
- Speichert sämtliche Relationen unter `data_json.intermodal.ftl_relations` mit `entry_mode=ftl_terminals` und Terminalnamen/-adressen als Snapshot. Bestehende Daten werden beim Öffnen vorbelegt; historische Karten-/Schienenwerte bleiben gespeichert, werden im vereinfachten Ablauf jedoch nicht verwendet. FTL-Preise und ausgewählte Terminals erscheinen im PDF und Text, ohne Kartenberechnung. Gleiche/fehlende/ungültige Terminals werden verständlich abgewiesen; bestehende archivierte Zuordnungen bleiben speicherbar.
- Keine Migration, zusätzliche Berechtigung oder neue externe Quelle. PHP-Test mit ausschließlich einer Terminaltabelle belegt die Unabhängigkeit von Bahnverbindungen und Routing. Vergleich prüft identisches FTL-Markup nach Abzug der Terminalerweiterung. Browsertests prüfen mehrere Relationen, zusätzliche Adressen, Terminalwahl, Summen, Speichern sowie Desktop-/Mobilansicht. Bestehende FTL-/Preisanfrage- und Architekturtests bleiben erfolgreich.

## 11.09.2026 – Intermodal als FTL-Ladung mit Bahnabschnitt

- Der wiederholbare Intermodal-Baustein bildet eine FTL-Relation ab: Anzahl, Trailer, Beladungsart einschließlich Freitext, Ladungsbeschreibung, Positionspreis, Leistungszeitraum, Regellaufzeit und ADR/B2C/Aviso/Lademitteltausch. Abhol- und Zustellstellen ergänzen die bestehenden Kundenadressübernahmen; je Seite können bis zu 20 weitere Adressen ergänzt, sortiert und entfernt werden. Weitere eigenständige Relationen werden als zusätzliche Bausteine angelegt.
- Start-/Zielterminal und automatische Wahl einer eindeutigen Bahnverbindung bleiben die Ergänzung zur FTL-Struktur. Feste Zwischenstationen, gespeicherte Schienenverläufe und der PDF-Kartenschalter bleiben erhalten. Zusätzliche Straßenadressen werden in ihrer Reihenfolge vor bzw. nach dem Bahnabschnitt verortet; übermittelte Koordinaten werden ignoriert und unveränderte Geocodierungen wiederverwendet.
- `IntermodalFtlService` verwendet die vorhandene FTL-Normalisierung und Preisberechnung aus `OfferFreightSpotService`. Der bestehende FTL-PDF-/Text-Renderer gibt Abhol-/Zustellstellen, Trailer, Beladung, Optionen und Anzahl × Positionspreis aus; anschließend folgen Terminals/Bahnverlauf und optional die Karte. Einzel- und Gesamtpreis sind getrennt schaltbar. Währung für Intermodal im Format „€ 1.250,50“; FTL-Anzahlspalte gegen Wortumbruch verbreitert.
- Neue Felder werden nur beim regulären Speichern in `data_json.intermodal.ftl` bzw. `additional_stops` übernommen. Keine Datenmigration, kein automatisches Umschreiben bestehender Angebote und kein neuer HTTP-Pfad. Vorhandene Intermodal-Fassungen behalten bis zum Speichern ihre bisherigen Inhalte und PDF-Ausgabe. Fehler beim Speichern erhalten die erfassten FTL-Daten.
- Formular/FTL-Teilviews und `intermodal-form.js?v=4`, `IntermodalFtlService`, Block-/Map-/Renderer-Services, Editorregister und FTL-PDF-Renderer gemeinsam ausliefern. PHP- und Browsertests prüfen Preis/Optionen, zusätzliche Adressen, Reihenfolge, Geocodierung, alte Streckenfassungen, Kartenschalter und getrennte Preisausgabe. Desktop-/Mobilraster und ein erzeugtes mPDF-Beispiel wurden visuell geprüft.

## 11.09.2026 – Intermodal-Verbindung über Start- und Zielterminal

- Der Angebotsbaustein bietet alphabetisch sortierte Start- und Zielterminals aus den verwendbaren Bahnverbindungen an. Ein eindeutiges Terminalpaar wählt die Verbindung sofort automatisch; nur bei mehreren passenden Verläufen erscheint die zusätzliche Streckenauswahl. Die vollständige Terminalfolge bleibt sichtbar. Kein externer Routingaufruf oder Speichern bei der Auswahl.
- `IntermodalConnectionSelectionService` löst das Terminalpaar auch serverseitig auf. Fehlende Verbindungen, falsche Fahrtrichtung, nicht passende Verbindungs-IDs und ungeklärte Mehrdeutigkeit werden abgewiesen. Nur die bereits vorhandenen, aktiven und verwendbaren Katalogverbindungen stehen für neue Zuordnungen zur Verfügung.
- Die gespeicherte Angebotsfassung bleibt als eigene Auswahl erhalten, auch nach Archivierung oder Katalogänderung. Bestehende Alt-Terminalpaare ohne gespeicherte Bahngeometrie können weiterhin beibehalten werden. Eine aktuelle Streckenfassung wird wie bisher nur ausdrücklich übernommen. Keine Angebotsdaten oder Terminalstammdaten automatisch geändert.
- Service, `IntermodalBlockService`, Formularview und `intermodal-form.js?v=3` gemeinsam ausliefern. Keine Migration oder neue Berechtigung. PHP-Regressionen für eindeutige/mehrdeutige/fehlende Verbindungen, Fahrtrichtung und gespeicherte Fassungen; Browsertests für automatische Wahl, Alternativen, Pflichtfelder, Adressübernahme, Speichern sowie Desktop-/Mobilraster.

## 11.09.2026 – Kundenadressen als Intermodal-Start und -Ziel übernehmen

- Bei Vorlauf/Ladestelle und Nachlauf/Abladeort jeweils Kundenadressauswahl mit „Als Start übernehmen“ bzw. „Als Ziel übernehmen“. Die bestehende Stammdatenabfrage liefert Haupt- und Zusatzadressen ausschließlich zum serverseitig ermittelten Angebotskunden (bestehendes Limit: 60 Adressen).
- Übernahme befüllt Firma, Straße, PLZ, Ort und Land nur für die jeweilige Station. Sie löst keinen Submit aus; Änderungen werden erst durch die vorhandenen Speicheraktionen persistiert. Eigene Hinweise, Gegenstation, Terminalfolge und Kartenschalter bleiben erhalten. Landänderungen lösen die üblichen Formularereignisse aus; ein in Stammdaten vorhandener, im Dropdown fehlender Ländercode bleibt erhalten.
- Keine Auswahl löst automatisch eine Übernahme aus. Ohne verfügbare Adressen sind Auswahl und Button deaktiviert. JSON-Daten enthalten nur die fünf benötigten Adressfelder und werden HTML-sicher ausgegeben. Keine neue Route, Berechtigung, Datenmigration oder Stammdatenänderung. Verortung geänderter Adressen erfolgt über den bestehenden Speicherablauf.
- `OfferController`, `IntermodalRenderer`, beide Views und `intermodal-form.js?v=2` gemeinsam bereitstellen. Regressionen für Kundenabgrenzung, Haupt-/Niederlassungs-/Ladeadressen, leere Auswahl, Umlaute/HTML-Zeichen, führende PLZ-Nullen, getrennte Start-/Zielübernahme, Erhalt eigener Hinweise und Speichern. Desktop-/Mobilprüfung über bestehende Layout-Fixtures.
- Nach Neuladen live in Angebot 486 / Baustein 7340 bestätigt: beide Buttons vorhanden und aktiv, jeweils eine Kundenadresse auswählbar. Keine Adressübernahme oder Speicherung am produktiven Angebot ausgeführt.

## 11.09.2026 – Bahnverbindungen aus Abschnitten erstellen

- Neue Sammelaktion „Alle Bahnverbindungen erstellen“ unter Einstellungen → Intermodal → Bahnverbindungen. `IntermodalConnectionGenerationService` bildet alle gerichteten, schleifenfreien Streckenfolgen aus aktiven funktionalen/geprüften Abschnitten, einschließlich direkter Verbindungen und alternativer Abschnittsfolgen. Bestehende Terminalfreigaben, vollständige Geometrien, 3-km-Terminaltoleranz, 250-m-Gleisanschluss und maximal 30 Abschnitte gelten unverändert. Keine automatisch erfundenen Gegenrichtungen oder externen Routingaufrufe.
- Vorhandene Folgen werden anhand ihrer geordneten Abschnitts-IDs erkannt; Namen, Status, Revisionen und bewusst inaktive Verbindungen bleiben erhalten. Neue Verbindungen sind aktiv, mit Terminalfolge benannt und dem ausführenden Benutzer zugeordnet. Bestehende Angebots-Snapshots werden nicht verändert.
- Gesamter Lauf transaktional; unter MySQL serialisiert ein DB-bezogener Advisory-Lock parallele Generierungen, zusätzlich werden Katalogzeilen während der Ableitung gesperrt. Maximal 10.000 Pfade, 50.000 Suchschritte oder zehn Sekunden Planung; bei Überschreitung verständlicher Abbruch ohne Teilanlage. Ergebnis als einmalige Sessionmeldung und Audit-Ereignis, getrennte Meldung für nicht anschließende Gleisübergänge. Vorhandene Berechtigung `offers.templates` und CSRF-Prüfung decken die POST-Aktion ab.
- Live am 11.09.2026 über die vorhandene Verwaltung **11 aktive Verbindungen angelegt**. Sechs funktionale gerichtete Abschnitte ergeben topologisch 15 Folgen; vier Folgen über Wien → Wola → Poznań wurden wegen eines vom Server bestätigten Gleisabstands über 250 m in Wola nicht angelegt. Die einzeln nutzbare Verbindung Wola → Poznań ist aktiv. Abschnitt 1 heißt „Wels <> Werndorf“, seine geprüften Formularwerte sind jedoch Abgang Werndorf, Ziel Wels; diese tatsächliche Richtung wurde verwendet. Keine Abschnittsgeometrie oder Freigabe geändert.
- Sammelfunktion nur lokal implementiert, noch nicht bereitgestellt. Service, Settings-Controller und Settings-View gemeinsam ausliefern; keine Migration. Regressionen für Ketten, alternative Wege, Schleifen, Fahrtrichtung, Gleislücken, inaktive Daten, Unicode, Wiederholung, vollständigen Rollback und Größenbegrenzung sowie die Live-Netztopologie.

## 11.09.2026 – Design der Angebotsbaustein-Bearbeitung

- Gemeinsamen Formularrahmen auf globale Sections und Akkordeons umgestellt: Angebotskontext, Rückweg zur Übersicht, separate Vorlagenaktion, Position und Textbereiche sowie einklappbare Zusatzfunktionen. Keine äußere Karte um das gesamte Formular. Vorhandene Speicheraktionen, Formularfelder und Bearbeitungsstatus bleiben erhalten.
- Intermodal-Editor in Bahnverbindung, Vorlauf, Terminalpaar, Nachlauf und Karte/PDF-Ausgabe gegliedert. Firma/Straße sowie PLZ/Ort/Land bilden vollständige Zeilen. Felder erhalten eindeutige Labels; lange Struktur- und Terminalangaben brechen um. Bestehende Adresssuche, gespeicherte Verbindung, explizite Aktualisierung und Kartenschalter bleiben erhalten.
- Wiederverwendbares `wc-form-grid` im zentralen Design-System und auf der Design-Musterseite ergänzt. Speicherleiste ohne dekorative Unschärfe/Verlauf. CSS-Cache-Busting erfolgt bereits über `Layout::staticAssetVersion()` anhand der Dateiänderung.
- Bereitstellung: beide geänderten Views `offers/block-edit.php` und `intermodal/form.php`, zentrale CSS-Datei und Design-Musterseite gemeinsam ausliefern. Keine Migration, neue Berechtigung oder Änderung gespeicherter Angebote erforderlich.
- Regression: gerenderter vollständiger Formularrahmen mit Intermodal-, Text- und Leerzustand; lange Labels, Desktop/Tablet/Mobil, Feldzuordnung und übermittelte Speicheraktion. Bestehender Intermodal-Browsertest prüft weiterhin Suche, Verbindungsauswahl und Speichern. Die produktive Seite konnte mangels verfügbarer Browserverbindung nicht direkt geprüft werden; die Layoutprüfung erfolgt anhand lokaler Testdaten.

## 10.09.2026 – Werndorf–Batajnica als vollständige lokale Vorlage

- Neue Vorlage `werndorf_batajnica_terminals` für die tatsächlich hinterlegten Terminals **Werndorf 46.9378000 / 15.4683000** und **Batajnica 44.8890528 / 20.2762483**. Die bisherige Belgrad-Vorlage enthält drei Lücken von rund 82, 227 und 88 km und ist für diese Verbindung keine vollständige Grundlage.
- Durchgehender Gleispfad aus sechs regionalen OSM-Abfragen über das slowenische und kroatische Netz nach Serbien, 6.228 Punkte, rund 610,6 km. Jede Verbindung zwischen benachbarten Punkten wurde anhand gemeinsamer OSM-Knoten geprüft. Keine künstliche Verdichtung von Lücken oder geraden Terminalzubringer. Terminalabstände rund 68 m / 41 m. Beide Richtungen werden lokal ermittelt, auch bei noch gültigem Overpass-Fehlercache.
- `app/data/intermodal-werndorf-batajnica.sources.json` dokumentiert Terminalpositionen, Abfragen, Antwortprüfsummen und Node-/Way-IDs. Der Verlauf bleibt ein ungeprüfter Netzvorschlag; die tatsächliche betriebliche Zugführung muss fachlich bestätigt werden. Ein ratenbegrenzter Teilabruf wurde nach Wartezeit erfolgreich wiederholt; zur Laufzeit benötigt die Vorlage keine dieser Abfragen.
- Vorlagen-/Quelldatei gemeinsam bereitstellen. Keine neue Migration, Einstellung, Route oder externe Runtime-URL; keine Änderung von Terminalstammdaten, Abschnittsstatus oder bestehenden Angebotsfassungen. Abschnitt „Werndorf <> Batajnica“ erneut automatisch ermitteln, prüfen und speichern. Vorhandene andere Vorlagen bleiben unverändert.
- Regression `tests/intermodal_werndorf_batajnica_test.php`: beide Richtungen mit echten Terminalpositionen und frischem Providerfehlercache ohne Netzwerkzugriff, vollständige Geometrie, Quellenprüfsumme, Terminalabstände und unveränderte Stammdaten/Statusentscheidungen; auch mit 128 MiB PHP-Speicher geprüft.
- Vorlagensuche beschleunigt: bekannte Terminalanschlüsse werden vor der vollständigen Linienprojektion erkannt; räumlich entfernte Vorlagen anhand einmalig je Request ermittelter Grenzen früh ausgeschlossen. Die 3-km-Toleranz bleibt erhalten, einschließlich Randfällen knapp außerhalb der Vorlagenbegrenzung. Dies hält vorhandene Abfragen beim wachsenden Vorlagenkatalog schnell. `IntermodalMapService.php` mit ausliefern.

## 10.09.2026 – Wola–Poznań mit aktualisierten Terminalpositionen

- Neue lokale Vorlage `wola_poznan_terminals` für **Wola 51.5792461 / 19.0074081 → Poznań 52.3707231 / 16.9818773**. Die während der Bearbeitung vom Benutzer geänderte Poznań-Position wurde erneut aus dem Live-Katalog gelesen und berücksichtigt. Keine Änderung der Terminalstammdaten oder Migration. Die alte Bahnhofsvorlage enthielt Richtung Wola eine rund 166 km lange Platzhalterlücke.
- Vollständiger OSM-Gleispfad mit 2.496 Punkten und rund 207 km; Terminalabstände etwa 38 m / 36 m. Beide Richtungen funktionieren lokal trotz gespeichertem Kartendienstfehler. Die bisherige Wien–Wola-Vorlage wurde um einen durchgehenden 1,93-km-Gleispfad bis zur aktualisierten Wola-Position ergänzt (nun 6.614 Punkte).
- Vorlagen können ihre bekannten Terminalpositionen in `terminal_positions` deklarieren. Bei einer Anfrage für genau diese Position (höchstens 1 m Rundungsabweichung) bleibt der zugehörige tatsächliche Gleisendpunkt erhalten. Dadurch verwenden Wien–Wola und Wola–Poznań denselben Anschluss. Andere oder später geänderte Positionen werden weiterhin normal projiziert; die maximale Gleisentfernung bleibt 3 km. Keine künstlichen Anschlussgeraden.
- Overpass-Abfragen deklarieren nun ausdrücklich höchstens 64 MiB serverseitigen Speicher statt der Standardanforderung von 512 MiB. Regionale Abrufe, die zunächst HTTP 504 lieferten, waren mit begrenzter Ressourcenanforderung erfolgreich (rund 1,0 / 2,2 s); dies ist keine Verfügbarkeitsgarantie. HTTP-200-Antworten mit `remark` werden als unvollständige Providerantwort abgewiesen. Das gemeinsame 10-Sekunden-Budget und die lokalen Antwort-/Speichergrenzen bleiben bestehen.
- `IntermodalMapService.php`, `intermodal-rail-lines.json` und die beiden Quelldateien `intermodal-wola-poznan.sources.json` / `intermodal-wien-wola.sources.json` gemeinsam ausliefern. Abschnitte Wien–Wola und Wola–Poznań neu ermitteln und nach Kontrolle speichern; bestehende Angebotsfassungen werden nicht verändert. Neue Verläufe bleiben ungeprüft.
- Regressionen prüfen beide Fahrtrichtungen mit der neuen Poznań-Position, gemeinsamen Wola-Gleisanschluss, normale Projektion nach einer Positionsänderung, Quellenprüfsummen, Fehlercache sowie Overpass-Ressourcenanforderung, Zeitlimit und abgebrochene Antworten. Quellen und Betriebsdokumentation aktualisiert.
- Zusätzlicher vollständiger Live-Netztest: nach rund 4,6 s ohne Providerfehler, jedoch ohne Pfad beendet. Der bekannte Gleisverlauf entfernt sich bis zu 34,6 km von der Luftlinie und liegt damit teilweise außerhalb des 20-km-Suchkorridors. Die lokale Vorlage löst diese konkrete Verbindung; die generelle Korridorbegrenzung der externen Suche bleibt bestehen.

## 10.09.2026 – Wiencont–Zduńska Wola und Wiener Terminalkorrektur

- Live-Katalog geprüft: `aut_wiencont` führte die Adresse „Hafenstraße 8/10“, jedoch die Position 48.1369980 / 16.3687256 bei Wien Süd. Migration 315 erfasste nur ein anderes bekanntes falsches Koordinatenpaar. Neue Migration **317_intermodal_wiencont_current_position.sql** korrigiert ausschließlich die beobachtete Kombination aus Code, Land, Adresse und Koordinaten auf die Betreiberangabe **48.181337 / 16.467182**. Abweichende manuelle Positionen bleiben erhalten. Betroffene Abschnitte beider Fahrtrichtungen werden ungeprüft, `is_verified=0`, Revision +1; bestehende Angebotsfassungen bleiben unverändert. Wiederholtes Ausführen hat keine weitere Wirkung.
- Neue lokale Vorlage `wien_wola_terminals`: Wiencont/Freudenauer Hafenstraße → hinterlegtes Terminal Zduńska Wola (51.5641139 / 19.0200930), 6.539 tatsächliche OSM-Gleispunkte, rund 510 km. Vollständiger Pfad aus fünf regionalen Gleisabfragen; jede Kante anhand gemeinsamer OSM-Knoten geprüft. Der Wiener Startknoten entspricht dem Endknoten der vorhandenen Wels–Wien-Vorlage. Terminalabstände rund 81 m / 57 m; keine künstlichen Anschlussgeraden.
- `app/data/intermodal-wien-wola.sources.json` dokumentiert Betreiberquelle, Abfragen, Prüfsummen und verwendete Node-/Way-IDs. Die Vorlage ist ein ungeprüfter Netzverlauf, keine Bestätigung einer gefahrenen Güterzugroute. Automatische Ermittlung in beiden Richtungen ohne externe Anfrage, auch bei noch gültigem Fehlercache.
- Migration 317 nach 316 ausführen und Vorlagen-/Quelldatei gemeinsam bereitstellen. Wien–Wola und betroffene Wiener Abschnitte neu ermitteln, kontrollieren und ausdrücklich speichern. Keine neue Route, Einstellung oder externe Runtime-URL.
- Regressionen prüfen die gezielte, wiederholbare Datenkorrektur, Erhalt anderer Terminaldaten/Statusentscheidungen, beide Fahrtrichtungen ohne Kartendienst, gemeinsame Wiener Gleisposition, Quellenprüfsumme und Ablehnung der falschen Wiener Position. Live-Gleisdaten vollständig abgerufen; externe Abfragen waren teilweise von 504/429 betroffen, die fertige lokale Vorlage benötigt sie nicht.

## 10.09.2026 – Duisburg–Wels ohne externe Streckensuche

- Ursache: `duisburg_wels` enthielt zwischen Nürnberg, Regensburg, Passau und Linz drei Platzhalterlücken von rund 88, 110 und 70 km. Der Startpunkt lag am Duisburger Hauptbahnhof statt am produktiv hinterlegten Terminal bei Rheinhausen. Deshalb konnte die lokale Vorlage nicht verwendet werden; die anschließende große Overpass-Abfrage schlug fehl.
- Vorlage auf die tatsächlichen Terminalpositionen **DEU * Duisburg** (51.3912883 / 6.7316708) und **AUT * Wels** (48.1891556 / 14.0743150) ausgerichtet. Neue Duisburger Gleisanbindung und durchgehender Gleispfad Nürnberg–Regensburg–Passau–Wels aus vier regional begrenzten OSM-Abfragen; vorhandener Verlauf Duisburg Hbf–Nürnberg bleibt enthalten. Kein Umweg über Linz. Insgesamt 12.698 Punkte, rund 798 km; keine Geometrielücke über 2 km. Neue Teilpfade anhand gemeinsamer OSM-Knoten geprüft. Quellen, Abfragen, Knoten-/Wegekennungen und Antwortprüfsummen in `app/data/intermodal-duisburg-wels.sources.json`.
- Die Terminalvorlage liegt unter `duisburg_wels_terminals`. Die bisherige Bahnhofsvorlage `duisburg_wels` erhält ebenfalls einen durchgehenden Verlauf, behält jedoch den gemeinsamen Endpunkt Wels Hbf für bestehende Vorlagenkombinationen, etwa Duisburg–Graz.
- Automatische Ermittlung liefert beide Richtungen lokal, auch wenn ein frischer Overpass-Fehler im Cache liegt. Die bestehenden Terminalkoordinaten werden nicht geändert; die Vorschau zeigt die angenäherte Gleisposition. Die Vorlage bleibt ein ungeprüfter Netzverlauf, keine bestätigte Güterzugroute.
- `app/data/intermodal-rail-lines.json` zusammen mit der Quelldatei ausliefern. Keine neue Migration, Einstellung oder externe Runtime-URL. Bestehenden Abschnitt ausdrücklich neu ermitteln und speichern; vorhandene Angebotsfassungen werden nicht automatisch geändert.
- Regression `tests/intermodal_duisburg_wels_test.php` prüft produktive Terminalpositionen, beide Fahrtrichtungen ohne Netzwerkzugriff trotz Fehlercache, Quellenzuordnung, geringe Terminalabstände und unveränderten Abschnittsstatus. Bestehende Geometrie- und Vorschlagstests ebenfalls erfolgreich.

## 10.09.2026 – Schnelle Bahnstreckenermittlung mit angenäherten Gleispositionen

- Terminalpositionen werden auf tatsächliche Gleiskanten projiziert, auch zwischen OSM-Stützpunkten. Einheitliche Grenze 3 km bei Netz-/Router-/Vorlagensuche, Speicherung und Verwendung funktionaler/geprüfter Abschnitte. Originalterminal und Gleisposition samt Koordinaten/Abstand werden getrennt gezeigt; ab 20 m als angenähert. Straßenpositionen und gespeicherte Angebotsfassungen bleiben erhalten. Gerade, verdichtete Terminal-Zubringer entfallen.
- `IntermodalCatalogRouteService` setzt passende aktive funktionale/geprüfte Abschnitte lokal zusammen, auch in Gegenrichtung. Übergänge erfordern passende Terminal-IDs und dieselben Gleisenden (höchstens 1 m Rundungstoleranz); keine Verbindung fremder Gleise durch Koordinatennähe. Lokale Abschnitte, Ketten und Vorlagen kommen vor externen Abfragen.
- Gemeinsames externes Such-/Graphbudget 10 Sekunden; optionaler Router in der Automatik höchstens 4 Sekunden. Browsergrenze 13 Sekunden, sichtbarer Fortschritt und Abbrechen. Erfolgscache 24 Stunden für alle externen Varianten; Fehlercache 120 Sekunden und nicht blockierender Anfragelock verhindern lange wiederholte Abfragen. Schlüssel berücksichtigen Terminalpositionen sowie Router/Profil/Overpass-Konfiguration.
- Hauptnetzabfragen laden Anschlussgleise nahe den Terminals mit. Graph berücksichtigt durchgehend verbundene Parallelgleise; fehlende OSM-Knotenkennungen erzeugen keine Kreuzungsverbindungen. Antwort-, Graph-, CPU- und Speichergrenzen verhindern unbeschränkte Arbeit; PHP-Limits werden nicht erhöht. Unvollständige Daten ergeben weiterhin keine erfundene Bahnlinie.
- Deployment nach Migration 316 ohne neue Migration: beide Katalog-/Vorschlagsservices, RailGeometry, Map-/Routing-/Connection-Service sowie View und `intermodal-settings.js?v=7` gemeinsam ausliefern. Vorschlagscache v2 und Bahncache v7 schließen alte Ergebnisse mit künstlichen Terminal-Zubringern aus. Bereits gespeicherte problematische Abschnitte neu ermitteln; Angebotsfassungen ausdrücklich aktualisieren.
- Regressionen prüfen Gleisprojektion, getrennte Gleise, Umkehr, lokale Abschnittsketten, Annäherung beim Speichern/Verwenden, echte Terminalabstände, Cache/Anfragelock einschließlich parallelem Erfolg und Fehler, übergroße Cache-Dateien, Zeit- und Speichergrenzen sowie Browserabbruch, Koordinatenanzeige und verspätete Antworten. Eine Live-Overpass-Abfrage am 10.09.2026 lieferte die Gleise rund um Wels (662 Elemente) in rund 1,1 Sekunden; dies prüft den Datenabruf, nicht den vollständigen Zuglauf. Öffentliche Kartendienste bleiben bei erstmaliger externer Ermittlung eine Verfügbarkeitsgrenze; lokale Strecken benötigen sie nicht.

## 10.09.2026 – Öffentlicher PDF-Link in der Angebotsannahme-Meldung

- Die Benachrichtigung nach Kundenannahme enthält zusätzlich zum internen Angebotslink einen direkten Angebots-PDF-Link. Er verwendet den vorhandenen Angebots-Token und den öffentlichen Download `/angebot/download`; eine WeConnect-Anmeldung ist nicht erforderlich, auch nach Weiterleitung der Mail.
- Innendienst, Außendienst und die bisher bei Annahme informierten Disponenten erhalten denselben PDF-Link. Empfängerauswahl, Deduplizierung und persönliche Benachrichtigungspräferenzen bleiben erhalten. Der Link steht auf einer eigenen Zeile und wird durch die HTML-Mailvorlage anklickbar ausgegeben.
- Ein deaktivierter öffentlicher Zugang bleibt deaktiviert; ungültige oder fehlende Tokens liefern kein PDF. PDF-Aufrufe erhalten den angenommenen Status und lösen keine weitere Annahmebenachrichtigung aus.
- `OfferPortalNotificationService` und `OfferPortalTokenService` gemeinsam ausliefern. Keine neue Route, Migration, Konfiguration oder externe Runtime-URL. Regressionen prüfen den Ablauf Annahme → kontrollierter Mailtransport → öffentlicher PDF-Download ohne Sitzung, einschließlich externer Kontakte ohne Benutzerkonto, HTML-/Textmail, deaktivierter/ungültiger Links und wiederholter Annahme. Die PDF-Erzeugung ist in diesem Ablauf durch einen kontrollierten Testadapter ersetzt; kein echter Mailversand.

## 10.09.2026 – Einheitliche Dateinamen bei Dokument-Uploads

- `UploadFilename` ersetzt deutsche Umlaute vor der Dateinamenbereinigung: `ä/ö/ü → ae/oe/ue`, `Ä/Ö/Ü → Ae/Oe/Ue`, `ß → ss`, `ẞ → SS`. Auch zerlegte Unicode-Umlaute von macOS werden erkannt. Leerzeichen und ungeeignete Sonderzeichen werden zu Unterstrichen; Pfadangaben werden entfernt. Lange Namen behalten beim Kürzen ihre Dateiendung.
- Gilt für globale Newsletter-Anhänge, Kampagnenanhänge, Kunden-/Angebotsdokumente, Lead-Dokumente, Ausschreibungsdokumente und deren Chatanhänge sowie die betroffenen Mailanhang-Importe. Neue Einträge speichern den bereinigten Dateinamen auch für Downloads. Zufällige Speicherkennungen verhindern Kollisionen durch gleichlautende Namen.
- Globale Newsletter-Anhänge verwenden bei Download und Mailversand den tatsächlichen Dateinamen einschließlich Endung. Die Bezeichnung wird nicht mehr als Dateiname ausgegeben; frei eingegebene Bezeichnungen und Dokumentinhalte behalten ihre Umlaute.
- Keine Migration, zusätzliche PHP-Erweiterung oder externe Verbindung nötig. Neue Klasse und die vier angepassten Dokument-/Newsletter-Services gemeinsam bereitstellen. Bereits gespeicherte Dateien und Datenbanknamen werden nicht umbenannt.
- Regressionen prüfen Groß-/Kleinschreibung, macOS-Unicode, sichere und lange Dateinamen, Namenskollisionen, Upload/Speicherung, Download-/Mailanhangsnamen sowie unveränderte Inhalte und Zuordnungen.

## 10.09.2026 – Verbesserte Ermittlung von Intermodal-Streckenabschnitten

- Neue Aktion **Strecke automatisch ermitteln**: zuerst passende aktive funktionale/geprüfte Abschnitte mit denselben Terminal-IDs (auch in Gegenrichtung), dann vollständige lokale Vorlagen. Der gerade bearbeitete Abschnitt wird bei der Wiederverwendung ausgeschlossen. Neue Vorschläge bleiben ungeprüft.
- Falls lokal kein passender Verlauf vorliegt, versucht `IntermodalRouteProposalService` den Bahn-Router und anschließend die Netzsuche mit gemeinsamem Budget von 16 Sekunden. Einzelne Vergleichsabfragen bleiben möglich (Router 15 s, Netz 8 s). Erfolgreiche externe automatische Vorschläge werden 24 Stunden unter `storage/generated/intermodal-maps/proposals` gespeichert; Schlüssel berücksichtigt Terminalpositionen und Router-Konfiguration. Aktuelle Katalogentscheidungen haben Vorrang vor dem Cache.
- Router-Geometrie bleibt unverändert auf den Gleisen: keine Verschiebung der Enden und keine künstlichen Anschlussgeraden. Maximal 1 km Terminalabstand wird beim Router angefordert und anschließend geprüft; ungültige, fehlende oder nicht endliche Punkte werden abgewiesen. Der Vergleich zeigt Quelle, Länge, Lücken und beide Terminalabstände. Das Laden einer weiteren Vergleichsvariante ersetzt die gewählte Variante erst nach ausdrücklicher Übernahme.
- Netzgraph berücksichtigt mehrere nahe Gleisknoten am Terminal (höchstens 100 m weiter als der nächste Knoten, insgesamt innerhalb 1 km). Damit kann ein isoliertes nächstes Gleis umgangen werden. Durchgangsgleise werden gegenüber Rangier-/Anschlussgleisen bevorzugt; Verbindungen entstehen weiterhin nur über tatsächliche gemeinsame OSM-Knoten. Neue Netzcache-Version schließt frühere Ergebnisse aus.
- Neuer Abschnitt **Einstellungen → Intermodal → Kartendienste**: Overpass-URL, OpenRailwayMap-Overlay-URL, Bahn-Router-URL und -Profil ohne SQL editierbar (`action=services`, `OfferSettingStore::save`, Audit `intermodal.services.saved`). Feld leer = Vorgabe. URL-Prüfung: nur `https://`, Kachel-URL braucht `{z}/{x}/{y}`.
- Overpass-Ausfall wird jetzt als solcher gemeldet: Antwortet der öffentliche Kartendienst mit HTTP 429 (Ratenbegrenzung) / 504 (Überlastung) oder gar nicht, meldet die Oberfläche „Der öffentliche Kartendienst (Overpass) hat die Anfrage abgewiesen … bitte in einigen Minuten erneut versuchen …“ statt fälschlich „kein Verlauf gefunden / Terminalpositionen prüfen“. Neue Einstellung `intermodal_overpass_url` (Vorgabe `https://overpass-api.de/api/interpreter`) – für zuverlässigen Betrieb auf einen Mirror (`overpass.kumi.systems`, `overpass.private.coffee`) oder eine eigene Instanz zeigen lassen. Leere Ergebnisse eines nicht erreichbaren Dienstes werden nicht mehr eine Stunde als „keine Strecke“ gecacht. Bei „Strecke automatisch ermitteln“ ohne konfigurierten Bahn-Router entfällt der irreführende Zusatz „Kein Bahn-Router konfiguriert“.
- Terminal abseits des Gleises: Die Netz-/Auto-Suche akzeptierte bisher nur einen Anschluss innerhalb 1 km vom gespeicherten Terminal. Für die bewusste Ermittlung wird der Suchradius jetzt auf 8 km erweitert (`graph_caps.snap_km`), der Overpass-Korridor entsprechend verlängert (`extend_km`). Liegt das Terminal nicht direkt am gefundenen Netzeinstieg, wird ein **gerader, verdichteter Zubringer** (Stützpunkte ≤ 4 km) bis zum Terminal ergänzt – rein schematisch, kein reales Gleis, aber dadurch bleibt der Vorschlag lückenfrei und an beiden Terminals verwendbar. Die kurze PDF-Standardsuche bleibt bei 1 km.
- Fehlerbehebung: Liefert die automatische/Netz-Suche keinen Verlauf, meldet die Oberfläche jetzt „Es wurde kein durchgehender Gleisverlauf gefunden“ bzw. „Im OpenStreetMap-/OpenRailwayMap-Schienennetz wurde zwischen diesen Terminals kein durchgehender Verlauf gefunden“ – statt der widersprüchlichen Meldung „unvollständig: 0 Lücke(n)“. Die Bahnnetz-Suche in `IntermodalRouteProposalService` bekommt zudem den größeren Teil des Zeitfensters für die breite Overpass-Abfrage (statt fix 4 s), die größeren Graph-Caps (40.000/60.000/500.000) und die `memory_limit`-Anhebung.
- Fehlerbehebung: Wird „Streckenabschnitt speichern“ wegen einer Validierung abgelehnt (z. B. Streckenenden zu weit vom Terminal, Geometrielücke, fehlende Prüfgrundlage), bleibt der eingezeichnete bzw. übernommene Verlauf jetzt in Vorschau und Formular erhalten (`IntermodalConnectionService::editorPreviewGeometry`, verstecktes GeoJSON-Feld mit Wert, erhaltene Richtungsumkehr). Die rote Fehlermeldung nennt weiterhin den Grund; erneutes Speichern ist ohne neuerliches Laden möglich.
- Bahn-Router (`signal.eu.org`) ist **standardmäßig abgeschaltet** – der öffentliche Dienst ist unzuverlässig erreichbar. `intermodal_rail_router_url` ist ab Werk leer; dann entfällt die Schaltfläche „Verlauf über Bahn-Router laden“ und die Ermittlung läuft über das OpenStreetMap-/OpenRailwayMap-Schienennetz (Bahnnetz-Suche) samt Overlay-Prüfung. Wer ein zweites Verfahren will, trägt eine eigene OSRM-Rail-/OpenRailRouting-Instanz ein; die Vergleichs- und Auto-Logik bleibt unverändert.
- Schienennetz-Overlay in der Streckenvorschau: Über die eingezeichnete Strecke wird das OpenRailwayMap-Netz (`standard`) gelegt, damit der Verlauf am tatsächlichen Gleis ermittelt und geprüft werden kann. Über die Ebenen-Auswahl oben rechts abschaltbar. Konfiguration `intermodal_railway_overlay_url` (Vorgabe `https://tiles.openrailwaymap.org/standard/{z}/{x}/{y}.png`, leer = aus). OpenRailwayMap bietet **kein Routing** und wird nicht als Datenquelle importiert; für kommerzielle Nutzung einen eigenen Kachelserver betreiben und die Einstellung darauf zeigen lassen. Attribution „Data © OpenStreetMap contributors, Style: CC-BY-SA 2.0 OpenRailwayMap“ wird in der Karte angezeigt.
- Keine zusätzliche Migration über 316 hinaus. Neue Serviceklasse, geänderte Services/Controller/View und `intermodal-settings.js?v=6` gemeinsam bereitstellen. Angebots-Snapshots bleiben unverändert. Handbuch und Quellenverzeichnis aktualisiert.
- Regressionen: Katalogpriorität/Gegenrichtung, aktuelle Positionen, lokales Wels–Wiencont, Rückfall und gemeinsames Zeitbudget, Cache, Parallelgleise/Rangierumwege, unveränderte Routerpunkte, fehlerhafte Providerdaten sowie Desktop-/Mobilvergleich. Der öffentliche Bahn-Router war beim einmaligen externen Abruf nicht erreichbar; dessen Fehlerfall und Rückfall sind lokal mit kontrollierten Antworten geprüft.

## 10.09.2026 – Intermodal: zweite Streckenermittlung „Bahn-Router“ zum Vergleich

- In der Streckenverwaltung stehen im Abschnitts-Editor zwei unabhängige Verfahren nebeneinander: „Verlauf aus Bahnnetz vorschlagen“ (bestehende Overpass-/Dijkstra-Suche im OpenStreetMap-Schienennetz) und neu „Verlauf über Bahn-Router laden“ (vorberechneter, OSRM-kompatibler Bahn-Routing-Dienst, Vorgabe `signal.eu.org`). Beide Vorschläge werden gemeinsam auf der Karte gezeigt – Bestand dunkel, Bahn-Router blau gestrichelt – mit Punktzahl, Länge und Anzahl der Geometrielücken je Variante. „Diesen Verlauf übernehmen“ schreibt die gewählte Geometrie in den Abschnitt; gespeichert wird nur der übernommene Verlauf.
- Der Bahn-Router wird ausschließlich auf diese Benutzeraktion aufgerufen, nie im Angebot oder PDF. Endpunkte innerhalb von 1 km werden exakt auf die Terminalposition gezogen; ein größerer Rest bleibt als sichtbare Lücke und blockiert die Freigabe. Fällt der Dienst aus, bleibt die bestehende Netzsuche unberührt.
- Konfiguration über `offer_settings`: `intermodal_rail_router_url` (Vorgabe `https://signal.eu.org/osm/eu`) und `intermodal_rail_router_profile` (Vorgabe `train`). Für den Produktionsbetrieb kann ein eigener OSRM-Rail- oder OpenRailRouting-Server hinterlegt werden. Siehe `_docs/externe-quellen.md`.
- Die Bahnnetz-Suche „Verlauf aus Bahnnetz vorschlagen“ hat für die bewusste Admin-Aktion jetzt ein größeres Zeit- und Größenbudget: Gesamtzeit 28 s statt 8 s, Luftlinien-Obergrenze 1.200 km statt 700 km, erstes Overpass-Zeitfenster bis 14 s, Graph-Caps 40.000 Wege / 60.000 Knoten / 500.000 Dijkstra-Schritte; `memory_limit` wird für diesen einen Request auf mindestens 640 MB angehoben (nie gesenkt). Der Browser bricht die Netz-Suche erst nach 32 s ab. Die kurzen, für die PDF-Erzeugung getunten Grenzen bleiben für alle anderen Aufrufwege unverändert. Neue Cache-Version verwirft alte Negativergebnisse. **Grenze bleibt:** für lange Strecken, deren tatsächlicher Zuglauf weit von der Luftlinie abweicht und durch dicht befahrene Regionen führt (z. B. Wien–Wola Baranowska über Ostrava/Katowice), liefert auch das größere Budget oft kein Ergebnis – dann Verlauf importieren oder eigenen Bahn-Router hinterlegen.
- Keine Migration. Auslieferung mit `intermodal-settings.js?v=5`. Regressionen (`tests/intermodal_rail_router_test.php`, `tests/intermodal_rail_geometry_test.php`) sichern Achsen-Reihenfolge, URL-Aufbau, Fehler-/Ausfallfälle, Endpunkt-Snapping, Lücken-Ablehnung, Profil-/Basis-URL-Absicherung sowie das erweiterte Suchbudget, die anpassbaren Graph-Caps und das reine Anheben von `memory_limit`.

## 10.09.2026 – Drei Status für Intermodal-Streckenabschnitte

- Abschnittsstatus als Auswahl **Ungeprüft**, **Funktional**, **Geprüft**. Funktionale und geprüfte aktive Abschnitte sind in Bahnverbindungen und Angeboten verwendbar. Ungeprüfte Abschnitte bleiben Entwürfe; Aktiv/Inaktiv ist davon unabhängig und verdeckt den Status in der Liste nicht mehr.
- Beide verwendbaren Status erfordern vollständige Geometrie und passende aktive Terminals. „Geprüft“ erfordert zusätzlich eine dokumentierte Prüfgrundlage. Neue Datei, Vorlage, übernommener Vorschlag, Terminalwechsel und Richtungsumkehr setzen die Auswahl auf ungeprüft zurück. Die fachliche Einstufung erfolgt ausdrücklich durch den Bearbeiter.
- Migration **316_intermodal_segment_status.sql** nach 314/315 ausführen: `status` wird aus der bisherigen Prüfmarkierung befüllt. Erneutes Ausführen überschreibt keine Statusentscheidung. `is_verified` bleibt für Rückwärtsleser erhalten und ist nur bei „Geprüft“ gesetzt; für die neue Anwendung ist `status` führend. Bestehende Angebots-Snapshots bleiben unverändert, neue enthalten den Abschnittsstatus.
- Controller, Services und Views zusammen mit `intermodal-settings.js?v=5` ausliefern. Fehlende Migration wird in der Streckenverwaltung angezeigt. Regressionen sichern Statuswechsel, Verwendung funktionaler Abschnitte im Angebot, Geometrieprüfung, Inaktivität, Datenübernahme und Rücksetzen in der Browsermaske.

## 10.09.2026 – Intermodal: Wels–Wiencont und kurze Vorschlagssuche

- Live geprüft: Wels–Wien enthielt eine Geometrielücke von rund 155 km; `aut_wiencont` hatte eine Position im Süden Wiens statt bei der bestätigten Freudenauer Hafenstraße. Migration **315_intermodal_wiencont_position.sql** korrigiert nur diesen bekannten alten Koordinatenstand auf die Betreiberangabe **48.181337, 16.467182**. Betroffene Abschnitte werden ungeprüft und erhalten eine neue Revision. Spätere manuelle Korrekturen und Angebots-Snapshots bleiben erhalten.
- Neue lokale Vorlage **AUT * Wels → Wiencont – Freudenauer Hafenstraße** mit 5.101 OSM-Gleispunkten; beide Richtungen ohne externen Netzaufruf. Anschlussabstände rund 62 m / 81 m; keine große Geometrielücke. Quellen und OSM-IDs in `app/data/intermodal-wels-wien.sources.json`. Der Netzpfad benötigt weiterhin die Prüfung des gefahrenen Zuglaufs.
- Externe Suche: gemeinsames Netzbudget von 8 Sekunden statt bis zu vier 35-Sekunden-Abfragen, keine unmittelbaren Wiederholungen. Negative Ergebnisse werden eine Stunde gecacht. Browserabbruch nach 12 Sekunden gibt den Button frei. Terminalwechsel verwirft laufende Vorschläge; neue Vorschläge setzen eine alte Umkehr-Auswahl zurück.
- JSON-Leseendpunkte geben die PHP-Sitzung frei, damit Navigation und weitere Kartenabrufe nicht auf deren Sperre warten. Vorlagendatei wird einmal pro Request gelesen. Auch Netz-Endpunktzuordnung auf 1 km begrenzt; neue Cache-Version verwirft ältere Ergebnisse.
- Deployment: Migration 315 nach 314 ausführen; PHP, Strecken-/Quelldateien und `intermodal-settings.js?v=3` gemeinsam bereitstellen. Wels–Wien und weitere betroffene Wien-Abschnitte neu laden, prüfen und speichern. Angebots-Snapshots bei Bedarf ausdrücklich aktualisieren.
- Regressionen prüfen beide Fahrtrichtungen, lokalen Abruf, Suchbudget, Negativcache, idempotente Datenkorrektur sowie Browser-Timeout und Terminalwechsel.

## 10.09.2026 – Intermodal: tatsächliche Gleispunkte statt langer Geraden

- Ursache im vorhandenen Datensatz: In der Vorlage Belgrad–Wels wurden zwischen Bruck an der Mur und Linz zwei fehlende Abschnitte von rund 48 und 87 km durch einzelne Platzhalterpunkte überbrückt. Diese Lücken wurden mit 4.614 Punkten eines durchgehenden OSM-Schienenpfads ersetzt. Zusätzliche Vorlage **Graz Hbf → Bruck an der Mur → Linz Hbf → Wels Hbf** mit 6.704 Punkten. Die Netzgeometrie ist ein Vorschlag und ersetzt nicht die betriebliche Freigabe der gefahrenen Verbindung.
- `intermodal-rail-lines.sources.json` dokumentiert Abrufdatum, Overpass-Abfragen, OSM-Way-/Node-IDs, Lizenz und Berechnung. Der Pfad folgt tatsächlichen OSM-Verbindungen; Anschluss-/Rangiergleise wurden bei der Ermittlung nachrangig gewichtet. Keine künstliche Verdichtung gerader Lücken.
- Zentrale Vollständigkeitsprüfung: Abstände über 5 km zwischen benachbarten Streckenpunkten sowie ungültige Punkte verhindern Freigabe/Übernahme. Das ist eine Geometrieprüfung, keine Garantie für den betrieblich richtigen Zuglauf. Die Vorschau zeigt verbleibende Lücken offen und markiert deren Enden, statt sie mit einer Bahnlinie zu verbinden. Unvollständige Angebots-Snapshots werden als nicht verfügbare Karte kenntlich gemacht.
- Alte Bahn-Routencaches werden durch einen neuen Cache-Schlüssel ausgeschlossen; statische, berechnete und gecachte Vorschläge werden geprüft. Zuordnung zu statischen Linien auf 1 km begrenzt; Verknüpfung verschiedener Linien nur bei übereinstimmenden Enden. Netzgraph verwendet OSM-Knoten-IDs und überbrückt keine fehlenden Geometriepunkte.
- Deployment ohne zusätzliche Migration: Daten-/Quelldatei, Services und neues Asset `intermodal-rail-geometry.js` zusammen mit `intermodal-settings.js?v=2` bereitstellen. Bereits gespeicherte fehlerhafte Abschnitte neu laden, prüfen und speichern; vorhandene Angebots-Snapshots anschließend ausdrücklich über „Aktuelle Streckenfassung beim Speichern übernehmen“ aktualisieren. Keine unbemerkte Änderung gespeicherter Angebote.
- Regressionen prüfen die konkreten 48-/87-km-Lücken, die korrigierte Graz–Wels-Geometrie in beiden Richtungen, alte Snapshots/Caches, fehlende OSM-Knoten und getrennte Gleiskreuzungen. Browserprüfung kontrolliert sichtbare Lücken und den vollständigen neuen Verlauf.

## 10.09.2026 – Intermodal mit festen Bahnverbindungen und optionalem Kartendruck

- **Einstellungen → Intermodal** verwaltet gerichtete Streckenabschnitte und deren feste Reihenfolge als Bahnverbindung. Terminals werden weiterhin zentral gepflegt; importierte GeoJSON-LineStrings, vorhandene ungeprüfte Vorlagen und einmalige Bahnnetz-Vorschläge können in einer zoombaren Karte geprüft werden. RailsMaps ist als externer Prüflink erreichbar. Nur aktive, geprüfte und anschließende Abschnitte mit aktiven Terminals werden für neue Angebotszuordnungen angeboten.
- Migration `314_intermodal_fixed_connections.sql` legt `offer_intermodal_rail_segments` und `offer_intermodal_connections` an. Zuerst Migration ausführen, dann Controller, Services, Views und die neuen Assets `intermodal-form.js`, `intermodal-map.js`, `intermodal-settings.js` ausliefern. Einstellungen einschließlich Vorschlags-/Vorlagenabruf benötigen `offers.templates`; Mutationen prüfen CSRF und schreiben Audit-Ereignisse. Versionsprüfung verhindert das Überschreiben paralleler Katalogänderungen.
- Im Baustein: freie Lade-/Abladeadresse mit Adresssuche und automatischer Verortung beim Speichern, Auswahl einer festen Bahnverbindung, daraus abgeleitete Abgangs-/Zielterminals und Zwischenterminals. Keine Koordinateneingabe und keine frei austauschbaren Terminals im Angebot. Länderfilter der Adresssuche ist nicht mehr auf DE/AT/PL/RS begrenzt.
- **Karte im PDF anzeigen** ist je Angebotsbaustein schaltbar. Ausgeschaltet unterbleiben Kartenberechnung und Kartenersatztexte im PDF; Stationen und Bahnverbindung bleiben erhalten. Vorschau und PDF verwenden dieselben gespeicherten Schienenpunkte ohne pauschale Ausdünnung. Im Angebot/PDF wird keine Bahnroute neu berechnet und keine Luftlinie als Schienenverlauf verwendet. Nicht verfügbare Karten werden kenntlich gemacht.
- Bahnverbindungen einschließlich Terminaldaten, Abschnittsversionen und Geometrien werden im Angebots-JSON gespeichert. Katalogänderungen wirken erst bei Auswahl einer anderen Verbindung oder ausdrücklichem Aktualisieren. Bestehende ungeprüfte Terminalzuordnungen bleiben bearbeitbar; auch dort kann die Karte abgeschaltet werden. Keine automatische Umdeutung alter Kartenverläufe als geprüft.
- Tests sichern Reihenfolge, Anschlussprüfung, ungültige/ungeprüfte/inaktive Abschnitte, GeoJSON, Koordinatenübernahme, unveränderte Snapshots, ausdrückliches Aktualisieren, Kartenschalter und erhaltene Textausgabe ab. Lokale Browsertests prüfen Linienverlauf, Terminalwahl, Adresssuche, Abschnittsreihenfolge sowie Desktop/Mobil.

## 10.09.2026 – Eigene Seefracht-Einstellungen

- Neuer Menüpunkt **Einstellungen → Seefracht** unter „Bausteine & Kalkulation“, auch mobil und mit Neu-Tab-Icon. `/admin/settings/sea-freight` übernimmt Carrier, Abgangs-/Zielarten, separate Kosten und die Vorgabe für die Incoterm-Legende. Aus der allgemeinen Bausteinmaske entfernt.
- Eigener Controller, Service und View; GET/POST mit `offers.blocks`, CSRF-Prüfung und Audit-Ereignis `offer.block.sea_freight.settings.updated`. Auswahl bei mehreren Seefracht-Bausteinen; bestehende Vorgaben werden direkt weiterverwendet. Kein neuer Speicherort, keine Datenmigration.
- Speichern verändert ausschließlich die Seefracht-Vorgaben des gewählten Bibliotheksbausteins. Bestehende Angebots-Snapshots und andere Vorgaben bleiben erhalten. Allgemeine Bausteinbearbeitung übernimmt keine Seefracht-Formularwerte mehr. Leere Kosten- und Carrierlisten lassen sich bewusst speichern; bei leeren Abgangs-/Zielarten gilt weiterhin der vorhandene Standardkatalog. Schutz vor dem Überschreiben zwischenzeitlicher Änderungen.

- Prüfung: Seefracht-Speicher-/Snapshot-Regressionen, bestehende Kosten-/PDF-/Zollstopp-Tests, Monolith-Architekturprüfung sowie Browsertests für Formularbedienung und Desktop-/Mobilmenü erfolgreich.

## 10.09.2026 – Sicherheitsmenü mit Schloss-Icon

- Nicht verfügbares UIkit-Icon `shield` beim Menüpunkt „Sicherheit“ durch das vorhandene Schloss-Icon `lock` ersetzt. Browserregression prüft die tatsächlich gerenderten SVGs im Desktop- und Mobilmenü.

## 10.09.2026 – Kürzere Menübezeichnungen

- Untermenüs verwenden „AD-Zuordnungen“, „AD-Änderungen“, „SN-Abgleich“ und „Neue Anfrage“ (bisher „Neue Preisanfrage“). Gilt auch mobil sowie für die zugänglichen Beschriftungen der Neu-Tab-Icons; Linkziele und Berechtigungen bleiben erhalten.

## 10.09.2026 – Durchgehende Untermenü-Trennlinien

- Spalten im Angebots-Untermenü werden auf die Höhe der längsten Spalte gestreckt. Vertikale Trennlinien reichen damit bis zur letzten Menüzeile; in einspaltiger Darstellung bleibt die vorhandene horizontale Trennung erhalten.
- Vorgabe in Designrichtlinie und UI-Katalog ergänzt; Browserregression prüft gleiche Spaltenunterkanten und die Ausdehnung bis zum letzten Eintrag.

## 10.09.2026 – Randlose Untermenü-Icons

- „In neuem Tab öffnen“ erscheint ohne Rand, Schatten oder dauerhafte Hintergrundfläche. Dezentes Hover und sichtbarer Tastaturfokus bleiben erhalten; Klickfläche und Öffnungsverhalten unverändert.
- Verbindliche Vorgabe in `_docs/grafik-und-designregeln.md` ergänzt, einschließlich Desktop-/Mobilgrößen und zugänglicher Beschriftung.

## 10.09.2026 – Untermenüs in neuem Tab öffnen

- Untermenüeinträge in Kunden, Leads, Angeboten, Tools, Einstellungen und Benutzermenü erhalten ganz rechts ein separates UIkit-Icon `push` mit Tooltip „In neuem Tab öffnen“. Menütext und Icon sind eigenständige Links: Text öffnet im aktuellen Tab, Icon mit `target="_blank"` und `rel="noopener"`. Auch das Anfrageformular folgt dieser Aufteilung.
- Gleiche Funktion in der mobilen Navigation; zusätzliche Links werden nur innerhalb der vorhandenen Berechtigungszweige gerendert. Abmelden bleibt eine einzelne Aktion. Keine Änderung an Zielen, Abfrageparametern oder Berechtigungen.
- Gemeinsamer `SubmenuLinkRenderer`, ausgerichtete Iconspalte, fokussierbare Klickflächen und breitere kompakte Menüs. Das Einstellungsmenü nutzt auf großen Bildschirmen mehr Breite für seine fünf Spalten; mobile Iconflächen mindestens 44 px. CSS-Versionierung erfolgt über den vorhandenen Asset-Zeitstempel.
- Regressionen prüfen getrennte Links, unveränderte Ziele, HTML-Escaping, aktive Markierung, neue Tabs, erhaltene Formulareingaben, Tastaturbedienung, lange Beschriftungen und mobile Darstellung. Keine Migration erforderlich.

## 10.09.2026 – „In Prüfung“ und sichtbarer Kundeneinwand

- Technischer Angebotsstatus `review` erscheint als „In Prüfung“, auch bei älteren Statuskatalogen ohne diesen Eintrag oder mit technischem/älterem Label. Zentraler Anzeige-Rückfall für Detailseite, Formular, Status-Badges, PDF-Sperrhinweis und Protokoll-/Archivansichten; Standards neuer Kataloge enthalten den Status. Statusschlüssel und Bearbeitungsregeln bleiben unverändert.
- Bei `customer_response_status=change_requested` wird der gespeicherte Einwand samt Rückmeldedatum direkt oberhalb der Angebotsaktionen angezeigt. Bisher gab es eine Begründungsanzeige ausschließlich für Kundenablehnungen. Text wird HTML-geschützt mit Zeilenumbrüchen ausgegeben, auch wenn der interne Angebotsstatus später geändert wurde.
- Statuskatalog- und Portalregression prüfen ältere Kataloge, Anzeigenamen sowie die Ausgabe einer tatsächlich gespeicherten Portalrückmeldung. Keine Datenmigration erforderlich.

## 10.09.2026 – Angebots-Ansprechpartner verpflichtend, Kontaktanlage separat

- Beim Anlegen und Bearbeiten eines Angebots ist mindestens ein Kunden-Ansprechpartner verpflichtend. Der Hauptansprechpartner muss zum gewählten Unternehmen gehören. Browserprüfung verlangt eine tatsächliche Livesuche-Auswahl; Serverprüfung erfolgt vor Angebotsanlage oder Aktualisierung.
- „Neuen Ansprechpartner anlegen“ öffnet ein separates Fenster/einen Tab mit dem gewählten Unternehmen und der Niederlassung. Die ursprüngliche Angebotsmaske und ihre ungespeicherten Eingaben bleiben erhalten. Nach der Kontaktanlage wird der Kontakt in der ursprünglichen Maske über die Livesuche ausgewählt; der Kontaktvorgang verändert kein bestehendes Angebot.
- Bestehender Kontakt-POST wird über `OfferCustomerContactCreateService` verarbeitet; ergänzende GET-Route mit `offers.edit`. CSRF-Prüfung bleibt auf POST. Separate View mit Signaturparser-Asset, Validierung und Bestätigungsseite nach Weiterleitung. Keine Migration; bestehende Angebote ohne Kontakt benötigen beim nächsten Speichern eine Auswahl.
- Regressionen prüfen Pflichtfeld bei Anlage/Bearbeitung, ungültige/fremde Kontakte und Niederlassungen, Umlautdaten, unveränderte Angebote bei Kontaktanlage sowie Fensterwechsel, erhaltene Eingaben und Auswahl des Kontakts im Browser.

## 10.09.2026 – Internes Angebot: Benutzer-Livesuche

- „Intern senden“ bietet eine lokale Livesuche nach Name oder E-Mail-Adresse aktiver Benutzer mit gültiger Mailadresse. Namen sind alphabetisch als „Nachname, Vorname“ dargestellt. Auswahl übernimmt die Adresse ins bestehende Empfängerfeld; dieses bleibt manuell bearbeitbar.
- Suche unterstützt mehrere Namensbestandteile unabhängig von Reihenfolge, Groß-/Kleinschreibung und Akzenten. Treffer lassen sich per Tastatur auswählen. Suchen verändert keine Empfängeradresse und löst keinen Versand aus.
- Datenbereitstellung in `OfferMailRecipientService`, Darstellung als View-Partial und getrennte Frontend-Assets. Bestehende Versandberechtigung und Verarbeitung bleiben erhalten; keine neue Route oder Migration. PHP- und Browserregressionen prüfen Benutzerauswahl, ungültige/inaktive Benutzer, Sortierung, HTML-Escaping, Tastatur, Empfängerübernahme und Mobilansicht.

## 10.09.2026 – Personenfilter als Dropdowns

- Angebotsübersicht: Innendienst, Außendienst und Disponent als alphabetische Dropdowns „Nachname, Vorname“ mit „Alle“. Auswahl filtert sofort anhand eindeutiger Kontakt-/Benutzer-IDs; mehrere Funktionen werden mit UND kombiniert. Tagespreis-Benutzer sind gekennzeichnet.
- Optionen stammen aus den zugeordneten Personen des zugänglichen Listenbereichs vor Suche und Pagination, einschließlich inaktiver Kontakte. Keine Änderung an Zuordnungen oder PDF-Ausgabe, keine Migration. Frühere Teilnamensfilter werden durch die Auswahl ersetzt; die allgemeine Livesuche nach Namen bleibt verfügbar.
- Regressionen prüfen Rollen, gleiche Namen, getrennte Kontakt-/Benutzer-IDs, Tagespreisangebote, Bereichsgrenzen, Sortierung, Desktop-/Mobilraster und Zurücksetzen.

## 10.09.2026 – Angebotsübersicht: klares Filterraster

- Filterüberschrift oberhalb des Formulars; zwei bündige Reihen mit jeweils drei gleich breiten und 42 px hohen Feldern: Livesuche/Status/Unternehmen und Innendienst/Außendienst/Disponent. Filteraktionen stehen rechts unter den Eingaben.
- Angebotsansichten und Papierkorb links, Einstellungen und „Angebot anlegen“ rechts in einer durch eine Linie getrennten Aktionszeile. Die berechtigungspflichtigen Außendienstaktionen sind unter „Außendienst verwalten“ aufklappbar. Ihre Berechtigungen, POST-Verarbeitung und Bestätigung bleiben bestehen.
- Mobile Filter bleiben nativ aufklappbar, Felder und Navigation werden untereinander dargestellt. Assetversion `mobile-entity-lists.css?v=9`; Browserregression prüft beide Feldreihen bei 1440/1024/768 px, Mobilansicht, Livesuche, Zurücksetzen und Verwaltungsrechte.

## 10.09.2026 – Angebotstext bei fehlender Auftragsmail

- Bearbeitbarer Klartext im Auftragsmail-Bereich der Angebotsgrunddaten; Standard „Wird bei Beauftragung bekanntgegben.“. Leerstellen/leere Eingabe stellen den Standard wieder her. Speicherung je Angebot, Übernahme in neue Versionen/Kopien.
- PDF-Auftragskontakt verwendet bei fehlender Abteilungs-Auftragsmail den Angebotstext anstelle allgemeiner/alter Mailbox-Rückfälle. Verfügbare Abteilungs-Auftragsmails und konkrete Lager-Buchungsadressen behalten Vorrang gemäß Systemhandbuch. Kein E-Mail-/QR-Platzhalter beim Ersatztext; entfernte Kontaktabschnitte bleiben unterdrückt.
- Neuer `OfferBookingFallbackService`, Formularpartial und Migration `313_offer_booking_fallback_text.sql`. Regressionen sichern alte Schemas, Speicherung, Angebotsgrenzen, HTML-Escaping, mehrzeiligen Text, verfügbare/inaktive/leere Auftragsmails, Lageradressen und Versionierung.

## 10.09.2026 – Alphabetische Personenlisten

- Gemeinsame Darstellung „Nachname, Vorname“ und alphabetische Sortierung in Personenlisten, Dropdowns und Empfängerauswahl für Angebote/Tagespreise, Unternehmen, Leads, Ausschreibungen und Benutzer-/Kontakteinstellungen. Titel stehen hinter dem Namen; vorhandene strukturierte Namensfelder haben Vorrang.
- `PersonNameService` bündelt Darstellung und Sortierung einschließlich Umlauten, stabiler Reihenfolge und Rückfallwerten. `PersonNameQueryService` lädt vorhandene getrennte Namensfelder auch in bisher auf den Gesamtnamen begrenzten Abfragen; ältere Schemas bleiben unterstützt. IDs, Zuordnungen und Berechtigungen bleiben erhalten. Kein Schreiben an Namensstammdaten, keine Migration.
- Paginiertes Ansprechpartnerverzeichnis und Kontaktsuchen sortieren vor der Begrenzung nach Nach-/Vorname; kommagetrennte Suchbegriffe werden unterstützt. Regression prüft Namen, Umlautsortierung, tatsächliche Formularausgabe und bestehende Auswahl.

## 10.09.2026 – Kostenüberschrift verkürzt

- Der relationsunabhängige Kostenbereich heißt in Formular, PDF und Klartext jetzt „Separate Kosten“. Umfang und Speicherung bleiben unverändert.

## 10.09.2026 – Separate Kosten beim Zollstopp

- Zollstopps im Seefracht-Baustein bieten den bestehenden separaten Kostenkatalog einschließlich Import-/Exportvorlagen, individuellen Werten und freien Positionen. Bereits erfasste Kosten werden aufgeklappt angezeigt.
- Kosten werden im vorhandenen Relations-Snapshot gespeichert und in PDF sowie Klartext direkt beim Zollstopp ausgegeben. Duplizieren und Verschieben übernehmen sie mit dem Stopp; Transport- und übergreifende Bausteinkosten bleiben unabhängig. Keine Datenbankmigration notwendig.
- PHP-Regressionen prüfen Speicherung, erneutes Laden, Ausgabe, leere Auswahl und HTML-Escaping. Browserregression prüft Vorlagen, Duplizieren, Verschieben sowie Desktop-/Mobilansicht.

## 10.09.2026 – Desktop: Personenfilter in einer Zeile

- In der Angebotsübersicht stehen Innendienst, Außendienst und Disponent ab 761 px gemeinsam in einer eigenen Zeile mit identischen Feldbreiten und -höhen. Auf Mobilgeräten bleiben die Felder untereinander.
- Listen-CSS auf Assetversion 8 erhöht; Browserregression prüft gemeinsame Zeile bei 1440, 1024 und 768 px sowie die mobile Reihenfolge. Filterlogik und Suchparameter bleiben erhalten.

## 10.09.2026 – PDF-Andruck der Ansprechpartner in Angebotsgrunddaten

- Neuer Abschnitt „Ansprechpartner im PDF“ in Angebot anlegen/bearbeiten, direkt nach den internen Ansprechpartnern. Vier Schalter steuern Bereichsleitung, Außendienst, Innendienst und Disponent angebotsweit. Der Kontaktbaustein bietet nur noch einen direkten Link auf diesen Abschnitt; alte POST-Felder zur Sichtbarkeit werden dort nicht mehr verarbeitet.
- `OfferContactPdfService` speichert Rollenüberschreibungen in `offers.contact_pdf_roles_json`. Migration `312_offer_contact_pdf_roles.sql` ist wiederholbar; beim ersten Speichern kann der benannte Service die nullable Spalte ebenfalls ergänzen. NULL bedeutet noch nicht umgestelltes Altangebot, ein leeres JSON-Array bedeutet ausdrücklich weiterhin individuelle Zuordnungs-/Benutzervorgaben. Vorhandene Blockrollen werden beim Speichern in den Grunddaten übernommen; mehrere historische Ansprechpartnerblöcke werden über ihre freigegebenen Rollen vereinigt.
- Alte Angebote behalten bis zur Umstellung ihre vorhandene Block-/Kontaktsteuerung. Unveränderte aktivierte Rollen ohne explizite Vorgabe behalten individuelle PDF-Sichtbarkeiten, ausdrücklich deaktivierte beziehungsweise wieder aktivierte Rollen werden als Überschreibung gespeichert. Vollständiges Abwählen ergibt keine Ansprechpartnerausgabe. Angebotsweite Werte gewinnen anschließend auch gegen alte oder neu geladene Bausteinvorlagen. Historische Blockwerte bleiben zur Rückverfolgbarkeit gespeichert, werden durch neue Angebotswerte jedoch nicht mehr angewendet.
- Kontaktzuordnungen, Außendienst-Änderungsrechte, automatische Bereichsleitung und Sonderregeln reiner Tagespreisangebote bleiben bestehen. PDF-Auswahl berücksichtigt Rollenüberschreibungen vor der Priorisierung mehrfach zugeordneter Personen. Angebotskopien und neue Versionen übernehmen die neue Spalte.
- Regressionen für Übernahme, Vorrang, vollständiges Abwählen, individuelle Vorgaben, erneut Aktivieren, Angebotsgrenzen, unveränderte Zuordnungen, Alt-PDFs, neue Formulare und Versionskopien ergänzt.

## 10.09.2026 – Angebotsübersicht: Suche nach Zuständigkeiten

- Die allgemeine Livesuche findet zusätzlich Namen zugeordneter Disponenten, Außendienst- und Innendienst-Kontakte. Drei separate Namensfilter erlauben die gezielte, kombinierte Suche je Funktion. Teilnamen und Groß-/Kleinschreibung werden berücksichtigt. Die Eingabe lädt nach kurzer Pause serverseitig neu und setzt die Seite auf 1.
- Namensfilter ergänzen bestehende Text-, Status-, Firmen- und Bereichsfilter („Meine Angebote“/„Meine Freigaben“). Trefferzahl und paginierte Liste verwenden dieselben EXISTS-Bedingungen; Mehrfachzuordnungen erzeugen keine doppelten Angebotszeilen. Die vorhandene Behandlung ausgeblendeter Angebote bleibt erhalten.
- Datenquelle sind gespeicherte Angebotszuordnungen, unabhängig von PDF-Sichtbarkeit und aktuellem Aktivstatus des Kontakts. Die separate Tagespreis-Zuordnung `spot_dispatcher_user_id` wird zusätzlich als Disponent durchsucht. Innendienst wird nicht mit dem Datensatzinhaber gleichgesetzt. Keine Änderung an Zuordnungen oder Berechtigungen.
- Neue Fachlogik in `OfferListPersonFilterService`, Darstellung in der vorhandenen Angebots-View. GET-Parameter `dispatcher_q`, `sales_q`, `processor_q`; keine neue Route oder Migration. Aktive Namensfilter öffnen auch mobil die Filterleiste und zählen zur Filteranzeige. Zurücksetzen leert die Namensfilter unter Beibehaltung des Listenbereichs.
- SQL-Regressionen für Rollen, Kombinationen, Umlaute, ausgeblendete PDF-Kontakte, historische Zuordnungen, Tagespreise, Mehrfachzuordnungen, fehlende Tabellen und manipulierte Eingaben; Browserprüfung für Livesuche, erhaltene Filter, Zurücksetzen und Feldhöhen ergänzt.

## 10.09.2026 – PDF-Ansprechpartner: höchste Funktion je Person

- Der Ansprechpartnerabschnitt im Angebots-PDF zeigt jede Kontakt-ID einmal über alle Funktions- und Abteilungsgruppen hinweg. Bei mehrfacher Zuordnung gilt Bereichsleitung vor Außendienst vor Innendienst; Disposition folgt anschließend. Innerhalb einer Abteilung werden die Funktionen in dieser Reihenfolge ausgegeben. Die vorhandene Abteilungssortierung bleibt bestehen.
- Berücksichtigt werden ausschließlich die zuvor für das Angebot und den PDF-Baustein freigegebenen Kontakte/Funktionen. Eine ausgeblendete höhere Funktion verdrängt keine sichtbare niedrigere. Die Bereichszuständigkeiten der gewinnenden Bereichsleitung bleiben erhalten. Gleichnamige Kontakte mit unterschiedlichen IDs werden nicht zusammengefasst.
- Die Auswahl erfolgt in `OfferContactDataService::groupPersons` vor der PDF-Gruppierung. Keine Änderung an gespeicherten Zuordnungen, Berechtigungen oder Schema. Historische Vorschauen berücksichtigen Rollencodes beziehungsweise bekannte Rollenbezeichnungen.
- Regressionen prüfen alle drei Prioritäten, Disposition, unterschiedliche Eingabereihenfolge, abteilungsübergreifende Dubletten, gleichnamige Personen, Altvorschauen sowie tatsächliche PDF-Auswahl mit ausgeblendeten Rollen.

## 10.09.2026 – Seefracht: separate Kosten unabhängig von Relationen

- Zusätzlicher optionaler Bereich „Separate Kosten für den gesamten Baustein“ unterhalb der Relationsliste. Auswahl, Werte, Import-/Exportvorlagen und freie Kostenpositionen verwenden denselben gespeicherten Kostenkatalog wie die Relationen, werden jedoch unabhängig davon gepflegt. Bereits ausgewählte übergreifende Kosten sind beim erneuten Öffnen aufgeklappt.
- PDF und Klartext geben die übergreifenden Kosten einmalig nach allen Relationen und vor der Gültigkeit aus. Kosten in einzelnen Relationen bleiben zusätzlich bestehen. Verschieben, Duplizieren und Entfernen von Relationen verändern keine übergreifenden Kosten; Schnellvorlagen wirken nur innerhalb ihres jeweiligen Kostenbereichs.
- Speicherung unter `sea_freight.block_costs` im bestehenden JSON-Snapshot. Alte Angebote erhalten keine automatisch aktivierten Kosten. Ein Formularmarker ermöglicht vollständiges Abwählen, während Speichervorgänge ohne den neuen Bereich vorhandene Werte erhalten. Keine Migration, neue Route oder Berechtigungsänderung erforderlich. Service, Renderer und `sea-freight-relations.js` (Assetversion 2) gemeinsam veröffentlichen.
- Regressionen für unabhängige Speicherung, Katalog-Snapshot, unbekannte Felder, vollständiges Abwählen, HTML-Escaping, Prozent-/Promille-/Pauschalpreise, einmalige PDF-/Klartextausgabe sowie Browserbedienung und mobiles Layout ergänzt.

## 10.09.2026 – Seefracht: Zollstopps und Reihenfolge der Relationen

- Im Seefracht-Angebotsbaustein fügt „Zollstopp hinzufügen“ einen eigenen Eintrag mit Pflichtfeld Ort und optionalem Hinweis ein. PLZ/Ort kann wie bei Transportrelationen aus einer Kundenadresse übernommen werden. Zollstopps benötigen weder Container noch Preis oder Incoterms.
- Alle Transportrelationen und Zollstopps lassen sich über „Nach oben“/„Nach unten“ verschieben sowie duplizieren. Die Reihenfolge wird beim Speichern als geordnete Relationsliste im bestehenden JSON-Snapshot abgelegt und in Bearbeitung, PDF und Klartext identisch verwendet. Keine Datenbankmigration erforderlich.
- Bestehende Relationen ohne Typangabe bleiben Transportrelationen. Zollstopps erscheinen im PDF mit Ort und Hinweis ohne Transportvorgaben oder künstliche Incoterm-Legende. Fehlende Ortsangaben werden im Formular sowie serverseitig abgewiesen (HTTP 422).
- Die Relationsbedienung liegt in `public/assets/admin/sea-freight-relations.js`; dieses neue Asset gemeinsam mit Service, Renderer und Fehler-View veröffentlichen. PHP- und Browserregressionen prüfen Reihenfolge, JSON-/POST-Rundlauf, Duplikate, erhaltene Feldwerte, Umlaute, HTML-Escaping, Pflichtfelder und responsives Layout.

## 10.09.2026 – Einzelne Shipping.net-Werte direkt übernehmen

- Abweichende, nichtleere Importwerte bieten in ihrer Vergleichszeile „Wert übernehmen“, bei der Kundennummer „Shipping.net-Nummer übernehmen“. Die Aktion bezieht sich auf das aktuell verglichene Unternehmen und seine Haupt-/Zusatzadresse. Ein Bestätigungsdialog nennt Feld, Wert und Ziel; danach wird sofort gespeichert, auch bei Anzeige eines Testlaufs. Die Testlaufüberschrift und der Hinweis zur sofortigen Speicherung wurden angepasst.
- Die Übernahme einer Shipping.net-Nummer erstellt/ergänzt ausschließlich die Systemzuordnung; Straßen-, Kontakt- und sonstige Stammdaten bleiben erhalten. Bereits anderweitig verwendete Nummern oder widersprüchliche Zielnummern werden abgelehnt. Andere Aktionen ändern nur das gewählte Feld; UID betrifft das Unternehmen, bei geändertem Land wird eine bisherige Region zurückgesetzt.
- Benannter Service und explizite Superadmin-POST-Route mit CSRF: Der Importwert wird ausschließlich aus einer abgeschlossenen serverseitigen Vorschau oder dem neuesten Importbericht gelesen. Keine vom Browser gelieferten Importwerte. Vorschauen prüfen den Dateihash. Fehlerhafte/ausgeschlossene Zeilen, leere Werte, fremde Adressen, laufende Importe und veraltete WeConnect-Vergleichswerte werden abgewiesen. Speicherung transaktional, Protokollierung als `shippingnet.field_adopted`.
- Die laufende Ansicht aktualisiert Vergleich und Übernahme-Buttons nach Erfolg; die historische Einstufung des Testlaufs bleibt erhalten. Ein neuer Testlauf berechnet die Zuordnung neu. Ein späterer vollständiger Import verwendet weiterhin seinen normalen Stammdatenabgleich; Einzelübernahmen sind keine dauerhafte Feldsperre. Keine Migration erforderlich.
- Regressionen für vertrauenswürdige Quellen, gezielte Nummern-/Feldübernahme, Kontaktdatenerhalt, Adresszugehörigkeit, Paralleländerungen, Nummernkonflikte, Hashprüfung, Import-Sperre, Rollback, Rechte/CSRF und Browser-Speichern/Abbrechen/Fehler ergänzt.

## 10.09.2026 – Shipping.net: automatische Erstzuordnung identischer Adressen

- Bei fehlender exakter Shipping.net-Nummernzuordnung erkennt ein benannter, indizierter Identitätsabgleich bestehende Haupt-/Zusatzadressen über übereinstimmende UID, Firmenname, Straße, PLZ, Ort und Land. Alle Werte sind erforderlich; Groß-/Kleinschreibung und Leerraum werden ignoriert. Die bestehende exakte Nummernzuordnung behält Vorrang.
- Nur ein eindeutiger Adressdatensatz ohne widersprüchliche Zielnummer wird automatisch zugeordnet. Mehrere Treffer, andere Zielnummern und konkurrierende Importzeilen bleiben zur Prüfung offen beziehungsweise fehlerhaft. Eine einzelne vorhandene Zuordnung ohne Nummer wird ergänzt, statt dupliziert.
- Die Vorschau kennzeichnet diese Treffer als „Zugeordnet“ mit eigener Begründung. Erst der echte Lauf hinterlegt die Shipping.net-Nummer; dabei bleiben vorhandene Adress-/Kontaktdaten erhalten und es wird keine Niederlassung angelegt. Folgeläufe nutzen die normale Nummernzuordnung. Keine neue UID-Abfrage, keine Auswertung von Umsatzdaten und keine Migration.
- Regressionen sichern eindeutige Haupt-/Niederlassungstreffer, Normalisierung, unvollständige/abweichende Daten, Dubletten, Nummernkonflikte, konkurrierende Zeilen, alte Entscheidungen, schreibfreie Vorschau, tatsächliche Nummernverknüpfung und Folgeläufe ab. Browser prüft die automatische Einstufung ohne manuelle Niederlassungsaktion.

## 09.09.2026 – Shipping.net-Livestatus während der Prüfung

- Queue-Aufträge melden Vorbereitung, CSV-Einlesen, Laden der WeConnect-Stammdaten, zeilenweise Zuordnungsprüfung, Konflikt-/Fehlend-Prüfung und Ergebnisspeicherung. Während der Zuordnungsprüfung zeigt die Seite geprüfte/gesamte Zeilen, Prozent, Laufzeit und vorläufige Kategorie-Zahlen. Importaufträge melden zusätzlich die Archivierung/Benachrichtigung.
- Fortschritt wird atomar in der vorhandenen Queue-Datei gespeichert: sofort bei Phasenwechseln, sonst höchstens zweimal pro Sekunde. Der bestehende geschützte Status-Endpunkt liefert ausschließlich Statusdaten und aggregierte Zähler, keine Rohzeilen oder Entscheidungen. Testläufe schreiben weiterhin keine Datenbankdaten.
- Browser fragt alle drei Sekunden ab, mit zehn Sekunden Request-Timeout. Bei Verbindungsproblemen bleibt der letzte Stand sichtbar und die Abfrage wird wiederholt. Das Alter der letzten Fortschrittsmeldung wird angezeigt; ab 30 Sekunden ohne neue Meldung erscheint ein Hinweis, ohne den Auftrag als fehlgeschlagen auszugeben. Abschluss/Fehler laden die Ergebnisseite neu.
- Wiederholungen und Wiederaufnahme löschen alte Fortschritts-/Zeitangaben. Alte Aufträge ohne Fortschrittsdaten bleiben lesbar. Neue Fortschrittsmeldungen setzen einen mit dem aktualisierten Code gestarteten Worker voraus; kein Schema- oder Cronwechsel nötig.
- Regressionen prüfen unveränderte Berechnungsergebnisse, alle Zeilentypen, Korrektur vorläufiger Zähler bei Konflikten, während des laufenden Workers lesbare Phasen, Zeitangaben, Wiederholungen, Datenschutz des Status-Payloads und Browser-Verhalten bei Fortschritt, Stillstand, Verbindungsfehlern und Abschluss.

## 09.09.2026 – Zusatzadressen löschen

- Nutzer mit `customers.edit` können nicht verwendete Zusatzadressen (unter anderem Niederlassungen, Lade-, Liefer- und Lageradressen) beim Unternehmen, in der zentralen Adressverwaltung und in der Adressbearbeitung löschen. Eigene POST-Route mit Zugriffsregel, CSRF und Bestätigungsdialog; Rückmeldung und Rückkehr zur passenden Ansicht. Die Hauptadresse im Unternehmensstamm ist nicht betroffen.
- Ein benannter Service prüft Adresse und Unternehmenszugehörigkeit in einer Transaktion. Vor dem Löschen werden bestehende Fremdschlüssel sowie ältere Adressverweise ohne Fremdschlüssel geprüft. Angebote, Kontakte, Leads, Routen, Bestellzugänge und System-/Importzuordnungen verhindern die Löschung mit einer verständlichen Meldung. Auch inaktive/historische Verknüpfungen bleiben geschützt; keine automatische Entkopplung oder Kaskadenlöschung. Umsatzbeträge werden weder ausgewertet noch verändert.
- Erfolgreiche Löschungen erzeugen `customer.address_deleted` mit vorherigem Adressstand im Änderungsprotokoll. Technische Fehler werden über den bestehenden globalen Fehlermonitor erfasst. Keine Migration notwendig.
- Regressionen prüfen unbenutzte und referenzierte Adressen, Fremdschlüssel einschließlich SET NULL/CASCADE, ältere Verweise ohne Fremdschlüssel, Rollback, Unternehmensgrenzen, Rechte, CSRF, feste lokale Rücksprungziele, Protokollierung und Formularausgabe. MySQL-Metadatenpfad zusätzlich über SQLite-Testadapter abgedeckt.

## 09.09.2026 – Shipping.net: letzte UID-Prüfung im Adressvergleich

- Unter der Gegenüberstellung erscheinen die letzte gespeicherte UID-Prüfung des gewählten Unternehmens mit Prüfzeit, geprüfter UID, Gültigkeitsstatus und Übereinstimmung für Firmenname und Adresse in Prozent. Zur Entscheidung werden auch Firmenname/Adresse aus der Prüfrückmeldung sowie aufklappbar die damals geprüften WeConnect-Stammdaten angezeigt.
- Maßgeblich ist der letzte Prüfversuch nach `checked_at`, bei gleicher Zeit nach ID; ein aktueller Fehler wird nicht durch einen älteren Erfolg verdeckt. Nicht verfügbare Vergleiche erscheinen als „nicht prüfbar“, echte 0-%-Ergebnisse bleiben erhalten. Fehlende Historie ist explizit. Eine abweichende aktuelle/Import-UID wird kenntlich gemacht.
- Die Historie aus `customer_vat_checks` wird pro Seite gebündelt und ausschließlich lesend geladen, auch für Vorschläge und dynamische Unternehmens-/Adresswechsel. Prozentwerte beziehen sich auf die Unternehmensdaten zum damaligen Prüfzeitpunkt, nicht auf eine neue Prüfung der Import-/Niederlassungsadresse. Keine externe Anfrage, Schemaänderung oder neue UID-Prüfung beim Anzeigen.
- Regressionen für letzte Versuche, Zeitgleichheit, Fehler, fehlende Historie, Haupt-/Niederlassungswechsel, historische Adressdaten, sichere Ausgabe und Browser-Zustände ergänzt.

## 09.09.2026 – Shipping.net: kompakte Gegenüberstellung mit Kundennummer

- Die Vergleichstabelle zeigt die Shipping.net-Kundennummer aus der CSV und die aktiven Nummern der jeweiligen WeConnect-Haupt-/Niederlassungsadresse. Nur Hauptadressen ohne aktive Zuordnung verwenden die bisherige externe Kundennummer als Rückfallwert. Mehrere hinterlegte Nummern bleiben sichtbar; die Abfragen erfolgen gebündelt.
- Groß-/Kleinschreibung und Leerraum allein erzeugen keine Abweichungsmarkierung, auch nach dynamischem Adresswechsel. Die exakte Schlüsselzuordnung des Imports bleibt unverändert.
- Redundante Kontakt-/Adresszeilen, Stammdaten-Kopf und allgemeiner Vergleichshinweis vor der Tabelle entfallen. Unternehmenslink, Vorschlags- und Fehlhinweise stehen unterhalb der Tabelle. Regressionen für Nummern je Adresse, inaktive/fremde Zuordnungen und PHP-/Browser-Vergleich ergänzt. Keine Migration erforderlich.

## 09.09.2026 – Shipping.net: Fehlende Importnummern eindeutig erklären

- Die bisherige Meldung „Adresse fehlt … Neu erkannt“ bezog sich auf eine hinterlegte Shipping.net-Kundennummer, die in der geprüften Datei fehlt, nicht auf ein fehlendes WeConnect-Unternehmen. Bericht, Kundenansicht und Benachrichtigung benennen nun diese Bedeutung ausdrücklich. Der Bericht nennt die Quelldatei und verlinkt das zugeordnete Unternehmen; eine erfundene aktuelle Abgleichzeit entfällt.
- Prüfung der gelieferten Exporte mit dem produktiven CSV-Parser: Die gemeldete Kundennummer kommt weder im Export vom 27.08. noch vom 09.09. vor; auch beide Bestandteile des gemeldeten Firmennamens fehlen. Eine direkte produktive DB-Prüfung war wegen nicht erreichbarer Verbindung nicht möglich. Exportumfang und tatsächlich eingesetzte Datei bleiben serverseitig zu prüfen.
- Regressionen sichern vorhandene lokale Firma bei fehlender Importnummer, unabhängig von Ähnlichkeitsschwellen, keine automatische Zusammenführung bei gleichem Namen/Adress-ID und anderer Kundennummer, Rückkehr der Nummer, beschädigte Zeilen sowie eindeutige und escapte Berichtsausgabe ab. Keine Änderung der Matching-Schwellen, Stammdaten oder Importfreigaben; keine Migration erforderlich.

## 09.09.2026 – Shipping.net-Kategoriefilter und Adressvergleich

- Ergebniszahlen werden direkt anwählbare Kategorien für den gesamten Testlauf/Importbericht, jeweils mit 50 passenden Zeilen pro Seite. Kategorienwechsel setzt die Seite zurück; vorgemerkte Entscheidungen bleiben auch über Kategorien hinweg erhalten. Der tatsächliche Lauf verarbeitet weiterhin die gesamte Datei, ausdrücklich in der Oberfläche erläutert.
- Importadresse und aktuelle WeConnect-Haupt-/Niederlassungsadresse stehen feldweise nebeneinander, mit sichtbaren Abweichungen, Unternehmens-UID und Link zu den Stammdaten. Vorschläge lassen sich vergleichen; Unternehmens-/Adresswechsel laden den passenden aktuellen Datensatz. Vergleichen erzeugt keine automatische Zuordnung. Fehler leeren veraltete Vergleichswerte; überholte Antworten werden verworfen.
- Bestehende Vorschauen werden über einen aus gecachten Seiten erzeugten Kategorieindex unterstützt, ohne erneuten Import. Persistierte Berichte filtern anhand ihrer JSON-Zeilenstatus. Benannter Vergleichsservice und explizit geschützte Route, gebündelte Abfragen und reine Views; keine Erweiterung des Frontcontrollers.
- Regressionen für alte/neue Vorschaucaches, Filter vor Pagination, leere Kategorien, MySQL-JSON-Pfadformen, aktuelle Haupt-/Niederlassungsdaten, fremde Adresszuordnungen, Rechte und tatsächliche Controller-Navigation ergänzt. Chromium prüft Kategorien, Entscheidungen, Adresswechsel, Fehler, überholte Antworten und mobile Darstellung; Ansichten visuell kontrolliert.
- Alle 370 PHP-Tests sowie Browser-, Syntax-, Klassenimport-, Struktur-, Routenrechte- und Monolithprüfungen erfolgreich.
- Services, Controller, Routes, Views und CSS/JS gemeinsam ausliefern; keine Migration oder zusätzliche Cronaufgabe. Details in Kapitel 21. Lokal umgesetzt, nicht deployt.

## 09.09.2026 – Neuer Shipping.net-Adressexport mit VATID

- Neue Musterdatei `addresses.20260909120949.csv` mit bestehendem Parser und Inhaltsprüfung nur lesend geprüft: 4.413 Zeilen, korrekt 28 Spalten, 4.044 befüllte VATID-Felder. Die bisherigen CSV-Strukturfehler sind behoben; VATID an dritter Position wird über den Spaltennamen erkannt.
- Schweizer UID-Schreibweise `CHE-123.456.789` gezielt normalisiert; Originalwert bleibt im Bericht, gleichwertige Aliaswerte erzeugen keinen Konflikt. Sonstige beschädigte UID-Werte werden weiterhin abgewiesen.
- Ergebnis nach Anpassung ohne produktiven Kundenabgleich: 4.288 nicht ausgeschlossene Zeilen bestehen die Inhaltsprüfung, 111 intern ausgeschlossen, 14 fehlerhaft (8 Duplikatzeilen, 5 UID-Werte, 1 fehlender Ländercode). Fehlerzeilen und Dateihash in Kapitel 21 dokumentiert.
- Neue Formatregression für VATID-Spaltenposition, führende Nullen, Umlaute, korrekt gequotete Semikolons/Anführungszeichen, Schweizer Normalisierung und UID-Konflikte erfolgreich. Bestehende Import-, Queue-, VAT- und Architekturtests ebenfalls erfolgreich. Keine echten Daten importiert oder in die Queue gelegt.
- `app/Services/ShippingnetAddressCsv.php` ausliefern; keine Migration oder neue Konfiguration. Lokal umgesetzt, nicht deployt.

## 09.09.2026 – Rücksprung zur Angebotsübersicht

- Angebotsdetailansicht zeigt „Zurück zur Übersicht“ über die globale Header-Komponente mit Pfeil nach links und sekundärer Gestaltung. Ziel ist `/admin/offers/`; der Rücksprung funktioniert auch bei direkt geöffneten Angebotslinks.
- Bestehende Strukturregression prüft Ziel und Registrierung vor dem Seitenheader. Keine Migration oder Konfiguration erforderlich; `app/Views/offers/show.php` ausliefern. Lokal umgesetzt, nicht deployt.

## 09.09.2026 – Import-Queue und globale Sysadmin-Fehlerberichte

- Testläufe und echte Shipping.net-Abgleiche aus dem Browserrequest in eine dauerhafte Dateiqueue verlagert. Minütlicher CLI-Worker, Statusanzeige mit Polling, Ergebnis-/Vorschaucache mit 50 Zeilen pro Seite, Deduplizierung, Dateihashprüfung, Wiederholung und Wiederaufnahme nach unterbrochener Archivierung. Stündlicher Eingangsscan reiht alle ausreichend alten CSV-Dateien ein. Simulation schreibt Queue/Cache, bleibt aber ohne DB- und Quelldateiänderung.
- Einstellungsseite liest Verzeichnis innerhalb der Fehlerbehandlung; ältere skalare Konfigurationswerte werden normalisiert. Datenbank-/PHP-Fehler werden mit Referenz abgefangen und global gemeldet. Die konkrete produktive Ursache des bisherigen 500ers bleibt ohne Serverlog unbestätigt.
- Globaler früher `ServerErrorMonitor` für unbehandelte Exceptions, fatale PHP-Fehler und PHP-Antworten ab Status 500. Wichtige benannte Controller geben bereits abgefangene Exceptions weiter. Geschützte atomare Diagnosequeue, bereinigte Meldungen und argumentfreie Stackframes, Referenz im Fehlerlog und bei unbehandelten Fehlern in HTML/JSON.
- Diagnoseversand an aktive Sysadmin-Benutzer, optionale Notfalladressen, bestehender PHP-/SMTP-/Graph-Systemmailtransport. Eigenständiger CLI-Worker ohne HTTP-Bootstrap/DB-Cronschlüssel; mit Env-Absender/Empfängern und lokalem Mailtransport auch ohne PDO. M365-Systemverbindung liest im Worker ihre Konfiguration über explizites PDO. Gruppierung, verzögerte Wiederholungen und ausbleibende Zustellung bleiben nachvollziehbar.
- **Begründete Bootstrap-Ausnahme:** `public/index.php` registriert ausschließlich die technische Fehlerüberwachung vor dem Autoloading und ersetzt den bisherigen lokalen Fatal-Handler. Keine Route, Fachlogik, DB-Abfrage oder fachliche Darstellung wurde dort ergänzt. Umsetzung liegt in benannten Klassen.
- Alle 366 PHP-Regressionen erfolgreich; Chromium prüft Auswahl/Seitenwechsel, Feldhöhen und Status-Polling. Lokaler echter PHP-HTTP-Test prüft 500-Status, Referenz, HTML/JSON und Maskierung. Klassenimport-, Struktur-, Routenrechte-, Monolith-, Syntax- und Diff-Prüfungen ebenfalls erfolgreich. Kein produktiver Import und keine echte Testmail.
- Betrieb: zwei zusätzliche minütliche Aufgaben einrichten (`shippingnet-companies-worker` mit bestehendem Systemschlüssel; `tools/process-system-errors.php` ohne Argument). Migration 311 bleibt Voraussetzung des Unternehmensabgleichs; Queue und Fehlerberichte brauchen keine weitere Migration. Neue Kapitel-/Env-/Cronhinweise gemeinsam ausliefern. Lokal umgesetzt, nicht deployt.

## 09.09.2026 – Unabhängiger Shipping.net-Unternehmensabgleich, Altimporte entfernt

- Neuer Adressabgleich für alle CSV-Dateinamen im Eingang `import/import_sn/adresses`: exakte BusinessPartnerNumber, persistierte Adress-ID und IsCustomer-Information, ausschließlich manuell bestätigte Kunden-/Niederlassungsanlagen, konfigurierbare Namens-/Adressvorschläge und interne Ausschlusspräfixe. Eine spätere optionale UID-Spalte ist berücksichtigt; leer/fehlend löscht keine vorhandene UID und erzeugt kein UID-Matching.
- Physische Einzelzeilen mit str_getcsv, strenge Spalten-/Quoteprüfung und Rohdatenbericht; Windows-1252 und reversibles UTF-8-Mojibake werden normalisiert. Gelieferte Beispieldatei nur lesend geprüft: 4.402 Zeilen, 269 Spaltenfehler; mit zusätzlichen Inhaltsprüfungen insgesamt 278 fehlerhafte und 92 ausgeschlossene Zeilen. Kein produktiver Kundenimport.
- Neue Superadmin-/Sysadmin-Oberfläche unter `/admin/settings/shippingnet-companies`: schreibfreier Testlauf, seitenweise Ergebnisse, Firmen-Livesuche, manuelle Zuordnung sowie separate Empfänger-/Cron-/Vorschlagseinstellungen. Simulation und Speichern sind getrennt; Entscheidungen bleiben beim Blättern erhalten. Fehlende Adressen werden am Kunden angezeigt, quittierbar und bei Wiederauftauchen automatisch aufgehoben; Berichte benachrichtigen über neue Fehlfälle.
- Eigener stündlicher Cron mit Systemschlüssel, flock-Sperre, Mindestdateialter, Erfolg-/Fehlerarchiv und Wiederholschutz. Transaktionen sichern Kunden-, Niederlassungs-, Mapping- und Laufdaten; Simulation schreibt weder Datenbank noch Dateien oder Cronstatus. Automatik initial deaktiviert.
- `ShippingnetCompanyImportService` und der generische `RevenueService` einschließlich OrgUnits-/Translogica-Import, Profilaktionen und altem Cron entfernt. Anderweitig benötigte Zuordnungen nach `CustomerExternalMappingService`, Auswertungen nach `RevenueReportingService` getrennt. Zuordnungsänderungen schreiben keine Umsatzbuchungen. Historische Tabellen bleiben, da die Buchungsdetailansicht Profil-/Dateiinformationen noch liest.
- Funktion 2 ist ausdrücklich noch offen: Die vorliegende Musterdatei enthält keine Umsätze. Kein neuer Umsatzparser oder Ersatz-Cron ohne dessen tatsächliches Format. Unabhängige Umsetzungsvorgaben und fehlende Eingabedaten in Kapitel 22 dokumentiert.
- Regressionen für schreibgesperrte Simulation, Umlaute/UID, exakte Schlüssel, Vorschläge, fehlerhafte Folgezeilen, Abwesenheitszyklen, Archivwiederholung, Locks, Rollback, Berichtsempfänger und Berechtigungen ergänzt. Chromium-Prüfung für Vorschau, Livesuche, Adressen, Entscheidungen über Seiten hinweg und mobile Feldhöhen erfolgreich.
- Alle 362 PHP-Regressionen sowie Klassenimport-, Struktur-, Berechtigungs-, Monolith- und Syntaxprüfungen erfolgreich.
- Deployment: Migration `311_shippingnet_address_reconciliation.sql`, gesamte neue Struktur und geschütztes Eingangsverzeichnis ausliefern; entfernte Dateien auf dem Server löschen und alte Umsatz-Cronaufgabe deaktivieren. Neue Handbuchkapitel 21/22, Integrations-/Cronübersicht und Env-Vorlage aktualisiert. Lokal umgesetzt, nicht deployt.

## 09.09.2026 – Ausschreibungsfilter mit Livesuche

- Suche nach Kunde, Titel und Kundennummer aktualisiert die Ausschreibungsliste nach kurzer Eingabepause. Status und Sortierung wirken sofort; Trefferzahl und beide Seitennavigationen werden gemeinsam aktualisiert. Geänderte Filter starten auf Seite 1, Kundeneinschränkung und Seitengröße bleiben erhalten.
- Überholte Suchantworten werden verworfen. Bei Fehlern bleiben die bisherigen Treffer sichtbar; „Filtern“ lädt die Seite regulär neu. Suchanfragen übernehmen ausschließlich Formularwerte, insbesondere keinen alten `send_reminders`-Aktionsparameter.
- Chromium-Regression mit tatsächlicher View und lokalen Testdaten prüft schnelle Eingaben, Umlaute, kombinierte Filter, Sortierung, Pagination, leere Ergebnisse, überholte Antworten, Fehler und regulären Submit sowie gleiche Feldhöhen und Überlauf auf Mobilgeräten. Keine produktiven Anfragen oder Mails ausgelöst.
- `app/Views/tenders/index.php` und `public/assets/admin/tender-list.js` gemeinsam ausliefern. Bestehende Controllerabfrage und Berechtigungen bleiben maßgeblich; keine Migration oder neue Konfiguration. Lokal umgesetzt, nicht deployt.

## 09.09.2026 – Kundenfilter: gemeinsame Feldhöhe und Oberkante

- Der Hilfstext direkt unter „Neukunden seit Stichtag“ verschob das Datumseingabefeld gegenüber Suche, Status und Außendienst. Der Hinweis steht jetzt unter der Filterleiste und bleibt über `aria-describedby` mit dem Datumsfeld verbunden. Die bestehenden Designsystem-Höhen gelten unverändert.
- Browserregression reproduziert die versetzte Oberkante vor der Änderung und prüft danach gleiche Oberkanten/Feldhöhen sowie weiterhin die mobilen Filter und den Export. Keine fachliche Filteränderung, Migration oder neue Konfiguration. Kundenview ausliefern und Seite neu laden; lokal korrigiert, nicht deployt.

## 09.09.2026 – Unternehmensfilter und Excel-Export ohne Umsatzabhängigkeit

- Kundenliste um Außendienst (einschließlich ohne Zuordnung und zugeordneter inaktiver Kontakte) und **Neukunden seit Stichtag** ergänzt. Stichtag prüft ausschließlich das Anlagedatum `customers.created_at` einschließlich 00:00 Uhr des gewählten Tages. Außendienst und Anlagedatum sind auch mobil sichtbar.
- Wegen unvollständiger Umsatzimporte gemäß Fachvorgabe keine Umsatzabfragen, Umsatzfilter oder Umsatzspalten in Kundenliste/Export. Alte `revenue_only=1`-Parameter und persönliche Umsatzvorgaben werden dort ignoriert; Profilhinweis angepasst.
- Deklarative GET-Route `/admin/customers/export` mit `customers.view` liefert eine echte XLSX-Datei mit allen gefilterten Unternehmen über alle Seiten, gleicher Sortierung, 15 Stammdatenspalten, fixierter Kopfzeile und Autofilter. Umlaute, führende Nullen und formelähnliche Texte bleiben erhalten. Keine Umsatzwerte.
- Listenabfrage in `CustomerListService`, Export in `CustomerListExportService`, Seitennavigation in `CustomerListPaginationRenderer` und Livesuche in `customer-list.js`. Die gemeinsame Filterrouten-Definition wird aus dem Frontcontroller nach `AdminFilterRouteService` verschoben; der globale Kompatibilitätsaufruf delegiert. Neue Filter und Tag-Arrays bleiben bei Rückkehr, Sortierung und Seitenwechsel erhalten. Livesuche aktualisiert auch Seitenzahlen und Sortierlinks; Export übernimmt aktuelle Eingaben vor Abschluss einer Suchantwort.
- Regressionen prüfen Stichtagsgrenzen, kombinierte Filter, Tags, fehlenden Außendienst, historische Kontakte, Seitengleichheit des Exports, gesperrte Umsatzabfragen, XLSX-Rücklesen, Formelschutz und Zugriffsrechte. Chromium-Prüfung mit tatsächlicher View und lokalen Daten für Desktop/Mobil sowie den Exportknopf erfolgreich. Alle 360 PHP-Regressionstests, Syntax-, Klassenimport-, Architektur- und Diff-Prüfung erfolgreich.
- Keine neue Migration oder Runtime-Quelle. ZipArchive und beschreibbares Tempverzeichnis erforderlich, wie bei bestehenden Excel-Funktionen. Auslieferungsumfang und Betriebshinweise in `01-systemueberblick.md`. Lokal umgesetzt, nicht deployt; keine produktiven Daten exportiert.

## 09.09.2026 – Außendienst-Änderungsanforderung: Absenden nach Begründung repariert

- Browserfehler reproduziert: Der globale Editor.js-Initializer ersetzte das verpflichtende Begründungsfeld durch einen Editor und versteckte die weiterhin leere `required`-Textarea. Die native Formularvalidierung blockierte den Submit, bevor der Editor seine Daten übertragen konnte.
- Begründung und Entscheidungskommentar bleiben mit `data-editorjs="off"` normale Textfelder. Die Eingabe wird als Klartext statt Editor-JSON übertragen. Auch die Entscheidungsschaltflächen behalten beim nativen Submit ihren `action`-Wert; der bisherige Editor-Submit über `form.submit()` verlor diesen Wert. Submit-Typen sind ausdrücklich gesetzt.
- Erfolgs-, Fehler- und Versandhinweise werden in diesen beiden Views nicht mehr durch kurzlebige Toasts ersetzt. Gespeicherte Anforderungen bleiben auch bei fehlgeschlagener Mailbenachrichtigung sichtbar bestätigt.
- Chromium-Regression mit tatsächlichen Views und Editor.js-/Toast-Assets: vorher verborgenes Pflichtfeld, nachher Pflichtprüfung, UTF-8-Text, CSRF/Bezug, Freigeben/Ablehnen und dauerhafte Rückmeldungen geprüft. Bestehende Service-, Zugriffs- und View-Regressionen erfolgreich. HTTP-Anfragen ausschließlich lokal abgefangen; kein produktiver Antrag oder Mailversand.
- Nur `app/Views/sales-assignment/request.php` und `review.php` ausliefern, danach Seite neu laden. Keine Migration oder Rechteänderung; definierte Entscheider und konfigurierte Empfänger bleiben maßgeblich. Lokal umgesetzt, nicht deployt.

## 09.09.2026 – Ansprechpartner bei WeMail-Zuordnung zu Leads

- Mail- und Anhangzuordnung zu bestehenden Leads enthält eine Ansprechpartner-Auswahl der gewählten Firma. Eindeutige Treffer über die genaue Absenderadresse, bei eigenen gesendeten Mails über An/CC, werden vorgeschlagen. Mehrere Kontakte mit derselben Adresse oder mehrere passende Empfänger erfordern manuelle Auswahl; die Domain allein wählt keinen Kontakt. Ohne Mailtreffer kann ein bereits vorgegebenes Leadziel seinen bestehenden Kontakt vorbelegen.
- Firmenwechsel lädt ausschließlich deren aktive, nicht gelöschte Ansprechpartner und verwirft überholte Antworten. Bewusst gewählte Kontakte bleiben bei Lead-Suche und Fehlerweiterleitung erhalten. Die leere Auswahl behält den bisherigen Lead-Ansprechpartner bei. Reine Unternehmensdokumente erhalten keine Lead-Kontaktänderung.
- `LeadMailContactService` bereitet Optionen/Vorschläge auf und prüft Firmenbindung sowie Verfügbarkeit serverseitig vor dem Import. Eine bestätigte Kontaktänderung wird im bestehenden Mailimport zusammen mit dem Verlauf transaktional gespeichert und auditiert. Andere Importaufrufer bleiben durch den optionalen Parameter unverändert.
- Regressionen für eingehende/ausgehende Mails, Mehrdeutigkeiten, manuelle Vorbelegung, Firmenwechsel, Fremd-/inaktive/gelöschte Kontakte und Rollback ergänzt. Alle 359 PHP-Regressionstests, JavaScript-Interaktionstests im DOM-Modell sowie Syntax- und Diff-Prüfung erfolgreich. Keine Migration, neue Berechtigung oder externe Runtime-Quelle. Controller, Services, View und versioniertes `wemail-assignment.js` gemeinsam ausliefern. Lokal umgesetzt; kein Deployment, kein produktiver Mailimport.

## 09.09.2026 – Vollständige und breitere Länderauswahl im SPOT-Editor

- Ursache der fehlenden Länder behoben: Der SPOT-Baustein-Editor überschrieb den vom Controller vorbereiteten Katalog durch sieben feste Länder. Bestehende und neue LTL-/FTL-Relationen sowie zusätzliche Stopps verwenden jetzt alle konfigurierten aktiven Länder. Gespeicherte Länder außerhalb des aktiven Katalogs bleiben bei der Initialisierung erhalten.
- Gemeinsames Länder-Dropdown auf mindestens 24 rem beziehungsweise die verfügbare Bildschirmbreite verbreitert. Lange Namen können umbrechen; am Bildschirmrand wird die Liste nach innen verschoben. Eingabefelder behalten ihre Formularbreite. Die bisherige Begrenzung auf 80 angezeigte Treffer entfällt.
- PHP-Regression reproduziert den vorherigen Katalogverlust und prüft UTF-8-Namen sowie Länder beim Speichern/erneuten Laden. Browserregression prüft Auswahl, Bestandsschutz, neue Stopps, mehr als 80 Länder und Dropdown-Geometrie bei Desktop- und Mobilbreiten. Alle 358 PHP-Regressionstests, der lokale Chromium-Test (1280/375/320 Pixel), Syntax- und Diff-Prüfung erfolgreich.
- View und neues Asset `offer-spot-options.js` gemeinsam ausliefern; außerdem `country-select.js`, `admin-pro.css` und `app/Admin/Layout.php` für Breite und Cache-Version. Keine Migration oder Stammdatenkorrektur erforderlich. Lokal umgesetzt, nicht deployt.

## 09.09.2026 – WeMail: Firmen-Livesuche und automatische Vorbelegung

- Firmenauswahl auf `/mail/assign` für Mail-/Anhang-Zuordnungen auf Livesuche umgestellt. Firmenname, Kundennummer, Ort/PLZ, UID und E-Mail sind durchsuchbar. Leads werden firmenbezogen gesucht und seitenweise nachgeladen; die globale Begrenzung auf die letzten 300 Leads entfällt.
- Die gewählte Mail liefert eine änderbare Firmenvorbelegung über Absender beziehungsweise Empfänger ausgehender Mails und die bestehende E-Mail-/Domain-Erkennung. Mehrere erkannte Empfängerfirmen und fehlende Treffer benötigen manuelle Auswahl; vorgegebene Ziele/Firmen haben Vorrang.
- Firma/Lead werden bei Suchtextänderungen zurückgesetzt; veraltete Antworten werden ignoriert. Serverseitige Prüfung verhindert Import in einen firmenfremden oder gelöschten Lead. Nachricht und Postfachkontext bleiben erhalten.
- Neuer deklarativer GET-Endpunkt `/mail/assign/search` mit `customers.edit`; Datenzugriff und Auswahlregeln in benannten Services, Darstellung in View/Asset. Keine Monolith-Erweiterung, Migration oder neue externe Runtime-Quelle. Handbuch `03-microsoft-365.md` ergänzt.
- PHP-Regressionen für Erkennung, Mehrdeutigkeiten, Firmen-/Leadfilter, Pagination, Vorbelegung, Graph-Leseparameter, Rechte und View-Escaping; JavaScript-Tests für Tastaturzugriff, überholte Antworten, Firmenwechsel, Fehler und Seitenwechsel ergänzt. Alle 357 PHP-Regressionstests, JavaScript-Interaktionstests, Syntax-, Klassenimport-, Routenrechte- und Architekturprüfung erfolgreich. Nicht deployt, kein produktiver Import.

## 09.09.2026 – Lead-Detailansicht: fehlende PDO-Übergabe bei Ländernamen

- TypeError aus Fehlerreferenz `LEAD-20260909-085541-8a83002f` lokal reproduziert: Die innere Länderfunktion übernahm die PDO-Verbindung der Adressfunktion nicht.
- Adressaufbereitung in `LeadAddressOptionsService` mit ausdrücklicher PDO-Übergabe ausgelagert. Kunden- und Wenzel-Adressen im `LeadController` verwenden denselben geprüften Service. Keine neue Fachlogik im Frontcontroller oder in Übergangs-Handlern.
- Regressionen prüfen Umlaute, Länder aus der übergebenen Datenbank, inaktive Länder, unbekannte/leere Länder, aktive und fremde Unteradressen sowie beide Controller-Aufrufer. Weitere anonyme Funktionen unter `app/` auf denselben fehlenden PDO-Kontext geprüft, ohne zusätzliche Treffer. Alle 356 PHP-Regressionstests sowie Syntax-, Klassenimport- und Architekturprüfung erfolgreich.
- Controller und neuen Service gemeinsam ausliefern; keine Migration oder Änderung bestehender Leads erforderlich. Betriebshinweis in `01-systemueberblick.md`; lokal korrigiert, nicht deployt.

## 09.09.2026 – Outlook-Beschreibung mit Firmen-/Ansprechpartnerdaten und Links

- Alle übertragenen Lead-Termine, Angebotsversand-Einträge und Wiedervorlagen enthalten kompakte Unternehmens- und Ansprechpartnerdaten sowie Links zu Firma, Ansprechpartner und Lead. Bestehende Beschreibungen/Angebotslinks bleiben erhalten. Die vorherige Entfernung interner Terminlinks ist auf Fachwunsch aufgehoben; bei Einladungen gehört der Block zur gemeinsamen Beschreibung.
- Datenzugriff und Textdarstellung liegen in `LeadCalendarContactService` und `LeadCalendarDescriptionRenderer`. Nur der im Lead hinterlegte Ansprechpartner derselben Firma wird geladen. Fehlende Zuordnungen bleiben verständlich, ohne erfundene Kontaktdaten oder ungültige Stammdatenlinks.
- Ansprechpartnerwechsel ist Bestandteil des Terminsnapshots und löst die bestehende Synchronisation aus. Unveränderte Termine und Massen-Resync behalten den Schutz vor erneuten Teilnehmermails. Bestandsdaten werden bei der nächsten tatsächlichen Übertragung ergänzt.
- Regressionen für echte Graph-POST-/PATCH-Payloads über kontrollierten Transport, Umlaute, Firmenzuordnung, fehlende Daten, Angebot/Wiedervorlage und Änderungserkennung ergänzt. Alle 355 PHP-Regressionstests sowie Syntax-, Klassenimport- und Architekturprüfung erfolgreich. Keine Migration, neue Konfiguration oder externe Runtime-Quelle; kein Deployment und keine produktive Outlook-Übertragung. Betriebsdetails in `03-microsoft-365.md`.

## 09.09.2026 – Monolith-Pakete 19–21: UID, Werkzeuge und Benutzer

- UID/VAT-Normalisierung, VIES-/HMRC-Adapter, Vergleich, Ergebnisablage und Monatsbericht getrennt; Aufrufer in Kunden-, Anfrage-, Import- und Monatsprüfungen umgestellt. HMRC-Verschlüsselung bleibt kompatibel; der zusätzliche Prozesscache für Token entfällt zugunsten der bestehenden verschlüsselten Datenbankablage.
- Dashboard-Begrüßungen/-Einstellungen, Referenzdaten, Länder/Regionen, Adresssuche und Ladezeitfenster in Dienste, Renderer/Views und Assets ausgelagert. Routenlöschung prüft die Kundenbindung im Service; Formulare erhalten vorbereitete Katalogdaten.
- Microsoft-Login, Sitzung, Einladungen, Gerätebindung, Profil, Benutzer/Rollen, Neuzuordnung und Impersonation verwenden benannte Abläufe. Sysadmin-/Benutzer-/Außendienstrechte und persönliche Benachrichtigungseinstellungen übernommen; Controller prüfen Zugriff und CSRF.
- Einladung und Gerätefreigabe werden atomar verbraucht. Wiederholungen werden abgewiesen, Ablagefehler rollen den Verbrauch zurück. Eine neue Microsoft-Anmeldung entfernt alte Kontofreigaben vor den Sicherheitsfaktoren.
- 127 globale Funktionen / 2.842 Funktionszeilen und 15 Übergangs-Handler entfernt. Frontcontroller: 4.748 → 1.750 Zeilen, 221 → 94 Funktionen; 11 Handler bleiben, 618 Routen unverändert. Architekturprüfung und Zerlegungsplan aktualisiert; nächste Pakete 22–24.
- Sieben neue Tests; alle 354 Regressionstests, PHP-Syntax, Klassenimporte, deklarative Rechte und Architekturschranke erfolgreich. SQLite mit angepasster MySQL-Syntax, kontrollierte HTTP-/Graph-Adapter und echte WebAuthn-/OpenSSL-Registrierung; keine produktiven Provideraufrufe oder Live-MySQL-/Browserabnahme.
- Keine neue Migration/Konfiguration/Runtime-URL. Klassen, Views, Aufrufer, Frontcontroller sowie `country-regions.js` und `loading-schedule.js` gemeinsam ausliefern. Rückfall auf die vorherige vollständige Anwendungsversion. Nicht deployt; Details in `01-systemueberblick.md`.

## 09.09.2026 – Ausschreibungs-Upload: native Dateityperkennung korrigiert

- Fehlenden Import der PHP-Klasse `finfo` im `TenderDocumentService` ergänzt. Nach der Auslagerung suchten Dokument- und Chatanhang-Uploads die Klasse fälschlich unter `App\Services` und brachen ab.
- Laufzeitregression reproduziert den Klassenfehler vor der Korrektur. Danach werden ein PDF einschließlich Umlauten, Originalbytes und Zuordnung gespeichert sowie unerlaubte Dateitypen bei Dokumenten und Chatanhängen abgewiesen. Der Test isoliert die HTTP-Uploadgrenze und Schema-/Aktivitätsabhängigkeiten; Dateityperkennung, Dateispeicherung und Dokument-SQL werden ausgeführt.
- Keine Migration, neue Konfiguration oder Änderung an Zugriffsrechten. Lokal geprüft; nicht durch den Assistenten auf Produktion eingespielt.

## 08.09.2026 – Persönliche E-Mail-Schalter und PDF-Vorbelegung

- Drei neue Kundenaktivitätsmeldungen: Angebot angelegt, Lead angelegt, Lead geändert. Empfänger ist der aktive Benutzer zum Standard-Außendienst des Kunden; explizite Kontaktverknüpfung vor E-Mail-Rückfall. Doppelte Kunden-/Lead-Verantwortlichenmeldungen werden vermieden.
- Persönliche Schalter für insgesamt 22 Mailarten, darunter Versandkopie, Freigaben, Portalreaktionen, Reminder, Ausschreibungen, Preisanfragen, Außendienst-Änderungsanforderungen, Verbesserungsvorschläge und automatische Berichte. Pflege im eigenen Profil und separat in der Benutzerverwaltung, geschützt durch `users.manage`, CSRF und Sysadmin-Kontenschutz. Standard ohne gespeicherte Vorgabe: ein.
- PDF-Anzeige für neue Ansprechpartner-Zuordnungen aus Benutzervorgabe; bestehende oder bewusst geänderte Sichtbarkeit bleibt erhalten. Rollen-/Zuordnungsrechte bleiben unabhängig.
- Vorhandene Tabelle `user_preferences` (Migration 299), keine neue Migration/Konfiguration/Runtime-URL. Sicherheits-, ausdrücklich versendete Kunden- und Testmails bleiben außerhalb der persönlichen Benachrichtigungsfilter. Details unter `20-benutzer-benachrichtigungen.md`.
- Neue Logik in benannten Services, Controller und View; Verbesserungsvorschlagsmails aus dem Frontcontroller ausgelagert, dort nur Kompatibilitätsaufrufe. Keine Bootstrap-Ausnahme und keine neue Fachlogik in Übergangs-Handlern. Regressionen für Präferenzspeicherung/Rollback, Zugriffsrechte, Empfängerfilter, Versandunterdrückung, Kundenereignisse und PDF-Bestandsschutz ergänzt.
- Alle 346 PHP-Regressionstests, Syntaxprüfung der 45 betroffenen PHP-Dateien, Klassenimporte, deklarative Berechtigungen und Monolith-Schranke erfolgreich. PDF-Ausblendung bleibt von Benachrichtigungsempfängern unabhängig; gespeicherte ausgeblendete Bereichsleiter werden nicht erneut als automatisch fehlend ergänzt. Lokal mit SQLite und kontrollierten Mailtransporten geprüft; kein Deployment oder produktiver Microsoft-/MySQL-Test.

## 08.09.2026 – Außendienst-SQL für Klaus Kurzmann vorbereitet

- `outputs/ad_zuordnung_klaus_kurzmann.sql` für 20 Firmen mit 20 UIDs erstellt. Zielkontakt 14 als Klaus Kurzmann in der Oberfläche bestätigt. Da dessen Außendienst-Häkchen bisher nicht gesetzt ist, enthält die SQL-Transaktion zunächst die gezielte Aktivierung von `is_sales=1`; Bereichsleitung und Benutzerrechte bleiben erhalten.
- Alle UID-Treffer einschließlich Mehrfachtreffern werden zugeordnet. Kontaktfreigabe, Wiederholbarkeit und UID-Normalisierung getestet. SQL noch nicht durch den Assistenten ausgeführt; Betriebsanleitung ergänzt.

## 08.09.2026 – Außendienst-SQL für Michael Pink vorbereitet

- `outputs/ad_zuordnung_michael_pink.sql` aus 53 Firmenzeilen mit 52 unterschiedlichen nicht leeren UIDs erstellt. Zielkontakt 4 (Michael Pink) in der Oberfläche als aktiv und für Außendienst freigegeben bestätigt; Benutzerrolle und Kontaktklassifikation bleiben unverändert.
- Alle UID-Treffer einschließlich Mehrfachtreffern werden berücksichtigt; HTML-codierte Leerzeichen werden normalisiert. Eine Firma ohne UID bleibt ausgenommen. Regression erfolgreich; SQL noch nicht durch den Assistenten ausgeführt.

## 08.09.2026 – Benutzer-ID und Außendienst-Kontakt-ID korrigiert

- Browserprüfung des tatsächlichen phpMyAdmin-Ergebnisses: 146 Unternehmen gefunden, 0 geändert. Kontakt-ID 14 gehört Klaus Kurzmann; die Benutzerseite bestätigt für Bernhard Sardelic Benutzer-ID 14 und verknüpfte Kontakt-ID 11. Damit war die Identitätsprüfung des Zielkontakts der verbleibende Blocker.
- Beide SQL-Zuordnungsdateien und Diagnose auf Kontakt-ID 11 berichtigt. Regression verwendet die bestätigte Kontaktkonstellation. Anleitung um reale Trefferzahlen und Identitätsunterscheidung bereinigt. Korrigierte Datei vom Assistenten nicht auf der Zieldatenbank ausgeführt.

## 08.09.2026 – HTML-codierte Leerzeichen beim UID-Abgleich berücksichtigen

- Konkreter Fehlerfall `ATU49975601&#x20;`: Der bisherige SQL-Abgleich entfernte nur echte Leerzeichen. `ad_zuordnung2_bernhard_sardelic.sql` normalisiert nun HTML-codierte Leerzeichen vor der Entfernung von Trennzeichen auf beiden Seiten; alle passenden Unternehmensdatensätze erhalten weiterhin Kontakt-ID 14.
- Regressionen für den gemeldeten Fall, weitere Leerzeichenkodierungen, UID-Mehrfachtreffer und abweichende UIDs erfolgreich. Reine Diagnose `ad_zuordnung2_pruefung.sql` ergänzt. SQL nicht auf der Zieldatenbank ausgeführt; Versionsvoraussetzung und Betriebsanleitung dokumentiert.

## 08.09.2026 – Neue Außendienst-Liste AD_Zuordnung2.csv

- Separate SQL-Datei `outputs/ad_zuordnung2_bernhard_sardelic.sql` aus allen 159 Firmenzeilen der neuen zweispaltigen Quelle erstellt. Alle UID-Treffer einschließlich mehrfach vorhandener Unternehmens-UIDs erhalten Kontakt-ID 14; drei Quellfirmen ohne UID bleiben ausgenommen.
- Übernahme und Abgleichlogik geprüft; SQL nicht auf der Zieldatenbank ausgeführt. Anleitung in `19-ad-zuordnung-csv.md` ergänzt.

## 08.09.2026 – Alle Unternehmensdatensätze mit passender UID zuordnen

- SQL für Bernhard Sardelic (Kontakt-ID 14) korrigiert: Gemäß Vorgabe wird jeder Unternehmensdatensatz mit einer UID aus der CSV-Registernummer zugeordnet. Die bisherige Einschränkung auf genau einen Datenbanktreffer entfällt; Mehrfachtreffer werden vollständig berücksichtigt. Keine Ersatzsuche über Namen oder TL-Nummern.
- Wiederholung ändert bereits korrekt zugeordnete Unternehmen nicht. Leere und nicht gefundene UIDs bleiben in der Ausnahmeliste. SQL weiterhin nur erstellt, nicht auf der Zieldatenbank ausgeführt.

## 08.09.2026 – SQL für Außendienst-Zuordnung nach UID vorbereitet

- `outputs/ad_zuordnung_bernhard_sardelic.sql` aus 159 Firmenzeilen der AD-Liste erstellt: eindeutiger UID-Abgleich über die CSV-Registernummer und Zuordnung zu Bernhard Sardelic (Kontakt-ID 14), einschließlich Kontrolle fehlender beziehungsweise mehrdeutiger Treffer. Drei Firmen besitzen keine UID in der Quelle.
- Ausführung und Grenzen in `19-ad-zuordnung-csv.md` beschrieben. SQL nicht auf der Datenbank ausgeführt; die Verbindung ist derzeit nicht erreichbar.

## 08.09.2026 – Fehlenden Unternehmensaußendienst ergänzen

- Innendienst und andere Benutzer mit Kundenbearbeitungsrecht können einen Standard-Außendienst ergänzen, solange beim Unternehmen „Kein Standard-Außendienst“ gespeichert ist. Auswahl in Bearbeitungsformular und Detailansicht freigegeben; bestehende Zuordnungen bleiben durch die bisherigen Änderungsrechte geschützt.
- Beide Speicherwege verwenden eine bedingte Aktualisierung für leere/0-Zuordnungen. Auch veraltete Formulare überschreiben keine inzwischen gespeicherte Person. Die Detailaktion speichert Innendienst und Außendienst gemeinsam in einer Transaktion. Gültige aktive Kontakte bleiben Voraussetzung.
- Regressionen für leere und 0-Zuordnungen, ungültige Kontakte, veraltete Formulare, geschützte Entfernung/Ersetzung und ausdrücklich berechtigte Benutzer ergänzt. Keine neue Migration oder Einstellung.

## 08.09.2026 – Pflichtfelder in zugeklappten Kundenbereichen

- Die Kundenformularprüfung öffnet den Bereich eines ungültigen Pflichtfelds bereits beim nativen `invalid`-Ereignis. Das erste ungültige Feld erhält Fokus und wird in die Bildschirmmitte gescrollt; die Browserfehlermeldung bleibt aktiv. Dadurch ist insbesondere die fehlende Außendienst-Auswahl trotz zunächst zugeklapptem Angebotsbereich erreichbar.
- JavaScript-Regression für Öffnen verschachtelter Bereiche, Fokus, Scrollen, mehrere Pflichtfehler und wiederholte Speicherversuche erfolgreich; bestehende Pflichtauswahl- und Formularstrukturtests sowie PHP-Syntax erfolgreich. Keine Migration oder Konfiguration erforderlich.

## 08.09.2026 – Pflichtauswahl Außendienst bei Kundenneuanlage

- Das Feld startet mit „Bitte wählen“. Vor dem Anlegen muss der Benutzer ausdrücklich „Kein Standard-Außendienst“ oder einen gültigen aktiven Außendienstkontakt auswählen. Browser und Formularservice prüfen die Auswahl; fehlende, ungültige oder inzwischen deaktivierte Kontakte verhindern das Speichern.
- Bei Validierungsfehlern werden die Formularwerte über die bestehende Wiederherstellung erhalten. Bestehende Kunden und deren Änderungsrechte bleiben unverändert. Keine Migration oder Konfigurationsänderung. Regression für Pflichtauswahl, explizite Leerauswahl und Kontaktvalidierung ergänzt.

## 08.09.2026 – Kontrollprotokoll für Kundenneuanlagen

- Separate Superadmin-Liste unter **Kunden → Neuanlageprotokoll**, deklarativ geschützte GET-Route `/admin/customers/creation-log`, eigener Controller, Service und View. Vorhandene Anlageereignisse mit Datum, Ersteller, Kundennummer und Kundenlink; 50 Einträge pro Seite. Neue manuelle Anlagen bewahren Name und Nummer als Momentaufnahme.
- Verwendet `audit_logs` ohne neue Migration oder Konfiguration. Bestehende Aufbewahrung gilt; nicht protokollierte Altanlagen/Importe werden nicht rückwirkend ergänzt. Kein separater Freigabestatus.
- Regressionen für Zugriffsschutz, Ereignisfilter, Sortierung, Seitennavigation, gelöschte Kunden/Benutzer, Momentaufnahmen, HTML-Escaping und leere Liste ergänzt.

## 08.09.2026 – Außendienst bei Kundenneuanlage

- Benutzer mit Kundenbearbeitungsrecht können bei der Neuanlage den Standard-Außendienst auswählen und speichern, auch ohne separates Außendienst-Änderungsrecht. Die Freigabe gilt für das Formular und beide Speicherpfade; nur gültige aktive Außendienstkontakte werden übernommen.
- Nach der Anlage gelten weiterhin die bestehenden Änderungsrechte beziehungsweise der Anforderungsablauf. Keine Migration oder neue Einstellung erforderlich. Regression für die Neuanlage und bestehende Zuordnungsschutztests geprüft.

## 08.09.2026 – Monolith-Pakete 16–18: Mail/WeMail, Kalender und Kundenstamm

- 128 globale Funktionen entfernt (13 Mail, 52 Kalender, 63 Kunden/Kontakte), insgesamt 2.618 Funktionszeilen. Frontcontroller von 7.443 auf 4.748 Zeilen und von 349 auf 221 Funktionen verkleinert. Keine neue Fachlogik im Frontcontroller, keine Bootstrap-Ausnahme; Routen/Rechte unverändert. Architekturprüfung und Zerlegungsplan fortgeschrieben, Pakete 01–18 lokal abgeschlossen.
- Mailimport, Quellreferenzen, Kundenzuordnung, Entwurfsversand, Anhänge, Nachrichtenaktionen und Darstellung getrennt. Import-ID immer aus dem Quelldatensatz statt aus einer durch Audit beeinflussbaren letzten Insert-ID. MIME/Unicode, vorhandene Import-Wiederholungsregeln und Kontrolle unsicherer Versandversuche erhalten.
- Kalender in Schema-/Teilnehmer-/Datum-/Zuordnungs-/Kategorie-/Subscription-/Delta-/Wiedervorlagen-/Synchronisationsdienste geteilt. HTTP-Aktionen, Webhook und Cron separat; Verbindungsschema unabhängig von Leadtabellen. Webhook-State wird exakt verglichen; Graph-Zeitbudget wird wiederhergestellt. Kalenderwerte werden vor den betroffenen Ansichten geladen.
- Kunden-/Kontaktregeln, Hierarchie, Adressen, Nummern und Zugangscodes ausgelagert. Kundenformular und Detaildaten verwenden explizite Eingaben; Darstellung ohne PDO-Zugriffe. Kundenschlüssel und Microsoft-Token behalten Format und Ableitung, verwenden die übergebene PDO-Verbindung. Kundenzugangsschema wird je Verbindung initialisiert.
- Sieben neue Verhaltenstests; alle 339 Testdateien, Syntax, Klassenimporte, deklarative Zugriffsregeln und Architekturprüfung erfolgreich. SQLite, kontrollierte Graph-Adapter, Unicode-/Rendering-/MIME-/DST-/Konflikt-/Wiederholungs- sowie bestehende Rechte-/CSRF-/PDF-Regressionen. Keine produktive MySQL-/Microsoft-Abnahme und kein Deployment.
- Keine neue Migration, Konfiguration oder externe Runtime-URL. Zusammengehörige Klassen/Views, Frontcontroller und sämtliche Aufrufer gemeinsam ausliefern; Rückfall auf die vorige vollständige Anwendungsversion. Außendienst-Berechtigungen, Benutzerkonfiguration und Position des Anforderungsbuttons bleiben erhalten.


## 07.09.2026 – Monolith-Pakete 13–15: Portal, Reminder und Lead-Grundlagen

- 88 globale Helfer entfernt (22 Portal, 34 Reminder, 32 Lead). Frontcontroller von 9.391 auf 7.443 Zeilen und von 437 auf 349 Funktionen verkleinert; keine neue Fachlogik oder Bootstrap-Ausnahme. Zerlegungsplan und Architekturprüfung fortgeschrieben; Pakete 01–15 lokal abgeschlossen.
- Portalroute, Token-/Datenzugriff, Kundenaktionen und Darstellung getrennt. Antworten und Verlauf transaktional; Archive/Benachrichtigungen nach Commit. Wiederholte Annahmen bleiben ohne doppelte Folgeaktionen. Tokenvergabe übernimmt bei Konkurrenz den gespeicherten Wert; fehlende Angebote erhalten keinen Token. Downloadstatus wird unter Sperre neu gelesen und kann keine inzwischen erfolgte Annahme überschreiben. Öffentliche Assets und administratives Downloadprotokoll haben getrennte Daten-/HTTP-Grenzen.
- Reminder-Einstellungen, Planung, reine Termin-/Statusentscheidungen, Versand und Diagnose ausgelagert. Wochenendregeln, Wiederholungen und Erfolg nach Mailübergabe bleiben erhalten. Tagespreis-Ablehnungen prüfen weitere Kandidatenseiten und respektieren konkurrierende Statusänderungen.
- Lead-Schema/-Kataloge, Inhalte/Datumswerte, Verlauf/Kommentare, Dokumentablage/-zugriff, Benachrichtigung und PDF getrennt. Angebotskommentare verwenden die neuen Grundlagen. Verlauf und Leadstatus gemeinsam gespeichert; Ersteller-/Adminrechte unverändert. Statuswerte vor Views vorbereitet, Editor.js und Umlaute erhalten. Dokumentpfade begrenzt, neue Dateien bei Insertfehler entfernt, Dokument-IDs unabhängig von Audit-Inserts ermittelt; Schema-Bereitschaft je PDO.
- Zehn neue Testdateien; alle 332 Regressionstests sowie PHP-Syntax, Klassenimporte, deklarative Berechtigungen und Architekturprüfung bestanden. SQLite, kontrollierte Mailadapter und echte mPDF-Berichte mit angehängten Seiten/Originaldateien; kein Live-MySQL-/Microsoft-Test, echter Mailversand oder Deployment.
- Keine neue Migration, Konfiguration oder Runtime-URL. Klassen, Views, Routentabelle und sämtliche Aufrufer gemeinsam ausliefern; Rückfall durch vorherige vollständige Anwendungsversion. Mailimport und Kalender bleiben Pakete 16–17. Außendienst-Zuordnungsrechte und der unter dem Auswahlfeld platzierte Anforderungsbutton bleiben erhalten.


## 07.09.2026 – Position der Außendienst-Änderungsanforderung

- „Änderung anfordern“ steht in Kundenansicht, Kundenformular und Angebotsformular direkt unter der jeweiligen Außendienst-Auswahl. Sichtbarkeit und Berechtigungen bleiben unverändert.

## 07.09.2026 – Außendienst-Rechte je Benutzer, Administration getrennt

- Korrektur der vorangegangenen Umsetzung: Ausschließlich explizit definierte aktive Benutzer ändern Außendienst-Zuordnungen, entscheiden Anforderungen und verwenden die Sammelübernahme. Superadmin/Sysadmin und `sales.assignments.edit` allein gewähren kein Änderungsrecht.
- Pflege unter **Benutzerverwaltung → Benutzer bearbeiten → Außendienst-Zuordnungen**: Änderungsrecht und Empfang von Änderungsanforderungen je Benutzer. Eigenes Formular und deklarative POST-Route, ausschließlich Superadmins/Sysadmin mit Benutzerverwaltung; der besondere Schutz für Sysadmin-Konten bleibt erhalten. Allgemeine Benutzerbearbeitung verändert diese Werte nicht.
- Anforderungsbearbeitung unter `/admin/sales-assignment-requests` von der geschützten Konfiguration getrennt. Benachrichtigung geht an einen definierten berechtigten Benutzer; Entfernen/Sperren entzieht Zugriff, Entfernung des Empfängers löscht dessen Auswahl. JSON-Einstellwert `sales_assignment_access`; alte Superadmin-Auswahl und Rollenberechtigung werden nicht übernommen. Keine zusätzliche Migration; Migration 310 bleibt für die Anforderungstabelle erforderlich und unverändert.
- Betroffene Benutzerdarstellung aus dem Übergangs-Handler in `UserEditPageService` und Views ausgelagert; Geräteabfragen vor der View. Neue Verarbeitung in benannten Services/Controller, keine neue Fachlogik im Frontcontroller oder Übergangs-Handler. Bestehende Geräte-/2FA-Darstellung und Benutzerformularziele bleiben erhalten.
- Regressionen für unberechtigte Administratoren, definierte normale Benutzer, manipulierte Konfiguration, Sysadmin-Kontenschutz, Widerruf, gesperrte Konten, Empfängerwechsel, atomare Konfiguration und Benutzerformular ergänzt. Alle 322 Testdateien, Syntax-, Klassenimport- und Architekturprüfung erfolgreich. Lokal mit SQLite und kontrolliertem Versand geprüft, keine echten Mails und kein Deployment.

## 07.09.2026 – Geschützte Außendienst-Zuordnungen und Änderungsanforderungen

- Neue Berechtigung `sales.assignments.edit`: Nur Super-/Sysadmins und ausdrücklich berechtigte Benutzer ändern Außendienst bei Kunden und Angeboten. Allgemeine Bearbeitungsrechte reichen nicht; deaktivierte Formulareingaben werden serverseitig abgesichert. Innendienst und andere Kontaktrollen bleiben separat bearbeitbar.
- Neue Angebote, Kopien und Versionen übernehmen den gültigen Kundenaußendienst; ebenso ein Kundenwechsel und fehlende Zuordnungen beim Speichern. Vorhandene Zuordnungen bleiben bei gewöhnlichen unberechtigten Änderungen erhalten. Keine pauschale Änderung bestehender Angebote.
- Innendienst kann mit Begründung eine neue Zuordnung oder deren Entfernung anfordern. Unter **Einstellungen → Außendienst-Zuordnungen** bestimmt ein Superadmin den aktiven Superadmin für Benachrichtigungen und bearbeitet Anforderungen. Keine automatische Empfängerwahl; fehlende Konfiguration oder Versandfehler bleiben sichtbar, Anforderungen erhalten. Kundenfreigaben ändern den Standard, nicht bestehende Angebotszuordnungen.
- Freigaben prüfen den aktuellen Zustand und die Angebotssperre. Entscheidung und Zuordnung sind transaktional; erneute Entscheidungen und veraltete Anforderungen werden abgewiesen. Audit protokolliert Konfiguration, Anforderung und Entscheidung. Neue Logik liegt in benanntem Controller, Services und Views; kein Wachstum in `public/index.php` oder Übergangs-Handlern.
- Migration `310_sales_assignment_requests.sql` vor Nutzung ausführen; danach Empfänger und gegebenenfalls Rollenberechtigung konfigurieren. Die Migration weist die Berechtigung keiner gewöhnlichen Rolle automatisch zu. Bestehender Systemmailversand, keine neue externe Runtime-URL und keine neuen Secrets.
- Vier neue Regressionstestdateien plus angepasste Integrationsfälle für Kopien, Kundenaktionen und Kontaktzuordnungen. Alle 321 Testdateien, Syntax-, Klassenimport- und Architekturprüfung erfolgreich; JavaScript-Syntax und fünf Fälle der Kundenübernahme separat geprüft. Lokal mit SQLite und kontrolliertem Mailtransport geprüft; keine echten Benachrichtigungen, kein Live-MySQL-Test und kein Deployment.

## 07.09.2026 – Monolith-Pakete 10–12: Signaturen, Freigaben und Angebotsversand

- 46 weitere globale Helfer entfernt: 30 für zentrale Signaturen, 14 für Freigaben und zwei für Versandstatus/Originalmailablage. Frontcontroller: 9.391 Zeilen / 437 Funktionen; 926 Funktionszeilen entfernt und überzählige Leerzeilen bereinigt. Keine neue Fachlogik im Frontcontroller oder in Übergangs-Handlern.
- Signaturwerte, Feldregeln, Vorlagen, Benutzer-/Firmenrückfälle, AD-Import und System-App-Writeback verwenden getrennte Dienste. Einstellungen und Benutzeransicht haben eigene Views. Bestehende Rechte, Queue-Zustände, Tokenablage, Logoabmessungen und UTF-8-Ausgabe bleiben erhalten.
- Freigaben trennen Schema/Daten, transaktionale Entscheidung, Protokoll und Benachrichtigung. Alle/Any, Superadmin-Freigabe und Legacy-Einzelzuordnung bleiben erhalten. Statuswechsel und Zurücksetzen bisheriger Freigaben erfolgen atomar; Benachrichtigungen und PDF-Archiv folgen nach dem Commit. Freigabekommentare werden in Anforderungsmails HTML-escaped ausgegeben.
- Angebotsversand trennt HTTP, Vorbelegung, Auftrag, Hauptversand, Protokoll, Benutzerkopie, Außendienst und Archiv-/Lead-Folgen. Hauptversand wird vor Folgeaktionen protokolliert; Kopier-, Archiv-, Lead- und Protokollfehler führen zu keinem erneuten Hauptversand. Protokoll-/Verarbeitungsfehler erhalten einen Hinweis in der Angebotsansicht. Linkmails haben im Versandprotokoll keinen Dateianhang; der separate PDF-Archivstand bleibt bestehen.
- Originalmails erhalten eindeutige, exklusiv angelegte Dateien unter dem bisherigen Projektpfad. Inhalt, SHA-256 und Unveränderlichkeitskennzeichen bleiben erhalten; Audit-Inserts beeinflussen die zurückgelieferte Dokument-ID nicht. Fehlerbereinigung entfernt ausschließlich die neue Datei.
- Sieben neue Regressionstests; alle 317 Testdateien, Syntax-, Klassenimport- und Architekturprüfung erfolgreich. SQLite, kontrollierte Graph-/Transportantworten und PDF-Daten; keine echten Mails, kein Live-MySQL-/Microsoft-Test und kein Deployment. Keine neue Migration, Konfiguration oder externe Runtime-URL. Zusammengehörige Dienste, Views und Aufrufer gemeinsam ausliefern; 01–12 lokal abgeschlossen, nächste Pakete 13–15.

## 07.09.2026 – Monolith-Pakete 07–09: Vorlagen, Microsoft und Mailtransport

- 124 globale Funktionen ausgelagert; `public/index.php` von 12.746 auf 11.059 Zeilen und von 607 auf 483 benannte Funktionen reduziert. Vorlagendaten/Editor.js/Darstellung, Microsoft-Verbindungen/Tokens/Postfächer und Mailtransport liegen in getrennten Klassen. Alle Aufrufer einschließlich Tools, Kalender, Einladungen, Formular-, Lead- und Angebotsmails umgestellt; keine neue Fachlogik im Frontcontroller oder in Übergangs-Handlern.
- Mailvorlagen-Einstellungen und Mailkontenverwaltung erhalten explizite PDO-/Benutzer-/Eingabeparameter; Controller übernehmen Zugriff, CSRF und Antworten. Bestehende getrennte Empfänger für Anfragen/Bestellungen samt Validierung bleiben erhalten. OAuth-HTTP-Ablauf in `LeadMicrosoftOAuthController` zusammengeführt; `LeadMicrosoftOAuthService` entfernt. Vorschauen und Verbindungswerte werden vor den betroffenen Views vorbereitet.
- Graph-HTTP-, PHP-mail- und SMTP-/Socketadapter sind austauschbar. To/CC/BCC, Reply-To, Sent-Items, PDF-Bytes, MIME, Inline-CIDs, TLS und Fehlerweitergabe sind geprüft. Kalender-Zeitbudget, parallele GETs und Sitzungscache bleiben erhalten. System- und Benutzerverbindungen sowie persönliche und gemeinsame Postfächer behalten getrennte Rechte und Tokenablagen; bestehendes Verschlüsselungsformat, Legacy-Übergang und Einstellungen bleiben gültig.
- Microsoft-Verbindungs-ID über die gespeicherte Kontoidentität ermittelt, damit Audit-Inserts die Postfachzuordnung nicht verfälschen. Editor.js-Ersetzung auch für Angebots-/Signaturvorlagen gegen Anführungszeichen abgesichert. Gemeinsames SMTP dedupliziert Empfänger über To/CC/BCC und behandelt partielle Socket-Schreibvorgänge. Zwei Einstellungs-Schreib-/Typhelfer aus Paket 24 in `OfferSettingStore` übernommen.
- Sieben neue Regressionstests; alle 310 Testdateien bestehen, ebenso Syntax-, Klassenimport- und Architekturprüfung. Zusätzlich 130 Vorher/Nachher-Vergleiche für Aufbereitung, MIME, Adressen und Scopes sowie Verbindungs-/Postfachdaten verglichen. Lokal mit SQLite und kontrollierten Netzwerk-/Versandadaptern geprüft; keine echten Mails, kein Live-MySQL-/Microsoft-Test und kein Deployment.
- Plan und Betriebshandbuch aktualisiert: 01–09 lokal abgeschlossen, 10–25 offen. Alle neuen Klassen und Aufrufer gemeinsam ausliefern; alte globale Funktionsaufrufe entfallen ohne Wrapper. Keine neue Migration, Konfiguration oder externe Runtime-URL. Globale Einstellungsleser, zentrale Signatur-/Kontaktwerte, Lead-/Kalender-Schema und Kunden-Schlüsselableitung bleiben ausdrückliche Grenzen späterer Pakete.

## 07.09.2026 – Getrennte Formular-Empfänger für Anfragen und Bestellungen

- Zwei wartbare E-Mail-Felder unter Mailvorlagen → Externes Formular: `public_request_request_internal_to` für Anfragen und `public_request_order_internal_to` für Bestellungen. Der Versand verwendet die normalisierte Formularart, auch bei Bestellungen aus dem Kundenzugang.
- `PublicRequestSettingsService` übernimmt die Empfängerauswahl. Leere Felder fallen auf die bisherige gemeinsame Adresse, anschließend Reply-To bzw. technischen Absender zurück; niemals auf die Adresse der anderen Formularart. Kundenbestätigungen bleiben unverändert.
- Beide Felder werden vor dem Speichern serverseitig validiert. Regressionstest um getrenntes Speichern/Anzeigen, Versandadressauswahl, Validierung beider Felder und Rückfallregeln erweitert. Keine neue Route, Migration oder externe Runtime-URL; kein Deployment.

## 07.09.2026 – Empfänger-Adresse des externen Formulars

- Maileinstellungen enthalten einen direkten Einstieg „Externes Formular → Empfänger-Adresse bearbeiten“. Die bestehende Einstellung `public_request_internal_to` wird unter Mailvorlagen → Externes Formular gepflegt und weiterhin beim Versand neuer Anfragen/Aufträge verwendet.
- E-Mail-Eingabe und serverseitige Validierung vor allen Schreibzugriffen; ungültige Eingaben zeigen eine Fehlermeldung und erhalten die Formularwerte. Leere Eingaben behalten den bisherigen Rückfall auf Reply-To bzw. technische Absenderadresse.
- Berechtigung `settings.mail` und CSRF-Prüfung bleiben erforderlich. Keine neue Migration, Runtime-URL oder Änderung am Frontcontroller. Regressionstest für Validierung, Speichern und erneutes Anzeigen mit isolierter Datenbankgrenze ergänzt.

## 06.09.2026 – Monolith-Pakete 04–06: Nummern, PDF-Archive und Angebotshelfer

- 44 globale Helfer mit 896 Zeilen entfernt; Frontcontroller jetzt 12.746 Zeilen / 607 benannte Funktionen. Nummernvergabe, Versionen/Duplikate, Archive/Anhänge, Kooperationen, Spot-Disponenten, Fracht-/Lademittelkatalogreste, Beladungsarten und JSON-Preisanpassungen liegen in benannten Klassen. Alle Aufrufer umgestellt; Katalog-/Vorschauwerte vor den betroffenen Views vorbereitet. Keine neue fachliche Logik im Frontcontroller oder in Übergangs-Handlern.
- Reservierungen und Kopien behalten Transaktionsbesitz, Zählersperren, Versionsfamilien und bisherigen Kopierumfang. PDO, Benutzer und fachliche Eingaben werden ausdrücklich übergeben. Der benötigte Einstellungs-Upsert und verbindungsbezogene Metadatenzugriff sind als gemeinsame Grundlage aus Paket 24 vorgezogen.
- PDF-Archivdownload korrigiert: gespeicherte relative Pfade werden gegen das Projektverzeichnis statt gegen `app/` aufgelöst. Archivgrenze, PDF-Signatur und SHA-256 sichern die Auslieferung ab. Gemeinsame `PdfResponse` trennt Binärausgabe von Datenbeschaffung und entfernt störende Ausgabepuffer. Fehlerseiten und Kooperationshinweise liegen in Teilviews.
- Kooperationsverwaltung in Controller, Daten-/Schema-/Nummern-/Vorlagen-/PDF-Dienste und Renderer getrennt. Annahmeprüfung, einzigartige Vereinbarung pro Angebot, Duplikatbehandlung, Audit, Briefpapier und Unterschriften bleiben erhalten. Disponenten-Rückfallregeln, inaktive Benutzer, deutsche Lademittel-/Beladungsbezeichnungen und historische JSON-Preisformate sind abgesichert.
- Zehn neue Regressionstests; alle 302 Testdateien bestehen. Zusätzlich Vorher/Nachher-Vergleiche für 500 Angebotsnummernformate, 24 KV-Formate, 120 JSON-Preisfälle, 36 Beladungsfälle, sechs Unterschriften und zwölf Kopierabläufe einschließlich Datenbank/Audit. Syntax-, Klassenimport- und Architekturprüfung bestehen. Tests lokal mit SQLite und isolierten HTTP-/PDF-Grenzen; kein Live-MySQL-/produktiver PDF-/Browser-Test und kein Deployment.
- Zerlegungsplan und Betriebshandbuch aktualisiert; Pakete 01–06 lokal abgeschlossen, 07–25 offen. Neue Klassen/Views und Aufrufer gemeinsam ausliefern. Bestehende Migrationen 174/177 und Runtime-Schemarechte bleiben erforderlich; keine neue Migration, Konfiguration oder externe Runtime-URL.

## 06.09.2026 – Monolith-Pakete 01–03: Status, Ablehnung und Bearbeitungssperren

- Statuskatalog, Standardbefüllung und Darstellung liegen in `OfferStatusService`, `OfferStatusSchemaService` und `OfferStatusRenderer`. Die Statusverwaltung delegiert Laden/Speichern an Services; Statusanzeigen und Formularauswahl werden vor den Views vorbereitet. Historische Aliase, unbekannte/inaktive Werte, benutzerdefinierte Bezeichnungen und Rückfallauswahl bleiben erhalten.
- `OfferRejectionService` und `OfferRejectionSchemaService` übernehmen Auswahl, aktive Grundprüfung, Initialisierung und Katalogspeicherung. Die Initialisierung erfolgt verbindungsbezogen, auch vor einer Katalog-POST-Speicherung; historische Angebotsbegründungen bleiben erhalten. Die vorhandene Transaktions- und Fehlerbehandlung der Katalogschreibung wird beibehalten.
- `OfferEditLockService`, `OfferEditSchemaService` und der angepasste `OfferEditGuard` trennen Status- und Versandfreischaltung. `OfferEditAccess` übernimmt HTTP-Bestätigungsparameter, Benutzer und Weiterleitungen; Renderer und zwei Teilviews übernehmen Sperrhinweise. Statussperren bleiben wirksam, spätere Kundenereignisse können erneut sperren. Wiederholte ausdrückliche Freischaltungen behalten ihre erneute Zeit-/Benutzer- und Audit-Schreibung. Routen und Berechtigungen bleiben unverändert.
- 23 globale Funktionen mit 299 Zeilen entfernt; `public/index.php` sinkt von 13.941 auf 13.642 Zeilen (651 benannte Funktionen verbleiben). Sämtliche Aufrufer einschließlich verbleibender Reminder-/Portal-/Freigabehelfer sind umgestellt. Zerlegungsplan, Betriebshandbuch und Architektur-Schranke sind aktualisiert; keine neue Migration, Einstellung oder externe Runtime-URL. Neue Klassen/Teilviews und umgestellte Aufrufer gemeinsam ausliefern.
- Vier neue Regressionstests und angepasste bestehende Tests: alle 292 erfolgreich. Vorher/Nachher-Vergleiche bestätigen 19 Schlüssel, sechs Katalogzustände, 114 Status-Badges, 1.368 Sperrentscheidungen, 76 Sperrhinweise, 18 Freischaltfälle einschließlich Datenbank-/Audit-Zustand und acht URL-Aufbereitungen. Syntaxprüfung aller 42 betroffenen PHP-Dateien, Klassenimportprüfung und Architektur-Schranke bestehen. Lokal mit SQLite und isolierten Integrationsgrenzen geprüft; kein Live-MySQL-/produktiver Browser-/PDF-Test und kein Deployment.

## 06.09.2026 – Gesamtplan für die weitere Monolith-Zerlegung

- `_docs/monolith-zerlegungsplan.md` dokumentiert den geprüften lokalen Bestand: 13.941 Frontcontroller-Zeilen, 674 benannte Funktionen, 611 GET-/POST-Routen und 26 Übergangs-Handler mit 2.484 Zeilen. Die 288 erfolgreichen Regressionstests stammen aus dem letzten vollständigen Lauf nach der Papierkorb-Auslagerung; für diese reine Dokumentationsänderung wurde keine neue Fachtestsuite ausgeführt.
- 25 priorisierte Pakete beschreiben Zuständigkeiten, Abhängigkeiten, Abnahme und Auslieferung. Der Plan beginnt mit Statuskatalog, Ablehnungsgründen und Bearbeitungssperren und umfasst auch bereits ausgelagerte Controller/Services mit verbleibender Fachlogik. Microsoft-/Mail-/Kalender- und Datenbankintegration erhalten ausdrückliche Prüfgrenzen. Lokale Änderungen und produktive Auslieferung werden getrennt verfolgt.
- Die ursprüngliche Struktur-Roadmap ist als historische Planung gekennzeichnet und mit dem neuen Plan verknüpft; Systemüberblick und Controller-Hinweise sind aktualisiert. Kennzahlen, relative Dokumentlinks und Diff-Formatierung geprüft. Keine Runtime-, Schema- oder Konfigurationsänderung und kein Deployment.

## 06.09.2026 – Angebotspapierkorb ausgelagert

- `OfferTrashService` übernimmt Ausblenden, Wiederherstellen und gefilterte Listen-/Zählabfragen; `OfferVisibilitySchemaService` kapselt die vorhandene Spalten-/Indexinitialisierung mit verbindungsbezogenen Metadatenprüfungen. PDO und Benutzer werden ausdrücklich übergeben. Fünf globale Helfer samt Dokumentationsblock mit 92 Zeilen entfallen; `public/index.php` sinkt von 14.033 auf 13.941 Zeilen. Wiederholte Aktionen, Begründungskürzung, Zeitstempel, Audit-Ereignisse und der Erhalt aller verknüpften Daten behalten ihr bisheriges Verhalten.
- `OfferTrashRenderer` und zwei Teilviews übernehmen Papierkorbhinweise und Fehlerseiten. Der Controller delegiert fachliche Papierkorb-Abfragen an den Service und übergibt vorbereitete Anzeigen, CSRF-HTML und Seitennavigation an die Listenview. Routen, `offers.view`, CSRF-Prüfung und Weiterleitungen bleiben erhalten. Neue Klassen/Teilviews, Listenview, beide umgestellten Aufrufer und Frontcontroller gemeinsam ausliefern. Keine neue Migration, Einstellung oder externe Runtime-URL.
- Fünf neue Regressionstests sichern Speicherung/Audit, wiederholte Aktionen, Umlaute/Escaping, Teil-Schemata und Fehler, getrennte PDO-Verbindungen, Such-/Statusfilter, Seitennavigation sowie die tatsächlichen Hide-/Restore-/Listenrouten einschließlich Zugriff und CSRF ab. 144 Speichervergleiche und 54 HTML-Vergleiche der Papierkorbhinweise gegen die bisherigen Helfer sind identisch. Zwölf vollständige Listenansichten sind ebenfalls identisch; lediglich die prozesslokalen Zähler in Pagination-Element-IDs werden beim Vergleich normalisiert. Alle 288 PHP-Regressionstests, die Syntaxprüfung der 17 betroffenen PHP-Dateien, Klassenimportprüfung und Architektur-Schranke bestehen. Betriebshandbuch und Architektur-Schranke sind erweitert. Lokal mit SQLite und isolierten Integrationsgrenzen geprüft; kein Live-MySQL-Test und kein Deployment.

## 06.09.2026 – Angebotsnotizen und Kommentar-Leads ausgelagert

- `OfferNoteService` übernimmt Notizschema, Speicherung und Lesen; `OfferCommentService` übernimmt Textnormalisierung, Lead-Erstellung und Kommentarabfragen. Benutzer und Angebots-URL werden an der HTTP-Grenze ermittelt und ausdrücklich übergeben. Lead/Historienschreibung, Linkprüfung, Rückfälle und Audit-Ereignisse behalten ihr bisheriges Verhalten. Neue Metadatenprüfungen verwenden die übergebene PDO-Verbindung. Sechs globale Helfer samt Dokumentationsblöcken mit 196 Zeilen entfallen; `public/index.php` sinkt von 14.229 auf 14.033 Zeilen.
- `OfferShowDataService` lädt die Chronik vor dem Rendern. `OfferCommentRenderer` und `offers/comments.php` übernehmen den vollständigen Kommentarbereich; die Hauptview erhält fertiges HTML und Zähler. Formularaktionen, Darstellung, Kontrast, Editor.js-Altdaten, Leertexte und Zeilenumbrüche bleiben erhalten. Neue Klassen und Teilview, umgestellte Services/Controller, Angebotsview und Frontcontroller gemeinsam ausliefern. Keine zusätzliche Migration, Konfiguration oder externe Runtime-URL.
- Fünf neue Regressionstests prüfen Text/HTML, Notiz-/Lead-Speicherung, Benutzer- und Angebotszuordnung, Rückabwicklung bei Schreib-/Linkfehlern, Lesefilter, ältere Tabellenstrukturen, getrennte Datenbankverbindungen, Chronikdarstellung und beide echten HTTP-Routen einschließlich Zugriff, CSRF und Weiterleitungen. Bestehende Struktur- und Kontrasttests prüfen jetzt die neue Teilview. 518 Speichervergleiche gegen die bisherigen Helfer ergeben identische Rückgaben/Fehler, Datenbankzustände und Audit-Ereignisse; zufällige Quellenreferenzen werden für den Vergleich normalisiert. 111 Text-/HTML-Vergleiche und 112 Vergleiche des vollständigen Kommentarbereichs sind ebenfalls identisch. Alle 283 PHP-Regressionstests, Syntaxprüfung, Klassenimportprüfung und Architektur-Schranke bestehen. Lokal mit SQLite und isolierten Lead-Schema-/Audit-Grenzen geprüft; kein Live-MySQL-Test und kein Deployment.

## 06.09.2026 – Stapelung bei Lastverteilungsrichtwerten

- Fehler reproduziert: 33 EUP und 40 Halbpaletten mit je 120 cm Höhe, 500 kg Gewicht/Auflast und Richtwert `16000;24000;600;750` ergaben nur 33 EUP, weil die Bereichseinhaltung vor der geladenen Menge bewertet wurde.
- Geladene Menge/Volumen erhalten Vorrang vor optionalen Richtwerten; Abweichungen bleiben ausgewiesen. Nutzlast, Öffnungshöhe und Stapelgrenzen gelten weiterhin. Regression erwartet bei 24 t Nutzlast 33 EUP und 15 Halbpaletten einschließlich Stapelung.

## 06.09.2026 – Spartenlogik aus dem Frontcontroller ausgelagert

- `OfferBlockSectorService` übernimmt Auswahl, Namen, Codebildung und Mehrfachzuordnungen; `OfferBlockSectorSchemaService` kapselt die vorhandene Kataloginitialisierung. PDO wird ausdrücklich übergeben, Metadaten werden verbindungsbezogen frisch geprüft. Neun globale Helfer mit 136 Zeilen entfallen; `public/index.php` sinkt von 14.365 auf 14.229 Zeilen. Historische Rückfallwerte, inaktive Zuordnungen, Reihenfolge, Einzelspalte/Zuordnungstabelle und bestehende Fehler-/Transaktionsbehandlung bleiben erhalten.
- Bibliothek, Vorlagenverwaltung, Angebotsauswahl und Leistungsverwaltung verwenden vorbereitete Spartenwerte. Die Bibliothek referenziert bei vorhandener Spartentabelle ohne alte Einzelspalte keine fehlenden SQL-Joins mehr. Beide neuen Klassen, umgestellte Services/Controller, vier Views und Frontcontroller gemeinsam ausliefern; keine zusätzliche Migration oder Konfiguration.
- Vier neue Regressionstests prüfen Umlaute/Escaping, aktive und inaktive Sparten, Duplikate, Rückfallwerte, Teil-Schemata, getrennte PDO-Verbindungen, Schemaänderungen, idempotente Initialisierung, Schreibfehler und Rollback sowie echte Bibliotheks-/Vorlagenansichten, Leistungsfilter und Angebotsauswahldaten. 2.856 direkte Vergleiche mit den bisherigen sieben Lese-/Schreib-/Codehelfern liefern identische Ergebnisse, Warnungen und Datenbankzustände. Zehn vollständige Bibliotheksansichten und zwei Vorlagenansichten sind im Vorher/Nachher-Vergleich identisch. Alle 278 PHP-Regressionstests, PHP-Syntaxprüfung, Klassenimportprüfung und Architektur-Schranke bestehen. Lokal mit SQLite geprüft; kein Live-MySQL-Test und kein Deployment.

## 06.09.2026 – Zahlenformate in Lastverteilungsrichtwerten

- Lastbereiche akzeptieren deutsche/österreichische Tausendergruppierung mit Punkt oder Leerzeichen (auch geschützte Leerzeichen) und Dezimalkomma. Ungültige Zahlen nennen Zeile und Feld. Fehlerhafte Gruppierungen werden weiterhin abgelehnt.
- Regressionen für gruppierte Zahlen, unveränderte Zahlenwerte und präzise Fehlermeldungen bestanden.

## 06.09.2026 – Editor-JSON nach Trailerauswahl behoben

- Hinweise und Lastbereiche verwenden einfache Textfelder ohne globale Editor.js-Initialisierung. Bereits gespeichertes Editor-JSON wird beim Lesen und Speichern als Klartext behandelt; leere Dokumente ergeben keinen Hinweis. Keine Datenmigration notwendig.
- Regressionen prüfen leere und befüllte Altdaten, Fahrzeugauswahl/-bearbeitung sowie Lastbereiche aus Editor-Absätzen.

## 06.09.2026 – Lastverteilung als optionale Planungshilfe

- Lastverteilungsbereiche können ohne Fahrzeug-/Herstellernachweis erfasst und berechnet werden. Quelle/Notiz ist optional; Eingabe und Ergebnis kennzeichnen die Bereiche als Richtwerte.
- Plausibilitätsprüfungen für Zahlen und Bereiche bleiben erhalten. Regression prüft Bereichsabgleich ohne Nachweisreferenz. Keine Datenbankmigration erforderlich.

## 06.09.2026

- Fachtyp- und Kategoriezuordnung der Angebotsbausteine ausgelagert: `OfferBlockCategoryService` übernimmt Ableitung und Bezeichnung der technischen Klasse, feste Systemkategorien, Prüfung aktiver Kategorien und Synchronisierung gespeicherter Bibliotheksklassen. Die Schema-Vorprüfung verwendet jetzt dieselbe ausdrücklich übergebene PDO-Verbindung wie die Datenabfragen und Updates, ohne verbindungsübergreifenden Tabellen-Cache oder globale Spaltenprüfung. Historische Gruppen-/Codeprioritäten, der Rückfall auf `terms`, feste Kategorien ohne aktiven Katalogeintrag und die bisherige Transaktionssteuerung bleiben erhalten. `OfferBlockCatalogDataService` bereitet Klassenbezeichnungen und Kategorie-Vorgaben für die Bibliotheksview vor; Listenklasse aus gespeicherter Konfiguration und Formularklasse aus erkanntem Editortyp bleiben getrennte historische Ableitungen. Fünf globale Helfer und sechs Dokumentationszeilen entfallen: `public/index.php` sinkt von 14.468 auf 14.365 Zeilen (103 Zeilen weniger, davon 97 Funktionszeilen). Neuen Service, beide Katalogservices, Bibliotheksview und Frontcontroller gemeinsam ausliefern. Keine neue Migration, Einstellung oder externe Runtime-URL für diesen Schnitt.
- Regression geprüft: Drei neue Tests sichern historische Kategorien und Prioritäten, feste/inaktive/fehlende Kategorien, parametrisierte Abfragen, idempotente Synchronisierung, deaktivierte/gelöschte Einträge, unveränderte Felder und Zeitstempel, getrennte PDO-Verbindungen, nachträglich verfügbare Spalten, Metadaten-/Schreibfehler und Rollback ab. Die Bibliotheksprüfung lädt echte Daten und rendert die vollständige View einschließlich fester/freier Kategorieauswahl, UTF-8/Escaping, Filtern und gelöschten oder fehlenden Bearbeitungs-IDs. Alle 274 PHP-Regressionstests einschließlich der bestehenden PDF-Tests, Syntaxprüfung und Architektur-Schranke bestehen. 9.641 direkte Vergleiche der fünf bisherigen Helfer liefern für die unveränderten Abläufe identische Rückgaben, Ausnahmen, Warnungen und gespeicherte Zustände; zehn zusätzliche vollständige Bibliotheksvergleiche bestätigen identische Daten, HTML und Synchronisierungsergebnisse. Die lokalen Datenbanktests verwenden SQLite; kein Live-MySQL-Test und kein Deployment durchgeführt.

- Ladeplaner auf Grundlagen der Ladungssicherung für Österreich/EU überarbeitet: echte Querreihen statt versetzter Bahnen, niedrigeren Schwerpunkt bei gleicher Ladungsmenge bevorzugen, konservative Schwer-unten-Regel und Varianten mit begrenzter Stapelung. Neuer `TrailerSecuringAssessmentService` berechnet Schwerpunkt einschließlich Drehung/exzentrischer Einzellagen, prüft hinterlegte Lastverteilungsbereiche, weist Bodenlücken aus und zeigt offene Sicherungsnachweise. Kein automatischer Status „ladungssicher“. Fahrzeugnachweise und Lastbereiche werden mit Migration `309_transport_securing_profile.sql` ergänzt; neue Services, Views und Assets gemeinsam ausliefern. Fachliche Quellen und Grenzen sind in `_docs/trailer-ladungssicherung-grundlagen.md` und im Betriebshandbuch dokumentiert.

- Staffel- und Tabellenverarbeitung ausgelagert: `OfferBlockTextParser` übernimmt strukturierte Textzeilen, Währungsbereinigung, Staffel-/Pipe-Zeilen, Bearbeitungstexte und Staffelköpfe. Zwei zuvor identische Zeilenparser verwenden dieselbe Klassenmethode. Bausteindaten, Bausteinbearbeitung, Bibliotheksverwaltung, PDF-Inhaltsprüfung und beide Bearbeitungsviews rufen die Klasse direkt auf. Sieben globale Helfer mit 105 Zeilen entfallen; `public/index.php` sinkt von 14.573 auf 14.468 Zeilen. Historische Editor.js-Importe, fünfteilige Treibstoffstaffeln, Dreiergruppen und unvollständige Restzeilen, gemischte Zeilenreihenfolge, leere Spalten, Dezimalkommas, Nullwerte, UTF-8 und die bisherigen Regeln für Tabellenköpfe bleiben erhalten. Neue Klasse, sechs umgestellte Aufruferdateien und Frontcontroller gemeinsam ausliefern. Keine neue Migration, Einstellung oder externe Runtime-URL für diesen Schnitt.
- Regression geprüft: Zwei neue Tests sichern Parser-Grenzfälle sowie Bibliotheks-/Instanzübernahme, Bearbeitungstext, JSON-Rücklesen und HTML-/Klartextausgabe ab. Bewusst geleerte Staffeltabellen bleiben leer; separat gespeicherter Bausteintext bleibt bei allgemeinen Staffeln wie bisher sichtbar, einschließlich dort verbliebener Importtexte. Test-Bootstraps verwenden den echten Parser. Alle 270 PHP-Regressionstests, Syntaxprüfung und Architektur-Schranke bestehen. 2.466 direkte Vergleiche über die sieben bisherigen Helfer liefern identische Rückgaben, Ausnahmen und Warnungen. 18 PDF-Fälle mit 43 Seiten (13 mPDF- und fünf native Fälle) sind text- und pixelidentisch; geprüft wurden reale Datenabfragen, gespeicherte Zustände und HTML sowie Editor.js-Altdaten, Treibstoffstaffeln, gemischte Zeilen, Vorlagenrückfälle, leere Staffeln, Umlaute, Bearbeitungstexte, manuelle Umbrüche und 125-zeilige Staffeln. Darstellung visuell geprüft. Lokale Datenbanktests verwenden SQLite; kein Live-MySQL-Test und kein Deployment durchgeführt. Die schon vorher vorhandene PHP-Deprecation beim Laden von `SimplePdf::text()` bleibt unverändert.

- Ladepriorität präzisiert: große Palettengrundflächen zuerst, Reihen möglichst breitenfüllend ausrichten, kleinere Bodenpaletten anschließend hinter dem großen Abschnitt. Seitliche Reststreifen neben großen Paletten werden nicht mehr mit kleineren Bodenpaletten belegt. Die Verdichtung bewahrt diese Abschnittsfolge. Ein neuer Regressionstest prüft gedrehte große Paletten mit 240 cm Reihenbreite und nachfolgende kleine Stapel.

- Ladeplanung verdichtet tatsächliche Palettengrundflächen nach der Platzaufteilung in Längs- und Querrichtung. Vermeidbare Lücken entfallen; ausschließlich explizite Zwischen-/Randabstände aus dem Formular werden berücksichtigt (Standard jeweils 0 cm). Komplette Stapel bleiben unverändert, Restflächen durch Mischmaße können verbleiben. Die 45 Mischladungsszenarien prüfen zusätzlich Kontakt bzw. exakt vorgegebenen Abstand in beiden Richtungen.

- Bausteinerkennung und Logistik-Kindzuordnung weiter aus dem Monolithen gelöst: Sieben Erkennungs-/Codehelfer liegen im bestehenden `OfferBlockEditorRegistry`, Typbezeichnungen und die Menge strukturell geeigneter Kind-IDs im `OfferLogisticsContextService`. Historische Feldrückfälle, Codes, der Gruppentippfehler `services_additioal` sowie die unterschiedlichen Prioritäten für Frachtmatrix, Spot, Destination, Laufzeit und Zusatzleistungen bleiben erhalten. Alle Produktionsaufrufer verwenden die Klassen direkt; überholte `function_exists`-Prüfungen entfallen. Der unbenutzte, stets leere Helfer für konkurrierende Zuweisungen wurde entfernt. Zehn globale Funktionen mit 109 Zeilen entfallen; `public/index.php` sinkt von 14.682 auf 14.573 Zeilen. Erweiterte Klassen, umgestellte Aufrufer/Views und Frontcontroller gemeinsam ausliefern. Keine neue Migration, Einstellung oder externe Runtime-URL für diesen Schnitt.
- Regression geprüft: Zwei neue Tests sichern historische Erkennungsfelder, leere/NULL-Werte, Code-/Editorprioritäten, Gruppentippfehler, Matrixausschlüsse, Beschriftungen, feste fachliche Elternzuordnung und eindeutige positive Kind-IDs ab. Test-Bootstraps verwenden die echte Registry statt vereinfachter Klassifikationshelfer; FTL-Testdaten tragen nun die für ihre historische Erkennung nötige Frachtbezeichnung. Alle 268 PHP-Regressionstests, Syntaxprüfung und Architektur-Schranke bestehen. 35.431 direkte Helfervergleiche sowie 4.415 Strukturklassifikationen gegen den Stand vor dieser Auslagerung sind identisch, ohne Warnungen. 26 PDF-Fälle mit 71 Seiten (mPDF und nativer Rückfall) sind text- und pixelidentisch; einschließlich Umlauten, Kontaktpflege, mehrerer Logistikgruppen, Tagespreisen, historischen Bausteinen, breiten/längeren Frachtmatrizen und manuellen Seitenumbrüchen. Darstellung visuell geprüft. Die lokale Prüfung verwendet SQLite; kein Live-MySQL-Test und kein Deployment durchgeführt. Die bereits vorher vorhandene PHP-Deprecation beim Laden von `SimplePdf::text()` bleibt unverändert.

- Stapeldarstellung erweitert: anklickbare Bodenplätze öffnen eine räumliche Detailansicht mit proportionalen Grundflächen und Höhen. Daneben stehen die Lagen in physischer Reihenfolge von oben nach unten mit Bezeichnung, Gewicht, Einzelhöhe und kumuliertem Höhenbereich. Auswahl auch per Tastatur und Bodenplatz-Dropdown möglich. Neue View `tools/trailer-loading-stack.php` sowie aktualisierte CSS-/JS-Assets gemeinsam ausliefern.

- Mischstapel sind direkt im Ladeplan sichtbar: Farbbänder und Positionsfolge zeigen alle Lademittel von unten nach oben. Eine Lagenauswahl zeigt jede Einheit mit ihrer tatsächlichen Grundfläche; auch kleinere obere Lademittel werden dargestellt. Frontend-Asset und neue View `tools/trailer-loading-plan.php` gemeinsam ausliefern.

- Installationsprüfungen und Erstbelegung der Angebotsbausteine ausgelagert: `OfferBlockReadinessService` prüft Basistabellen, Editor-Spalten und Vorlagensatz-Tabellen über eine ausdrücklich übergebene PDO-Verbindung. Die Vorlagensatzprüfung verwendet keine verbindungsübergreifend zwischengespeicherten Tabellen-Ergebnisse mehr. `OfferBlockPrerequisites` übernimmt die bisherigen HTTP-Abbrüche einschließlich Verbindungsfehlern; zwei eigene Views enthalten die bisherigen Installationshinweise. Angebotsansicht und Ladeprüfung erhalten vorbereitete Prüfergebnisse. `OfferBlockTemplateService` ergänzt fehlende aktive Pflichtbausteine; `OfferBlockInstanceService` übernimmt die einmalige Standardbelegung mit expliziter Benutzer-ID. Bestehende Instanzen einschließlich deaktivierter und historischer NULL-Aktivitätswerte verhindern weiterhin die erneute Erstbelegung. Acht globale Funktionen und ihre beiden Dokumentationszeilen entfallen; `public/index.php` sank von 14.785 auf 14.682 Zeilen (103 Zeilen weniger, davon 101 Funktionszeilen). Neue Klassen, beide Installations-Views, erweiterte Services und alle umgestellten Angebots-/Einstellungs-/Diagnose-Aufrufer einschließlich Frontcontroller gemeinsam ausliefern. Für diesen Schnitt sind keine neuen Migrationen, Einstellungen oder externen Runtime-URLs erforderlich.
- Regression geprüft: Drei neue Tests sichern vollständige und unvollständige Schemata, jede erforderliche Tabelle und Editor-Spalte, getrennte PDO-Verbindungen, nachträglich installierte Vorlagentabellen, Metadaten-/Verbindungsfehler, HTTP-Abbruch und Installationshinweise, vorbereitete Diagnosewerte samt UTF-8/Escaping, Pflichtbausteinauswahl, Seitenhinweise, Reihenfolge, explizite Benutzer-IDs, wiederholte Initialisierung, bestehende deaktivierte Instanzen, Rollback und Schreibfehler ab. Nummerierungs- und Textvorlagen-Controllertests verwenden die echten Bereitschaftsprüfungen mit vollständiger Teststruktur; CSRF-Abweisungen erreichen weiterhin keine Speicherung. Alle 266 PHP-Regressionstests, Syntaxprüfung, Klassenimporte und Architektur-Schranke bestehen. 206 direkte Vergleiche über die sechs Servicefunktionen liefern für die unveränderten Abläufe identische Rückgaben, Ausnahmen, Warnungen und gespeicherte Zustände. Acht zusätzliche Prozessvergleiche der beiden HTTP-Grenzen bestätigen identische Ausgaben und Abbrüche bei vorhandenem/fehlendem Schema sowie Metadaten- und Verbindungsfehlern. Die Datenbanktests liefen lokal mit SQLite; ein Live-MySQL-Test wurde nicht ausgeführt.

- Palettenanordnung korrigiert: Die Ladeplanung füllt zuerst freie Plätze über die Trailerbreite, bevor sie weiter in Längsrichtung plant. Bei gleicher geladener Menge und gleichem Volumen wird die kürzere belegte Ladelänge bevorzugt. Die irrtümliche Änderung der Seitenbreite wurde zurückgenommen.

- Neues Tool Trailerauslastung mit mehreren Ladungspositionen, Drehfreigaben, Mischstapeln, Restmengen, Variantenvergleich und grafischem Ladeplan. Transportverwaltung speichert Trailer/Anhänger einschließlich Innenmaßen, Nutzlast und getrennten lichten Heck-/Seitenöffnungen. Zugriff auf den Rechner für angemeldete Benutzer; Fahrzeugpflege mit `transport.manage` (initial Admin/Superadmin/Sysadmin). Neue Migration `308_transport_vehicles.sql` vor Nutzung der Fahrzeugverwaltung per CLI ausführen. Keine Schemaänderungen im HTTP-Request, keine neuen externen Runtime-URLs oder PHP-Abhängigkeiten. Details und Berechnungsgrenzen: [Transportverwaltung und Trailerauslastung](18-transportverwaltung-trailerauslastung.md).

- Einrichtung und Zuordnung der Kontaktbausteine ausgelagert: `OfferContactCatalogService` übernimmt die bestehende Anlage und Aktualisierung von Kontaktgruppe und Auftragskontakt im Bausteinkatalog. `OfferContactBlockService` ergänzt fehlende Kontakt-Unterbausteine und übernimmt die Kontaktquellen einer Angebotsvorlage. Beide verwenden die übergebene PDO-Verbindung; neue Angebotsinstanzen erhalten die ausdrücklich übergebene Benutzer-ID. Deaktivierte und durch Vorlagenausschlüsse unterdrückte Kontakte werden nicht automatisch neu angelegt. Katalogvorgaben, historische Aktivitätsregeln, erhaltene JSON-Felder und Fehlerbehandlung bleiben kompatibel. Vier globale Funktionen entfallen; `public/index.php` sank von 15.017 auf 14.785 Zeilen (232 Zeilen weniger). `OfferPdfDataService::rows()` erhält jetzt die Benutzer-ID als zusätzliches Argument. Beim Deployment den neuen Katalog-Service, den erweiterten Kontaktbaustein-Service, Angebotsaktionen/-wartung, PDF-Datenservice, PDF-Service, Diagnose-Service, `OfferController` und Frontcontroller gemeinsam ausliefern, damit Vorschau, nativer PDF-Modus, Mailanhang, Kooperations-PDF und Diagnose dieselbe Signatur verwenden. Neue Migrationen, Einstellungen oder externe Runtime-URLs sind für diesen Schnitt nicht erforderlich.
- Regression geprüft: Zwei neue Tests prüfen reale Kataloganlage/-aktualisierung, Kategorienrückfälle, optionale Altspalten, wiederholte Aufrufe ohne Duplikate, explizite Verbindungen und Benutzer-IDs, Angebotsgrenzen, deaktivierte und ausgeschlossene Kinder, Vorlagenübernahme, historische NULL-Aktivitätswerte, ungültiges JSON sowie Rollback und Schreibfehler. Der PDF-Datentest verwendet die echte Kontaktinitialisierung einschließlich eines tatsächlich scheiternden Schreibvorgangs; die übrigen PDF-Bausteine bleiben dabei ladbar. Alle 260 PHP-Regressionstests, Syntaxprüfung, Klassenimporte und Architektur-Schranke bestehen. 372 direkte Vergleiche über die vier entfernten Funktionen bestätigen identische Rückgaben, Ausnahmen, Warnungen und gespeicherte Zustände. Zwölf mPDF-Szenarien liefern identische geladene Daten und HTML-Ausgaben; drei Native-Szenarien identische PDF-Binärdaten. In beiden Modi liefen die tatsächliche Kontaktinitialisierung und Datenladung. Die geprüften Katalog-, Instanz- und Kontaktzuordnungsdaten stimmen überein; variable Katalog-Zeitstempel wurden im PDF-Vergleich ausgeblendet und separat im direkten Funktionsvergleich geprüft. Alle 40 PDF-Seiten stimmen in Text, Seitenzahl und gerenderten Pixeln überein. Umlaute, führende PLZ-Nullen, Vorlagenausschlüsse, fehlende/deaktivierte Kinder, mehrere Kontaktgruppen, manuelle Seitenumbrüche und die Kombination mit einer Frachtmatrix wurden geprüft; repräsentative Seiten zusätzlich visuell. Die Datenbanktests liefen lokal mit SQLite, ohne Live-MySQL-Test.

- Bausteininstanzen und Bearbeitungsstatus ausgelagert: `OfferBlockInstanceService` übernimmt gespeichertes JSON, Einzelwertänderungen und Instanzanlage aus Vorlagen. `OfferBlockEditStatusService` bündelt Optionen, Normalisierung, Bezeichnungen, Vorbelegung und die Übertragung eines Vorlagenstatus auf dessen aktivierte Instanzen. Instanzabfragen einschließlich optionaler Spalten verwenden die ausdrücklich übergebene PDO-Verbindung; Anlage und Statusübertragung erhalten die Benutzer-ID ausdrücklich. Zahlungsbedingungen, Kontaktplatzhalter, Layoutvorgaben, historische Spalten und bisherige Fehlerbehandlung bleiben kompatibel. Das Status-Badge liegt im `OfferBlockRenderer`; der Frachteditor erhält gespeicherte Instanzdaten einmalig vorbereitet vom Controller. Neun globale Funktionen entfallen; `public/index.php` sank von 15.213 auf 15.017 Zeilen (196 Zeilen weniger). Beim Deployment beide neuen Services, den erweiterten Renderer und sämtliche umgestellten Aufrufer einschließlich beider Views und Frontcontroller gemeinsam ausliefern. Neue Migrationen, Einstellungen oder externe Runtime-URLs sind nicht erforderlich.
- Regression geprüft: Zwei neue Tests prüfen reale Instanzanlage und JSON-Änderungen, Umlaute, erhaltene unbekannte Felder, ungültiges JSON, Zahlungsbedingungen, Kontaktgruppen/-platzhalter, Layoutvorrang, explizite Verbindungen und Benutzer-IDs, optionale Altschema-Spalten, Statusprioritäten, gezielte Statusübertragung über Angebotsgrenzen sowie Rollback und Fehlerbehandlung. Die bestehenden Matrix-/PDF-Tests verwenden die neuen Services. Alle 258 PHP-Regressionstests, Syntaxprüfung, Klassenimporte und Architektur-Schranke bestehen. 672 direkte Vergleichsfälle über alle neun übernommenen Funktionen bestätigen identische Rückgaben, Ausnahmen, Warnungen und gespeicherte Instanzdaten. Acht mPDF-Szenarien liefern identisches HTML, drei Native-Szenarien identische PDF-Binärdaten; im Native-Vergleich wurden dieselben Daten an der unveränderten allgemeinen Ladegrenze übergeben, Matrixabfragen und SimplePdf liefen tatsächlich. Alle 30 PDF-Seiten sind textlich und pixelgenau identisch; sämtliche 125 Zeilen und 1.250 Preiszellen der großen Matrix sind vorhanden. Repräsentative Seiten wurden zusätzlich visuell geprüft. Datenbanktests liefen lokal mit SQLite; ein Live-MySQL-Test wurde nicht ausgeführt.

- Speicherung und Snapshot-Erzeugung der Angebotsmatrizen ausgelagert: `OfferFreightMatrixService` übernimmt Materialisierung, Zeilenzählung/-sortierung und Snapshots mit expliziter PDO-Verbindung und Benutzer-ID. `OfferFreightMatrixSchemaService` kapselt die bestehende Tabelleneinrichtung einschließlich `amount_value`; Initialisierung und Spaltenprüfung beziehen sich auf die übergebene Verbindung. Die Dezimalkonvertierung liegt im `FreightMatrixParser`, automatische Matrix-/Zonenmodellnamen im `FreightMatrixFormatService`. Matrixeditor, Import, Speichern und PDF-Datenladung verwenden die Klassen. Acht globale Funktionen entfallen; `public/index.php` sank von 15.556 auf 15.213 Zeilen (343 Zeilen weniger). Beim Deployment beide neuen Services, Parser, Format-Service und sämtliche umgestellten Aufrufer einschließlich Fracht-View und Frontcontroller gemeinsam ausliefern. Neue Migrationen, Einstellungen oder externe Runtime-URLs sind nicht erforderlich. Die bestehende Schema-Einrichtung benötigt weiterhin dieselben DDL-Rechte und gehört vor Schreibtransaktionen.
- Bestehenden Snapshot-Aktualisierungsfehler behoben: Das UPDATE band zwei überzählige Parameter für Baustein- und Quelltarif-ID und konnte dadurch mit einem PDO-Parameterfehler abbrechen. Der Fehler wurde am unveränderten Ausgangscode reproduziert. Aktualisierungen binden nun ausschließlich vorhandene SQL-Platzhalter; dieselbe Snapshot-ID wird mit aktuellen Angebotszeilen und Änderungsbenutzer weitergeführt. Baustein-/Tarifzuordnung und ursprünglicher Ersteller bleiben erhalten. Die Korrektur greift bei der nächsten regulären Matrix-Speicheraktion; Darstellung und Preise bei gleichen gespeicherten Daten bleiben unverändert.
- Regression geprüft: Zwei neue Tests prüfen reale Schreibvorgänge, wiederholte Übernahme und Snapshot-Aktualisierung, gezieltes Ersetzen, Angebots-/Bausteingrenzen, historische ungebundene Zeilen und Sortierung, explizite Benutzer-IDs, erhaltene Maße, unveränderte Angebotspreise nach zentralen Tarifänderungen, Rollback durch den Aufrufer sowie Schema-Einrichtung und alte Tabellen ohne `amount_value` über getrennte Verbindungen. Der bestehende Formatierungstest prüft zusätzlich Dezimalkonvertierung und generierte Namen. Die PDF-Tests nutzen den echten Schema-Service; lediglich MySQL-DDL wird an der SQLite-Testgrenze angepasst. Ein Live-MySQL-Test wurde nicht ausgeführt. Alle 256 PHP-Regressionstests, Syntaxprüfung, Klassenimporte und Architektur-Schranke bestehen. 217 Vergleichsfälle über alle acht übernommenen Funktionen bestätigen identische Rückgaben, Warnungen sowie geprüfte Angebots-/Katalogdaten für die unveränderten Abläufe; die korrigierte Snapshot-Aktualisierung wird separat geprüft. Acht mPDF-Szenarien ergeben identisches HTML, drei Native-Szenarien identische PDF-Binärdaten. Im Native-Vergleich wurden dieselben Daten an der unveränderten allgemeinen Ladegrenze übergeben; Matrixabfragen und SimplePdf liefen tatsächlich. Alle 30 PDF-Seiten sind textlich und pixelgenau identisch, sämtliche 125 Zeilen und 1.250 Preiszellen der großen Matrix sind vorhanden. Repräsentative Seiten wurden zusätzlich visuell geprüft.

- PLZ-Auflösung und gemeinsame Matrixformatierung ausgelagert: `FreightZoneLabelService` übernimmt PLZ-Normalisierung, sortierte Zonenbezeichnungen, Duplikate und historische Rückfälle auf zentrale Zonenmodelle mit ausdrücklich übergebener PDO-Verbindung. `FreightMatrixFormatService` formatiert Maße, Höhe, Gewicht und Stapelbarkeit ohne Datenbankzugriff; die drei PLZ-Darstellungsmethoden liegen im bestehenden `OfferFreightPdfRenderer`. PDF und Matrixbearbeitung verwenden die Klassen. Für die bestehende Tarifmatrixansicht lädt der Controller Zonen und PLZ vor der View; Synchronisierung und Sortierung bleiben erhalten, die Zonenabfrage liegt in `FreightMatrixCatalogService`. Zehn globale Funktionen entfallen; `public/index.php` sank von 15.782 auf 15.556 Zeilen (226 Zeilen weniger). Beim Deployment beide neuen Services, den erweiterten Katalog-Service und Renderer, `OfferFreightPdfDataService`, `OfferPdfService`, `OfferSettingsController`, Tarifmatrix-View und Frontcontroller gemeinsam ausliefern. Neue Migrationen, Einstellungen oder externe Runtime-URLs sind nicht erforderlich.
- Regression geprüft: Drei neue Tests sichern führende PLZ-Nullen, Präfixe und Bereichszeichen, Sortierung und Duplikate, Modellgrenzen, fehlende Altschema-Tabellen, explizite Datenbankverbindungen, den unveränderten PDF-Rückfall bei Verbindungsfehlern, Dezimalwerte, offene Gewichtsgrenzen, fehlende Maße, erlaubte Lademittel-Rückfälle sowie UTF-8-Umbrüche und HTML-Escaping ab. Alle 254 PHP-Regressionstests, Syntaxprüfungen und die verschärfte Architektur-Schranke bestehen. 1.115 direkte Vergleichsfälle über alle zehn übernommenen Funktionen liefern identische Rückgaben, Warnungen und geprüfte gespeicherte Zustände. Acht mPDF-Szenarien liefern identisches HTML, drei Native-Szenarien identische PDF-Binärdaten. Im Native-Vergleich wurden dieselben Zeilen an der unveränderten allgemeinen Datenladegrenze eingesetzt; Matrixabfragen und SimplePdf liefen tatsächlich. Alle 30 PDF-Seiten sind textlich und pixelgenau identisch, einschließlich langer PLZ-Angaben mit führenden Nullen und Umlauten. Sämtliche 125 Zeilen und 1.250 Preiszellen der großen Matrix sind im PDF-Text vorhanden; repräsentative Seiten wurden zusätzlich visuell geprüft.

- Frachtmatrix-Ausgabe ausgelagert: `OfferFreightPdfDataService` übernimmt Angebots-Snapshots, Frachtzeilenauswahl, historische Rückfälle, Grunddaten, aktuelle Systembezeichnungen, Gruppierung und Spaltenüberschriften. `OfferFreightPdfRenderer` verarbeitet vorbereitete Daten ohne Datenbankzugriff; zwei Views unter `app/Views/offers/freight/` enthalten Matrix und Leerzustand. Angebots-PDF, Logistikgruppen, nativer PDF-Modus und Fracht-Diagnose verwenden die Klassen; die Diagnose bereitet das Vorschau-HTML vor dem Seiten-Template vor. Angebotspreise und Abmessungen bleiben unverändert; Systembezeichnungen behalten ihre bisherige Aktualisierung. 21 globale Funktionen entfallen, davon ein unbenutzter Gewichts-Rückfall auf globale Alttarife. `public/index.php` sank von 16.542 auf 15.782 Zeilen (760 Zeilen weniger); die Architektur-Schranke wurde verschärft. Beim Deployment Daten-Service, Renderer, beide Views und sämtliche umgestellten Aufrufer einschließlich Diagnose-View und Frontcontroller gemeinsam ausliefern. Neue Migrationen, Konfiguration oder externe Runtime-URLs sind nicht erforderlich; bestehende Schema-/PLZ-/Formatierungshelfer bleiben Abhängigkeiten.
- Regression geprüft: Zwei neue Tests prüfen reale Matrixabfragen, Angebots-/Bausteingrenzen, historische Zeilen-/Matrixzuordnung, PLZ-Auflösung, Sortierung, WP-/LDM-Ausgabe, Sonderzeichen, leere Zellen, Null-/Negativpreise, vorbereitete Darstellung ohne Datenbankzugriff und echte mPDF-Erzeugung mit 120 Zeilen und zehn Zonen. Die bestehenden Snapshot-, Abmessungs- und Preislayouttests wurden auf die ausgelagerten Klassen umgestellt und um Verhaltensprüfungen ergänzt; der Logistik-PDF-Test verwendet nun die echte Frachtmatrix statt globaler Test-Doubles. Alle 251 PHP-Regressionstests, Syntaxprüfungen der 18 betroffenen PHP-Dateien und die Architektur-Schranke bestehen. 464 direkte Vergleichsfälle über alle 20 übernommenen Funktionen liefern identische Rückgaben, Warnungen und geprüfte gespeicherte Zustände. Acht mPDF-Dokumentfälle liefern identisches HTML; drei zusätzliche Native-Fälle liefern identische PDF-Binärdaten. Beim Native-Vergleich wurden den unveränderten allgemeinen Datenladegrenzen dieselben Testzeilen übergeben; Matrixabfragen und SimplePdf liefen tatsächlich. Alle 29 PDF-Seiten sind textlich und pixelgenau identisch. Im großen PDF wurden sämtliche 125 Zeilen und 1.250 Preiszellen nachgewiesen; repräsentative Seiten wurden zusätzlich visuell geprüft.

- Logistikgruppen-Ausgabe aus dem Frontcontroller ausgelagert: `OfferLogisticsPdfRenderer` übernimmt Gruppen- und Kinddarstellung; drei Views unter `app/Views/offers/logistics/` enthalten Abschnitt und Leerzustände. Der vorhandene `OfferLogisticsContextService` wählt die PDF-Unterpunkte einschließlich historischer Lager-Rückfälle aus; `OfferPdfDocumentService` ermittelt die gruppierten Logistik-/Kontakt-IDs. Der Dokument-Renderer übergibt den ausführenden Benutzer ausdrücklich bis zur Inhalts-/Signaturauflösung. Nummerierung, Reihenfolge, manuelle Seitenumbrüche und umbrechbare große Tabellen bleiben erhalten. Die getrennten bisherigen Auswahlwege bleiben einschließlich ihres Verhaltens bei widersprüchlichen Altdaten unverändert. Drei globale Funktionen entfallen; `public/index.php` sank von 16.748 auf 16.542 Zeilen (206 Zeilen weniger). Beim Deployment neuen Renderer, drei Views, beide erweiterten Services, Dokument-Renderer und Frontcontroller gemeinsam ausliefern. Neue Migrationen, Konfiguration oder externe Runtime-URLs sind nicht erforderlich.
- Regression geprüft: Zwei neue Tests decken mehrere Logistik- und Kontaktgruppen, Nummernfilter für eigenständige Bausteine, historische Kindlisten, Lager-Rückfälle, Leerzustände, Sonderzeichen und Escaping, manuelle Seitenumbrüche, Matrix-Aufrufparameter und Signatur-Auditierung mit ausdrücklich übergebenem Benutzer ab. Der Tagespreis-Test kompiliert mit dem echten mPDF eine Tabelle mit 100 Positionen. 102 direkte Vergleichsfälle bestätigen identische Rückgaben, Warnungen, Kontaktzuordnungen, Audit-Angaben und Matrix-Aufrufparameter. Acht vollständige Dokument-Szenarien liefern identisches HTML; alle 36 PDF-Seiten stimmen hinsichtlich Text, Seitenzahl und gerenderten Pixeln überein. Sämtliche 100 Tagespreispositionen wurden im PDF-Text nachgewiesen, repräsentative Seiten zusätzlich visuell geprüft. Alle 249 PHP-Regressionstests, die Syntaxprüfung der 13 betroffenen PHP-Dateien und die verschärfte Architektur-Schranke bestehen.

- Strukturierte Bausteinausgabe und Seitenfluss ausgelagert: 22 globale Funktionen entfallen zugunsten von `OfferBlockRenderer`, `OfferBlockPageFlowService` und vier zusätzlichen Aufbereitungsmethoden im vorhandenen `OfferBlockDataService`. Tabellen und Staffeln verwenden eine gemeinsame View; Zusatzinformationen eine zweite View unter `app/Views/offers/blocks/`. PDF-/Klartextausgabe, Inhaltsverzeichnis-Auswahl, Bausteinbearbeitung, Bibliotheksvorgaben, Vorlagenübernahme und Firmenkontakt-Einstellungen verwenden die Klassen. Gespeicherte Preise, Alt-/Editor.js-Staffeln, manuelle Seitenumbrüche und bisherige Zusammenhalteregeln bleiben erhalten; automatische Seitenumbrüche bleiben deaktiviert. Ein unerreichbarer doppelter Spot-Zweig im bisherigen HTML-Dispatcher entfällt ohne Verhaltensänderung. `public/index.php` sank von 17.116 auf 16.748 Zeilen (368 Zeilen weniger); die Architektur-Schranke wurde entsprechend verschärft. Beim Deployment Renderer, Seitenfluss-Service, erweiterten Bausteindaten-Service, beide Views und alle umgestellten Aufrufer einschließlich Frontcontroller gemeinsam ausliefern. Neue Migrationen, Konfiguration oder externe Runtime-URLs sind nicht erforderlich.
- Regression geprüft: Zwei neue Tests prüfen Tabellen-/Staffelausgabe, Klartext-Zeilen und Zusatzinformationen, Sonderzeichen und Escaping, leere Preisstaffeln, Daten-/Spaltenvorrang, alte Checkboxen, explizite Umbruchmodi, Zusammenhalteregeln und Höhenschätzungen. 3.955 Vergleichsfälle bestätigen identische Rückgaben und erfasste Warnungen über alle 22 entfernten Funktionen. Fünf PDF-Szenarien mit Tabellen/Staffeln, manuellen Umbrüchen, separater Einleitung, 110 Tabellenzeilen und zwei Logistikgruppen liefern identisches HTML und geprüfte Kontaktzuordnungen. Alle 21 PDF-Seiten sind hinsichtlich Text, Seitenzahl und gerenderten Pixeln identisch; repräsentative Seiten wurden zusätzlich visuell geprüft. Alle 247 PHP-Regressionstests, die Syntaxprüfung der 24 betroffenen PHP-Dateien und die Architektur-Schranke bestehen.
- Bekannten CSRF-Strukturtest korrigiert: Der Test erwartete genau vier `csrf_check()`-Aufrufe im gesamten Kundenaktions-Service; inzwischen enthält dieser sieben entsprechend geprüfte Aktionen. Die starre Zählung entfällt. Der Test erfasst alle sieben deklarativen POST-Routen und ruft deren echte Controller-/Serviceabläufe in isolierten Prozessen mit fehlendem sowie falschem CSRF-Token auf. Die echte Tokenprüfung muss jeweils HTTP 419 liefern, bevor eine Datenbankabfrage oder Änderung erfolgt. Der Produktionscode der Kundenaktionen wurde dafür nicht verändert.

## 05.09.2026

- Zentrale PDF-Erzeugung ausgelagert: Sechs globale Daten-/Erzeugungs-/Loggingfunktionen entfallen. `OfferPdfDataService` lädt Bausteine und Frachtzeilen und bereitet Empfänger, Deckblattdaten und Ladungssicherung vor; `OfferPdfGenerationService` übernimmt mPDF, Briefpapier, segmentiertes Schreiben und Binärausgabe. Der erweiterte `OfferPdfDocumentRenderer` verwendet drei zusätzliche Views für CSS, Deckblatt und Dokumentrahmen. Angebotsvorschau, Mailanhang und Kooperationsvereinbarung verwenden den gemeinsamen Erzeugungsservice mit expliziter PDO-Verbindung und Benutzer-ID; nativer PDF-Rückfall und Diagnose verwenden dieselbe Datenladung. `public/index.php` sank von 17.737 auf 17.116 Zeilen (621 Zeilen weniger einschließlich zugehöriger Kommentare/Leerzeilen). Die Architektur-Schranke wurde angepasst. Beim Deployment beide neuen Services, den erweiterten `OfferPdfSettingsService` und Renderer, die drei Views sowie `OfferPdfService`, `OfferDiagnosticService`, `OfferController` und Frontcontroller gemeinsam ausliefern; die vorherigen PDF-Grundlagen müssen vorhanden sein. Neue Migrationen, Konfiguration oder externe Runtime-URLs sind nicht erforderlich.
- Bestehenden Briefpapier-Rückfall repariert: mPDF liest `SetDocTemplate()` erst beim späteren Schreiben ein, wodurch ein ungültiger PDF-Dateikopf bisher außerhalb der vorgesehenen Fehlerbehandlung zum Abbruch führte. Der neue Erzeugungsservice importiert die erste Briefpapierseite bereits innerhalb dieser Fehlerbehandlung. Bei Fehlschlag entsteht das PDF ohne Hintergrund, mit dem bestehenden Hinweis `PDF letterhead skipped offer …` im PHP-Fehlerlog.
- Erzeugungsregression abgesichert: Drei neue Tests prüfen reale Datenabfragen mit Angebotsgrenzen, Reihenfolge, optionale Altschema-Spalten, Frachtmetadaten, Empfänger-Niederlassungen, HTML-/Editor.js-Inhalte, Umlaute und Sonderzeichen, Deckblatt-/Einleitungsvarianten, Inhaltsverzeichnis, Anhänge, mPDF-Seitenzahlen und Fehlerhandler-Wiederherstellung. Neun Vergleichsszenarien bestätigen identisches HTML und geprüfte Kontaktzuordnungen; 24 mit Poppler gerenderte PDF-Seiten liefern identischen Text, identische Seitenzahlen und identische Pixel. Beim fehlerhaften Briefpapier entspricht das neue Ergebnis dem bisherigen Rendern ohne Hintergrund; der bisherige Abbruch wurde reproduziert. Repräsentative Seiten wurden zusätzlich visuell geprüft. 244 von 245 PHP-Regressionstests bestehen; ausschließlich der bereits zuvor fehlgeschlagene Kundenaktions-Strukturtest zur CSRF-Prüfung bleibt fehlgeschlagen. Syntaxprüfung und Architektur-Schranke bestehen.

- PDF-Grundlagen ausgelagert: 22 globale Funktionen entfallen zugunsten von `OfferPdfSettingsService`, `OfferPdfDocumentService` und `OfferPdfDocumentRenderer`. Schriftgrößen, Listenicons, Tabellenabstände, Fußzeilenoptionen, Deckblattdaten, Titelregeln und Inhaltsverzeichnis-Auswahl liegen in den Services; Fußzeile und Inhaltsverzeichnis verwenden zwei Views unter `app/Views/offers/pdf/`. 14 Aufruferdateien sowie der Frontcontroller sind umgestellt. `public/index.php` sank von 18.032 auf 17.737 Zeilen (295 Zeilen weniger einschließlich zugehöriger Kommentare/Leerzeilen). Beim Deployment beide Services, Renderer, beide Views und alle umgestellten Aufrufer gemeinsam ausliefern; neue Migrationen, Konfiguration oder externe Runtime-URLs sind nicht erforderlich.
- PDF-Regression abgesichert: Drei neue Tests prüfen Einstellungsgrenzen und Dezimalkommas, den historischen Fußzeilen-Rückfall auf `design_settings`, Kontakte mit Kundengrenzen und gleicher Namensschreibweise, Namenszusätze, Einleitungs-/Titelregeln, Inhaltsverzeichnis-Filter, Sonderzeichen und HTML-Escaping. Bestehende Tests nutzen die echten PDF-Einstellungen anstelle globaler Platzhalter. 1.175 Vergleichsfälle bestätigen identische Rückgaben, HTML-Ausgaben, Warnungen und geprüfte Kontaktzuordnungen zur bisherigen Implementierung. 241 von 242 PHP-Regressionstests bestehen; der bereits vor diesem Arbeitspaket fehlgeschlagene Kundenaktions-Strukturtest zur CSRF-Prüfung bleibt unverändert fehlgeschlagen. Syntaxprüfung für alle 30 betroffenen PHP-Dateien, Klassenimporte und Architektur-Schranke bestehen.

- Sonderzeichen in der Admin-HTML-Ausgabe korrigiert: `Layout::formatHtmlSource()` trennte UTF-8-Bytefolgen bei `0x85` fälschlich als Zeilenumbruch, wodurch unter anderem „ą“ und „Å“ als Ersatzzeichen mit zusätzlichem Leerraum erschienen. Die Zeilentrennung arbeitet jetzt im Unicode-Modus. Der neue Regressionstest `tests/admin_html_utf8_test.php` reproduziert den Fehler vor der Korrektur und prüft Sonderzeichen in sichtbarem Text und Attributen, echte Zeilenumbrüche sowie unveränderte Script-, Style-, Pre- und Textarea-Inhalte. Für die Korrektur `app/Admin/Layout.php` ausliefern und die betroffene Seite neu laden; eine Datenmigration oder Änderung gespeicherter Kontaktnamen ist für diesen Ausgabefehler nicht erforderlich.

- Mustertexte, automatische Einleitungen und Textausrichtung ausgelagert: Zwölf globale Funktionen entfallen zugunsten von `OfferTextTemplateService`, `OfferTextAlignmentService` und drei zusätzlichen Methoden im bestehenden `OfferContentRenderer`. Auch Speichern, Deaktivieren und Laden der Mustertext-Verwaltung sowie die Sammelaktion für Blocksatz liegen in den Services. Controller übergeben Formulardaten und Benutzer-ID ausdrücklich; bestehende Zugriffsregeln, CSRF-Prüfungen, Weiterleitungen und Audit-Ereignisse bleiben erhalten. Der Frontcontroller sank von 18.285 auf 18.032 Zeilen (253 Zeilen weniger einschließlich zugehöriger Kommentare/Leerzeilen). Beide neuen Services, Renderer und sämtliche umgestellten Aufrufer gemeinsam ausliefern; neue Migrationen, Konfiguration oder externe Runtime-URLs sind nicht erforderlich.
- Textvorlagen-Regression abgesichert: Tests prüfen globale/bausteinbezogene Vorlagenfilter, Frachtarten, Auswahlprioritäten, Speichern/Deaktivieren mit explizitem Benutzer, Profilwechsel Standard ↔ Tagespreis, erhaltene manuelle Einleitungen bei gleichem Profil, historische Markierungen, Statuskorrektur bei Tagespreisangeboten ohne verfügbare Vorlage, Angebots-/Aktivitätsgrenzen sowie gezielte und globale Ausrichtungsänderungen einschließlich Auditierung und Altschema-Rückfällen. Abgewiesene CSRF-Prüfungen erreichen keine Speicherung oder Auditierung. 182 Vergleichsfälle bestätigen identische Ergebnisse und Datenbankänderungen für die zwölf ausgelagerten Funktionen; weitere 24 Verwaltungsaufrufe bestätigen identische View-Daten, Weiterleitungen, CSRF-Aufrufzahlen und Schreib-/Auditänderungen. 237 von 238 PHP-Regressionstests bestehen; allein der bereits bekannte Kundenaktions-Strukturtest zur CSRF-Prüfung bleibt fehlgeschlagen. Syntaxprüfung, Klassenimporte und Architektur-Schranke bestehen.

- Kundenkontakte und Zahlungsbedingungen ausgelagert: 21 globale Funktionen entfallen zugunsten von `OfferCustomerContactService`, `CustomerPaymentTermsService` und `OfferPaymentTermsService`. Ansprechpartner-Zuordnung, Hauptkontakt und CC-Auswahl, Skontostufen, Standardwerte, Bedingungsbausteine und dynamische Angebotsvariablen liegen in den Services. 19 Aufruferdateien sind umgestellt; der Frontcontroller sank von 18.635 auf 18.285 Zeilen (350 Zeilen weniger). Die Architektur-Schranke wurde entsprechend verschärft. Alle drei Services und sämtliche umgestellten Aufrufer gemeinsam ausliefern; neue Migrationen, Konfiguration oder externe Runtime-URLs sind nicht erforderlich.
- Bestehenden Zuordnungsfehler beim Auslagern korrigiert: Das Speichern prüft nun vor jeder Ersetzung, dass Angebots- und Kunden-ID zusammengehören. Zuvor konnte eine unpassende Kunden-ID die vorhandenen Angebotskontakte durch fremde Kontakte ersetzen; auch nicht vorhandene Angebote werden jetzt ohne Kontaktänderung abgewiesen. Regressionstests prüfen Kundengrenzen, Hauptkontakt-Rückfälle, CC-Filter, eigene und verschachtelte Transaktionen einschließlich Fehler-Rollback, Skontoprüfung und Speicherung, erhaltene Standardwerte, Editor.js-Ergänzung sowie Tagespreis- und Altschema-Rückfälle. 302 Vergleichsfälle bestätigen für die übrigen Abläufe identische Rückgaben, Fehlermeldungen und Datenbankänderungen über alle 21 ausgelagerten Funktionen. 233 von 234 PHP-Regressionstests bestehen; allein der bereits bekannte Kundenaktions-Strukturtest zur CSRF-Prüfung bleibt fehlgeschlagen. Syntaxprüfung, Klassenimporte und Architektur-Schranke bestehen.

- Angebotsvariablen und Inhaltsaufbereitung ausgelagert: 29 globale Funktionen entfallen zugunsten von `OfferTextVariableService` und `OfferContentRenderer`. Kundenanreden, Variablenkatalog, aktive globale Werte und rekursive Editor.js-Ersetzung liegen im Service; HTML-/Klartextaufbereitung, Signatureinbettung und Seitenumbruch-Normalisierung liegen im Renderer. Angebotsansicht, PDF-Erzeugung, Tagespreis-Beschreibung, Mailvorlagen und Variablenverwaltung verwenden die Klassen mit explizitem Benutzerkontext. Der Frontcontroller sank von 19.117 auf 18.635 Zeilen (482 Zeilen weniger); die Architektur-Schranke wurde entsprechend verschärft. Beide Klassen und alle umgestellten Aufrufer gemeinsam ausliefern; neue Migrationen oder Konfiguration sind nicht erforderlich.
- Text-/Inhaltsregression abgesichert: Tests prüfen Mehrfachanreden und Kundengrenzen, System-/Global-/Zahlungsbedingungs-Vorrang, beide Textvariablen-Klammerformen, verschachtelte Editor.js-Inhalte, Sonderzeichen, unbekannte Variablen, Signatur-Auditierung sowie Absatzteilung und CSS-/Seitenreihenfolge an der mPDF-Schnittstelle. Historische Sonderfälle bei Legacy-Aliaspriorität und doppelt geklammerten Seitenumbrüchen bleiben erhalten und sind im Systemüberblick dokumentiert. 757 Vergleichsfälle bestätigen identische Rückgaben, HTML-Ausgaben und geprüfte Zuordnungs-/Auditänderungen zur bisherigen Implementierung. 230 von 231 PHP-Regressionstests bestehen; allein der bereits bekannte Kundenaktions-Strukturtest zur CSRF-Prüfung bleibt fehlgeschlagen. Syntaxprüfung, Klassenimporte und Architektur-Schranke bestehen.

- Angebotssignaturen und ihre Kontaktauflösung ausgelagert: 21 globale Funktionen entfallen zugunsten von `OfferSignatureService`, `OfferSignatureRenderer` und fünf Views unter `app/Views/offers/signature/`. Der Service kapselt Kontaktwahl, Benutzer-/Kontaktsignaturen und Textnormalisierung; der Renderer übernimmt Klartext, HTML-/PDF-Vorbereitung, Grafikmaße und das Abtrennen der Signatur aus dem Einleitungstext. PDF-/Textvariablen, Mailvorlagen, Ausschreibungs-Mails und Kontaktvorschauen verwenden die neuen Klassen. Benutzer-IDs für Rückfallauflösung und Auditierung werden explizit übergeben. Der Frontcontroller sank von 19.636 auf 19.117 Zeilen; die Architektur-Schranke verhindert die Rückkehr der entfernten Helfer und Datenbank-/Requestlogik in den Signaturviews. Service, Renderer, alle fünf Views und die umgestellten Aufrufer gemeinsam ausliefern; neue Migrationen oder Konfiguration sind nicht erforderlich.
- Signatur-Regression abgesichert: Ausgeblendete Kontakte bleiben für explizite Signaturvariablen verfügbar; fehlender oder inaktiver Außendienst fällt weiterhin auf den Innendienst beziehungsweise Ersteller zurück. Tests prüfen Benutzer-/E-Mail-Prioritäten, Audit-Akteur, Angebotsgrenzen, ältere Benutzerschemata, Editor.js-/HTML-Zeilenumbrüche, doppelte Personen, fehlende Bilddateien, Grafikgrößen und Offsets sowie die unabhängigen Textzeilen. 364 Vergleichsfälle bestätigen identische Rückgaben, HTML-Ausgaben und geprüfte Zuordnungsänderungen zur bisherigen Implementierung. 228 von 229 PHP-Regressionstests bestehen; allein der bereits bekannte Kundenaktions-Strukturtest zur CSRF-Prüfung bleibt fehlgeschlagen. Syntaxprüfung, Klassenimporte und Architektur-Schranke bestehen.

- Kontaktrollen und Zuordnungen ausgelagert: Weitere 45 globale Funktionen entfallen zugunsten von `OfferContactRoleService`, `OfferContactDefaultService`, `OfferContactAreaService`, `OfferContactSchemaService` und dem erweiterten `OfferContactAssignmentService`. Rollenprüfung und Optionen, Kunden-/Benutzerstandards, Erstellerauflösung, Bereichszuständigkeiten, Abteilungs-Auftragsmail sowie Schema-Bereitschaft und Zuordnungsspeicherung liegen in den Services. Formulardaten und ausführende Benutzer-ID werden explizit übergeben; die bestehende administrative Rollenansicht bleibt wirksam. Zuordnungseditor und Kundenstandardkarten verwenden zwei zusätzliche Views unter `app/Views/offers/contact/`. Der Frontcontroller sank von 20.929 auf 19.636 Zeilen; die Architektur-Schranke wurde entsprechend verschärft. Services, Renderer, Kontaktviews und alle umgestellten Aufrufer gemeinsam ausliefern; neue Migrationen oder Konfiguration sind nicht erforderlich.
- Beim Auslagern einen bestehenden PDF-Abfragefehler korrigiert: Neu abgeleitete Bereichsleiter ohne gespeicherte Zuordnungszeile werden jetzt ausschließlich nach vorhandenen Kontakt-/Bereichs-/Rollenfeldern sortiert. Die bisherige Referenz auf die in dieser Abfrage nicht eingebundene Zuordnungstabelle konnte die Ausgabe verhindern. Regressionstests prüfen diesen Fall sowie echte Rollenprüfung, Mehrbereichszuständigkeiten, Abteilungs-Mailvorrang und Altrückfälle, Benutzervorbelegung, manuelle Tagespreis-Korrekturen, Audit-Akteur, Angebotsgrenzen und ältere Zuordnungsschemata. Für die 45 ausgelagerten Funktionen bestätigen 279 Vergleichsfälle identische Rückgaben, HTML-Ausgaben und Datenbankänderungen zur bisherigen Implementierung. 226 von 227 PHP-Regressionstests bestehen; allein der bereits bekannte Kundenaktions-Strukturtest zur CSRF-Prüfung bleibt fehlgeschlagen. Syntaxprüfung, Klassenimporte und Architektur-Schranke bestehen.

- Kontaktbausteine und PDF-Ausgabe ausgelagert: 33 globale Funktionen entfallen. `OfferContactBlockService` übernimmt Quellen, Ausgaberollen, Kindlisten und Abschnittsunterdrückung; der vorhandene `OfferContactAssignmentService` bündelt zusätzlich die PDF-Kontaktauswahl und Dispositions-Auftragskontakte. `OfferContactDataService` kapselt Firmen-/Niederlassungsdaten, PDF-Einstellungen, zentrale Buchungskontakte, Lager-Auftragsadressen und Profilrückfälle. Die Darstellung liegt in `OfferContactRenderer` und vier Views unter `app/Views/offers/contact/`. Struktur, Nummerierung, Prüfung, Bausteinbearbeitung und Firmenkontakt-Einstellungen verwenden die neuen Klassen. Der Frontcontroller sank von 21.923 auf 20.929 Zeilen; die Architektur-Schranke wurde entsprechend verschärft. Regressionstests prüfen Angebotsgrenzen, Rollen-/PDF-Filter, Tagespreis-Ausnahmen, Abteilungs-Mailvorrang, Altzuordnungen, unterdrückte Abschnitte, reale Einstellungs-Speicherung und Ausgabe. 284 Vergleichsfälle liefern identische Daten beziehungsweise identisches HTML zur bisherigen Implementierung. 224 von 225 PHP-Regressionstests bestehen; der bereits bekannte Kundenaktions-Strukturtest zur CSRF-Prüfung bleibt fehlgeschlagen. Syntaxprüfung, Klassenimporte und Architektur-Schranke bestehen. Die Kontaktviews, Services, Renderer und alle umgestellten Aufrufer gemeinsam ausliefern; neue Migrationen oder Konfiguration sind nicht erforderlich.

- Nummerierung und Reihenfolge der Angebotsbausteine ausgelagert: 32 globale Funktionen entfallen zugunsten von `OfferBlockNumberingService` und `OfferBlockOrderingService`. Angebotsansicht, PDF, Logistikkontext und Vorlagenverwaltung verwenden die neuen Klassen; Hierarchie und manuelle Positionen bleiben in `OfferStructureService`. Vorlagennormalisierung und angebotsgebundene Nummernspeicherung liegen ebenfalls in den Services, der ausführende Benutzer wird explizit übergeben. Historische Präfixregeln, unnummeriertes Deckblatt/Einleitung und PDF-Rückfälle bleiben kompatibel. Der Frontcontroller sank von 22.752 auf 21.923 Zeilen; die Architektur-Schranke wurde entsprechend verschärft. Neue Regressionstests prüfen mehrere Logistik- und Kontaktgruppen, manuelle Verschiebungen, explizite und historische Zuordnungen, Vorlagenregeln sowie tatsächliche Speicherung und Angebotsgrenzen. Logistikkontexttests verwenden jetzt die echte Nummerierung statt eines Platzhalters. 193 Vergleichsfälle bestätigen identische Ergebnisse zur bisherigen Implementierung. 220 von 221 PHP-Regressionstests bestehen; einzig der zuvor bekannte Kundenaktions-Strukturtest zur CSRF-Prüfung bleibt fehlgeschlagen. Syntaxprüfung, Klassenimporte und Architektur-Schranke bestehen. Services und sämtliche umgestellten Aufrufer gemeinsam ausliefern; eine neue Migration oder Konfiguration ist nicht erforderlich.

- Bausteindaten und Vorlagenübernahme aus dem Frontcontroller ausgelagert: 16 globale Funktionen entfallen. `OfferBlockEditorRegistry` übernimmt die bisherige Typ-Erkennung einschließlich Kontakt-, Treibstoff- und Altbezeichnungsregeln; vorhandene Labels und Optionen bleiben erhalten. `OfferBlockDataService` bündelt Konfiguration, Standardwerte, Instanzdaten und die bestehenden Regeln zur Ergänzung aus der Bibliothek. `OfferBlockTemplateService` erzeugt den aktuellen Vorlagensnapshot und übernimmt „Vorlage neu laden“ mit angebotsgebundener Speicherung und dem bisherigen Audit-Ereignis. Formulardaten und ausführender Benutzer werden explizit übergeben, auch für Lagerbausteine. Bestehende Angebotswerte, Merker für bewusst leere Inhalte und die bisherigen Rückfallregeln bleiben kompatibel. `public/index.php` sank von 23.382 auf 22.752 Zeilen. Regressionstests prüfen Typwechsel, Altbestände, gespeicherte Daten, Vorlage versus Angebotsinstanz, optionale Datenbankspalten und Auditierung; 97 Vergleichsfälle bestätigen die bisherigen Ergebnisse. Beim Deployment müssen Registry, Services und die umgestellten Aufrufer gemeinsam ausgeliefert werden. Eine neue Migration oder Konfiguration ist nicht erforderlich.

- Abgang/Ziel und Logistikkontext aus dem Frontcontroller ausgelagert: 30 globale Adress-, Länder-, Frachtart-, Gruppen- und Laufzeithelfer liegen nun in `OfferDestinationService`, `OfferLogisticsContextService` und `OfferDestinationRenderer`. Der Destination-Service verarbeitet explizite Formulardaten; Formular, Adresskarten und PDF-Ausgabe liegen unter `app/Views/offers/destination/`. Die Adress-Livesuche verwendet `public/assets/admin/offer-destination.js`; der Editor nutzt die bereits vom Controller geladene Kunden-ID und benötigt keine eigene Kundenabfrage mehr. Explizite Parent-Zuordnungen, historische Kindlisten, Positionszuordnung und die bisherigen Rückfallregeln für Empfängerland, Frachtart und Laufzeitauswahl bleiben erhalten. Die Frachtmatrix derselben Logistikgruppe bleibt für die Leistungsfilter maßgeblich. `public/index.php` sank von 23.962 auf 23.382 Zeilen. Regressionstests prüfen getrennte Logistikgruppen, Altbestände, widersprüchliche Frachtarten, Formulare sowie PDF-/Klartextausgabe. Services, Views und das lokale Asset müssen gemeinsam ausgeliefert werden; eine neue Datenbankmigration oder ein externer Dienst ist nicht erforderlich.

- Laufzeiten und Zusatzleistungen aus dem Frontcontroller ausgelagert: 51 globale Katalog-, Kategorie-, Länder-, Staffel-, Auswahl-, Snapshot- und Darstellungsfunktionen liegen nun in `OfferServiceCatalogService`, `OfferServiceOptionsService` und `OfferServiceOptionsRenderer`. PDF- und Klartextausgabe wurden ebenfalls aus dem gemeinsamen Baustein-Dispatcher herausgelöst; ein dort unerreichbarer doppelter Leistungs-Ausgabeblock entfällt. Editor, zentrale Auswahl, Übernahmeansicht und PDF-Staffeln verwenden eigene Views; die lokale Datei `public/assets/admin/offer-service-options.js` steuert das Hinzufügen, Entfernen und Nummerieren von Leistungszeilen. Formulardaten werden explizit übergeben. Zentrale Leistungen bleiben zentral verknüpft; ausdrücklich gespeicherte Angebotskopien behalten ihre Konditionen und die bisherigen Länder-/Frachtartfilter. `public/index.php` sank von 24.989 auf 23.962 Zeilen. Regressionstests prüfen Katalogänderungen gegenüber Angebotskopien, ungültige Laufzeitauswahl, Preisarten, Mindestpreise, Staffel- und Formulardaten sowie PDF-/Klartextausgabe. Neue Migrationen oder externe Dienste sind nicht erforderlich.

- Lagerlogistik aus dem Frontcontroller ausgelagert: 33 globale `offer_warehouse_*`-Funktionen liegen nun in `OfferWarehouseCatalogService`, `OfferWarehouseService` und `OfferWarehouseRenderer`. Der Katalog-Service verantwortet Standorte mit Auftragsmail, Modularten, Einheiten, Lagerarten, Speicherung der Einstellungen sowie die bestehende Initialisierung des Lagerlogistik-Bausteins und seiner Strukturzuordnung. Der Baustein-Service verarbeitet explizit übergebene Formulardaten und erhält die bisherigen Regeln für verschachtelte Altbestände, Einheiten, Preise und gespeicherte Standortinformationen. Editor, Modulkarte und PDF-Ausgabe liegen in eigenen Views; `public/assets/admin/offer-warehouse.js` enthält die lokale Browserlogik. Die Einstellungsroute prüft bei POST den CSRF-Schutz vor der Initialisierung und Speicherung. `public/index.php` sank von 25.991 auf 24.989 Zeilen; die Monolith-Schranke verhindert die Rückkehr der entfernten Funktionen. Datenbankmigrationen und neue externe Dienste sind nicht erforderlich.

- Die verbliebene Tagespreis-Bausteinlogik ist aus dem Frontcontroller ausgelagert: 31 globale `offer_freight_spot_*`-Funktionen liegen nun in `OfferFreightSpotService` und `app/Views/OfferFreightSpotRenderer`. Normalisierung, Formulareingaben, LTL-/FTL-Relationen, Preisberechnung und gespeicherte PDF-Optionen verwenden den Service; PDF-HTML und Klartext verwenden den Renderer. Formulardaten und Lademittelbezeichnungen werden explizit übergeben, sodass die Übernahme einer Preisanfrage `$_POST` nicht mehr vorübergehend austauscht. Bestehende Angebotsdaten, Preisregeln und Ausgabe bleiben kompatibel; es ist keine Datenbankmigration erforderlich. `public/index.php` sank von 27.057 auf 25.991 Zeilen. Regressionstests prüfen Altformulare, Preis-/Gewichtsverteilung, Relationen, Validierung, PDF-Optionen und gerenderte Tabellenzellen; die Monolith-Schranke verhindert die Rückkehr der globalen Funktionen.

## 04.09.2026

- Angenommene und damit gesperrte Angebote können über **Verwaltung → Logistik für anderen Kunden** als Quelle für ein bereits bestehendes Angebot eines anderen Unternehmens verwendet werden. Nach der Unternehmens-Livesuche ist ein bearbeitbarer Entwurf beziehungsweise ein Angebot in Kalkulation als Ziel verbindlich auszuwählen; gesperrte Angebote werden nicht angeboten und serverseitig abgewiesen. Übernommen werden ausschließlich der vollständige Strukturzweig **Logistik-Leistungen** mit allen zugehörigen Kindbausteinen sowie kundenspezifische Frachtzeilen, Matrix-Snapshots, Zeilen, Zellen und Preisänderungsprotokolle. Alle IDs und internen Bausteinbeziehungen werden neu erzeugt; Angebotsnummer, Grunddaten, Kundenanschrift, Kontakte, Notizen und bereits vorhandene Bausteine des Zielangebots bleiben bestehen. Das Ausgangsangebot bleibt unverändert und die Übernahme wird protokolliert. Gesellschafts- und Strukturprüfungen laufen vor der atomaren Kopiertransaktion, damit MySQL diese nicht durch einen impliziten DDL-Commit beendet.
- Ansprechpartner: Mehrere Einträge im zentralen Ansprechpartnerstamm dürfen dieselbe gültige E-Mail-Adresse verwenden. Die E-Mail-Eindeutigkeit bleibt ausschließlich für Benutzerkonten bestehen; die Formatprüfung für Ansprechpartner-E-Mails bleibt aktiv.
- Angebotserstellung: Die anbietende Gesellschaft ist nun der hervorgehobene erste Pflichtschritt. Ausschließlich die beim verknüpften internen Ansprechpartner hinterlegte Abteilung steuert die Vorauswahl: Intermodal ergibt WeCombi, alle anderen oder fehlenden Abteilungen Wenzel Logistics. Bereich, Funktion und Benutzerrollen werden dafür nicht herangezogen. Die Gesellschaft bleibt auch bei bestehenden, bearbeitbaren Angeboten korrigierbar; vorhandene Bausteine werden vor dem Wechsel auf den erlaubten Leistungsumfang geprüft, das Nummernpräfix wird ohne Verbrauch einer neuen laufenden Nummer angepasst und die Änderung auditierbar protokolliert. Die Angebotsprüfung zeigt Intermodal unter Wenzel Logistics sowie WeCombi ohne Intermodal-Leistung als roten, versandblockierenden Fehler mit direkter Korrekturaktion an.
- Angebotsbausteine: In der Ansicht „Baustein bearbeiten“ kann das aktuelle Angebots-PDF nun direkt über einen barrierefrei beschrifteten PDF-Icon-Button in einem neuen Tab geöffnet werden.
- Lademittel und Containertypen werden zentral unter **Einstellungen → Lademittel** gepflegt und können gleichzeitig mehreren Verwendungskategorien wie Stückgut, Teil-/Komplettladung, Seefracht, Intermodal, Lagerlogistik sowie Anfrage/Bestellung zugeordnet werden. Migration `307_load_equipment_categories.sql` ergänzt die Mehrfachzuordnung und liefert die üblichen 20-/40-/45-ft-Container, Reefer, Open Top und Flat Rack für die Kategorie Seefracht aus. Der Seefracht-Editor zeigt ausschließlich aktive Lademittel dieser Kategorie; Code und Bezeichnung werden im Angebot als Snapshot gespeichert, damit deaktivierte oder später umbenannte Stammdaten bestehende Angebote nicht verändern.
- Die Seefracht-Bausteineinstellungen enthalten nun wartbare Kataloge für Carrier sowie Abgangs- und Zielarten. Carrier werden im Angebotsbaustein aus einem Auswahlfeld gewählt. Incoterms besitzen ein Kürzel, einen beschreibenden Text und getrennte Freigaben für Abgang und Ziel; die gepflegte Beschreibung wird zugleich für die optionale PDF-Legende verwendet. Kataloge werden mit dem Angebotsbaustein als Snapshot gespeichert, während ältere gespeicherte Werte aus Kompatibilitätsgründen weiterhin auswählbar bleiben.
- Im Seefracht-Editor können PLZ und Ort einer Kundenadresse nun getrennt für Abgang und Ziel übernommen werden. Ist nur eine Adresse vorhanden, erfolgt die Übernahme direkt per Schaltfläche; bei Hauptadresse und/oder mehreren aktiven Zusatzadressen steht vor der Schaltfläche ein Auswahlfeld bereit. Die manuelle Eingabe bleibt unverändert möglich.
- Seefracht-PDF typografisch vereinheitlicht: Je Relation kann die Preisart nun zwischen „Preis je Container“ und „Preis je Lieferung“ gewählt werden; die Auswahl wird im Relationskopf des PDFs und in der Klartextausgabe übernommen. Bestehende Angebote bleiben kompatibel und verwenden standardmäßig „Preis je Container“. Abgang und Ziel stehen im Relationskopf ohne verbindenden Gedankenstrich in zwei Zeilen untereinander. Eine dezente Trennlinie schließt den Kopf nach der Lademittelzeile ab. Anzahl und Art der Lademittel, Container-Verladung, Routing, Laufzeit, Carrier und ein optionaler Relationshinweis verwenden die normale PDF-Schriftgröße sowie eine feste Label-/Wertspalte. Ein gepflegter Hinweis erscheint einmalig als „Hinweis: [Text]“; auch die Klartextausgabe übernimmt diese Beschriftung. Dadurch beginnen alle Werte mit identischem Abstand nach dem Doppelpunkt und stehen wie die separaten Kosten sauber rechts. Anzahl und Lademittel werden beispielsweise als „Anzahl Lademittel: 1“ und „Lademittel: 20 ft DC“ ausgegeben. Die separate Kostenliste steht ohne zusätzliche „Separat“-Zwischenüberschrift direkt unter den Transportdetails; Bill of Lading, Ausfuhranmeldung, Transportversicherung und freie Kostenpositionen besitzen ebenfalls einen Doppelpunkt. Auch die Gültigkeit verwendet die normale Schriftgröße. Der Verladehinweis lautet nun beispielsweise „Container-Verladung: durch die Ladestelle, innerhalb von 2 Stunden.“
- Desktop-Kundenliste wieder sauber ausgerichtet: Die Kundenspalte verwendet erneut denselben linken Innenabstand wie ihre Überschrift. Das Filterformular ist am Desktop ohne zusätzliche „Suche & Filter“-Überschrift dauerhaft aufgeklappt und mit „Kunde anlegen“ in einer stabilen Werkzeugleiste angeordnet; nur mobil bleibt die Auf-/Zuklappsteuerung sichtbar. Die Seitengrößen der Unternehmensliste wurden auf 100, 250 und 500 Einträge umgestellt, Standard sind 100 Einträge.

## 03.09.2026

- Der Seefracht-Baustein kann am Ende seiner PDF-Ausgabe eine dezente Incoterm-Legende in kleiner Schrift ausgeben. Sie enthält ausschließlich die in den Relationen tatsächlich verwendeten Kürzel, beispielsweise FCA, DAP oder CFR, samt deutscher Kurzbeschreibung. Die Ausgabe ist pro Angebotsbaustein schaltbar; in den zentralen Bausteineinstellungen wird die Vorgabe für neu eingefügte Seefracht-Bausteine gepflegt und anschließend als Bestandteil des Angebotssnapshots gespeichert.
- Separate Kosten des Seefracht-Bausteins sind nun direkt in den Bausteineinstellungen wartbar. Je Position lassen sich Bezeichnung, Hinweistext, Preisart (Pauschalpreis, Prozent, Promille oder freie Preisangabe), Wert, Einheit, Bezugsbasis (Warenwert, Warenwert und Frachtkosten oder Frachtkosten), Sortierung sowie Zuordnung zur Import-/Export-Schnellauswahl pflegen. Angebote übernehmen den Kostenkatalog als Snapshot, sodass spätere Preiswartungen bereits gespeicherte Angebotsinhalte nicht unbemerkt verändern; PDF und Klartext geben Preisbasis und Hinweise vollständig aus.
- Neuanlage von Angebotsvorlagen repariert: Die ID des neu gespeicherten Vorlagensatzes wird bei aktivierter Datenbank-Auditierung tabellengebunden ermittelt und zusätzlich gegen den eindeutigen Vorlagencode geprüft. Dadurch kann die nachgelagerte Speicherung der ausgewählten Bausteine keine Audit-Protokoll-ID mehr als Fremdschlüssel verwenden; bei nicht eindeutig auflösbarer ID wird die Transaktion mit einer verständlichen Fehlermeldung zurückgerollt.

## 02.09.2026

- Mobile Angebotskarten weiter präzisiert: Angebotsnummer und Kundennummer stehen im Metakopf nun zwingend in zwei getrennten Zeilen. Der Projektbereich einschließlich seiner oberen und unteren Trennlinie wird nur ausgegeben, wenn ein echter Projektname vorhanden ist; leere Projektangaben erzeugen weder Platzhalter noch unnötigen Abstand.
- Mobile Filtersteuerung der Angebots- und Kundenliste gehärtet: „Suche & Filter“ verwendet nun eine native Checkbox-/Label-Steuerung und funktioniert dadurch ohne JavaScript, Eventregistrierung oder Abhängigkeit vom Ladezeitpunkt. Eine ältere globale Angebotsleisten-Regel, die das Filterformular mit höherer CSS-Priorität dauerhaft als Flexbox sichtbar hielt, wird im mobilen Kontext gezielt überschrieben. Aktive Filter öffnen den Bereich serverseitig vorbelegt; Tastaturfokus und Auf-/Zuklappzustand werden vollständig über das Stylesheet dargestellt. Die Asset-Version wurde erneut angehoben, damit keine ältere Steuerungsfassung aus dem Browsercache verwendet wird.
- Mobile Angebots- und Kundenlisten überarbeitet: Suche und Filter lassen sich auf kleinen Bildschirmen platzsparend ein- und ausklappen, primäre Listeninformationen erscheinen als kompakte Karten, Aktionen besitzen ausreichend große Touch-Ziele und die Kunden-Alphabetsuche sowie die Kopfleistenaktionen sind horizontal bedienbar. Die Angebotsliste verwendet ein eigenständiges Premium-Vorgangskarten-Design im bestehenden WeConnect-Raster: Nummern- und Statuskopf, großzügige Kunde-/Titelhierarchie, ruhige Projektzeile, visuelle Laufzeitachse und farbcodierter Team-Stack. Mobil öffnet die vollständige Karte die Details; PDF und Bearbeiten sind als kompakte Icon-Werkzeuge direkt am Kunde-/Titelbereich verankert. Nur eine tatsächlich anstehende Freigabe bleibt als begründete Hauptaktion sichtbar. Am Desktop verwenden Details, PDF und Bearbeiten wieder einheitliche Icon-Buttons mit Tooltip und zugänglicher Beschriftung. Außen- und Innenabstände folgen dem 8-/16-Pixel-System; unter 350 Pixel Breite werden Datum und Team gezielt verdichtet.
- Angebots-Außendienst aus Unternehmensstammdaten vereinheitlicht: Bei neuen Angeboten hat der im Kunden-/Unternehmensstamm gepflegte Standard-Außendienst nun Vorrang und wird auch bei Auswahl über die Unternehmens-Livesuche unmittelbar vorbelegt. Superadmins können in der Angebotsliste zusätzlich alle bestehenden Angebote ohne aktiven Außendienst gesammelt aus diesen Stammdaten ergänzen; aktive manuelle Zuordnungen bleiben unverändert, die Aktion ist CSRF-geschützt und wird protokolliert.
- Anfrage- und Bestellformulare um kundenspezifische Preislisten und mehrere Ladungspositionen erweitert (`306_customer_form_price_lists_and_load_items.sql`). Preislisten werden als unveränderliche Version aus einem Kundenangebot erzeugt, erst nach ausdrücklicher Aktivierung im Formular verwendet und bei jeder Übermittlung samt Beschreibung und Preis als Snapshot gespeichert. Abgelöste Versionen werden archiviert; spätere Angebotsänderungen verändern bestehende Formularpreise nicht.
- Ladungspositionen können je Formular beliebig oft mit Colli-Anzahl, Lademittel, Sonderbezeichnung, Abmessungen, Gewicht je Colli, Stapelbarkeit und Warenbeschreibung erfasst werden. Gesamtgewicht und -volumen werden serverseitig berechnet; Kiste, Bund und Sonderformat stehen zusätzlich zu den bestehenden Lademitteln zur Verfügung.

## 01.09.2026

- HTTP 500 im öffentlichen Anfrageformular behoben: Beim Auslagern der Ansicht aus dem Monolithen ging der Namespace-Bezug des Laufzeit-/Aviso-Services verloren. Die View verwendet nun den vollständig qualifizierten Service-Namen; ein ausführbarer Rendering-Test prüft den normalen GET-Formularpfad einschließlich Aviso-Auswahl.
- Angebotsprüfung repariert: Die Vollständigkeitsprüfung von Stückgut-/LTL-, FTL- und weiteren Tagespreispositionen verwendet nun direkt `OfferValidationService::spotRowComplete`. Der nach der Monolith-Auslagerung verbliebene String-Callback auf die nicht mehr vorhandene globale Funktion `offer_validation_spot_row_complete` wurde entfernt; die Prüfung bricht dadurch nicht mehr mit `array_filter()`-Fehler ab.
- Der neue Angebotsbaustein **Seefracht** ermöglicht die schnelle Erfassung mehrerer Relationen mit nur fünf Kerneingaben: Abgang, Ziel, Container, Preis und Angebotsgültigkeit. Incoterms, Containergröße/-typ, Preis und Währung stehen kompakt in einer Zeile; Routing, Carrier, Laufzeit, Lade-/Entladezeit sowie separate Kosten bleiben aufklappbar. Import- und Exportvorlagen aktivieren die üblichen Zoll- und Dokumentenpositionen mit einem Klick, Relationen lassen sich duplizieren und die formatierte PDF-/Klartextausgabe entsteht automatisch. Die Fachlogik liegt vollständig in `SeaFreightOfferService` und `SeaFreightRenderer`; Migration `304_offer_sea_freight_block.sql` legt die eigene Kategorie **Seefracht** und darin automatisch den wiederholbaren Baustein in der Struktur **Logistik-Leistungen → Seefracht** an. Eine manuelle Neuanlage über den Bausteinkatalog ist nicht erforderlich.
- Intermodal vollständig aus dem Frontcontroller herausgelöst: 69 globale Funktionen für Angebotsdaten, Umschlagplätze, Geocoding, Straßen- und Schienenrouting, Kartenkacheln, PNG-/SVG-Erzeugung sowie Formular-, PDF- und Klartextausgabe wurden in `IntermodalOfferService`, `IntermodalRoutingService`, `IntermodalMapService` und `IntermodalRenderer` verschoben. Die betriebliche PDF-Kartendiagnose verwendet nun `IntermodalDiagnosticsService` und eine eigene View. Controller, Angebotsbearbeitung und PDF-Ausgabe greifen direkt auf die neuen Klassen zu. `public/index.php` sank von 28.837 auf 27.062 Zeilen; die Monolith-Schranke verhindert die Rückkehr der entfernten Intermodal-Funktionen.
- Die kundenspezifische Frachtmatrix eines Angebotsbausteins kann nun direkt über **Matrix löschen** entfernt werden. Nach einer ausdrücklichen Sicherheitsabfrage werden Angebotszeilen, Snapshot-Zeilen und -Zellen, Preisänderungsprotokolle sowie die Matrix-Grunddaten dieses Bausteins gemeinsam in einer Transaktion gelöscht. Die zentrale Tarifmatrix, ihre Zonen und Preiszeilen bleiben unverändert und können anschließend erneut übernommen werden.
- Frachtmatrizen und Zonenmodelle vollständig aus dem Frontcontroller herausgelöst: 57 globale Matrix-, Import-, Zonenmodell-, Katalog- und XLSX-Funktionen sowie der fachliche Bereitschafts-Handler wurden in `FreightMatrixParser`, `ZoneModelService`, `FreightMatrixCatalogService`, `FreightMatrixExportService` und eine eigene Bereitschafts-View überführt. `FreightMatrixImportService`, `OfferFreightSaveService`, Controller und Angebotsviews verwenden die Klassen direkt. Matrixauswahl, Importvorschau und Fehleranzeige liegen nicht mehr als HTML im Controller, sondern in getrennten Views. `public/index.php` sank von 30.132 auf 28.837 Zeilen; die Monolith-Schranke sichert die neue Obergrenze und verhindert die Rückkehr der entfernten globalen Funktionen.

## 31.08.2026

- Beim Speichern eines Folgeleads fragt WeConnect nun ausdrücklich, ob der Ausgangslead auf „Erledigt“ gesetzt werden soll. Bei Bestätigung setzt der Server den Status auf `completed`, entfernt die offene Wiedervorlage, hält den Abschlusszeitpunkt fest, synchronisiert den Wiedervorlagenkalender und protokolliert die Änderung im Leadverlauf sowie Auditlog. Bei Ablehnung bleibt der Ausgangslead unverändert offen.
- Tagespreis-/Spot-Preisanfragen vollständig aus dem Monolithen herausgelöst: 100 globale `wenzel_spot_*`-Funktionen wurden in `SpotPriceRequestService`, `SpotPriceRequestRenderer` und `SpotPriceRequestSchemaService` überführt; der bestehende `OfferPriceRequestService` bleibt die Ablaufgrenze für die HTTP-Aktionen. Status- und Typkatalog, Länder und Relationen, Payload-/Preisnormalisierung, Sperren, Persistenz, Disponentenantworten, Mail- und Übernahmelogik sowie Formular-, Detail- und Listendarstellung besitzen damit benannte Zuständigkeiten. Controller, Angebotsservices, Validierung und Views rufen die Klassen direkt auf. `public/index.php` sank von 32.661 auf 30.132 Zeilen; die Monolith-Schranke verhindert die Rückkehr globaler Spot-Funktionen.
- Gewonnene beziehungsweise angenommene Ausschreibungen sind in der Übersicht nun klar als Erfolg markiert: Die vollständige Zeile verwendet die grüne Erfolgsfläche und eine kräftige linke Erfolgsleiste. Die Standardansicht blendet gewonnene Ausschreibungen aus; der Statusfilter kann weiterhin gezielt „Gewonnen“ oder neu „Alle inkl. gewonnene“ anzeigen.
- Die Ausschreibungsübersicht kennzeichnet Frist- und Abschlussstatus nicht mehr mit einem separaten Ampelpunkt am Zeilenanfang. Stattdessen erhält der vollständige Listeneintrag gemäß Designvorgabe eine dezente grüne, gelbe, rote oder graue Hintergrundfläche; die Farblegende und der erklärende Tooltip bleiben erhalten.
- Nächsten Monolith-Schnitt umgesetzt: Rund 2.300 Zeilen regelbasierte Angebotsstruktur und Angebotsprüfung wurden aus `public/index.php` in `OfferStructureService` und `OfferValidationService` verschoben. Hierarchie, Nummerierung, Sortierung, automatische Parent-/Child-Zuordnung, Prüfregeln und Checkliste besitzen damit klar getrennte Zuständigkeiten; alle Controller, Bausteinservices und Views rufen die Klassen direkt auf. Zusätzlich wurde der nachweislich ungenutzte alte Dashboard-Dispatcher mit rund 330 Zeilen entfernt. Der Frontcontroller sank von 35.330 auf 32.661 Zeilen. Die Monolith-Schranke verhindert die Rückkehr der entfernten globalen Funktionen und fixiert die neue Größenobergrenze.
- Ausschreibungsübersicht neu gegliedert: Die bisherige neunteilige Tabelle wurde durch kompakte Vorgangszeilen ersetzt, in denen Kunde und Titel, Abgabefrist samt relativer Dringlichkeit, Status, offene/gesamte Preisanfragen und Dokumentzahl klar gruppiert sind. Ampelfarben besitzen eine Legende, Filter können sichtbar zurückgesetzt werden und die Liste verwendet die zentrale Seitennavigation mit 25 Einträgen je Seite. Personenangaben folgen der Angebotsliste: Inhaber, Innendienst und Außendienst erscheinen platzsparend als farbige Initialen mit dem vollständigen Namen im Tooltip; nicht zugeordnete Rollen sind eindeutig gekennzeichnet. Die Darstellung wurde als Desktop-Vorschau mit langen realistischen Ausschreibungstiteln visuell geprüft.
- HTTP 500 auf sämtlichen Angebotsdetailseiten behoben: Die mit der Mehrfachzuordnung ergänzte Disponentenkarte verwendete einen nicht vorhandenen Legacy-Funktionsnamen. Die Darstellung läuft nun über den modularen `OfferContactCardRenderer`, zeigt beliebig viele Disponenten einschließlich PDF-Hinweis und besitzt einen ausführbaren Regressionstest für gefüllte und leere Zuordnungen.
- Repositoryweit verbindliche Architekturregel ergänzt: Der Monolith ist für neue Funktionen, Weiterentwicklungen und fachliche Fehlerbehebungen geschlossen. `public/index.php` und die Übergangs-Handler unter `app/Services/RouteHandlers/` dürfen keine neue Fachlogik erhalten; betroffene Altlogik ist vor einer Erweiterung in Controller, Services und gegebenenfalls Views auszulagern. Neue Pfade müssen deklarativ und mit expliziter Zugriffsregel in `app/Http/routes.php` registriert werden. Nur fachlich neutrale Bootstrap-, Security-Header- oder Router-Initialisierungsänderungen sind als dokumentierte Ausnahme zulässig.
- Automatische Architektur-Schranke `tests/monolith_growth_guard_test.php` ergänzt. Sie stoppt neue Übergangs-Handler, ein Anwachsen von `public/index.php` oder vorhandenen Route-Handlern sowie neue fachliche Top-Level-Routen im Frontcontroller; gezieltes Verkleinern und Entfernen der Altstruktur bleibt möglich.
- Öffentliche Anfrage und Bestellung vollständig aus den Übergangs-Handlern herausgelöst. Controller, Ablauf-, Validierungs-, VAT-, Mail- und Formatierungsservices, Repository und View bilden nun einen abgegrenzten vertikalen Ausschnitt. Speicherung und Lead-Erzeugung laufen über das Repository; die Handler `public-request.php` und `public-request-uid-check.php` sowie alle globalen `wenzel_public_request_*`-Funktionen in `public/index.php` wurden entfernt.
- Dauerhaft deaktivierte Address0-Testfunktion bereinigt: `/admin/system/address0-import-test` lieferte bereits vor der Bereinigung bei jedem Aufruf ausschließlich HTTP 404. Die beiden Routendeklarationen, die Controller-Delegation und 882 Zeilen unerreichbarer Übergangscode wurden entfernt. Die Architektur-Schranke verhindert eine versehentliche Wiedereinführung; produktiver BMD-UID-Import und Cronverarbeitung bleiben unverändert.
- Ausschreibungsmodul aus `public/index.php` herausgelöst: 97 globale `wenzel_tender_*`-Funktionen und rund 2.300 Zeilen Tender-Fach- und Darstellungslogik wurden in klar getrennte Schema-, Zugangsdaten-, Dokument-, Katalog-, Reminder-, Notiz-, Repository-, Mail- und Public-Link-Services sowie `app/Views/TenderRenderer.php` verschoben. Controller, bestehende Admin- und Public-Routen, Berechtigungen, Dokumentpfade und Reminder-Cron bleiben kompatibel. Die Monolith-Schranke verhindert die Rückkehr globaler Tender-Funktionen und prüft die zentralen Dokumentverzeichnisse.
- Die verbliebenen fachlichen Routen wurden aus `public/index.php` entfernt und vollständig in `app/Http/routes.php` registriert. Neue Controller bündeln öffentliche Anfrage, Anmeldung, Systemlaufzeit, Benutzerverwaltung, Hilfe, Datenpflege und statische Assets; die verlustfrei übernommenen großen Handler liegen route-spezifisch unter `app/Services/RouteHandlers/`. Cron-Endpunkte und Branding-Ausgabe besitzen eigene Services. Der Router unterstützt die abgesicherte Font-Präfixroute `/storage/fonts/*`; bestehende Cronwrapper bleiben über deklarative Aliasse kompatibel. Berechtigungs-, M365-, Cron-, Branding- und vollständige PHP-Regressionsprüfungen wurden auf die neue Struktur umgestellt.
- Abgeschlossene, fehlgeschlagene oder abgebrochene Newsletter-Kampagnen mit Empfängerquelle **System** lassen sich über **Erneut senden an anderen System-Kontakt** in einen separaten Entwurf übernehmen. Inhalte, Absender, CC/BCC und Anhänge werden kopiert, die alte Empfänger- und Lead-Verknüpfung hingegen geleert; die ursprüngliche Versandhistorie bleibt unverändert.
- Inaktive Ansprechpartner sind im Ansprechpartner-Tab der Kundenakte nun mit einem hellgrauen neutralen Zeilenhintergrund und dem sichtbaren Status „Inaktiv“ gekennzeichnet. Aktive Kontakte bleiben unverändert; archivierte Kontakte weiterhin ausgeblendet.
- Intern freigegebene Kundendokumente können auf der Detailseite nun direkt über **Dokument senden** verschickt werden. Die Aktion aktiviert bei Bedarf den sicheren externen Dokumentlink und sendet ihn in einem Schritt an die kontrollierbare Empfängeradresse; bereits freigegebene Dokumente lassen sich erneut versenden. Freigabe und Versand bleiben vollständig protokolliert.
- Angebote unterstützen mehrere gleichzeitig zugeordnete Disponenten durchgängig. Die Mehrfachauswahl ist in den Grunddaten eindeutig gekennzeichnet; Angebotsdetail, Übersicht, Bereichsleitungs-/Auftragsmail-Ableitung und Annahmebenachrichtigung berücksichtigen alle ausgewählten Disponenten.
- Im Angebotsbaustein **Frachtkosten Tagespreis** steht für Stückgut-/LTL- und FTL-Relationen zusätzlich zu „Relation entfernen“ die Aktion „Relation duplizieren“ bereit. Sämtliche aktuell eingegebenen Relations-, Adress-, Positions-, Preis- und Optionswerte werden übernommen; die Kopie wird direkt darunter eingefügt und korrekt neu nummeriert.
- Die Newsletter-Empfängerquelle **System** ist nun auch bei Kampagnen auswählbar, die direkt oder aus einer Vorlage angelegt wurden. Der Editor bietet dafür eine Livesuche nach Kundenkontakten, übernimmt den vollständigen Personalisierungskontext in die Vorschau und lässt den Kontakt beim Speichern serverseitig erneut validieren. Bereits gespeicherte Systemempfänger bleiben als unveränderlicher Snapshot geschützt.
- Bei der Neuanlage von Angeboten und Ausschreibungen wird der Wenzel-Kontakt des angemeldeten Benutzers nun gemäß seiner Systemrolle vorbelegt: Innendienst im Innendienst-Feld, Außendienst im Außendienst-Feld. Berücksichtigt werden die direkte Kontaktverknüpfung und ersatzweise die Benutzer-E-Mail; bestehende Vorgänge und manuelle Zuordnungen bleiben unverändert.
- Benachrichtigungen an Lead-Verantwortliche ersetzen Platzhalter in Editor.js-Vorlagen nun strukturell innerhalb der dekodierten Felder. Kundenbezeichnungen mit Anführungszeichen – beispielsweise `"CARSAN"` – können das Vorlagen-JSON dadurch nicht mehr beschädigen; Mailabsätze, Lead-Link und Grußformel werden als formatiertes HTML statt als sichtbarer JSON-Quelltext versendet. Der konkrete Outlook-Fall „AL-KO Production Austria GmbH · Kennenlernen“ ist als ausführbarer Regressionstest abgedeckt. Betreffzeilen werden auf Klartext normalisiert und das Mailprotokoll speichert den lesbaren Nachrichteninhalt.

## 28.08.2026

- Die Angebotsübersicht zeigt Außendienst unter der kurzen Überschrift **AD** und Disponent unter **D**. Aus Platzgründen werden Kurzzeichen in farblich getrennten Personenkreisen verwendet; der vollständige Name steht im Tooltip, mehrere Zuordnungen werden vollständig nebeneinander dargestellt. Für Tagespreisangebote greift die Liste ersatzweise auf den angebotsweiten verantwortlichen Disponenten zurück. Beide Namen sind in der bestehenden Livesuche enthalten. Der Aktionsbereich am Zeilenende ist fest zweizeilig: Details und gegebenenfalls Freigabe oben, PDF und Bearbeiten darunter; die Papierkorb-/Löschaktion wurde aus der Liste entfernt. Die Datumsspalte heißt kompakt „Datum“, die Angebotsnummer bleibt einzeilig und der redundante Versionsbadge entfällt.
- Die Angebotsdetailseite zeigt zusätzlich den zugeordneten Disponenten. Im neuen Bereich „Auftragsabwicklung“ kann ein Benutzer mit `offers.edit` die externe Shipping.net-Auftragsnummer eintragen, ändern oder leeren. Diese operative Angabe bleibt auch bei inhaltlich gesperrten beziehungsweise bereits angenommenen Angeboten pflegbar, wird im Änderungsprotokoll erfasst und durch Migration `303_offer_shippingnet_order_number.sql` in `offers.shippingnet_order_number` gespeichert.

## 27.08.2026

- WeMail prüft vor dem Löschen, ob das ausgewählte persönliche beziehungsweise freigegebene Postfach tatsächlich über `Mail.ReadWrite` beziehungsweise `Mail.ReadWrite.Shared` verfügt. Fehlt der Schreibumfang, wird kein aussichtsloser Graph-Aufruf mehr ausgelöst: Die Fehlermeldung bietet unmittelbar „WeMail-Schreibzugriff freigeben“ an und führt nach der Microsoft-Zustimmung in dieselbe Nachricht zurück. Microsoft-Fehler `403 AccessDenied` werden ebenfalls in diesen geführten Ablauf übersetzt; bei Shared Mailboxes weist WeMail zusätzlich auf das erforderliche Exchange-Recht „Full Access“ hin. Eine Erneuerung mit fehlendem Schreibumfang fordert den Microsoft-Consent ausdrücklich erneut an.
- Lead-Kundenmails verwenden bei Testmail und echtem Kundenversand nun denselben Outlook-tauglichen Info-Mail-Rahmen wie das Newslettersystem: zentrierte, global über `newsletter_mail_width` verwaltete Inhaltsbreite, weiße Grundfläche, identische Außen- und Innenabstände, 16-Pixel-Typografie sowie linke Textausrichtung. Inhalt und persönliche Signatur liegen gemeinsam innerhalb dieser Fläche; der allgemeine Systemmail-Rahmen wird auf diesem Versandweg nicht zusätzlich erzeugt. Die gemeinsame Rahmenfunktion verhindert künftig abweichende Newsletter- und Lead-Mail-Layouts.
- Im Kundenakt ist über den Tab „Angebote & Ausschreibungen“ eine neue kundenbezogene Angebotsauswertung erreichbar. Sie unterstützt aktuelles und voriges Jahr, frei wählbare Jahre, Gesamtjahr und Q1 bis Q4 sowie den Vergleich zweier Jahre oder Zeiträume. Grundlage sind Angebote ab Versand; Entwürfe und nur vorbereitete beziehungsweise freigegebene Angebote bleiben ausgeschlossen. Gewonnen/verloren wird als Tortendiagramm ausschließlich über entschiedene Angebote dargestellt, während Versandbasis, Zeiträume und Ablehnungsgründe Balkendiagramme mit exakten Werten verwenden. Migration `302_customer_offer_analytics_permission.sql` ergänzt die konfigurierbare Berechtigung `offers.analytics`, initial für Admin, Superadmin und Sysadmin; der systemweite Superadmin-Vollzugriff bleibt erhalten.
- Die Angebotsauswertung zeigt neben sämtlichen absoluten Zahlen auch Prozentwerte. Gewonnen, verloren und offen beziehen sich auf alle versendeten Angebote; die Tortendiagramm-Legende verwendet die bereits entschiedenen Angebote als Basis, Ablehnungsgründe die verlorenen Angebote des jeweiligen Zeitraums.
- Die Kundenbearbeitung bündelt öffentliche Zugänge im eigenen aufklappbaren Bereich **Anfrage- & Bestellzugang**. Er steht auf derselben Ebene und verwendet dieselbe Darstellung wie „Stammdaten & Nummern“; eine zusätzliche Reiterleiste wird nicht verwendet. Anfragecode, Bestellcode, direkte Links, Laufzeit, Status, Nutzung und Bestellvorgaben sind dort zusammengefasst. Nach Speichern, Code-Erzeugung oder einem Zugangsfehler wird der Bereich automatisch geöffnet; Kundendaten und Zugangsaktionen bleiben technisch getrennte Formulare.
- Tag-Namen im geöffneten Tag-Auswahlpanel verwenden nun zuverlässig die dunkle globale Textfarbe auf weißem Hintergrund. Die weiße Beschriftungsfarbe der umgebenden dunklen Aktionsfläche kann die Optionen nicht mehr überschreiben. Umgekehrt wird die Feldüberschrift „Tags“ auf der dunklen Aktionsfläche ausdrücklich weiß dargestellt; Tag-Farbpunkt, Auswahlzustand und kontrastabhängige Tag-Badges bleiben unverändert.

## 26.08.2026

- Bei der Neuanlage eines Kunden steht die UID-Nummer samt Prüfen-Aktion, Syntaxhinweis und VIES-Abgleich nun als erstes Eingabemodul im Abschnitt „Stammdaten & Nummern“ und erhält automatisch den Eingabefokus. Damit kann der übliche Ablauf mit UID-Prüfung und anschließender Übernahme der ermittelten Stammdaten direkt beginnen. Beim Bearbeiten bestehender Kunden bleibt die UID im Abschnitt „Register & Identifikation“.
- Die innere Hauptzeile der Newsletter-Versandwarteschlange nutzt nun die vollständige Breite der dunklen Aktionsfläche. Dadurch steht „Queue jetzt verarbeiten“ bündig am rechten Außenrand statt zu weit innerhalb der Fläche; auf schmalen Ansichten greift weiterhin der globale responsive Umbruch.
- Beim Übernehmen einer Outlook-Mail als neuen Lead verwendet die Unternehmensauswahl nun die definierte WeConnect-Livesuche nach Firmenname, Kundennummer oder Ort statt einer vollständig geladenen Auswahlliste. Treffer erscheinen in der global gestalteten, per Tastatur bedienbaren Ergebnisliste; erst die bewusste Auswahl übernimmt das Unternehmen und filtert die Ansprechpartner. Eingebettete Outlook-Bilder werden für die Mailvorschau über ihre Graph-Anhänge und Content-IDs geladen, sicher als lokale Data-URLs eingebettet und mit denselben Größen- und Typgrenzen wie im WeMail-Lesebereich geschützt.
- In der Kampagnenliste der Newsletter-Übersicht steht der Statusbadge, beispielsweise „Versendet“, nun direkt unter dem zugehörigen Öffnen-Button. Die separate Statusspalte entfällt; ein geplanter Versandzeitpunkt bleibt gemeinsam mit dem Badge im rechtsbündigen Aktionsblock sichtbar.
- Die Versandwarteschlangen-Aktionsfläche der Newsletter-Übersicht verwendet nun vollständig die globalen Focus-Surface-Strukturklassen. Überschrift und Zusammenfassung übernehmen dadurch auf dem dunklen Hintergrund zuverlässig die vorgesehene weiße Schriftfarbe; die Queue-Aktion bleibt über die zentrale Aktionsklasse konsistent ausgerichtet.
- Im Newsletter-Kampagneneditor befindet sich „Zur Übersicht“ nun in der dafür vorgesehenen Aktionsfläche des globalen Seitenkopfs statt in einer separaten, rechtsbündigen Zeile darunter; Statusbadge und mobile Umbruchlogik nutzen ebenfalls die Header-Komponente. Der Versandstatusbereich verwendet die vollständigen Focus-Surface-Klassen, sodass Überschrift und Zusammenfassung auf dem dunklen Hintergrund regelkonform weiß und kontrastreich dargestellt werden. Die Entwurfsaktion bei abgebrochenen Kampagnen verwendet dort die definierte helle Sekundärvariante.
- Info-Mail-Kampagnen verwenden im echten Versand nun dieselbe zentrierte 640-Pixel-Grundfläche, Innenabstände, 16-Pixel-Typografie und linke Textausrichtung wie die Editorvorschau. Die bisherige reine `max-width`-`div`-Struktur wurde durch verschachtelte Präsentationstabellen mit expliziten Breiten und Zellstilen ersetzt, weil insbesondere Outlook die CSS-Maximalbreite und vom Body geerbte Typografie nicht zuverlässig einhält. Zweispaltenbereiche, Bilder und Signatur bleiben dadurch innerhalb der zentral konfigurierten Mailingbreite.
- Der Newsletter-Queueversand erzeugt öffentliche Bild-, Anhang-, Abmelde- und Statuslinks nicht mehr aus dem Hostkontext des Cronprozesses. Alle ausgehenden URLs verwenden nun zentral die konfigurierte externe HTTPS-Basisadresse (`app_base_url`, mit sicherem WeConnect-Fallback). Dadurch enthält der echte Empfängerversand keine unerreichbaren `http://localhost/...`-Bildquellen mehr und verhält sich wie die zuvor bereits funktionierende Testmail.
- Abgebrochene, fest mit einem Lead verbundene Newsletter-Kampagnen können wieder als derselbe Entwurf geöffnet werden, sofern noch keine Zustellung, kein Versandversuch und keine Empfängerrückmeldung vorliegt. Dabei werden ausschließlich die nicht begonnenen Queue-Einträge entfernt und Queue-, Termin-, Abbruch- sowie Benachrichtigungsstatus zurückgesetzt; Inhalt, Anhänge und die eindeutige Lead-Verknüpfung bleiben erhalten. Bereits begonnene oder dokumentierte Kampagnen bleiben aus Nachvollziehbarkeitsgründen gesperrt. Normale abgebrochene Newsletter werden weiterhin als neuer Entwurf kopiert, sodass deren Versandhistorie erhalten bleibt.
- Bilder, die im WeMail- oder Kundenmail-Editor direkt in den Nachrichtentext eingefügt beziehungsweise aus der Zwischenablage übernommen werden, werden vor dem Versand aus sicheren `data:image`-Quellen in echte Inline-Mailanhänge umgewandelt. HTML und Anhang werden über eine eindeutige Content-ID (`cid:`) verbunden; Microsoft Graph erhält `isInline` und `contentId`, SMTP/PHP-Mail verwendet einen standardkonformen `multipart/related`-Teil. Unterstützt werden PNG, JPEG, GIF und WebP bis 3 MB je Bild, maximal zehn Bilder beziehungsweise 15 MB insgesamt. Der WeMail-Editor bietet dafür eine sichtbare Bildaktion.
- WeMail reduziert die Microsoft-Graph-Latenz beim Navigieren deutlich: Die vollständige rekursive Ordnerstruktur wird je Postfach 90 Sekunden in der Benutzersession zwischengespeichert, beim Anlegen von `» ERLEDIGT` invalidiert und über den Aktualisieren-Button mit `refresh=1` bewusst umgangen. Abgelaufene Cacheeinträge werden entfernt.
- Der zentrale Microsoft-Graph-Client verwendet innerhalb eines PHP-Requests einen persistenten cURL-Handle mit `curl_reset()`, sodass cURL bestehende TCP-/TLS-Verbindungen wiederverwenden kann. Das Öffnen einer WeMail-Nachricht lädt vollständigen Body und Anhangliste über `wenzel_graph_request_multi_get()` gleichzeitig; fehlende Multi-cURL-Unterstützung fällt kontrolliert auf sequenzielle Einzelaufrufe zurück.
- WeMail löst eingebettete Outlook-Bilder im Mailinhalt auf: Die Anhangliste verwendet ausschließlich die von der Graph-Basisklasse unterstützten Felder; Content-ID und Bildinhalt werden anschließend gezielt je Inline- beziehungsweise `cid:`-Bildkandidat geladen. Die Zuordnung erfolgt über `contentId` und ersatzweise Dateiname, auch wenn Exchange einen verwendeten Bildanhang nicht korrekt mit `isInline=true` kennzeichnet oder die HTML-Content-ID einen zusätzlichen Outlook-Suffix wie `@01...` besitzt. Bei fehlendem beziehungsweise generischem MIME-Typ wird der sichere Bildtyp aus der Dateiendung bestimmt. Unterstützt werden PNG, JPEG einschließlich üblicher MIME-Varianten, GIF, WebP und BMP bis 5 MB je Bild beziehungsweise 15 MB pro Nachricht; damit erscheinen insbesondere Logos aus Outlook-Signaturen. Reine Inline-Anhänge werden auch dann abgefragt, wenn Microsoft Graph `hasAttachments=false` meldet.
- WeMail setzt „Antworten“, „Allen antworten“ und „Weiterleiten“ vollständig um. Toolbar und Kontextmenü öffnen einen Rich-Text-Editor mit aktionsabhängig vorbelegten An-/CC-Empfängern, editierbarem Betreff, BCC, persönlicher Signatur, sicher reduziertem bisherigen Nachrichtenverlauf und bis zu zehn neuen Anhängen à maximal 3 MB. Der Versand nutzt native Microsoft-Graph-Entwürfe (`createReply`, `createReplyAll`, `createForward`) und wird erst über „Mail jetzt senden“ ausgelöst; dadurch bleibt der Outlook-Konversationsbezug erhalten, und beim Weiterleiten bleiben vorhandene Originalanhänge im nativen Entwurf. Versand und Fehler werden auditiert.

## 25.08.2026

- WeMail unterstützt die üblichen Tastenkürzel zum Löschen der aktuell geöffneten beziehungsweise per Tastatur markierten Nachricht: `⌘ + Rückschritt` unter macOS und `Entf` unter Windows. Die Tastaturbehandlung gilt auch dann, wenn der Fokus innerhalb des isolierten HTML-Mailinhalts liegt. Die bestehende Sicherheitsabfrage bleibt erhalten; innerhalb von Such-, Formular- und Editorfeldern werden die Kürzel nicht abgefangen.
- WeMail prüft beim ersten tatsächlichen Öffnen von „Verschieben in Ordner“ im gewählten Microsoft-Postfach den obersten Ordner `» ERLEDIGT` und legt ihn bei Bedarf automatisch über Microsoft Graph an. Der Ordner wird unmittelbar als Verschiebeziel angeboten; ein vorhandener gleichnamiger Ordner wird wiederverwendet.
- Mit `/mail` wurde die eigenständige Vollbild-Grundoberfläche „WeMail“ ergänzt; `/admin/wemail` bleibt als kompatibler Einstieg bestehen. Sie erscheint als eigener Hauptnavigationspunkt neben WeConnect, ist für den separaten Host `wemail.wenzel-logistics.com` vorbereitet, nutzt die bestehenden persönlichen und freigegebenen Microsoft-Postfächer und gliedert sich in Postfach-/Ordnerspalte, Nachrichtenliste und Lesebereich. Die erste Spalte lässt sich per Icon ein- und ausblenden; der Zustand bleibt am Desktop lokal erhalten und wird auf schmalen Ansichten als Fly-in/Fly-out mit Hintergrundfläche dargestellt. Die bestehende Lead-Zuordnung ist direkt aus der Nachricht erreichbar.
- WeMail öffnet aus der WeConnect-Hauptnavigation in einem neuen Browserfenster beziehungsweise Tab. Die Ordnerstruktur wird über das stets sichtbare Menü-Icon in der Kopfzeile ein- und ausgeblendet. Unterordner werden ohne wiederholten Präfix „Posteingang /“ beschriftet. Die Breiten von Ordnerspalte und Nachrichtenliste lassen sich an sichtbaren Trennlinien mit der Maus oder per Touch verändern und werden lokal je Browser gespeichert.
- Beim Ausblenden der WeMail-Ordnerstruktur verschwinden Spalte, Trennlinie und Rahmen nun vollständig. Der zuvor am linken Rand verbleibende separate Icon-Schalter wurde entfernt; zum erneuten Einblenden dient das stets sichtbare Menü-Icon in der Kopfzeile.
- Nachrichteneinträge in WeMail besitzen ein eigenes Kontextmenü für Rechtsklick und Tastatur. Es öffnet die Nachricht im aktuellen oder in einem neuen Fenster und führt abhängig von der vorhandenen Zuordnung zu „Lead zuordnen“ beziehungsweise direkt zum bereits verknüpften Lead; außerhalb der Nachrichtenliste bleibt das Browser-Kontextmenü unverändert.
- Das WeMail-Kontextmenü kann Nachrichten nun in einen anderen verfügbaren Outlook-Ordner verschieben oder nach Rückfrage löschen. „Anhang zu Kunde“ und „Anhang zu Lead“ öffnen eine Zielauswahl und speichern alle nicht-inline Dateianhänge als kontrollierte Kunden- beziehungsweise Lead-Dokumente. Microsoft-Graph-Aktionen, Ziel und Anzahl werden im Audit protokolliert; für Kundendokumente gelten weiterhin die globale Dateityp- und 25-MB-Grenze.
- Nachrichten mit Anhängen werden in der WeMail-Mailliste mit dem üblichen Büroklammer-Symbol direkt neben dem Empfangszeitpunkt gekennzeichnet. Bei ungelesenen Nachrichten wird das Symbol zusätzlich in der Akzentfarbe hervorgehoben.
- Die Büroklammer-Kennzeichnung besitzt eine feste, kompakte Iconfläche und bleibt dadurch auch bei langen Absendern oder Betreffzeilen eindeutig sichtbar; ungelesene Mails erhalten eine hellgrüne Iconfläche.
- Das Anhangsymbol in der WeMail-Mailliste verwendet statt Grau auf Grau nun eine dunkelgrüne Büroklammer auf weißer, klar umrandeter Iconfläche. Bei ungelesenen Nachrichten heben hellgrüner Hintergrund und grüner Rahmen den Anhang zusätzlich hervor.
- Die Anhangkennzeichnung verwendet systemweit in WeMail nun eine eigene, versionsunabhängige Büroklammer als CSS-Maske. Die produktiv geladene UIkit-Iconversion erzeugte sowohl für `paperclip` als auch `attachment` nur eine leere Iconfläche; ein anschließend eingebettetes SVG wurde im ausgelieferten Nachrichtenbereich ebenfalls entfernt. Die CSS-Maske sitzt direkt auf der bestehenden Iconfläche und bleibt dadurch in Mailliste, Anhangfilter, Anhangüberschrift und Zuordnungsaktion zuverlässig sichtbar.
- Postfach- und Absender-Icon verwenden in WeMail getrennte Elemente für die gestaltete Iconfläche und das UIkit-SVG. Eine spezifische Wrapper-Regel überschreibt dabei die allgemeine `span`-Darstellung, verhindert das Schrumpfen der Iconflächen und zentriert das Postfachsymbol exakt in seiner Kachel sowie das Personensymbol vollständig im runden Avatar statt an dessen linker oberer Kante.
- Nachrichteneinträge sowie Anhang- und Icon-Aktionen werden in WeMail beim Darüberfahren und bei Tastaturfokus nicht mehr unterstrichen. Die vorhandene Flächen-, Rahmen- und Farbhervorhebung bleibt als Interaktionsrückmeldung erhalten.
- Der bisherige Zuordnungsbutton im WeMail-Lesebereich heißt nun kompakt „Lead“ und öffnet ein Kontextmenü. Im Abschnitt „Mail“ kann die Nachricht als neuer Lead erfasst oder einem bestehenden Lead zugeordnet werden. Im Abschnitt „Anhang“ lassen sich die Anhänge über „Neuer Lead“, „Zu bestehendem Lead“ oder „Zu Unternehmen“ weiterverarbeiten; ohne Dateianhänge bleiben diese drei Aktionen sichtbar, aber deaktiviert. Bei bereits zugeordneten Mails erscheint zusätzlich der direkte Einstieg zum verknüpften Lead.
- Der runde Absender-Avatar im WeMail-Lesebereich zeigt den Zuordnungsstatus farblich: Grün steht für einen per exakter E-Mail-Adresse erkannten Ansprechpartner oder aktiven internen WeConnect-Benutzer, Orange für ein über E-Mail beziehungsweise eindeutige Absenderdomain erkanntes Unternehmen und Rot für einen nicht zuordenbaren Absender. Ein Tooltip benennt Status und – sofern vorhanden – den erkannten Kontakt beziehungsweise das Unternehmen.
- Der Ghost-Button „WeConnect“ ganz rechts in der dunklen WeMail-Kopfzeile besitzt bereits im Normalzustand weiße Schrift, einen sichtbaren hellen Rahmen und eine dezente helle Fläche. Der Hoverzustand verstärkt die Hervorhebung, ist aber nicht mehr Voraussetzung für die Lesbarkeit.
- WeConnect und WeMail verwenden feste Browser-Fensternamen. Der WeMail-Einstieg aus WeConnect öffnet beziehungsweise aktiviert `wenzel-wemail`; der WeConnect-Button in WeMail öffnet beziehungsweise aktiviert `wenzel-weconnect`. Bereits vorhandene Fenster werden dadurch wiederverwendet, anstatt bei jedem Wechsel einen weiteren Tab oder ein weiteres Fenster zu erzeugen. Admin-Unterseiten, die aus WeMail geöffnet werden, behalten die WeMail-Fensterzuordnung.
- Die WeMail-Mailliste zeigt zunächst 25 Nachrichten und bietet darunter statt einer klassischen Seitennavigation die Aktion „Mehr laden“. Jeder Aufruf erweitert die bestehende Liste kumulativ um weitere 25 Nachrichten, sodass bereits sichtbare Mails erhalten bleiben; die Kopfzeile zeigt weiterhin sichtbare und gesamte Nachrichtenanzahl.
- Der vollständige Outlook-Systemordnerzweig „Synchronisierungsprobleme“ beziehungsweise „Sync Issues“ wird in der WeMail-Ordnerstruktur nicht angezeigt. Das gilt auch für alle darin enthaltenen, beliebig tief verschachtelten Unterordner. Eine zuvor gespeicherte Auswahl eines ausgeblendeten Ordners fällt automatisch auf den ersten sichtbaren Ordner zurück.
- Die vorbereiteten WeMail-Nachrichtenaktionen enthalten nun vollständig „Antworten“, „Allen antworten“ und „Weiterleiten“ – sowohl in der Lesebereich-Symbolleiste als auch im eigenen Kontextmenü.
- Der WeMail-Lesebereich lädt für die ausgewählte Nachricht nun den vollständigen Microsoft-Graph-Mailbody statt ausschließlich `bodyPreview`. HTML-Mails werden mit eigener Content-Security-Policy in einem skriptlosen Sandbox-Iframe dargestellt; Klartextmails erscheinen vollständig mit ihren Zeilenumbrüchen. Die Nachrichtenliste verwendet weiterhin die performante Kurzvorschau.
- Der WeMail-Mailinhalt besitzt keine feste Maximalbreite von 920 Pixel und keine starre Mindesthöhe von 620 Pixel mehr. Er füllt die nach Kopf, Symbolleiste und eingestellten Spaltenbreiten tatsächlich verbleibende Browserfläche vollständig aus; notwendiges Scrollen bleibt auf den Lesebereich begrenzt.
- Die Vollbreiten-Regeln des WeMail-Lesebereichs erhalten eine neue Asset-Version. Dadurch fällt der HTML-Mailframe nach einem Update nicht mehr wegen eines veralteten Browsercaches auf die Browser-Standardbreite von 300 Pixel zurück.
- WeMail zeigt nicht-inline Anhänge der geöffneten Nachricht mit Dateiname, MIME-Typ und Größe direkt unter dem Absender an. Downloads laufen über einen angemeldeten, postfachgebundenen WeConnect-Endpunkt mit erneuter Microsoft-Graph-Autorisierung und sicheren Download-Headern; eingebettete Mailbilder werden nicht doppelt als normale Anhänge gelistet.
- Jeder Anhang in der geöffneten WeMail-Nachricht besitzt rechts zwei übereinander angeordnete Icon-Aktionen: „Öffnen“ mit Auge und „Herunterladen“ mit Downloadsymbol. PDF-, Text- und sichere Bildformate werden beim Öffnen in einem neuen Browserfenster angezeigt; nicht inline darstellbare Formate werden weiterhin als Download ausgeliefert.
- HTML-Inhalte aus dem Rich-Text-Editor von Mail-Leads werden in den Lead-Details nun formatiert statt als Quelltext angezeigt. Eine zentrale Whitelist lässt übliche Textformatierung, Listen, Tabellen und sichere HTTP(S)-, Mail- und Telefonlinks zu; Skripte, eingebettete Fremdinhalte, Formulare, Ereignisattribute und nicht freigegebene URL-Schemata werden nicht ausgeführt.
- Der Badge „KUNDENMAIL“ wurde aus dem globalen Mailrahmen der Lead-Kundenmail entfernt. Testmail und echter Kundenversand nutzen gezielt den Mailrahmen ohne Badge; andere Systemmails behalten ihre jeweils definierten Badges.
- Die globale Systemmail-Fußzeile zeigt statt „Diese Nachricht wurde automatisch über Wenzel WeConnect versendet.“ nun kompakt `wenzel-logistics.com`. Migration `301_system_mail_footer_website.sql` aktualisiert ausschließlich noch unveränderte Altwerte; individuell administrierte Fußzeilen bleiben erhalten.
- Lead-Kundenmails verwenden in Signaturvorschau, Testmail und Kundenversand nun einheitlich die unter „Meine Signatur“ gepflegten persönlichen Werte sowie das zentrale Signaturlayout. Die bisher fälschlich angehängte allgemeine Angebots-Mail-Signatur wurde in diesem Versandweg ersetzt; relative Logo- und Bildpfade werden für externe Mailprogramme in öffentliche absolute URLs umgewandelt.
- Die zusätzliche Kopfzeile „TESTMAIL · Kundenmail an …“ wurde aus dem Inhalt der Lead-Testmail entfernt. Die Testkennzeichnung erfolgt ausschließlich über das Betreffpräfix `[TEST]`; der Mailinhalt entspricht dadurch dem späteren Kundenversand.
- Im Leadbereich können Kundenmails direkt über WeConnect verfasst werden. Unternehmen und Ansprechpartner werden per Livesuche gewählt; CC/BCC, Betreff, Newsletter-erprobter Jodit-Rich-Text-Editor, optionale Anhänge, Microsoft-365-Absender und zentrale Benutzersignatur gehören zum Mail-Lead. „Entwurf speichern“ legt zunächst einen offenen Lead an und versendet nichts. Vom gespeicherten Entwurf sendet „Testmail an mich“ eine mit `[TEST]` gekennzeichnete Kontrolle ausschließlich an den angemeldeten Benutzer, ohne Kundenempfänger, CC/BCC oder Entwurfsstatus zu verändern. Erst der bestätigte Button „Mail jetzt senden“ führt den Kundenversand aus und schließt den Lead ab. Bei Start aus einem bestehenden Lead wird der Entwurf für dasselbe Unternehmen als Folgelead verknüpft. Migration `300_lead_customer_mail_drafts.sql` ergänzt die BCC-Protokollierung.
- Tag-Beschriftungen verwenden jetzt automatisch eine kontrastreiche Schriftfarbe. Sehr helle und weiße Tags erhalten dunkle Schrift sowie einen sichtbaren Rand, dunkle Tags weiße Schrift; dies gilt einheitlich für Kundenliste, Tagverwaltung und Kunden-Excel-Abgleich.
- **Design & PDF → Oberfläche → Buttons** unterscheidet die Farbdefinitionen jetzt nach Primärbutton, hellgrüner Hauptfunktion, Sekundärbutton, Gefahr/Löschen und Ghost-Button. Schrift-, Hintergrund- und Rahmenfarbe sowie die jeweiligen Hover-Zustände sind je Variante unabhängig wartbar; Text- und reine Icon-Buttons übernehmen dieselben Variantenwerte. Eine Live-Vorschau zeigt beide Buttonformen direkt neben den Einstellungen.
- Unter **Meine Benutzerdaten → Persönliche Einstellungen** kann jeder berechtigte Benutzer festlegen, ob die Kundenübersicht standardmäßig „Nur mit Umsatz“ aktiviert. Migration `299_user_preferences.sql` und der zentrale `UserPreferenceService` bilden dafür ein erweiterbares Präferenzsystem, über das künftig weitere benutzerbezogene Anzeige- und Filtervorgaben definiert werden können. Der situative Listenfilter bleibt unabhängig bedienbar; beim Speichern wird sein gemerkter Zustand auf die neue persönliche Vorgabe abgeglichen.
- Die Tag-Auswahl in der Kundenübersicht wurde durch einen globalen Tag-Picker ersetzt: ausgewählte Werte erscheinen platzsparend als farbige Chips, weitere Auswahlen als Anzahl und die Checkboxen öffnen in einem schwebenden Panel, ohne die Filterzeile zu vergrößern. Das geöffnete Panel ragt vollständig aus der dunklen Aktionsfläche heraus und wird nicht von deren normaler Überlaufbegrenzung abgeschnitten. Feldhöhe, Rahmen, Radius, Abstände, Fokuszustand, Tastaturbedienung und die nicht ausschließlich farbliche Kennzeichnung sind als verbindliche Richtlinie im Designkatalog dokumentiert.
- **Design & PDF → Oberfläche → Buttons** um vollständige globale Grunddefinitionen für Text-, Icon- und reine Icon-Buttons erweitert: Höhe, Schriftgröße/-stärke/-farbe, Zeilenhöhe, Schreibweise, Hintergrund, Rahmenfarbe/-breite, Eckenradius, horizontaler Innenabstand, Icon-Text-Abstand, Icongröße, Hover-Farben/-Anhebung, Übergangsdauer, Fokusfarbe/-breite und Deckkraft deaktivierter Zustände. Semantische Aktionsfarben bleiben erhalten; Icon-only-Buttons werden quadratisch aus der globalen Höhe aufgebaut.
- Der globale Button-Schatten ist unter **Design & PDF → Oberfläche → Buttons** vollständig wartbar: horizontaler und vertikaler Versatz, Weichzeichnung, Ausbreitung, Farbe und Deckkraft. Die Einstellung gilt einheitlich für Text-, Varianten- und Icon-Buttons; mit 0 Prozent Deckkraft kann der Schatten global deaktiviert werden.
- Im primären Aktionsbereich der Lead-Detailseite ersetzt „Intern senden“ den bisherigen Einstieg „Extern senden“. Der externe Versand bleibt im Menü „Mehr“ erreichbar.
- Die globale Buttonhöhe ist unter **Einstellungen → Design & PDF → Oberfläche** zwischen 36 und 64 Pixel wartbar (Standard 44 Pixel). „Öffnen“, Download und Löschen im Dokumentbereich der Lead-Detailseite verwenden gemeinsam diesen Wert und sind dadurch exakt gleich hoch.
- Die Aktionen der Leadliste sind zweizeilig angeordnet: Der hell-/dunkelgrüne Hauptaktionsbutton „Details“ steht allein in der ersten Zeile, „Bearbeiten“ und „Löschen“ befinden sich gemeinsam darunter.
- Der „Öffnen“-Link im Dokumentbereich der Lead-Detailseite ist als hervorgehobener Hauptaktionsbutton formatiert. Hintergrund-, Schrift- und Rahmenfarbe der hellgrünen Hauptfunktion sowie deren Hover-Zustände sind unter **Einstellungen → Design & PDF → Oberfläche → Buttons** zentral wartbar.

## 24.08.2026

- Spaltenhöhe des Newsletter-Bausteins „2 Spalten“ anhand eines zweiten Outlook-Exports korrigiert: Der erste und letzte Absatz einer Textspalte erhalten keinen zusätzlichen Standard-Außenabstand des Mailprogramms mehr. Damit bestimmen ausschließlich die administrierten Textabstände die Höhe; die unnötige graue Restfläche unter einem benachbarten automatisch skalierten Bild wird vermieden beziehungsweise auf eine tatsächlich unterschiedliche Inhaltshöhe reduziert.
- Textinnenabstände im 2-Spalten-Baustein mit Hintergrund richtungsabhängig gemacht: An der inneren Kante zum vorhandenen Spaltenabstand wird kein zusätzlicher Textabstand mehr gesetzt. Oben, unten und außen sind unter den Newsletter-Einstellungen separat von 0 bis 80 Pixel wartbar; bei einer rechten Textspalte ist „außen“ rechts, bei einer linken Textspalte entsprechend links.
- Spaltenverteilung des Newsletter-Bausteins „2 Spalten“ auswählbar gemacht. Die angebotenen Verhältnisse werden zentral in den Newsletter-Einstellungen gepflegt; initial stehen 30/70, 40/60, 50/50, 60/40 und 70/30 zur Verfügung. Bestehende Bausteine behalten auch nach einer späteren Änderung der Auswahlliste ihr gespeichertes Verhältnis. Live-Vorschau, Desktop-Mail und responsive Stapelung berücksichtigen die Auswahl.
- Bearbeitungsmaske des Newsletter-Bausteins „2 Spalten“ übersichtlicher angeordnet: Hintergrundauswahl, Spalte 1 und Spalte 2 stehen im Editor untereinander und nutzen jeweils die volle Formularbreite. Live-Vorschau und Mailausgabe bleiben unverändert zweispaltig.
- Der Newsletter-Baustein „2 Spalten“ bietet nun die Hintergrundauswahl „Kein Hintergrund“ oder „Hellgrauer Hintergrund“. Die verwendete Farbe wird zentral in den Newsletter-Einstellungen gepflegt. Bilder bleiben im Baustein bündig ohne Innen- und Außenabstand; Textbereiche erhalten 20 Pixel Innenabstand. Vorschau und versendetes Outlook-kompatibles Tabellen-HTML verwenden dieselbe Darstellung.
- Newsletter-Rich-Text-Editoren um linksbündige, zentrierte, rechtsbündige und Blocksatz-Ausrichtung ergänzt. Die ausgewählte Ausrichtung bleibt nach der sicheren HTML-Bereinigung erhalten und wird in Live-Vorschau, Vorlagen, Testmail und Queue-Versand identisch ausgegeben.
- Abstände des Newsletter-Bausteins „2 Spalten“ anhand eines Outlook-Mailexports korrigiert: Der untere Blockabstand wurde auf 8 Pixel reduziert und technisch leere Editorabsätze wie `<p><br></p>` werden in Versand und Live-Vorschau nicht mehr ausgegeben. Der gewünschte horizontale Spaltenabstand ist unter den Newsletter-Einstellungen von 0 bis 60 Pixel zentral steuerbar (Standard 20 Pixel); bei reinen Bildspalten entfällt zusätzlich der sonst für nachfolgenden Text vorgesehene Bildabstand.
- Globale Newsletter-Anhänge um zentral wartbare Kategorien erweitert (`298_newsletter_attachment_categories.sql`). Kategorien können in den Newsletter-Einstellungen angelegt, umbenannt, sortiert, ausgeblendet und reaktiviert werden. Bestehende Anhänge werden „Allgemein“ zugeordnet; Upload, Anhangsübersicht, Kampagnenauswahl und Bildauswahl zeigen die Kategorie an.
- Newsletter- und Vorlageneditor um einen Baustein „2 Spalten“ erweitert. Jede Spalte kann ein Bild aus der zentralen Bildauswahl und formatierten Text enthalten; Live-Vorschau und Versand verwenden eine mailtaugliche Tabellenstruktur und stapeln die Spalten auf kleinen Bildschirmen. Die maximale Mailingbreite ist unter `/admin/settings/newsletters` zwischen 480 und 800 Pixel einstellbar und gilt einheitlich für Newsletter, Info-Mails und Vorschau.
- Der Bilddialog im Newsletter-Vorlageneditor greift nun zusätzlich auf aktive JPG- und PNG-Dateien der globalen Anhangsbibliothek zu. Eine Auswahl wird einmalig, dedupliziert und auditierbar in die Newsletter-Bildverwaltung übernommen und anschließend wie jeder reguläre Bildblock gespeichert und versendet.
- Bestehende Newsletter-Kampagnenentwürfe können nun direkt im Editor auf eine andere Vorlage umgestellt werden. Übernommen werden Mail-Design, Betreff, Vorschautext und Inhaltsbausteine; Empfängerquelle, System-/Lead-Verknüpfungen, Absender, CC/BCC und Anhänge bleiben unverändert. Firmenvorstellungen bieten weiterhin ausschließlich Vorlagen der Kategorie „Vorstellung“ an.
- Newsletter-Vorlagen um Kategorien erweitert (`297_newsletter_template_categories.sql`). Vorlagen können als Allgemein, Newsletter, Vorstellung oder Information klassifiziert werden. Beim Einstieg „Vorstellung senden“ im Kundendetail beziehungsweise beim Kundenkontakt wird zuerst eine konkrete Vorlage gewählt; angeboten und serverseitig akzeptiert werden ausschließlich Vorlagen der Kategorie „Vorstellung“.
- Bestellformular um mehrere Ladezeitfenster je Werktag erweitert (`296_customer_address_weekday_loading_windows.sql`). Haupt- und Zusatzadressen erhalten einen strukturierten Wochenplan von Montag bis Freitag; nach Wahl des Abhol- oder Lieferdatums bietet das Bestellformular genau die passenden Intervalle zur Übernahme an. Bestehende einzelne Von-/Bis-Voreinstellungen bleiben als Montag-bis-Freitag-Fallback kompatibel.
- Firmenvorstellung ohne bekannten Ansprechpartner ermöglicht: Im Lead-Bereich des Kundendetails kann die allgemeine Unternehmensadresse als Empfänger gewählt werden. WeConnect legt dafür einen regulären Firmenvorstellungs-Lead ohne Kontaktverknüpfung an, speichert die Empfängeradresse als Snapshot und bereitet die Systemkampagne mit Firmenname und neutraler Briefanrede vor.
- Newsletter-Vorlagen können unter `/admin/newsletters/templates` über „Neue Vorlage“ direkt und ohne vorherige Kampagne angelegt werden. Der bestehende Baustein-, Rich-Text-, Bild- und Vorschaueditor steht bereits beim Anlegen vollständig zur Verfügung; Validierungsfehler erhalten die eingegebenen Inhalte. So lassen sich beispielsweise Vorlagen wie „Vorstellung Ansprechpartner“ zentral pflegen.
- Zentrale Newsletter-Anhangsbibliothek ergänzt (`295_newsletter_global_attachments.sql`). Häufig verwendete Dokumente wie die Firmenvorstellung werden einmal unter „Newsletter → Globale Anhänge“ hochgeladen und anschließend in beliebig vielen Kampagnen ausgewählt. Ausblenden sperrt nur die Auswahl für neue Kampagnen; bestehende Verknüpfungen, Versand als klassischer Anhang und öffentliche Download-Links bleiben erhalten.
- Newsletter-Anhänge können kampagnenweise als Download-Links in die Mail eingebaut werden (`286_newsletter_attachment_links.sql`). Dateien erhalten eindeutige, nicht erratbare Tokens und werden in diesem Modus nicht zusätzlich als klassische Mailanhänge übertragen; der bisherige Anhangversand bleibt Standard.
- Kampagnen-Rückmeldungen je Versanddatensatz ergänzt (`287_newsletter_campaign_feedback.sql`): Auswahlliste und Hinweisfeld stehen nach Queue-Übergabe direkt in der Kampagne zur Verfügung, sind durchsuchbar und bleiben unabhängig von der ursprünglichen Kunden- oder Excel-Datenquelle gespeichert.
- Wiederverwendbare Newsletter-Kampagnenvorlagen ergänzt (`288_newsletter_campaign_templates.sql`). „Standard-Newsletter“ und „Firmenvorstellung“ werden initial bereitgestellt; aus jeder gespeicherten Kampagne können weitere Vorlagen erzeugt und anschließend als Ausgangspunkt für neue, unabhängige Kampagnen verwendet werden.
- Newsletter-Vorlagen vollständig bearbeitbar gemacht: System- und eigene Vorlagen besitzen unter „Newsletter → Vorlagen → Bearbeiten“ denselben Baustein-, Rich-Text-, Bild- und Live-Vorschau-Editor wie Kampagnen; zusätzlich können Name, Beschreibung, Design, Betreff und Vorschautext geändert werden.
- Unternehmensanlage aus Kampagnen-Rückmeldungen ergänzt (`289_newsletter_feedback_customer.sql`). Vorhandene Empfänger- und Excel-Quelldaten werden in das reguläre Kundenformular übernommen, offensichtliche Namensdubletten mit bestehenden Unternehmen verknüpft und erfolgreich angelegte Unternehmen dauerhaft beim Kampagnen-Datensatz hinterlegt.
- „Vorstellung senden“ direkt in den Lead-Tab des Kundendetails integriert. Der gewählte Ansprechpartner wird als Empfänger übernommen, ein offener Mail-Lead mit Protokolleintrag angelegt und anschließend die Newsletter-Systemvorlage „Firmenvorstellung“ als persönliche Info-Mail im Editor geöffnet.
- Firmenvorstellung um die Variable `{briefanrede}` ergänzt. Sie bildet aus Anrede, akademischem Titel und Nachnamen automatisch „Sehr geehrte Frau …“ beziehungsweise „Sehr geehrter Herr …“; `{anrede}` bleibt als Alias erhalten und bestehende Vorlagen mit „Guten Tag {vorname} {nachname}“ werden ebenfalls personalisiert.
- Variablenübersicht im Kampagneneditor vervollständigt. Sie zeigt nun getrennt alle Felder der gewählten Kunden-/Excel-Datenquelle, System- und Absendervariablen, Briefanrede sowie sämtliche nur im Signaturbaustein gültigen Variablen; Excel-Spalten aktualisieren sich weiterhin dynamisch.
- Firmenvorstellung mit vollständiger System-Datenquelle verbunden: Kundenkontakt und Unternehmen werden samt Anrede, Titel, Kontakt- und Sprachdaten durch Editor, Echtdaten-Live-Vorschau, gespeicherten Entwurf, Testmail und Queue-Snapshot geführt. Direktempfänger aus dem System fallen nicht mehr auf „Max Mustermann“ oder andere Vorschauwerte zurück.
- Dritte Newsletter-Empfängerquelle „System“ ergänzt (`290_newsletter_system_recipient_mode.sql`). Aus Kundenkontakten gestartete Firmenvorstellungen werden nicht mehr als Direkteingabe ausgewiesen; der Systemempfänger bleibt fest mit seinem Echtdatensatz verbunden, während Listen und manuelle Direktempfänger getrennt bleiben.
- Systemkampagnen relational mit Unternehmen, Ansprechpartner und Ausgangslead verknüpft (`291_newsletter_system_source_links.sql`). Die Referenzen bleiben beim Speichern und Duplizieren erhalten, werden im Editor als Rücksprunglinks angezeigt und für bestehende Kampagnen – darunter bereits gespeicherte Firmenvorstellungen – kontrolliert über die eindeutige Empfängeradresse nachgezogen. Queue-Zustellungen übernehmen zusätzlich die Unternehmensreferenz.
- Optionale CC- und BCC-Empfänger je Newsletter-Kampagne ergänzt (`292_newsletter_campaign_cc_bcc.sql`). Mehrere Adressen werden validiert und dedupliziert; der reguläre Versand übernimmt sie in Microsoft Graph, SMTP und PHP-Mail. Testmails bleiben auf die ausdrücklich eingegebene Testadresse beschränkt.
- Unternehmensvorstellung je Lead eindeutig mit einer Kampagne verbunden (`293_newsletter_campaign_unique_lead.sql`). Die Lead-Detailseite öffnet nach der ersten Speicherung die bestehende Kampagne statt erneut eine Vorlage zu starten; alte Preset-Links werden ebenfalls umgeleitet. Historische Direktempfänger-Kampagnen werden über den Empfänger-Snapshot und das zugehörige Lead-Zeitfenster gefunden, auch wenn der frühere Kundenkontakt nicht mehr auflösbar ist. Eine weitere Unternehmensvorstellung setzt einen neuen Lead voraus.
- Aktion „Neue Leadkampagne“ in der Lead-Detailseite ergänzt: Bei bereits vorhandener Unternehmensvorstellung wird ein neuer Lead für denselben Ansprechpartner erzeugt und anschließend eine unabhängige Kampagne geöffnet. Nicht numerische Lead-IDs wie `452M` werden nicht mehr still als Lead 452 verarbeitet.
- Kontrolliertes Löschen von Newsletter-Entwürfen ergänzt (`294_newsletter_campaign_soft_delete.sql`). Gelöschte Entwürfe werden aus der Verwaltung ausgeblendet, bleiben aber samt Anhängen und Auditdaten wiederherstellbar. Versandhistorien und fest mit Leads verknüpfte Systemkampagnen sind vom Löschen ausgeschlossen.
- Speichern historischer Systemkampagnen abgesichert: Ist der ursprünglich verknüpfte Kundenkontakt nicht mehr auflösbar, verwendet der Server den unveränderlichen Empfänger-Snapshot der bestehenden Kampagne. Änderungen an CC, BCC, Inhalt oder Absender scheitern damit nicht mehr an „Kundenkontakt nicht gefunden“; neue Kampagnen bleiben an einen gültigen Live-Kontakt gebunden.
- Systemkampagnen-Speicherung endgültig vom aktuellen Kundenkontakt entkoppelt: Bestehende Entwürfe verwenden nun immer zuerst ihren gespeicherten Empfänger-Snapshot und rufen die Kontaktverwaltung beim Speichern nicht mehr auf. Historische Kampagnen ohne vollständigen Snapshot können kontrolliert aus der Empfängeradresse des verknüpften Firmenvorstellungs-Leads rekonstruiert werden; ein im Formular fehlender Empfängerquellenwert verändert den gespeicherten Modus nicht.

## 21.08.2026

- Newsletter-Adminbereich mit Empfängerlisten aus gefilterten Kundendaten oder `.xlsx`-Importen, blockbasiertem Kampagneneditor, Vorschau und Testmail ergänzt.
- Berechtigung `newsletters.manage` ergänzt und initial ausschließlich Superadmin/Sysadmin zugewiesen; spätere Vergabe ist über Rollen & Berechtigungen möglich.
- Persistente Newsletter-Versandqueue mit Einzelzustellungen, Fehlerprotokoll, globaler Abmeldeliste und öffentlichem Abmeldelink ergänzt.
- Newsletter-Versandeinstellungen für rollierendes Stundenlimit und Batchgröße unter `/admin/settings/newsletters` ergänzt.
- Geschützte Cron-Route `/cron/newsletters/process` für die minütliche Queue-Verarbeitung dokumentiert; sie verwendet den bestehenden System-Cron-Schlüssel.
- Migration `276_newsletter_system.sql` für Listen, Empfänger, Kampagnen, Zustellungen, Sperrliste, Berechtigung und Standardlimits ergänzt.
- Kampagnendesigns „Newsletter klassisch“, „Newsletter kompakt“ und „Info-Mail“ ergänzt; Info-Mails wirken wie reguläre Mails und enthalten keine Abmeldung.
- Empfängerquelle je Kampagne um Direkteingabe zusätzlich zu definierten Kunden- und Excel-Listen erweitert.
- Administrierbare Mail-Grundgestaltung für Newsletter- und Info-Mail-Header/-Footer samt Variablen ergänzt.
- Kampagnenanhänge und einen vorbereiteten Info-Mail-Einstieg für den Versand der Firmenvorstellung ergänzt.
- Newsletter-Navigation aus dem Hauptbereich in den fachlich passenden Bereich „Tools“ verschoben; die Versandeinstellungen bleiben unter „Kontakte & Kommunikation“.
- Newsletter: Beim Excel-Import und beim Anlegen von Kampagnen wird nun trotz zentraler SQL-Auditierung verlässlich die ID des fachlichen Datensatzes verwendet. Dadurch entstehen keine ungültigen Fremdschlüssel auf Empfängerlisten mehr.
- Newsletter: Kampagnen-INSERT für native PDO-Prepares korrigiert; Ersteller und letzter Bearbeiter verwenden getrennte SQL-Parameter.
- Newsletter-Textblöcke um den bestehenden Jodit-Rich-Text-Editor erweitert. Eine zentrale Bildverwaltung mit wiederverwendbaren Bildblöcken, Upload, Alternativtext, optionaler Verlinkung und sicherer öffentlicher Bildausgabe ergänzt (`277_newsletter_image_library.sql`).
- Festen, kampagnenbezogen editierbaren Signaturbaustein als letzten Inhaltsblock ergänzt. Der Absender ist zwischen angemeldetem Benutzer, zentralem Wenzel-Ansprechpartner und WeConnect wählbar; Name, E-Mail, Telefon und Signatur stehen als Variablen zur Verfügung (`278_newsletter_signature_block.sql`).
- Newsletter-Editor gegen einzeln nicht verfügbare Zusatzdaten abgesichert: Absender, Empfängerlisten, Bildverwaltung und Vorschau besitzen kontrollierte GET-Fallbacks, damit der Editor statt HTTP 500 mit einem konkreten Warnhinweis geöffnet werden kann. Datenbankänderungen werden nicht beim Seitenaufruf ausgeführt, sondern ausschließlich über die regulären Migrationen ausgerollt.
- Newsletter-Versand über Microsoft Graph korrigiert: Die technische Absenderadresse wird mit derselben zentralen `wenzel_mail_sender_context`-Logik wie bei den übrigen Systemmails bestimmt. Eine konfigurierte autorisierte `send_as_email` wird verwendet, andernfalls die zentrale Systemmail-Adresse; die normale Benutzeradresse wird nicht ungeprüft als Graph-`From` gesetzt.
- Newsletter-Signaturbaustein auf die vorhandenen zentralen Signaturvariablen (`{name}`, `{position}`, `{company}`, `{phone}`, `{mobile}`, `{email}`, `{website}`, `{office}`, `{extra}` sowie Bild-URLs) umgestellt. Verknüpfte Benutzer verwenden die Werte des Signaturgenerators; die fest eingebaute Trennlinie vor der Signatur wurde aus Versand und Live-Vorschau entfernt.
- Dynamische Logo-Variable `{logo:50}` für den Newsletter-Signaturbaustein ergänzt. Die Zahl bestimmt die Logo-Höhe in Pixeln; relative zentrale Logo-Pfade werden für den Mailversand als vollständige HTTPS-URL ausgegeben.
- Variable `{signatur}` ergänzt: Sie übernimmt die vollständig gerenderte Signatur aus „Meine Signatur“ samt zentralem HTML-Template und persönlichen Werten. Relative Bild- und Linkpfade werden für Mailversand und Vorschau absolut aufgelöst.
- Live-Vorschau im Newsletter-Editor deutlich erhöht: auf Desktop mindestens 880 Pixel beziehungsweise nahezu die volle Fensterhöhe, auf Tablet 760 Pixel und auf kleinen Displays 680 Pixel.
- Starre Höhen der Newsletter-Live-Vorschau entfernt. Der Vorschaurahmen passt sich nun automatisch an die tatsächliche Höhe des gerenderten Mail-Designs an, einschließlich nachgeladener Bilder.
- Absenderauswahl im Kampagneneditor als klar gegliederte, gleich hohe Auswahlkarten formatiert. Rolle, konkrete Identität und E-Mail beziehungsweise Erläuterung stehen nun in getrennten Zeilen; Karten umbrechen abhängig von der verfügbaren Breite.
- Newsletter-Signaturlogo für externe Mailprogramme korrigiert: Vom Signaturgenerator gelieferte geschützte `/admin/asset`-Adressen sowie die SVG-Logo-Endpunkte werden beim Mailrendering auf das neue öffentliche, Outlook-kompatible PNG `/assets/branding/wenzel-logo-mail.png` umgeschrieben und als vollständige HTTPS-URL ausgegeben.
- Signaturlogo links bündig ausgerichtet: Transparente Randfläche der Mailgrafik entfernt und `margin` sowie `padding` an Logo-Bildern im Signaturbaustein auf null gesetzt.
- Verbliebenen weißen Bildrand des Signaturlogos pixelgenau entfernt. Neue Mails verwenden den cache-bereinigten Pfad `/assets/branding/wenzel-logo-mail-v2.png`, damit Mailprogramme und Browser nicht die langfristig zwischengespeicherte 720×220-Pixel-Version weiter anzeigen.
- Website-Platzhalter der zentralen Signatur getrennt: `{website}` liefert die lesbare Domain ohne Protokoll und `www.`, `{url}` die vollständige HTTPS-Adresse. Bestehende Vorlagen mit `href="{website}"` bleiben durch automatische Umschreibung funktionsfähig; beide Variablen stehen auch im Newsletter-Signaturbaustein zur Verfügung.
- Testmail-Absender an die bestehende Systemmail-Logik angeglichen: Testversand und Queue verwenden wieder die beim Benutzer konfigurierte autorisierte Absenderadresse statt pauschal das verbundene Graph-Postfach.
- Newsletter-Test- und Queue-Versand an die aktuelle Microsoft-Postfachverwaltung angebunden: Bei „Angemeldeter Benutzer“ wird jetzt wie bei den übrigen Mails dessen persönliches beziehungsweise als Standard festgelegtes, versandfähiges Graph-Postfach einschließlich des zugehörigen Zugriffskontexts verwendet; der zentrale WeConnect-Absender überschreibt diese Auswahl nicht mehr.
- Planbaren Newsletter-Versand ergänzt (`279_newsletter_scheduled_delivery.sql`): Beim Übergang in die Queue können Datum und Uhrzeit festgelegt werden. Cron und manuelle Queue-Verarbeitung überspringen zukünftige Kampagnen bis zur Freigabezeit; Übersicht und Kampagnenstatus zeigen geplante Termine und die nächste Freigabe an.
- Personalisierungsanzeige im Kampagneneditor an die gewählte Datenquelle gekoppelt. Kundenlisten zeigen ihre unterstützten Datenfelder, Excel-Listen nur die beim Import erkannten Spalten; zusätzlich zu E-Mail, Name und Firma stehen Land, Sprache und Abteilung als `{land}`, `{sprache}` und `{abteilung}` für Vorschau, Testmail und Queue-Versand bereit.
- Vollständige Excel-Datenquelle für Newsletter ergänzt (`282_newsletter_excel_custom_fields.sql`): Jede benannte Importspalte wird als eigene Personalisierungsvariable gespeichert, im Editor angezeigt und in Betreff, Vorschautext, allen Inhaltsbausteinen, Links, Header/Footer, Vorschau und Testmail aufgelöst. Die Queue übernimmt einen unveränderlichen Snapshot aller Quellfelder; ältere Excel-Listen sind einmal neu zu importieren.
- Bearbeiten und Entfernen importierter Excel-Empfängerlisten ergänzt (`283_newsletter_excel_list_management.sql`). Bezeichnung und Importdatei können ersetzt werden. Verwendete Listen werden sicher ausgeblendet und bleiben samt Empfängern für bestehende Kampagnen erhalten; nur unbenutzte Listen werden dauerhaft gelöscht. Queue-Zustellungen und Versandprotokolle behalten ihren vollständigen Empfänger-Snapshot.
- Newsletter-Queue gegen implizit beendete MySQL-Transaktionen abgesichert: Absender und Signatur werden vor Transaktionsbeginn aufgelöst; Audit-Schema-Reparaturen führen innerhalb aktiver fachlicher Transaktionen kein DDL mehr aus. Damit ist der Versandfehler `There is no active transaction` behoben.
- Kontrollierten Abbruch geplanter und laufender Newsletter-Queues ergänzt (`284_newsletter_queue_cancellation.sql`). Kampagne und offene Zustellungen erhalten den Status „Abgebrochen“, der Cron überspringt sie und bereits versendete E-Mails bleiben protokolliert. Atomare Zustellungsübernahme verhindert den Versand einer zwischen Auswahl und Übernahme abgebrochenen Mail.
- Redundanten Warnhinweis „Nur für notwendige Information“ unter der Info-Mail-Designauswahl entfernt; die kompakte Designbeschreibung bleibt bestehen.
- Einmalige Queue-Abschlussmail ergänzt (`285_newsletter_queue_status_mail.sql`). Standardmäßig erhält `weconnect@wenzel-logistics.com` nach Versand, Fehlschlag oder Abbruch eine Kampagnenstatistik samt Adminlink. Die Adresse ist in den Newsletter-Einstellungen änderbar; atomare Beanspruchung verhindert Doppelversand und fehlgeschlagene Statusmails werden vom Cron erneut versucht.
- Der Rich-Text-Editor bleibt bei abgebrochenen und anderen bereits an die Queue übergebenen Kampagnen sichtbar und wird schreibgeschützt initialisiert. Damit sind formatierte Text- und Signaturblöcke weiterhin vollständig lesbar, ohne den unveränderlichen Versandstand zu verändern.
- Abgebrochene Kampagnen können über „Als Entwurf weiterbearbeiten“ vollständig übernommen und anschließend wieder bearbeitet werden. Der neue Entwurf übernimmt Inhalte, Empfängerquelle, Absender und Anhänge; das abgebrochene Original samt Versandprotokoll bleibt unverändert erhalten.
- Live-Status für Newsletter-Queues ergänzt: Die Kampagnenseite aktualisiert während eines laufenden oder geplanten Versands alle drei Sekunden Status, Fortschrittsbalken sowie offene, versendete, fehlgeschlagene, unterdrückte und abgebrochene Zustellungen. Nach Abschluss stoppt das Polling automatisch.
- Verdeckte 25er-Obergrenze im Newsletter-Queue-Lauf entfernt. Die konfigurierte Batchgröße wird nun tatsächlich bis 100 angewendet; der kontrollierte Queue-Prozessor läuft ohne PHP-Ausführungszeitlimit. Für große Batches bleibt der direkte CLI-Cronwrapper erforderlich, damit kein Webserver- oder Proxy-Timeout den Lauf beendet.
- Leadliste um die tatsächlichen Wiedervorlagen aus Lead-Stammdaten und Verlaufseinträgen ergänzt. Angezeigt wird das früheste offene Wiedervorlagedatum samt Anzahl weiterer Termine; heutige und überfällige Wiedervorlagen werden klar gekennzeichnet, damit die Abarbeitung direkt aus der Leadübersicht erfolgen kann.
- Versand der Unternehmensvorstellung aus der Kundenkontaktliste an das WeConnect-Mailtool angebunden. Der Einstieg öffnet eine vorbereitete Info-Mail-Kampagne mit Kundenkontakt als Direktempfänger sowie dem zentral gepflegten Betreff und Vorstellungstext; Inhalt, Absender, Signatur und Anhänge können vor Testmail beziehungsweise Queue-Übergabe kontrolliert werden. Die alte unmittelbare Kontakt-Mail wird nicht mehr ausgelöst.
- Einstieg für die Unternehmensvorstellung in die Lead-Detailseite verschoben. Bei hinterlegtem Kundenkontakt öffnet der Lead direkt eine vorbereitete WeConnect-Info-Mail; der redundante Einstieg in der Kontaktliste entfällt. Betreff und Rich-Text-Inhalt werden zentral unter Newsletter-Einstellungen im Bereich „Vorlage Unternehmensvorstellung“ gepflegt und unterstützen die Newsletter-Personalisierungsvariablen.
- Superadmins und Sysadmins können das zentrale Signaturlayout jetzt direkt unter „Meine Signatur“ (`/admin/signature`) mit dem Rich-Text-/HTML-Editor und Variablenbuttons bearbeiten. Anzeige und Speicheraktion sind serverseitig auf diese Rollen beschränkt und werden auditiert.
- Bereichshöhen der Signaturverwaltung korrigiert: Persönliche Werte, AD-Kontrolle, Outlook-Vorschau, HTML- und System-Signatur richten sich wieder nach ihrem jeweiligen Inhalt und werden nicht mehr auf die gesamte Spaltenhöhe gestreckt.
- Dynamische Logohöhe im zentralen Signaturlayout ergänzt: `{logo_url:70}` übergibt 70 Pixel als Höhe; Werte werden Outlook-kompatibel auf 10 bis 300 Pixel begrenzt. Bestehende `{logo_url}`-Vorlagen bleiben gültig.
- Signaturvorschau für Administratoren direkt rechts neben dem zentralen Signaturlayout angeordnet und live mit dem Editor verbunden; auf schmalen Ansichten erfolgt ein responsiver Umbruch unter den Editor.
- Zentrales Signaturlayout und Signaturvorschau auf großen Bildschirmen gleich breit im Verhältnis 50/50 aufgeteilt.
- Firmenabhängige Angebotssignaturen ergänzt (`280_offer_company_signatures.sql`): Name, Website, Logo, Anschrift und rechtlicher Zusatz werden aus dem im Angebot gewählten anbietenden Unternehmen geladen; persönliche Absenderdaten bleiben erhalten und leere Firmenwerte fallen auf die globalen Signaturwerte zurück.
- Verwaltung der firmenabhängigen Signaturdaten nach `/admin/settings/company-contact/` verschoben. Nummernkreise und Firmenanlage bleiben getrennt; das Speichern der Nummernkreise verändert keine Signaturwerte.
- Firmenabhängige Kontaktdaten erweitert (`281_offer_company_legal_contact_data.sql`): allgemeine Telefonnummer, UID, Firmenbuchnummer, Firmenbuchgericht, weitere rechtliche Angaben und Zertifizierungen können je anbietendem Unternehmen gepflegt und über `{company.*}` in Angebotsmails verwendet werden.

- Angebotsbezogene Wenzel-Ansprechpartner in die Grunddaten verschoben: Innendienst, Außendienst und Disponent werden dort gewählt; die Bereichsleitung wird automatisch aus der Verantwortungsmatrix ermittelt.
- Ansprechpartner-Baustein auf die reine rollenweise PDF-Ausgabesteuerung reduziert.
- Ansprechpartner-Einstellungen um die zentrale Auftragsmail je Abteilung ergänzt. Die Auftragsmail wird live aus der Abteilung des Disponenten abgeleitet.
- Migration `275_offer_contacts_in_base_data_and_department_order_mail.sql` für Abteilungseinstellungen, alte PDF-Schalter und ableitbare Bereichsleitungen ergänzt.
- Bereichsleiter-Backfill der Migration auf einen expliziten `NOT EXISTS`-Abgleich umgestellt, damit bereits migrierte Altangebote keine Duplicate-Key-Warnungen erzeugen.
- `{wenzel_signatur_aussendienst}` fällt bei nicht zugeordnetem Außendienst auf die Innendienst-Signatur zurück.
- Bausteinbearbeitung neu priorisiert: Position, Einleittext, bausteinbezogene Detailinformationen und Ausleittext stehen im Vordergrund; Kontext, Textvariablen und seltene Einstellungen benötigen deutlich weniger Platz.
- Den ausführlichen Laufzeiten-Hinweis in der Bausteinmaske vollständig in das Info-Icon bei „Enthaltene Leistung“ verschoben.
- In „Position im Angebot“ die automatische Nummerierungsanzeige durch die Seitenumbruchsteuerung ersetzt.
- Darstellung der priorisierten Bausteinfelder beruhigt: „Position im Angebot“ entspricht wieder dem Inhaltsbereich; Einleittext und Detailinformationen verwenden die normale Feldformatierung.
- Redundante Überschriften „Inhalt“ und „Detailinformationen“ aus der Bausteinbearbeitung entfernt.
- Laufzeiten-Vorschau mit der Leistungsauswahl gekoppelt: Ein Wechsel im Auswahlfeld aktualisiert die darunterliegende Vorschau sofort.
- Bearbeitungsstatus in die Speicherleiste verschoben; Erklärungstext, separaten Statusbereich und Prüfhinweis aus der Bausteinmaske entfernt. Bestehende Prüfhinweise bleiben technisch erhalten.
- Zusatzleistungen-Hinweis in das Info-Icon der Leistungsspalte verschoben und die Aktionen „Leistungen übernehmen und bearbeiten“ sowie „Zentrale Leistungen pflegen“ auf die reguläre Aktionsleistenformatierung umgestellt.
- Tagespreis-Hinweise „Frachtkosten SPOT“ und „Saubere Tagespreis-Logik“ aus den Hinweisboxen in kompakte Info-Icons bei Direkteingabe und Preisanfrage-Übernahme verschoben.
- Aktionsbuttons im Zusatzleistungsbaustein in den regulären Kartenfuß mit der globalen Aktionsgruppe verschoben; dadurch bleiben Abstände, Containerhöhe und mobiler Vollbreitenumbruch stabil.
- „Direkte Eingabe der Tagespreis-Werte“ auf die globale Section-Komponente mit dezenter grüner Kennzeichnung im Kopfbereich umgestellt.
- Angebotsübersichtsseite zeigt das gewählte anbietende Unternehmen im Seitenkopf anstelle von „Admin-Bereich“; die redundante Hinweisbox wurde entfernt.
- Redundante Spalte „Anbietende Firma“ aus der Angebotsliste entfernt; das Firmenpräfix bleibt Bestandteil der Angebotsnummer und der Firmenfilter bleibt verfügbar.

## 20.08.2026

- Firmen-/Leistungsprüfung korrigiert: Leere technische Intermodal-Daten in regulären Bausteinen lösen keine Sperre mehr aus; Wenzel kann Stückgut, LTL, FTL und Tagespreise verwenden. Die Instanzstruktur wird über die korrekte Spalte `structure_area` gelesen. Technische Datenbankfehler werden nicht mehr als Intermodal-Verstoß ausgegeben. Veraltete Sammelmeldungen in der URL werden nicht erneut angezeigt; neue Meldungen nennen den konkreten Konfigurationskonflikt und vorhandene Intermodal-Instanzen samt Entfernungsmöglichkeit.
- Erstfassung des technischen Übergabe- und Betriebshandbuchs erstellt.
- Webserveranforderungen, PHP-Erweiterungen, Verzeichnisrechte und Installation dokumentiert.
- Microsoft-365-Login, persönliche Mail-/Kalenderverbindungen, Shared Mailboxes, Systemmail und OneDrive-Backup getrennt beschrieben.
- Cronjobs, Migrationen, Deployment, Tests, Wiederherstellung, Integrationen und Notfallabläufe aufgenommen.
- Separaten täglichen Zeitplan für das OneDrive-Backup dokumentiert.
- Automatische Mindestprüfung `tests/manual_documentation_test.php` ergänzt.
- Aktuelle Mehrfirmenlogik für Angebote und Systembriefe ergänzt.
- Pflegepflicht über `_manual/README.md` und `AGENTS.md` im Repository verankert.

## 21.09.2026 – Verkaufschance im Lead

- „Umsatz und Angebotsarten“ in Erfassung und Stammdaten in „Verkaufschance“ umbenannt. Checkbox zur Kennzeichnung und optionale Abschlusswahrscheinlichkeit mit 10 / 25 / 50 / 75 / 100 % ergänzt.
- Umsatzzeitraum um „einmalig“ erweitert, einschließlich Detail- und PDF-Umsatzanzeige.
- Migration `334_lead_sales_opportunity.sql` erforderlich; Bestandsdaten bleiben unmarkiert und ohne Wahrscheinlichkeit. Speicherung und Validierung im bestehenden Service, Darstellung in Views; keine Erweiterung des Frontcontrollers oder der Übergangs-Handler.
- Regressionstests für Speicherung, Eingabevalidierung, alte Formulare, Zurücksetzen und Browserdarstellung erweitert. Deploymenthinweise in Kapitel 05 aktualisiert.

## 21.09.2026 – Layout der Lead-Filterleiste

- Verantwortlichen-Livesuche erhält eine ausreichend breite eigene Zeile; Filter bleiben oben ausgerichtet. Lesbarer Kontrast der Auswahlkarte und Abstand zwischen Suchsymbol und Eingabe korrigiert.
- Aktionsleiste linksbündig ausgerichtet; die leere Trefferanzeige beansprucht keinen Platz vor „Alle Leads“. Stylesheet-Version erhöht.
## 22.09.2026 – Kundenakte: Zur Übersicht im Header

Die Kundendetailseite zeigt im Seitenkopf den Button „Zur Übersicht“, der zur Kundenliste (`/admin/customers`) führt. Die View verwendet die gemeinsame Header-Rücknavigation. Regression: `tests/customer_detail_header_test.php` prüft Ziel, Beschriftung und Header-Klasse vor dem Rendern des Seitenkopfs. Keine Migration oder Konfigurationsänderung.

## 22.09.2026 – Persönlicher Schreibtisch, globale Schnellsuche und Tagesübersicht

- Dashboard und lokaler Arbeitsbereich erhalten „Heute dran“ mit eigenen fälligen/überfälligen Leads, Ausschreibungsfristen und den bereits freigegebenen persönlichen Angebotsfreigaben.
- Nach Designüberarbeitung als globale `wc-agenda`: geordnete Gruppen, Zeit/Kundenkontext, Öffnen-/Prüfen-Aktion, dezentes Anheften, mobile Einspaltenansicht, klare Lade-/Leer-/Fehlerzustände. Im Design-System-Katalog dokumentiert.
- Persönliche Seitenleiste mit Drag-and-drop aus Leads, Kundenkontakten, Angeboten und Ausschreibungen, Klickalternative, Sortieren und serverseitiger Speicherung je Benutzer/Mandant. Bei geöffneter Desktop-Leiste werden Logo, Navigation und Inhalt gemeinsam links ausgerichtet.
- Globale Suche per Strg/Cmd+K mit Kontaktkanälen und modulübergreifenden, berechtigungsgefilterten Treffern. Neue Controller-/Service-/View-Struktur, keine Monolith-Erweiterung.
- Vorhandene Migration 299 genügt; keine neuen Secrets, Jobs oder externen Dienste. Details und Grenzen des lokalen Mandantenbetriebs: `33-persoenlicher-schreibtisch.md`.

## 22.09.2026 – Einheitliches dezentes Anheften-Plus

- Anheften in Listen, Detailseiten, globalen Suchtreffern und „Heute dran“ durch ein kleines Plus rechts ersetzt. Gemeinsame Komponente `wc-pin-action`, ohne Rahmen/Schatten, mit Tooltip, Tastaturfokus und mindestens 44-px-Klickfläche. Bestehendes Drag-and-drop und Speicherung bleiben erhalten.

## 22.09.2026 – Dezentes Entfernen im Schreibtisch

- Entfernen als kleines, rechtsbündiges Schließen-Symbol ohne Rahmen oder Schatten. Tooltip, Tastaturfokus und 44-px-Klickfläche bleiben erhalten; gelöscht wird weiterhin ausschließlich der persönliche Verweis.

## 22.09.2026 – Gleiche Außen- und Zwischenabstände am Schreibtisch

- Bei geöffneter Desktop-Seitenleiste füllen Inhalt und Kopfzeile die verfügbare Breite. Die frühere feste Containerbreite erzeugt keinen zusätzlichen Leerraum mehr; Abstand zum Schreibtisch und sichtbarer linker Browserrand sind gleich groß. Browserregression für 1600/1920/2560 px ergänzt.

## 22.09.2026 – Feste Seitenbreite beim Schreibtisch beibehalten

- Korrektur der Abstandsanpassung: Die vorhandene Containerbreite von 1360 px bleibt erhalten; lediglich Inhalt und Kopfzeile werden gemeinsam positioniert. Sichtbarer linker Außenrand und Abstand zum Schreibtisch bleiben gleich. Andocken ab 1800 px; darunter bedarfsweise Overlay statt verkleinerter oder verbreiterter Seite.
## 22.09.2026 – Firmenname über dem Lead-Betreff

Die Lead-Detailseite (`/system/leads/show`) zeigt den Namen des zugeordneten Kunden als Dachzeile über dem Betreff. Ohne hinterlegten Firmennamen erscheint „Leads“. Betreff und Untertitel „Lead-Detail“ bleiben bestehen; die Ausgabe erfolgt über das gemeinsame Layout mit HTML-Escaping. Keine Migration oder Konfigurationsänderung erforderlich. Regression: `lead_detail_header_test.php`, `page_header_kicker_test.php`.

## 22.09.2026 – Mandantenverwaltung in der Einstellungsübersicht

Die Übersicht `/system/settings/offers` zeigt als ersten Abschnitt „Mandanten & Rechte“ mit direkten Karten für Rechteverwaltung, Mandantenpflege und Benutzerzuordnung. Sichtbar bei `APP_ENV=local` und `TENANT_PERMISSION_UI=1`, außerhalb von Ansichtswechsel/Impersonation. Die Zielseiten prüfen weiterhin die bestehenden Verwaltungsberechtigungen; keine neuen Rechte, Aktivierungen oder Migrationen.

Regression: `php tests/settings_tenant_navigation_test.php` prüft die drei Ziele, Reihenfolge, Erhalt vorhandener Gruppen und Ausblendung bei Produktion, deaktiviertem Feature sowie Ansichtswechsel/Impersonation. Bestehende Einstellungsnavigation und PHP-Syntax geprüft.

## 23.09.2026 – Mandantenverwaltung für den Produktivbetrieb vorbereiten

Auf Nutzerwunsch entfällt die lokale Umgebungssperre für Mandantenpflege, Benutzerzuordnung und die fünf zugehörigen Rechte-/Umfangs-/Entwurfsseiten. Gemeinsamer Schalter `TenantAdministrationAvailability` mit `TENANT_PERMISSION_UI=1`; Einstellungsübersicht, Seitenmenü und Benutzereinstieg verwenden dieselbe Sichtbarkeitsregel. Login, delegierte Rechte, Ansichtswechselsperre, CSRF, Formularkontext, Selbstschutz und Audit bleiben erhalten. Produktionsgeeignete Hinweise ersetzen die lokalen Beschriftungen.

Migration `340_tenant_administration.sql` stellt die separaten Verwaltungstabellen bereit, ohne operative Bestandsdaten zu migrieren oder Benutzerrechte zu vergeben. Produktions-Deployment und Auswahl des ersten Mandantenadministrators sind noch offen. Einrichtung/Abschaltung in [Handbuch 35](35-mandantenverwaltung-produktiv.md). Keine neuen externen Runtime-URLs.

Produktions-/Lokalgates und Navigation geprüft; neue Migration einschließlich wiederholtem Lauf sowie Speicherungen/Audit auf isolierter MariaDB geprüft. Bestehende Registry- und Delegationsregressionen erfolgreich. Die Mitgliedschaftsfixture um die bereits benötigte Domainmigration ergänzt. PHP-Syntax, Klassenimporte, Einstellungsnavigation und Monolith-Schranke geprüft.

Nachtrag: Migration 340 laut Nutzer produktiv eingespielt. Codebereitstellung, UI-Schalter und Administratorzuordnung noch zu bestätigen. Verweise auf die Angebots-Prüfansicht erscheinen nur bei aktiviertem Angebots-Lesepilot; die Produktionsverwaltung verlinkt nicht auf gesperrte Pilotseiten.

## 23.09.2026 – Sysadmin als erster Mandantenadministrator

Auf ausdrücklichen Nutzerwunsch vergibt die neue Migration `341_tenant_registry_sysadmins.sql` bestehenden aktiven Sysadmin-Konten die separate Mandantenpflege-/Benutzerzuordnungsberechtigung. Migration 340 bleibt unverändert, da sie bereits produktiv eingespielt wurde. Gleiche Rollenidentifikation wie `Auth::isSysadmin()`, keine feste Benutzer-ID; bestehende Grants bleiben bestehen. Keine fachliche Mandantenfreigabe, Mitgliedschaft oder Rechteverwaltungsdelegation. Die einmalige Vergabe wird später nicht automatisch mit Rollenänderungen synchronisiert (Entzug siehe Handbuch 35).

Die MariaDB-Regression prüft Upgrade nach 340, wiederholte Ausführung, doppelte Rollen, Erkennung über Code/Name, ausgeschlossene Admin-/Superadmin-/gesperrte Konten sowie den Erhalt bestehender Grants. Migration 341 wurde anschließend laut Nutzer produktiv eingespielt. Eine angemeldete Prüfung der Produktivoberfläche steht noch aus.

## 2026-09-23 – Manuelle Lead-Fachabläufe im Mandanteneditor

- Alle sechs manuellen Leadarten, aktiver Statuskatalog, Beginn/Ende, Wiedervorlage, Ort und Ergebnis im bestehenden wc-Formular. Strenge Datumsprüfung; Abschlusszeit bleibt erhalten und wird bei Wiederöffnung entfernt.
- Gemeinsame Kontakt-Livesuche beim gewählten Unternehmen sowie mandantenberechtigte Zuständige; erneute transaktionale Prüfung. Neue deklarative Route `/system/tenant-leads/people-search`.
- Verlaufsnotizen und Audit atomar mit Fachdaten; Wiederholungen duplizieren keine Notizen. Detail zeigt Planung, Ergebnis und mandantengefilterten Verlauf.
- MariaDB-Regressionen: alle manuellen Arten, eigener Abschlussstatus, inaktive/ungültige Werte, fremde Personen/Kontakte, Abschluss/Wiederöffnung, veraltete Formulare, Replay und Rollback. Browser: Termin anlegen, abschließen, wieder öffnen, Verlauf, Livesuchen, Signatur/Mandantengrenzen und responsive Darstellung. Detail-/Listen-/Foundationtests bestanden.
- Bestehendes vollständiges Lead-Schema genutzt, keine neue Migration. Lokale Testkopie aktualisiert. Keine Produktivbereitstellung, externe Übermittlung oder Kalender-Synchronisation. Gesamtendabnahme offen; konkrete Restliste unter `_docs/lead-endabnahme-mandantenfaehigkeit.md`.

## 2026-09-23 – Operative Angebots-PDF, Freigabestand und Versandnachweis

- Neue PDF-Endpunkte über `TenantOfferPdfOutput` mit erneuter Prüfung des vollständigen Snapshot nach Rendern. Neues `approval/pdf` zeigt das unveränderliche Freigabedokument.
- `TenantOfferApprovalWorkflow` verbindet bestehende All-/Any-Entscheidungen mit Inhaltsbindung und append-only Archiv. Fachliche Änderungen verhindern Entscheidungen; Archiv-/Auditfehler rollen die Freigabe zurück.
- `TenantOfferDelivery` versendet genau den freigegebenen Stand über mandanteneigene Maileinstellungen. Dauerhafter Versuch vor Transport, Wiederholungsschutz, expliziter Neuversand mit frischem Formular; ungewisse Versuche blockieren weitere Sendungen. Kein globales Mail-/Microsoft-Fallback, kein realer Versand in lokalen Tests.
- Benannte Controller, wc-Oberflächen und gemeinsame Personen-Livesuche. Explizite Routenfreigaben und bestehende Aktionsrechte. Keine neue Fachlogik im Frontcontroller oder Übergangshandler.
- Lokale Migration `036_local_tenant_offer_delivery.sql`, Quelle `tools/local-test/tenant-offer-delivery.sql`, einmal angewendet. Keine Produktivmigration. Unabhängige parallel ergänzte Menü-Migration ebenfalls in der synthetischen Testinstanz installiert, da ihr fehlendes Schema den Browserstart blockierte.
- MariaDB-Integration, tatsächliche HTTP-/Browserkette, PDF-/Archivdarstellung, Routenrechte und visuelle PDF-Prüfung bestanden. Externe Transportannahme und Fehlerfälle mit Fake-Mailtransport geprüft.
- Keine Gesamtfreigabe: separate PDF-Positionen/Spezialbausteine, interne/Link-Mails, automatische Benachrichtigungen, Altdatenübernahme, Versandklärung und produktive Abnahme offen. Details: `_docs/angebot-operative-abnahme.md`.

Ergänzung zum operativen PDF-Ablauf: Bei angeforderter/erteilter Freigabe liefern auch PDF öffnen und PDF herunterladen den festgehaltenen Stand. Öffnungs- und Downloadrecht bleiben getrennt; keine Neugenerierung aus inzwischen geänderten Darstellungsgrundlagen. HTTP-Test vergleicht diese Bytes mit dem Freigabe-/Archivstand.

Lokaler Initialisierer: Die unabhängig parallel umbenannte Menü-Migration bleibt für Instanzen mit bereits ausgeführtem `036_local_tenant_menu_structure.sql` unter diesem historischen Namen erhalten; neue Instanzen verwenden 037. Keine Änderung von Prüfsummen oder ausgeführten SQL-Inhalten und keine Manipulation der Migrationshistorie.
## 25.09.2026 – HTTP 500 beim Öffnen der Zuschlagsarten behoben

Die View für `/system/offers/surcharges` ruft `page_start()` jetzt mit Titel und Untertitel auf und verwendet den Standardwert `false` für die kompakte Darstellung. Die bisherigen zusätzlichen Argumente verursachten einen TypeError (`null` statt `bool`). Für die Bereitstellung genügt `app/Views/settings/fuel-surcharges.php`; keine Migration oder Konfigurationsänderung erforderlich. Der View-Vertragstest reproduziert den gemeldeten Fehler vor der Korrektur und sichert den gültigen Aufruf danach ab.
## 28.09.2026 – Externe Ausschreibungsabgabe dokumentieren

Nach interner Freigabe kann eine tatsächlich außerhalb von WeConnect erfolgte Abgabe mit Weg, Ziel, Fremdsystemreferenz, Zeitpunkt und Notiz dokumentiert werden. Der Ablauf prüft Freigaberunde, Arbeitsmandant, aktuellen fachlichen Stand und finale Dateien erneut, hält die Paketprüfsumme fest und setzt atomar `submitted`. Er löst keinen Versand und keinen Portalzugriff aus. Neuer Scope `tenders.submission` ohne automatische Vergabe; lokale Migration `047_local_tenant_tender_submissions.sql`. Datenbank- und Mehrbenutzer-Browsertests ergänzt. Betriebshinweise in Kapitel 29; keine Produktivbereitstellung.

## 28.09.2026 – Ausschreibung als gewonnen oder verloren abschließen

Nach dokumentierter Abgabe kann das tatsächliche Ausschreibungsergebnis mit externem Nachweis, Entscheidungszeitpunkt, Bearbeiter, Notiz und Pflichtbegründung bei „Verloren“ festgehalten werden. Neuer Service `TenantTenderResult`, Scope `tenders.result` ohne automatische Vergabe und lokale Migration `048_local_tenant_tender_results.sql`. Abgabe, Freigaberunde, fachlicher Stand und finale Dateien werden vor dem atomaren Statuswechsel auf `won` oder `lost` erneut geprüft. Die manuelle Statusauswahl kann diese Workflowstatus nicht setzen; abgeschlossene Ausschreibungen bleiben gesperrt, während Abgabe-, Ergebnis- und Paketnachweise lesbar bleiben.

MariaDB-Integration, Routenrichtlinie und vollständiger Mehrbenutzer-Browserablauf einschließlich Benutzer-/Mandantengrenzen, Wiederholungsschutz, Paketdownload und Ansichten mit 1440/390 Pixel bestanden. Backup- und lokale Betriebsunterlagen ergänzt. Fachliche Ergebnisberichtigung bleibt vor Produktivaktivierung separat zu definieren; keine Produktivbereitstellung oder externe Nachricht.

## 28.09.2026 – Ausschreibungsabgabe und Ergebnis nachvollziehbar korrigieren

Falsch dokumentierte Ergebnisse können jetzt mit Pflichtbegründung zurückgenommen und neu erfasst werden. Danach kann bei Bedarf auch die Abgabe zurückgenommen und als neuer Beleg erneut dokumentiert werden. Die ursprünglichen Datensätze bleiben unverändert; separate Rücknahmebelege bilden Benutzer, Zeitpunkt und Grund ab. Statusübergänge erfolgen atomar von `won`/`lost` zu `submitted` und von `submitted` zu `approval`.

Lokale Migration `049_local_tenant_tender_corrections.sql` ergänzt beide Rücknahmetabellen und die neuen Scopes `tenders.result.correction` sowie `tenders.submission.correction`, jeweils ohne automatische Vergabe. Die Freigabeoberfläche zeigt aktive Nachweise, Rücknahmeformulare und einen lesbaren Korrekturverlauf. Datenbank- und Mehrbenutzer-Browsertests prüfen Rechte, Mandantengrenzen, Pflichtgründe, Rollback, Replay, vorgeschriebene Reihenfolge, Ersatzabgabe, korrigiertes Ergebnis, erhaltenes Freigabepaket und responsive Darstellung. Betriebs-/Backupunterlagen aktualisiert; keine Produktivbereitstellung.

## 28.09.2026 – Unveränderliches Ausschreibungs-Abschlussarchiv

Ein aktives Ergebnis kann jetzt einmalig als vollständiges Abschlussarchiv festgehalten werden. Das ZIP enthält das erneut geprüfte Paket der finalen Unterlagen, einen JSON-Nachweis und eine lesbare Zusammenfassung von Freigabe, Abgabe, Ergebnis und bisherigem Korrekturverlauf. Ältere Archivversionen bleiben nach einer begründeten Ergebniskorrektur erhalten und werden in der Oberfläche als ersetzt gekennzeichnet.

Lokale Migration `050_local_tenant_tender_archives.sql` ergänzt die Archivmetadaten und den Scope `tenders.archive` ohne automatische Vergabe. Dateien liegen geschützt unter `storage/tender_archives`; Download prüft Mandant, Ausschreibung, Dokumentleserecht, Pfad, Größe und SHA-256. Datenbank- und Dateiablage sind transaktional gekoppelt, nicht referenzierte Dateien werden bei Rollback bereinigt. MariaDB-, Routen- und Mehrbenutzer-Browserprüfung einschließlich Leserzugriff, Mandantengrenzen, Replay, Manipulation, zwei Archivversionen sowie Desktop/Mobil bestanden. Betriebs-, Backup- und Projektunterlagen aktualisiert; keine Produktivbereitstellung oder externe Übertragung.

## 28.09.2026 – Freigegebenes Ausschreibungspaket per Mandantenmail einreichen

Genehmigte Ausschreibungen können jetzt über einen eigenen mandantenfähigen Ablauf als ZIP-Anhang an einen aktiven Ansprechpartner des zugeordneten Unternehmens gesendet werden. Absender, Antwortadresse, Archiv-BCC und Transport stammen ausschließlich aus den Maileinstellungen des aktiven Mandanten. Der bestätigte Transport erzeugt atomar den Abgabenachweis und setzt `submitted`.

Lokale Migration `051_local_tenant_tender_deliveries.sql` ergänzt das dauerhafte Versandprotokoll und die Scopes `tenders.delivery` sowie `tenders.delivery.reconcile`, beide ohne automatische Vergabe. Der Versuch wird vor externem I/O gespeichert; Replay sendet nicht erneut. Unklare Ausgänge sperren neue Versuche und können mit eigenem Recht sowie Pflichtbegründung als versendet oder nicht versendet geklärt werden. MariaDB mit In-Memory-Transport, Routenrichtlinie und Mehrbenutzer-Browseroberfläche einschließlich Kontakt-Livesuche und lokaler Echtversandsperre bestanden. Keine reale Nachricht, Portalübertragung oder Produktivbereitstellung.

## 28.09.2026 – Widerrufbarer Kundenlink zum freigegebenen Ausschreibungspaket

Genehmigte Ausschreibungspakete können über eine eigene mandantenfähige Verwaltung zeitlich begrenzt für einen aktiven Ansprechpartner des zugeordneten Unternehmens freigegeben werden. Jeder Link verweist auf eine unveränderliche ZIP-Kopie des exakt genehmigten Stands. Das 256-Bit-Token wird einmal angezeigt und nur als Hash gespeichert; Link-ID und Audit-ID werden unabhängig ermittelt, damit nachgelagerte Audit-Schreibvorgänge den öffentlichen Link nicht verfälschen.

Lokale Migration `052_local_tenant_tender_public_links.sql` ergänzt Link- und Zugriffsnachweise sowie den Scope `tenders.public_link` ohne automatische Vergabe. Das Token steht nur im URL-Fragment, wird per POST gegen eine 30 Minuten gültige Sessionfreigabe getauscht und erscheint damit weder im Seiten- noch im Download-Querystring. Domainbindung, Ablauf, begründungspflichtiger Widerruf, neutrale Fehlerantworten, `no-store`/`no-referrer`/`noindex`, pseudonymisierte Zugriffe und Integritätsprüfung der Dateien unter `storage/tender_public_packages` sind umgesetzt. MariaDB-, Routen- und Mehrbenutzer-Browserprüfung einschließlich anonymem ZIP-Download, Einmalanzeige, Rechte-/Mandantengrenzen, Manipulation, Ablauf, Zugriffszähler, Widerruf sowie Desktop/Mobil bestanden. Backup- und Betriebsunterlagen aktualisiert; keine Produktivbereitstellung und keine Freigabe der alten Ergebnisdokumentlinks.

## 28.09.2026 – Ungewisse Angebotsversände beleggestützt klären

Die Angebotsseite „PDF versenden“ zeigt jetzt den dauerhaften Versandverlauf und erlaubt ausdrücklich berechtigten Benutzern, `uncertain` sowie seit 15 Minuten offene `sending`-Versuche nach externer Prüfung begründet zu klären. „Nicht versendet“ setzt den Versuch auf `failed` und gibt einen frischen manuellen Versand frei. „Versendet“ führt keinen Transport aus, erzeugt aus dem unveränderten Freigabedokument einen neuen geschützten Versandarchivstand und setzt das Angebot atomar auf `sent`.

Migration `053_local_tenant_offer_delivery_reconciliation.sql` ergänzt die Klärungsfelder und den Scope `offers.delivery.reconcile` ohne automatische Rollen- oder Benutzerfreigabe. Die bestehende 39-Aktionen-Matrix bleibt unverändert; zur Klärung sind zusätzlich `offers.mail`, `action.offers.pdf.send`, Mandanten-/Objektzugriff und Scope-Stufe 3 erforderlich. Signierter Arbeitsbereich, CSRF, Pflichtgrund, Wiederholungsschutz und Audit sichern die POST-Aktion `/system/offers/send-mail/reconcile`.

MariaDB-Regressionen prüfen Fremdmandant, Rechteentzug, beide Ergebnisse, erneuten Versand nach bestätigtem Fehlschlag, unveränderte PDF-Bytes, Archivierung, Replay und vollständigen Rollback samt Dateibereinigung. Der echte lokale Browserablauf prüft beide Entscheidungen, Verlauf, Archiv und 1440/390 Pixel ohne horizontalen Überlauf. Die Fixture initialisiert Nummernkreise, Design und PDF-Strukturregeln reproduzierbar. Keine reale Nachricht oder Produktivbereitstellung.
## 28.09.2026 – Mehrkosten: Linie unter dem PDF-Tabellenkopf

Die Mehrkosten-Ausgabe erhält direkt unter „Art / Ladezeit / Tarif“ dieselbe durchgehende graue Trennlinie wie die Treibstoffstaffel. Beide PDF-Ausgabewege verwenden die bestehende Mehrkosten-Zuordnung und die gemeinsame mPDF-kompatible Tabellendarstellung. Tabellen-/Staffelwerte und andere Tabellen bleiben unverändert. Bereitstellung und PDF-Neuerzeugung in Kapitel 26 beschrieben; keine Migration. Neue Regression für beide Ausgabewege, Werte, Spaltenausrichtung und Seitenzahl sowie bestehende Renderer-, Tabellen- und Staffeltests bestanden. PHP-Syntax und Klassenimporte geprüft. Noch nicht produktiv bereitgestellt.
## 28.09.2026 – Widerrufbare Kundenlinks für freigegebene Angebote

- `/system/offers/send-link-mail` verwendet im Mandantenmodus einen benannten Controller und `TenantOfferPublicLink`. Anlage und Widerruf prüfen `offers.mail`, `action.offers.link.send`, Arbeitsmandant, Objektumfang, Empfängerzuordnung sowie denselben freigegebenen Inhalts-/PDF-Stand.
- Migration `054_local_tenant_offer_customer_links.sql` ergänzt Link- und Zugriffsnachweise. Das 256-Bit-Token wird einmal im URL-Fragment angezeigt und nur gehasht gespeichert. Öffentliche PDF-Kopien liegen geschützt unter `storage/offer_public_documents`.
- `POST /angebot/access` tauscht Token und Link-ID gegen eine 30 Minuten gültige Sitzung; `/angebot/download?link=…` prüft Domain, Ablauf, Widerruf, Archivbeleg, Pfad, Größe und SHA-256 erneut. Zugriffe werden pseudonymisiert protokolliert. Der alte Klartext-Tokenbestand wird nicht übernommen.
- MariaDB-, Routen- und echte Browserprüfungen einschließlich unveränderter PDF-Bytes, Einmalanzeige, Fremdmandant/-kontakt/-domain, Replay, Widerruf und 1440/390-Pixel-Ansichten bestanden. Keine reale Nachricht und keine Produktivbereitstellung. Die damalige offene Übermittlung über den Mandanten-Mailtransport ist mit Migration 055 und dem oben dokumentierten Einmalversand umgesetzt.

## 28.09.2026 – Historische Angebots-Frachtstände kontrolliert übernehmen

`OfferFreightSnapshotRecoveryService` und `tools/recover-offer-freight-snapshots.php` prüfen historische Angebots-Frachtzeilen gegen den gespeicherten, für den aktiven Baustein ausgewählten Matrixstand. Eindeutig fehlende Verbindungen und Zellen werden ausschließlich aus gespeicherten Angebotszeilen, Matrixzeilen und vorhandenen Zonenmetadaten ergänzt. Angebotspreise werden unverändert übernommen; aktuelle Tarif-, Preis- oder Zonenstammdaten werden nicht gelesen. Fehlende Bausteinzuordnungen, uneindeutige Zeilen/Zonen, Preisabweichungen und Konflikte bleiben unverändert und werden mit IDs und Fehlercode gemeldet.

Der Standardlauf ist schreibgeschützt. `--apply` benötigt zusätzlich `--confirm=RECOVER_SAVED_OFFER_SNAPSHOTS`, läuft transaktional und übernimmt leere `offer_freight_matrices.tenant_id` deterministisch vom zugehörigen Angebot. Neue und aktualisierte Matrixstände erhalten den Angebotsmandanten bereits in `OfferFreightMatrixService::syncSnapshot()`. Deaktivierte historische Matrixbausteine werden weiter validiert, blockieren die Ausgabe der aktiven PDF aber nicht mehr.

Der zusätzliche CLI-Schalter `--local-test` verbindet sich gezielt mit der getrennten socketgebundenen synthetischen Webdatenbank. Laufzeitverzeichnisse, Besitzer, beide Synthetic-only-Markierungen, Manifestdaten, Datenverzeichnis, Socketbetrieb und deaktivierter Event-Scheduler werden vor der Abfrage geprüft. Dadurch muss die Projekt-`.env` nicht auf den Testsocket umgestellt werden; `--local-test` und `--remote` schließen einander aus.

Die isolierte MariaDB-Regression prüft schreibgeschützte Analyse, sichere Zellverbindung, Ergänzung einer Matrixzeile/Zelle, unveränderte Preise, Auswahl des neuesten Stands, Mandantenzuordnung, ungeänderte ältere Stände, manuelle Prüffälle und Wiederholbarkeit. PDF- und Matrixservice-Regressionen bestanden. Es gibt keine automatische Produktivänderung und keine neue Migration; Prüfung, Sicherung, bewusster Schreiblauf und Nachprüfung sind im Deployment-Handbuch beschrieben.

## 29.09.2026 – Palettentausch-Abschlag und Matrixquelle für Angebot 166 geklärt

Der Nutzer bestätigt Angebot 3 als Frachtmatrixquelle für Angebot 166 und den darin gespeicherten Abschlag von 3,00 EUR für Palettentausch. Audit-Herkunft und Preisänderungsdatensatz wurden produktiv lesend belegt. Der Abschlag ist bereits in den Positionsnettopreisen enthalten. Die Vorprüfung lehnt den Wiederaufbau weiterhin ab, weil bei 15 Positionen die Palettenanzahl und die WP-/9-/10-Paletten-Beschriftung widersprechen. Fachliche Zuordnung angefragt; keine Angebotsdaten geändert. Sicherung und genaue Nachweise stehen in `_docs/angebot-fracht-einzelpruefung-3-6-16.md`.

## 29.09.2026 – Fachliche Korrektur der Zeile „9 Pal.“ ausstehend

Ein Nutzerbild belegt die angezeigte Matrix und ihre Parameter; der unmittelbar folgende Hinweis „9 Pal. ist ein Fehler“ verhindert eine unveränderte Übernahme. Klärung angefragt, ob Beschriftung oder Zonenpreise betroffen sind. Die Wiederherstellung von Angebot 3 und Kopie nach 166 bleiben bis zur eindeutigen Korrektur ausgesetzt. Keine Angebotsdatenänderung. Details in `_docs/angebot-fracht-einzelpruefung-3-6-16.md`.

## 29.09.2026 – Konkrete Frachtpreise für 3/166 geprüft, Anwendung noch offen

Die letzte vom Nutzer gelieferte Preismatrix wurde feldweise mit 3,00 EUR Abschlag berechnet. Produktive Nur-Lese-Vorprüfung bestanden: 55 Preise, elf Zeilen, fünf Zonen, genau 15 Positionskorrekturen. Die Preisübersicht und der konkrete transaktionale Änderungsumfang sind in `_docs/angebot-fracht-einzelpruefung-3-6-16.md` dokumentiert. Die automatische Freigabeprüfung lehnt die Anwendung bis zur ausdrücklichen Bestätigung der Beschriftungskorrekturen und Matrixkopie ab. Keine Angebotsdaten geändert; PDF- und abschließende Recovery-Abnahme bleiben offen.

## 29.09.2026 – Frachtmatrix für Angebote 3 und 166 produktiv korrigiert

Nach ausdrücklicher Nutzerbestätigung die vorgegebene Preismatrix abzüglich 3,00 EUR je Feld angewendet: 15 Preis-/Beschriftungskorrekturen in Angebot 3, elf Matrixzeilen und 55 Zellen ergänzt, vollständigen gespeicherten Stand nach Angebot 166 kopiert. Vorher frische hashgeprüfte Sicherung; vor Commit vollständiger Vergleich aller Altbestände auf ausschließlich erlaubte Änderungen. Historische Zellen und Versandarchive erhalten. Beide unabhängigen Frachtprüfungen melden je 55 vollständige Positionen ohne offene Befunde. Beide neu erzeugten PDFs zeigen das bestätigte Preisraster. Die frühere automatische Freigabesperre ist nach Nutzerbestätigung aufgehoben. Separat dokumentiert: Abweichende Gewichts-/Höhen-/Stapelbarkeitsangaben im PDF-Kopf gegenüber dem gespeicherten Matrixkopf. Keine Änderung dieser Parameter und kein globaler Schreiblauf.

## 29.09.2026 – Bestätigte Matrixparameter für 3/166 angeglichen

Der Nutzer bestätigt die PDF-Kopfangaben 0–900 kg, 180 cm, nicht stapelbar. Nach eigener hashgeprüfter Sicherung beide gespeicherten Matrixköpfe auf diese Werte angeglichen. Vollständiger Vergleich vor Commit bestätigt ausschließlich die drei vorgesehenen Kopffeldänderungen; Preisraster unverändert. Die zuvor gemeldete Abweichung ist geschlossen. Sicherungsnachweis in `_docs/angebot-fracht-einzelpruefung-3-6-16.md`.

## 29.09.2026 – Verbleibende vier Frachtprüffälle abgegrenzt

Erneuten ausschließlich lesenden produktiven Gesamtlauf über 592 Angebote ausgeführt. Ergebnis: 1.845 vollständige Positionen, 1.922 inaktiv-historische Positionen, 55 Positionsbefunde bei Angebot 6 und vier fehlende Matrixstände in den Entwürfen 209/210/430. Angebote 3/166 sind ohne Befunde; keine fehlenden Matrix-Mandantenzuordnungen oder exakt reparierbaren Positionen. Fachliche Entscheidung für die beiden Tarifstände in Angebot 6 angefragt. Keine weitere Datenreparatur oder stillschweigende Entwurfsdeaktivierung. Abnahme- und Betriebsunterlagen fortgeschrieben.
## 29.09.2026 – Angebots-Betriebsgrundlagen geprüft und Bestandsangabe berichtigt

Für 14 Angebots-Betriebsgrundlagen plus Statusrevision liegt ein getrenntes, lokal getestetes Neuaufbaupaket mit Quellprüfsummen und strukturellen Schemasignaturen vor. Der MariaDB-Test belegt Bestandsschutz, deaktivierte/leere Starts, Fremdmandantensperren, alle neun Ressourcenarten, ausdrückliche Freigaben/Widerrufe, Nummernkreisgrenzen und das Zusammenspiel mit dem acht Tabellen umfassenden Freigabe-/Versandpaket.

Der erneute produktive Nur-Lese-Abgleich hat die frühere Inventarangabe korrigiert: Sämtliche 22 Tabellen und `offers.tenant_status_revision` sind bereits vorhanden; die Tabellen sind leer. Keine Migration und keine Produktivdatenänderung. Da das aktuelle Migrationsprotokoll ihre Anlage nicht als jüngere reguläre Migration belegt, dürfen die Neuaufbaupakete dort nicht ausgeführt werden. Vor Befüllung folgt der exakte Strukturvergleich; historische Ersteller/Freigaben, Ressourcenbesitz, Kontakte, Mailwerte und Nummernkreise werden weiterhin nicht angenommen oder automatisch übernommen.

Neues CLI-Werkzeug `tools/check-tenant-offer-rollout.php` vergleicht alle 22 Strukturen schreibgeschützt mit dem Signaturmanifest und weist die vorhandenen Betriebsdaten getrennt aus. Rückgabecode 0 ist keine Aktivierungsfreigabe. Der isolierte MariaDB-Test prüft zusätzlich, dass eine absichtlich ergänzte Spalte als Drift erkannt wird.

## 29.09.2026 – Produktiver Angebots-Schemaabgleich abgeschlossen

Die aktualisierten, lokal getesteten Schemaquellen sowie die nur für einen belegten `utf8mb3`-Ausgangszustand vorgesehene Differenzdatei wurden nach privater Dateisicherung bereitgestellt. Die unmittelbar folgende Vorprüfung ergab bereits `22/22` passende Tabellen. Direktabfragen bestätigten `utf8mb4_general_ci` für die sechs untersuchten leeren Tabellen, weiterhin `ascii_bin` für die ausdrücklich so definierten Nummernfelder und `utf8mb4_bin` für JSON-Aliasfelder. Die Differenzmigration wurde deshalb nicht ausgeführt.

Alle Aktivierungszähler bleiben null; weder Wenzel-Zuordnungen noch interne Kontakte, Maildaten, Nummernkreise, Freigabedokumentbindungen oder Versandnachweise wurden angelegt. Dateisicherung: `../private/tenant-offer-schema-files-before-20260929-1910/files.tar.gz`; Sicherung der Tabellendefinitionen: `../private/tenant-offer-charset-before-20260929-1912/definitions.sql`. Der nächste Schritt ist die belegte Bestandszuordnung bei weiterhin deaktivierten Arbeitsbereichen.

## 29.09.2026 – Wenzel-Zuordnung für Angebotsressourcen vorbereitet

Die produktive Nur-Lese-Inventur zählt 172 bislang unregistrierte Angebotsressourcen in allen neun Laufzeitarten: 24 Leistungsoptionen, 3 Angebotsfirmen, 1 Vorlage, 47 Bausteine, 5 Bausteinvorlagensätze, 6 Textvorlagen, 25 Strukturregeln, 43 Frachttarife und 18 Zonenmodelle. Das neue Werkzeug `tools/assign-wenzel-offer-resources.php` prüft vor einer Übernahme die freigegebene Schemastruktur, den eindeutigen Wenzel-Mandanten, Fremdbesitz, unbekannte Arten, verwaiste Registereinträge und aktive Arbeitsbereiche.

Der bestätigungspflichtige Schreibmodus ergänzt nur fehlende Wenzel-Besitzzeilen in einer serialisierbaren Transaktion. Vorhandene Besitzer werden nicht überschrieben, ausdrückliche Freigaben nicht verändert und Arbeitsbereiche nicht aktiviert. Der isolierte MariaDB-Test prüft Vorschau, alle neun Arten, Mandantengrenzen, idempotente Wiederholung, Erhalt einer ausdrücklichen Freigabe und Abbruch bei Fremdbesitz. Noch keine produktive Ressourcenzuordnung in diesem Dokumentationsschritt.

## 29.09.2026 – 172 Angebotsressourcen produktiv Wenzel zugeordnet

Nach geschützter Sicherung des leeren Registers und des Prüfberichts wurden sämtliche 172 vorhandenen Ressourcen der neun Angebotsarten Wenzel zugeordnet: 24 Leistungsoptionen, 3 Angebotsfirmen, 1 Vorlage, 47 Bausteine, 5 Bausteinvorlagensätze, 6 Textvorlagen, 25 Strukturregeln, 43 Frachttarife und 18 Zonenmodelle. Die serialisierbare Transaktion und die unmittelbare Nachprüfung bestätigen 172 Zielbesitzzeilen sowie jeweils 0 fehlende, fremde und verwaiste Einträge.

Es wurden keine Ressourcengrants, Arbeitsbereichsfreigaben oder sonstigen Betriebsdaten erzeugt. Ein zweiter bestätigter Lauf fügte null Zeilen ein. Der Gesamtprüfer meldet weiterhin `22/22` passende Tabellen und ausschließlich `offer_resources: 172` als nun befüllte Aktivierungsgrundlage. Sicherungs- und Laufnachweise liegen unter `../private/tenant-offer-resource-ownership-before-20260929-1930/`; Werkzeug-/README-Ausgangsstand unter `../private/tenant-offer-resource-tool-before-20260929-1925/`.

## 29.09.2026 – Kontakt-, Ersteller- und Außendienstübernahme abgeschlossen

Die produktive Nur-Lese-Inventur bestätigt 48 interne Kontakte, 597 Angebote mit lückenlos gültigem `created_by` und 474 aktuelle Verkaufs-Kontaktzuordnungen. Alle sieben verwendeten Angebotsersteller besitzen eine aktive Wenzel-Mitgliedschaft. Jede Verkaufszeile lässt sich eindeutig über `users.wenzel_contact_id` auf einen aktiven Wenzel-Benutzer abbilden; es gibt keine unaufgelöste oder mehrdeutige Zeile.

Das neue Werkzeug `tools/assign-wenzel-offer-actors.php` übernimmt ausschließlich diese drei belegten Mengen. Es stoppt bei ungültigen oder abweichenden Erstellern, nicht eindeutig abbildbaren Verkaufsrollen, zusätzlichen unbelegten Außendienstregisterzeilen, verwaisten Kontakten oder aktivem Arbeitsbereich. Andere Kontaktrollen werden nicht als Außendienst übernommen. Der isolierte MariaDB-Test prüft Kontakt-/Ersteller-/Verkaufszuordnung, inaktive historische Kontakte, Idempotenz, unveränderte Arbeitsbereichsfreigabe und Konfliktstopp.

Nach geschützter Sicherung des leeren Registerstands wurden produktiv 48 interne Kontakte, 597 unveränderliche Angebotsersteller und 474 aktuelle Außendienstzuordnungen für Wenzel eingefügt. Die unmittelbare Nachprüfung meldet keine fehlende, widersprüchliche oder zusätzliche Zeile; der bestätigte Wiederholungslauf fügte 0 Zeilen ein. Der Gesamtprüfer meldet weiterhin `22/22` passende Tabellen. Arbeitsbereiche, Ressourcengrants, Mailwerte, Nummernkreise, Freigabedokumente und Versandnachweise bleiben leer. Laufnachweis: `../private/tenant-offer-actors-before-20260929-1950/`; Werkzeug-/README-Ausgangsstand: `../private/tenant-offer-actor-tool-before-20260929-1945/`.

## 29.09.2026 – Wenzel-Nummernkreisübernahme vorbereitet

Die produktive Nur-Lese-Inventur belegt für Angebote einen gemeinsamen globalen Zähler 585 und ausschließlich den aktuell verwendeten Aussteller 1 mit Präfix `WEL`. 337 historische Nummern beginnen mit `AN`, 260 mit `WEL`; sie bleiben unverändert. Kunden verwenden Präfix `K` und Zähler 15726, Kooperationen den aus dem Format eindeutig abgeleiteten Präfix `KV` und Zähler 3.

Das neue Werkzeug `tools/assign-wenzel-number-ranges.php` setzt Wenzel als primären Einstellungsmandanten und ergänzt ausschließlich die drei fehlenden Wenzel-Bereiche. Es stoppt bei mehreren aktuell verwendeten Ausstellerpräfixen, einem anderen Primärmandanten, abweichenden Zielwerten oder einem aktiven Arbeitsbereich. Der MariaDB-Test prüft Quellenkonvertierung, Ausstellerpräfix, alle drei Zähler, Idempotenz und Konfliktstopp. Der globale Graph-Mailbestand wurde nur hinsichtlich Transport und Vorhandensein der Geheimnisse inventarisiert; eine Übernahme bleibt bis zur eigenen Mandanten-Graph-Verbindung gesperrt.

## 29.09.2026 – Wenzel-Nummernkreise produktiv übernommen

Nach geschützter Sicherung der leeren Register wurden Wenzel als Primärmandant und die drei belegten Nummernkreise eingetragen: Angebote `WEL` ab 585, Kunden `K` ab 15726, Kooperationen `KV` ab 3. Vorhandene Geschäftsnummern und globale Zähler blieben unverändert. Die unmittelbare Nachprüfung bestätigt 3 passende Bereiche, 0 Konflikte, 0 fehlende Bereiche und 0 Reservierungen; der bestätigte Wiederholungslauf fügte 0 Zeilen ein. Gesamtprüfung weiterhin `22/22`, Arbeitsbereiche und Mailprofile bleiben leer. Laufnachweis: `../private/tenant-number-ranges-before-20260929-2035/`; Werkzeug-/README-Ausgangsstand: `../private/tenant-number-tool-before-20260929-2030/`.
## 29.09.2026 – Eigene Microsoft-Graph-Verbindung je Mandant lokal umgesetzt

Mandanten-Mailverwaltung um eine eigene Graph-OAuth-Verbindung erweitert. Client Secret, Access Token und Refresh Token werden in `tenant_mail_m365_connections` nach Mandant und Geheimnistyp mit AES-256-GCM gebunden; Absenderidentität, Redirect-Domain, OAuth-State, Tokenrotation mit Datenbanksperre, Trennen und revisionsgebundener Auditstatus sind umgesetzt. Der Versand erhält einen expliziten Mandanten-Sender und liest in diesem Weg keine globale Microsoft-Verbindung. Kopieren vom Primärmandanten entfernt weiterhin sämtliche Zielzugänge und überträgt keine OAuth-Daten.

Neue deklarative Start-/Callback-/Trennrouten, Status- und Verbindungsbedienung in „Mailversand je Mandant“ sowie produktionsfähige Flagprüfung ergänzt. Additive, noch nicht produktiv ausgeführte Differenzdatei `02_tenant_mail_m365_connections.sql`; das lokale Stiftungspaket umfasst nun 23 Struktursignaturen. Regressionen für bestehende Mandantenoperationen, vollständiges Stiftungspaket, zweck-/mandantengebundene Verschlüsselung, simulierten OAuth-Austausch, falsche Kontoidentität, verschlüsselte Tokenrotation, fehlenden Fremdmandantenzugang, Kopiergrenze, Trennen und Routen-/CSRF-Grenzen bestanden. Keine echte Microsoft-Anfrage, Nachricht, Produktivmigration oder Flagaktivierung in diesem Schritt.

## 30.09.2026 – Mandanteneigene Microsoft-Verbindung produktiv vorbereitet

Den getesteten Mandanten-Mailblock dateiweise und nach geschützter Sicherung bereitgestellt. Die Tabelle `tenant_mail_m365_connections` und die drei OAuth-Routen waren auf dem Server bereits vorhanden; die Tabelle war leer und entsprach exakt der erwarteten Struktur. Die additive SQL-Datei wurde deshalb nicht erneut ausgeführt. Der aktualisierte Nur-Lese-Prüfer bestätigt `23/23` passende Tabellen und keine Schemaabweichung.

Routerprüfung für 764 Routen, Mandanten-Routenrichtlinie, PHP-Syntax, Controller-Autoload und produktiver Login-Endpunkt mit HTTP 200 bestanden. `TENANT_OPERATION_UI` bleibt deaktiviert; `ready_workspaces`, `mail_settings` und `mail_m365_connections` bleiben 0. Es wurden kein Mailprofil, kein Client Secret, kein OAuth-Token, keine Microsoft-Zustimmung und keine Nachricht erzeugt. Sicherung sowie Vor-/Nachprüfungen liegen unter `../private/tenant-m365-before-20260930-0500/`.

Anschließend ausschließlich für den Primärmandanten Wenzel ein deaktiviertes Mailprofil und einen leeren Microsoft-Verbindungsdatensatz angelegt. Der verifizierte Zustand lautet `transport=disabled`, keine SMTP-Zugangsdaten, kein Client Secret und keine OAuth-Tokens. Der Versand sowie `TENANT_OPERATION_UI` bleiben aus. Die zugehörigen Vor-/Nachnachweise liegen unter `../private/tenant-mail-bootstrap-20260930-0530/`.

## 30.09.2026 – Historische Angebotsfreigaben sicher klassifizierbar

Neuen Nur-Lese-Prüfer für den Übergang historischer Angebotsfreigaben ergänzt. Er gruppiert die freigegebenen und angeforderten Angebote mandantenbezogen, weist Prüferentscheidungen und `all`/`any` aus, prüft Freigabe-/Anforderungsarchive bis zur gespeicherten SHA-256 und verifiziert vorhandene neue Bindungen gegen den heutigen fachlichen Inhalts-Hash. Historische Archive ohne neue Bindung werden ausdrücklich einer neuen Freigaberunde zugeordnet; ein alter Status wird nicht als Freigabe des heutigen Inhalts übernommen.

Das CLI-Werkzeug `tools/check-historical-offer-approvals.php` hat keinen Schreibmodus und läuft in einer eigenen Nur-Lese-Transaktion. Der isolierte MariaDB-Test bestätigt Mandantentrennung, alle Übergangsklassen, Datei-Integritätsfehler an historischen und gebundenen Archiven, aktuellen/veralteten Hash sowie unveränderte Angebots- und Bindungsdaten.

Produktiv bereitgestellt und mit PHP 8.5 ausgeführt. Der Bericht bestätigt 32 Fälle: 29 freigegeben, 3 angefordert, 17 mit intaktem historischem Freigabearchiv, 12 freigegeben ohne Freigabearchiv sowie keine neue Bindung oder Integritätsabweichung. Alle 32 Fälle benötigen eine reguläre neue Freigaberunde. Keine Änderung an Freigabestatus, Prüferentscheidungen, Archiven, Bindungen, Rechten oder Arbeitsbereichsaktivierung. Geschützter Nachweis: `../private/tenant-offer-approval-inventory-20260930-0605/`, Berichts-SHA-256 `2a19b5db2190056a86df99e6d440f8d8eb2ba7645e5a09cd442502e9cd060d29`.

## 30.09.2026 – Ausschreibungs-Rolloutstruktur sicher vorbereitet

Die 15 lokalen Ausschreibungs-Schemaquellen wurden zu einer geordneten Stagingreferenz für `tenders.tenant_id` und 17 Workflowtabellen zusammengeführt. Abgedeckt sind Schreibaudit, Dokumente und Versionen, Preisabfragen und Antwortanhänge, Freigaberunden, Abgaben, Ergebnisse, Korrekturen, Abschlussarchive, Mandanten-Mailversand und Kundenlinks. Quellen- und Paketprüfsummen sowie MariaDB-10.11-Signaturen halten den geprüften Stand fest.

Die frühere Pilotbindung an `customers.tenant_id` wurde auf den fachlich aktuellen gemeinsamen Schlüssel `customers(id)` umgestellt. Ein optionales Mandantenprofil in `customer_tenant_relations` ist keine Voraussetzung für eine Ausschreibung. Alt-Ausschreibungen werden nicht automatisch Wenzel zugeordnet. Scope-INSERTs wurden aus dem Strukturpaket entfernt, sodass weder Rollenrechte noch Modulfreigaben entstehen.

Neuer `TenantTenderRolloutCheck` mit CLI-Werkzeug prüft den Bestand in einer reinen Lesetransaktion und weist Struktur, Abhängigkeitstypen, gemeinsame Kundenreferenzen, Migrationsnachweis und Aktivierungsdaten getrennt aus. Der isolierte MariaDB-Test bestätigt unveränderte Altzeilen, fehlende automatische Rechte/Adoption, gemeinsame Unternehmen ohne Pflicht-Zusatzprofil, Fremdschlüsselgrenzen, Wiederholbarkeit, alle 17 Signaturen und die Erkennung einer absichtlichen Drift.

Der produktive Nur-Lese-Lauf bestätigt 120 Ausschreibungen mit 120 gültigen gemeinsamen Kundenreferenzen und keiner verwaisten Referenz. Alle sieben Abhängigkeitstabellen passen. Noch fehlen `tenders.tenant_id`, der Mandantenobjektschlüssel, beide erforderlichen Fremdschlüssel und alle 17 Workflowtabellen; Ausschreibungs-Scopes und bereite Workspaces sind 0. Bericht unter `../private/tenant-tender-rollout-20260930-0700/check-shared-correct.json`, SHA-256 `b221c61ce8a6045a78b34ad098fc4893ac539b01ac4db38b7eb53e843e5cc601`. Keine Produktivmigration, Bestandszuordnung, Rechtevergabe, Arbeitsbereichsaktivierung oder externe Nachricht in diesem Schritt.

Für den nachgewiesenen leeren Ausgangsstand wurde ein bestätigungspflichtiger Einmal-Installer ergänzt. Er verweigert Paketdrift, Teilstrukturen, unpassende Abhängigkeiten oder Migrationsregister, verwaiste Kundenreferenzen und bereits aktive Rechte/Arbeitsbereiche. Vor DDL sichert er Definitionen, alle Ausschreibungszeilen als JSON und wiedereinspielbares SQL sowie das exakte Paket in ein privates Nachweisverzeichnis. Danach verlangt er 17/17 Signaturen, einen passenden Migrationsnachweis, leere Workflowtabellen und einen identischen SHA-256-Fingerabdruck aller bisherigen Ausschreibungsfelder. Der isolierte MariaDB-Test führt Vorschau, Erstinstallation, Nachweis-Manifest, Datenerhalt und gesperrte Wiederholung vollständig aus.

Produktive Strukturinstallation abgeschlossen. Die unmittelbar vorher ausgeführte Vorschau erfasste 121 Ausschreibungen und 121 gültige gemeinsame Kundenreferenzen; die seit dem ersten 120er-Bericht hinzugekommene Ausschreibung war damit eingeschlossen. 20 SQL-Anweisungen liefen in 188 ms. Ergebnis: 17/17 passende Workflowtabellen, exakt ein Migrationsnachweis, identischer Altbestands-Hash `d36da1120596eb1542cb22dd2c14575bc062eabb24294cefae46b8b344ae9103`, 121 unzugeordnete Ausschreibungen sowie jeweils 0 Freigaben, Abgaben, Ergebnisse, Archive, Versandbelege, Kundenlinks, aktive Ausschreibungs-Scopes und bereite Arbeitsbereiche. Unabhängiger Prüfer Rückgabecode 0; erneute Installationsvorschau ordnungsgemäß `can_apply=false`/Rückgabecode 2. Nachweise: `../private/tenant-tender-schema-20260930-052834-c6bbe1/` und `../private/tenant-tender-schema-deploy-20260930-0725/`, Deployment-Manifest SHA-256 `b2da84ff231b3b9996388192d33fe502b1a1fb73f59e75673420033f3798a0bf`. Keine Bestandszuordnung, Rechtevergabe, Arbeitsbereichsaktivierung oder externe Nachricht.

## 30.09.2026 – Historische Ausschreibungszuordnung zu Wenzel vorbereitet

`TenantTenderHistoricalAssignment` und das bestätigungspflichtige CLI-Werkzeug `tools/assign-existing-tenders-to-wenzel.php` ergänzen die getrennte Bestandszuordnung nach der Schemaanlage. Der Lauf akzeptiert nur den primären Mandanten Wenzel, passende Struktur und Kundenreferenzen, null Fremdzuordnungen sowie vollständig inaktive Ausschreibungsrechte, Arbeitsbereiche und Workflowtabellen. Unter Datenbank-Lock und serialisierbarer Transaktion wird ausschließlich `tenant_id` der unzugeordneten Ausschreibungen gesetzt.

Vorher-/Nachher-Berichte, vollständige Zuordnungssicherung, begrenztes Rollback-SQL und ein SHA-256-Vergleich aller Nicht-Mandantenfelder werden mit privatem Manifest abgelegt. Der isolierte MariaDB-Test bestätigt Datenerhalt, vollständige Zuordnung, Idempotenz sowie Konfliktstopps bei Fremdmandant und aktivem Scope. Rechte oder Arbeitsbereiche werden nicht aktiviert. Produktive Ausführung folgt getrennt.

## 30.09.2026 – 121 historische Ausschreibungen produktiv Wenzel zugeordnet

Die produktive Vorschau bestätigte 121 unzugeordnete Ausschreibungen, keine Fremdzuordnung, vollständige gemeinsame Kundenreferenzen, 17 leere Workflowtabellen sowie jeweils 0 aktive Ausschreibungs-Scopes und bereite Arbeitsbereiche. Der bestätigte serialisierbare Lauf ordnete alle 121 Datensätze Wenzel zu. Sämtliche übrigen Ausschreibungsfelder blieben unter SHA-256 `a75876b0b186a3d69599922b09ee8a31e10371e1876001613628da9d27470e1c` unverändert.

Der unabhängige Rolloutprüfer bestätigt Rückgabecode 0, 17/17 passende Tabellen, 121/121 gültige gemeinsame Kundenreferenzen, 121 zugeordnete und 0 unzugeordnete Ausschreibungen. Der bestätigte Wiederholungslauf änderte 0 Zeilen. Workflow-, Rechte- und Arbeitsbereichszähler blieben 0. Private Erst-, Wiederholungs- und Deploymentnachweise liegen unter `../private/tenant-tender-assignment-20260930-072529-f04f96/`, `../private/tenant-tender-assignment-20260930-072701-202fdf/` und `../private/tenant-tender-assignment-deploy-20260930-072356/`; Deployment-Manifest SHA-256 `434ede7db97e3cf79b8fd15042afae209b98ffd2fdefbef629fe4e072ea29a5b`. Alle Manifesteinträge wurden mit `OK` geprüft. Rechtevergabe und Arbeitsbereichsaktivierung bleiben offen.
## 30.09.2026 – Deaktivierter Ausschreibungs-Rechtekatalog vorbereitet

Die elf im mandantenbezogenen Ausschreibungsablauf tatsächlich verwendeten Bereiche sind zentral in `TenantTenderPermissionCatalog` erfasst: Grundzugriff, Dokumente, Freigabe, Abgabe, Ergebnis, beide Korrekturwege, Archiv, E-Mail-Einreichung, Versandklärung und Kundenlink. Globale Bestandsrechte für Ansicht, Bearbeitung, Analytics, Zugangsdaten und Vertriebspotenzial bleiben getrennt.

`TenantTenderPermissionCatalogInstaller` und das bestätigungspflichtige CLI-Werkzeug ergänzen ausschließlich fehlende Wenzel-Katalogzeilen mit `is_enabled=0`. Unzugeordnete/fremde Ausschreibungen, ein abweichender Primärmandant, aktive oder unbekannte Ausschreibungs-Scopes, bestehende Rollen-/Benutzer-/Administratorrechte und ein bereiter Arbeitsbereich führen vor der Änderung zum Abbruch. Der Lauf erzeugt private Vorher-/Nachher-Nachweise, begrenztes Rollback-SQL und SHA-256-Manifest und ist idempotent. Es werden keine Rollenstandards, Benutzerrechte, Administratorrechte oder Arbeitsbereichsfreigaben abgeleitet.

Die zentrale Rechteverwaltung verwendet die Katalogbezeichnungen und zeigt den operativen Zustand je Bereich als **Vorbereitet, operativ gesperrt** oder **Operativ freigegeben**. Sysadmins können damit Werte vor einer getrennten Aktivierung einstellen, ohne Zugriff freizuschalten. Der isolierte MariaDB-Test und die Viewregression bestanden; bestehende Sysadmin-Administration blieb grün. Produktive Bereitstellung/Ausführung und konkrete Rollenwerte sind noch offen.

## 30.09.2026 – Deaktivierter Ausschreibungs-Rechtekatalog produktiv registriert

Die erste Produktionsvorschau stoppte korrekt, weil die inzwischen neu angelegte Ausschreibung 125 noch keine Mandantenzuordnung hatte. Das bestehende gesicherte Zuordnungswerkzeug übernahm ausschließlich diese Zeile nach Wenzel. Anschließend bestätigten Vorschau und unabhängiger Prüfer 122/122 Wenzel-Ausschreibungen, keine unzugeordneten oder fremden Datensätze und 17/17 passende Workflowtabellen.

Der bestätigte Kataloglauf legte exakt elf Ausschreibungsbereiche mit `is_enabled=0` an. Es wurden keine Rollenrechte, Benutzer-Ausnahmen, Administratorfreigaben oder Arbeitsbereichsfreigaben erzeugt. Der Wiederholungslauf legte 0 Zeilen an und endete nach Korrektur der CLI-Exit-Auswertung ohne Warnung mit Rückgabecode 0. Alle Workflowzähler bleiben 0. Laufnachweise: `../private/tenant-tender-assignment-20260930-082054-ac176c/`, `../private/tenant-tender-permission-catalog-20260930-082129-a8e008/` und `../private/tenant-tender-permission-catalog-20260930-082809-d2b16d/`. Bereitstellungsnachweis: `../private/tenant-tender-permission-catalog-deploy-20260930-081914/`, Manifest-SHA-256 `03e2c4de77dede66227f5769c089ab82f1b392bf543a09a9b0bfa27ed73a0452`; sämtliche Manifesteinträge wurden mit `OK` geprüft. Fachliche Rollenwerte und operative Aktivierung bleiben offen.

## 30.09.2026 – Ausschreibungs-Rollenstandards sicher vorbereitet

Die fünf bekannten Wenzel-Rollen Administrator, Innendienst, Außendienst, Lesender Zugriff und Disponent wurden für die elf Ausschreibungsbereiche fachlich abgestuft. Administrator erhält alle Bereiche. Innendienst erhält den regulären Gesamtprozess ohne nachträgliche Korrekturen und Versandklärung. Außendienst erhält Bearbeitung, Dokumentlese-, Freigabe-, Abgabe-, Ergebnis-, E-Mail- und Kundenlinkrechte, aber keine Dokumentänderung, Archivbildung, Korrektur oder Versandklärung. Lesender Zugriff sieht Ausschreibungen und Dokumente. Disponent bearbeitet Ausschreibungsstammdaten und liest Dokumente, ohne Freigabe- oder Außenabläufe. Die vollständige Matrix steht in `_docs/mandantenfaehigkeit/rollenmatrix-ausschreibungen-wenzel.md`.

Der bestätigungspflichtige Installer ergänzt nur fehlende Rollen und exakt passende Rollenwerte. Er stoppt bei Abweichungen, aktivem Scope, Benutzerzuordnung, persönlicher Ausnahme, Administratorfreigabe, aktivem Arbeitsbereich oder nicht vollständiger Wenzel-Zuordnung. Jeder neue Rollenwert wird mit einem ausdrücklich übergebenen aktiven Sysadmin als Akteur auditiert. Keine Benutzerrolle, Ausnahme, Scope- oder Arbeitsbereichsfreigabe wird erzeugt. Der isolierte MariaDB-Test bestätigt fünf Rollen, 55 deaktivierte Standards, Audit, private Nachweise, ausführbares begrenztes Rollback, idempotente Wiederholung und Konfliktstopps. Produktive Vorschau und Ausführung folgen getrennt.

## 30.09.2026 – Ausschreibungs-Rollenstandards produktiv vorbereitet

Die produktive Vorschau bestätigte fünf fehlende Rollen, 55 fehlende Rollenwerte, keine Konflikte, 122/122 Wenzel-Ausschreibungen und einen vollständig inaktiven Ausschreibungsbetrieb. Der erste Schreibversuch wurde bei einer Fremdschlüsselverletzung vollständig zurückgerollt. Ursache im Installer war die Rollen-ID-Ermittlung über `lastInsertId()`; neu angelegte Rollen werden nun nach dem Insert eindeutig über Mandant und Rollencode zurückgelesen. Syntax und isolierter MariaDB-Gesamttest bestanden danach erneut.

Der korrigierte bestätigte Lauf legte fünf Rollen, 55 Rollenwerte und 55 Auditzeilen an. Die gespeicherten Stufen 0/2/3 verteilen sich exakt mit 25/4/26. Ein identischer Wiederholungslauf erzeugte 0 Rollen und 0 Werte. Der unabhängige Rolloutprüfer bestätigt 17/17 passende Tabellen, 122/122 zugeordnete Ausschreibungen und gemeinsame Kundenbezüge sowie jeweils 0 aktivierte Bereiche, Benutzerrollen, persönliche Ausnahmen, Rechteadministratoren, bereite Arbeitsbereiche und Workflowzeilen. Nachweise: `../private/tenant-tender-role-standards-20260930-093957-8e83e2/`, `../private/tenant-tender-role-standards-20260930-095243-a81bac/`, `../private/tenant-tender-role-standards-20260930-095326-bb8778/` und `../private/tenant-tender-role-standards-deploy-20260930-1045/`; Deployment-Manifest-SHA-256 `5e3506cfb075998c1d5454ea4c8920fc6915654cb20a8bf1683b39d821763d33`. Die Rollenwerte sind sichtbar vorbereitet, aber noch nicht operativ aktiviert und keinem Benutzer zugeordnet.
