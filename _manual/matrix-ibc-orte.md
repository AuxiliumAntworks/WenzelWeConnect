# IBC-Ortsmatrix: Ziele in Spalten, Lademittel in Zeilen

Stand 12.10.2026: isoliert umgesetzt und lokal geprüft. Bereitstellung im normalen Projektordner zum Nutzerupload; kein Agenten-Upload und keine produktive Schreib-/PDF-Abnahme.

## Bestätigter Auftrag und Bedienung

Nutzerentscheidungen: `SL-4273` bedeutet Slowenien und wird in der Vorlage zu **SI-4273** korrigiert. Alle 40 Beträge sind **Gesamtpreise je Sendung**. Ausgabe bleibt in der bestehenden Logik: Spalten enthalten Zonen oder Orte, Zeilen Lademittelmengen. Für diese Quelle sind es vier **Orte**, keine erfundenen Zonen und kein zentrales Zonenmodell.

| IBC | CH-6030 | CH-8953 | AT-5020 | SI-4273 |
| --- | ---: | ---: | ---: | ---: |
| 1 IBC | 495,00 | 522,50 | 148,70 | 181,74 |
| 2 IBC | 585,00 | 621,50 | 275,09 | 336,23 |
| 3 IBC | 695,00 | 742,50 | 401,48 | 490,70 |
| 4 IBC | 785,00 | 841,50 | 434,96 | 531,62 |
| 5 IBC | 875,00 | 940,50 | 468,44 | 572,54 |
| 6 IBC | 965,00 | 1.039,50 | 515,82 | 630,44 |
| 7 IBC | 1.085,00 | 1.160,50 | 563,18 | 688,34 |
| 8 IBC | 1.145,00 | 1.237,50 | 657,92 | 804,12 |
| 9 IBC | 1.225,00 | 1.314,50 | 681,12 | 832,48 |
| 10 IBC | 1.285,00 | 1.369,50 | 710,55 | 868,45 |

Im bestehenden Angebots-Frachtbaustein die vollständige [Importvorlage](matrix-ibc-orte-vorlage.txt) einfügen, **Sendungspreise** und **IBC** wählen und Absender/übrige Grunddaten wie bisher erfassen. Die Importvorlage hat wie die Quelle die IBC-Mengen oben und Ziele links; der Parser dreht sie für die Ausgabe. Die oben gezeigte Ergebnistabelle ist keine alternative Eingabevorlage.

Die Beträge bleiben unverändert; insbesondere ergeben 10 IBC nach CH-8953 genau 1.369,50 EUR. Dieser neue Tabellenstil bildet eine ausdrücklich dokumentierte Ausnahme zur bisherigen VP-Division. Andere Importformate behalten ihre Preislogik. Falsche ausdrücklich ausgewählte Preisbasis wird abgewiesen. Bereits geöffnete Formulare ohne Auswahlfeld erkennen dieses neue Format ebenfalls als Sendungsgesamtpreise.

Tabulator-/Semikolondaten, quotierte Zellen und vollständige Markdown-Tabellen werden erkannt. Auch die chattypische Folge einzelner Zellen mit leeren `&#x20;`-Zwischentabellen ist unterstützt, sofern Kopf und alle Preiszellen eindeutig vollständig vorliegen. Keine Heuristik für fehlende Preise. **SL wird nicht global zu SI umgeschrieben**; korrigierte Vorlage verwenden. Folgeauftrag: Zielangaben sind frei, ohne Länder- oder PLZ-Längenbeschränkung. Details und das aktuelle Ergänzungspaket stehen unter [Freie Ziele](matrix-ibc-freie-ziele.md). Ortsnamen werden nicht aus PLZ erraten.

## Umsetzung und Bestandsschutz

