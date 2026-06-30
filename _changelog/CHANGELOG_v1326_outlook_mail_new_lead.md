# v1326 – Neuen Lead aus Outlook-E-Mail erstellen

- Neuer Lead-Unterpunkt **E-Mail einlesen**.
- Zeigt die letzten Outlook-Posteingangsmails und unterstützt Microsoft-Graph-Suche.
- Aktion **Als Lead übernehmen** öffnet eine Prüfmaske.
- Absender wird über exakte Ansprechpartner-/Kunden-E-Mail erkannt; bei eindeutiger Firmen-Domain wird ein Vorschlag gesetzt.
- Öffentliche Mail-Domains werden nicht automatisch zugeordnet.
- Leadart ist `Mail`, Status standardmäßig `Offen`, Verantwortlicher standardmäßig der angemeldete User.
- Betreff, Empfangszeit, Mailtext und optional echte Dateianhänge werden übernommen. Inline-Signaturbilder werden nicht als Dokumente gespeichert.
- Originalmail wird als Lead-Verlaufseintrag protokolliert.
- Doppelte Anlage derselben Outlook-Mail wird über `source=outlook_mail` und eine stabile gehashte Source-Referenz verhindert.
- Bestehender Outlook-Eingang für Kalenderereignisse wurde im Menü klarer in **Outlook-Termine** umbenannt.
- Keine Datenbankmigration erforderlich.

Build-ID: `v1326_outlook_mail_new_lead`
