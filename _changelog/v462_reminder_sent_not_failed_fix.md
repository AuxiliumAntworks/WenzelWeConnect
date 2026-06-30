# v462 Reminder: Versand nicht mehr als Fehler werten

Problem:
- Der Außendienst-Reminder wurde tatsächlich versendet.
- Danach wurde dennoch `0 gesendet · 1 Fehler` angezeigt.

Ursache:
- Nach erfolgreicher Mailübergabe konnten nachgelagerte Aktionen wie Angebots-Update oder Mail-Log einen Fehler werfen.
- Dieser Folgefehler wurde bisher als Versandfehler gezählt, obwohl die Mail bereits raus war.

Fix:
- Sobald `wenzel_send_mail_text()` erfolgreich zurückkommt, zählt der Reminder als gesendet.
- Fehler beim Aktualisieren von Reminder-Feldern oder beim Schreiben des Mail-Logs werden nur noch als Warnung im Last-Error-Feld gespeichert.
- Kunden- und Außendienst-Reminder wurden gleich abgesichert.
