# OP-008: Ansprechpartner-Verwaltung über den Angebots-Einstieg

Aktueller kumulativer Routenstand: **67 offen**. Den aktuellen Routenhash und die erhaltene Kontaktcontroller-Voraussetzung enthält [Baustein-Diagnoseroute](angebots-baustein-diagnoseroute.md) / `angebots-baustein-diagnoseroute-upload.json`. Die folgenden Zahlen dokumentieren den Abschluss dieses Ansprechpartner-Pakets.

Stand 15.10.2026: in isolierter Kopie lokal geprüft und im normalen Projektordner als abgegrenztes Paket zum Nutzerupload bereitgestellt. Keine produktive Aktivierung oder Zielsystemabnahme.

## Umfang und Betriebsverhalten

GET und POST `/system/offers/contacts` führen nun deklarativ über `ContactSettingsController::offerContacts()` in die vorhandene Ansprechpartner-Verwaltung. Das Recht `offers.blocks` bleibt erhalten. Unter der vorhandenen Datenbanksperre `weconnect_contact_rollout` wird entschieden:

- Kontakt-Mandantenverwaltung aktiv: unveränderter `TenantContactSettingsController`, vorhandene vollständige Ansicht, Datenpflege und Transaktionen.
- Kontakt-Mandantenverwaltung aus oder nicht installiert, Angebots-Mandantenmodus aktiv: unverändert HTTP 403 mit der bestehenden Sperrmeldung und `Cache-Control: no-store`. Kein Rückfall auf globale Lese- oder Schreibvorgänge.
- Angebots-Mandantenmodus aus, einschließlich `APP_ENV=production`: bisherige Auswahl zwischen globaler und mandantengebundener Kontaktverwaltung. Die kanonischen `/system/settings/…`-Einstiege behalten ihr bisheriges Verhalten.

Die Schalter werden nicht geändert. Die Kontaktumschaltung und die Angebotsumschaltung sind weiterhin getrennte Betriebsfreigaben. `tenantReady` bedeutet hier, dass der Einstieg die Mandantengrenze selbst sicher durchsetzt, nicht dass eine fehlende Kontaktvorbereitung übergangen wird.

Anlage, Bearbeitung, Speicherziel, Rücksprung nach dem Speichern, Soft-Delete, Formulardaten und Darstellung bleiben erhalten. Es gibt keine neue View, kein Asset, keine Migration, keine zusätzliche Pflichtangabe und keinen neuen Berechtigungsumfang. Der komplette globale `legacyIndex()` bleibt bytegleich. Die bisherige, allgemeine Fehlermeldung bei einem Revisionskonflikt bleibt ebenfalls erhalten; HTTP 409 und eingereichte Werte bleiben verfügbar.

Routenstand **70 → 68**: 134 GET-/POST-Deklarationen, 66 `tenantReady`, 68 ohne; darunter 19 Einstellungen/Kataloge, 16 Preisanfragen und 33 weitere Angebotsobjekt-/Nebenwege. Die zwei Deklarationen gehören zu einem Ansprechpartner-Ablauf. Dies ist keine Freigabe des vollständigen Angebotsmoduls.

## Prüfungen

Arbeitskopie `/private/tmp/weconnect-offer-contact-routes-20261015`, außerhalb des Uploadordners. 13 betroffene Serverdateien vor Umsetzung und vor Bereitstellung ausschließlich lesend verglichen. Die Kontaktcontroller, Mandantendienste und vier Kontaktansichten stimmen mit dem Server-Ausgangsstand überein; die gemeinsame Routendatei enthält zusätzlich die bereits vorbereiteten Nummernkreis- und Frachtmatrix-Hinweisrouten. Der Server änderte sich zwischen beiden Abgleichen nicht.

`tests/tenant_offer_contacts_http_test.py`: **206 bestandene HTTP-Anfragen** über echten Router, Auth-/MFA-/Geräte-/CSRF-Prüfer, Controller, Views, MariaDB und Transaktionsdienste. Die Sitzungserstellung und der gemeinsame Seitenrahmen sind synthetisch; `TENANT_WORKSPACE_UI=0` in der Fixture. Drei Betriebsarten: lokaler Angebots-Mandantenmodus, lokal ausgeschalteter Modus und Produktionsmodus mit dort unwirksamem Angebotsflag.

