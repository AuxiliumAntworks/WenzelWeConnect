# Lager-Anlieferzeiten im Angebots-PDF

Stand: 15.10.2026. Lokal implementiert/geprüft und zum Nutzerupload bereitgestellt. Kein Upload, keine produktive Abnahme.

## Auftrag und Umfang

Für Angebot 658 / Baustein 9038 sollen die Anlieferzeiten des gewählten Lagers im PDF stehen. Nutzerentscheidungen in diesem Auftrag: alle PDF-Vorlagen mit diesem Baustein; ausschließlich reguläre mPDF-Ausgabe. SimplePdf bleibt ausdrücklich unverändert. Dessen bisher fehlende strukturierte Lagerlogistikausgabe ist bekannt und hier nicht beauftragt.

Die zusätzliche Zeile **Anlieferzeiten:** folgt auf **Auftragsmail:**. Das vorhandene `pdf.label-value`-Muster (25/75-Spalten, Schrift, Einzüge und Abstände) bleibt erhalten. Montag bis Freitag mit vorhandenen Zeitfenstern; mehrere Zeitfenster durch Komma getrennt. Explizit geschlossene Tage heißen „geschlossen“. Nicht angegebene Tage, unbekannte Lager und vollständig fehlende Zeiten erzeugen keine erfundenen Angaben oder leere Zusatzzeile. Keine Vorlagen-Sonderwerte oder Änderung an Preisen, Leistungen, gespeicherter Auftragsadresse, Formularen und Navigation.

## Datenquelle und Bestandsschutz

Der bestehende PDF-Katalogparser verlor `delivery_hours`; diese Werte werden jetzt validiert übernommen. Neue Mandanten-PDF-Stände erfassen die Zeiten zusammen mit dem vorhandenen mandantenbezogenen Lagerkatalog. Die Ausgabe liest daraus ohne Live-Abfragen. Frühere Stände ohne Zeiten erhalten keine heutigen Angaben; archivierte PDF-Dateien werden nicht verändert.

Im bestehenden operativen PDF-Pfad wird nur für die neue PDF-Angabe der Lagerkatalog des bestehenden Mandantenkontexts gelesen. Standortname wird mit der bereits gewählten Lagerbezeichnung abgeglichen. Der gemeinsame Kontextresolver bestimmt im bisherigen Wenzel-Betrieb Wenzel und im Mandantenbetrieb den geprüften Kontext. Die bestehende Standortauswahl, Auftragsmail und deren Speicherwege werden nicht umgestellt. Ohne installierten Mandantenkatalog bleibt die bisherige Einstellungsquelle nutzbar. Bei ungültigem Katalog keine fremden oder geratenen Zeiten einsetzen.

## Lokale Nachweise

Isolierte Arbeitskopie `/private/tmp/weconnect-warehouse-hours-pdf-20261015/work`, synthetische Daten, keine Produktiv-`.env`. Sieben betroffene Bestandsdateien vor Umsetzung und erneut vor Bereitstellung per SFTP GET mit strikter Hostschlüsselprüfung gelesen: jeweils bytegleich zum unveränderten lokalen Ausgangsstand. Vier Bestands-Laufzeitdateien geändert, eine neue Serviceklasse.

Bestanden:

- PHP-Syntax aller fünf Laufzeitdateien und beider neuen Tests.
- `offer_warehouse_delivery_hours_test.php`: echte SQLite-Katalogerfassung, gleicher Lagername in zwei Mandanten, ausgewähltes/unbekanntes/leeres Lager, sortierte und mehrere Zeitfenster, geschlossene/nicht angegebene Tage, alte Katalogformate, unveränderte gespeicherte Auftragsadresse, HTML-Escaping, ungültige Daten und fremder Katalog. Nach Entfernung allein der neuen HTML-Zeile ist die übrige Ausgabe identisch.
- `offer_warehouse_delivery_hours_pdf_test.php`: tatsächliche mPDF-Ausgabe für Jahres-/Tagespreisvorlage, jeweils vorher/nachher sowie lange Lagernamen und maximal zwölf Zeitfenster je Werktag. Sechs zweiseitige PDFs; gerenderte Seiten visuell kontrolliert (identische Rasterseiten dedupliziert). Keine abgeschnittenen Angaben oder Überlagerungen, Preis-/Leistungsteil vollständig. Null Live-Datenbankabfragen bei erfassten Ständen.
- Bestehende Tests `warehouse_delivery_hours_test.php`, `offer_warehouse_service_test.php`, `offer_warehouse_renderer_test.php`, `warehouse_catalog_runtime_test.php`, `tenant_offer_pdf_warehouse_test.php`, `offer_logistics_pdf_renderer_test.php`, `offer_logistics_pdf_context_test.php`.

