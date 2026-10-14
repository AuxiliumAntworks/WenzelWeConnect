# Angebotsbearbeitung: interne Ansprechpartner

Stand: 09.10.2026. Nutzerentscheidung: Innendienst und Kundenbetreuer nebeneinander, Disponenten darunter; ausgewählte Personen dauerhaft als Karten mit Entfernen-Aktion, weitere Personen per Livesuche. Mobil einspaltig.

## Umfang und Verhalten

Gemeinsame Komponenten `wc-form-grid`/`wc-field` sowie `WenzelCompanyPicker` aus `company-picker.js` und dessen Auswahlkarten. Suchfelder fluchten auf Desktop. Lange Namen und Metadaten umbrechen vollständig; Suchtreffer und Auswahl sind getrennt. Abteilungsfelder stehen direkt bei den ausgewählten Personen. Mehrfachauswahl bleibt erhalten; ein erneutes Hinzufügen derselben Person erzeugt kein Duplikat. Entfernen und erneutes Auswählen behält die zuletzt gewählte Abteilung während der Bearbeitung.

Unverändert: serverseitig zulässige Kandidaten, Formularnamen, Berechtigungen, Kunden-Kundenbetreuer-Vorauswahl, Änderungsanforderung bei gesperrtem Kundenbetreuer, Abteilungsvalidierung, automatische Bereichsleitung/Auftragsmail, PDF-Rollen und Speicherweg. Keine Backend-/Datenbank-/Mandantenänderung. Die alte Listenfilterung bleibt als Kompatibilität für vorhandene Formulare im neuen JavaScript enthalten.

Rücksprung-Check: Die aufgenommene Angebotsbearbeitung hat keine gesonderte Zurück-Aktion; `Abbrechen` ist die bestehende Formularaktion. Ziel, Position und Speichern/Schließen bleiben erhalten. Kein zusätzlicher Rücksprung im Ansprechpartnerbereich.

## Lokaler Nachweis

Isolierte Arbeitskopie und synthetische SQLite-Testdaten: `/private/tmp/weconnect-contact-clarity-20261009`. Produktive Angebotsbearbeitung zuvor ausschließlich lesend aufgenommen; beide geänderten Bestandsdateien vor Entwicklung und unmittelbar vor Bereitstellung per SFTP mit strikter Hostschlüsselprüfung gelesen und bytegleich mit dem lokalen Ausgangsstand bestätigt. Originale unter `server/` und `before/` der Arbeitskopie.

Bestanden:

- PHP-/JavaScript-Syntax; `offer_contact_selection_form_test.php`: echte View-Formularwerte, isolierte Speicherung und erneutes Laden der Abteilungen, Escaping und gesperrter Kundenbetreuer.
- `contact_department_assignments_test.php`, `offer_contact_defaults_assignment_test.php`, `offer_contact_pdf_selection_test.php`, `offer_contact_structure_test.php`, `offer_default_sales_backfill_test.php`.
- Tatsächlicher Browser bei 1280 und 390 px: lange Namen, leere und befüllte Auswahl, getrennte Treffer, keine Treffer, Tastaturauswahl, Entfernen/Wiederhinzufügen, mehrere Disponenten, Abteilungswechsel, sichtbare Pflichtfeldvalidierung, automatische Ableitungen, gesperrter Kundenbetreuer, kundenabhängige Vorauswahl und Zurücksetzen. Kein horizontaler Überlauf. Die beiden Desktop-Suchfelder haben gleiche obere Kante und 44 px Höhe.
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

