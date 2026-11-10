# Gemeinsamer Kundennummernkreis, Nummernkreis-Speicherfehler, Schreibtisch wiederhergestellt (09.11.2026)

## Befunde (lesend belegt)

1. **Kundennummern: falsche Erfolgsmeldung und Schreiben in fremde Zeile.**
   - Um 13:40 wurde in den Reitern WeCombi und GlobalMind das Kundenpräfix `K` gespeichert.
   - Präfixe sind je Nummernart über alle Mandanten eindeutig (Index `kind,prefix`). `K` gehört Wenzel.
   - Die Seite hat „gespeichert“ protokolliert. `INSERT … ON DUPLICATE KEY UPDATE` hat dabei aber die **Wenzel-Zeile** `tenant_number_ranges(1,customers)` aktualisiert: nächster Wert 1, Revision 7.
   - Für GlobalMind entstand kein Kundenkreis. Der Fehler tritt nur bei der Ersteinrichtung einer Nummernart auf. Bei einer schon vorhandenen Zeile meldet die Seite „Präfix bereits vergeben“.
   - Wirkung auf den Betrieb: keine. Die Spiegelzeile liest niemand. Der echte Wenzel-Kundenzähler (`offer_settings`, 15828) ist unverändert.
2. **Kundennummern sind faktisch schon gemeinsam.** Alle Stellen, die Kundennummern vergeben, nutzen den bisherigen Zähler `K`: Kundenformular, Importe, Shippingnet. Die mandanteneigenen Kundenkreise liest kein Ablauf.
3. **Schreibtisch.**
   - Das parallele Paket „schreibtisch-mandanten“ (`_manual/schreibtisch-mandanten.md`) hat um 12:41 `TenantAreaBoundary::PERSONAL_WORKSPACE` ergänzt und hochgeladen.
   - Das Paket „mandanten-backend-darstellung“ hat die Datei mit einem älteren Arbeitsstand überschrieben (Fehler des Agenten: Hashabgleich falsch zugeordnet). Upload 12:24 UTC.
   - Folge: In WeCombi meldete der Schreibtisch „Sitzung abgelaufen …“.
   - Der anschließende Nachtrag „Schreibtisch ausblenden“ widersprach der parallelen Nutzerentscheidung.

## Entscheidungen (Nutzer, 09.11.2026)
- Kundennummern sind für alle Mandanten gleich, mit gleichem Präfix.
- Darstellung in weiteren Mandanten: **nur anzeigen**, Pflege im Mandanten Wenzel Logistics GmbH.

## Umsetzung
- `TenantOfferNumberingSettings`:
  - In Mandanten außer dem Altmandanten (`tenant_operation_primary`) zeigt der Abschnitt „Kundennummern“ den gemeinsamen Kreis aus `offer_settings`. Beim Speichern wird dort kein Kundenkreis geschrieben, auch nicht bei manipulierten Formularwerten.
  - Nummernkreise werden je Mandant gezielt geschrieben (`UPDATE` der eigenen Zeile bzw. `INSERT`). Eine Präfixkollision führt zur Meldung „Dieses Präfix ist für den Nummernkreis bereits vergeben.“ und zum vollständigen Rollback. Die Zeile eines anderen Mandanten wird nie mehr geändert.
- Ansicht `settings/tenant-offer-numbering.php`: In weiteren Mandanten sind die Kundenfelder schreibgeschützt und ohne Formularnamen. Darüber steht der Hinweis „Gemeinsamer Kundennummernkreis aller Mandanten, Pflege im Mandanten …“.
- `TenantAreaBoundary`: `PERSONAL_WORKSPACE` ist wiederhergestellt, zusammen mit `PERSONAL_MAIL` und `/system/tenant-design-media`.
- `WorkspaceRenderer`: auf den Originalstand zurückgesetzt. Der Nachtrag „Schreibtisch ausblenden“ ist zurückgenommen. Damit sind Schreibtisch und Schnellsuche, inklusive Kopfknöpfe, in jedem Mandanten wieder sichtbar.

## Prüfung
Siehe `kundennummern-schreibtisch-upload.json`. Die Sichtprüfung nach dem Upload ist offen.

## Nicht bereinigt
Die Wenzel-Spiegelzeile (Kunden) und die WeCombi-Zeile `WECOMBI-K` bleiben stehen. Sie sind wirkungslos. Die Wenzel-Zeile wird beim nächsten Speichern im Wenzel-Reiter auf den echten Zähler gesetzt. Eine Bereinigung wäre eine Migration und ist nicht beauftragt.
