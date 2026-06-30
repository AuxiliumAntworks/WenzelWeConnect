# v376 – Leistungen: Laufzeit und Staffeldatenbasis

## Geändert
- Zentrale Leistungen um Feld **Laufzeit** erweitert.
- Zentrale Leistungen um optionale **Staffel-Datenbasis** erweitert.
- Migration `092_service_options_runtime_scale.sql` ergänzt:
  - `offer_service_options.transit_time`
  - `offer_service_options.scale_json`
- Adminseite `/admin/offers/services` erweitert:
  - Laufzeit in Liste und Formular
  - Staffel-Datenbasis als Zeilenformat `Bezeichnung | Laufzeit | Aufpreis/Hinweis | Hinweis`
- Angebotsbausteine Laufzeiten/Zusatzleistungen zeigen die Laufzeit in Admin- und PDF-Ausgabe mit an.

## Ziel
Die Leistungsdatenbasis bleibt zentral und gemeinsam für Laufzeiten und Zusatzleistungen verwendbar. Die Staffelstruktur ist bewusst allgemein gehalten, damit spätere Import- und Preislogiken darauf aufbauen können.