Prüfung: ausgelieferten offenen Angebotsdialog lesend aufgenommen; Server-View vor Änderung und unmittelbar vor Bereitstellung bytegleich zum lokalen Ausgangsstand. Isolierte Arbeitskopie `/private/tmp/weconnect-contact-inline-20261012`, echte isolierte SQLite-Datenbank. PHP-Syntax, `offer_contact_selection_form_test.php` und `contact_department_assignments_test.php` bestanden. Browserprüfung bei 1400 und 390 px: gesamte betroffene Fläche, lange Namen, leere/belegte Auswahl, weitere Disposition hinzufügen, Entfernen, Abteilungswechsel, gesperrter Kundenbetreuer; kein mobiler horizontaler Überlauf, keine Konsolenfehler. Desktoppositionen gemessen: Personenkarte und Abteilungsfeld gleiche obere Kante, unterschiedliche Spalten. Zwei Disponenten mit unterschiedlichen Abteilungen per synthetischem Browser-POST gespeichert und aus SQLite korrekt wieder ausgegeben. Grafikcheck ausgeführt, bestehende Warnungen ohne neue Stylingmuster. Keine neuen Tests erforderlich; vorhandene Integrationsprüfungen verwendet.

Rücksprungcheck: Der produktive Dialog hat weiterhin keine eigenständige Zurück-Aktion; `Abbrechen` und Speichern/Schließen sind bestehende Formularaktionen. Der Patch betrifft ausschließlich innere Kontaktzeilen und verändert weder Seitenkopf noch Navigation. Der vollständige Seitenkopf wurde in der isolierten Komponenten-Vorschau nicht nachgebaut; produktive Nachprüfung nach Upload offen.

Sicherheit/NIS2: reine Layoutänderung ohne neue Abhängigkeiten, externe Quellen, Datenzugriffe, Rechte, Mandantenpfade oder Protokollierungs-/Betriebsänderungen. Sichere Wartung durch isolierte synthetische Tests, lesenden Serververgleich, abgegrenztes Paket und Dateirückweg. Offizielle Grundlage am 12.10.2026 geprüft: [Richtlinie (EU) 2022/2555](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de), [NISG 2026, insbesondere §§ 24–28 und 51](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065). Nationale Einordnung einschließlich sektoren-/größenabhängigem Anwendungsbereich und gestaffelten Inkrafttretens-/Übergangsbestimmungen berücksichtigt; konkrete Betreiberbetroffenheit und organisatorische Pflichten bleiben gemäß `07-sicherheit-und-notfall.md` offen. Keine Konformitätsbehauptung.

Uploadumfang dieser Folgeänderung: **nur `app/Views/offers/contact/internal-choices.php`**. Keine Migration oder zusätzliche Aktivierung. Bestehende CSS-/JS-Inhaltsversionierung bleibt erhalten, da kein Asset geändert wurde. Vorherige View ist unter `server/internal-choices.php` in der isolierten Arbeitskopie gesichert; Rückweg nur über diese Datei, ohne Datenbank-Restore.

Status: lokal geprüft und im normalen Projektordner bereitgestellt; kein Upload durch den Agenten, produktive Abnahme offen. Abschlusskriterium nach Nutzerupload: Zielansicht normal neu laden und Desktop/Mobil einschließlich Auswahl/Abteilung sowie bestehender Header-/Formularaktionen lesend prüfen. Offene operative Formulare wurden nicht neu geladen oder gespeichert.


## Folgeauftrag 12.10.2026: Reihenfolge der PDF-Auswahl

„Ansprechpartner im PDF“ zeigt die bestehenden Checkboxen in der Reihenfolge **Innendienst, Kundenbetreuer, Disponent, Bereichsleitung**. Nur die Ausgabeschleife in `app/Views/offers/contact/pdf-controls.php` geändert; Beschriftungen aus dem gemeinsamen Service, bestehende `w-form-section`-/UIkit-Auswahlkarten und responsive Spalten erhalten. Formularnamen, ausgewählte Werte, Speicherung und fachliche PDF-Priorität bleiben unverändert. Keine CSS-/JavaScript-Änderung und daher keine neue Assetversion erforderlich.

