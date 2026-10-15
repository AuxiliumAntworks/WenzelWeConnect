# Lagerstandorte: Adresse und kompakte Anlieferzeiten

Stand: 15.10.2026. Lokal geprüft und für den Nutzerupload bereitgestellt; noch nicht hochgeladen oder im Zielsystem abgenommen.

## Bedienung und Umfang

Unter Einstellungen → Lagerlogistik besitzt jeder Eintrag im Bereich „Lagerstandorte und Auftragsmail“ zusätzlich **Straße**, **PLZ** und **Ort**. Alle drei Angaben sind optional. PLZ bleibt Text, einschließlich führender Nullen. Vorhandene Standorte beginnen ohne automatisch ermittelte Adresse. Externe Lagerorte behalten ihr vorhandenes freies Adressfeld.

Die Anlieferzeiten verwenden pro Wochentag eine kompakte Zeile. Der Plusbutton neben dem Tagesstatus fügt ein Zeitfenster hinzu; der Papierkorb entfernt das jeweilige Zeitfenster. Beide verwenden die gemeinsamen 44-px-Iconbuttons mit Beschriftung für Hilfstechnologien und Tooltip. Bei schmalen Ansichten umbrechen die Uhrzeitfelder und Aktionen. Unverändert: Montag bis Freitag, „Noch nicht festgelegt“, „Anlieferung möglich“, „Geschlossen“, mehrere Zeitfenster, Überschneidungsprüfung und die bestehende gemeinsame Speicheraktion. Die kompakte Darstellung gilt auch für die Anlieferzeiten externer Lagerorte auf derselben Seite.

Die Adressfelder verwenden `wc-form-grid`/`wc-field`; Lagerkarten bleiben `wc-accordion`. Zeitzeilen nutzen vorhandene UIkit-Raster und gemeinsame Formular-/Iconbutton-Klassen. Keine neue CSS-Datei oder globale Stiländerung. Keine Änderung an Angebots- oder PDF-Layouts und keine automatische Adressübernahme in gespeicherte Angebote.

## Speicherung, Rechte und Kompatibilität

`street`, `postal_code`, `city` werden additiv im vorhandenen `locations_json` des jeweiligen `tenant_warehouse_catalogs` gespeichert. Keine Migration und kein neuer Aktivierungsschalter. Nur Zeichenketten bis 1000 Byte ohne Steuerzeichen; HTML-Sonderzeichen werden bei der Ausgabe maskiert. Leere Werte dürfen ausdrücklich gespeichert werden. Bereits offene alte JSON- oder Textformulare ohne die neuen Felder erhalten die gespeicherten Adressbestandteile bei unverändertem Standortnamen. Bestehende Revisionskonflikte verhindern das Überschreiben zwischenzeitlicher Änderungen. Standortnamen bleiben der vorhandene Zuordnungsschlüssel; keine neuen IDs oder fachlichen Namensregeln.

Unverändert bleiben deklarative Route/`settings.manage`, CSRF und Mandantenprüfung im Controller sowie aktuelle Konten-/Rollen-/Sysadmin-Prüfung innerhalb der Speichertransaktion. Katalogänderung und Audit bleiben atomar. Keine produktiven Testschreibvorgänge.

## Upload und Rückweg

Das Uploadmanifest `lagerstandorte-adresse-kompakt-upload.json` nennt die vier Laufzeitdateien mit SHA-256. Alle stehen im normalen Projektordner an ihren vorgesehenen Pfaden. Zusammengehöriges Paket; Upload durch den Nutzer. Empfohlene Reihenfolge:

1. `app/Services/WarehouseDeliveryHours.php`
2. `app/Tenancy/TenantWarehouseCatalogSettings.php`
3. `public/assets/admin/warehouse-location-settings.js`
4. `app/Views/settings/warehouse-location-card.php`

Der unveränderte Aufrufer `warehouse-logistics.php` versieht das JavaScript bereits mit einem Inhalts-Hash. Nach Upload bei normalem Neuladen die neue Asset-URL, vollständige Initialisierung und Darstellung prüfen. Keine Datenbankmigration, keine Abmeldung, keine Wartungssperre. Die bekannten Risiken nicht atomarer Einzeldateiübertragungen aus dem Deployment-Handbuch gelten weiter.

Sicherung und Serververgleich: vor und unmittelbar vor Bereitstellung die vier Dateien sowie View-Aufrufer und Controller ausschließlich lesend per SFTP verglichen; identisch mit dem lokalen Ausgangsstand. Originale und Prüfarbeitskopie liegen unter `/private/tmp/weconnect-warehouse-address-20261015/`. Vor einem späteren Upload erneut prüfen, falls zwischenzeitlich andere Änderungen erfolgen.