- Vorheriger Fehler reproduziert: kanonischer Einstieg funktioniert bei aktivierter Kontaktverwaltung, Angebots-GET/HEAD/POST werden trotzdem mit 403 gesperrt.
- Vorhandene Listen-/Leerformular-/Bearbeitungsansichten beider Mandanten einschließlich Formularzielen und Navigation verglichen; nur zeitabhängige Formularsignaturen im HTML-Vergleich normalisiert.
- Anlegen über das tatsächlich ausgegebene kanonische Formularziel, Bearbeiten über direktes Angebots-POST, Neuladen gespeicherter Werte und Revisionen, Soft-Delete und Audit-Einträge geprüft.
- Fremder Mandant, fremde Kontakt-ID, manipulierte Signatur, falsches CSRF, veraltete Revision, Rollen-/Mitgliedschaftsentzug, Kontosperre und Gerätewiderruf verhindern Änderungen. Daten- und Auditvergleich bei zurückgewiesenen Aufrufen.
- Aktiver Sysadmin ohne Mitgliedschaft oder Einzelgrant darf beide Mandanten verwenden. Normaler Benutzer und Superadmin bleiben an ihre bestehenden Rechte/Mandantenzuordnungen gebunden. Rollenansicht und fehlende MFA bleiben wirksam.
- Vor der Umschaltung geöffnete unsignierte Wenzel-Formulare speichern bei unverändertem Ausgangsstand; wiederholte Speicherung nach einer Änderung kollidiert, ein fremder Mandant wird abgewiesen. Teilweise entfernte Signaturfelder gelten nicht als Altformular.
- Erzwungener Auditfehler rollt Geschäftsdaten und Revision vollständig zurück. Bei einer echten konkurrierenden Umschaltung wartet ein Speicherversuch auf dieselbe Datenbanksperre und wird nach Abschalten der Kontaktverwaltung ohne globale Schreibwirkung abgewiesen. Sperre wird auch nach Redirects/Fehlern freigegeben.
- Ausgeschaltete und fehlende Kontaktschalter bleiben im Angebots-Mandantenmodus gesperrt; die benachbarte unfreigegebene Bausteinroute bleibt gesperrt. Im ausgeschalteten/Produktionsmodus bleibt der bestehende globale Weiterleitungsweg erhalten.

Zusätzlich bestanden die vorhandene native `tenant_contact_settings_mariadb_test.php`-Regression (nur Socketpfad in der isolierten Kopie auf die lokale Testinstanz angepasst), `offer_contact_structure_test.php`, `contact_settings_delete_test.php` und die PHP-/Python-/JavaScript-Syntaxprüfungen. Die native Regression enthält unter anderem getrennte Signaturen, Auftragsmail, Abteilungsleitungen, wiederholbare Vorbereitung und transaktionale Rechteprüfungen.

`tests/tenant_offer_contacts_browser_test.js`: acht lokale Browservergleiche (1400/390 px, Liste, Neuanlage, Bearbeitung mit langen Namen und geöffneter Signaturbereich). Nach stabiler Darstellung sind beide Einstiege in allen acht Fällen pixelgleich; Desktop und Mobil zusätzlich gesichtet. Unveränderte `wc-accordion`-/Formularstruktur und lokale CSS-/UIkit-Dateien verwendet. Der gemeinsame Produktivseitenrahmen sowie dessen Editor-/Variablen-Bootstrap sind in dieser Fixture nicht eingebunden; der Vergleich belegt die unveränderte Kontaktinhaltsdarstellung, keine vollständige produktive Editor-/Headerabnahme. Alle Testdaten, Kontakte, Geräte und Sitzungen sind synthetisch. Die MariaDB ist über Marker, Eigentümer, Datenpfad, `skip_networking` und abgeschaltete Events abgesichert; zufällige Testdatenbanken werden entfernt. Keine Produktivdatenbank, kein Mailversand, kein echter Benutzer-/Gerätelogin. Kontaktbilder-/Signaturdatei-Uploads, alle übrigen Kontakt-Unterseiten, vollständige Arbeitsmandanten-/Domainanmeldung und produktive Darstellung sind nicht neu abgenommen.

