# Kundenbetreuer-Unterschrift als Grafikvariable

Stand 13.10.2026: lokal geprüft; zum Nutzerupload im Projektordner bereitgestellt. Kein Upload und keine produktive Abnahme durch diesen Auftrag.

## Verwendung

`{mandant_aussendienst_unterschrift:120}` platziert ausschließlich die gespeicherte Unterschriftsgrafik im Angebotstext bzw. Angebots-PDF. Die Zahl ist die **Breite in Millimetern** (ausdrückliche Nutzerentscheidung); die Höhe ergibt sich proportional. Positive ganze Zahlen von 1 bis 1000 werden unterstützt. Die tatsächlich verfügbare Seitenbreite bleibt die Layoutgrenze. Doppelte Klammern und der historische Präfix `wenzel_` funktionieren ebenfalls.

Die vorhandene zentrale Variablenauswahl enthält „Kundenbetreuer – Unterschrift (Breite in mm)“. Die Variable wird wie Text an der gewünschten Stelle eingefügt; kein zusätzlicher Gruß, Kontakttext, Abstandshalter oder eigener Signaturblock. In HTML-Attributen, etwa einem Linkziel, ist sie nicht zulässig. Die neue Grafikvariable gilt für Angebotstexte/PDFs; die bestehende vollständige Kundenbetreuer-Signatur bleibt unverändert.

Es gilt dieselbe Kontaktzuordnung wie bei den vorhandenen Kundenbetreuervariablen: Ohne Kundenbetreuer wird der zugeordnete Innendienst verwendet. Hat der ausgewählte Kontakt keine Grafik, wird keine Grafik einer anderen Person eingesetzt. Die Variable ist dann leer. Ein sonst leerer Absatz bzw. eine sonst leere Vorlagenzeile einschließlich zugehörigem Zeilenumbruch entfällt. Andere Texte/Bilder derselben Zeile sowie Tabellenzellen und Nachbarzellen bleiben bestehen. Gespeicherte Vorlagen und vorhandene PDF-Archive werden nicht verändert.

## Umsetzung und lokale Nachweise

- Bestehende `OfferSignatureService`-Kontaktauflösung, zentrale Variablenauswahl und gemeinsame Leerzeilenbehandlung wiederverwendet. Eigene abgegrenzte Grafik-View mit proportionaler Millimeterbreite; bestehende Signaturhöhe/-Offsets betreffen weiterhin die bisherigen vollständigen Signaturen.
- Beide Angebots-PDF-Wege angebunden. Der mandantenbezogene Renderer verwendet ausschließlich erfasste, integritätsgeprüfte SVG-Bytes; keine Live-Datenbank-/Dateinachladung. Fremde Angebots-/Mandantenzuordnungen, fehlende erfasste Bildstände, falsche Hashes und externe SVG-Inhalte werden abgewiesen. Ein ausdrücklich als `null` erfasstes Bild bedeutet „keine Grafik“.
- Legacy-Pfad verwendet die bestehende autorisierte Kontaktauflösung und ausschließlich Dateien innerhalb `storage/contacts/`; SVG-Bereinigung und Größenbegrenzung. Keine neuen Endpunkte, Schreibrechte, Abhängigkeiten, externen URLs oder Betriebsfreigaben.
- Tests: verschiedene mm-Breiten, beide Klammerformen, Alias, Inline-Platzierung, leere Grafik, Absatz/BR/CRLF/Editor.js, Erhalt von Beschriftungen/Tabellen/Nachbarbildern, Kontaktfallback und unveränderte Vorlagen ohne neuen Platzhalter. Reiner Text-/SimplePdf-Ersatzpfad entfernt den Grafikplatzhalter ohne Leerzeile; er zeichnet wie bisher keine SVG-Unterschriften.
- Zwölf relevante PHP-Regressionen bestanden, darunter die neuen Grafik-/Snapshot-Prüfungen sowie bestehende Telefon-Leerzeilen-, Signatur-, Variablen-, Katalog-, Kontakt- und PDF-Listenprüfungen. PHP-Syntax der sieben Laufzeitdateien geprüft. mPDF mit synthetischer Grafik erzeugt und betroffene Seite visuell kontrolliert.
- Gemeinsamer Jodit-Editor und Variablendialog bei 1280 und 390 px: Auswahl, Suche, Einfügen, Dialoggrenzen und proportionale Grafik kontrolliert. Keine Seiten-, Formular-, Navigations- oder Rücksprungaktion geändert. Vollständige produktive Seiten bleiben bis zum Nutzerupload ungeprüft.
- Grafikrichtliniencheck: 468 bestehende Risikosignale; die neue Grafik-View fügt kein solches Signal hinzu. Keine pauschale Designkonformitätsaussage.
- Separater Bestandsfehler: `user_phone_variables_test.php:29` scheitert auch ohne diese Änderungen am fehlenden Newsletter-Alias `{user.phone}`. Die gezielte `phone_clear_line_test.php` einschließlich Mail-/Signatur-/Newsletter-Integration besteht. Kein Newsletter-Umbau in diesem Paket.

