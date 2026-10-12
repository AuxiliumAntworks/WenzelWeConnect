# Lademittel-Legende im Angebots-PDF

Stand: 09.10.2026. Lokal geprüft; Bereitstellung zum Nutzerupload. Upload und produktive Abnahme offen.

## Ursache und Korrektur

Angebot 658 / Frachtbaustein 9021 ausschließlich lesend im Zielsystem verglichen: Baustein `EUP = Europalette`, frisch geöffnetes PDF auf Seite 2 `EUR_120x80 = Europalette`. Der gemeinsame PDF-Renderer verwendete den internen gespeicherten Code statt der bereits aufgelösten Kurzbezeichnung.

Die Legende verwendet jetzt je Matrix die vorbereitete Kurzbezeichnung aus dem Tabellenkopf. Sie enthält wie im Baustein Kurzbezeichnung und Lademittelname; Abmessungen stehen weiterhin in den angebotsspezifischen Grunddaten oberhalb der Tabelle. Feste Mengenüberschriften (Lademeter, Gewicht, Sendung, Paletten) ersetzen keinen Lademittelcode. Leere oder identische Kurz-/Langbezeichnungen erzeugen keine redundante Legende.

Bestehende gemeinsame View `offers/freight/matrix-pdf` und deren `pdf.table`-/`pdf.note`-Darstellung erhalten; keine CSS-/JS-/Formular-/Navigationsänderung. Kopf-Rücksprung des unveränderten produktiven Frachtformulars lesend bestätigt; kein zusätzlicher Rücksprung im PDF. Keine Daten- oder Snapshotänderung, keine Neubearbeitung archivierter PDFs, keine Änderung von Versand, Berechtigungen oder Freigaben.

## Nachweise und Grenzen

- Nicht synchronisierte Arbeitskopie; SQLite-Testdaten im Speicher. Betroffene Ausgangsdateien vor Umsetzung und erneut vor Bereitstellung lesend per SFTP mit dem Server abgeglichen.
- Neue Regression reproduziert den tatsächlichen internen Code EUR_120x80 bei Kurzbezeichnung EUP und scheitert am ursprünglichen Renderer. Mit Korrektur bestanden: Parität zur Legendenberechnung des Bausteins, angebotseigene Maße, getrennte Gruppen, unveränderliche vorbereitete Beschriftungen, feste Überschriften, fehlende/identische Namen und HTML-Escaping.
- Acht bestehende Regressionen bestanden: Fracht-PDF-Renderer, Dimensionsquelle, Datenservice, Mandantenmatrizen, Mandantenbeschriftungen, vollständige Legacy-/Mandanten-HTML-Parität, WP-Native-PDF und WP-Ablösung. Native SimplePdf-Ausgabe bleibt unverändert; sie besitzt bisher keine automatische Lademittel-Legende. Vorbestehende PHP-8.5-Nullable-Deprecation in SimplePdf, kein neuer Laufzeitfehler.
- Vollständiges synthetisches PDF vor/nach Änderung erzeugt, betroffene A4-Seite gerendert und visuell verglichen, zusätzlich 390-px-Vorschau geprüft. Tabelle, Preise, Metadaten und Positionen erhalten; nur Legendentext geändert. PDF ist ein festes A4-Dokument, keine responsive Webansicht. Keine Weboberfläche geändert.
- PHP-Syntax und Grafikscanner ausgeführt. Der Scanner meldet vorbestehende globale Risikomuster, keine Änderung an Styles oder der Matrix-View durch dieses Paket.
- Keine produktiven Datenänderungen, Versand- oder Freigabetests. Korrigierte produktive Ausgabe kann erst nach Nutzerupload abgenommen werden.

## Upload, Rückweg und offener Abschluss

Einzige hochzuladende Laufzeitdatei: `app/Views/OfferFreightPdfRenderer.php`. Prüfsumme in `fracht-pdf-lademittel-legende-upload.json`. Test und Dokumentation bleiben im Projektordner; sie sind keine Laufzeitabhängigkeiten.

Keine Migration, Aktivierung oder Asset-Versionierung erforderlich. Vor Upload die Serverdatei sichern. Rückweg: ausschließlich diese Datei wiederherstellen, keine Datenbank zurückspielen.

Offen: Nutzerupload; danach frisch geöffnetes Angebots-PDF lesend prüfen, insbesondere `EUP = Europalette` unter der Frachttabelle. Erst nach dieser Prüfung Status auf produktiv abgenommen setzen.