- Neue Parser-/Speicherklassen unter `app/Services/`; vorhandene Import-Einstiege verwenden sie. Keine neue Route, keine Geschäftslogik im Frontcontroller/Übergangshandler, keine neue Abhängigkeit.
- Bestehendes Matrixraster mit zehn Mengenzeilen und vier Zielspalten. Technisch werden die vorhandenen Spalten-/Preisfelder wiederverwendet; daraus entsteht keine geografische Zonenzuordnung. Die beiden Schweizer Ziele bleiben getrennt.
- Typ `IBC_DESTINATIONS` und versionierte Zielmetadaten (`version=2`, `kind=ibc_destinations`) im bereits bestehenden JSON-Feld `parcel_country_layout`. Der historisch benannte Feldname dient hier als vorhandener Metadatenspeicher; Paketmatrizen bleiben unverändert bei ihrem bisherigen Typ/Version. Kopien und Angebotssnapshots erhalten die Metadaten. Länderfilter verwenden die enthaltenen Ziele, nicht das Absenderland.
- Import und Snapshot innerhalb derselben Transaktion. Fehler bei Preisen, falschem Lademittel oder späterer Snapshot-Speicherung hinterlassen keine Teiländerungen. Eigene Speichertransaktion bzw. Savepoint bei interner Wiederverwendung. Vorhandene Ortsspalten dürfen nicht unter einer anderen Zuordnung wiederverwendet werden.
- Bestehende Mengenzeilen-Aktionen einschließlich „ab Menge“, Reihenfolge, Löschen, Ergänzen und ausdrücklich ausgelöster Preisumrechnung bleiben erhalten. Änderungen an Zielen erfolgen durch vollständigen erneuten Import. Ein Import ersetzt wie bisher die Angebotsmatrix des gewählten Bausteins.
- Kein neues Design: gemeinsame `w-customer-matrix-table`, Formular-/Preisfelder und `page_back_action()` bleiben bestehen. Nur der Importhinweis und die ortsspezifischen Texte verwenden „Orte“; normale Zonenmatrizen behalten ihre Beschriftungen. Kein neues CSS/JavaScript und kein Cache-Schlüssel nötig.
- PDF verwendet die vorhandene Matrixausgabe; kein Präfix „Zone“ vor Ortskennungen. Numerische Ausrichtung der Preisüberschriften und Werte nach `pdf.table.numeric`; im nativen PDF die vorhandene numerische Spaltenoption. Keine Änderung bestehender anderer Matrixlayouts.

## Prüfungen

