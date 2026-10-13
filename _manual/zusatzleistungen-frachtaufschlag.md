# Zusatzleistungen: zusätzlicher Frachtaufschlag-Parameter

Stand: 12.10.2026. Lokal geprüft, für den Nutzerupload vorbereitet. Kein produktiver Upload, keine produktive Migration und keine Änderung operativer Leistungen oder Angebote durch den Agenten.

## Umfang

Nutzerentscheidung: „% Aufschlag auf die Frachtkosten“ als zusätzliche Auswahl neben „% der Frachtkosten“. Neuer Schlüssel: `percent_freight_surcharge`. Gemeinsame Parameterauswahl, Katalogspeicherung, Angebotsübernahme/-normalisierung, JavaScript-Preisvorschau sowie PDF-/Textausgabe unterstützen den neuen Wert einschließlich optionalem Mindestbetrag. Beispiel: `8,50 % Aufschlag auf die Frachtkosten, mind. € 25,00`.

Dies ergänzt eine Tarifart in den bestehenden Wegen. Keine neue automatische Euroberechnung, keine Umstellung alter Tarife, keine Änderung historischer Angebotskopien, Freigaben oder Versandstände. Die Kundenpreisliste übernimmt weiterhin ausschließlich feste Eurotarife; Prozentwerte werden dort nicht fälschlich zu Europreisen. Keine neuen Routen, Rechte, Abhängigkeiten oder externen Runtime-URLs.

## Zusammengehöriger Uploadumfang

1. `app/Services/OfferServiceOptionsService.php`
2. `app/Services/OfferServiceCatalogService.php`
3. `app/Services/OfferServicesSettingsService.php`
4. `app/Views/OfferServiceOptionsRenderer.php`
5. `app/Views/settings/services.php`
6. `app/Views/offers/service-options/additional-transit.php`
7. `public/assets/admin/offer-service-options.js`
8. `_database/migrations/404_offer_service_freight_surcharge.sql`

Manifest: `zusatzleistungen-frachtaufschlag-upload.json`. Drei neue Regressionstests, diese Dokumentation und `CHANGELOG.md` gehören zur Übergabe. Keine `.env`, Zugangsdaten oder Testdatenbank hochladen. Eine Uploadliste begrenzt einen allgemeinen Projekt-/Git-Upload nicht automatisch; parallele Pakete separat erhalten.

## Migration, Cache und Rückweg

Vollständiges Dateipaket vor erstmaliger Verwendung übertragen. Der Schema-Kompatibilitätsweg und Migration 404 enthalten dieselbe erweiterte ENUM-Menge. Beide behalten alle bisherigen ENUM-Werte und deren Reihenfolge bei; die Migration ändert keine Datensatzwerte und ist wiederholbar. Beide verwenden `ALGORITHM=INPLACE, LOCK=NONE`, damit kein stiller Rückfall auf einen sperrenden Tabellenumbau erfolgt. Kurze Metadatenlocks bleiben möglich; Produktionslast und reale Sperrzeiten sind nicht gemessen.

Nach Upload `php tools/migrate.php status` und `php tools/migrate.php migrate --dry-run` lesen. Nur den tatsächlich geprüften offenen Migrationsumfang ausführen, keine ungeprüften weiteren Migrationen. Der vorhandene automatische Schema-Kompatibilitätsweg kann das ENUM bereits beim Aufruf der Leistungsverwaltung erweitern; danach Migration 404 regulär nachführen. Keine weitere fachliche Aktivierung erforderlich.

Beide bisherigen JavaScript-Einbindungen verwenden einen Inhalts-Hash. Nach normalem Neuladen im Zielsystem den neuen Parameter, die geladene Asset-URL, Vorschau und PDF kontrollieren. Kein Hard-Reload als Ersatz für Versionierung.

Vor Upload die betroffenen Serverdateien und Datenbank regulär sichern. Vor Verwendung neuer Werte kann der abgegrenzte Dateidiff zurückgenommen werden. Nach Speicherung neuer Werte keinen alten Normalisierer oder alten ENUM-Kompatibilitätsdienst zurückspielen: neue Werte könnten verworfen werden. Kompatible Vorwärtskorrektur verwenden; ENUM und Daten erhalten, keine Datenbank pauschal zurückspielen.

Isolierte Arbeitskopie und private Ausgangssicherung: `/private/tmp/weconnect-freight-surcharge-20261012/`, Unterordner `before`, `server-before`, `server-final`, `qa`. Sie enthalten keine produktive Datenbank. Serverdateien vor Änderung und unmittelbar vor Bereitstellung per SFTP ausschließlich gelesen und mit der lokalen Basis verglichen.

## Prüfnachweise und Grenzen

