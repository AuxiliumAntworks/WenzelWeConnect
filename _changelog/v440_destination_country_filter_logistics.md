# v440 – Länderlogik aus Destinationen für Frachtkosten und Zusatzleistungen

## Neu
- Das Empfängerland wird aus dem Baustein **Destinationen** gelesen.
- Im Frachtkosten-Baustein werden nur noch aktive Tarifmatrizen angezeigt, deren `country_code` dem Empfängerland entspricht.
- Auch die separate Frachtkosten-Seite `/admin/offers/freight` filtert die Matrixauswahl nach dem Empfängerland.
- Zusatzleistungen werden nach Empfängerland gefiltert.
- Leistungen mit mehreren Ländern werden in allen passenden Ländern angezeigt.
- Leistungen ohne Länderzuordnung bleiben als globale Leistungen verfügbar.

## Technische Absicherung
- Serverseitige Prüfung beim Einfügen einer Matrix ergänzt: Eine Matrix mit abweichendem Land kann nicht per manipuliertem POST übernommen werden.
- Laufzeiten-/Leistungs-Auswahl nutzt dieselbe Länderfilterlogik, damit die zentrale Leistungsdatenbasis konsistent bleibt.