## Upload und Rückweg

Die sieben Laufzeitdateien samt SHA-256 stehen in `aussendienst-unterschrift-variable-upload.json`. Gemeinsam hochladen, einschließlich neuem Service und neuer View. Der Nutzer startet den Upload. Keine Migration, keine Einstellung und keine Assetaktualisierung erforderlich. Die vorhandenen JavaScript-/CSS-Dateien bleiben unverändert.

Betroffene bestehende Serverdateien wurden vor der Entwicklung und erneut vor Bereitstellung ausschließlich lesend verglichen. Parallele Änderungen im Projektordner bleiben erhalten. Die Uploadliste grenzt diesen Auftrag ab; „Upload Changed Files“ kann zusätzliche parallele Git-Änderungen übertragen.

Vor Upload diese Serverdateien sichern. Rückweg ausschließlich über die zusammengehörigen Dateien, unter Erhalt zwischenzeitlicher Änderungen; kein Datenbank-Restore. Vor Rücknahme neu eingefügte Grafikvariablen in Vorlagen entfernen, damit der alte Renderer keine unbekannten Platzhalter ausgibt.

Offen nach Nutzerupload: normale Neuladung der tatsächlichen Variablenauswahl auf Desktop/Mobil sowie PDF-Ausgabe mit vorhandener und fehlender Grafik an einem ausdrücklich autorisierten Testfall prüfen. Keine operativen Datensätze oder Versand-/Freigabeaktionen allein zu Testzwecken auslösen.

## Sicherheits- und NIS2-Bezug

Risikogerechte Maßnahmen im Umfang dieses Pakets: vorhandene Zugriffskontrolle/Mandantentrennung erhalten, lokale SVG-Quellen begrenzen und bereinigen, erfasste Bildintegrität prüfen, externe Bildzugriffe verhindern, keine Secrets in Artefakte übernehmen; isolierte synthetische Tests, Dateisicherung und kompatibler Rückweg. Keine organisatorische oder rechtliche Konformitätsaussage. Zuständigkeiten, Vorfallmeldung und Betrieb bleiben gemäß `07-sicherheit-und-notfall.md` beim Betrieb.

Grundlagen: [NIS2, insbesondere Art. 21](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de), [österreichisches NISG 2026](https://ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065). Am 13.10.2026 bestätigt die [offizielle Inkrafttretens-/Übergangsinformation](https://www.bundesamt-cybersicherheit.gv.at/faq/gesetzgebung.html) vollständiges Inkrafttreten am 01.10.2026 und Erfüllung der Maßnahmen ab diesem Zeitpunkt. Direkter RIS-Abruf im Arbeitspaket mit HTTP 503 fehlgeschlagen; die organisatorische Betroffenheit bleibt wie im Betriebshandbuch gesondert zu klären.
