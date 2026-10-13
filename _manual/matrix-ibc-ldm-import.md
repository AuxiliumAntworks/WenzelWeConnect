# IBC-Matrix mit Lademeterstaffeln

Stand 12.10.2026: isoliert umgesetzt und lokal geprüft; Bereitstellung im Projektordner für Nutzerupload. Kein Upload, keine produktiven Schreibtests; Zielsystemabnahme offen.

## Vorlage und Bedienung

Die [Tabulatorvorlage](matrix-ibc-ldm-vorlage.txt) vollständig in das bestehende Excel-/CSV-Importfeld einfügen oder als Datei auswählen:

| IBC | Zone 1 | Zone 2 |
| --- | ---: | ---: |
| max. 120x100x100cm | PLZ 3151 | PLZ 5280 |
| 6,0 ldm | 515,68 € | 609,18 € |
| 13,6 ldm | 650,52 € | 764,19 € |

Die vorhandene Preisbasis-Auswahl bleibt maßgeblich: „Palettenpreise“ (FP) übernimmt die vier Beträge unverändert; „Sendungspreise“ (VP) teilt durch die tatsächlichen 6 bzw. 13,6 LDM und rundet wie bisher auf Cent (85,95 / 101,53 sowie 47,83 / 56,19). Keine automatische Entscheidung über die fachliche Preisbasis. IBC, Land und Abmessungen weiterhin im bestehenden Matrix-/Angebotskontext wählen. Die Titelangaben überschreiben keine Stammdaten. Insbesondere wird die maximale Höhe 100 cm nicht automatisch übernommen.

Absendeort und bestehende Zonenmodelloption wie gewohnt verwenden. Die PLZ sind exakte Einzelwerte, keine Präfixbereiche. Die gespeicherten Staffelbeschriftungen lauten gemäß bestehender Normalisierung „6 LDM“ und „13,6 LDM“. Bereits geöffnete Altformulare ohne Preisbasis-Auswahl behalten ihren alten Vertrag; für diese Vorlage das aktuelle Formular mit ausdrücklicher Auswahl verwenden.

## Änderung

Die PLZ-Zeile wurde im ursprünglichen Parser korrekt erkannt, anschließend aber von der Inline-LDM-Validierung als ungültige Staffel zurückgewiesen: „Zeile 2: Erwartet wird eine Lademeterangabe wie ‚0,5 LDM‘.“ Der Importauswahl-Service akzeptiert nun eine maximale dreidimensionale cm-Angabe ausschließlich innerhalb des bereits erkannten, zusammenhängenden PLZ-Kopfs. Schreibweisen mit x/×, Abständen und Dezimalmaßen sind zulässig. Eine solche Zeile innerhalb der Preisdaten bleibt ungültig.

Eine beschädigte erste Preiszeile darf von der allgemeinen PLZ-Heuristik nicht unbemerkt verschluckt werden. Die ergänzte Prüfung weist diesen Fall zurück. Bisher erlaubte leere Preiszellen bleiben erlaubt; keine neue Vollständigkeitspflicht. Keine neue Route, Abhängigkeit, Migration, globale Funktion, Controller-, View-, Asset- oder Rechteänderung.

## Nachweise

- Ausgangsfehler mit Originalvorlage reproduziert; acht relevante Produktivdateien vor Umsetzung und unmittelbar vor Bereitstellung ausschließlich lesend per SFTP abgeglichen, identisch zur lokalen Ausgangsbasis.
- `tests/freight_matrix_ibc_ldm_import_test.php`: alle vier Preise, beide Preisbasen, zwei LDM-Werte, beide exakten PLZ, wiederholte Auswertung, Quellzeilen, Tabulator/Semikolon/quotierte Zellen, BOM/CRLF, Windows-1252, geschützte Leerzeichen, ×, Dezimalpunkt und Lademeter-Langform. Fehlerhafte Mengen, Einheiten, Preise, doppelte Zonen und eingeschobene Maßzeilen zurückgewiesen; bestehende leere Preiszellen erhalten.
- `tests/freight_matrix_ibc_ldm_storage_test.php`: echte isolierte lokale MariaDB über Unix-Socket, Netzwerk aus, Event-Scheduler aus. Synthetische temporäre Datenbank nach Prüfung gelöscht. Speichern/Neuladen, Wiederholen/Aktualisieren/Ersetzen, unveränderte Preise und Beschriftungen, exakte PLZ, Modellwiederverwendung, ungültiger Import ohne Datenänderung und fremde Matrix geprüft.
- `tests/offer_freight_ibc_ldm_import_test.php`: tatsächlicher Angebots-Speicherservice mit synthetischen Requests, beide Preisbasen, vier Preise, LDM-Bezeichnungen, Snapshots, wiederholter Import und unveränderte andere Angebote/Bausteine.
- Bestehende FP/VP-Angebotsregression mit 36 Preisen bestanden (nur temporäre Testkopie auf laufenden isolierten Socket angepasst). Parserregressionen für Importauswahl, Inline-LDM, LDM, EWP-Textzonen, Gewichts-/Länderpaketmatrix, Formatservice, Zonenblock, Euro-/Einzelpaletten und Monolithauslagerung bestanden. PHP-Syntax des Pakets und Klassenimporte bestanden.
- `tests/freight_matrix_ibc_ldm_browser_test.js`: unveränderte echte Views in synthetischer Seitenhülle bei 1440/390 px; Pflichtauswahl, langer Standortname, fluchtende Feldkanten, mobile Einspaltigkeit, beide Preisbasen, vier Vorschaupreise, unveränderte Quelldaten im Bestätigungsformular, Bestätigen, Dateiimport, Fehlerzustand und Erreichbarkeit letzter Zone. Keine JavaScript-Fehler. Browser-POST simuliert HTTP-Koordination; Datenpersistenz separat wie oben geprüft.
- Gesamte Desktop-/Mobilvorschau und mobile Formularfläche visuell angesehen; gemeinsames `page_back_action()` im Kopf erhalten. Bestehende `wc-form-grid`-/`wc-field`- und `w-matrix-table`-Muster genutzt. Keine Änderung an Darstellung oder Assets. Bildnachweise unter `_docs/pruefnachweise/matrix-ibc-ldm/`.

