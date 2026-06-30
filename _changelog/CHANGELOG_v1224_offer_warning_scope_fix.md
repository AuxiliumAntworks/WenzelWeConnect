# v1224 – Angebotsseite: Warnungen bei Kundendaten und Bearbeitungs-Override behoben

## Behoben
- `Undefined array key "email"` und `Undefined array key "phone"` in der Angebotsdetail-/Angebotsbearbeitungslogik behoben.
- Kundendaten werden nach unterschiedlichen SELECT-Varianten vereinheitlicht (`email`/`phone` sowie `customer_email`/`customer_phone`).
- Ansprechpartner-E-Mail im Kundenkontaktblock wird nur noch über abgesicherte Werte ausgegeben.
- `$sentEditOverride` wird bei Formularausgaben zusätzlich mit `!empty()` abgesichert.
- `$sentEditQuerySuffix` wird bei Aktionslinks zusätzlich mit Fallback `?? ''` ausgegeben.

## Prüfung
- PHP-Syntaxprüfung für alle PHP-Dateien erfolgreich.
