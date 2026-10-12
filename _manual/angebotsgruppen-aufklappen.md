# Angebotsgruppen: Iconausrichtung und Aufklappen

Stand 08.10.2026, Folgeauftrag: Klappzustand nach Ziehen erhalten und Pfeil neben Gruppenicon. Isoliert lokal geprüft und im normalen Projektordner bereitgestellt. **Diese Aktualisierung ist noch nicht hochgeladen oder produktiv abgenommen.** Die vorherige Version wurde auf Angebot 658 lesend als ausgeliefert bestätigt.

## Umfang und Nutzerentscheidung

Gruppenkennzeichen und Ziehgriffe stehen in einer eigenen Spalte auf derselben linken Achse, unabhängig von Nummernlänge und Unterbaustein-Einrückung. Vorhandene Hilfsicons und Ziehbedienung bleiben erhalten. „Logistik-Leistungen“ mit Kindern erhalten einen dezenten 14-px-Chevron im gemeinsamen Hilfsicon-Muster direkt rechts neben dem Gruppenkennzeichen, ohne Buttonkachel und mit unverändert 44 × 44 px großer Klickfläche; Enter und Leertaste funktionieren nativ. Die am 08.10.2026 ausdrücklich gewählte Ausnahme zur Akkordeonvorgabe erhält die bestehende Tabelle.

Ohne vorherige Auswahl beginnt eine Gruppe offen. Der Klappzustand wird pro Angebot im `sessionStorage` des aktuellen Browser-Tabs gespeichert (Schlüssel `wc.offer-group-collapse.<offer-id>`, nur Gruppen-IDs). Nach dem vorhandenen POST/303-Rücksprung beim Ziehen und nach normalem Neuladen wird dieser Zustand wiederhergestellt; auch neu hinzugefügte Kinder bleiben verborgen. Explizites Wiederöffnen wird ebenfalls gemerkt. Andere Angebote haben getrennte Zustände. Bei blockiertem Browserspeicher funktionieren die Schalter weiterhin, der Zustand kann dann nicht über das Neuladen hinweg erhalten bleiben. Das Klappen selbst löst keinen Request aus. Gruppen- und Logistikbausteinnamen beginnen bündig; die Klickfläche steht vollständig in der Gruppenspalte. Jede Gruppe schaltet nur ihre vorhandenen Strukturkinder; separat am Angebotsende ausgegebene Bedingungen bleiben sichtbar. Andere Gruppen und Kontaktbausteine bleiben unverändert. Sprungziele öffnen den betroffenen Bereich auch beim erneuten Anklicken desselben Ankers. Ohne JavaScript bleiben alle Kinder sichtbar. Auf-/Zuklappen funktioniert auch bei gesperrtem Angebot und ohne Gruppenbearbeitungsrecht. Vorhandene Bearbeitungsrechte und Sperren werden nicht verändert.

## Upload

Für diese Aktualisierung nur diese drei Laufzeitdateien in dieser Reihenfolge hochladen:

1. `public/assets/admin/offer-block-overview.css`
2. `public/assets/admin/offer-block-overview.js`
3. `app/Views/offers/show.php`

Die bereits ausgelieferte Datei `app/Views/offers/block-overview-assets.php` bleibt unverändert und wird weiterhin benötigt.

Prüfsummen und Serverbasis stehen in `angebotsgruppen-aufklappen-upload.json`. Kein Ordner-/Projektupload; Tests nicht hochladen. Keine Migration, kein Flag und keine Datenänderung. Vorher alle drei Dateien sichern. Rückweg: diese drei unmittelbar vorher gesicherten Dateien gemeinsam wiederherstellen; keine Datenbankrücksicherung. Asset-URLs erhalten automatisch Inhalts-Hashes.

