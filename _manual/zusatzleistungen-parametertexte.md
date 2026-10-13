# Wartbare Texte der Leistungsparameter

Stand: 12.10.2026. Lokal geprüft und im Projektordner zum Nutzerupload bereitgestellt. Kein produktiver Upload oder produktiver Schreibtest durch den Agenten; Zielsystemabnahme offen.

## Bedienung und Wirkung

Unter **Einstellungen → Bausteine & Preise → Leistungsparameter** (`/system/settings/service-parameters`) sowie über **Leistungen → Parametertexte** lassen sich die elf vorhandenen Preisparameter zentral bearbeiten. Je Parameter gibt es eine Auswahlbezeichnung und einen Ausgabetext. `{betrag}` steht genau einmal für den formatierten Preis; „Auf Anfrage“ enthält keinen Betrag. Einzeilige Klartexte, maximal 240 Zeichen, kein HTML. Ein Texteditor ist für diese Textfelder nicht erforderlich. Technische Parameterschlüssel, Preise, Mindestbeträge, Reihenfolge und Berechnungsarten bleiben erhalten; keine neuen Preisarten werden angelegt.

Der globale Katalog gilt mandantenübergreifend wie die bestehende Leistungsdatenbasis. Die gemeinsame Parameterauswahl wird auch von anderen Leistungsformularen verwendet. Neue Zusatzleistungsbausteine erfassen ihren Textstand beim Anlegen; neue Katalogübernahmen und über „Leistung hinzufügen“ ergänzte Zeilen erfassen die dann geltenden Texte. Diese erscheinen in Preisvorschau, PDF-HTML, mPDF und Textausgabe. Bereits gespeicherte Zeilen verwenden ihren eigenen Textstand; historische Zeilen und alte zentrale Live-Bausteine ohne Textstand behalten die bisherigen fest vorgegebenen Ausgabetexte. Eine ausdrückliche neue Katalogübernahme verwendet weiterhin die aktuellen Katalogwerte. Keine Bestandsmigration, kein Umschreiben von Archiven oder Freigaben.

Offene Formulare ohne neues Textstandfeld speichern weiterhin die bisherigen Texte. Die erfassten Texte werden zusammen mit den vorhandenen Angebotsdaten gespeichert, normalisiert und kopiert. Ein später geänderter zentraler Text rekonstruiert keine historischen Angebotsinhalte.

## Berechtigungen und Betrieb

GET und POST verwenden deklarative Routen mit `offers.services`, Login, vorhandener Modul-Betriebsfreigabe und beim Schreiben CSRF-Prüfung. Kontostatus und Rollenberechtigung werden im Speicherdienst aktuell, beim Schreiben innerhalb der Transaktion mit Sperren geprüft. Aktive globale Sysadmins benötigen keinen Einzelgrant oder Mandanteneintrag; die bewusst gewählte Rollenansicht bleibt wirksam. Bestehender Superadmin-Zugriff folgt dem vorhandenen Leistungsrecht.

Speicherung in `offer_settings`, Schlüssel `offer_service_parameter_texts`, Typ `json`. Ohne gespeicherten Wert gelten die bisherigen Texte. **Keine neue Datenbankmigration erforderlich.** Gleichzeitige Bearbeitungen werden anhand einer Revision erkannt; ein veraltetes Formular überschreibt keine neueren Texte. Änderung und Vorher-/Nachher-Protokoll (`settings.service_parameters.changed` in `audit_logs`) werden gemeinsam bestätigt oder zurückgerollt. Bei Fehlern bleiben die übermittelten Texte im Formular sichtbar. Neue Controller-/Service-/View-Struktur, keine Fachlogik im Frontcontroller oder Übergangs-Handler.

## Zusammengehöriger Uploadumfang

Alle 15 Laufzeitdateien gemeinsam bereitstellen:

- `app/Admin/SettingsNavigationCatalog.php`
- `app/Admin/SettingsNavigation.php`
- `app/Http/routes.php`
- `app/Http/Controller/OfferServiceParameterController.php` (neu)
- `app/Services/OfferServiceParameterTexts.php` (neu)
- `app/Services/OfferServiceParameterSettings.php` (neu)
- `app/Services/OfferServiceOptionsService.php`
- `app/Services/OfferBlockInstanceService.php`
- `app/Services/OfferBlockEditSaveService.php`
- `app/Views/OfferServiceOptionsRenderer.php`
- `app/Views/settings/service-parameters.php` (neu)
- `app/Views/settings/services.php`
- `app/Views/offers/service-options/row.php`
- `app/Views/offers/service-options/edit-form.php`
- `public/assets/admin/offer-service-options.js`