Bestehende Grenzen bleiben sichtbar: Vorschau verwendet allgemeine Palettenbeschriftungen, interne Zeilennummern und auf Mobil einen horizontalen Tabellen-Scrollbereich. PLZ stehen nicht einzeln in der Vorschautabelle, bleiben aber in Quelle und gespeicherten Zonen erhalten. Dies ist kein Auftrag zur Neugestaltung der Vorschau. Keine allgemeine Designkonformitäts- oder produktive Rollenabnahme behauptet.

## Upload und Rückweg

Genau eine Laufzeitdatei sichern und hochladen: `app/Services/FreightMatrixImportSelection.php`, siehe [Manifest mit Ausgangs- und Zielhash](matrix-ibc-ldm-import-upload.json). Vorhandene parallele Erweiterungen dieser Datei bleiben enthalten. Nur dieses abgegrenzte Paket übertragen; kein allgemeiner Projektupload. Tests, Dokumentation und Screenshots benötigen keinen Runtime-Upload.

Keine Migration, Einstellung oder Aktivierung. Keine geänderten Assets, daher kein neuer Cache-Schlüssel. Nutzer startet Upload selbst. Vorher Serverdatei sichern und zwischenzeitliche Änderungen abgleichen. Rückweg: unmittelbar vorher gesicherte Service-Datei wiederherstellen; keine Datenbank zurückspielen. Bereits importierte Preise und historische Angebotskopien bleiben im bisherigen Datenformat erhalten.

## Sicherheitsumfang / NIS2

Risiken im Umfang: falsche Preise/PLZ, verlorene Staffel, unkontrollierte Bereitstellung. Gegenmaßnahmen: begrenzte Headererkennung, Fehlerprüfung, exakte Preis-/PLZ-Regressionen, synthetische Speicherprüfungen, lesender Serververgleich und Ein-Datei-Rückweg. Rechte, Mandantentrennung, Live-Sysadmin-Prüfung, Geräte-/MFA-Regeln, CSRF, Transaktionen und vorhandene Importprotokollierung werden nicht verändert. Keine neuen Secrets, Kryptografie, Runtime-URLs oder Abhängigkeiten.

Offizielle Quellen am 12.10.2026 geprüft: [NISG 2026 § 24 – Anwendungsbereich](https://www.ris.bka.gv.at/Dokumente/Bundesnormen/NOR40273885/NOR40273885.html), [§ 51 – Inkrafttreten/Übergang](https://ris.bka.gv.at/Dokumente/Bundesnormen/NOR40273912/NOR40273912.html), [amtliche FAQ](https://www.bundesamt-cybersicherheit.gv.at/faq/gesetzgebung.html). Laut amtlicher FAQ vollständig seit 01.10.2026 in Kraft; Maßnahmen ab diesem Zeitpunkt. Unternehmensbezogene Betroffenheit bleibt anhand Sektor, Größe und Einstufung durch den Betreiber zu klären. EU-Grundlage bleibt [Richtlinie (EU) 2022/2555](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de); deren erneuter Direktabruf war durch JavaScript-Prüfung blockiert. Keine NIS2-Konformitätsbehauptung. Betriebliche Verantwortlichkeiten, Vorfallbewertung und Meldeprozesse gemäß `07-sicherheit-und-notfall.md`; Betreiber sichern die Datei und überwachen Importfehler. Code ersetzt keine organisatorischen Pflichten.

## Offene Abnahme

Bereitgestellt, nicht hochgeladen oder produktiv abgenommen. Nach Nutzerupload die Originalvorlage im tatsächlichen Vorschauweg mit gewählter Preisbasis prüfen: zwei Zeilen, zwei Zonen, vier richtige Preise, keine LDM-Fehlermeldung. Desktop/Mobil und normaler Seitenaufruf im Zielsystem offen. Produktives Speichern nur anhand eines konkret autorisierten Testfalls; keine operativen Angebote, PDFs, Freigaben, Kundenlinks oder Versandaktionen zur Prüfung ausgelöst. Lokale Datenbank-/Browsertests ersetzen diese produktive Abnahme nicht.
