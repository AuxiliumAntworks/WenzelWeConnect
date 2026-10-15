# Lagerstandorte im Angebots-PDF gruppieren

Stand 15.10.2026: lokal geprüft, im Projektordner bereitgestellt; kein Upload und keine produktive Abnahme.

## Umfang und Darstellung

Der Nutzer hat die Änderung für Jahresofferte und Tagespreisofferte ausdrücklich bestätigt. Im gemeinsamen regulären mPDF-Lagerblock stehen Adresse, sichtbare Auftragsmail und vorhandene Anlieferzeiten eingerückt unter dem zugehörigen internen oder externen Lager. Eine neutrale linke Linie umfasst genau dessen Infofläche. Ohne Details keine leere Linie. Wochentage und Zeiten stehen in getrennten Spalten mit konstantem Abstand; geschlossene Tage und mehrere Zeitfenster bleiben erhalten. Einzelne Standortgruppen bleiben nach Möglichkeit auf derselben Seite; kein unteilbarer Container um das gesamte Lagermodul.

Verwendetes Muster: vorhandenes `pdf.label-value` mit 25/75-Aufteilung, gemeinsame PDF-Styles und vorhandene neutrale Linienfarbe. Keine vorlagenspezifischen Sonderwerte. Verfügbar-ab/Hinweis bleiben außerhalb der Standortgruppen. Leistungstabelle, Preise, Datenquellen, Mail-Schalter, Berechtigungen und gespeicherte Angaben unverändert. Keine Webansicht, Formulare, Navigation oder Rücksprungaktionen geändert. SimplePdf bleibt gemäß dem dokumentierten Nutzerentscheid der Vorgängerpakete unverändert; dieses Paket erweitert ausschließlich reguläres mPDF. Archivierte PDF-Dateien werden nicht neu geschrieben.

## Upload und Rückweg

Zwei Laufzeitdateien laut [Uploadliste](lagerstandorte-pdf-gruppierung-upload.json): zuerst `app/Views/offers/pdf/styles.php`, danach `app/Views/offers/warehouse/pdf.php`. Bestehende Serverdateien zuvor sichern; vollständig temporär übertragen und atomar ersetzen. Die zusätzlichen CSS-Klassen haben mit der alten Lagerview keine Auswirkung, daher Styles zuerst. Keine Migration, Aktivierungseinstellung, Abhängigkeit oder Änderung an Webassets. Neue PDF-Erzeugungen verwenden danach das Layout; vorhandene PDF-Dateien bleiben bestehen. Kein Versand oder Statuswechsel erforderlich.

Die Liste ist kein Filter für einen allgemeinen Ordner-/Git-Upload. Weitere bereits vorhandene Projektänderungen erhalten und nicht ungeprüft mit übertragen. Rückweg: ausschließlich diese zwei gesicherten Dateien unter Berücksichtigung späterer Änderungen wiederherstellen; kein Datenbankrestore. Ausgangsstand und isolierte Arbeitskopie liegen unter `/private/tmp/weconnect-warehouse-grouping-20261015/`.

## Nachweise

Vor Umsetzung vier betroffene Bestandsdateien, vor Übergabe beide Laufzeitdateien ausschließlich lesend per SFTP GET mit strikter Hostschlüsselprüfung abgeglichen: Server, lokaler Ausgangsstand und Sicherung bytegleich. Entwicklung in separater Arbeitskopie ohne Produktiv-`.env`. Keine produktiven Daten geändert, keine Nachricht versandt. Der Codegraph war beim Suchaufruf wegen „Transport closed“ nicht verfügbar; gezielte Quelltextprüfung als Ersatz.