- `freight_matrix_ibc_destinations_test.php`: alle 40 unabhängig erwarteten Beträge, zehn Mengen/vier Ziele, Transponierung, TSV/Semikolon/Markdown/Chat-Einzelzellen, Anführungszeichen, BOM/CRLF, Windows-1252 und geschützte Leerzeichen; Wiederholung ohne Änderung. Doppelte Ziele/Mengen, falsche Preisbasis, fehlende/negative/ungültige Preise und gekürzte Chatdaten abgewiesen. Nullpreis erhalten. Größenbegrenzung 1 MiB, 2.500 Quellzeilen, höchstens 100 Mengen/100 Orte.
- `offer_freight_ibc_destinations_test.php`: tatsächlicher Angebots-Speicherservice, echte isolierte MariaDB über lokalen Socket mit deaktiviertem Netzwerk/Event-Scheduler, zufällig benannte synthetische Datenbank danach gelöscht. Alle Preise und Snapshots, Wiederholung/Aktualisierung/Ersetzen/Kopieren, exakte Zielmetadaten, Länderfilter CH/AT/SI, falsches Lademittel, Preisbearbeitung/erneutes Lesen, „ab Menge“, fremde Angebots-/Bausteindaten und vollständiger Rollback bei künstlichem spätem Snapshotfehler geprüft. Audit-Tabelle im synthetischen Schema vorhanden; kein vollständiger produktiver Audit-/Rollenlauf.
- `tenant_offer_pdf_ibc_destinations_test.php`: gespeicherter Angebotsstand mit vier Ortsüberschriften, zehn IBC-Zeilen und 40 Preisen, ohne Live-Datenbanklesezugriff. Historische Ausgabe wird nicht aus aktuellen Tarifen rekonstruiert.
- `freight_matrix_ibc_destinations_browser_test.js`: echte bestehende Fracht-View mit synthetischer Seitenhülle bei 1440/390 px. Vorher-/Nachheransicht mit identischen gespeicherten Daten, gemeinsamer Header-Rücksprung, zehn Zeilen/40 Eingaben, vier Zielüberschriften, vorhandene Aktionen, letzte Spalte/letzte Zeile über bestehenden Scrollbereich, Preisfeldbearbeitung, Import-Akkordeon, befüllte Quelle, VP-Formularwert, fluchtendes Feldpaar und mobile Einspaltigkeit; keine JavaScript-Fehler. Browser-Formularvertrag und Datenpersistenz separat geprüft, keine authentifizierte produktive Sitzung simuliert.
- Vollständige Desktop-/Mobilansicht, befülltes Importformular und Matrixende visuell angesehen. Bestehende horizontale Mobil-Scrollmatrix und alte Akkordeon-/Grunddatenmuster nicht umgestaltet; weiterhin keine pauschale Designkonformität. Technischer Grafikcheck ausgeführt, keine Treffer für die beiden geänderten Views; projektweite Bestandswarnungen außerhalb des Pakets nicht geändert.
- mPDF-HTML-Matrix und native SimplePdf-Tabelle auf A4 gerendert und als PNG angesehen: vier Ortsüberschriften, 40 korrekte Beträge, zehn Zeilen, Preisüberschriften/-werte rechtsbündig. Der native Tabellencheck ist kein vollständiger authentifizierter `streamFromRequest()`-Durchlauf. Vorhandene PHP-8.5-Deprecation zu `SimplePdf::text()` nicht geändert; Renderausgabe erfolgreich.
- Bestehende LDM/IBC-LDM-, Importauswahl-, EWP-, Paketländer-, Gewichtsmatrix-, Format-, Auslagerungs-, PDF-Daten-/Renderer-/Generierungs-/Einzeilen-/Legenden- und Mandanten-PDF-Regressionen bestanden. Klassenimporte und Syntax des Pakets geprüft.
- 16 relevante Serverdateien ausschließlich lesend verglichen. Anfangs fehlte auf dem Server noch die vorherige IBC-LDM-Korrektur; beim abschließenden Vergleich entsprach auch diese Datei vollständig der lokalen Ausgangsbasis. Alle parallelen lokalen Änderungen bleiben erhalten. Kein Serverupload durch den Agenten.

Bildnachweise unter `_docs/pruefnachweise/matrix-ibc-orte/`. Lokale Browser-/PDF-Tests verwenden `IBC_DESTINATION_VIEW`, `IBC_DESTINATION_PREPARED`, `MATRIX_BASELINE_ROOT`, `MATRIX_VISUAL_DIR`, `IBC_PDF_DIR` bei abweichenden Testpfaden. Die synthetische Speicherprüfung erzeugt die Standard-JSON-Testdaten unter `/private/tmp/weconnect-ibc-destination-20261012/`.

## Upload, Voraussetzungen, Rückweg

**Zwölf Laufzeitdateien** gemäß [Manifest](matrix-ibc-orte-upload.json). Neue Parser-/Speicherklassen zuerst, danach abhängige Lese-/Schreib-/PDF-Pfade, Parser-Einstiege zuletzt. Nur das abgegrenzte Paket übertragen; allgemeine Projektuploads würden parallele Änderungen erfassen. Tests, Vorlagen und Nachweise benötigen keinen Runtime-Upload. Die neue Vorlage erst nach vollständigem Paket verwenden.

