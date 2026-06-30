# v1262 · Neues Angebot ohne automatische Wenzel-Ansprechpartner

## Anlass
Beim Anlegen eines neuen Angebots wurden Innendienst und Außendienst automatisch vorausgewählt und die Option „im PDF andrucken“ war standardmäßig aktiv. Das ist fachlich nicht gewünscht.

## Änderungen
- Bei neuen Angeboten werden Innendienst und Außendienst nicht mehr automatisch vorausgewählt.
- Kunden-Standardzuständigkeiten werden beim Neuanlegen nicht mehr ungefragt in die Angebotsmaske übernommen.
- Die Checkboxen „im PDF andrucken“ für Innendienst und Außendienst sind bei neuen Angeboten standardmäßig deaktiviert.
- Ansprechpartner-Zuordnungen werden nur gespeichert, wenn der User aktiv einen Innendienst/Außendienst auswählt.
- Bestehende Angebote behalten ihre gespeicherten Ansprechpartner- und PDF-Andruck-Einstellungen.

## Technik
- Geändert: `/public/index.php`
- Keine Datenbankänderung.
- Build-ID: `v1262_offer_create_no_auto_wenzel_contacts`.

## Prüfung
- PHP-Syntaxprüfung erfolgreich.
