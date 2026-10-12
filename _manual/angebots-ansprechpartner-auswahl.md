# Angebotsbearbeitung: interne Ansprechpartner

Stand: 09.10.2026. Nutzerentscheidung: Innendienst und Außendienst nebeneinander, Disponenten darunter; ausgewählte Personen dauerhaft als Karten mit Entfernen-Aktion, weitere Personen per Livesuche. Mobil einspaltig.

## Umfang und Verhalten

Gemeinsame Komponenten `wc-form-grid`/`wc-field` sowie `WenzelCompanyPicker` aus `company-picker.js` und dessen Auswahlkarten. Suchfelder fluchten auf Desktop. Lange Namen und Metadaten umbrechen vollständig; Suchtreffer und Auswahl sind getrennt. Abteilungsfelder stehen direkt bei den ausgewählten Personen. Mehrfachauswahl bleibt erhalten; ein erneutes Hinzufügen derselben Person erzeugt kein Duplikat. Entfernen und erneutes Auswählen behält die zuletzt gewählte Abteilung während der Bearbeitung.

Unverändert: serverseitig zulässige Kandidaten, Formularnamen, Berechtigungen, Kunden-Außendienst-Vorauswahl, Änderungsanforderung bei gesperrtem Außendienst, Abteilungsvalidierung, automatische Bereichsleitung/Auftragsmail, PDF-Rollen und Speicherweg. Keine Backend-/Datenbank-/Mandantenänderung. Die alte Listenfilterung bleibt als Kompatibilität für vorhandene Formulare im neuen JavaScript enthalten.

Rücksprung-Check: Die aufgenommene Angebotsbearbeitung hat keine gesonderte Zurück-Aktion; `Abbrechen` ist die bestehende Formularaktion. Ziel, Position und Speichern/Schließen bleiben erhalten. Kein zusätzlicher Rücksprung im Ansprechpartnerbereich.

## Lokaler Nachweis

Isolierte Arbeitskopie und synthetische SQLite-Testdaten: `/private/tmp/weconnect-contact-clarity-20261009`. Produktive Angebotsbearbeitung zuvor ausschließlich lesend aufgenommen; beide geänderten Bestandsdateien vor Entwicklung und unmittelbar vor Bereitstellung per SFTP mit strikter Hostschlüsselprüfung gelesen und bytegleich mit dem lokalen Ausgangsstand bestätigt. Originale unter `server/` und `before/` der Arbeitskopie.

Bestanden:

- PHP-/JavaScript-Syntax; `offer_contact_selection_form_test.php`: echte View-Formularwerte, isolierte Speicherung und erneutes Laden der Abteilungen, Escaping und gesperrter Außendienst.
- `contact_department_assignments_test.php`, `offer_contact_defaults_assignment_test.php`, `offer_contact_pdf_selection_test.php`, `offer_contact_structure_test.php`, `offer_default_sales_backfill_test.php`.
- Tatsächlicher Browser bei 1280 und 390 px: lange Namen, leere und befüllte Auswahl, getrennte Treffer, keine Treffer, Tastaturauswahl, Entfernen/Wiederhinzufügen, mehrere Disponenten, Abteilungswechsel, sichtbare Pflichtfeldvalidierung, automatische Ableitungen, gesperrter Außendienst, kundenabhängige Vorauswahl und Zurücksetzen. Kein horizontaler Überlauf. Die beiden Desktop-Suchfelder haben gleiche obere Kante und 44 px Höhe.
- Browser-POST mit zwei Disponenten und unterschiedlichen Abteilungen an isolierte Datenbank; erneut ausgegebene Zuordnungen und beide abgeleiteten Auftragsmails kontrolliert. Kein produktiver Schreibtest.
- Normaler lokaler Seitenaufruf lädt CSS/JS mit Inhalts-Hash; keine JavaScript-Konsolenfehler. Gemeinsamer Design-System-Audit erfolgreich. Grafikcheck ausgeführt: bestehende projektweite Warnungen, im betroffenen Template weiterhin der unveränderte 10-px-Radius der automatischen Ausgabekarten; keine neue Radius-/Farbvariante.

Die bestehende Browserregression `contact_departments_browser_test.js` wurde auf die neue Auswahlbedienung angepasst und syntaktisch geprüft; ihre betroffenen Auswahlfälle wurden zusätzlich direkt im Browser ausgeführt. Die unveränderte Einstellungsseite ist nicht Teil der visuellen Abnahme.

## Nutzerupload und offene Zielsystemabnahme

Drei Laufzeitdateien liegen an den vorgesehenen Pfaden im normalen Projektordner; vollständige Liste und Hashes: `angebots-ansprechpartner-auswahl-upload.json`.

1. `public/assets/admin/offer-contact-selection.css` (neu)
2. `public/assets/admin/offer-contact-departments.js`
3. `app/Views/offers/contact/internal-choices.php`

Assets vor der View übertragen; vollständige Dateien bereitstellen. Keine Migration oder zusätzliche Aktivierung. Globale `company-picker`-Assets sind bereits Bestandteil des bestehenden Layouts und wurden nicht geändert. Tests und diese Dokumentation gehören zur Übergabe, müssen nicht für die Laufzeit veröffentlicht werden. Ein projektweiter Upload kann weitere, parallele Git-Änderungen enthalten; dieses Manifest begrenzt einen Sammelupload nicht automatisch.