- Syntax beider Laufzeitdateien bestanden.
- `offer_warehouse_grouping_test.php` mit echtem mPDF: vier Lager, Zuordnung der Infos, getrennte Zeitspalten, ausgeblendete Mailadresse, fehlende Details, allgemeine Hinweise außerhalb der Lager und null Live-Datenbankabfragen. Enthält die bestehenden Mandanten-/Mehrlager-PDF-Tests.
- `offer_warehouse_grouping_geometry_test.py`: kompletter Textbestand vor/nach Änderung identisch, Tages-/Zeitspalten in beiden Vorlagen mit weniger als 0,3 pt Abweichung, Abstand mindestens 8 pt, vier separate durchgehende Linien mit inhaltsabhängiger Höhe. Normale Fälle zwei Seiten, lange Fälle fünf Seiten wie zuvor.
- Lange Fälle: acht externe Lager, lange Namen/Adressen, fünf Werktage mit je zwölf Zeitfenstern. Umbruchkorrektur hält Lagername und Infos zusammen. Rasterseiten visuell kontrolliert; keine Überlagerungen oder abgeschnittenen Angaben. A4-Gesamtseite zusätzlich bei 390 px Breite betrachtet; dies ist keine produktive Mobilabnahme.
- Bestehende Renderer-, Anlieferzeiten-, Logistik-Kontext-, Service- und Mehrfachauswahltests bestanden. Der bisherige Zeitentest wurde für die beauftragte Aufteilung in getrennte Zellen angepasst; seine Prüfung des unveränderten restlichen HTML bleibt aktiv.
- Design-System-Audit meldet 41 statt 44 Bestandsstellen (Inline-Styles, Farben und Schriftwerte im vorhandenen PDF-System). Keine neuen Inline-Styles. Die vorhandene neutrale Linienfarbe wird zentral gemeinsam verwendet; unbeteiligte PDF-Bestandsstile wurden nicht pauschal umgebaut. Keine Behauptung eines vollständig warnungsfreien globalen Audits.

[Prüfnachweise einschließlich synthetischer Vorher-/Nachher-PDFs](../_docs/pruefnachweise/lagerstandorte-pdf-gruppierung/). Reproduktion: `WAREHOUSE_MULTI_PDF_OUTPUT=<Nachweisverzeichnis>/after php tests/offer_warehouse_grouping_test.php`, danach `python3 tests/offer_warehouse_grouping_geometry_test.py <Nachweisverzeichnis>` mit vorhandenem `before/`.

## Offene Zielabnahme

Nach Nutzerupload den tatsächlich ausgelieferten Lagerblock in beiden Vorlagen prüfen, einschließlich mehrerer Lager und Anlieferzeiten. Neue PDF-Ausgabe von bestehenden Archiven unterscheiden. Keine operativen Datensätze als Test ändern und keine Freigaben/Versandtests auslösen. Vorliegende lokale PDF-/Rasterprüfungen und lesender Serververgleich ersetzen die Prüfung des hochgeladenen Zielstands nicht. Der bekannte unabhängige Fehler im allgemeinen PDF-Einstellungs-Paritätstest aus dem Vorgängerpaket wurde nicht erneut geprüft und bleibt separat offen.

## Sicherheit und NIS2

Relevante Risiken sind falsche Informationszuordnung, ungeprüfte HTML-Inhalte und verlorene Angaben beim Umbruch. Zuordnung wird aus der bestehenden Reihenfolge erhalten; Ausgabe bleibt HTML-escaped; Zuordnung, Ausblendung, Mandantenkatalog und Textvollständigkeit werden geprüft. Keine neuen Abfragen, Rechtepfade, Secrets, externen Ressourcen, Abhängigkeiten oder Jobs. Zugriffsschutz, MFA/Geräteprüfung, Audit und Versand bleiben vorgelagert unverändert. Sicherung/Rückweg oben; Betriebszuständigkeiten und Vorfallprozesse weiterhin gemäß `07-sicherheit-und-notfall.md`.

Offizielle Quellenprüfung am 15.10.2026: [NISG 2026 im RIS](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065), insbesondere Anwendungsbereich §§ 24–28, Maßnahmen §§ 31–35 und Übergang § 51. [EU-Richtlinie 2022/2555](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de), Art. 20/21/23; direkter Abruf durch JavaScript-Prüfung der Quellseite begrenzt. Die reine Darstellungskorrektur ändert keine rechtliche Einstufung; organisatorische Betroffenheit und Meldepflichten bleiben Betreiberaufgabe. Keine NIS2-Konformitätsbehauptung.

## Nachkorrektur: Namensflucht (15.10.2026)

