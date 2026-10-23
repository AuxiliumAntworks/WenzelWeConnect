# Länder bei zusätzlichen SPOT-Adressen – 19.10.2026

Status: lokal isoliert geprüft und für Nutzerupload im Projektordner bereitgestellt. Kein Agenten-Upload und keine produktive Änderung an Angebotsdaten. Zielsystemabnahme nach Upload offen.

## Befund und Änderung

Im geöffneten Formular für Angebot 702/Baustein 10292 ausschließlich lesend festgestellt: Erstes Absender- und Empfängerfeld enthalten je 193 Länderoptionen und sind als vollständig initialisiert markiert. Das zusätzlich eingefügte Empfängerfeld enthält nur eine Option (AT) und keine vollständige Initialisierungsmarkierung. Keine Seite neu geladen, keine Benutzereingabe verändert, keine operative Relation angelegt oder gespeichert.

Die Adressvorlagen enthalten aus Performancegründen zunächst nur das gewählte Land. Vorhandene Relationen und neu eingefügte Komplettladungsrelationen werden anschließend mit dem gemeinsamen Katalog ergänzt. Beim zusätzlichen Absender/Empfänger fehlte dieser Aufruf. Die Suche nach einem anderen Land meldete deshalb „Kein Land gefunden“. Dies ist ein eigener Fehler neben dem bereits korrigierten Fokus-/Klickverhalten.

Einzige Laufzeitänderung: In `app/Views/offers/block-edit.php` wird unmittelbar nach Einfügen einer zusätzlichen Adresse `hydrateSpotOptions(body.lastElementChild)` aufgerufen. Dieselbe vorhandene Ergänzungsfunktion wird nur auf die neue Zeile angewendet. Gilt für beide Adressseiten bestehender, neuer und kopierter Komplettladungs- sowie Teilladungsrelationen. Bestehende Felder, Auswahlwerte, fachliche Länderbeschränkungen, Darstellung, Reihenfolge und Speicherung bleiben unverändert. Keine neue Serverabfrage, keine neue Abhängigkeit und kein dauerhafter Cache.

Die bisherige Prüfung dynamischer Combobox-Felder belegte deren Initialisierung, aber nicht die Vollständigkeit der Optionen aus dieser tatsächlichen Adressvorlage. Der zusätzliche Integrationstest schließt diese konkrete Lücke mit den echten Formularbuttons und Vorlagen.

## Prüfnachweise

- Vier beteiligte Dateien vor Änderung und vor Übergabe lesend servergleich: `block-edit.php`, `spot/ftl-relation.php`, `SpotPriceRequestRenderer.php`, `offer-spot-options.js`. Nur die erste wird geändert.
- Neue `tests/offer_spot_added_stop_country_browser_test.js`: Ausgangsstand scheitert reproduzierbar, weil zusätzliche Adressen nur AT statt AT/BA/DE aus dem synthetischen Katalog erhalten. Mit Korrektur bestanden bei 1280/375 px: zusätzliche Absender/Empfänger in bestehenden und neuen Komplett- und Teilladungsrelationen, kopierte Komplettladungsrelation samt weiterer Adresse, tatsächliche Ländersuche/-auswahl, erneutes Öffnen mit Maus/Touch, keine JavaScript-Fehler.
- Synthetischer Formular-POST durch tatsächliches `rowsFromPost()` und `normalizeRows()` mit anschließendem Neurendern: sämtliche Länderfeldnamen und Werte bleiben erhalten. Testfixture mit SQLite im Arbeitsspeicher; kein produktiver Controller-, Datenbank- oder Schreibtest.
- `offer_spot_country_options_browser_test.js`, `offer_spot_country_options_test.php` und `offer_relation_page_break_browser_test.js` bestanden. Der letzte Test war im Ausgangsstand durch die nicht gewählte Pflichtangabe „Art“ blockiert; im Test wird diese nun vor Kopieren/Speichern regulär gewählt. Keine Änderung der produktiven Pflichtprüfung. Ausgangsnachweis in `evidence/page-break-baseline-failure.txt`.
- Vollständige aufgeklappte bestehende Komplettladungsrelation vor/nach der Änderung bei 1280/375 px pixelgleich. Relation mit zusätzlichen Adressen auf beiden Breiten visuell geprüft. Vorhandenes `w-country-combobox`- und Adresskartenmuster unverändert; keine CSS-/Layoutänderung. Rücksprung im produktiven gemeinsamen Kopfbereich lesend bestätigt; Navigation und Speicheraktionen nicht verändert.
- PHP-/JavaScript-Syntax bestanden. Isolierte Arbeitskopie, Ausgangssicherung und Bilder: `/private/tmp/weconnect-spot-country-20261019-58k69la8/`.

Performance: Der bereits im Formular vorhandene Katalog wird ausschließlich in die neu eingefügte Zeile eingesetzt. Bestehende Länderfelder werden nicht erneut aufgebaut. Keine zusätzlichen Datenbank-/Netzaufrufe; keine produktive Lastmessung und keine Behauptung einer allgemeinen Laufzeitverbesserung.

## Upload und Abnahme

Nur `app/Views/offers/block-edit.php` gemäß `spot-zusatzadressen-laender-upload.json` hochladen. Keine Migration, Aktivierung oder Änderung externer CSS-/JavaScript-Dateien. Die Korrektur liegt im mit der Seite ausgelieferten Inline-Skript. Bereits offene Formulare übernehmen sie erst nach einem normalen erneuten Seitenaufruf; ungespeicherte Eingaben zuvor sichern. Das offene Nutzerformular wurde deshalb nicht neu geladen.

Vor Upload aktuelle View sichern und spätere parallele Änderungen abgleichen. Rückweg: ausschließlich diese View zurücknehmen, keine Datenbank zurückspielen. Nach Nutzerupload die tatsächlich ausgelieferte Seite auf Desktop/Mobil prüfen: weitere Komplettladungsrelation und zusätzliche Absender-/Empfängeradresse müssen vollständige Länderlisten bieten. Produktive Schreibtests nur mit autorisiertem Testfall; kein operatives Angebot als Wegwerftest verwenden. Bis dahin keine vollständige Produktivabnahme behaupten.

Sicherheits-/NIS2-Einordnung wie im [zugehörigen Länderpaket](laenderauswahl-klick.md#sicherheits--und-betriebseinordnung): begrenzte Bedien-/Verfügbarkeitskorrektur, unveränderte Authentifizierung, Mandantengrenzen, Sysadmin-Regeln, CSRF, Rechte, Audit und serverseitige Speicherprüfung. Keine neuen externen Dienste oder Datenübertragungen. Organisatorische Zuständigkeiten und rechtliche Betroffenheit bleiben gemäß Betriebshandbuch bestehen; keine Konformitätsbehauptung.