Prüfsummen: `zusatzleistungen-parametertexte-upload.json`. Drei neue Regressionstests, die um das zusätzliche versteckte Textstandfeld erweiterte Rendererregression, diese Dokumentation und `CHANGELOG.md` gehören ebenfalls zur Übergabe. Kein Upload der privaten Arbeitskopie, Testdatenbanken, `.env`, Zugangsdaten oder Vorschauseiten. Parallele Änderungen im Projektordner bleiben erhalten; ein allgemeiner Projektupload wird durch die Paketliste nicht automatisch begrenzt.

Keine gesonderte Aktivierung. Erst nach vollständigem Upload neue Texte speichern. Das Angebots-JavaScript wird wie bisher per Inhalts-Hash eingebunden. Nach normalem Neuladen neue Asset-URL, vollständig initialisierte Auswahl und Preisvorschau kontrollieren.

Vor Upload betroffene Serverdateien und reguläres Datenbankbackup sichern. Vor Verwendung eigener Texte kann der abgegrenzte Dateidiff zurückgenommen werden. **Nach Speicherung eigener Textstände keinen alten Normalisierer/Renderer zurückspielen:** Er würde Textstände ignorieren oder beim erneuten Speichern entfernen. Dann kompatible Vorwärtskorrektur verwenden, vorhandene Textstände und zwischenzeitliche Angebotsdaten erhalten; kein pauschaler Datenbank-Restore.

Private Arbeitskopie, Ausgangssicherung und lesende Serververgleiche: `/private/tmp/weconnect-service-parameter-texts-20261012/` (`before`, `server-before`, `server-final`, `qa`). Serverdateien vor der Bereitstellung erneut vergleichen; keine fremden Änderungen überschreiben.

## Prüfnachweise

