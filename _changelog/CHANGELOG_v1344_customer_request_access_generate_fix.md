# v1344 – Fehler 500 bei Kundencode-Generierung behoben

## Korrekturen
- Unbehandelte Ausnahme bei fehlendem, zu kurzem oder noch nicht angepasstem `APP_KEY` beseitigt.
- Der Anfragezugang initialisiert nun einmalig einen dauerhaft gespeicherten, kryptografisch sicheren Schlüssel in `offer_settings`.
- Ist bereits ein gültiger `APP_KEY` vorhanden, wird die bisherige Schlüsselableitung übernommen. Bereits erzeugte Kundencodes bleiben dadurch gültig.
- Parallele Erstinitialisierungen sind abgesichert; verwendet wird immer der tatsächlich gespeicherte Schlüssel.
- Die Endpunkte zum Generieren und Speichern des Anfragezugangs besitzen jetzt eine vollständige Fehlerbehandlung.
- Statt einer generischen Fehler-500-Seite erscheint im Kundenprofil eine Fehlerreferenz; technische Details werden unter derselben Referenz protokolliert.

## Datenbank
- Keine neue Migration erforderlich.
- Der interne Schlüssel `customer_request_access_crypto_secret` wird bei der ersten Nutzung automatisch in `offer_settings` angelegt.

Build-ID: `v1344_customer_request_access_generate_fix`
