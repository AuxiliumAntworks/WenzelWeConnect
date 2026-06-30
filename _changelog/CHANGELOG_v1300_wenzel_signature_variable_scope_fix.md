# v1300_wenzel_signature_variable_scope_fix

## Behoben

- `{wenzel.signatur.innendienst}` bleibt nicht mehr leer, wenn der Innendienst im Angebot zwar ausgewählt ist, aber im Kontakt-/Ansprechpartner-Baustein nicht separat im PDF angedruckt werden soll.
- `{wenzel.signatur.aussendienst}` wurde analog korrigiert.
- Signaturvariablen verwenden jetzt bewusst die im Angebot gewählten Rollen `processor` und `sales`, unabhängig von `show_on_pdf`/`show_on_offer` des Kontaktbausteins.

## Ergänzt

- Empfohlene Schreibweisen mit doppelten Klammern:
  - `{{wenzel_signatur_innendienst}}`
  - `{{wenzel_signatur_aussendienst}}`
- Kompatible Alias-Schreibweisen bleiben erhalten:
  - `{wenzel.signatur.innendienst}`
  - `{wenzel.innendienst.signatur}`
  - `{wenzel.signature.processor}`
  - `{wenzel.signatur.aussendienst}`
  - `{wenzel.aussendienst.signatur}`
  - `{wenzel.signature.sales}`
- Zusätzlich werden auch doppelt geklammerte Dot-Aliasse unterstützt:
  - `{{wenzel.signatur.innendienst}}`
  - `{{wenzel.signatur.aussendienst}}`

## Technischer Hinweis

Die neue Hilfsfunktion `offer_wenzel_contact_for_signature_variable()` nutzt zuerst `offer_wenzel_contact_assignment_by_role()` und fällt erst danach auf die alte PDF-gefilterte Kontaktlogik zurück.

Build-ID: `v1300_wenzel_signature_variable_scope_fix`
