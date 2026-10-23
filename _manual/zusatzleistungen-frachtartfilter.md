# Frachtart je Zusatzleistungsbaustein übersteuern

Stand 20.10.2026: isoliert lokal geprüft und im Projektordner für den Nutzerupload bereitgestellt. Kein Agenten-Upload, keine Änderung an Angebot 669; produktive Abnahme nach Nutzerupload offen.

## Bedienung und Bestand

Im vorhandenen Feld **Frachtart** des Zusatzleistungsbausteins stehen **Automatisch**, **Stückgut ohne Paket**, **Paketversand**, **Teilladung**, **Komplettladung** und **Lager** zur Auswahl. Die Einstellung gilt ausschließlich für diese Bausteininstanz. Mit **Baustein speichern** anwenden; danach werden der Live-Katalog beziehungsweise die nachträgliche Katalogauswahl mit der gewählten Frachtart angezeigt. Bei einem noch nicht übernommenen Katalog berücksichtigt auch **Leistungen übernehmen und bearbeiten** die gerade ausgewählte Frachtart unmittelbar.

Für Angebot 669 ist nach Upload im zweiten Zusatzleistungsbaustein 10477 **Paketversand** auszuwählen und zu speichern. Baustein 9242 sowie die Leistungsgruppe bleiben unabhängig davon. Es erfolgt keine automatische Umstellung dieses Angebots.

Paket bleibt gemäß bestehender Entscheidung Teilbereich von Stückgut: Der Katalog berücksichtigt nur `piece_goods_scope=parcel` oder `both`. Stückgut ohne Paket verwendet `standard` oder `both`. Empfängerland, Typkategorie, Aktivstatus und bestehende Kataloggrenzen gelten weiter. Es werden keine Paketleistungen angelegt oder fachlich neu zugeordnet. Ohne passende ausdrücklich zugeordnete Leistungen bleibt der Katalog leer.

Ohne Übersteuerung bleibt die bisherige automatische Ermittlung einschließlich Matrix-Rückfall bestehen. Weitere Laufzeiten folgen der wirksamen Frachtart; Paket ist dabei weiterhin Stückgut, ohne neue Teilbereichsregel für Laufzeiten. Bereits kopierte Leistungen erhalten ihre Preise und Inhalte und werden nicht aus aktuellen Stammdaten rekonstruiert. Der bestehende Länder-/Frachtartfilter kann Kopien ausblenden; beim Speichern sichtbarer Positionen bleiben ausgeblendete Kopien erhalten. Ein Rückwechsel macht passende Kopien wieder zugänglich. Die Paket-Teilbereichszuordnung wird weiterhin nicht rückwirkend auf historische Kopien angewendet.

Speicherung: optionaler Schlüssel `additional_services_freight_filter` im vorhandenen `data_json`. Alte offene Formulare ohne dieses Feld erhalten den inzwischen gespeicherten Filter. Ungültige/nicht skalare Werte werden vor dem Schreiben abgelehnt. Kein neuer Pflichtwert, keine neue Route, Migration, technische Freischaltung, externe URL oder Hintergrundarbeit. Bestehende Speicheraktionen, Statuswahl, CSRF, Zugriffsprüfungen und Auditwege bleiben zuständig.

## Gestaltung und lokale Prüfung

Vorher produktives Angebot 669 und Baustein 10477 im Browser aufgenommen; Kopf-Rücksprung auf Desktop/Mobil vorhanden. Abgleich mit `_docs/grafik-und-designregeln.md`, Abschnitten Seitenstruktur, Filter und Suche, Formulare, Button-/Aktionssemantik und Prüfcheckliste. Vorhandene `uk-select`-Darstellung und Filteranordnung erhalten; nur das bestehende Frachtartfeld wird bedienbar und erhält einen erklärenden Hinweis. Die bestehende Dreierreihe bleibt im Sinne des Bestandsschutzes erhalten, mobil einspaltig. Kein zusätzliches CSS/JavaScript und keine neue Textarea. `page_back_action()` und die sechs vorhandenen Speicheraktionen bleiben unverändert.

Die synthetische Browserfixture verwendet die echte Baustein-View und den echten `OfferBlockEditSaveService`, SQLite im Speicher und eine lokale Testsitzung. Authentifizierung/Unternehmensgrenze sind dort gestubbt. Geprüft bei 1440 × 1000 und 390 × 844: gesamter Formularbereich, Kopf-Rücksprung, automatische/manuelle Auswahl, Speichern/Wiederladen, direkte Katalogübernahme, lange Bezeichnung, geöffnete Leistungsfelder, individueller Preis 17,89, leerer Katalog bei Teilladung und Rückwechsel auf Paket mit erhaltenem Preis. Filterfelder auf Desktop gleiche Oberkante und 44 px Höhe, mobil je 44 px, kein horizontaler Dokumentüberlauf. Nach normalem Neuladen aktuelle Auswahl vorhanden; bestehende Inhaltsversionierung der unveränderten Assets bleibt bestehen. Keine produktive Speicherung, Freigabe, PDF-Erzeugung oder Nachricht ausgelöst.

Erfolgreiche Regressionen:

