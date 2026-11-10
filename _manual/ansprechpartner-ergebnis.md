# Ergebnisseite „Ansprechpartner anlegen“ aus der Angebotsmaske (06.11.2026)

Auftrag: Nach dem Anlegen eines Ansprechpartners über „Neuen Ansprechpartner anlegen“ (öffnet eigenen Tab) soll erkennbar
sein, ob es geklappt hat, und es soll einen Button „Fenster schließen“ geben.

Umsetzung:
- Ergebnis über den gemeinsamen Hinweis `App\Admin\Ui::alert` (`wc-alert`, Icon + Titel, `role="status"` bzw. `role="alert"`):
  - Erfolg: „Ansprechpartner gespeichert“ mit Unternehmensname und Hinweis zur Auswahl über die Livesuche.
  - Fehler: „Ansprechpartner nicht angelegt“ – bei fehlendem Unternehmen sowie bei fehlender Berechtigung beim Speichern
    (bisher reiner Text ohne Layout, HTTP 403 bleibt).
- Button „Fenster schließen“ (Primäraktion) mit neuem gemeinsamen Skript `public/assets/admin/window-close.js`
  (`data-window-close`). Lässt der Browser das Schließen nicht zu, erscheint „Bitte diesen Tab manuell schließen.“
- Validierungsfehler beim Speichern bleiben unverändert im Formular. Formular, Felder, Rechte, Speichern unverändert.
- Skriptversion über Inhalts-Hash (`?v=`), keine Migration.

Prüfung (lokal, Testseiten mit synthetischen Daten): `tests/offer_customer_contact_result_browser_test.js` – Erfolg, Fehler,
kein Unternehmen; 1440/390 px ohne horizontalen Überlauf; Tab über Link `target=_blank rel=noopener` geöffnet und nach
Weiterleitung per Button geschlossen (Chrome). Screenshots: `nachweise/ansprechpartner-ergebnis-20261106/`.

Offen: produktive Sichtprüfung nach Upload (normales Neuladen; Schließen im tatsächlich verwendeten Browser, Safari nicht geprüft).
Uploadliste: `ansprechpartner-ergebnis-upload.json`.