Bekannter unabhängiger Fehler: `tenant_offer_pdf_logistics_parity_test.php` scheitert bereits in `tenant_offer_pdf_settings_parity_test.php:62` mit „Page/font settings differ from existing path“. Mit den unveränderten Server-/Ausgangsdateien identisch reproduziert. Nicht als bestanden gewertet und nicht im Rahmen dieses Auftrags korrigiert.

## Upload, Aktivierung und Rückweg

Der konkrete Umfang einschließlich SHA-256 steht in `lager-anlieferzeiten-pdf-upload.json`: fünf Laufzeitdateien zusammen hochladen. Bestehende Klasse `WarehouseDeliveryHours` und vorhandene Lagerkatalogtabellen werden wiederverwendet; keine neue Migration, Einstellung, Abhängigkeit oder Asset-Version. Tests, Nachweise und Handbuch sind separat gelistet. Der Nutzer führt den Upload aus; die Paketliste filtert den allgemeinen SFTP-Befehl „Upload Changed Files“ nicht.

Vor Upload die fünf Serverdateien sichern; bei der neuen Serviceklasse ist vorher keine Datei vorhanden. Rückweg: die vier bisherigen Laufzeitdateien als zusammengehörigen Stand wiederherstellen; die unreferenzierte zusätzliche Serviceklasse kann liegen bleiben. Kein Datenbankrestore und keine Änderung zwischenzeitlicher Angebotsdaten. Bereits erstellte PDFs nicht überschreiben. Vor jedem späteren Rückweg parallele Änderungen berücksichtigen. Ursprünglicher Ausgangsstand liegt lokal im oben genannten Arbeitspaket unter `baseline/`.

## Offene Abnahme

- Nach Nutzerupload tatsächliches mPDF für Angebot 658 prüfen: gewähltes Lager, dessen aktuell gepflegte Zeiten und bestehende übrige Inhalte. Keine Freigabe, kein Versand und keine Teständerung an operativen Datensätzen ausgelöst.
- Produktive Seite/PDF war mangels verbundenem Browser bzw. authentifiziertem Webzugriff nicht erreichbar; der gelieferte Screenshot und die lesend erfassten Serverdateien bilden die Bestandsreferenz. Live-Desktop-/Mobilprüfung deshalb offen. Keine Weboberfläche oder Rücksprungaktion bearbeitet; A4-PDF-Raster lokal geprüft, keine Behauptung einer mobilen Zielsystemabnahme.
- Bestehenden unabhängigen Seiten-/Schrifteinstellungs-Testfehler separat klären.

## Sicherheit und NIS2

Risiken im Änderungsausschnitt: falsche Lager-/Mandantenzuordnung, nachträglich veränderte historische PDF-Angaben und ungeprüfte Inhalte im PDF. Maßnahmen: bestehender Mandantenresolver, parametrisierte Abfrage, validierte/beschränkte Zeitfenster, erfasste Katalogstände ohne Live-Nachladen und HTML-Escaping. Nachweise durch oben genannte Negativ-, Historien- und Isolationstests. Keine Änderung an Berechtigungen, MFA, Secrets, externen Diensten, Protokollierung, Versand, Jobs oder Abhängigkeiten. Bestehende Zugriffskontrollen bleiben vorgelagert wirksam.

Offizielle österreichische Grundlage am 15.10.2026 geprüft: [NISG 2026 im RIS](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065), insbesondere §§ 24–28 (Betroffenheit), 31–35 (Pflichten) und 51 (gestuftes Inkrafttreten/Übergang; Hauptregel neun Monate nach Kundmachung zum folgenden Monatsersten). Die konkrete organisatorische Betroffenheit und Meldeverantwortung bleiben beim Betreiber; diese Ausgabeänderung entscheidet sie nicht. EU-Grundlage: [Richtlinie (EU) 2022/2555](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de), Artikel 20/21/23; der direkte Abruf wurde durch die JavaScript-Prüfung der Quellseite begrenzt. Keine NIS2-Konformitätsbehauptung. Bestehende Betriebs-/Vorfallzuständigkeiten siehe `07-sicherheit-und-notfall.md`.
