# Gesperrte Angebote: ursprüngliche Buttons ohne Funktion (27.11.2026)

**Auftrag:** Die Buttons „Bearbeiten gesperrt“ und „Entfernen gesperrt“ entfallen. Bei gesperrtem Angebot bleiben die ursprünglichen Buttons sichtbar, haben aber keine Funktion.

**Entscheidungen 27.11.2026:** Gilt für alle Mandanten. „Fracht gesperrt“ wird ebenfalls durch den ursprünglichen Button „Fracht“ ohne Funktion ersetzt.

**Umsetzung:** In `app/Views/offers/show.php` stehen im gesperrten Zweig der Bausteinliste jetzt Stift, Fracht (nur bei Frachtmatrix) und Papierkorb als `span` ohne Linkziel, mit `uk-disabled` und `aria-disabled="true"`. Der Tooltip nennt den Sperrgrund. Die Aktionsspalte verwendet wie im normalen Zustand `w-offer-block-actions`. Das vorhandene Sperrstyling (grau, `pointer-events:none`) bleibt unverändert. Ohne Bearbeitungsrecht erscheinen weiterhin keine Buttons.

**Prüfung:** Syntax geprüft, `tests/offer_block_overview_test.php` ergänzt, Browserprüfung auf Desktop und Mobil lokal. Nachweise und Grenzen stehen in `angebot-gesperrte-buttons-upload.json`. Produktiv ist die Änderung noch nicht geprüft.

**Sicherung:** `~/WeConnect-Sicherungen/angebot-gesperrte-buttons-20261127/` (Stand vor der Änderung, gleich dem Server per Hash).
