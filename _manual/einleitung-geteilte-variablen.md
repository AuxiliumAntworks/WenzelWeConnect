# Einleitung: durch Schriftformatierung geteilte Variablen – 15.10.2026

Status: lokal geprüft und im Projektordner zum Nutzerupload bereitgestellt. Kein Upload, keine produktive Änderung und keine produktive Abnahme der Korrektur durch den Agenten.

## Befund und Korrektur

Das bereits geöffnete Angebots-PDF zeigte den Innendienstnamen korrekt, Funktion und E-Mail dagegen als Platzhalter. Eine SSH-Abfrage ausschließlich in einer `START TRANSACTION READ ONLY`-Transaktion bestätigte im Einleitungsbaustein den gespeicherten Inhalt `<small>{mandan</small><small>t_innendienst_funktion}</small>` beziehungsweise `<small>{mandant_inne</small><small>ndienst_email}</small>`. Die Angaben selbst waren im vorhandenen Kontaktblock sichtbar. Fünf relevante ausgelieferte PHP-Dateien waren vor Umsetzung und vor Bereitstellung bytegleich zur lokalen Ausgangsbasis.

`EditorVariableTokenService` verbindet ausschließlich identische, direkt benachbarte, attributfreie Formatierungsabschnitte innerhalb eines syntaktisch gültigen Variablennamens. Die bestehende äußere Formatierung bleibt erhalten. Unterstützt werden small, strong, b, em, i, u, s und strike sowie einfache/doppelte geschweifte Klammern. Unterschiedliche Formatierungen, Attribute, Leerzeichen, Zeilen-/Absatzumbrüche und Kommentare werden nicht zusammengezogen. Die Anbindung erfolgt bei Editor.js-Texten vor der vorhandenen Wertersetzung im bestehenden Angebotspfad und im eingefrorenen Mandanten-PDF-Pfad.

Gespeicherter Text, Angebotsdaten und historische PDFs werden nicht umgeschrieben. Keine neuen Variablen, Kontakt-Fallbacks, Rechte oder Layoutentscheidungen. Bestehendes `pdf.text.small` bleibt maßgeblich; die Grafikregel wurde geprüft. Keine Webansicht, Navigation, Formularfelder, Rücksprungaktion, CSS oder JavaScript geändert. Deshalb keine Desktop-/Mobil-Formularabnahme oder Asset-Versionierung erforderlich. Die gemeinsame Textkorrektur ist kein vorlagenspezifischer Layoutumbau.

## Upload und Rückweg

Genauer Umfang und SHA-256: [einleitung-geteilte-variablen-upload.json](einleitung-geteilte-variablen-upload.json).

1. Aktuelle Serverfassungen der zwei bestehenden Dateien sichern und spätere Änderungen gegen das Manifest abgleichen.
2. Zuerst `app/Services/EditorVariableTokenService.php` hochladen; danach `app/Services/OfferTextVariableService.php` und `app/Tenancy/TenantOfferPdfText.php`. Die neue Hilfsklasse muss vor ihren Aufrufern vorhanden sein.
3. Keine Migration, Datenkorrektur, neue Einstellung, Abmeldung oder Wartungsphase nötig. Vorhandene gespeicherte Editorinhalte funktionieren bei künftiger regulärer Ausgabe ohne erneutes Speichern.
4. Rückweg: nur die beiden Aufrufer auf ihre gesicherten kompatiblen Fassungen zurückführen. Die ungenutzte Hilfsklasse kann verbleiben. Keine Datenbankrücksicherung.

Der Nutzer startet den Upload selbst. Tests, Handbuch und synthetische Prüfnachweise gehören nicht zum Web-Upload. Offener Abschluss: Serverstand nach Nutzerupload sowie die nächste regulär erzeugte Jahresofferte lesend auf ausgegebene Funktion/E-Mail prüfen. Keine operative PDF-Neuerzeugung, Freigabe, Versandaktion, Kundenlinkänderung oder Speicherung wurde zur Prüfung ausgelöst.

## Prüfungen

- Fehler vor Änderung im echten `OfferContentRenderer::htmlForPdf()` mit dem geteilten Kleinschriftmuster reproduziert.
- 29 Grenzfälle für einfache/doppelte Klammern, wiederholte identische Formatierung, unveränderten übrigen Text, Attribute, Kommentare, unterschiedliche Stile und Umbrüche.
- Bestehender HTML-PDF-Weg und Klartext für den nativen Fallback ergeben exakt dieselbe Ausgabe wie intakte Variablen.
- Eingefrorener Mandantenpfad: gleicher Text und Kleinschrift, Escaping, Zurückweisung fremder Kontakte, keine Live-Datenbankabfragen; bestehende Kontakt-/Signaturprüfungen mit zwei Mandanten und fehlenden/fremden Bezügen erfolgreich.
- Echte Jahres- und Tagespreis-PDFs gegen intakte Variablennamen: alle fünf Seiten pixelgleich. Jahres-Einleitungsseite und Tages-Deckblatt visuell als PNG geprüft; Funktion und E-Mail vorhanden, keine ungelösten Variablen. Die separate Testausgabe ist keine produktive Abnahme.
- Bestehende Regressionen für Funktionsvariablen, Mobil-/Telefonfallback, Editorlinks, Textersetzung und Rendercache erfolgreich. Syntax der drei Runtime-Dateien und Klassenimportprüfung erfolgreich.

Nachweise: `_docs/pruefnachweise/einleitung-geteilte-variablen/`. Isolierte Arbeitskopie: `/private/tmp/weconnect-intro-variables-20261015/work/`, ohne produktive `.env` oder SFTP-Konfiguration. Datenbanktests ausschließlich mit synthetischen lokalen SQLite-Daten.

## Sicherheit und Betrieb

Im betroffenen Umfang: begrenzte Textnormalisierung, bestehendes Escaping und Kontakt-/Mandantenprüfungen erhalten, keine neuen externen Zugriffe, Abhängigkeiten, Secrets oder Berechtigungen. Tests decken Attribut-/Markupgrenzen und fremde Kontaktbezüge ab. Nur Lesezugriffe auf den Produktivstand; datenerhaltender Rückweg ohne Schemaänderung.

NIS2-Rechtsprüfung 15.10.2026: [Richtlinie (EU) 2022/2555](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de) als Projektgrundlage; erneuter Direktabruf durch Bot-Prüfung blockiert. Die [konsolidierte österreichische Fassung NISG 2026](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065) wurde abgerufen. §§ 24–28 regeln den Anwendungsbereich, § 32 Risikomanagement, § 51 gestaffeltes Inkrafttreten und Übergänge (insbesondere neun Monate nach Kundmachung mit nächstfolgendem Monatsersten). Keine neue betreiberbezogene rechtliche Einstufung durch dieses reine Fehlerkorrekturpaket; organisatorische Anwendbarkeit und konkrete Fristen bleiben betrieblich gemäß [Sicherheits-/Notfallhandbuch](07-sicherheit-und-notfall.md) zu prüfen. Backup-, Incident- und Meldeverantwortung bleiben beim Betrieb. Kein NIS2-Konformitätsnachweis behauptet.
