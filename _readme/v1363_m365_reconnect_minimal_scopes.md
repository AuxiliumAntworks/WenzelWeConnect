# Installation und Prüfung v1363

## Zweck

Die Erneuerung einer normalen Microsoft-Mailbox darf keine Shared-Mailbox-Berechtigungen anfordern, nur weil diese Scopes in einem älteren Token gespeichert waren.

## Installation

1. Paket vollständig einspielen.
2. Keine Datenbankmigration erforderlich.
3. Unter `Leads → Microsoft-Mailkonten` bei der betroffenen Verbindung „Verbindung erneuern“ wählen.
4. Dasselbe Microsoft-Konto auswählen.

## Erwartetes Verhalten

### Normale persönliche Mailbox

Es werden nur die tatsächlich benötigten persönlichen Mail- und gegebenenfalls Kalenderrechte angefordert. `Mail.Read.Shared` und `Mail.Send.Shared` erscheinen nicht.

### Verbindung mit aktiv konfigurierter Shared Mailbox

Shared-Rechte werden nur dann angefordert, wenn bei dieser Verbindung tatsächlich mindestens eine aktive Shared Mailbox zum Lesen oder Senden konfiguriert ist.

### Falsches Konto ausgewählt

Der Callback bricht mit einer verständlichen Meldung ab und überschreibt die bestehende Verbindung nicht.

## Hinweis

Die separate Aktion „Shared-Mailbox-Funktionen freigeben“ bleibt unverändert erhalten und ist weiterhin der bewusste Weg, Shared-Mailbox-Rechte erstmals zu aktivieren.
