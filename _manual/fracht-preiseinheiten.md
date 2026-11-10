# Wartbare Preiseinheiten der Frachtmatrix

Stand 20.10.2026: isoliert implementiert und geprüft; Dateien im normalen Projektordner für den Nutzerupload bereitgestellt. Kein Agenten-Upload, keine Aktivierung oder produktive Abnahme des neuen Dropdowns.

## Bestätigter Umfang und Bedienung

Im Frachtformular steht **Preis der Matrix** als Feldüberschrift. Die Auswahl bezeichnet den Preis; sie rechnet weder Preise noch Mengen um. Vorgaben in dieser Reihenfolge:

- je Lademittel
- je Sendung
- je Paket
- je kg
- je kg je Sendung
- je Lademeter je Sendung

„Preis der Matrix“ ist keine Option. „Keine Angabe“ erhält den bisherigen Zustand alter Angebote ohne neue Pflichtangabe. Speichern erfolgt mit den vorhandenen Bausteinaktionen. Der bisherige separate Vorgang „Preise umrechnen“ bleibt unverändert.

Unter **Einstellungen → Bausteine & Preise → Preiseinheiten** (`/system/settings/freight-price-units`) können berechtigte Tarifadministratoren Bezeichnungen und Reihenfolge ändern, Einträge deaktivieren sowie neue Einheiten hinzufügen. Der Katalog ist wie die benachbarten Tarifstammdaten global (G). Übersicht, Desktop- und Mobilmenü verwenden den gemeinsamen `SettingsNavigationCatalog`.

Die Auswahl wird als Code und Bezeichnung im jeweiligen Angebotsbaustein gespeichert. Umbenennen oder Deaktivieren im Katalog verändert bestehende Angebote nicht. Eine inzwischen abweichende Einheit bleibt als „… (gespeichert)“ auswählbar; erst eine ausdrückliche neue Auswahl übernimmt eine aktuelle Bezeichnung. Bereits geöffnete alte Formulare ohne das neue Feld löschen keine Einheit. Gleichzeitige Änderungen am Katalog oder an der Angebotsauswahl werden über Versionswerte erkannt; Eingaben werden im vorhandenen Fehlerentwurf erhalten.

**Aktualisiert 09.11.2026:** Die Zeile erscheint jetzt in Jahres- und Tagespreisofferte, und der Import füllt das Feld aus der Preisbasis, siehe [preis-der-matrix-import.md](preis-der-matrix-import.md). Ursprüngliche Fassung: **PDF-Entscheidung des Nutzers: nur Jahresofferte.** Die gespeicherte Bezeichnung erscheint oberhalb der Frachtmatrix nur bei `pdf_layout_key=annual`. Tagespreisofferten und unbekannte Vorlagenarten erhalten keine neue Ausgabe. Die Preiszellen, Rechenlogik und rechtsbündigen numerischen Spalten bleiben unverändert. Bestehende PDFs/Archive werden nicht neu erzeugt oder überschrieben.

## Technik und Schutz

- Neue Klassen `FreightPriceUnitCatalog`, `OfferFreightPriceUnit` und `FreightPriceUnitController`, eigene Views und ein versioniertes kleines Validierungsasset. Keine Fachlogik im Frontcontroller oder Übergangs-Handler.
- Katalog in bestehender `offer_settings.setting_key=freight_price_units_json`; Auswahl in bestehendem `offer_block_instances.data_json.freight_matrix_price_unit`. Keine Migration, Laufzeit-DDL, neuen Tabellen/Spalten oder neuen Schemaprüfungen. Ohne Katalogeintrag gelten die sechs Vorgaben.
- Katalogzugriff mit `offers.tariffs`, aktueller Konto-/Rollenprüfung und gemeinsamer `SysadminAccess`-Prüfung; gewählte Rollenansicht bleibt wirksam. Schreibprüfung innerhalb kurzer Transaktion. Angebotsauswahl mit bestehendem `offers.edit`, Legacy-Betriebsfreigabe, gültigem Angebots-/Bausteinbezug und Bearbeitungssperre.
- CSRF über vorhandene Formularkomponente/Controllerprüfung; gebundene SQL-Werte; begrenzte und escaped Bezeichnungen (120 Zeichen, maximal 100 Einheiten); eindeutige Namen. Datenänderung und Audit atomar, Fehler rollen gemeinsam zurück. Keine Secrets, Provideraufrufe oder neue Abhängigkeiten.
- Formular liest den kleinen Katalog einmal, unabhängig von Matrixgröße. PDF verwendet den gespeicherten Wert ohne Katalogabfrage; erfasste Mandanten-PDFs bleiben ohne Live-Datenbankzugriff. Keine neue Arbeit je Preiszelle. Sechs synthetische Auswahl-/Speicher-/Neuladezyklen im abschließenden lokalen MariaDB-Lauf: 16,05 ms; nur lokale Funktionsmessung, keine Produktionslastmessung oder behauptete allgemeine Beschleunigung.