- Produktive Leistungsseite ausschließlich gelesen: bestehende Parameter, Frachtaufschlag und Rücksprung im gemeinsamen Kopf nachgewiesen. Betroffene Bestandsdateien per SFTP lesend mit lokalem Ausgangsstand verglichen.
- `offer_service_parameter_texts_test.php`: Konfiguration, feste Schlüssel, Validierung, Null-/Leerpreise, Mindestwerte, Katalogübernahme, echte SQLite-Speicherung/Wiederladen, alte offene Formulare, Kopiernormalisierung, historische Snapshots und historische zentrale Live-Ausgabe, erfasste Texte neuer Live-Bausteine, PDF-/Text-/Mandanten-PDF-Ausgabe und Escaping bestanden.
- `offer_service_parameter_block_test.php`: tatsächliche neue Bausteinanlage erfasst die Texte aus der übergebenen Datenbank, spätere Einstellungsänderungen verändern sie nicht, Aufrufertransaktion bleibt wirksam.
- `offer_service_parameter_settings_mariadb_test.php`: socketgebundene MariaDB 10.11 ohne Netzwerk, ausschließlich synthetische Datenbank. Tatsächliches Speichern/Wiederladen, Sysadmin ohne Einzelgrant, berechtigter und unberechtigter Benutzer, gesperrter Sysadmin, Rollenentzug, Rollenansicht, veraltete Revision und atomarer Rücklauf bei Auditfehler bestanden.
- Bestehende Renderer-, Katalogübernahme-, Frachtaufschlag-/Settings-, Bausteinanlage-, Angebotskopie-, Einstellungsnavigation- und Mandanten-PDF-Regressionen bestanden. Die Angebotskopieregression meldet bekannte unvollständige Kontakt-Fixture-Spalten, endet erfolgreich. PHP-/JS-Syntax und Design-System-Audit bestanden.
- Vorbestehender Fehler `offer_service_options_service_test.php`: „Offer snapshot unnecessarily loaded the live service catalog.“ Im unveränderten Projektstand und im Paket identisch; nicht nebenläufig geändert.
- Neue View verwendet `wc-section`, `wc-form-grid`, `wc-field` und vorhandene Buttons; Rücksprung über `page_back_action()` im gemeinsamen Kopf. Die neue Seite ist gezielt von der automatischen zusätzlichen Einstellungs-Rücksprungaktion ausgenommen; Regression gegen doppelte Rücksprünge. Gesamte neue Formularfläche lokal bei 1440 und 390 px visuell geprüft; 22 Felder, gleiche Desktop-Eingabekanten und 44-px-Höhen, mobil einspaltig ohne horizontalen Überlauf. Lange bestehende Werte bleiben innerhalb der einzeiligen Eingaben horizontal bearbeitbar; der Ausgabetext steht zusätzlich vollständig im Beispiel. Ungültiger Ausgabetext erzeugt eine sichtbare Fehlermeldung unter Erhalt der Eingabe.
- Neuer Einstieg „Parametertexte“ in der bestehenden Leistungsverwaltung auf Desktop und Mobil visuell geprüft; kein horizontaler Seitenüberlauf. Der bestehende Kopf wird durch den Diff nicht geändert.
- Synthetische Angebotsvorschau Desktop/Mobil: neuer Avisotext und alte Bestandsleistung nebeneinander, Preisänderung und Speichern/Wiederladen geprüft. Bestehendes `wc-accordion` und Inhalts-Hash erhalten. Vorschauhülle und Speichersitzung sind isolierte Fixtures; kein vollständiger produktiver End-to-End-Nachweis.
- Beide mPDF-Wege mit neuen und alten Texten sowie langen Ausgabetexten gerendert und als PNG visuell geprüft. Vollständige Texte, unveränderte Tabellenstruktur und rechte Tarifausrichtung. SimplePdf-Textbasis geprüft; kein zusätzlicher vollständiger SimplePdf-Dokumenttest.
- Grafikrichtliniencheck: unverändert 468 Bestandshinweise. Bestehende lokale Stile/Textareas und andere unbeteiligte Abweichungen der Leistungsverwaltung bleiben außerhalb dieses Textpflegeauftrags; keine pauschale Designkonformität behauptet.

## NIS2 im Arbeitspaket

Risikogerechte Maßnahmen: feste Schlüssel-Allowlist, begrenzte Klartexte mit definierter Betragsvariable, Escaping, bestehende Login-/Geräte-/CSRF-Grenzen, aktuelle Berechtigungsprüfung, atomare Änderungsprotokollierung, Schutz gegen paralleles Überschreiben, Erhalt historischer Daten und kompatibler Rückweg. Keine neuen externen Runtime-URLs, Abhängigkeiten oder Secrets; keine Änderungen an MFA, Mandantenmitgliedschaften, Versand, Vorfall- oder Backupzuständigkeiten.

Offizielle Grundlagen: [NIS2, insbesondere Artikel 20, 21 und 23](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de), [NISG 2026 im RIS](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065). Am 12.10.2026 bestätigt die [BCS-Information zu Inkrafttreten und Übergang](https://www.bundesamt-cybersicherheit.gv.at/faq/gesetzgebung.html) die vollständige Geltung ab 01.10.2026; EUR-Lex/RIS waren im erneuten Abruf technisch nicht direkt lesbar. Die konkrete Einrichtungsbetroffenheit und organisatorische Meldepflichten bleiben betreiberbezogen zu klären, siehe `07-sicherheit-und-notfall.md`. Keine Konformitätsbehauptung durch diesen Patch.

## Offene Abnahme

1. Nutzerupload des vollständigen Pakets.
2. Zielsystem nach normalem Neuladen lesend prüfen: neuer Einstellungslink in Übersicht und Desktop-/Mobilmenü, gemeinsamer Rücksprung, neue Asset-Version und Texte in der Auswahl.
3. Produktive Speicherung, Angebots-/PDF-Abnahme erst anhand eines konkret autorisierten Testfalls. Keine operativen Angebote als Wegwerftests ändern. Vollständige produktive Seitenschale und Menüvarianten sind noch nicht visuell abgenommen.

Abschluss erst nach dieser Zielsystemabnahme; lokal geprüft und bereitgestellt ist nicht gleich produktiv aktiviert oder abgenommen.
