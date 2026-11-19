# Schutz vor abgeschnittenen Formularen (13.11.2026)

## Anlass und belegte Ursache

Im Intermodal-Baustein ließen sich nur 21 Relationen speichern. Ursache: PHP `max_input_vars` stand produktiv auf 1.000.
PHP verwirft alle Formularwerte über dieser Grenze **ohne Fehler**, das Speichern übernimmt dann einen unvollständigen Stand.

Nachweis (lesend, Angebot 951, Baustein 13610, gespeichert 13.11.2026 11:30):
- 21 Relationen gespeichert; Relationen 1–20 vollständig.
- Relation 21 (Terminal 3 → 27) mitten im Formular abgeschnitten: enthaltene Leistungen, Ladungssicherung,
  Besonderheiten und „Merkmale im PDF“ fehlen. Eine 22. Relation erreicht den Server nicht.
- Lokaler Test mit PHP 8.5: PHP zählt alle Name/Wert-Paare (auch gleichnamige) und schneidet nach 1.000 ab.

Die Grenze hängt an der Gesamtzahl der Formularwerte (je Intermodal-Relation rund 50–60), nicht an der Relationszahl.

## Maßnahmen

1. **Servereinstellung** (Nutzer, 13.11.2026): `max_input_vars = 10000` in Plesk. Vom Agenten nicht nachgeprüft
   (Lesezugriff auf die PHP-FPM-Einstellungen nicht verfügbar); Nachweis über das nächste Speichern von Angebot 951.
   Nachtrag 13.11.2026: Speichern um 11:56 (Wiener Zeit) über `weconnect.wecombi-intermodal.com` noch abgeschnitten (Handler
   damals FastCGI). Nach erneuter Anpassung durch den Nutzer: Speichern um 11:59:16 mit 22 Relationen lesend in der Datenbank
   bestätigt. Der tatsächlich wirksame Wert selbst ist weiterhin nicht ausgelesen.
2. **Serverprüfung** `App\Security\InputLimitGuard` (Nutzerentscheidung: alle Mandanten, Browser + Server):
   - Aufruf in `verify_csrf()` (`app/Helpers/helpers.php`) **vor** der CSRF-Prüfung, also vor Routing und jeder Speicherung.
     So meldet ein abgeschnittenes Formular, dem das CSRF-Feld fehlt, die richtige Ursache.
   - Erkennung: PHP-Startwarnung „Input variables exceeded“; zusätzlich bei urlencoded Zählung der Wertepaare im Rohinhalt
     (blockweise, bricht nach Überschreiten ab); bei multipart konservativ „Werte + Dateien ≥ Grenze“.
   - Folge: HTTP 413, Klartextmeldung, nichts gespeichert. Protokollzeile im PHP-Fehlerlog mit Grenze, Pfad und Benutzer-ID,
     ohne Formularinhalte.
   - GET-, HEAD-, OPTIONS- und JSON-Anfragen werden nicht geprüft.
3. **Browserprüfung** `public/assets/admin/input-limit-guard.js`, zentral über `App\Admin\Layout` (Inhaltsversion,
   Grenze aus `ini_get('max_input_vars')` als `data-max-input-vars`):
   - Zählt beim Absenden eines POST-Formulars die Werte wie der Server (`FormData`, inkl. Absende-Button).
   - Über der Grenze: Absenden angehalten, rote Systemmeldung „Formular zu groß“ (bestehende Komponente `WenzelToast`,
     30 s), Seite und Eingaben bleiben stehen. Auch `form.submit()` (z. B. nach Editor-Übernahme) wird geprüft.
   - Seiten ohne Admin-Layout (z. B. öffentliche Formulare) sind nur durch die Serverprüfung geschützt.

Keine Designänderung: Es wird nur die bestehende Systemmeldung verwendet. Keine Datenbankänderung, keine Migration.

## Prüfungen (lokal)

- `php tests/input_limit_guard_test.php`: 20 Prüfungen, darunter echte HTTP-Anfragen gegen den PHP-Server mit
  `max_input_vars=20` (urlencoded, multipart, CSRF-Feld am Ende abgeschnitten). Ergebnis: bestanden.
- `node tests/input_limit_guard_browser_test.cjs` (Playwright, Desktop 1440 und Mobil 390): Anhalten über der Grenze,
  Eingabe bleibt, `form.submit()` angehalten, GET-Formulare unberührt, genau an der Grenze wird gesendet. Ergebnis: bestanden.
- Sichtprüfung der Meldung mit den echten Admin-Stylesheets auf Desktop und Mobil (Screenshots im Nachweisordner).
- Bestandstests `security_csrf_shared_test.php`, `admin_csrf_session_recovery_test.php`, `composer check`: bestanden.
  `monolith_growth_guard_test.php` ist rot wegen `app/Services/OfferStatusService.php`; diese Datei ist nicht Teil dieses
  Pakets (vorbestehender Stand).

Nicht durchgeführt: Prüfung in der vollständigen lokalen Weboberfläche (gemeinsame Instanz 8088 wird von anderen Sitzungen
genutzt) und produktive Abnahme.

## Grenzen

- multipart-Formulare mit genau `max_input_vars` Werten werden vorsichtshalber abgelehnt (bei 10.000 praktisch ohne Bedeutung).
- Per `fetch` gesendete Formulare werden nur serverseitig geprüft; die aufrufende Seite zeigt dann ihre übliche Fehlermeldung.
- Bereits abgeschnitten gespeicherte Daten (Angebot 951, Relation 21) werden nicht automatisch repariert, sondern müssen
  im Formular ergänzt werden.

## Upload

Manifest `_manual/formular-feldgrenze-upload.json`. Reihenfolge: zuerst die beiden neuen Dateien, dann `helpers.php` und `Layout.php`.
Sicherung: `../WeConnect-Sicherungen/20261113-formular-feldgrenze/` (aus Git-HEAD, Serverstand per Hash gleich HEAD).

Nach dem Upload prüfen: Seite normal neu laden, im Quelltext `input-limit-guard.js?v=…` mit `data-max-input-vars="10000"`
vorhanden (bestätigt zugleich die Servereinstellung); Angebot 951 mit 22 Relationen speichern und vollständig wieder laden.
