# v1223 – Angebotsübersicht: PHP-Warnungen bereinigt

## Behoben
- `Undefined variable $sentEditOverride` auf der Angebotsdetail-/Übersichtsseite beseitigt.
- `Undefined array key "email"` und `Undefined array key "phone"` bei Kundendatenkarten beseitigt.

## Technische Ursache
- Nach dem Refresh-SELECT der Angebotsdaten wurden Kundendaten als `customer_email` und `customer_phone` aliasiert.
- Die Ausgabe verwendete anschließend weiterhin `email` und `phone`.
- Zusätzlich wurde `$sentEditOverride` in Formular-Ausgaben verwendet, aber auf dieser Route nicht initialisiert.

## Technische Änderung
- `$sentEditOverride` und `$sentEditQuerySuffix` werden auf `/admin/offers/show` sauber initialisiert.
- Kundendatenkarte verwendet robuste Fallbacks: `customer_email/customer_phone` vor `email/phone`.
- Leere Kundendaten werden als `—` ausgegeben, ohne PHP-Warning.

## Prüfung
- PHP-Syntaxprüfung für alle PHP-Dateien erfolgreich.
