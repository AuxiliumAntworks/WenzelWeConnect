# Mailkopf: Logos aus Design → Medien vorschlagen

Stand: 09.11.2026. Nachtrag zu [mailkopf-logoauswahl.md](mailkopf-logoauswahl.md).

## Ausgangslage (lesend in Produktion festgestellt)

Die Auswahl „Hochgeladenes Logo für den Mailkopf“ unter `/system/settings/mail` ist seit 06.10.2026 online, wurde aber nicht angezeigt. `TenantMailHeaderLogoService::ready()` verlangte den Abschlussmarker `tenant_brand_media_legacy_assignment` (id=1). Die Tabelle ist online leer, weil `tools/backfill-tenant-brand-media.php --apply` nie ausgeführt wurde.

Der Backfill wird ausdrücklich **nicht** ausgeführt (Nutzerentscheidung 09.11.2026). Er würde die Medienwerte des Grundwertprofils leeren. Das hätte diese Folgen:

- WeCombi (3) verlöre geerbte PDF-Briefpapiere (Angebot, Kundendokument, Folgeseite, Bericht, Kooperation), Icon, Favicon, Login-Hintergrund sowie die PDF-Abhol- und Zustell-Icons.
- GlobalMind (2) verlöre Login-Hintergrund und die PDF-Abhol- und Zustell-Icons.

## Änderung

Geändert wird nur `app/Services/TenantMailHeaderLogoService.php`:

- `ready()` setzt den Marker nicht mehr voraus, nur noch den Designschalter und die vier Tabellen.
- Fehlt der Marker, bietet `choices()` nur Logos aus dem **eigenen** Designprofil des Mandanten an. Geerbte Grundwert-Logos (Altbestand Wenzel) werden nicht angeboten. In der Grundwertansicht (Mandant 0) erscheinen deshalb keine Vorschläge.
- `save()` prüft gegen dieselbe Liste. Ein geerbtes Grundwert-Logo lässt sich daher auch per manipulierter URL nicht veröffentlichen.
- Ist der Marker gesetzt, gilt das bisherige Verhalten unverändert, einschließlich der „(Grundwert)“-Kennzeichnung.

Unverändert bleiben: Oberfläche, Formular, JavaScript, Signatur-Logofeld, Medienablage (`TenantDesignParameterAssets`) und alle Daten. Es gibt keine Migration.

## Erwartete Anzeige online (aus Produktivdaten abgeleitet, nicht abgenommen)

Vorgeschlagen werden nur PNG und JPEG. Die Varianten „Logo“ und „Logo dunkel“ sind bei allen Mandanten SVG und erscheinen deshalb nicht.

| Mandant | Vorschlag | Feldzustand |
| --- | --- | --- |
| Wenzel (1) | „Logo für Mail – main_logo_mail-20260928121616-2d87fe09.png“ | eigener Wert (leer), Auswahl bedienbar |
| GlobalMind (2) | „Logo für Mail – …“ (PNG) | Wert geerbt: Auswahl gesperrt, bis die Quelle auf „eigener Wert“ umgestellt ist (Bestandsverhalten) |
| WeCombi (3) | „Logo für Mail – …“ (PNG) | wie GlobalMind |

Eine Auswahl wird erst beim normalen Speichern übernommen und unter `/asset/mail-header-logo?tenant=…&v=…` veröffentlicht.

## Prüfungen

- `php tests/tenant_mail_configuration_mariadb_test.php` (isolierte MariaDB) ist grün. Neu geprüft wird: Auswahl ohne Marker verfügbar, eigenes Logo angeboten, geerbtes Grundwert-Logo weder angeboten noch speicherbar, Grundwertprofil ohne Vorschläge. Die bisherigen Fälle (Marker, Zuordnung, Mandantentrennung, gesperrte Konten, Rechteentzug, Atomik) sind weiterhin grün.
- `mail_header_logo_controller_test`, `tenant_mail_settings_controller_test` und `composer check` sind grün.
- `monolith_growth_guard_test` ist rot, weil `app/Views/offers/pdf/styles.php` parallel geändert wurde. Das ist im unveränderten HEAD identisch rot und hängt nicht mit diesem Paket zusammen.
- Keine visuelle Prüfung: Die Oberfläche ist unverändert, die Darstellung der Auswahl wurde am 06.10.2026 bei 1440 und 390 Pixeln geprüft. Offen ist die Sichtprüfung online nach dem Upload.

## Upload

Siehe [mailkopf-logovorschlag-upload.json](mailkopf-logovorschlag-upload.json). Es ist eine Laufzeitdatei, es gibt keine Migration und keinen Aktivierungsschritt. Sicherung des vorherigen Stands (= Server = HEAD): `../WeConnect-Sicherungen/20261109-mailkopf-logovorschlag/`.

Rückweg: die gesicherte Datei zurückspielen. Bereits gespeicherte, veröffentlichte Mailkopf-Logos bleiben gültig, weil `published()` unverändert ist.