- Neue PHP-/JS-Syntaxprüfungen bestanden.
- `offer_service_freight_surcharge_test.php`: gemeinsamer Katalog, erlaubter/ungültiger Schlüssel, Übernahme, tatsächliches SQLite-Speichern/Wiederladen der Angebotsdaten, ausgewählte Formoption, Null-/Leerwert, Mindestbetrag, Escaping, PDF-/Text-/Mandanten-PDF-Ausgabe und Ausschluss einer falschen Europreisübernahme bestanden.
- `offer_service_freight_surcharge_settings_test.php`: tatsächlicher Settings-Speicherdienst mit SQLite, neuer und alter Frachtparameter sowie fester Europreis, Mindestwert und Wiederladen bestanden. Berechtigungs-/CSRF-Grenzen sind kontrollierte Stubs; verweigerte Aufrufe schreiben nicht. Dies ersetzt keine vollständige Authentifizierungs-/Rollenabnahme. Zugriffswege und Guards bleiben unverändert.
- `offer_service_freight_surcharge_mariadb_test.php`: socketgebundene MariaDB 10.11 ohne Netzwerk, synthetische Datenbank; Migration, Wiederholung und zweimaliger tatsächlicher Schema-Kompatibilitätsaufruf erhalten alle Altwerte und den neuen Wert samt Preisen.
- Bestehende Renderer-, Katalogübernahme-, Sortierungs-, Settings-Struktur- und Mandanten-PDF-Regressionen bestanden. 30 Varianten der zehn bisherigen Preisarten (leer, null, befüllt) erzeugen bytegleiche Preis-, PDF-HTML- und Textausgaben vor/nach der Änderung.
- Fünf bestehende Tests scheitern identisch bereits am unveränderten Ausgangsstand: `offer_service_options_service_test.php` erwartet keine Katalogabfrage; `offer_service_pdf_minimum_test.php`, `offer_service_event_parameters_test.php`, `offer_additional_transit_test.php` und `offer_additional_transit_pdf_test.php` erwarten zusammenhängende Preisstrings trotz bestehender getrennter HTML-Ausgabe. Nicht nebenläufig umgebaut. Neue Tests prüfen den tatsächlich gerenderten Text.
- `uk-select`, `wc-accordion` und die vorhandene PDF-Tarifspalte (`pdf.table.numeric`) erhalten. Angebotskomponente bei 1440/390 px einschließlich langer Titel, Auswahl, unmittelbarer Vorschau und Speichern/Wiederladen visuell geprüft; kein horizontaler Seitenüberlauf. Einstellungsformular mit synthetischen Daten auf Desktop/Mobil geprüft. Im bestehenden schmalen Settings-Select wird der lange ausgewählte Text gekürzt; der vollständige Eintrag ist in der nativen Auswahl und Preisübersicht vorhanden. Kein Layoutumbau beauftragt.
- Bestehende Settings-Formularabweichungen (lokale Stile, schmale zweispaltige Mobilfelder und Textareas) bleiben außerhalb des Parameterauftrags. Keine neuen Styles/Editoren. Der Grafikrichtliniencheck liefert dieselben 468 Hinweise vor und nach der Änderung. Keine pauschale Designkonformitätsbehauptung.
- Beide synthetischen mPDF-Ausgaben gerendert und visuell kontrolliert: neuer Text, Mindestwert, Altparameter und lange Inhalte vollständig, Tarifspalte rechtsbündig. Textausgabe geprüft; keine neue vollständige SimplePdf-Dokumentabnahme.
- Produktive Leistungsübersicht und Parameterliste vor Umsetzung lesend aufgenommen, Rücksprung im gemeinsamen Seitenkopf vorhanden. Gemeinsamer Kopf und Navigation werden vom Diff nicht verändert. Lokale Vorschau prüft die Formularfläche, keine vollständige produktive Seitenschale. Zusätzliche Laufzeitenansicht: nur Hilfetext erweitert, nicht separat visuell abgenommen.

## NIS2 im abgegrenzten Umfang

Maßnahmen: Allowlist für den zusätzlichen Tarifschlüssel, bestehende Validierung/Escaping und Zugriffsschutz erhalten, keine neuen Secrets/Abhängigkeiten/Schnittstellen, isolierte synthetische Prüfungen, additive wiederholbare Migration, lesender Serververgleich und datenerhaltender Rückweg. Keine Änderung an MFA, Mandantenzuordnung, Audit-/Vorfallprozessen oder Backupzuständigkeiten.

Offizielle Quellen am 12.10.2026 geprüft: [NIS2, insbesondere Art. 21](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de), [NISG 2026 im RIS](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065) und [BCS: Inkrafttreten/Übergang](https://www.bundesamt-cybersicherheit.gv.at/faq/gesetzgebung.html). Nach BCS gilt die vollständige österreichische Umsetzung seit 01.10.2026; die konkrete Einrichtungsbetroffenheit hängt weiterhin vom gesetzlichen Anwendungsbereich und Betreiber ab. Keine Konformitätsbehauptung und keine organisatorische/rechtliche Einstufung durch diesen Parameterpatch. Zuständigkeiten und Meldeprozesse gemäß `07-sicherheit-und-notfall.md` bleiben beim Betrieb.

## Offene Abnahme

Nutzerupload, produktiver Migrationsnachweis und Abnahme der tatsächlich ausgelieferten Auswahl/Preisvorschau/PDF-Ausgabe sind offen. Abschluss: vollständiges Paket geladen, neue Asset-Version nach normalem Neuladen, Parameterwahl und unveränderte Bestandswerte im Zielsystem nachgewiesen. Operative Leistungen/Angebote nicht als Wegwerftest ändern; produktive Speicherung nur mit konkret autorisiertem Testfall.
