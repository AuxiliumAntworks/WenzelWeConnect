# v1054 – Zusatzleistungen korrekt als Logistik-Subbaustein

- Korrigiert die Strukturklassifikation von `surcharge.additional_services`.
- Zusatzleistungen werden vor der allgemeinen `surcharge.*`-Regel erkannt und daher als `road_additional` klassifiziert.
- Bestehende Angebote mit `structure_area=charges_surcharge` und leerem `structure_parent_id` werden beim nächsten Strukturabgleich automatisch dem positionsmäßig passenden Logistik-Überbaustein zugeordnet.
- Die automatische Nummerierung erzeugt daraus den nächsten Unterpunkt, z. B. `1.4`, statt eines eigenständigen Hauptpunkts `2`.
- Inhalte bestehender Zusatzleistungsbausteine bleiben erhalten.
- Mehrkosten, Längenzuschläge und andere echte Zuschlagsbausteine bleiben eigenständige Hauptpunkte.
