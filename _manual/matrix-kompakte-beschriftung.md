# Kompakte Matrixbeschriftung und ausgerichtete PDF-Köpfe

Stand 13.10.2026: lokal geprüft und im Projektordner zum Nutzerupload bereitgestellt. Kein Serverupload; produktive Abnahme offen.

## Verhalten

System: „Ab“ und „Bis“ ersetzen die sichtbaren Checkboxtexte mit „Menge“. Bestehende `wc-check`, `w-matrix-row-from` und `w-actions` erhalten. Am geprüften Desktop passen beide nebeneinander; Zeilenhöhe 78 statt 130 px. Schmale generische Bestandsmatrizen behalten bei 390 px die vertikale Checkboxanordnung und 130 px Zeilenhöhe. Mobile Paketkarten bleiben erhalten. Kein neues CSS/JavaScript, Klickhöhen weiter 44 px. Tastatur, gegenseitige Abwahl, Formulardaten und Speicherverhalten unverändert.

Rückholer heißt nur im System **RH**: Überschrift, mobile Tarifbezeichnung, Vorschau und Zonenpreisauswahl. Vollständige Bezeichnung bleibt in Tooltip und Preisfeld-ARIA-Label. Gewichte und gespeicherte Namen bleiben erhalten.

PDF: bei Gewichtsspalten durchgängig „Zone bis“, darunter das Gewicht. Ist ein Rückholer vorhanden, steht darüber eine gemeinsame zusätzliche Kopfzeile, nur in dessen Spalte mit „Rückholer“, sonst leer. Kein Trennpunkt. Alle Tarife rechtsbündig (`pdf.table.numeric`), die erste Spaltenbeschriftung auf Höhe der Gewichte. Ohne Rückholer keine zusätzliche Leerzeile. Beide Engines verwenden `FreightMatrixPdfHeaders`. Paket-Ländertabellen und bereits vorhandene ausschließlich passende kg-Gewichtsüberschriften werden erfasst; Orts-/gewöhnliche Zonenmatrizen unverändert. Keine Umschreibung von Daten, Preisen, historischen Ständen oder archivierten PDFs.

## Upload und Rückweg

Sechs PHP-Dateien gemäß `matrix-kompakte-beschriftung-upload.json`. Neuen PDF-Helfer zuerst, anschließend die fünf bisherigen Dateien vollständig übertragen. Vorher sichern. Keine Migration, Aktivierung oder Assetänderung. Vorherige Länder-/Inselhinweis-/Ab-Bis-Anpassungen bleiben enthalten; neue Prüfsummen ersetzen ältere Listen für die gemeinsamen Dateien.

Die gleichzeitig bereitgestellte Erweiterung für Fracht-Einleitungs-/Abschlusstexte wurde in der gemeinsamen `freight.php` konfliktfrei erhalten. Sie bleibt ein eigenes Arbeitspaket mit eigenen Abhängigkeiten; hier keine weitere Aktivierung. Ihre bedingte Einbindung ist ohne deren vorbereitete Daten inaktiv. Dieser Upload darf die zusammengeführte View nicht wieder durch einen älteren Paketstand ersetzen.

Nach normalem Neuladen Systembeschriftungen und Rücksprung sowie neu erzeugte PDF-Köpfe einschließlich Folgeseiten im Zielsystem prüfen. Keine operativen Datensätze für Schreibtests ändern. Rückweg: die fünf gesicherten bisherigen Dateien gemeinsam wiederherstellen; ungenutzter Helfer kann bleiben. Parallele Text-Erweiterung dabei erhalten, nötigenfalls gezielt die Beschriftungsänderungen zurücknehmen. Kein Datenbank-Restore.

## Nachweise und Grenzen

- Fünf bestehende Runtime-Dateien vor Umsetzung ausschließlich lesend gegen Server geprüft; identisch. Isoliert gearbeitet. Spätere parallele Ergänzung der Fracht-View erkannt, konfliktfrei übernommen und Desktop/Mobil erneut geprüft. Vor Übergabe erneuter lesender Serververgleich und lokale Hashkontrolle.
- Browser 1440/390 px: echte View mit synthetischen Daten, Vorher/Nachher, 34 Länder, 263 unveränderte Preise, komplette Tabelle/letzte Spalte, RH, Tooltip/ARIA und einmaliger `page_back_action()` im gemeinsamen Kopf. Checkbox-Regression mit leer/ausgewählt, Tastatur, gegenseitiger Abwahl, langen Bezeichnungen, Payload/erneuter Anzeige und Skripthash bestanden.
- PDF-Muster gemäß `_docs/grafik-und-designregeln.md`, „Seitenstruktur“, „PDF- und Grafikregeln“, „Tabellen und Seitenumbrüche“. mPDF mit vorhandenen gemeinsamen Styles und Standardschriften/-abständen auf zwei A4-Seiten sowie native Paketmatrix auf einer Seite gerendert und vollständig angesehen. PDF-Koordinaten bestätigen je Seite acht gleiche „Zone bis“-Höhen und acht gleiche Gewichtshöhen; Rückholer darüber. Folgeseiten wiederholen den ausgerichteten Kopf.
- Neue Kopfzeilenprüfung und tatsächlicher nativer Angebotsbaustein geprüft. Der globale native Rückfall verwendet denselben Helfer, wurde nicht separat als vollständiger Angebotsfall ausgelöst. Bestehende Matrixrenderer-, Mandanten-PDF-, Preis-/Linksausrichtungs-, WP- und Ab/Bis-Speicher-/Rollbacktests bestanden. Syntax der sechs Runtime-Dateien geprüft. Bestehende PHP-8.5-Deprecation in SimplePdf unverändert.
- Grafikcheck weiterhin 468 Bestandshinweise. Keine globale Designkorrektur. Schmale generische Bestandsmatrix scrollt weiterhin horizontal; Checkboxen dort weiterhin gestapelt. Synthetische Browser-/PDF-Hüllen ersetzen keine angemeldete produktive Abnahme. Keine erneute Rollen-, Versand-, Freigabe-, Kundenlink- oder Archivabnahme.

## Sicherheit / NIS2

Nur Darstellung: escaped Ausgabe, exakt begrenzte Erkennung der Gewichtsüberschriften, keine neuen Schreibpfade, Datenbankabfragen, Rechte, Abhängigkeiten, Secrets, externen Runtime-URLs oder Jobs. Preise, Zugriffsschutz, Mandantentrennung, Geräteprüfung, CSRF und Protokollierung bleiben in ihren vorhandenen Wegen. Am selben Tag geprüfte amtliche Grundlagen und rechtliche Grenzen siehe `matrix-paketpreise-variable-laender.md`; betriebliche Zuständigkeiten und Vorfallprozesse bleiben gemäß `07-sicherheit-und-notfall.md`. Keine NIS2-Konformitätsbehauptung.
