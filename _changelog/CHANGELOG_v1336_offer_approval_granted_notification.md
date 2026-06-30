# Changelog v1336 – Benachrichtigung nach Freigabe

## Neu

- Nach erteilter Angebotsfreigabe wird automatisch eine E-Mail versendet.
- Primärer Empfänger ist der Benutzer, der die Freigabe angefordert hat.
- Der im Angebot zugeordnete Außendienst wird zusätzlich in CC informiert, sofern eine andere gültige E-Mail-Adresse hinterlegt ist.
- Gleiche E-Mail-Adressen werden dedupliziert und nur einmal angeschrieben.
- Ist nur einer der beiden Empfänger verfügbar, wird die Benachrichtigung ausschließlich an diesen versendet.
- Die Mail enthält Angebotsnummer, Kunde, Angebotstitel, Freigeber, Freigabekommentar und direkten Link zur Freigabeseite.
- Die Vorlage ist unter **Einstellungen → Mailvorlagen → Freigabeprozess → Freigabe erteilt** administrierbar.
- Archiv-BCC, zentraler Mailtransport, Absender und Reply-To werden aus den bestehenden Maileinstellungen übernommen.

## Prozesssicherheit

- Die erteilte Freigabe bleibt auch dann bestehen, wenn der Mailversand technisch fehlschlägt.
- Versandfehler werden im Angebots-Mailprotokoll, im Freigabeprotokoll und im Audit-Log dokumentiert.
- Bereits freigegebene Angebote erzeugen bei erneutem Klick keine doppelte Benachrichtigung.
- Im Versand-/Abstimmungsprotokoll wird neben dem Hauptempfänger nun auch CC angezeigt.

## Technik

- Neue Mailfunktion `wenzel_offer_approval_granted_mail()`.
- Neue Einstellungen `offer_approval_granted_subject` und `offer_approval_granted_body`.
- Migration `158_offer_approval_granted_notification.sql`.
- Keine Änderung an bestehenden Kundensendungen oder Freigabeanforderungsmails.
