# Kunden: Fakturenlauf pro Auftrag oder Zeitraum

Stand 23.10.2026: lokal umgesetzt, isoliert geprüft und im Projektordner für den Nutzerupload bereitgestellt. Kein Online-Schreiben, kein Upload und keine produktive Abnahme der Änderung.

## Verhalten und Bestand

Im Kundenformular unter Finanzen → Zahlungsbedingungen ist der Fakturenlauf als „pro Auftrag“ oder „pro Zeitraum“ wählbar. Bei „pro Zeitraum“ erscheint ein einzeiliges Freitextfeld mit maximal 120 Zeichen. Leere Werte behalten den bestehenden Standardwert-Rückfall; es wurde kein neues Pflichtfeld eingeführt. Bestehende Tageszahlen und Freitexte bleiben erhalten. „pro Auftrag“ wird als entsprechender Text im vorhandenen Feld `invoice_cycle` gespeichert. Beim Wechsel innerhalb des Formulars bleibt der noch nicht gespeicherte Zeitraum erhalten; beim Mandantenwechsel werden ausschließlich die Zahlungsdaten des gewählten Mandanten geladen.

Die vorhandene Verarbeitung bleibt zuständig: deklarierte Kundenroute → CustomerController (Login, Berechtigung, CSRF, signierter Kontext) → CustomerFormService → TenantCustomerPaymentTerms bzw. bestehender Legacy-/Beziehungsweg. Kontostatus, Rollenentzug, Mandantenzugriff, Transaktion, Versionsvergleich und Zahlungs-Audit bleiben erhalten. Frühe Validierungsrückgaben erhalten auch die Auswahl „pro Auftrag“. Alte offene Formulare ohne Auswahlfeld werden weiterhin akzeptiert. Angebotsdarstellungen verwenden bereits Freitext; keine Änderung an PDF-Renderern, Vorlagen, Versand oder historischen Snapshots.

Produktive Referenz: Kundenformular ID 22, Zahlungsmandant 1, am 23.10.2026 lesend geprüft; Fakturenlauf `7`, Netto-Zahlungsziel `45`. Der anfängliche Fehler 500 war beim erneuten Aufruf nicht mehr vorhanden; keine Ursache behauptet oder Fehlerbehebung daran vorgenommen. Zweimaliger lesender SFTP-Abgleich der vier Laufzeitdateien bestätigte Gleichheit mit dem lokalen Ausgangsstand, zuletzt unmittelbar vor der Übernahme. Parallele Änderungen im Projekt erhalten.

## Gestaltung und Prüfungen

Gemeinsames Muster: bestehende `wc-section`, `wc-form-grid`, `wc-field`, `uk-select` und `uk-input`; keine neuen Farben oder CSS-Regeln. Rücksprung bleibt genau einmal über `page_back_action()` im gemeinsamen Kopf. Bestehende globale Textarea-Editoren und andere Formularbereiche werden nicht verändert.

