# Fracht-Grunddaten: zusammengesetzter Geltungsbereich

Stand 15.10.2026: isoliert implementiert und lokal geprüft; im Projektordner für Nutzerupload bereitgestellt. Upload und produktive Oberflächenabnahme sind offen.

## Beauftragtes Verhalten

Im Bereich „Grunddaten dieser Matrix“ wird der Geltungsbereich aus Land, Abmessungen, Gewichtsgrenzen und Lademittel gebildet, beispielsweise „Österreich · 120 × 80 × 200 cm · bis 600 kg · Europalette (EUP)“. Nur vorhandene Angaben erscheinen; bei unvollständigen Abmessungen werden Länge/Breite/Höhe ausdrücklich benannt. Null als Gewichtsgrenze bleibt erhalten. Der Wert aktualisiert sich beim Eingeben und wird beim regulären Speichern serverseitig aus denselben Angaben erzeugt. Die gemeinsame Werteanzeige bricht lange Inhalte um, auch mobil. Die Angebotsübersicht verwendet danach wie bisher den gespeicherten Geltungsbereich.

Die Zonenmodellauswahl ist in diesem Grunddatenbereich ausgeblendet; die vorhandene Zuordnung wird als verborgenes Formularfeld erhalten. Import-/Zonenverarbeitung wird durch diesen Anzeigeauftrag nicht entfernt.

Bei der Auswahl eines Lademittels werden dessen positive gespeicherte Länge und Breite übernommen. Fehlende Stammmaße überschreiben keine Eingaben. Der Lademittelstamm speichert keine Höhe; die Palettenhöhe bleibt Angebotsangabe. Beim Öffnen bleiben vorhandene Angebotsmaße einschließlich bewusst leer gespeicherter Overrides erhalten. Nur ohne gespeicherten Override und ohne Matrixmaß wird das Stammmaß vorbelegt. Manuelle Nachbearbeitung ist weiter möglich.

Gewicht von/bis stehen ab 800 px in einer gemeinsamen, bündigen Zeile, darunter jeweils einspaltig. Gemeinsame Muster aus `_docs/grafik-und-designregeln.md`, Abschnitte „Formulare“, „Responsive Regeln“ und „Seitenstruktur“: `wc-form-grid`, `wc-field`, `wc-form-grid__third` für die zusammengehörigen drei Maße sowie `wc-field__value`. Keine neuen CSS-Regeln. Der vorhandene Kopf-Rücksprung über `page_back_action()` und die sechs Formularaktionen bleiben erhalten.

## Uploadumfang und Rückweg

Die fünf Dateien aus `fracht-grunddaten-geltungsbereich-upload.json` in dieser Reihenfolge hochladen:

1. `app/Services/OfferFreightBasisScope.php` (neu)
2. `public/assets/admin/offer-freight-basis.js` (neu)
3. `app/Services/OfferFreightSaveService.php`
4. `app/Http/Controller/OfferSettingsController.php`
5. `app/Views/offers/freight.php`

Keine Migration und kein Aktivierungsschalter. Vorher die drei bestehenden Serverdateien sichern; nur das abgegrenzte Paket übertragen, keine pauschale Projektsynchronisierung. Die View lädt das neue Asset über einen SHA-256-Inhaltshash. Alte bereits geöffnete Formulare ohne `matrix_basis_scope_mode=composed_v1` behalten ihre bisherige Freitext-Speicherung. Es gibt keine Bestandsdatenmigration; gespeicherte Entwürfe werden erst beim bewussten Speichern des neuen Formulars aktualisiert. Historische PDF-Dateien/Archive werden nicht geändert. Kein PDF- oder Bausteinrendererlayout wurde geändert.

Bei Rücknahme die drei gesicherten Bestandsdateien unter Berücksichtigung inzwischen erfolgter Änderungen wiederherstellen. Die beiden neuen Dateien können unreferenziert liegen bleiben. Bereits regulär gespeicherte Geltungsbereiche bleiben gültige Angebotsdaten; keine Datenbankrücksetzung.

## Nachweise

