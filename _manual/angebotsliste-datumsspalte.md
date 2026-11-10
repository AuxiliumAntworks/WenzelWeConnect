# Angebotsliste: Datumsspalte mit Widerrufszusatz (09.11.2026)

**Fehlerbild:** In `/system/offers` war die Tabelle breiter als ihre Karte; „Status / Aktion“ und die Aktionsbuttons waren rechts abgeschnitten.

**Festgestellte Ursache:** Seit 06.11.2026 wurde der Widerrufszusatz mit Komma an „gültig bis …“ angehängt. Diese Zeile darf nicht umbrechen (`.w-offer-list-valid-until { white-space: nowrap }`). Ein einziges gekennzeichnetes Angebot auf der Seite verbreitert deshalb die Datumsspalte aller Zeilen. Auf Seite 1 betrifft das produktiv WEL26-00869 („und bis auf Widerruf“, lesend geprüft). In der Nachbildung wuchs die Spalte von 150 px auf 273 px, die Tabelle lief über. Die Browserprüfung vom 06.11. hatte nur den Seitenüberlauf geprüft, nicht den Überlauf innerhalb der Tabellenkarte.

**Korrektur:** Der Zusatz steht als eigene kleine Zeile unter „gültig bis …“ und darf umbrechen. Damit bleibt er wie festgelegt ein „kleiner Zusatz am Gültig-bis-Datum“. Die Mobilkarte hatte ihn bereits als eigene Zeile und ist unverändert. Gilt für beide Listen über den gemeinsamen Baustein `app/Views/offers/list-table.php`.

**Prüfung:** Siehe `angebotsliste-datumsspalte-upload.json`. Mit der Korrektur passt die Karte bei 1466 und 1280 px. Geprüft wurde mit einem kurzen und einem langen Zusatztext sowie 7 Disponenten.

**Offen / nicht Teil dieser Korrektur:**
- Bei 7 oder mehr Disponenten wird die Spalte „D“ breiter, weil die Avatare nicht umbrechen. Unter ca. 1300 px Breite läuft die Tabelle dann weiterhin über; das bestand schon vor dem 06.11.
- Auf Mobil überlappt die Team-Zeile bei 7 Disponenten das „Bis“-Datum. Auch das bestand schon vorher.
- Beides ist eine Designentscheidung und wartet auf die Rückmeldung des Nutzers.
