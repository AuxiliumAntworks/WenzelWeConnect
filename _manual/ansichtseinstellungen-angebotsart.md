# Persönliche Angebotsart – Ergänzung der Ansichtseinstellungen

Stand 13.10.2026: lokal geprüft und im normalen Projektordner zum Nutzerupload bereitgestellt. Kein Upload durch den Agenten; die produktive Abnahme dieser Ergänzung steht aus. [Exakte vier Dateien mit Prüfsummen](ansichtseinstellungen-angebotsart-upload.json).

## Verhalten

Ansichtseinstellungen → **Angebote → Angebotsart bei neuen Angeboten** bietet „Keine Vorauswahl“, „Jahresofferte“ und „Tagespreisofferte“. Die Vorgabe gehört zum angemeldeten Benutzer und gilt mandantenübergreifend. Gespeichert wird der Profiltyp, nicht eine fremde oder feste Datenbank-ID. Beim Öffnen eines neuen Angebots wird ausschließlich eine aktive Vorlage aus der bereits für den jeweiligen Mandanten aufbereiteten Auswahl verwendet. Nicht verfügbare Vorgaben führen zu keiner automatischen Auswahl; die normale Pflichtauswahl im Angebot bleibt bestehen.

Die Vorgabe wirkt nur beim erstmaligen GET eines neuen Formulars. Bereits gespeicherte Angebote, Kopien und Versionen behalten ihre Zuordnung. POST-Eingaben und Fehlerwiederanzeigen werden nicht überschrieben. Ein persönlicher Standard schränkt die manuelle Vorlagenwahl nicht ein. Angebotsbausteine, PDF-Layouts, Freigaben, Versand und Archive ändern sich durch das Speichern dieser Einstellung nicht.

Bestehende Listenlängen und Filter bleiben unverändert. Ein noch geöffnetes altes Einstellungsformular ohne das neue Feld erhält die inzwischen gespeicherte Angebotsvorgabe. Kein genereller Standard wird allen Benutzern zugewiesen.

## Upload und Betrieb

Die vier PHP-Dateien aus der Uploadliste als zusammengehöriges Paket übertragen: zuerst `UserViewPreferenceService.php`, dann Controller, Einstellungsansicht und `OfferFormDataService.php`. Vorher jeweilige Serverdateien privat sichern. Die beiden lesenden Abgleiche bestätigten für diese Dateien Übereinstimmung mit dem lokalen Ausgangsstand. Bei späterem Upload auf zwischenzeitliche Änderungen prüfen. Keine Gesamtordnersynchronisierung.

**Keine neue Migration.** Verwendet wird die vorhandene Tabelle `user_preferences` aus Migration 299, Schlüssel `view.offer_pdf_template` mit den Werten leer/`annual`/`daily`. Für die tatsächliche Angebotsvoreinstellung muss das vorausgehende PDF-Vorlagenpaket einschließlich Migration 414 vollständig installiert sein. Diese Ergänzung ersetzt dessen Version von `OfferFormDataService.php`; beim gemeinsamen Upload diese neuere Datei zuletzt verwenden. Das alte Paket nicht darüber zurückkopieren.

Keine neuen Assets, externe Runtime-URLs, Abhängigkeiten oder Jobs. Bestehende Asset-Versionierung bleibt unverändert. Nach Upload normal neu laden; neue Auswahl und tatsächliche Komponenteninitialisierung im Zielsystem prüfen. Mit einem ausdrücklich autorisierten Testkonto speichern/neuladen und die Vorauswahl eines neuen synthetischen Angebots überprüfen. Keine operativen Angebote für Tests verändern.

Rückweg: die vier gesicherten Dateiversionen zusammen zurücknehmen. Präferenzdaten erhalten; sie sind für den bisherigen Stand inert. Kein Datenbank-Restore und keine Rücknahme von Migration 414. Bei fehlender Präferenztabelle oder Lesefehler bleibt die bisherige manuelle Angebotswahl benutzbar; die Einstellungsseite folgt ihrer vorhandenen Fehlerbehandlung.