Der lesende SFTP-Vergleich unmittelbar vor Bereitstellung bestätigt: Alle drei betroffenen Serverdateien entsprechen der lokalen Ausgangsbasis. Die zwischenzeitlich hochgeladene kompaktere Bausteinanzeige wurde erhalten. Die bisherigen Gruppen-CSS-/JS-Dateien und die Toolbar werden durch dieses Paket nicht geändert. Parallel vorhandene Projektänderungen bleiben erhalten.

## Prüfungen

- PHP-Rendering: drei Gruppen, zwölf Kinder mit ein-/zweistelligen Unternummern, lange Titel, separate Bedingungen, Kontakte, leerer Zustand, gesperrt, ohne Gruppenbearbeitung und ohne Gruppen-UI; eindeutige ARIA-Ziele, nicht absendende Buttons, genau ein Rücksprung im gemeinsamen Kopf.
- JavaScript: unabhängiges Auf-/Zuklappen, vollständige Kinderlisten, getrennte Bedingungen, Sprungzielöffnung einschließlich desselben Ankers, fremde Links und ungültige Hashwerte; Zustand nach POST/Neuladen mit neuem Kind, Angebotstrennung, Wiederöffnen sowie blockierter/fehlerhafter Browserspeicher.
- Echter Browser-Ziehversuch mit den unveränderten produktiven Frontend-Handlern und einem synthetischen Test-POST/303-Endpunkt: freier Baustein in geschlossene zweite Gruppe gezogen, zugeordnet, nach Rücksprung weiterhin geschlossen; neue und bisherige Kinder verborgen. Dieser UI-Test verwendet einen isolierten Session-Datensatz, keine produktive Datenbank und keinen produktiven Schreibtest.
- Chevron auf Desktop/Mobil 14 px, Klickfläche 44 × 44 px, kein Schatten außer Tastaturfokus; bündige Namen im Browser gemessen. Enter/Leertaste, normaler Reload mit neuem Asset-Hash und gesperrte Ansicht geprüft.
- Bestehende Regressionen: Fracht-Geltungsbereiche/kompakte Anzeige, Gruppenkennzeichen und Ziehbedienung bestanden. Alle bisherigen Links, Formulare, Inputs und Select-Attribute gegen die Ausgangs-View unverändert verglichen.
- Echter Browser, 1440 × 1000 und 390 × 844: offene/geschlossene Gruppen, lange Inhalte, Enter/Leertaste, Sprungziel, gesperrte Ansicht, Ansicht ohne Gruppenbearbeitung, gemeinsame Iconachse gemessen. Rücksprung vor/nachher über `page_back_action()` und gemeinsamen Header geprüft. Die mobil horizontal scrollbare Tabelle bleibt erhalten; Aktionen bleiben durch horizontales Scrollen erreichbar.
- Nach normalem Neuladen versionierte Assets und initialisierte Schalter geprüft. Syntax und Grafikcheck bestanden; der Grafikcheck meldet bestehende projektweite Hinweise und ersetzt die visuelle Prüfung nicht.

Reproduzierbar: `php tests/offer_block_overview_test.php`, `node tests/offer_block_overview_test.js`, `php tests/offer_freight_scope_view_test.php`, `php tests/offer_service_group_markers_test.php`, `node tests/offer_legacy_group_drag_test.js`. Lokale synthetische Vorschau: `php -S 127.0.0.1:8793 -t public tests/support/offer_block_overview_router.php`.

## Offene Abnahme

- Nutzerupload: drei aktualisierte Laufzeitdateien vollständig übertragen.
- Zielsystem: nach normalem Neuladen CSS-/JS-Hashes, Iconachse, bündige Namen, dezenter Chevron, erhaltener Klappzustand nach Neuladen, Auf-/Zuklappen, Rücksprung und vorhandene Aktionen auf Desktop/Mobil prüfen. Noch keine Aussage zur produktiven Abnahme.
- Kein Test an einem physischen Touchgerät. Keine produktiven Datensätze verändert, keine Freigabe, kein Versand und kein Kundenlink ausgelöst.
