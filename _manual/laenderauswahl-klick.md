# Länderauswahl öffnet sporadisch nicht – 19.10.2026

Status: isoliert geprüft und im Projektordner für Nutzerupload bereitgestellt. Kein Agenten-Upload, keine produktive Datenänderung. Abnahme des korrigierten Zielsystems nach Nutzerupload offen.

## Ursache und Umfang

Meldung zur Tagespreis-Bausteinbearbeitung `/system/offers/block-edit/`. Die produktive Seite wurde lesend geöffnet; sie enthielt im Prüfzeitpunkt keine Relation. Keine Relation angelegt und nichts gespeichert. Die ausgelieferte `country-select.js?v=3` sowie beide betroffenen Serverdateien waren vor Beginn und unmittelbar vor Bereitstellung bytegleich zum lokalen Ausgangsstand.

Die gemeinsame Komponente öffnete ihre bereits vorhandene Länderliste ausschließlich beim Fokusereignis. Nach einer Auswahl per Maus oder Tastatur sowie nach Escape bleibt der Fokus im Suchfeld: Ein erneuter Klick erzeugt kein weiteres Fokusereignis und öffnete deshalb nichts. Der neue Regressionstest scheitert mit dem servergleichen Ausgangsskript genau an diesem Wiederöffnen. Zusätzlich konnte der verzögerte Schließvorgang nach Verlassen des Feldes eine innerhalb von 140 ms erneut geöffnete Liste schließen.

`country-select.js` öffnet eine geschlossene Liste jetzt auch beim Klick ins fokussierte Feld; bei bereits offener Liste entsteht keine zweite Darstellung. Erneuter Fokus verwirft den alten Schließtimer. Die bestehende Verzögerung beim tatsächlichen Verlassen bleibt erhalten. Die Korrektur gilt für alle mit dieser gemeinsamen Komponente erweiterten Länderauswahlen. Katalog, erlaubte Optionen, Suchlogik, Auswahlwerte, Validierung und Ereignisse bleiben erhalten. Keine neue Server-/Datenbankabfrage, keine neue Abhängigkeit, kein Daten- oder Berechtigungscache.

`Layout.php` versioniert dieses Asset über das vorhandene Inhalts-Hash-Muster; vorbereitete URL: `/assets/admin/country-select.js?v=18103d1beddd`. Ein normaler Seitenaufruf nach Upload erhält die neue URL. Bereits offene Formulare bleiben nutzbar; vor normalem Neuladen ungespeicherte Arbeit erhalten.

## Prüfungen

- Neue Regression `tests/country_picker_reopen_browser_test.js`: 1280/375 px; Wiederöffnen nach Mausklick, Tastaturauswahl und Escape, schnelles Verlassen/Zurückkehren, tatsächliches Verlassen, unveränderte Auswahl beim Öffnen, gesperrte Optionen, lange Länderbezeichnung, keine unbeabsichtigte Formularübermittlung oder JavaScript-Fehler. Ausgangsfehler reproduziert, korrigierter Stand bestanden.
- Bestehende `country_picker_browser_test.js` und `offer_spot_country_options_browser_test.js` bestanden: Pflichtfeld, Suche/Umlaute, deaktivierte Optionen/Felder, Reset, dynamisch ergänzte Felder, kompletter Katalog, historische Werte, wiederholte Initialisierung und lange Namen bei 1280/375/320 px. Für die lokale Ausführung wurde der installierte Chromium-Pfad verwendet; eine reine Teststarter-Anpassung des bestehenden Tests wurde nicht übernommen.
- `php tests/offer_spot_country_options_test.php` bestanden: Katalog und Länderwerte beim Speichern/erneuten Aufbereiten mit synthetischer SQLite-Datenbank.
- Vorher/Nachher mit dem unveränderten tatsächlichen `SpotPriceRequestRenderer::stopRowHtml()` und bestehenden CSS-/UIkit-Dateien: vier pixelgleiche Bildpaare (1280/375 px, geschlossen/geöffnet), anschließend visuell geprüft. Gemeinsames Muster bleibt `w-country-combobox`; kein CSS-/Formularlayout geändert. Die isolierte Adressdarstellung bildet nicht die vollständige produktive Angebotsseite ab.
- PHP-/JavaScript-Syntax und Inhaltsversion über den tatsächlichen `Layout::staticAssetVersion()` geprüft. Neuer Hash `18103d1beddd` entspricht den bereitgestellten Bytes.
- Rücksprung: In der produktiven Desktopansicht befindet sich „Zurück zur Übersicht“ weiterhin im gemeinsamen Seitenkopf. Die Änderung berührt weder Seitenkopf noch Rücksprung oder Formularaktionen. Vollständige produktive Desktop-/Mobilprüfung nach Upload offen.

