# OP-008: Angebotsgebundener Brief-PDF-Abruf

**Stand 16.10.2026: lokal geprüft und zum Nutzerupload im Projektordner bereitgestellt. Kein Upload, keine Aktivierung und keine produktive Abnahme.**

## Verhalten und Abgrenzung

`GET /system/offers/customer-letter-pdf?tenant=…&offer_id=…&document_id=…` ruft über `TenantOfferCustomerLetterController` den zuvor geprüften `CustomerDocumentService::offerLetterPdfBinary()` auf. Die Route ist deklarativ mit `offers.view` und `tenantReady` registriert. Die gemeinsame Anmeldung prüft aktives Konto, MFA und eigenes gültiges Gerät; die bestehenden Sysadmin-Geräteregeln bleiben wirksam. Der explizite Mandant muss zum aktuellen Arbeitsbereich passen. Alter Tab nach Mandantenwechsel: 409. Ungültige/fremde Dokumente, fehlender Bezug, entzogenes Objekt-/Downloadrecht und Rollenansicht/Impersonation: kein PDF, generische 404. Ein aktiver globaler Sysadmin benötigt keine Mitgliedschaft oder Einzelgrants; Rollenentzug wirkt beim nächsten Abruf.

Die bestehende Lesemomentaufnahme prüft Angebot, Mandant, `view`, `documents.download`, Brief und sämtliche Anlagen; private Dateikopien halten die erfassten Anlagenbytes fest. Der neue Controller schließt nach Ermittlung des Kontexts die Sitzung vor dem Rendern, damit andere Tabs nicht durch die PDF-Erzeugung blockieren. Er lässt keine Renderer-Ausgaben vor dem PDF zu. Dateiname, UTF-8-Dateiname, Standarddownload und `disposition=inline` bleiben wie im ursprünglichen Kundendokumentcontroller; MIME, Inhaltslänge, `nosniff` und private `no-store`-Antwort geprüft. HEAD enthält dieselben PDF-Header ohne Body. Fehlerhafte PDF-Anlage: generische 500, technische Fehlerklasse und numerische Dokument-/Angebots-ID im vorhandenen PHP-Fehlerlog; keine Pfade, Dokumentinhalte oder Secrets. Unvollständiges Angebotsmodul: 503. Keine automatische Fehlermail oder Echtaktion.

In `app/Views/offers/documents.php` ändert sich ausschließlich das Brief-PDF-Linkziel, wenn ein Mandantenkontext vorhanden ist. Beschriftung „PDF öffnen“, neues Fenster, `noopener`, übrige Links, Uploadformular und Rücksprung bleiben erhalten. Ohne Mandantenkontext bleibt der bisherige `/system/documents/pdf`-Link bestehen. Der Rücksprung steht weiterhin über `page_back_action()` im gemeinsamen Seitenkopf. Keine CSS-/JS-/Assetänderung und keine PDF-Layoutänderung.

**Die vollständige Dokumentenroute bleibt gesperrt.** Details führen noch zum gemeinsamen Dokumentenbereich; Briefbearbeitung, Upload, Mail-Inbox und Adresskarten sowie die vollständige Angebotsansicht sind nicht durch dieses Paket freigegeben. Der Produktionsschutz `APP_ENV=local` plus `TENANT_OFFER_READS=1` bleibt unverändert. Nun 135 Angebotsroutendeklarationen: 68 mit `tenantReady`, weiterhin 67 ohne. Die zusätzliche PDF-Route beseitigt keine der übrigen offenen Deklarationen.

## Nachweise

