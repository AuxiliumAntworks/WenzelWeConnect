# WeCombi-Jahresofferte: abweichendes Deckblatt (09.11.2026)

Status: lokal geprüft, im Projektordner bereitgestellt. Nicht hochgeladen, nicht aktiviert, nicht produktiv abgenommen.
Upload-Manifest: `_manual/wecombi-deckblatt-upload.json`. Nachweise: `_manual/nachweise/wecombi-deckblatt-20261109/`.

## Auftrag und Nutzerentscheidungen (09.11.2026)

- Die Anordnung gilt nur für die WeCombi-Jahresofferte (Vorlage 6). Wenzel, Global Mind und die WeCombi-Tagespreisofferte bleiben unverändert.
- Die Änderung betrifft nur das Deckblatt. Folgeseiten bleiben unverändert, auch die wiederholte Überschrift „ANGEBOT“ mit Nummer.
- Links oben steht nur das Kundenlogo, an der bisherigen Stelle von Überschrift und Nummer.
- Die Nummer steht rechts unter dem Adressblock des Briefpapiers, linksbündig mit dessen Text. Gemessen am WeCombi-Briefpapier: Der Text beginnt bei 128 mm, der Block endet bei etwa 52 mm. Startwert ist daher links 128 mm, oben 55 mm.
- Nachtrag 09.11.2026: kein großes „ANGEBOT“ und keine eigene Zeile für die Nummer. Die Darstellung ist einzeilig wie im Dokumentensystem, z. B. **Angebot:** WEC26-00001. Die Beschriftung ist fett, die Nummer normal. Startwert ist 7 pt, wie die Metazeilen des Dokumentensystems produktiv. Beschriftung und Größe sind je Vorlage pflegbar.
- Die Beschriftung „Kunde“ wird zu „zwischen“. Auf gleicher Höhe steht bei 120 mm „und“, darüber verläuft eine durchgehende Linie.
- Unter „und“ stehen die WeCombi-Firmendaten, dargestellt wie die Kundendaten (Name fett).
- Die Firmendaten kommen aus dem anbietenden Unternehmen: Name und Firmenanschrift (Einstellungen → Unternehmenskontakt, Format „Straße | PLZ Ort | Land“, am „|“ in Zeilen geteilt).
- „Austria“ wird nicht im Code übersetzt. Der Wert wird in den Einstellungen auf „Österreich“ geändert. Er wirkt auch in den E-Mail-Signaturen.

## Umsetzung

- Neue optionale Schlüssel in `offer_templates.pdf_cover_layout_json`: `heading_position`, `heading_custom_left_mm`, `heading_custom_top_mm`, `heading_custom_label`, `heading_custom_font_size_pt`, `customer_logo_position`, `parties_layout`, `parties_company_left_mm`, `parties_customer_label`, `parties_company_label`. Validierung erfolgt in `App\Services\OfferPdfCoverArrangement`. Es gibt keine Migration und keine Datenänderung.
- Gespeichert wird nur eine gewählte Abweichung. Bei „(bisher)“ bleibt das JSON unverändert, das gilt auch beim Speichern der Wenzel-Jahresofferte.
- Die Pflege erfolgt je Vorlage im Reiter Deckblatt, nur bei der Jahresofferte (serverseitig erzwungen). Es gelten die bestehenden Rechte: eigene Vorlage des Mandanten oder aktiver globaler Sysadmin, mit Revisionsprüfung und Audit.
- Wiederholte Überschrift ab Seite 2:
  - mPDF-Wege (Wenzel und Mandant): `DefHTMLHeaderByName('wcOfferPageHeading')`, das Deckblatt schaltet sie mit `<sethtmlpageheader … value="on" />` für die Folgeseiten ein.
  - Textfallback: `skip_first_page`.
  - Ohne Abweichung bleibt der bisherige `SetHTMLHeader` unverändert.
- Der Mandantenweg (WeCombi-Angebote) liest die Firmendaten nur aus dem erfassten Stand (`parties.company`), ohne Live-Lesezugriff. Bereits erfasste Stände bleiben unverändert.
- Altweg: höchstens eine gezielte Abfrage auf `offer_companies`, und nur, wenn die Unternehmensspalte eingeschaltet ist.

## Rechte für die Pflege (Nachtrag 09.11.2026)

