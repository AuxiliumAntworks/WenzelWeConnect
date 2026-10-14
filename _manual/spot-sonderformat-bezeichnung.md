# Sonderformat: eigene Bezeichnung im Tagespreisangebot

Stand 13.10.2026: isoliert umgesetzt und lokal geprüft; zum Nutzerupload bereitgestellt. Kein Upload, keine produktive Abnahme.

Bei Stückgut-/LTL-Positionen mit Sonderformat erscheint direkt unter der Lademittelauswahl das optionale Textfeld „Eigene Bezeichnung“ (maximal 180 Zeichen). Der gespeicherte Name ersetzt im Angebots-PDF und in der Textausgabe „Sonderformat“. Leer bleibt die bisherige Bezeichnung. Katalogcode, Katalogbezeichnung, Abmessungen, Mengen und Preisberechnung bleiben erhalten. Das additive JSON-Feld heißt `loading_unit_custom_name`; keine Datenbankmigration, keine Katalogänderung.

Vorbereitung in `/private/tmp/weconnect-spot-custom-name-20261013`. Produktive Referenzseite Angebot 532/Baustein 9680 ausschließlich gelesen. Alle fünf Laufzeitdateien vor Beginn und unmittelbar vor Bereitstellung erneut per SFTP gelesen und mit dem Projektstand identisch vorgefunden. Keine produktiven Formulare gespeichert, PDFs archiviert, Freigaben oder Nachrichten ausgelöst.

## Upload

Nur die fünf Laufzeitdateien aus `spot-sonderformat-bezeichnung-upload.json` in angegebener Reihenfolge hochladen: Service zuerst, danach Renderer und JavaScript, Positionsview und abschließend Hauptview. Vorher aktuellen Serverstand sichern. Tests, Prüf-PDFs und Dokumentation benötigen keinen Webserver-Upload. Bestehende Leistungsmerkmale-Fassung ist in Service/Renderer erhalten; dieses Paket ist für diese beiden Dateien neuer als das frühere Leistungsmerkmale-Paket.

Die Hauptview versieht das JavaScript mit dessen Inhalts-Hash. Nach Upload normal neu laden und im Zielsystem prüfen: Sonderformat auswählen, Name speichern/erneut öffnen, PDF erstellen. Für einen produktiven Schreibtest nur einen ausdrücklich autorisierten Testfall verwenden. Bestehende offene Formulare bleiben technisch speicherbar. Dieses Paket ergänzt keine Konfliktauflösung für parallele Bearbeitung derselben Position; vorhandene Bearbeitungsschutzregeln gelten weiter.

Kein Datenbank-Restore als Rückweg. Vor Nutzung kann das gesicherte zusammengehörige Dateipaket zurückgespielt werden. Sobald eigene Namen gespeichert wurden, ist bei einem Rückbau der additive Parser zu erhalten bzw. ein kompatibler Korrekturstand einzusetzen: die frühere Normalisierung kennt das neue Feld nicht und könnte es beim nächsten Speichern verwerfen. Historische PDF-Dateien werden nicht geändert.

## Prüfungen und Layout

Vor Umsetzung die Formular-/PDF-Regeln in `_docs/grafik-und-designregeln.md` berücksichtigt. Bestehendes `uk-input`-/Label-Muster innerhalb der responsiven Lademitteltabelle, keine neue CSS-Datei. Rücksprung weiterhin über `page_back_action()` im gemeinsamen Seitenkopf. Preis-/Tarifspalte bleibt gemäß `pdf.table.numeric` rechtsbündig. Nur bei eigenen Namen mit Einzelpreisspalte erhält „Anzahl“ einen Prozentpunkt aus der Lademittelspalte, damit lange Namen die Überschrift nicht auseinanderziehen.

- PHP-Syntax und JavaScript-Syntax bestanden.
- Neuer Parser-/Renderer-Test: eigene Namen je Position, JSON-Rundlauf, leere/ungültige Werte, Unicode, 180-Zeichen-Grenze, Standardlademittel, abweichender Sonderformat-Katalogcode, HTML-Escaping, Maße, Preis und Textausgabe.
- Neuer Integrationstest: tatsächlicher `OfferBlockEditSaveService`, isoliertes SQLite, gespeicherten Baustein über `OfferBlockDataService` wieder eingelesen, PDF-Ausgabe kontrolliert; Name setzen, löschen, erneut setzen. Die unabhängige Firmenrichtlinie ist im Test gestubbt. Bestehende MySQL-Indexnachrüstung meldet im SQLite-Harness eine abgefangene Syntaxwarnung; die fachlichen Speicherprüfungen bestehen. Keine MariaDB-/Berechtigungs-Endabnahme aus diesem Test abgeleitet.
- Bestehende Service-, PDF-Abmessungs-, Palettentausch-, Duplikat- und Leistungsmerkmale-Regressionen bestanden (192 Merkmalskombinationen plus Relationsgrenzen).
- Echter Browser mit synthetischer vollständiger Bausteinview: Desktop und 390-px-Mobilansicht visuell vor/nach geprüft. Bei 390 px Dokumentbreite 375 px, kein horizontaler Überlauf. Feld nur bei Sonderformat aktiv/sichtbar; Wechsel Europalette/Sonderformat, lange/leere Namen, Positionsanlage, Entfernen der letzten Position, Relation duplizieren, lokaler POST und erneutes Laden geprüft. Lokaler UI-Rundlauf nutzt den realen Parser, die Datenbankprüfung erfolgt separat im Integrationstest.
- Zwei A4-PDF-Seiten mit/ohne Einzelpreis visuell gerendert und geprüft: eigener Name, Fallback, Sonderzeichen und langer Name; Maße, rechtsbündige Preise und einmalige Leistungsmerkmale unter sämtlichen Positionen erhalten. Vorher-PDF zum Vergleich beigefügt.

## Sicherheit / NIS2 im betroffenen Umfang

Risiko ist die Verarbeitung eines freien, gespeicherten Textes: serverseitige Typ-/Längenbegrenzung, einzeilige Normalisierung und bestehendes HTML-Escaping; Nachweise im Regressionstest. Keine neuen Zugriffswege, Berechtigungen, Abhängigkeiten, externen Dienste oder Secrets. Bestehende Authentifizierung, Mandantentrennung und CSRF bleiben unverändert. Organisatorische NIS2-Pflichten und rechtliche Betroffenheit werden durch diese Änderung nicht neu bewertet; keine Konformitätsbehauptung. Betriebsregeln siehe `_manual/07-sicherheit-und-notfall.md`.

Offen: Nutzerupload und Prüfung des tatsächlich ausgelieferten Formulars samt normal geladener Asset-Version und Angebots-PDF. Bis dahin ausschließlich lokal geprüft/bereitgestellt.