- Desktop 1440 × 1000 und Mobil 390 × 900 im Browser mit synthetischen Daten geprüft: Auswahl, Aus-/Einblenden, Tageswert, langer Freitext, leere Vorgabe, lange Mandantennamen, Mandantenwechsel und Erhalt der übrigen Kundeneingaben. Desktop-Oberkanten von Netto-Zahlungsziel und Auswahl identisch, beide 44 px hoch; mobil untereinander, kein horizontaler Seitenüberlauf. Zahlungsabschnitt einschließlich Skonto und Speicheraktion visuell geprüft. Ausgangsvergleich auf Desktop; kein gesonderter mobiler Vorher-Screenshot.
- `tests/customer_invoice_cycle_test.php`: tatsächlicher Formularservice mit isolierter SQLite-Datenbank, Speichern/Neuladen beider Varianten, bisherige Tageswerte und Freitexte, Standardrückfall, Mandantentrennung, alte Formulare, 120 Unicode-Zeichen/Überlänge, ungültige Typen/Auswahl, Validierungsrückgaben, Parallelkonflikt, aktiver Sysadmin ohne Mitgliedschaft, normaler berechtigter Editor, fremder Mandant, Kontosperre und Rollenentzug bestanden. Die eingebundene Bestandsprüfung deckt auch Neuanlage und Skontostufen ab. Bekannte SQLite-Fixture-Hinweise zu fehlenden unbeteiligten Tabellen/Spalten stehen im Log.
- `tests/customer_payment_terms_service_test.php`, `tests/offer_payment_terms_service_test.php` und `tests/customer_form_sections_test.php`: bestanden.
- PHP-Syntax und JavaScript-Syntax: bestanden. `tools/graphics-guidelines-check.php`: Exit 0, 470 projektweite Risikosignale; kein pauschaler Bestandsumbau. Keine neuen Inline-Styles, Farben oder Radien im Auftrag.
- Inhaltsversion nach normalem lokalen Neuladen nachgewiesen: `customer-payment-terms.js?v=469c3507fef6e5b9`. Bestehende Hash-Einbindung in der Formularview weiterverwendet.
- Offene Prüfgrenzen: native MariaDB-Suite mangels vorhandener isolierter Instanz/Marker nicht ausführbar; vollständige Browser-Bestandsuite nicht ausgeführt. Der Bestätigungsdialog für ungespeicherte Zahlungsdaten wurde ausgelöst; die Abbruch-/Bestätigungsauswertung konnte wegen einer Unterbrechung der Browsersteuerung nicht vollständig abgenommen werden. Die übrigen Browserprüfungen wurden in einem frischen Testtab abgeschlossen. Keine produktiven Schreibtests, keine produktive Endabnahme.

Die neue Auswahl benötigt keine zusätzliche Datenbankabfrage, keine Schemaprüfung, kein Netzwerk und keine Dateizugriffe im Speicherablauf. Sie verarbeitet einen vorhandenen einzelnen Feldwert; der Mandantenwechsel nutzt die bereits geladenen Profile. Kein Performancegewinn behauptet, kein gesonderter Lasttest erforderlich oder durchgeführt.

## Nutzerupload und Rückweg

Diese vier Dateien gemeinsam an ihren vorhandenen relativen Pfaden hochladen:

1. `app/Services/CustomerPaymentTermsService.php`
2. `app/Services/CustomerFormService.php`
3. `public/assets/admin/customer-payment-terms.js`
4. `app/Views/customers/finance.php`

Dateiliste und SHA-256: [kunden-fakturenlauf-upload.json](kunden-fakturenlauf-upload.json). Keine Migration und kein Aktivierungsschalter. Tests, synthetische Vorschau und Nachweise nicht auf den Webserver hochladen. Bei erneuter Serveränderung seit dem Vergleich vor dem Upload gezielt abgleichen; keine parallelen Änderungen überschreiben.

Nach Nutzerupload die Kundenbearbeitung normal neu laden, neue Asset-URL und beide Auswahlzustände auf Desktop/Mobil prüfen. Einen produktiven Speichertest nur mit konkret freigegebenem Testfall durchführen. Rückweg: nur diese vier Dateien aus einem unmittelbar vor Upload gesicherten Stand zurücknehmen und zwischenzeitliche Änderungen erhalten; keine Datenbank zurückspielen. Gespeichertes „pro Auftrag“ bleibt auch für den bisherigen Freitext-Leseweg verständlich.

## Sicherheit und NIS2

Der Auftrag erhält Berechtigungen, Mandantentrennung, CSRF, signierte Formulare, Versionsprüfung und Audit. Freitext wird HTML-escaped; neue Auswahlwerte serverseitig begrenzt, keine neuen Abhängigkeiten oder externen Übermittlungen. Organisatorische Zuständigkeiten, Vorfall-/Meldeprozesse und Backup bleiben im Betriebshandbuch `_manual/07-sicherheit-und-notfall.md` geregelt.

Offizielle Grundlage: [NIS2-Richtlinie (EU) 2022/2555](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de) und [NISG 2026, RIS-Fassung vom 23.10.2026](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065). Im RIS wurden Anwendungsbereich, Pflichten und § 51 zu Inkrafttreten/Übergang eingesehen; die organisationsbezogene Betroffenheit ist durch dieses Arbeitspaket nicht festgestellt. Der unmittelbare EU-Link lieferte eine technische Zugriffssperre. Keine NIS2-Konformitätsbehauptung und keine Änderung organisatorischer Pflichten.
