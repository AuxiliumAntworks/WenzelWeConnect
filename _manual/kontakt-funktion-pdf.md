# Angebot: Funktion der Personen in Einleitung und Signatur abschaltbar

Stand 09.11.2026 – Paket 1 hochgeladen (08:27 UTC, lesend per Hash bestätigt), nicht produktiv abgenommen. Nachtrag „Funktions-Variablen“ lokal geprüft und bereitgestellt, nicht hochgeladen.

## Auftrag und Entscheidungen (Nutzer, 09.11.2026)

- Schalter, ob die Funktion der Personen im PDF angedruckt wird, für die Einleitung **und** die Signatur.
- Ort: je Angebot im Kasten „Ansprechpartner im PDF“ der Angebotsbearbeitung.
- Zwei getrennte Schalter: „Funktion in der Einleitung“ und „Funktion in der Signatur“.
- Gepflegter Signaturtext: Entfernt wird nur eine Zeile, die genau der hinterlegten Funktion der Person entspricht
  (`function_title` bzw. `role_title`). Abweichend geschriebene Zeilen bleiben stehen.
- Standard: angedruckt (bisheriges Verhalten), für neue und bestehende Angebote.
- Nur Einleitung: Die Kontaktzeilen auf dem Deckblatt („Innendienst: Name, Funktion“) bleiben unverändert.
- Nur PDF: Signatur-Variablen in E-Mail-Texten bleiben unverändert.

## Umsetzung

- Speicherung: Schlüssel `function_display` (`{"intro":bool,"signature":bool}`) in der vorhandenen Spalte
  `offers.contact_pdf_roles_json`. Keine Migration. Fehlt der Schlüssel, gilt der Standard. Ein unveränderter
  Standard wird nicht geschrieben. Andere Schlüssel (Rollen, Auftragsmails) bleiben erhalten. Beim Kopieren
  und Versionieren wird die Spalte wie bisher mitkopiert.
- Neuer Service `App\Services\OfferContactFunctionPdfService` (Lesen, Formularwerte, Kontakt ohne Funktion,
  Entfernen der Funktionszeile).
- Formular: zwei Checkboxen im bestehenden Raster des Kastens (gleiches Muster `w-offer-contact-choice`)
  mit Hinweistext. Beim Vorlagenwechsel während der Neuanlage bleibt die Eingabe erhalten.
- Einleitung (`OfferPdfIntroduction`): gruppierte Anordnung (Jahresofferte) und Inline-Anordnung
  („Kontaktperson:“), HTML- und nativer Pfad. Der Kundenbetreuer zeigt in der Einleitung schon bisher keine Funktion.
- Signatur: Wenzel-Pfad über die Platzhalter `{{wenzel_signatur}}`, `…_innendienst`, `…_aussendienst`
  (`OfferContentRenderer` → `OfferSignatureRenderer`); Mandantenpfad aus dem erfassten PDF-Stand
  (`TenantOfferPdfSignature`, ohne Live-Abfrage). Die Auswahl wird nur gelesen, wenn ein Signaturplatzhalter
  vorkommt; aus der geladenen Angebotszeile ohne zusätzliche Abfrage.
- Mandanten-Personenblock (`TenantOfferPdfPersons`): neuer Schlüssel wird wie die Mailschlüssel ausgenommen,
  damit er nicht als unbekannte Rolle abgelehnt wird.
- Nicht abgedeckt: der SimplePdf-Notfallweg (nur ohne mPDF) gibt Signaturen weiterhin als Text-Variable aus.

## Prüfungen (lokal)

- `tests/offer_contact_function_pdf_test.php`: Speichern, Erhalt anderer Auswahlen, Speichern ohne Feld,
  Rücknahme in Transaktion, ungültige Werte, Postback, Zeilenlogik, Formularansicht.
- `tests/offer_contact_function_pdf_render_test.php`: Einleitung gruppiert/inline (Wenzel), nativer Pfad,
  Deckblattzeilen unverändert, Signatur (gepflegt/automatisch, abweichende Zeile bleibt), Mail-Zeilen
  unverändert, Mandanten-Einleitung und -Signatur ohne Live-Abfrage, keine Zusatzabfrage.