- 34 echte lokale HTTP-Prüfungen mit realem Router, Authentifizierung, Arbeitsbereich, Diensten und nativer synthetischer MariaDB/mPDF bestanden. Erfolgreicher Abruf, Inline/Download/HEAD, Dateiname, falsche IDs/Typen/Mandanten, Rechte-/Mitgliedschafts-/Konto-/Geräteentzug, fehlende MFA, globale Sysadmin-Ausnahme samt Rollenentzug, fremdes Gerät, Rollenansicht/Impersonation, ausgeschalteter Modus, Produktionssperre nach erfolgreicher Anmeldung auf der kanonischen Domain, defekte Anlage, fehlendes Modulschema und anschließender erfolgreicher Abruf.
- Vor/nach jeder Anfrage alle synthetischen Tabelleninhalte gleich. Tatsächlich ausgeführte SQL-Anweisungen ausschließlich SELECT/SHOW/SET TRANSACTION; keine offenen Transaktionen, erfolgreiche PDF-Antworten mit bereits geschlossener Sitzung.
- Reale HTTP-PDF gegen den frisch per SFTP gelesenen ursprünglichen Dienst verglichen: zwei Seiten pixelgleich, Text und Dateiname identisch, zwei eingebettete Originaldateien bytegleich. Ganze PDF-Seiten visuell geprüft. Die Testreferenz wird nur isoliert durch Umbenennen der Klasse geladen; sie ist keine Uploaddatei.
- Sechs vollständige Desktop-/Mobil-Bildpaare (1440/390 px, normale/lange/leere Inhalte) pixelgleich zur ursprünglichen Server-View. Rücksprung im gemeinsamen Kopf eindeutig, Ziel erhalten und per Tastatur fokussierbar. Brief-PDF-Link bindet alle drei IDs; Legacy-Link ohne Mandantenkontext unverändert. Mobile PDF-Aktion nach horizontalem Scrollen erreichbar. Die Vorschau verwendet synthetische Daten und den gemeinsamen Headerausschnitt, nicht das vollständige produktive Seitenlayout.
- Sieben PHP-Syntaxprüfungen und gezielte strenge Design-System-Prüfung bestanden. Keine Änderungen an den zuvor geprüften PDF-Diensten; deren ausführliche Dateipfad-/Signatur-/Anlagenregression gilt weiter, siehe `angebotsdetail-brief-pdf-snapshot.md`.
- Frischer ausschließlich lesender SFTP-Abgleich vor Bearbeitung und Übergabe. Route, Dokumenten-View, alter Controller und Captureklasse entsprechen dem Projekt-Ausgangsstand. Die beiden Services sind auf dem Server noch auf dem vorherigen, bekannten Stand, die neue Dateikopienklasse fehlt dort. Daher sechs zusammengehörige Laufzeitdateien in der Uploadliste. Kein produktiver Datenbank-/Schalterstand geprüft.

Nachweise: `_docs/pruefnachweise/angebots-brief-pdf-http/`. Isolierte Kopie: `/private/tmp/weconnect-offer-letter-http-20261016`. Wiederholung dort mit `python3 tests/tenant_offer_customer_letter_http_test.py`; optional `WECONNECT_LETTER_REFERENCE` mit isolierter Referenzklasse. Lokale MariaDB nach `tools/local-test/mariadb.sh` erforderlich, Netzwerklistener ausgeschaltet. Browserprüfung über `tests/tenant_offer_customer_letter_view_browser_test.js` und die Umgebungswerte `DOCUMENTS_BASELINE_VIEW`, `DOCUMENTS_STAGED_VIEW`, `DOCUMENTS_VISUAL_DIR`; Baseline benötigt den unveränderten `address-maps.php`-Include. Keine Produktivdaten, keine operative Freigabe, kein Versand.

## Bekannte Grenzen und Abschlusskriterien