Reproduktion: isolierte Kopie, lokale Instanz über `bash tools/local-test/numbering-mariadb.sh start`; dann `python3 tests/tenant_offer_contacts_http_test.py`. Der Browservergleich verwendet `tests/tenant_offer_contacts_browser_test.js`, vorhandenes Playwright/Chrome und unveränderte lokale Assets; `PLAYWRIGHT_CHROMIUM_EXECUTABLE` kann auf den installierten Browser zeigen. Tests/Nachweise nicht auf den Webserver übertragen.

## Upload, Aktivierung und Rückweg

Zwei Laufzeitdateien, in dieser Reihenfolge gemäß `angebots-ansprechpartner-routen-upload.json`:

1. `app/Http/Controller/ContactSettingsController.php`
2. `app/Http/routes.php`

Zuerst den Controller übertragen: die neue Routendatei verwendet dessen neue Methode. Der Controller ist mit der bisherigen Routendatei kompatibel. Die Routendatei enthält auch die sechs Freigaben aus den beiden Vorgängerpaketen; der neue Hash ersetzt deren Routenhash, ohne diese Änderungen zu entfernen. Vor einem späteren Upload zwischenzeitliche Server-/Projektänderungen erneut abgleichen und erhalten. Keine alten Routendateien über neuere Änderungen kopieren.

Keine neue Migration oder Aktivierung in diesem Paket. Für den lokalen Angebots-Mandantenpfad bleiben das vorhandene Kontaktschema einschließlich Migration 395, geprüfte Bestandsübernahme und aktivierte Kontaktverwaltung Voraussetzung. Dieses Paket erteilt keine Freigabe, den Kontaktschalter oder die vollständige Angebotsumschaltung produktiv einzuschalten. Der Nutzer startet den Upload; Bereitstellung, Upload und produktive Abnahme getrennt festhalten.

Rückweg ohne Datenverlust: zuerst nur beide Kontakt-Routendeklarationen auf den früheren Handler `index` ohne `tenantReady` zurückstellen; anschließend kann der zusätzliche Controller-Einstieg zurückgenommen werden. Andere Routenänderungen erhalten. Keine Datenbankrücksicherung, keine Kontakt-Neuzuordnung oder nachträgliche Umschreibung historischer Angebote/PDFs.

## Sicherheit und verbleibende Punkte

Risikogerechte Maßnahmen: keine globale Ausweichverarbeitung im Angebots-Mandantenmodus; Entscheidung unter vorhandener Umschaltsperre; aktuelle Konto-/Rollen-/Mandantenrechte, eigener Gerätezugang, MFA, CSRF, signierte Formulare, Revisionsschutz und atomarer Audit unverändert. Keine neue Abhängigkeit, externe Runtime-URL, Secrets oder Kryptografieänderung. Betrieb, Vorfälle und Wiederherstellung nach `07-sicherheit-und-notfall.md`.

Die offiziellen Rechtsquellen wurden am 15.10.2026 im vorausgehenden Nummernkreis-Paket geprüft: [NIS2-Richtlinie](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de), [NISG 2026 im RIS](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065), insbesondere Anwendungsbereich und § 51. Die Grenzen des Abrufs sind dort dokumentiert. Keine neue rechtliche Einordnung oder Behauptung einer NIS2-Konformität; organisatorische Zuständigkeiten und konkrete Betreiberbetroffenheit bleiben gesondert.

Offen: Nutzerupload und Zielsystemabnahme; vollständige Angebotsumschaltung; die im Bestand sichtbare Rücksprungaktion in `app/Views/settings/contacts.php` steht noch in `.w-actionbar`, statt gemäß `_docs/grafik-und-designregeln.md`, „Layout / Seitenstruktur“, über `page_back_action()` im gemeinsamen Kopf. Dieser reine Routingauftrag verändert keine Oberfläche. Abschlusskriterium für die getrennte Layoutabweichung: ausdrücklich freigegebener Umfang, gemeinsame Kopfaktion bei unverändertem Ziel und Desktop-/Mobilabnahme.