Prüfnachweis: produktiven offenen Angebotsdialog ausschließlich lesend aufgenommen, Server-View vor Änderung und unmittelbar vor Bereitstellung per SFTP mit strikter Hostschlüsselprüfung bytegleich zum lokalen Ausgangsstand. Isolierte Arbeitskopie `/private/tmp/weconnect-pdf-role-order-20261012`. PHP-Syntax sowie `offer_contact_pdf_controls_test.php`, `offer_contact_pdf_selection_test.php` und `offer_contact_pdf_priority_test.php` bestanden. Echte View mit bestehenden Styles bei 1400 und 390 px vorher/nachher visuell verglichen: Desktop gleiche obere Kante und Höhe aller vier Karten, mobil eine Spalte in gewünschter Reihenfolge. Gemischte Auswahl sowie Änderung von Innendienst/Kundenbetreuer mit synthetischem Browser-POST, Speicherung und erneutem Lesen aus isolierter SQLite-Datenbank geprüft. Grafikcheck ausgeführt; bestehende projektweite Warnungen, keine Änderung von Stylingmustern. Keine operativen Daten geändert.

Rücksprungcheck vor/nach Änderung: Die betroffene Teilansicht enthält keine Navigation. Der lesend aufgenommene Produktivdialog besitzt weiterhin die Formularaktion „Abbrechen“ und keine gesonderte Zurück-Aktion; Seitenkopf und Formularaktionen sind vom Patch unberührt. Vollständige Zielseite einschließlich Desktop-/Mobilkopf nach Upload noch offen; lokale Prüfung auf die geänderte Auswahlfläche begrenzt.

Sicherheit/NIS2: reine Anzeigereihenfolge ohne neue Datenzugriffe, Berechtigungen, Mandantenpfade, Abhängigkeiten oder externe Laufzeitquellen. Sichere Wartung durch isolierte Tests, Serverabgleich und begrenzten Dateirückweg. Offizielle Quellen am 12.10.2026 aufgerufen: [Richtlinie (EU) 2022/2555](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de) und [NISG 2026 im RIS](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065). Die betreiberbezogene rechtliche Einordnung, Fristen und organisatorischen Pflichten bleiben gemäß `07-sicherheit-und-notfall.md` offen; keine Konformitätsbehauptung.

**Uploadumfang: ausschließlich `app/Views/offers/contact/pdf-controls.php`.** Keine Migration oder zusätzliche Aktivierung. Vorherige Datei unter `server/pdf-controls.php` in der isolierten Arbeitskopie gesichert; Rückweg über diese Datei ohne Datenbank-Restore. Begleitdokumentation: diese Datei und `CHANGELOG.md`. Parallele Frachtaufschlagänderungen gehören nicht zu diesem Paket.

Status: lokal geprüft und im Projektordner zum Nutzerupload bereitgestellt. Kein Upload durch den Agenten. Offen / Abschlusskriterium: nach Nutzerupload tatsächliche Angebotsansicht normal neu laden und Reihenfolge, ausgewählte Zustände sowie Desktop/Mobil lesend prüfen; offene Formulare nicht ungefragt neu laden. Produktive Abnahme bis dahin ausstehend.


## Folgeauftrag 12.10.2026: Bereichsleitung im PDF standardmäßig aus

Bei der Neuanlage eines Angebots liefert `OfferContactPdfService::forForm()` für die Bereichsleitung den Wert 0. Die bestehende Checkbox startet ausgeschaltet; der vorhandene Speicherweg übernimmt die Auswahl als angebotsweite PDF-Vorgabe. Manuelles Einschalten bleibt möglich. Bestehende Angebote einschließlich historischer individueller Vorgaben, Kopien/Versionen und bereits erzeugter PDFs behalten ihre bisherigen Einstellungen. Bereits geöffnete Formulare behalten ihre angezeigte Auswahl; kein erzwungenes Neuladen. Keine Migration, keine Änderung von Personen-/Abteilungszuordnungen, PDF-Layout, Berechtigungen oder Mandantengrenzen.

