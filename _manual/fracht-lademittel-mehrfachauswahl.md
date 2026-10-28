# Mehrere Lademittel je Frachtmatrix – 28.10.2026

## Auftrag und Status

Mehrere Lademittel teilen dieselben Preise. Erste Spalte „Lademittel“, Zeilen beispielsweise „1 HP, IBC“ bzw. „ab 5 HP, IBC“, Legende unter der Tabelle. Die Mengen bleiben erhalten. Nutzerfreigabe umfasst Jahresofferte und Tagespreisofferte. Lokal umgesetzt und isoliert geprüft; Bereitstellung für Nutzerupload. Kein Online-Schreibzugriff, kein Upload, keine produktive Abnahme.

## Upload

Die zwölf Laufzeitdateien sind vollständig in `fracht-lademittel-upload.json` mit SHA-256 aufgeführt und liegen an ihren normalen Projektpfaden. Nur diese Dateien gehören zum Upload; Tests, Nachweise, lokale Datenbankstarter und Handbuch sind keine öffentlichen Laufzeitdateien. Keine Migration, keine .env-Änderung, keine neue Abhängigkeit, kein neuer Job und keine neue Route erforderlich.

Zusammenhängendes Paket ausliefern: neue Service-/View-Dateien zuerst, danach JavaScript und übrige Dienste/Renderer, `app/Views/offers/freight.php` zuletzt. JavaScript wird bereits über den bestehenden Inhalts-Hash versioniert. Vor Upload den betroffenen Serverstand sichern. Falls zwischenzeitliche Änderungen vorliegen, gezielt zusammenführen. Der erneute rein lesende Vergleich vor Bereitstellung zeigte für sämtliche zwölf geprüften bestehenden Ausgangsdateien Gleichheit mit dem lokalen Ausgangsstand (davon zehn geändert, zwei nur geprüft).

Rückweg: Keine Datenbank zurückspielen. Vor dem ersten Speichern einer Mehrfachauswahl können die gesicherten Laufzeitdateien wiederhergestellt werden. Sobald Mehrfachauswahlen gespeichert wurden, vorrangig vorwärts korrigieren: alter Code zeigt nur das erste Lademittel an und wäre keine fachlich gleichwertige Rückkehr. Gespeicherte JSON-Snapshots und Audit-Einträge erhalten.

## Verhalten und Verarbeitung

Die Auswahl verwendet das vorhandene `wc-tag-picker`-Muster im bestehenden `wc-form-grid`. Rücksprung bleibt einmalig über `page_back_action()` im gemeinsamen Seitenkopf, Speicheraktionen bleiben unverändert. Preise, Mengen und zentrale Tarifmatrizen werden durch die Auswahl nicht verändert. Hinzufügen weiterer Lademittel verändert keine gemeinsamen Maße; bei einer neu gewählten Einzelauswahl bleibt die bisherige Übernahme von Länge/Breite erhalten. Leere Auswahl bedeutet weiterhin „Manuell / unverändert“.

Die bestehenden Controller und `OfferFreightSaveService` führen zur bestehenden Transaktion. `OfferFreightLoadingUnits` prüft darin aktuelle Rechte, Angebots-/Bausteinzuordnung, Bearbeitungssperre und Revision; speichert Codes, Kurz- und Langbezeichnungen im vorhandenen `offer_block_instances.data_json` und protokolliert die Änderung atomar. Alte offene Formulare ohne Mehrfachauswahl-Kennung dürfen die neue Auswahl nicht löschen. Gleichzeitig geänderte Auswahlen erzeugen einen Konflikt. Umbenannte/deaktivierte Stammdaten ändern bereits gespeicherte Bezeichnungen nicht. Neue unbekannte/deaktivierte Codes werden zurückgewiesen. Ein ausdrücklich ersetzender Excel-Import verwirft die bisherige Auswahl passend zur neu importierten Matrix.

Kopieren, Versionieren, generische Bausteindaten und eingefrorene Mandanten-PDF-Daten erhalten den Snapshot. Gemeinsamer HTML/mPDF-Renderer sowie nativer PDF-Pfad verwenden ihn für beide Vorlagen. Historische Daten ohne Snapshot bleiben in der PDF-Darstellung unverändert. Gewichts-, Lademeter-, Sendungs-, Paketländer-, Komplettladungs- und historische WP-Zeilen werden nicht zu Palettenmengen umgedeutet. Die letzte Preisspalte neuer nativer Matrizen wird entsprechend der globalen PDF-Vorgabe rechtsbündig ausgegeben; HTML nutzt weiterhin `pdf.table.numeric`.

## Prüfungen

