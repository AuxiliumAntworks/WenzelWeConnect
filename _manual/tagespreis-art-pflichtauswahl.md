# Tagespreis: Art ausdrücklich auswählen (15.10.2026)

## Wirkung und Umfang

In der Bausteinbearbeitung startet jede über „Relation hinzufügen“ neu angelegte Stückgut-/Teilladung-Relation bei „Art“ mit „Bitte wählen“. Das bestehende `uk-select` bleibt erhalten, ergänzt um eine leere Option, `required` und den zugänglichen Namen „Art“. Erst „Teilladung“ oder „Stückgut“ erfüllt die Pflichtauswahl. Bestehende gespeicherte Werte und bewusst duplizierte Relationen behalten ihre Art. Komplettladung, Touren, PDF-Layouts und historische Daten werden nicht verändert.

Die HTTP-Verarbeitung prüft die Auswahl nach den bestehenden Zugriffs-/CSRF-Prüfungen und vor dem Speicherdienst. Fehlende, fremde oder strukturell ungültige Werte einer übermittelten Relation ergeben HTTP 422 mit einer festen, maskierten Fehlermeldung statt stillschweigender Teilladung. Im normalen Browser verhindert die native Feldvalidierung das Absenden und erhält die Eingaben. Vorlagenladen und Übernahme einer beantworteten Preisanfrage verwenden weiterhin ihre eigenen bestehenden Datenwege; leere Bausteine ohne angelegte Relation bleiben zulässig. Die allgemeine Normalisierung historischer Daten und interner Übernahmen bleibt erhalten.

## Upload und Rückweg

Nur die drei Laufzeitdateien aus `tagespreis-art-pflichtauswahl-upload.json` gezielt übertragen, Reihenfolge: Service, Controller, View. Keine Migration, keine neue Einstellung und kein externer Dienst. Das JavaScript der Relationserstellung wird inline mit der PHP-View ausgeliefert; kein geändertes externes Asset und keine neue Assetversion erforderlich. Die tatsächliche neue Formularantwort nach normalem Neuladen kontrollieren.

Vor dem Upload die aktuellen drei Serverdateien sichern. Ein Rückweg besteht in der koordinierten Rücknahme ausschließlich dieses Dateipatches unter Erhalt zwischenzeitlicher Änderungen; keine Datenbank zurückspielen. Der Nutzer startet den Upload. Bereitstellung im Projektordner ist erfolgt; Upload und produktive Abnahme bleiben offen.

## Prüfungen

Entwicklung isoliert unter `/private/tmp/weconnect-art-choice-20261015/work`, ohne Produktiv-`.env`; synthetische SQLite-Daten. Die drei betroffenen Serverdateien vor Umsetzung und unmittelbar vor Bereitstellung lesend per SFTP mit strikter Hostschlüsselprüfung abgeglichen: jeweils identisch zum unveränderten lokalen Ausgangsstand. Authentifizierte Produktivmaske einschließlich gespeichertem Stückgutwert, Rücksprung im gemeinsamen Kopf, Aktionen und Speicherleiste lesend aufgenommen; kein produktives Speichern, Versenden oder Freigeben.

Bestanden:

- PHP-Syntax der drei Laufzeitdateien und des neuen PHP-Tests.
- `tests/offer_spot_type_choice_test.php`: fehlende/leere/ungültige/malformed Werte, beide gültigen Arten, sämtliche Speicheraktionen, leere Bausteine, Vorlagen-/Anfrageübernahme und Speichern/Neuladen über tatsächliche Datenaufbereitung.
- `tests/offer_spot_type_choice_dom_test.cjs`: gerenderte View und tatsächliches Inline-JavaScript in jsdom; leere neue Relation, native Constraint-Validierung, Auswahl, zweite neue Relation, Kopieren, Entfernen, gespeicherte Werte und genau ein Rücksprung im Header. Ausführung mit bereitstehendem jsdom über `NODE_PATH`; keine neue Laufzeitabhängigkeit.
- Bestehende Tests `offer_freight_spot_service_test.php`, `offer_freight_spot_custom_name_save_test.php` (echter Speicherdienst/SQLite/Neuladen/PDF), `spot_price_offer_transfer_test.php`, `offer_block_edit_new_structure_test.php`, `offer_block_edit_priority_layout_test.php`. Der SQLite-Speichertest meldet unveränderte, abgefangene MySQL-INDEX-Syntaxhinweise und schließt erfolgreich ab.
- Native Chrome-Sichtprüfung der isolierten echten View: neue Relation mit „Bitte wählen“; Speichern ohne Art hält das Formular an und zeigt „Wähle ein Element in der Liste aus.“ Desktop und iPhone-SE-Emulation 375 × 667. Vorhandenes weißes Auswahlfeld, Fokus und Meldung bleiben lesbar. Screenshots im Aufgabenverlauf.
- Zentraler `design-system-audit.php` erfolgreich. Der auf die View eingegrenzte Audit meldet dieselben 30 Bestandsabweichungen vor/nach dem Patch (Inline-Styles/direkte Designwerte); keine neue Abweichung. `graphics-guidelines-check.php` ausgeführt (459 repositoryweite Bestandssignale). Keine pauschale Korrektur unbeteiligter Bereiche.

## Offene Abnahme

Die Sichtprüfung umfasst das betroffene Auswahlfeld und seinen nativen Fehlerzustand; keine vollständige erneute Abnahme aller langen Formularbereiche oder aller Rollen. Der Rücksprung über `page_back_action()` bleibt unverändert und ist im gerenderten DOM im Kopf belegt; ein gesonderter visueller Mobilvergleich des Kopfes wurde nicht abgeschlossen. Die weitere native Browserprüfung wurde durch parallele Nutzerbedienung unterbrochen. Nach Nutzerupload sind geladener Stand, Auswahl/Speichern/Neuladen im konkret autorisierten Testfall sowie Desktop/Mobil im Zielsystem zu prüfen. Bis dahin keine produktive Fertigmeldung.

## Sicherheit und NIS2

Risikogerechter Umfang: Eingabeintegrität und sichere Wartung; serverseitige Positivliste statt ungefragter Klassifizierung. Bestehende Anmeldung/Geräteprüfung, Rechte, Mandantenbezüge, CSRF, fachliche Sperren und Audit bleiben im unveränderten Zugriff-/Speicherweg. Keine neuen Secrets, Berechtigungen, externen Quellen, Abhängigkeiten, Jobs oder Datenmigrationen. Organisatorische Zuständigkeiten, Backup, Vorfälle und Meldungen bleiben gemäß `07-sicherheit-und-notfall.md` beim Betrieb.

Offizielle Grundlagen am 15.10.2026 abgerufen: [NIS2-Richtlinie (EU) 2022/2555](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de), [österreichisches NISG 2026 im RIS, insbesondere §§ 24–28 und 51](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065). § 51 bestimmt das gestaffelte Inkrafttreten und Übergangsregeln; die individuelle Betreiber-/Mandantenbetroffenheit ist hier nicht abschließend festgestellt. Diese kleine technische Eingabevalidierung hängt von keiner zusätzlichen rechtlichen Einordnung ab. Keine NIS2-Konformitätsbehauptung.