Die Diagnose belegt einen Fokus-/Timerfehler, keine allgemeine Aussage zur Systemperformance. Die Länderauswahl führt beim Öffnen keine Netzabfrage aus. Keine Leistungssteigerung behauptet; kein Lasttest oder produktiver Schreibtest durchgeführt. Der neue Klickhandler prüft zuerst den Sichtbarkeitszustand; paralleles Rendern bei Fokus plus Klick wird vermieden. Die Inhaltsversion liest die kleine Skriptdatei einmal pro Layoutausgabe.

Isolierte Nachweise und Ausgangssicherungen: `/private/tmp/weconnect-country-picker-20261019-5id90f2z/` (insbesondere `evidence/`, `server-before/`, `server-handoff/`).

## Upload und Abschlusskriterium

Das kumulative Paket enthält drei Laufzeitdateien aus `laenderauswahl-klick-upload.json`: zuerst `public/assets/admin/country-select.js`, danach `app/Admin/Layout.php` und `app/Views/settings/company-contact.php`. Falls die ersten beiden Dateien bereits mit den Manifest-Hashes auf dem Server liegen, genügt als Nachtrag die Firmendaten-View. Zuvor aktuelle Serverfassungen sichern und spätere parallele Änderungen berücksichtigen. Keine Migration, keine Aktivierung und kein Neustart erforderlich. Rückweg: die übertragenen Dateien gemeinsam aus ihrer jeweiligen Sicherung wiederherstellen; keine Datenbank zurückspielen.

Nach Nutzerupload bei normalem Neuladen die genannte Asset-URL und vollständige Initialisierung prüfen. In einem autorisierten Testformular auf Desktop und Mobil ein Land auswählen und ohne Zwischenklick erneut öffnen, außerdem Escape und schnellen Fokuswechsel prüfen. Keine operative Relation allein für diesen Test speichern. Produktive Darstellung und Bedienung bleiben bis zu diesem Nachweis offen.

## Globaler Folgeauftrag: gemeinsame Verwendung und zusätzliche Einbindung

Auf Nutzerauftrag vom 19.10.2026 das Öffnungsverhalten in `AGENTS.md`, Abschnitt „Globale Länderauswahl“, und `_docs/grafik-und-designregeln.md`, Abschnitt „Länderauswahl: gemeinsames Öffnungsverhalten“, verbindlich dokumentiert. Das ist eine technische Bedienkorrektur am vorhandenen gemeinsamen Muster, kein Auftrag zur Neugestaltung anderer Auswahlkomponenten.

Repositoryweite Codesuche nach Implementierung, Skripteinbindungen, `CountrySelectRenderer`, `countrySelectHtml`, expliziten Länder-Markierungen und passenden Select-Feldern ergab nur eine Implementierung von `w-country-combobox`. Gefundene Verwendungen umfassen:

| Bereich | Beispiele für geprüfte Aufrufstellen/Felder im Quellcode |
| --- | --- |
| Kunden und Adressen | `customers/form.php`, `customers/index.php`, `customer-addresses/edit.php`, `CustomerController` |
| Angebote, Fracht und Anfragen | `offers/block-edit.php`, `offers/freight.php`, `offers/spot/tour-stop.php`, `offers/destination/address-form.php`, `offers/service-options/filters.php`, `SpotPriceRequestRenderer` |
| Tarif-/Matrixeinstellungen | `settings/tariff-matrix.php`, `tariff-matrix-index.php`, `matrix-admin.php`, `price-adjustments.php`, `zone-models.php`, `system/tariffs.php` |
| Standorte und Firma | `settings/company-contact.php`, `warehouse-location-card.php`, `intermodal-terminals.php` |
| Weitere Verwendungen | `tools/address-map.php`, `tools/route-distance.php`, `system/european-holidays.php`, `newsletters/list-create.php`, `settings/design-patterns.php` |

Die bereits vorbereitete zentrale Korrektur wirkt auf die über das gemeinsame Layout initialisierten Länder-Einzelauswahlen dieser Seiten. Keine seitenlokale Kopie derselben Combobox-Logik gefunden. Mehrfachauswahlen und Länder-Checkboxfilter werden dadurch nicht zu Einzelauswahlen umgebaut. Das öffentliche Anfrageformular verwendet eine andere Komponente (`w-country-live-input`); diese wird hier nicht verändert und nicht als mitgeprüft ausgewiesen.