Vorher: Produktive Neuanlage lesend geprüft, alle vier PDF-Rollen aktiviert. Service vor Änderung und unmittelbar vor Bereitstellung per SFTP mit strikter Hostschlüsselprüfung bytegleich zum lokalen Ausgangsstand. Isolierte Arbeitskopie und Sicherung: `/private/tmp/weconnect-pdf-area-default-20261012`, Original unter `server/OfferContactPdfService.php`. Codegraph lieferte keine ausreichenden Symbole; gezielte Dateilesung als Ersatz.

Nachweis: PHP-Syntax sowie `offer_contact_pdf_controls_test.php`, `offer_contact_pdf_selection_test.php`, `offer_contact_pdf_priority_test.php`, `tenant_offer_pdf_persons_test.php` und `offer_clone_service_test.php` bestanden. Erweiterte bestehende Regression prüft echte View-Checkboxwerte, isoliertes Speichern/Wiederladen, Vorrang gegenüber alten Bausteinvorgaben, Unterdrückung der abgeleiteten Bereichsleitung in der PDF-Personenauswahl und erneutes Einschalten. Klontest meldet bestehende synthetische Benachrichtigungswarnungen wegen fehlendem `wc.email`, besteht fachlich. Autoloader und Anwendung für die endgültigen Prüfungen vollständig isoliert kopiert.

Visuell: unveränderte `w-form-section`-/UIkit-Auswahlkarten aus der echten View bei 1400 und 390 px vorher/nachher verglichen; nur der Haken der Bereichsleitung entfällt. Kein View-/CSS-/JS-Patch, keine neue Assetversion erforderlich. Designregeln „Formulare“ vorab gelesen. Rücksprungcheck: Produktive Neuanlage besitzt die bestehende Formularaktion „Abbrechen“, keine separate Zurück-Aktion; Teilansicht und Patch ergänzen keine Navigation. Lokale Darstellung auf die PDF-Auswahl begrenzt, vollständiger Zielsystemkopf und produktiver Nachherstand noch offen. Keine neue PDF-Layoutänderung; keine neue visuelle PDF-Abnahme vorgenommen.

Sicherheit/NIS2: geringfügige Standardwertänderung ohne neue Datenzugriffe, Abhängigkeiten, externe Runtime-Quellen, Rechte oder Secrets. Sichere Wartung durch Isolation, Regressionen, Serververgleich und begrenzten Dateirückweg. Offizielle Quellen am 12.10.2026 geprüft: [EU-Richtlinie 2022/2555](https://eur-lex.europa.eu/legal-content/EN-FR/TXT/?from=FR&uri=CELEX%3A32022L2555), [NISG 2026 § 51](https://ris.bka.gv.at/Dokumente/Bundesnormen/NOR40273912/NOR40273912.html) und [Bundesamt: Inkrafttreten/Übergang](https://www.bundesamt-cybersicherheit.gv.at/faq/gesetzgebung.html). NISG 2026 seit 01.10.2026 vollständig in Kraft; konkrete Betreiberbetroffenheit und organisatorische Pflichten bleiben gemäß `07-sicherheit-und-notfall.md` offen. Keine Konformitätsbehauptung.

**Uploadumfang: nur `app/Services/OfferContactPdfService.php`.** Geprüfte vollständige Datei im normalen Projektordner bereitgestellt; vorhandene parallele Serviceänderung zur Auftragsmail erhalten. Tests und Handbuch sind Begleitdateien. Kein Upload durch den Agenten. Rückweg: gesicherte Service-Datei zurückspielen, keine Datenbank zurücksetzen; inzwischen gespeicherte PDF-Auswahlen erhalten.

Status: lokal geprüft und zum Nutzerupload bereitgestellt. Offen / Abschlusskriterium: nach Nutzerupload eine neue Angebotsmaske normal öffnen und ausgeschaltete Bereichsleitung sowie weiterhin eingeschaltete übrige Rollen auf Desktop/Mobil lesend prüfen. Bestehende operative Angebote nicht zu Testzwecken speichern. Produktive Abnahme ausstehend.