Status: lokal geprüft und zum Nutzerupload bereitgestellt. Kein Agenten-Upload, nicht produktiv abgenommen. Offen nach Nutzerupload: Zielseite normal neu laden, geladene Asset-Hashes/initialisierte Komponenten sowie Desktop/Mobil und Auswahl-/Abteilungszustände lesend prüfen. Ohne autorisierten synthetischen Produktivtest keine operativen Angebote speichern. Abschluss erst nach dieser Zielsystemprüfung.

Rückweg: gesicherte vorherige View und JavaScript gemeinsam wiederherstellen; keine Datenbank zurückspielen. Die zusätzliche CSS-Datei wird vom alten Template nicht geladen. Inzwischen gespeicherte Zuordnungen bleiben im unveränderten Speicherformat erhalten.


## Folgeauftrag 12.10.2026: Abteilung neben dem Namen

Die Personenkarte und „Abteilung im Angebot“ stehen ab dem gemeinsamen Desktop-Breakpoint (50 rem) in einer Zeile. Auf Mobilgeräten bleiben sie untereinander. Umsetzung ausschließlich in `app/Views/offers/contact/internal-choices.php` mit `wc-form-grid` und zwei gleichartigen neutralen Rasterzellen; das innere Abteilungsfeld verwendet weiterhin `wc-field`. Keine gemischten Subgrid-Zeilenspannen, neuen CSS-Regeln oder Assetänderungen. Personen ohne Abteilungswahl behalten die volle Kartenbreite. Felder, Namen, Auswahlmöglichkeiten, Entfernen, Berechtigungen, Ableitungen und Speicherweg bleiben erhalten.

Prüfung: ausgelieferten offenen Angebotsdialog lesend aufgenommen; Server-View vor Änderung und unmittelbar vor Bereitstellung bytegleich zum lokalen Ausgangsstand. Isolierte Arbeitskopie `/private/tmp/weconnect-contact-inline-20261012`, echte isolierte SQLite-Datenbank. PHP-Syntax, `offer_contact_selection_form_test.php` und `contact_department_assignments_test.php` bestanden. Browserprüfung bei 1400 und 390 px: gesamte betroffene Fläche, lange Namen, leere/belegte Auswahl, weitere Disposition hinzufügen, Entfernen, Abteilungswechsel, gesperrter Außendienst; kein mobiler horizontaler Überlauf, keine Konsolenfehler. Desktoppositionen gemessen: Personenkarte und Abteilungsfeld gleiche obere Kante, unterschiedliche Spalten. Zwei Disponenten mit unterschiedlichen Abteilungen per synthetischem Browser-POST gespeichert und aus SQLite korrekt wieder ausgegeben. Grafikcheck ausgeführt, bestehende Warnungen ohne neue Stylingmuster. Keine neuen Tests erforderlich; vorhandene Integrationsprüfungen verwendet.

Rücksprungcheck: Der produktive Dialog hat weiterhin keine eigenständige Zurück-Aktion; `Abbrechen` und Speichern/Schließen sind bestehende Formularaktionen. Der Patch betrifft ausschließlich innere Kontaktzeilen und verändert weder Seitenkopf noch Navigation. Der vollständige Seitenkopf wurde in der isolierten Komponenten-Vorschau nicht nachgebaut; produktive Nachprüfung nach Upload offen.

Sicherheit/NIS2: reine Layoutänderung ohne neue Abhängigkeiten, externe Quellen, Datenzugriffe, Rechte, Mandantenpfade oder Protokollierungs-/Betriebsänderungen. Sichere Wartung durch isolierte synthetische Tests, lesenden Serververgleich, abgegrenztes Paket und Dateirückweg. Offizielle Grundlage am 12.10.2026 geprüft: [Richtlinie (EU) 2022/2555](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de), [NISG 2026, insbesondere §§ 24–28 und 51](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065). Nationale Einordnung einschließlich sektoren-/größenabhängigem Anwendungsbereich und gestaffelten Inkrafttretens-/Übergangsbestimmungen berücksichtigt; konkrete Betreiberbetroffenheit und organisatorische Pflichten bleiben gemäß `07-sicherheit-und-notfall.md` offen. Keine Konformitätsbehauptung.

Uploadumfang dieser Folgeänderung: **nur `app/Views/offers/contact/internal-choices.php`**. Keine Migration oder zusätzliche Aktivierung. Bestehende CSS-/JS-Inhaltsversionierung bleibt erhalten, da kein Asset geändert wurde. Vorherige View ist unter `server/internal-choices.php` in der isolierten Arbeitskopie gesichert; Rückweg nur über diese Datei, ohne Datenbank-Restore.

Status: lokal geprüft und im normalen Projektordner bereitgestellt; kein Upload durch den Agenten, produktive Abnahme offen. Abschlusskriterium nach Nutzerupload: Zielansicht normal neu laden und Desktop/Mobil einschließlich Auswahl/Abteilung sowie bestehender Header-/Formularaktionen lesend prüfen. Offene operative Formulare wurden nicht neu geladen oder gespeichert.
