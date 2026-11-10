# Aktivierung Mandantendesign (`TENANT_DESIGN_PARAMETERS`) – 06./09.11.2026

## Ausgangslage

- Produktiv war `TENANT_DESIGN_PARAMETERS` nicht gesetzt (früheres Abschalten nicht dokumentiert); Tabellen und Profile vorhanden (Grundwert 193, Wenzel 192 Schlüssel, Stand 13.10.2026).
- Bei eingeschaltetem Schalter lesen Angebots-PDF (Fußzeile, Linien, Kundenlogo-Grenzen, Matrixabstände, Ziel-Icons), Mail-Logo, WeMail-Darstellung und Kartenkreisfarbe aus dem Profil; die fünf Design-Seiten pflegen nur noch Profile.
- Lesender Vergleich (06.11.2026, Nachweis `nachweise/mandantendesign-aktivierung-20261106/vergleich-profil-bisher.md`): 10 inhaltliche Abweichungen Profil ↔ heutige Einstellungen (u. a. Fußzeile mit vorangestelltem Euro-Hinweis, Kundenlogo 60 statt 18 mm, fehlende Linien-/Abstands-/Iconwerte).

## Entscheidung und Ablauf

- Nutzerentscheidung 06.11.2026: heutige Werte übernehmen; Freigabe für SQL-Abgleich und `.env`-Zeile (Server und lokal).
- Lokale Projekt-`.env`: `TENANT_DESIGN_PARAMETERS=1` ergänzt (06.11.2026).
- **Befund 09.11.2026:** Schalter produktiv bereits aktiv, Abgleich-SQL noch nicht ausgeführt (Profil Revision 4). Wie die Zeile auf den Server kam (Nutzer oder automatische Übertragung des Projektordners, vgl. Befund 06.11.2026), ist nicht geklärt. Zwischen 06.11. 10:01 und 09.11. 07:58 entstanden 8 archivierte Wenzel-PDFs (7 versendet): WEL26-00870 (freigegeben und versendet), WEL26-00873, -00874, -00875, -00876, -00877, -00881. Ob sie die Profilwerte (Fußzeile mit Euro-Hinweis, Kundenlogo bis 60 mm) enthalten, ist nicht geprüft.
- 09.11.2026: Abgleich `mandantendesign-abgleich-wenzel-2026-11-06.sql` vom Nutzer ausgeführt; lesend nachgeprüft: Wenzel-Profil Revision 5, 10/10 Werte exakt, keine inhaltlichen Abweichungen mehr zu den bisherigen Einstellungen.

## Rückweg

`TENANT_DESIGN_PARAMETERS=1` aus der `.env` entfernen (sofort wirksam). Profilrücknahme und Sicherung: `../WeConnect-Sicherungen/20261106-mandantendesign-aktivierung/`.

## Offen

- Sichtprüfung der Design-Seiten mit Mandantenreitern, eines Wenzel-PDFs und einer Wenzel-Mail.
- Prüfung der 8 PDFs (Fußzeile, Kundenlogo) und Entscheidung über eine Korrektur an Kunden.