- `tests/offer_additional_service_filter_test.php`: tatsächliches Speichern/Übernehmen/Wiederladen, Paket/Standard/Automatik, zwei Bausteine derselben Gruppe, alte Formulare, ungültige Werte ohne Schreibwirkung, Länder-/Typ-/Aktivfilter, gespeicherter individueller Preis, PDF-HTML-Inhalt, bestehendes Übernahme-Audit und Erhalt ausgeblendeter Vereinbarungen.
- `tests/offer_service_piece_goods_scope_test.php`, `tests/offer_service_catalog_takeover_test.php`, `tests/offer_service_options_renderer_test.php`, `tests/offer_block_previous_save_test.php`, `tests/offer_transit_scale_test.php`, `tests/offer_block_header_back_test.php`.
- PHP-Syntax aller Paketdateien; `tools/design-system-audit.php --strict` für die geänderte View erfolgreich.

Drei unveränderte Bestandsfehler wurden im Ausgangsstand und Paket identisch reproduziert; Tests nicht abgeschwächt: `offer_additional_transit_test.php:50` („PDF omitted edited alternatives or duplicated standard“), `offer_additional_transit_pdf_test.php:12` („Edited transit price missing from document“), `offer_service_options_reorder_test.php:40` („Reordering/deleting detached …“). Diese Programme sind damit keine bestandenen Nachweise. Die gezielte neue Speicher-/PDF-Inhaltsprüfung und der Browser-Speicherlauf sind bestanden. Keine vollständige Testsuite, kein vollständiger Rollen-/Mandanten-HTTP-Test und keine neue binäre Gesamt-PDF-Abnahme.

## Performance und Sicherheit

Keine neuen SQL-Abfragen oder Schemaprüfungen im Filterdienst, keine Datensatzschleife mit SQL, kein neuer Cache. Explizite Paket-/Standardauswahl benötigt keine erneute Matrix-Teilbereichsermittlung. Erhalt ausgeblendeter Kopien verarbeitet vorhandene Arrays linear. Messung des unveränderten automatischen Formularablaufs in derselben isolierten SQLite-Fixture, 100 Wiederholungen nach Aufwärmen: vorher 400 Kataloglesevorgänge / 2021,16 ms / 4.194.304 Byte Spitzenspeicher; nachher 400 / 2029,15 ms / 4.194.304 Byte. Keine behauptete Performanceverbesserung; keine Produktivlast oder Last-/Parallelitätsmessung.

NIS2-Bezug: sichere Wartung, Eingabeprüfung, Erhalt der bestehenden Zugriffs-/Protokollierungsgrenzen, Datenintegrität und kompatible Einführung. Die Auswahl ist ein fachlicher Katalogfilter und gewährt keine Rechte; sie akzeptiert keine Mandanten-/Angebotskennung aus einem neuen Eingabefeld. Keine Änderungen an Sysadmin, MFA, Kontoprüfung, Versand, Secrets, Abhängigkeiten, Backup oder Vorfallmeldewegen. Rechtliche Betreiberbetroffenheit bleibt gemäß `_manual/07-sicherheit-und-notfall.md` organisatorisch zu klären; keine Konformitätsbehauptung. Offizielle Grundlage: [EU 2022/2555](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de) sowie [NISG 2026, RIS-Fassung 20.10.2026](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065). RIS-Anwendungsbereich und Übergangsregel § 51 konsultiert: wesentliche Bestimmungen gelten nach Ablauf von neun Monaten nach Kundmachung zum nächsten Monatsersten; gesonderte Übergänge für bisherige Bescheide/Prüfstellen beachten. Der EUR-Lex-Abruf war durch eine Browserprüfung eingeschränkt.

## Upload, Rückweg und offene Abnahme

Genau fünf Laufzeitdateien in dieser Reihenfolge hochladen, siehe `zusatzleistungen-frachtartfilter-upload.json`:

1. `app/Services/OfferAdditionalServiceFilter.php` (neu)
2. `app/Services/OfferServiceOptionsService.php`
3. `app/Services/OfferAdditionalTransitService.php`
4. `app/Services/OfferBlockEditSaveService.php`
5. `app/Views/offers/service-options/filters.php`

Vorher die vier bestehenden Serverdateien sichern. Sie wurden vor Umsetzung und unmittelbar vor Bereitstellung ausschließlich lesend per SFTP mit strikter Hostschlüsselprüfung abgeglichen; identisch zu den lokalen Ausgangsständen. Lokale/parallele Änderungen außerhalb dieses Pakets werden nicht mit ausgeliefert. Insbesondere `OfferBlockDataService.php` gehört nicht zum Paket. Tests und Vorschau-Router nicht hochladen. Keine Migration oder Aktivierungsänderung erforderlich. Der Nutzer startet den Upload selbst.

Rückweg: vier gesicherte Bestandsdateien zusammenhängend wiederherstellen; neue Hilfsdatei kann ungenutzt liegen bleiben. Neue JSON-Werte und gespeicherte Kopien nicht löschen und keine Datenbank zurückspielen. Vor Rücknahme fachlich beachten: der alte Code wertet die Übersteuerung nicht aus und verwendet erneut die Gruppenautomatik; bei betroffenen Angeboten kann dadurch die Live-/PDF-Auswahl abweichen. Ein Rückweg mit identischem Paketfilter erfordert diesen Patch, keinen Rechtebypass.

Offen: Nach Nutzerupload das ausgelieferte Feld im Zielsystem bei normalem Neuladen auf Desktop/Mobil prüfen. Produktive Schreibprüfung nur für einen konkret autorisierten Fall; Angebot 669 wurde hier ausschließlich zur Bestandsaufnahme geöffnet. Abschlusskriterium: ausgelieferte Auswahl, Persistenz und Paketkatalog nachgewiesen. Die drei bestehenden Testfehler bleiben als getrennte Befunde offen; Ursache und Erwartungen sind vor einer Bereinigung fachlich zu prüfen.