## Prüfungen und Grenzen

Produktivbestand vor der Änderung ausschließlich lesend aufgenommen: Angebotsliste und vorhandener Frachtablauf, Grunddaten, Matrixpreise, separate Umrechnung und Speicheraktionen. Betroffene bestehende Serverdateien vor Bereitstellung per SFTP nochmals ausschließlich gelesen. Serverdateien entsprechen der aufgenommenen Ausgangsbasis. Eine zwischenzeitliche lokale Änderung des Paket-Stücktarifs in der gemeinsamen Speicherklasse wurde erhalten und in der isolierten Kopie zusammengeführt.

Bestanden:

- `tests/freight_price_units_mariadb_test.php`: echte isolierte MariaDB über lokalen Unix-Socket, ohne Netzwerk/Event-Scheduler; zufällige synthetische Datenbank anschließend entfernt. Sechs Auswahlen speichern/neuladen, Preise unverändert, eigene Einheiten, Umbenennen/Deaktivieren, historische Snapshots, alte Formulare, parallele Änderungen, ungültige Eingaben, aktive Sysadmins ohne Einzelgrant, normaler berechtigter Benutzer, gesperrtes Konto, Rollenentzug/Rollenansicht, fremder Baustein, Mandanten-Betriebssperre, gesperrtes Angebot und Auditfehler mit Rollback.
- `tests/freight_price_units_pdf_test.php`: alle sechs Bezeichnungen; annual-only für Einzel-/Gruppenmatrix, native PDF-Engine und mPDF sowie erfassten Mandantenstand; Tagesausgabe und alte Matrizen ohne Einheit unverändert; Preiswerte erhalten. Synthetische PDF-Seiten mit `pdftoppm` gerendert und visuell geprüft. Bestehende PHP-8.5-Deprecation in `SimplePdf::text()` unverändert.
- `tests/freight_price_units_view_test.php`: leere, gespeicherte, deaktivierte und lange Einheiten, Formzuordnung, erhaltene Preisfelder/Speicheraktionen, serverseitige Pflichtfeldmarkierung, erhaltene Eingaben, Kopf-Rücksprung und Eintrag in allen drei Einstellungsdarstellungen.
- Bestehende Regressionen: Fracht-PDF-Renderer, Abmessungsquelle, Bund-PDF, PDF-Spaltenköpfe, Frachttextformular, Speicherleiste, Einstellungsrücksprung, Bausteindaten, Bundparser und Paket-Stücktarifparser.
- Gesamte geänderte Formularbereiche lokal bei 1440 × 1000 und 390 × 844 px geprüft. Gemeinsame `wc-field`/`wc-form-grid`-Komponenten und native `uk-select`/`uk-input`-Felder. Preiseinheit und Beschreibung auf Desktop nebeneinander (identische obere Eingabekante und 44 px Höhe), mobil untereinander. Keine neuen lokalen Layoutstile. Bestehende übrige Grunddaten bleiben erhalten; kein Umbau des alten Akkordeons. Rücksprung über `page_back_action()` im gemeinsamen Kopf; Speicher-/Schließen-Aktionen eigenständig erhalten. Lange Auswahltexte bleiben im nativen Auswahlfeld enthalten, der geschlossene schmale Select zeigt browserüblich nur den sichtbaren Ausschnitt.
- Pflichtfeldfehler in Einstellungen: roter Rand (`aria-invalid=true`, gemeinsame Fehlerfarbe), Meldung am Feld, Fokus und Sprung zum ersten Fehler; nach Korrektur entfernt. Desktop-/Mobilmenü mit Eintrag zwischen Lademittel und Leistungsparameter geprüft; Überblick und beide Menüs zusätzlich im DOM verglichen.
- PHP-Syntax des finalen Pakets und JS-Syntax bestanden. `graphics-guidelines-check.php`: Exit 0, 468 bestehende projektweite Hinweise. `design-system-audit.php`: erfolgreich. Keine pauschale Bereinigung bestehender Abweichungen.