## Nachweise und Grenzen

- Produktive Bestandsseite lesend aufgenommen: anfangs „Seite nicht gefunden“, nach normalem Neuladen erreichbar. Desktop und Mobil sowie Rücksprung im gemeinsamen Kopf geprüft. Keine produktive Einstellungsänderung vorgenommen.
- Native isolierte MariaDB: beide Vorlagen und Rücksetzen speichern/lesen, Kontotrennung, ignorierte fremde Benutzer-ID, aktiver Sysadmin und normaler Benutzer, gesperrtes Konto, Rollenwechsel, ungültige Werte ohne Teilspeicherung, alte offene Formulare, nicht verfügbare/inaktive Vorlagen, fehlendes Schema. Bestehende Angebote und POST-Auswahlen bleiben unverändert. Eine reine Änderung der Angebotsart setzt keine Listenfilter zurück.
- Tatsächlicher Controller per lokalem HTTP: CSRF, Validierung, Speichern/Neuladen, zweite Sitzung, Kontotrennung und Listenwirkung. Nur synthetischer Login und synthetische Datenbank; produktive Authentifizierung, MFA/Geräteprüfung und Rechte unverändert.
- Syntax der vier PHP-Dateien, bestehende Angebotsdaten-/Postbackprüfungen und Design-System-Audit bestanden.
- Visuell: Originalansicht und gemeinsamer Header mit globalen Assets; Desktop 1440 px, Mobil 390/320 px, keine Vorauswahl, beide Vorlagen, Erfolgsmeldung und Speichern/Neuladen. Bestehendes `wc-section`/`wc-form-grid`/`wc-field`/`wc-select`, zwei Spalten am Desktop und eine mobil; Listenfelder fluchten, Eingabehöhe 44 px. Neuer Einzelwert nutzt eine halbe Rasterbreite. Rücksprung genau einmal über `page_back_action()`. Kein horizontaler Überlauf.

Offen: Upload und produktive Abnahme der neuen Auswahl sowie ihrer Wirkung im ausgelieferten Angebotsformular. Die lokale UI nutzt einen synthetischen Rahmen mit Original-View; die Vorbelegungslogik und Datenbankpersistenz wurden separat nativ geprüft. Keine neue produktive PDF-/Versand-/Freigabeabnahme erforderlich oder behauptet, da deren Logik und Layouts unverändert sind. Abschlusskriterium: gespeicherte persönliche Auswahl wird nach normalem Neuladen nur bei neuen Angeboten als änderbare, zulässige PDF-Vorlage angezeigt.

## Sicherheit und NIS2 im betroffenen Umfang

Bestehende Anmeldung/CSRF-Prüfung und Live-Kontoaktivität bleiben wirksam. Schreibziel ist ausschließlich das angemeldete Konto, mit Kontosperre innerhalb der vorhandenen Transaktion; Benutzer-ID aus dem Formular wird nicht verwendet. Bestehende Änderungsprotokollierung bleibt erhalten. Die Vorgabe erteilt keine Mandanten- oder Vorlagenberechtigungen. Keine neuen Secrets, Authentifizierungsausnahmen oder externen Dienste. Wiederherstellung erfolgt dateibezogen und datenerhaltend.

Die am 13.10.2026 im vorausgehenden [PDF-Vorlagenpaket](angebotsvorlagen-jahr-tag.md) dokumentierte Prüfung der offiziellen NIS2-/NISG-Grundlagen bleibt die Referenz. Keine neue rechtliche Betroffenheitsentscheidung oder Konformitätsbehauptung. Betriebliche Verantwortliche prüfen Bereitstellung und Logs; Vorfall-/Meldeprozesse bleiben gemäß [Sicherheits- und Notfallhandbuch](07-sicherheit-und-notfall.md).
