# Telefonvariablen: leere Zeile entfernen

Stand 06.10.2026: lokal geprüft und im normalen Projektordner bereitgestellt. Noch kein Upload dieses Pakets und keine produktive Abnahme. Der Nutzer führt den Upload aus.

## Verwendung

- `{user.phone.cl}` und `{user.mobile.cl}` lösen dieselben Werte wie `{user.phone}` und `{user.mobile}` auf. Auch doppelte geschweifte Klammern werden unterstützt.
- Ist der aufgelöste Wert leer oder besteht nur aus Leerraum, entfällt die ganze zugehörige Textzeile einschließlich Beschriftung. Ohne `.cl` bleibt das bisherige Verhalten erhalten.
- In reinem Text zählt der Zeilenumbruch; in HTML zählen Absatz-/Blockgrenzen und `<br>`. Automatischer visueller Umbruch durch eine schmale Anzeige definiert keine zusätzliche Vorlagenzeile.
- Nutzerentscheid: In Tabellen nur die Textzeile innerhalb der betroffenen Zelle entfernen. Zelle, Tabellenzeile, Nachbarzellen und ein separat in einer anderen Zelle stehendes „Telefon:“ bleiben erhalten.
- Nutzerentscheid: Im Angebotstext bleibt der bestehende Mobil-Ersatz für `user.phone` erhalten. Ist Mobil vorhanden, bleibt die Zeile mit `{user.phone.cl}` daher stehen. Andere Kontexte erhalten ihre bisherige Benutzer-/Absenderzuordnung.
- Beide Varianten sind in der bestehenden gemeinsamen Variablenauswahl enthalten. Gespeicherte Vorlagen werden nicht automatisch verändert.

Beispiel:

```text
Telefon: {user.phone.cl}
Mobil: {user.mobile.cl}
E-Mail: {user.email}
```

Bei leerer Mobilnummer entfällt die gesamte zweite Zeile. Stehen mehrere Angaben in derselben Zeile, entfernt eine leere `.cl`-Variable diese ganze Zeile.

## Umsetzung und Prüfung

Gemeinsamer PHP-Dienst vor der bisherigen Ersetzung/Maskierung; entsprechende Browserlogik für persönliche Signaturen und Newsletter. Klar abgegrenzte Integration in Angebots-/PDF-Texte, Mailvorlagen, Betreffauflösung und Newsletter. Die Ausschreibungs-Abgabemail erhält zusätzlich die kanonischen Telefonnummern ihres bereits bestimmten Benutzers. Keine Änderung an Rechten, Versandbedingungen, Kontaktauswahl oder Datenbankschema.

Vorhandene Jodit-Editoren und gemeinsame Variablenauswahl weiterverwendet; kein Layoutumbau. Neue JavaScript-Datei und aktualisierte Newsletter-Datei werden über Inhalts-Hashes geladen, einschließlich wiederverwendbarer Newslettervorlagen und weiterer Einbindestellen.

Lokal mit synthetischen Daten geprüft:

- Klartext einschließlich CRLF, HTML-Absätze/BR/Inline-Auszeichnung, leere und befüllte Werte, doppelte Klammern, Tabellenzellen und Editor.js-Absätze/Listen/Tabellen; PHP-/Browservergleich.
- Persönliche Signatur einschließlich Speichern/erneutem Laden, Mailtexte, Newsletter und kanonische/alte Variablen; Ausschreibungs-Abgabemail.
- Bestehende Angebotsauflösung sowie erfasste PDF-Textausgabe, Mobil-Ersatz und Ausgabe ohne nachträgliche Datenbankzugriffe.
- Isolierte MariaDB: Angebotsmail-Vorbereitung in PDF-/Link-/internem Versandmodus, leere Mobilzeile und unveränderte Rechte-/Mandantengrenzen. Zusätzlich 39 vollständige Standardmails und 27 bearbeitete Mails bytegleich zur Bestandsreferenz ohne `.cl`; ausschließlich In-Memory-Testtransport, kein echtes Mail.
- Browser bei 1280 und 390 Pixeln: bestehende Variableneinfügung, `.cl`-Auswahl, persönliche/zentrale Signaturvorschau, Newsletterkampagne und Newslettervorlage. Screenshots von Auswahl, Editor und Vorschauen visuell geprüft. Die bekannte mobile Bestandsabweichung der Signatureinstellungen bleibt unverändert, siehe vorherige Telefonvariablen-Übergabe.
- PHP-/JavaScript-Syntax aller 26 Laufzeitdateien, Katalog-/Mail-/Signatur-/Angebotsregressionen. Design-System-Audit bestanden; Grafikcheck ohne zusätzliche Warnungen gegenüber dem Ausgangsstand.

Der letzte lesende Serverabgleich stimmt für alle bestehenden Paketdateien mit der Ausgangsbasis überein. Die parallel entstandene Verarbeitung bearbeiteter Angebotsmails wurde in der gemeinsamen Datei erhalten und mitgeprüft.

## Upload und Rückweg

Die **26 Laufzeitdateien** stehen an ihren vorgesehenen Pfaden im Projektordner. Exakter Umfang und SHA-256-Prüfsummen: `user-telefonvariablen-clear-line-upload.json`. Tests und Dokumentation gehören zur Übergabe, müssen für den Betrieb nicht auf den Webserver hochgeladen werden.

Das abgegrenzte Laufzeitpaket gemeinsam hochladen; insbesondere `app/Services/PhoneClearLineService.php` und `public/assets/admin/phone-clear-line.js` mitliefern. Keine Migration, keine neue Betriebsfreigabe und keine Vorlagenmigration erforderlich. Bestehende technische Freigaben unverändert lassen. Allgemeine Upload-Aktionen können weitere parallele Änderungen enthalten; das Manifest grenzt nur diesen Auftrag ab.

Vor Upload die betroffenen Serverdateien sichern. Bei Rücknahme das zusammengehörige Dateipaket wiederherstellen und zwischenzeitliche parallele Änderungen erhalten; kein Datenbank-Restore. Bereits vom Nutzer eingefügte `.cl`-Vorlagen vor einer Rücknahme wieder auf Basisvariablen umstellen, damit alte Renderer keine unbekannten Platzhalter ausgeben.

## Offene Abnahme

1. Nutzer lädt das abgegrenzte Paket hoch.
2. Danach normale Neuladung im Zielsystem: versionierte Assets, Variablenauswahl und Vorschau mit befüllter/leerer Nummer sowie Tabelle prüfen. Desktop und Mobil kontrollieren.
3. Tatsächlich ausgelieferte Angebots-/Mailausgabe lesend beziehungsweise an einem ausdrücklich autorisierten Testfall abnehmen. Keine operativen Angebote als Wegwerftest ändern und keine ungefragten Nachrichten versenden.

Lokale Nachweise ersetzen diese produktive Abnahme nicht. An Angebotsaktivierungen oder produktiven Datensätzen wurde für diesen Auftrag nichts geändert.