Offen bis nach Nutzerupload: tatsächlich ausgelieferte Seiten inklusive normalem Asset-Neuladen, produktives Speichern/Neuladen anhand eines ausdrücklich freigegebenen Testfalls sowie Jahres-/Tages-PDF im Zielsystem. Versand, Freigaben, Kundenlink und Archiv wurden nicht produktiv ausgelöst; diese Abläufe und deren Status-/Berechtigungsbedingungen wurden nicht geändert. Keine vollständige produktive Workflow-/Designabnahme behauptet.

## Upload, Abhängigkeiten und Rückweg

**18 Auftrags-Laufzeitdateien**, exakt in `fracht-preiseinheiten-upload.json`. Zusätzlich dort **sechs bereits bereitgestellte Abhängigkeitsdateien des Paket-Stücktarifs** aufgeführt: die gemeinsame `OfferFreightSaveService.php` enthält nun beide Aufträge. Falls das Paket `frachtmatrix-paket-stueckpreis-upload.json` noch nicht vollständig hochgeladen wurde, seine sechs anderen Laufzeitdateien ebenfalls übertragen (Parser zuerst). Keine pauschalen Ordneruploads.

Anschließend zuerst die neuen Klassen/Views/JS hochladen, danach ihre bestehenden Aufrufer; Routeneintrag und Einstellungskatalog zuletzt. Zusammengehörigen Stand übertragen. Der neue JS-Pfad erhält automatisch einen Inhaltshash; kein Hard-Reload als regulärer Einführungsweg nötig. Alte Formulare bleiben kompatibel. Neue Felder erst nach vollständiger Bereitstellung verwenden. Keine Datenmigration, kein zusätzlicher Aktivierungsschalter oder Job.

Vorher die betroffenen Serverdateien sichern. Rückweg nur mit den gesicherten, zueinander passenden Dateien; keine Datenbank zurückspielen. Gespeicherte JSON-Auswahlen und Katalogwerte erhalten und nicht entfernen. Nach zwischenzeitlichen weiteren Änderungen gezielt zusammenführen statt alte Gesamtdateien blind zurückzuspielen. Vor späterem Upload nach längerer Wartezeit erneut Server-/Projektstand vergleichen.

Tests, Vorschau-Router, lokale Datenbank-Startdatei und Nachweise sind Entwicklungsmaterial und benötigen keinen Runtime-Upload. Der Router verwendet nur synthetische Daten und darf nicht produktiv installiert werden. Lokale Arbeitskopie: `/private/tmp/weconnect-price-units-20261020`. Nachweise im Projekt unter `_manual/nachweise/fracht-preiseinheiten-20261020/`.

## Sicherheit / NIS2

Im Auftragsumfang sichere Wartung, Zugriffsschutz, Mandantengrenzen/Betriebssperre, Datenintegrität, atomare Protokollierung, Verfügbarkeit und Rückweg berücksichtigt und wie oben geprüft. Keine Änderungen an Anmeldung, Geräte-/MFA-Regeln, Versand oder organisatorischen Meldewegen. Betriebszuständigkeiten und rechtliche Betroffenheit bleiben gemäß `07-sicherheit-und-notfall.md` gesondert einzuordnen; Code allein erfüllt diese Pflichten nicht. Keine NIS2-Konformitätsbehauptung.

Offizielle Grundlagen am 20.10.2026 herangezogen: [Richtlinie (EU) 2022/2555](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de) und [österreichisches NISG 2026, konsolidierte RIS-Fassung](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065). Dieses begrenzte Wartungspaket trifft keine neue Entscheidung über den Unternehmens-Anwendungsbereich.
