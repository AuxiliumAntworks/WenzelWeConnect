# Frachtmatrix: wartbarer PDF-Zeilenabstand über zehn Datenzeilen

22.10.2026. Nutzerumfang: Jahres- und Tagespreisofferten ausdrücklich bestätigt. Lokal geprüft und im normalen Projektordner zum Nutzerupload bereitgestellt. Nicht hochgeladen, nicht aktiviert, produktive Nachher-Abnahme offen.

## Verhalten und Bedienung

Unter **Einstellungen → Design & PDF → PDF-Ausgabe → Frachtmatrix** steht zusätzlich **Zeilenabstand Frachtmatrix über 10 Zeilen mm**. Standard 0,5 mm oben und unten je Datenzelle; zulässig 0–10 mm, Dezimalkomma und Dezimalpunkt. Der wirksame Wert überschreitet den bestehenden allgemeinen Matrixabstand nicht. Mehr als zehn Datenzeilen werden je tatsächlich ausgegebener Matrix gezählt, ohne Kopf-, PLZ- oder Trennzeilen. Tabellenköpfe, Schriftgrößen, Preise, Spalten, Rechtsausrichtung und Matrizen bis einschließlich zehn Datenzeilen bleiben erhalten.

Neue mPDF-Erzeugungen und neue eingefrorene PDF-Stände übernehmen die Einstellung. Historische Stände ohne die neue erfasste Einstellung behalten ihre bisherige Darstellung. Bereits erzeugte/archivierte PDF-Dateien werden nicht neu geschrieben. Die separate native SimplePdf-Ausgabe behält ihre bisherige Darstellung; ihre Inhaltsregression wurde geprüft. Die neue Innenabstandseinstellung betrifft den bestehenden mPDF-Matrixweg.

Der bestehende Einstellungsweg speichert den Wert in `offer_settings`; der bereits vorhandene mandantenfähige Designweg speichert ihn im ausgewählten Profil mit vorhandener Grundwertvererbung. Es wird kein Betriebsflag aktiviert. Neue Snapshot-Eigenschaft `pdf_settings.freight_matrix_large_row_padding_mm` ist additiv; der historische Pflichtschlüsselsatz bleibt unverändert. Ältere offene Einstellungsformulare ohne das neue Feld löschen den Wert nicht.

## Nachweise

- Produktivreferenz lesend: geöffnetes PDF Angebot 767, Gewichtsmatrix auf Seiten 3/4; aktueller allgemeiner Einstellungswert 1 mm. Keine Ursache eines Produktivfehlers behauptet; beauftragte Darstellungsänderung.
- Neun vorhandene Laufzeitdateien vor Umsetzung und vor Bereitstellung mit aktuellen Serverhashes verglichen: bytegleich zum Ausgangsstand. Neuer Service auf dem Server nicht vorhanden. Entwicklung und Tests unter `/private/tmp/weconnect-matrix-spacing-20261022/work`, ohne produktive Synchronisierung oder Produktionsdatenbank.
- Grenzfälle 0/1/10/11/27/80 Datenzeilen, beide Vorlagentypen, zwei getrennte kleine Matrizen, tatsächlicher Mandanten-Snapshot-Renderer, unveränderte Preise/Zeilenzahl, Dezimalkomma, Null, Wertebereiche, historische Stände, fremder Snapshot-Mandant und bereits engere Matrix geprüft.
- Echte mPDFs vor/nachher mit 10/11/27/80 Zeilen erzeugt; Positionen und Preisanzahl mit Poppler geprüft. Bei 10 Zeilen 6,0568 mm Zeilenhöhe unverändert. Ab 11 Zeilen 6,0568 → 5,0567 mm, bei identischer Schrift. 80-Zeilen-Muster 3 → 2 Seiten; keine Seitenzahlzusage für das operative Angebot. 27-Zeilen-PDF visuell geprüft.
- Neun gezielte PHP-Regressionsprogramme bestanden, einschließlich PDF-Generierung, breiter Preise, Gewichtsspalten, Tabellenköpfe, Layout und Paketmatrix mit SimplePdf. Syntax der 14 Laufzeit-/Prüfdateien bestanden. Paketmatrix-Test meldet die bereits vorhandene PHP-8.5-Deprecation in `SimplePdf::text()`.
- Isolierte MariaDB-Integration: Speichern/Neuladen, Vererbung und Mandantentrennung; aktiver globaler Sysadmin ohne Einzelgrant; unberechtigter normaler Benutzer, gesperrtes Konto und Rollenentzug; signiertes Formular, CSRF und Replay; atomare Protokollierung und Rollback bei Auditfehler. Der neue globale Speicherweg verwendet aktuelle `SysadminAccess`-Prüfung innerhalb seiner Transaktion und dieselbe bestehende Designberechtigung wie die PDF-Linienarten.
- Lokales echtes Einstellungsformular auf Desktop, 1024 px und Mobil 390 px visuell geprüft; Eingabekanten am Desktop identisch, mobil einspaltig. Dezimalkomma `0,35` über das Formular gespeichert und als `0.35` erneut geladen. Gemeinsames vorhandenes `wc-design-grid--two`/`wc-design-field`-Muster; Rücksprung im gemeinsamen Kopf bleibt erhalten, Ziel `/system/settings/offers`. Kein neuer Navigationseintrag, keine Änderung an Textareas oder Assets.
- Zwei weitergehende Bestandsprüfungen scheitern auch in einer separaten unveränderten Ausgangskopie: `tenant_offer_pdf_matrix_labels_test.php` an „Page/font settings differ from existing path“ und `offer_pdf_compact_rows_test.php` an der Erwartung zu `surcharge.additional_costs`. Nicht als durch diesen Auftrag verursacht oder behoben ausgegeben. Kein vollständiger grüner Gesamttestlauf behauptet.