- Tatsächlich ausgelieferte Angebotsseite 666 / Baustein 9121 ausschließlich lesend aufgenommen; originale Dateien vor und nach Entwicklung per SFTP gelesen und verglichen.
- Isolierte MariaDB 10.11, eigener Unix-Socket, Netzwerk/Events deaktiviert, synthetische Daten und keine produktive .env. Echter Speicherablauf und erneutes Rendern: Mehrfachauswahl, Entfernen/leere Auswahl, Revision, Stammdatenänderung, alte Formulare, fremdes Angebot, aktive Sysadminrolle ohne Einzelgrants, normaler Editor, gesperrtes Konto und Rollenentzug. Preise und Mengen unverändert. Derselbe Test scheitert mit dem originalen Speicherablauf an „Multiple units not saved“ und besteht mit der Änderung.
- 13 gezielte PHP-Testläufe bestanden; darunter beide PDF-Wege/Vorlagen, Kopieren/Versionieren, Escape-Prüfung, ungültige Snapshots, historische Daten, Zeilenpräfixe, Maße und Preise. Eingefrorener Mandanten-PDF-Pfad: null Datenbankzugriffe.
- Chrome lokal: Desktop 1800 px und Mobil 390 px; Einzel-/Mehrfachauswahl, Entfernen/Leeren, lange Namen mit Tooltip, ab/bis, Preisfelder, Legende und bestehende Aktionsflächen visuell geprüft. Desktop-Auswahl und Stapelbarkeit: identische Oberkante, jeweils 44 px hoch. Mobil eine Spalte und kein Seitenüberlauf; sechs Preiszonen horizontal in der bestehenden Tabelle. Rücksprung einmalig. Normales Neuladen lädt die neue Hash-URL.
- Beide synthetischen mPDF- und nativen PDFs erzeugt, Text geprüft und Tabellen/Legenden als Bilder visuell kontrolliert. PHP-/JavaScript-Syntax erfolgreich. Designsystem-Audit erfolgreich; globaler Grafikprüfer meldet 470 Risikohinweise im gesamten kopierten Bestand, keinen zur neuen Auswahl. Keine pauschale Richtlinienfreigabe daraus abgeleitet.

Nachweise unter `nachweise/fracht-lademittel-mehrfachauswahl-20261028/`. Der native PDF-Test meldet eine bestehende PHP-8.5-Deprecation in `SimplePdf::text`; der Kopiertest bestehende synthetische Benachrichtigungswarnungen. Keine echten Nachrichten ausgelöst.

Sechs zusätzliche Bestandstests scheitern auch mit den originalen Laufzeitdateien: `offer_freight_scope_view` (Fixture-Kontext), `freight_matrix_pallet_tiers_pdf` (fehlende externe Testdatei), `freight_wp_retirement` (bestehende Erwartung 5/55), `offer_freight_new_structure` (statische Formularprüfung), `offer_freight_navigation` (fehlende Fixture-Tabelle), `tenant_offer_pdf_matrix_labels` (bestehende Layout-/Font-Parität). Details in `baseline-failures.json`; nicht als behoben oder bestanden ausgegeben.

## Performance und Sicherheit

Maximal 100 Auswahlen; neue Codes werden mit einer einzigen begrenzten IN-Abfrage aufgelöst, keine Abfrage je Lademittel. Darstellung arbeitet auf dem gespeicherten Snapshot ohne zusätzliche Katalogabfragen. Keine neue Laufzeit-Schemaprüfung. Bestehende CSRF-, Anmelde-/Geräte-, Rollenansichts-, Mandanten- und Integritätsprüfungen bleiben vorgeschaltet. Auswahlwerte werden serverseitig validiert; Ausgabe wird escaped. Keine neuen externen Dienste/Secrets oder Berechtigungen. Kein Lasttest unter paralleler Produktivlast; keine unbelegte Performanceverbesserung behauptet.

NIS2: Amtliche [NIS2-Richtlinie](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de) und [österreichische Gesetzgebungsinformation](https://www.bundesamt-cybersicherheit.gv.at/faq/gesetzgebung.html) geprüft; NISG 2026 laut offizieller Information seit 1.10.2026 in Kraft. Die konkrete Unternehmenseinstufung lässt sich aus diesem Codeauftrag nicht bestimmen. Im Umfang gelten Zugriffsschutz, sichere Verarbeitung, Protokollierung, synthetische Tests und datenverträgliche Wiederherstellung. Betriebliche Zuständigkeiten/Meldewege bleiben gemäß `07-sicherheit-und-notfall.md`; keine organisatorische oder rechtliche Konformität behauptet.

## Offene Abnahme

Nutzerupload und Prüfung des tatsächlich ausgelieferten Standes stehen aus. Danach normal neu laden, Hash-URL/Komponenten, Desktop/Mobil und beide PDF-Vorlagen im Zielsystem kontrollieren. Reale Speicherung, Freigabe, Versand, Kundenlink und Archiv wurden nicht als produktive Tests ausgelöst. Die historischen/eingefrorenen PDF- und Kopierpfade wurden isoliert geprüft; eine vollständige produktive End-to-End-Abnahme einschließlich dieser Aktionen ist nicht erfolgt. Produktive Schreibtests benötigen einen konkret freigegebenen Testfall. Damit ist das Paket lokal geprüft und bereitgestellt, aber noch nicht produktiv abgenommen.

Wiederholen: `bash tools/local-test/freight-loading-units-mariadb.sh start` in einem Terminal; anschließend `php tests/offer_freight_loading_units_mariadb_test.php`; danach Starter mit `stop` beenden. Die lokale Browserfixture kann mit `php -S 127.0.0.1:8768 -t public tests/support/offer_freight_loading_units_router.php` und `/?state=multiple` geöffnet werden. Sie speichert selbst keine operativen Daten.
