# README v476 – Ansprechpartner-Baustein

## Änderung

Der Baustein „Ansprechpartner“ wird in der PDF-Ausgabe jetzt hierarchisch aufgebaut:

```text
Abteilung
- Rolle
-- Ansprechpartner alphabetisch
```

## Beispiel

```text
Stückgut
- Innendienst
-- Heike Pammer
- Außendienst
-- Werner Moritz

Schiene
- Innendienst
-- ...
```

## Datenbasis

- Abteilung/Bereich: bevorzugt aus `wenzel_contact_areas`
- Rolle: bevorzugt aus `wenzel_contact_roles`
- Ansprechpartner: aus `wenzel_contacts.name`, alphabetisch je Rolle

## Kompatibilität

Bestehende Datenstände bleiben kompatibel:

- Wenn keine `area_id` vorhanden ist, wird auf `wenzel_contact_departments` zurückgegriffen.
- Wenn keine `role_id` vorhanden ist, wird auf `assignment_role` bzw. `role_title` zurückgegriffen.
- Historische Rollenwerte wie „Innendienst“/„Außendienst“ im Abteilungsfeld werden nicht als Abteilungsüberschrift verwendet.