Maschinenlesbare Nachweise und lokale Bilder: `nachweise/frachtmatrix-pdf-zeilenabstand-20261022/`. Die isolierten Original-/Arbeitskopien liegen weiterhin im genannten temporären Verzeichnis.

## Performance, Sicherheit und Betrieb

Die Zeilenzahl wird mit `count()` am bereits vorhandenen Array bestimmt. Kein Datenbank- oder Dateizugriff je Matrixzeile. Der zusätzliche globale Einstellungsabruf ist mit genau einer begrenzten SELECT-Abfrage je Dokument geprüft; erfasste Layouts und Matrixrenderer benötigen keine Live-Abfrage. Beim Profilweg wird ein Datensatz über die vorhandenen Primärschlüssel `app_tenants.id` und `tenant_design_parameter_profiles.scope_id` gelesen. Keine Performanceverbesserung der gesamten Anwendung behauptet; keine Produktionslasttests durchgeführt.

Keine neue Route, Abhängigkeit, externe Verbindung oder Secret-Verarbeitung. Berechtigungen, CSRF, Formularsignaturen, Mandantengrenzen und bestehende PDF-Freigaben bleiben erhalten. Zahlen werden vor CSS-Ausgabe validiert; historische Snapshots greifen nicht auf aktuelle Einstellungen zurück. NIS2-relevanter Umfang: sichere Wartung, Zugriffsschutz, atomare Protokollierung und Wiederherstellbarkeit. Offizielle Grundlagen am 22.10.2026 konsultiert: [EU-Richtlinie 2022/2555](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de) (Abruf durch Botprüfung begrenzt) und [NISG 2026 im RIS, insbesondere §§ 2, 24 und 51](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065). § 51 enthält gestaffeltes Inkrafttreten und Übergangsregelungen. Keine neue rechtliche Betroffenheits- oder Konformitätsfeststellung; betriebliche Zuständigkeiten/Meldewege aus `07-sicherheit-und-notfall.md` unverändert.

## Upload und Abnahme

Nur die zehn Laufzeitdateien aus [Uploadmanifest](frachtmatrix-pdf-zeilenabstand-upload.json) an ihren bestehenden relativen Pfaden übertragen:

1. `app/Services/FreightMatrixPdfSpacingService.php` (neu)
2. `app/Http/Controller/DesignSettingsController.php`
3. `app/Tenancy/TenantDesignParameterCatalog.php`
4. `app/Tenancy/TenantOfferPdfSettings.php`
5. `app/Tenancy/TenantOfferPdfLayout.php`
6. `app/Views/OfferPdfDocumentRenderer.php`
7. `app/Services/OfferPdfGenerationService.php`
8. `app/Views/offers/pdf/styles.php`
9. `app/Views/offers/freight/matrix-pdf.php`
10. `app/Views/settings/design.php`

Service zuerst bereitstellen; zusammengehöriges Paket vollständig übertragen. Keine SQL-Migration und keine `.env`-Änderung erforderlich. Fehlende Einstellung verwendet den Standard 0,5 mm. CSS wird in das PDF eingebettet; keine geänderten Browser-CSS-/JS-Dateien und kein Hard-Reload erforderlich.

Vor Upload die betroffenen Dateien sichern. Rückweg: ausschließlich dieses abgegrenzte Dateipaket auf den vorherigen, mit zwischenzeitlichen Änderungen abgeglichenen Stand zurücksetzen; keine Datenbank zurückspielen und keine gespeicherten PDFs überschreiben. Neue erfasste Stände bleiben eigenständig; ein Rücksetzen darf sie nicht durch aktuelle Daten rekonstruieren.

Offenes Abschlusskriterium nach Nutzerupload: tatsächlich geladene Einstellungsseite nach normalem Neuladen prüfen; neu erzeugtes Angebots-PDF 767 und ein Fall mit höchstens zehn Zeilen lesend vergleichen. Kein produktiver Versand, keine Freigabe, keine operativen Datensatzänderungen zur Prüfung autorisiert oder durchgeführt. Online-Schreiben ausschließlich nach gesonderter konkreter Nutzerfreigabe und lokalem Abgleich.