- `tests/offer_contact_pdf_controls_test.php` angepasst (Rollen-Checkboxen gezielt gezählt).
- Regression und Einordnung roter Altfehler: `nachweise/kontakt-funktion-pdf-20261109/tests.txt`.
- Darstellung: echte Ansicht mit echten Stylesheets, 1440 px und 390 px
  (`nachweise/kontakt-funktion-pdf-20261109/kasten-*.png`). Kein horizontales Scrollen; die neue Zeile
  fluchtet mit den ersten beiden Spalten. Grenze: Die statische Vorschau bildet den grünen Haken-Zustand des
  echten Layouts nicht nach. Eine Sichtprüfung im ausgelieferten Formular und an einem erzeugten PDF steht aus.

## Produktivstand (lesend geprüft 09.11.2026)

Lokale Zwischenstände sind ohne Upload durch den Agenten auf dem Server angekommen. Die Server-mtime entspricht
den lokalen Speicherzeiten (08:07–08:09 UTC). Die Herkunft ist ungeklärt, siehe den Vorfall vom 06.11.2026.
Lesender Hashabgleich:

- Gleich mit dem bereitgestellten Stand: 10 Dateien (Service, Formular, Formulardaten, Postback,
  Kontakt-PDF-Service, Personen, Mandanten-Signatur, Signatur-Renderer, Content-Renderer, Kasten-Ansicht).
- Abweichend: `app/Services/OfferPdfIntroduction.php` (erste Zwischenfassung; liest die Auswahl aus der
  Angebotszeile) und `app/Tenancy/TenantOfferPdfCover.php` (alter Stand). Die Kombination ist syntaktisch
  gültig und fachlich stimmig, da beide PDF-Wege die Angebotszeile vollständig laden. Ohne Abwahl ändert sich
  kein PDF.
- Die Checkboxen sind damit produktiv sichtbar, aber nicht abgenommen.

## Nachtrag: Funktions-Variablen im PDF-Text (Nutzer, 09.11.2026)

- Anlass: Im Einleitungstext von WEL26-00642 stand die Funktion über die Variable `{mandant_innendienst_funktion}`.
- Entscheidungen: Die Variablen `{mandant_innendienst_funktion}` und `{mandant_aussendienst_funktion}` folgen dem
  Schalter **„Funktion in der Signatur“**, in jedem Baustein des PDFs. Erfasst sind alle Schreibweisen:
  `{…}`, `{{…}}` und `wenzel_…`. Besteht eine Zeile oder ein Absatz nur aus der Variable (auch mit Formatierung
  wie `<small>`), entfällt sie ganz; in Zeilen mit weiterem Text bleibt nur der Wert leer. E-Mails sind nicht betroffen.
- Umsetzung: `OfferContactFunctionPdfService::removeFunctionVariables()`. Sie wird vor der Variablenersetzung in
  `OfferContentRenderer::htmlForPdf/plainForPdf` (Wenzel) und in `TenantOfferPdfText::render` (Mandant, aus
  dem erfassten Stand) aufgerufen. Gelesen wird nur, wenn der Text eine Funktions-Variable enthält.
- Tests: Zeilenlogik in `tests/offer_contact_function_pdf_test.php`. Wenzel-HTML, Wenzel-Text und
  Mandantenpfad (ohne Live-Abfrage) in `tests/offer_contact_function_pdf_render_test.php`.
- Upload: `kontakt-funktion-pdf-variablen-upload.json`. Sicherung der Serverfassungen:
  `../WeConnect-Sicherungen/20261109-kontakt-funktion-pdf-variablen/`.

## Upload

Uploadliste: `kontakt-funktion-pdf-upload.json`. Keine Migration, keine `.env`-Änderung. Reihenfolge beliebig.

## Sicherung und Rückweg

`../WeConnect-Sicherungen/20261109-kontakt-funktion-pdf/` mit `SHA256SUMS` und `LIESMICH.txt`.
Die Vorher-Stände sind aus dem lokalen Stand vor dieser Änderung rekonstruiert, indem genau diese Änderung
zurückgenommen wurde; parallele fremde Änderungen bleiben enthalten.

Rückweg: Vorher-Dateien hochladen, **außer** `app/Tenancy/TenantOfferPdfPersons.php` (die neue Fassung behalten).
Der Service `app/Services/OfferContactFunctionPdfService.php` bleibt ebenfalls bestehen, weil die behaltene
Fassung ihn referenziert. Grund: Die alte Fassung lehnt unbekannte Schlüssel in `contact_pdf_roles_json` ab.
Ein bereits gespeicherter Schlüssel `function_display` würde das Mandanten-PDF des betroffenen Angebots dann
abbrechen. Die übrigen Leser ignorieren den Schlüssel. Daten müssen nicht zurückgesetzt werden.
