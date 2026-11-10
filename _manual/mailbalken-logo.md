# Logo für den dunklen Mailbalken

Stand: 09.11.2026. Nutzerauftrag: Ein Logo auf dem dunklen Mailbalken braucht eine eigene Variante, getrennt vom Logo für den Dark Mode der Oberfläche.

## Verhalten

- **Design → Markenmedien** hat ein neues Feld „Logo für Mail – dunkler Balken“ (Schlüssel `main_logo_mail_dark`), nur PNG/JPEG, maximal 5 MB. Die Vorschau steht auf dem festen Mailkopf-Hintergrund #111429. Wie alle Designwerte gilt es je Mandant, mit eigenem Wert oder vom Grunddesign geerbt.
- **Systemmails:** Ist unter Einstellungen → Mail „Logo-URL Mailkopf“ leer, zeigt der dunkle Kopfbalken automatisch dieses Logo des Versandmandanten. Eine eingetragene URL hat weiter Vorrang. Fehlt das Logo, gilt das bisherige Verhalten (bei Wenzel die Ersatzkette, bei anderen Mandanten ein leerer Balken).
- **Mailkopf-Auswahl:** Das Logo erscheint als erster Vorschlag „Logo für Mail – dunkler Balken – …“.
- **Öffentlich abrufbar** ist nur diese Variante, und zwar über `/asset/mail-logo?tenant=<id>&variant=dark&v=<sha256>`. Andere Designmedien und andere Mandanten bleiben darüber unerreichbar. „Logo für Mail“ (ohne `variant`) bleibt unverändert.
- Nur im Mandantendesign (`TENANT_DESIGN_PARAMETERS=1`, online aktiv). Im alten Designweg erscheint die Kachel nicht.

Bewusst unverändert bleiben „Logo für Mail“ (z. B. Signatur), „Logo dunkle Navbar“, der Hinweistext auf der Mail-Einstellungsseite, die Mailvorlage selbst und alle Daten. Es gibt keine Migration.

## Anordnung (Nutzerentscheidung 09.11.2026)

Die Kachel steht in der unteren Reihe neben Login-Hintergrund und Website-Icon. Diese Reihe wechselt von zwei auf drei Spalten (`wc-design-grid--three`, bis 800 px zwei Spalten, bis 560 px eine Spalte). Die obere Viererreihe ist unverändert. Hintergrund und Bildmaße liegen als Modifier `wc-design-upload__preview--mail-dark-bar` in `design-settings.css`, nicht inline. Die CSS-Datei wird mit Inhalts-Hash eingebunden.

## Prüfungen

- MariaDB (isoliert): Registrierung, SVG wird abgelehnt, PNG gespeichert, mandantengetrennte öffentliche Variante, fremde Mandanten und Schlüssel abgewiesen, Standardvariante liefert nie das dunkle Logo, Vorschlag in der Mailkopf-Auswahl, automatische Verwendung bei leerer URL einschließlich gerendertem Mail-HTML, URL hat Vorrang, kein Mailversand. Designparameter-Test grün.
- Weitere betroffene Tests und `composer check` sind grün. Die bekannten roten Tests sind am unveränderten HEAD identisch rot.
- Sichtprüfung lokal (Harness mit echter View und echtem CSS, Chrome) bei 1440, 1100 und 390 px, leer und befüllt, mit langem Dateinamen. Die Oberkanten der Kacheln und Vorschauen fluchten, es gibt keinen Überlauf im Medienbereich. Grenze: ohne vollständiges Layout und UIkit-JavaScript; die Dateiauswahl erscheint daher ungestylt. Nachweise: `_manual/nachweise/mailbalken-logo-20261109/`.
- Design-Audit: drei Hinweise wie im unveränderten Stand, keine neuen.

Offen: Sichtprüfung online nach dem Upload. Die Logos lädt der Nutzer je Mandant hoch.

## Upload und Rückweg

Siehe [mailbalken-logo-upload.json](mailbalken-logo-upload.json). Die **Reihenfolge ist verbindlich**: `SystemMailTemplateService.php` nicht vor `TenantMailLogoService.php`. Sicherung: `../WeConnect-Sicherungen/20261109-mailbalken-logo/` (SHA-256-Liste). Rückweg: gesicherte Dateien zurückspielen, `SystemMailTemplateService.php` zuerst. Bereits hochgeladene Logos bleiben als Designwert gespeichert und sind danach nur nicht mehr in Verwendung.