- Nutzerbild und tatsächlich ausgelieferte PHP-Dateien als Ausgangsreferenz verwendet. SFTP nur lesend mit Hostschlüsselprüfung, vor Umsetzung und unmittelbar vor Übergabe: drei geänderte Bestandsdateien identisch mit lokalem Ausgangsstand. Kein Upload, kein operatives Speichern/Versenden. Bestehende parallele Änderungen erhalten.
- PHP-Syntax aller geänderten PHP-Dateien und JavaScript-Syntax bestanden.
- `tests/offer_freight_scope_test.php`: Formatierung, Grenzen einschließlich Null, Teilmaße und ungültige Zahlen bestanden.
- `tests/offer_freight_basis_weight_mariadb_test.php`: isolierte synthetische MariaDB, aktive Katalogmaße, Speichern/Laden von Maßen/Gewichten/Geltungsbereich, serverseitige Neuberechnung statt übermitteltem Freitext, Snapshot, alte offene Formulare und unveränderte fremde Angebotszeilen bestanden.
- `tests/offer_freight_scope_browser_test.js`: tatsächliche View mit synthetischen Daten und vorhandenen Assets bei 1440/800/390 px; Auswahlwechsel mit/ohne Stammmaße, Landwechsel mit `change`, eigene Maße, volle/leere/teilweise Angaben, lange Namen, verstecktes Zonenmodell, Formularzuordnung und Kopf-Rücksprung bestanden. Vorher-/Nachherbilder und gesamte betroffene Formularfläche visuell geprüft. Mobile Geltungsbereichsausgabe nach Sichtprüfung auf gemeinsames umbrechendes Ausgabemuster korrigiert und erneut geprüft.
- Bestehende Basis-Browserregression, Speicherleisten-/Status-Viewtest, Snapshot-Isolation und Import-Preisbasisregression bestanden. Zwei Test-Headerfixtures an den bereits vorhandenen optionalen Logo-Zustand angepasst; Produktionsheader unverändert.
- Grafikprüfung vorher/nachher jeweils 468 vorhandene repositoryweite Risikosignale; keine zusätzlichen Signale. Keine pauschale Konformitätsaussage für unbeteiligte Bereiche.
- Lokale Nachweise: `/private/tmp/weconnect-freight-scope-20261015/evidence/`. Keine vollständige Testsuite und keine produktive Speicherprüfung.

## Sicherheit und NIS2

Begrenzte Daten-/Formularänderung ohne neue Route, Berechtigung, Abhängigkeit oder externe Laufzeit-URL. Vorhandene Login-/Geräte-, CSRF-, Mandanten-, Status- und Transaktionsprüfungen bleiben unverändert. Katalogzugriff nutzt dieselben aktiven Kandidaten; die Übernahme von Abmessungen erweitert keine Auswahlrechte. Neue Textausgaben sind HTML-escaped bzw. werden über `textContent` aktualisiert; SQL-Katalogsuche verwendet gebundene Parameter. Keine Secrets oder Produktivdaten in den Tests. Wiederherstellung und verträglicher Umgang mit offenen Formularen sind oben beschrieben.

Offizielle Grundlagen am 15.10.2026 geprüft: [NIS2, Richtlinie (EU) 2022/2555](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de), insbesondere sichere Entwicklung/Wirksamkeitskontrolle und [österreichisches NISG 2026](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065), insbesondere §§ 24–28 (Betroffenheit) und § 51 (gestuftes Inkrafttreten/Übergang; Hauptbestimmungen am Monatsersten nach Ablauf von neun Monaten nach Kundmachung). Betreiberbezogene rechtliche Einstufung wird mit diesem Formularpaket nicht entschieden; keine NIS2-Konformität behauptet. Betriebliche Zuständigkeiten und Vorfall-/Meldeprozesse bleiben gemäß `07-sicherheit-und-notfall.md` bei den Verantwortlichen.

## Offene Abnahme

Nach Nutzerupload muss der tatsächlich ausgelieferte Stand normal neu geladen und geprüft werden: neues Asset mit Inhaltshash, vollständige Initialisierung einschließlich Länder-Livesuche, Geltungsbereich, Maße bei Auswahlwechsel, fluchtende Gewichtszeile, mobile Umbrüche, Kopf-Rücksprung und bestehende Formularaktionen. Produktives Speichern nur an einem ausdrücklich autorisierten Testfall. Abschlusskriterium ist die korrekte Darstellung und Bedienung im Zielsystem; bis dahin keine produktive Fertigmeldung. Die aktuelle Produktivseite wurde nicht als vollständiger Browserablauf geprüft; die Browserabnahme oben betrifft die isolierte Fixture.
