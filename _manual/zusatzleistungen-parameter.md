# Zusatzleistungen: Aviso und Zeitfensterbuchung

Stand: 08.10.2026. Lokal geprüft und zum Nutzerupload bereitgestellt; kein Upload und keine produktive Migration durch den Agenten.

## Änderung und Uploadumfang

Im gemeinsamen Parameterkatalog stehen zusätzlich `per_aviso` („je Aviso“) und `per_time_slot_booking` („je Zeitfensterbuchung“) zur Verfügung. Beide sind feste EUR-Aufpreise. Auswahl im Leistungskatalog und Angebotsformular, Normalisierung, Angebotskopie, Preisvorschau, PDF-/Textausgabe und Übernahme in Kundenpreislisten erhalten die jeweilige Einheit. `per_booking` („je Buchung“) bleibt unverändert. Keine automatische Umstellung bestehender Leistungen oder Angebote.

Sechs zusammengehörige Laufzeit-/Migrationsdateien:

- `app/Services/OfferServiceOptionsService.php`
- `app/Services/OfferServiceCatalogService.php`
- `app/Services/CustomerPriceListService.php`
- `app/Views/OfferServiceOptionsRenderer.php`
- `public/assets/admin/offer-service-options.js`
- `_database/migrations/401_offer_service_aviso_time_slot.sql`

Tests: `tests/offer_service_event_parameters_test.php` und `tests/offer_service_event_parameters_mariadb_test.php`. Prüfsummen: `zusatzleistungen-parameter-upload.json`. Dokumentation und Changelog gehören zur Übergabe. Der normale Git-gesteuerte Upload kann daneben weitere bereits vorhandene Projektänderungen übertragen; diese Liste filtert ihn nicht.

## Migration und Rückweg

Vollständiges Dateipaket einschließlich `OfferServiceCatalogService.php` vor Nutzung der neuen Auswahl übertragen. Der vorhandene Schema-Kompatibilitätsweg darf den ENUM danach nicht mehr auf den alten Umfang zurücksetzen. Migration 401 hängt die beiden Werte an, erhält alle bisherigen Werte und deren Reihenfolge und ist wiederholbar. `ALGORITHM=INPLACE, LOCK=NONE` verhindert einen stillen Rückfall auf einen sperrenden Tabellenumbau; kurze Metadatenlocks bleiben möglich. Auf der isolierten MariaDB 10.11 mit Bestandswerten und Wiederholung geprüft, Produktionslast/Sperrzeit nicht gemessen.

Nach Nutzerupload offenen Migrationsstand mit `php tools/migrate.php status` und `php tools/migrate.php migrate --dry-run` prüfen, dann ausschließlich den geprüften offenen Umfang über den regulären Migrationsweg ausführen. Keine ungeprüften älteren Migrationen mit ausführen. Keine Bestandsdatenmigration und kein weiterer Aktivierungsschalter nötig. Der bestehende Schema-Kompatibilitätsweg kennt dieselbe erweiterte Wertemenge.

JavaScript wird in beiden bestehenden Einbindungsstellen bereits per Inhalts-Hash versioniert. Nach normalem Neuladen im Zielsystem neue Asset-URL und beide Parameter prüfen. Operative Angebote nicht für Wegwerftests verändern.

Sicherung: `/private/tmp/weconnect-service-parameters-1d2dtkxt/before/`, lesender Serverstand unter `server/`. Vor erstmaliger Verwendung ist eine Wiederherstellung des gesicherten Dateipakets möglich. Nach Speicherung neuer Werte keinen alten Katalog-Schemadienst oder alten Normalisierer zurückspielen: Er könnte die neuen Werte verlieren oder ablehnen. Stattdessen kompatible Vorwärtskorrektur; ENUM-Werte und gespeicherte Daten erhalten, kein Datenbank-Restore.

## Prüfungen und Grenzen

- Produktives Zusatzleistungsformular lesend geprüft: beide Parameter fehlten, „je Buchung“ war vorhanden. Rücksprung im gemeinsamen Kopf. Fünf Laufzeitdateien vor Änderung und unmittelbar vor Bereitstellung per SFTP gelesen, jeweils bytegleich zum lokalen Ausgangsstand. Kein operativer Schreibtest.
- Isolierte SQLite-Tests: Kataloglesen/Übernahme, POST-Normalisierung, Wiederladen, ausgewählte Parameter, Nullpreis, PDF-HTML-/Textausgabe und Kundenpreislisten-Einheiten für beide Werte bestanden.
- Isolierte MariaDB: Migration mit allen bisherigen Werten, Speicherung beider neuer Werte und wiederholte Migration unter Erhalt aller Preise bestanden.
- Bestehende Renderer-, „je Buchung“-, Katalogübernahme- und Sortierungsregressionen sowie PHP-/JS-Syntax und gezielter Design-System-Audit bestanden.
- Vorbestehender Fehler: `offer_service_options_service_test.php` scheitert am erwarteten Verzicht auf Katalogabfragen bei Angebotskopien („Offer snapshot unnecessarily loaded the live service catalog.“), identisch im unveränderten Ausgangsstand und im Paket. Nicht durch diese Parameterergänzung verursacht, nicht nebenläufig geändert.
- Bestehende `uk-select`-Auswahl und `wc-accordion` unverändert verwendet. Isoliert Desktop und 390-px-Mobilansicht, beide Auswahlen, unmittelbare Preisvorschau und Speichern/Wiederladen geprüft; mobil kein horizontaler Überlauf. Kopf-Rücksprung erhalten. Keine CSS-/Layoutänderung.
- PDF-HTML und Text fachlich geprüft; keine neue gerenderte PDF- oder vollständige produktive Formularabnahme. Unbeteiligte Feld-/Editor- und Layoutabweichungen wurden nicht umgebaut.

Offen: Nutzerupload, produktiver Migrationsnachweis und Abnahme der tatsächlich ausgelieferten Auswahl/Preisvorschau/PDF-Ausgabe. Abschluss nach normalem Neuladen mit neuer Asset-Version und Prüfung beider Parameter im Zielsystem; keine produktiven Testschreibvorgänge ohne konkreten Testfall.