Eine zusätzliche, unversionierte Einbindung wurde in `app/Views/settings/company-contact.php` gefunden und entfernt. Die Seite erhält `country-select.js` bereits vom gemeinsamen Layout. Der Nutzerupload wird um genau diese eine Laufzeitdatei erweitert. Länderwerte, Formulare und Speicherverarbeitung bleiben bytegleich; nur die redundante Skriptzeile entfällt.

Zusätzliche Nachweise:

- Produktive Firmendaten-Seite lesend geöffnet: beide Skript-URLs tatsächlich vorhanden, darunter die im ersten Paket vorbereitete Version `18103d1beddd`. Rücksprung „Zurück zu den Einstellungen“ auf Desktop und bei 375 px im gemeinsamen `wc-page-header__actions`; keine Formulardaten geändert. Die Beobachtung der neuen Asset-URL ersetzt keine vollständige produktive Funktionsabnahme.
- `tests/country_picker_global_browser_test.js` rendert mit `tests/support/country_picker_company_page.php` die tatsächliche Firmendaten-View mit synthetischen Werten. Zentrale, befüllte/leere Niederlassungen, Wiederöffnen nach Auswahl, Desktop-Klick und Mobil-Touch bestanden.
- Sechs dynamische Einbindungsarten bestanden: einfache/zusammengesetzte/nestierte Ländernamen, passende ID, explizites Datenattribut und CSS-Markierung. Länderwerte bleiben nach Wiederöffnen erhalten; keine JavaScript-Fehler.
- Unter gleichen isolierten Bedingungen zwei Länderskript-Anforderungen im Ausgangsstand, eine nach Entfernen der zusätzlichen Zeile. Keine Aussage zur Gesamtlaufzeit des Systems und keine produktive Lastmessung.
- Vollständige Firmendaten-Formularfläche im synthetischen Vorher/Nachher-Vergleich bei 1280/375 px pixelgleich und visuell geprüft. Der gemeinsame produktive Seitenkopf wird durch die Testfixture nicht nachgebildet; seine vorhandene Position wurde separat lesend im Zielsystem geprüft. Syntax der View, Testfixture und des Browsertests bestanden.
- Die Firmendaten-View vor Änderung servergleich lesend gesichert. Alle weiteren Aufrufstellen wurden im Code geprüft, nicht jede Seite individuell im produktiven Browser. Abnahme des Nachtrags und vollständige produktive Desktop-/Mobilkontrolle nach Nutzerupload offen.

## Sicherheits- und Betriebseinordnung

Begrenzte Verfügbarkeits-/Bedienkorrektur; Auswahl schreibt unverändert über das bestehende Select und dessen Ereignisse. Serverrechte, Kontoaktivität, Sysadmin-Gerätepflicht, Mandantengrenzen, CSRF, Protokollierung und Speicherwege werden nicht verändert. Keine Übertragung von Formulardaten an externe Dienste. Nachweis durch isolierte Regressionen, Syntax, Serververgleich und rückbaubares Paket.

NIS2-Grundlage und organisatorische Zuständigkeiten bleiben gemäß [Betriebshandbuch](07-sicherheit-und-notfall.md#nis2-in-entwicklung-und-betrieb) bestehen. Die [aktuelle österreichische RIS-Fassung des NISG 2026](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065) einschließlich §§ 24–28 und 51 wurde am 19.10.2026 herangezogen; daraus wird keine individuelle Betreiberbetroffenheit oder Konformität abgeleitet. Diese technische Fehlerkorrektur ändert keine rechtlichen Einordnungen, Meldeprozesse oder betrieblichen Zuständigkeiten.

## Ergänzung: vollständiger Katalog bei zusätzlichen Adressen

Ein weiterer Fehler wurde am 19.10.2026 im SPOT-Baustein nachgewiesen: zusätzliche Adresszeilen wurden als Combobox initialisiert, aber ihr Länder-Select enthielt nur den Vorgabewert. Separater Ein-Datei-Nachtrag mit echten Formular-/Speicherregressionen: [Zusätzliche SPOT-Adressen](spot-zusatzadressen-laender.md), [Uploadliste](spot-zusatzadressen-laender-upload.json). Die allgemeinen Klickkorrekturen bleiben unverändert.
