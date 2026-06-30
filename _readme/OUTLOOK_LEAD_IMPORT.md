# Outlook → Lead

Der bestehende Cronjob beziehungsweise Microsoft-Graph-Webhook liest neue Ereignisse aus dem Kalender „Wenzel Offer“ ein.

Neue Ereignisse ohne vorhandene Lead-Verknüpfung erscheinen unter:

`/admin/leads/outlook-inbox`

Dort müssen mindestens Kunde, Leadart und Betreff bestätigt werden. Danach wird ein regulärer Lead erzeugt und das Outlook-Ereignis über seine Event-ID verknüpft.