Die Code-Dateien sind hochgeladen und hashgleich (15:30 UTC). Beim Öffnen der Vorlage meldete WeConnect für w.moritz@wecombi-intermodal.com (#29, Superadmin): „Die Pflege der Vorlagen ist im aktuellen Mandanten nur für die Angebots-Administration freigegeben.“
Ursache: Im Mandanten pflegen nur die Angebots-Administration des Mandanten oder ein globaler Sysadmin Vorlagen (T7). Superadmin gibt keine zusätzlichen Rechte, und WeCombi hatte keinen Angebots-Administrator. Eine Oberfläche zum Ernennen gibt es nicht.
Nutzerentscheidung: Migration `493_wecombi_offer_administration_w_moritz.sql` macht Konto #29 zum Angebots-Administrator von WeCombi (Stufe 3). Lokal gegen MariaDB mit den produktiven Tabellendefinitionen geprüft: wiederholbar, vorhandene Zuordnung unverändert, keine Wirkung bei deaktivierter Mitgliedschaft oder ausgeschaltetem Bereich. Lesend in Produktion geprüft: Die Migration trifft genau #29/WeCombi, 493 ist noch nicht ausgeführt.

## Upload und Aktivierung

1. Die 15 Dateien laut Manifest hochladen, `app/Services/OfferPdfCoverArrangement.php` zuerst.
2. Einstellungen → Unternehmenskontakt → WeCombi GmbH: Firmenanschrift `Am Terminal 5A | 8402 Werndorf | Österreich`.
3. WeCombi-Vorlage „Jahresofferte“, Reiter Deckblatt:
   - Position Angebot und Nummer: „Eigene Position“, 128 / 55 mm, Beschriftung „Angebot:“, 7 pt
   - Position Kundenlogo: „Links oben“
   - Kundenbereich: „Kunde und Unternehmen“, 120 mm
   - Beschriftungen: „zwischen“ / „und“
   - Speichern.
4. Abnahme über die PDF-Vorschau des bestehenden WeCombi-Angebots 917 (`WEC26-00001`, Vorlage 6), ohne Versand und ohne Statusänderung. Zu prüfen: Deckblatt und Folgeseite.

## Prüfungen (lokal)

- `tests/offer_cover_arrangement_pdf_test.php`: echte PDFs im Alt-, Mandanten- und Textfallbackweg mit Positionsprüfung über `pdftotext -bbox`. Folgeseiten sind wort- und positionsgleich mit der Vorlage ohne Abweichung. Außerdem geprüft: Deckblatt ohne Konfiguration unverändert, Escaping, keine Live-Lesezugriffe im Mandantenweg.
- `tests/offer_cover_arrangement_settings_mariadb_test.php`: Speichern und Neuladen, altes Formular, Rücknahme, nur Jahresofferte, Validierung, Mandantengrenze, gesperrtes Konto, Sysadmin, veraltetes Formular.
- `tests/offer_cover_arrangement_browser_test.cjs`: Felder bei 1440/390/320 px, Feldpaare fluchtend, 44 px, kein Querscrollen, ein Rücksprung im Seitenkopf.
- Regression: 202 PDF-bezogene Tests in Basis und Paket identisch; 48 waren bereits vorher rot. `monolith_growth_guard` meldet in Basis und Paket dieselben bestehenden Punkte. `composer check` ist grün.
- Bekannt rot ohne Bezug zu diesem Paket: `annual_offer_*_settings_mariadb_test.php` und `offer_heading_typography_settings_mariadb_test.php`. Ihrer Testtabelle `app_tenants` fehlt die Spalte `code`; sie sind schon in der Basis rot.

## Rückweg

Sicherung: `../WeConnect-Sicherungen/20261109-wecombi-deckblatt/`, mit LIESMICH.
Solange keine neuen Werte gespeichert sind, genügt das Zurückspielen der Dateien. Sind Werte gespeichert, lehnt der alte Code die unbekannten Schlüssel ab. Dann ist vorher eine Bereinigungsmigration nötig, die nur diese Schlüssel entfernt.

## Offen

- Produktive Abnahme mit Angebot 917.
- Das Beispiel des Nutzers lautet „WEC26-000001“ (sechsstellig). Der WeCombi-Nummernkreis ist produktiv fünfstellig (`{number:5}`, Angebot 917 = `WEC26-00001`). Das Deckblatt gibt die gespeicherte Nummer unverändert aus; eine sechsstellige Nummer wäre eine Änderung im Nummernkreis und ist nicht Teil dieses Pakets.
- Geprüft wurde mit einem synthetischen Logo (240×60). Echte Kundenlogos nutzen die bestehenden Maximalwerte (Design → Kundenlogo, Standard 60 × 18 mm).