Nutzerauftrag anhand des ausgelieferten Screenshots: Der Lagername soll mit den übrigen Informationswerten fluchten. Gilt im bestätigten Umfang für beide PDF-Vorlagen. Ausschließlich der linke Innenabstand der Namenszelle in der gemeinsamen PDF-Styledatei wurde angepasst: vorhandener Zellinnenabstand plus der auf die 75-Prozent-Wertspalte entfallende Anteil des Details-Einzugs. Die Beschriftung „Lagerstandort:“/„Externer Lagerort:“, Details, Linie und übrige Bereiche bleiben unverändert.

Der bereits ausgelieferte Gruppierungsstand wurde vor Umsetzung und Übergabe lesend auf dem Server bestätigt. Isolierte Umsetzung unter `/private/tmp/weconnect-warehouse-name-alignment-20261015/`. Echter mPDF-Gruppierungstest und erweiterte Geometrieprüfung bestanden: Lagernamen und Detailwerte beginnen in den Prüffällen exakt bei derselben X-Koordinate; alle Inhalte, Seitenzahlen, Zeitabstände und vier inhaltsabhängige Seitenlinien bleiben erhalten. Normale Gruppen, lange Namen und schmale A4-Ansicht visuell geprüft. Syntax bestanden; keine Webansicht oder Rücksprungaktion betroffen. Sicherheits-/NIS2-Bewertung dieses Arbeitspakets bleibt unverändert, da ausschließlich die Zellformatierung angepasst wird.

Nur `app/Views/offers/pdf/styles.php` erneut hochladen; [Delta-Uploadliste](lagerstandorte-pdf-namensflucht-upload.json). Keine Migration oder Aktivierung. Vor Upload diese Datei sichern; Rückweg ausschließlich deren gesicherter Stand unter Erhalt späterer Änderungen. Bereitgestellt, nicht durch den Agenten hochgeladen. Prüfung der Korrektur im Zielsystem bleibt nach Nutzerupload offen. [Nachweise](../_docs/pruefnachweise/lagerstandorte-pdf-gruppierung/namensflucht/).

## Nachkorrektur: Verfügbar-ab-Datum (15.10.2026)

Auf Folgeauftrag steht auch das Datum bei „Verfügbar ab:“ in derselben Flucht wie Lagername, Auftragsmail, Adresse und Wochentage. Beide bereits bestätigten PDF-Vorlagen. Die Datumszelle nutzt den gemeinsamen Einzug der Lagernamen. Hinweiszeile und weitere Darstellung bleiben unverändert. Keine neue Inline-Formatierung, kein Eingriff in Daten oder Berechtigungen.

Die bereits ausgelieferte Namenskorrektur und Lagerview vor Änderung und Übergabe lesend auf dem Server bestätigt. Änderung in der bestehenden isolierten Arbeitskopie; neuer Ausgangsstand und Nachweise unter `/private/tmp/weconnect-warehouse-date-alignment-20261015/`. Echtes mPDF, Gruppierungs- und Anlieferzeitenregression, PHP-Syntax und erweiterte Geometrieprüfung bestanden. Die Datumskante wird in beiden Vorlagen für normale und lange Mehrlagerfälle mit Namen/Details verglichen (Toleranz unter 0,3 pt). Inhalte, Seitenzahlen, Uhrzeitspalten und Seitenlinien unverändert. Normale Ausgabe und schmale A4-Ansicht (390 px) visuell geprüft. Keine Weboberfläche/Rücksprungaktion bearbeitet; Sicherheits-/NIS2-Bewertung des bestehenden Arbeitspakets unverändert.

[Delta-Uploadliste](lagerstandorte-pdf-datumsflucht-upload.json): zuerst `app/Views/offers/pdf/styles.php`, danach `app/Views/offers/warehouse/pdf.php`. Die zuerst ergänzte CSS-Klasse hat mit der bisherigen View keine Wirkung. Vor Upload beide Dateien sichern; vollständig temporär übertragen und atomar ersetzen. Rückweg nur über diese gesicherten Dateien unter Erhalt späterer Änderungen, kein Datenbankrestore. Keine Migration oder Aktivierung. Im Projekt bereitgestellt, nicht hochgeladen. Tatsächlich ausgeliefertes Datum nach Nutzerupload in beiden Vorlagen prüfen. [Nachweise](../_docs/pruefnachweise/lagerstandorte-pdf-gruppierung/datumsflucht/).