Bei einem Darstellungsproblem nur View und JavaScript gemeinsam auf die gesicherte Vorfassung zurücksetzen; die neuen Parser-/Speicherdateien beibehalten, damit inzwischen erfasste Adressen auch bei Speicherungen durch alte Formulare erhalten bleiben. Kein pauschales Datenbank-Restore. Vollständiger Backend-Rückbau erst mit eigener Prüfung der inzwischen vorhandenen Daten.

## Prüfnachweise und offene Abnahme

- `warehouse_delivery_hours_test.php`: alte Daten, Tageszustände, Zeitfenster, Adresse/JSON-Rundlauf, führende Null, Leeren, Altformulare, Typ-/Längen-/Steuerzeichenprüfung sowie sichere Ausgabe von Anführungszeichen, Umlauten und HTML-artigem Text.
- `tenant_warehouse_catalog_mariadb_test.php`: echter Speicher-/Laderundlauf in isolierter Socket-only-MariaDB, keine Änderung fremder Kataloge, Revisionskonflikte, Altformularerhalt, normale Benutzer ohne Recht, gesperrtes Konto, globaler Sysadmin ohne Einzelgrant, Rollenansicht/Rollenentzug und Audit-Rollback.
- `warehouse_address_settings_browser_test.cjs`: 1440/800/390/320 px, Feldfluchten, Abstände und Überlagerungen, leere/befüllte/lange Werte, mehrere Fenster, Hinzufügen/Entfernen, Tagesstatuswechsel, Validierung, JSON-POST gegen den echten Parser und bestehender externer Katalog. Browserlauf verwendet ausschließlich localhost und synthetische Daten.
- Bestehende Regressionen `offer_warehouse_delivery_hours_test.php`, `offer_warehouse_service_test.php`, `warehouse_catalog_runtime_test.php`, `offer_warehouse_multiple_test.php` bestanden. Syntax aller vier Laufzeitdateien geprüft.
- Screenshots der gesamten Formularfläche und Detailansichten vor/nachher visuell geprüft. Bei fünf Tagen mit je einem Zeitfenster: Desktop 616 → 428 px; 390 px 1322 → 1142 px; 320 px 1427 → 1142 px. Gemeinsame Kopf-Rücksprungaktion bleibt genau einmal sichtbar. Der Bestand erzeugt sie zentral über `SettingsNavigation::backButton()` in `Layout`; kein zusätzlicher `page_back_action()`-Aufruf, der sie duplizieren würde.
- `graphics-guidelines-check.php` ausgeführt: 459 projektweite Bestandssignale; kein neuer Stil eingeführt. Bereits produktiv vorhanden: doppelter Seitenkopf/zweite H1 und nicht editorisierte Katalog-Textfelder außerhalb der beauftragten Standort-/Zeitfläche. Keine pauschale Richtlinienkonformität; diese Bereiche sind kein Bestandteil dieses Umbaus.
- **Offen:** Upload und anschließende Zielsystemabnahme einschließlich normalem Neuladen/Asset-Hash, Desktop/Mobil und eines konkret autorisierten Speicherfalls. Lokale synthetische Tests ersetzen diese Abnahme nicht.

## NIS2-Bezug

Die [NIS2-Richtlinie, insbesondere Art. 20, 21 und 23](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de) sowie die [offiziellen österreichischen Hinweise zum NISG 2026](https://www.bundesamt-cybersicherheit.gv.at/faq/gesetzgebung.html) wurden am 15.10.2026 geprüft. Laut Behörde gilt das NISG 2026 vollständig seit 01.10.2026; die dort beschriebenen Maßnahmen sind ab diesem Zeitpunkt zu erfüllen. Die konkrete Betreiber-/Mandantenbetroffenheit bleibt gemäß `_manual/07-sicherheit-und-notfall.md` organisatorisch/rechtlich offen; dieser Auftrag ändert weder Einordnung noch Meldeprozesse.

Risikogerechte Maßnahmen dieses Pakets: additive Speicherung, serverseitige Eingabeprüfung und HTML-Escaping, Erhalt aktueller Berechtigungs-/Mandanten-/CSRF-Prüfungen, Versionsschutz, atomare Auditierung, isolierte Tests, Serverabgleich und datenverträglicher Rückweg. Keine neue Abhängigkeit, externe Runtime-URL, Berechtigung oder Geheimnisverarbeitung. Keine NIS2-Konformitätsbehauptung; betriebliche Verantwortlichkeiten, Vorfallbewertung und Meldewege bleiben beim Betreiber wie im Betriebshandbuch beschrieben.

## Folgeauftrag Land und PDF

Die Ergänzung um Länderauswahl, Adressausgabe und bündige Modulinfos in beiden PDF-Vorlagen ist unter [Lagerstandorte: Land und PDF](lagerstandorte-land-pdf.md) dokumentiert. Für den aktuellen Gesamtstand dessen Uploadliste verwenden.