Die mobile Bestandsliste verwendet breite, horizontal scrollende Tabellen; Aktionsspalten und teils der Leertext liegen außerhalb des ersten Ausschnitts. Das widerspricht dem Ziel kompakter mobiler Listen in `_docs/grafik-und-designregeln.md`, Abschnitt „Tabellen und Listen“, ist aber pixelgleich zur Referenz. Keine Umgestaltung im technischen Linkanschluss. Eine gesonderte Korrektur benötigt einen ausdrücklich genehmigten Umfang und anschließend Desktop-/Mobil-/Zielsystemabnahme. Auch der knappe Abstand „Anlagen“/erster Dateiname im PDF ist unveränderter Bestand; eine Korrektur benötigt die vereinbarte PDF-Vorlagenentscheidung.

Offen bleiben die sicheren Detail-/Bearbeitungswege, Upload/Mail-Inbox/Adresskarten, vollständige Angebotsbedienung und Zielsystemabnahme. Vor allgemeiner Zweitmandantenaktivierung Firmen-, Briefpapier- und Signaturkonfiguration samt zulässigen Rückfällen zusammenhängend prüfen. Die synthetischen Prüfungen belegen den Wenzel-Referenzfall und Zugriffssperren, keine vollständige Global-Mind-Ausgabe. Produktiv geladene Komponenten, normaler Reload und vollständige Darstellung können erst nach dem Nutzerupload geprüft werden. Die zwei bekannten, zuvor auch im Ausgangsstand reproduzierten allgemeinen Testfehler aus dem Snapshotpaket wurden hier nicht erneut ausgeführt oder als behoben behauptet.

## Nutzerupload und Rückweg

Exakte Pfade und SHA-256: `angebotsdetail-brief-pdf-http-upload.json`. Sechs Dateien in folgender Reihenfolge, einschließlich der drei noch ausstehenden Backend-Voraussetzungen:

1. `app/Services/UserSignatureService.php`
2. `app/Tenancy/TenantCustomerDocumentFileSnapshot.php`
3. `app/Services/CustomerDocumentService.php`
4. `app/Http/Controller/TenantOfferCustomerLetterController.php`
5. `app/Http/routes.php`
6. `app/Views/offers/documents.php`

Captureklasse und vorhandenes Schema sind Voraussetzungen; die Captureklasse ist auf dem Server identisch bestätigt. Dieses Paket ersetzt ältere Zwischenstände derselben Dateipfade. Vor Upload die vier bestehenden Dateien sichern und das Nichtvorhandensein der beiden neuen Klassen festhalten. Die unveränderte Captureklasse ist eine separat geprüfte Voraussetzung. Keine Migration, keine Schalteränderung, kein Gesamtordnerupload. Tests, Prüf-PDFs und Dokumentation sind keine Web-Laufzeitvoraussetzungen. Der Nutzer startet den Upload selbst.

Rückweg vor späterer Aktivierung: zuerst Dokumenten-View und Routendatei auf den gesicherten Ausgangsstand zurücknehmen, danach bei Bedarf die beiden Services; ungenutzte neue Klassen entfernen. Keine Datenbankrücksicherung, keine produktiven Änderungen verlieren. Nach späterer Mandantenaktivierung keinen ungeprüften Legacy-Dokumentabruf als Rückfall einsetzen; dann ist ein erneut gemeinsam geprüfter Rückweg erforderlich.

## Sicherheit und Betrieb

Beitrag zur NIS2-Arbeit: aktuelle gemeinsame Authentifizierung einschließlich MFA/Gerät, ausdrückliche Mandanten-/Objektbindung, schreibfreie Ausgabe, generische Fehler ohne Datenpreisgabe, vorhandenes Serverfehlerlog und nachgewiesener begrenzter Dateirückweg. Keine neue Abhängigkeit, externe Runtime-URL, Migration oder Secrets. Betriebsverantwortliche bewerten Fehlerlogs und mögliche Vorfälle nach `_manual/07-sicherheit-und-notfall.md`; organisatorische Meldepflichten und rechtliche Betroffenheit bleiben gesondert. Die im Snapshotpaket dokumentierten offiziellen Grundlagen und Einordnung gelten weiter; keine Behauptung einer NIS2-Konformität.
