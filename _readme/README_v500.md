# v500 – Button „Trotzdem bearbeiten“ ergänzt

## Änderung

In der Sperr-/Warnbox für bereits an den Kunden gesendete Angebote gibt es wieder den Button:

**Trotzdem bearbeiten**

## Verhalten

Der Button zeigt bewusst die Warnung an:

- Kunde hat dieses Angebot bereits erhalten.
- Änderungen können zu Abweichungen zwischen Kundenstand und internem Stand führen.
- Empfohlen bleibt: neue Version anlegen oder Angebot duplizieren.

## Umsetzung

- Button in `wenzel_offer_block_lock_warning_html()` ergänzt.
- `confirm_sent_block_edit=1` als explizite Ausnahme ergänzt.
- Angebotsseite kann nach bewusster Bestätigung die Bausteinaktionen wieder freigeben.
- Bausteinbearbeitungsformular übernimmt die Bestätigung als Hidden Field.

## Wichtig

Die Standardlogik bleibt gesperrt. Bearbeiten ist nur nach ausdrücklicher Bestätigung möglich.
