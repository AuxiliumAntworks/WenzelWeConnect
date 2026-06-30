# v589 – Verlaufseintrag speichern

- Verlaufseinträge werden direkt über `/admin/leads/show` gespeichert.
- Separater POST-Endpunkt bleibt aus Kompatibilitätsgründen erhalten.
- Verhindert verlorene POST-Requests durch Rewrite-/Slash-Weiterleitungen.
- Eindeutiger Submit-Button „Verlaufseintrag speichern“ ergänzt.
- Leere Eingaben führen mit sichtbarer Meldung zurück zum Eingabeformular.