Keine **neue** Migration. Vorausgesetzt sind das vorhandene Mengen-/Matrixschema und die beiden JSON-Spalten aus **405_parcel_country_matrix_layout.sql**. Bei fehlendem Schema verweigert der neue Import ohne Teilstand. Migration 405 nicht ungeprüft wiederholen; ihr bekannter additiver Bereitstellungsweg ist im Paket-Länder-Arbeitspaket dokumentiert. Keine neue Einstellung, Betriebsfreigabe, externe URL oder Runtime-Abhängigkeit. Bestehende Formulare und Imports bleiben nutzbar, keine Wartungssperre/Abmeldung.

Vor Upload die zehn vorhandenen Laufzeitdateien sichern und zwischenzeitliche Änderungen abgleichen. Der Nutzer lädt selbst hoch. Vor dem ersten neuen Ortsimport kann auf die Dateisicherungen zurückgegangen werden; die beiden dann unbenutzten neuen Klassen können liegen bleiben. **Nach neuen Ortsimporten bevorzugt vorwärts korrigieren:** ältere Leser kennen den neuen Typ/Länderfilter und die Ortsüberschriften nicht vollständig. Keinen Datenbank-Restore und keine Neuberechnung historischer Angebote/PDFs durchführen. Neue Daten und Kopien erhalten.

## Sicherheitsumfang / NIS2

Risiken: verwechselte Ziele/Spalten, unbeabsichtigte Mengen-Division, falscher Ländercode, Teilimport, Verlust historischer Zuordnung und unkontrollierte Auslieferung. Maßnahmen: expliziter Matrixtyp, strenge begrenzte Eingaben, unabhängige Preisprüfungen, Zielmetadaten, gebundene SQL-Werte, transaktionaler Import mit geprüftem Rollback, Snapshot-/Kopiertests, isolierte synthetische Daten, lesender Serverabgleich und abgegrenztes Uploadmanifest. Bestehende Authentifizierung/Geräte-/MFA-Regeln, CSRF, Sysadmin-Live-Prüfung und Mandanten-/Angebots-/Bausteinzugriff bleiben im vorhandenen Controllerpfad. Keine neue Zugriffsalternative, Secrets, Kryptografie, Jobs oder Versandaktionen.

Offizielle Grundlagen im laufenden Auftrag am 12.10.2026 geprüft: [NISG § 24](https://www.ris.bka.gv.at/Dokumente/Bundesnormen/NOR40273885/NOR40273885.html), [§ 51](https://ris.bka.gv.at/Dokumente/Bundesnormen/NOR40273912/NOR40273912.html), [behördliche FAQ](https://www.bundesamt-cybersicherheit.gv.at/faq/gesetzgebung.html), EU-Grundlage [Richtlinie (EU) 2022/2555](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de). FAQ nennt vollständiges Inkrafttreten zum 01.10.2026; betreiberbezogener Anwendungsbereich nach Sektor, Größe und Einstufung bleibt gesondert zu klären. EU-Direktabruf war durch JavaScript-Prüfung begrenzt. Keine Konformitätsbehauptung. Betriebsverantwortliche sichern das Paket und überwachen Importfehler; Verantwortlichkeiten und Vorfall-/Meldeprozesse aus `07-sicherheit-und-notfall.md` bleiben maßgeblich. Organisatorische Pflichten sind nicht durch diesen Code erfüllt.

## Offene Abnahme

**Bereitgestellt, nicht hochgeladen oder produktiv abgenommen.** Nach Nutzerupload normale Seite laden und vorhandenen Import mit der korrigierten Quelle prüfen: oben CH-6030/CH-8953/AT-5020/SI-4273, links 1–10 IBC, 40 unveränderte Gesamtpreise. Desktop/Mobil, Speichern/Neuladen und PDF im Zielsystem anhand eines ausdrücklich autorisierten Testfalls prüfen. Keine operativen Angebote, Freigaben, Versand-, Kundenlink- oder Archivaktionen wurden zu Testzwecken verändert. Produktive Rechte-/Geräte-/Mandantenabnahme und vollständige Versandstrecke bleiben offen.
