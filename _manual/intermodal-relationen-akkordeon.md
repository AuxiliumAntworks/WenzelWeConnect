# Intermodal-Relationen als Akkordeon, kompaktere Bausteinbearbeitung (05.11.2026)

Auftrag: kompaktere Darstellung der Intermodal-Bausteinbearbeitung und Akkordeon je Relation.

## Nutzerentscheidungen (05.11.2026)

- Jede Komplettladung-Relation ist ein `wc-accordion`. Der Kopf zeigt „Relation N“ und die Kurzinfo
  „Startterminal → Zielterminal · Lademittel · n Preise“, die im Browser nachgeführt wird.
- Startzustand: Gespeicherte Relationen sind eingeklappt, neue oder vorbelegte Relationen aufgeklappt.
  Pflichtfeldfehler öffnen die Relation vor dem Fokussieren. Serverfehler „Relation N: …“ öffnen Relation N,
  andere Fehler alle Relationen.
- „Relation entfernen“ steht unten im Inhalt (keine Aktion im Akkordeonkopf).
- Kompakte Zeilen: Start-/Zielterminal + vice versa; Lademittel, Anzahl, Beladung, Beschreibung, Regellaufzeit;
  ADR-Text, Zuschlag, Zuschlag in, Anzeige im PDF; ADR, B2C, Aviso, Lademitteltausch.
- Vor-/Nachlauf nur im Intermodal-Baustein: Absender und Empfänger nebeneinander, Adressfelder in zwei
  Zeilen, niedrigeres Lade-/Entladezeitenfeld. Der gemeinsame Adresseditor (Spot-Anfrage) bleibt unverändert.

Umbrüche über Container-Queries auf die tatsächliche Formularbreite (48/56/64 rem), darunter die bisherige Anordnung.

## Stand

Lokal geprüft, im Projektordner bereitgestellt, nicht hochgeladen. Uploadliste
`intermodal-relationen-akkordeon-upload.json`, Sicherung `../WeConnect-Sicherungen/20261105-intermodal-relationen-akkordeon/`,
Nachweise `nachweise/intermodal-relationen-akkordeon-20261105/`. Offen: Produktivprüfung nach Upload.
