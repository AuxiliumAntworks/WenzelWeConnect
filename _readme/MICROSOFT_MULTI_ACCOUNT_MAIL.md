# Microsoft-Mehrkonten, Shared Mailboxes und Leads

## Architektur

Kontoverbindung, Lesepostfach und Versandabsender sind getrennte Entitäten.

- Ein WeConnect-Benutzer kann mehrere Microsoft-Konten verbinden.
- Je Verbindung existiert mindestens das persönliche Postfach.
- Shared Mailboxes werden administriert und der jeweiligen Kontoverbindung zugeordnet.
- Beim E-Mail-Import werden Konto, Postfach und Ordner gewählt.
- Beim Versand wird unabhängig davon ein zulässiger Absender gewählt.

## Berechtigungsprofile

### 1. Standard-Verbindung

Die bestehende Verbindung bleibt unverändert und verwendet das bereits bewährte Profil:

- `User.Read`
- `Mail.Read`
- `Calendars.ReadWrite`
- `MailboxSettings.ReadWrite`
- OpenID-/Offline-Zugriff

Bestehende Benutzer müssen diese Verbindung nicht neu freigeben.

### 2. Zusätzliches persönliches Mailkonto

Nur wenn ein Benutzer bewusst ein weiteres Mailkonto für Lesen und Graph-Versand verbindet, werden angefordert:

- `Mail.Read`
- `Mail.Send`

### 3. Shared-Mailbox-Funktionen

Nur über die ausdrückliche Aktion „Shared-Mailbox-Funktionen freigeben“ werden zusätzlich angefordert:

- `Mail.Read.Shared`
- `Mail.Send.Shared`

Je nach Microsoft-Entra-Richtlinie des Unternehmens kann dafür eine Administratorgenehmigung erforderlich sein. Zusätzlich benötigt der Benutzer in Exchange Online die konkrete Berechtigung `Send As` oder `Send on behalf` für die jeweilige Shared Mailbox.

## Token-Erneuerung

Beim Erneuern eines Access-Tokens wird kein `scope`-Parameter übertragen. Dadurch bleiben exakt die ursprünglich genehmigten Berechtigungen erhalten; eine Standard-Verbindung kann nicht unbemerkt um Mail- oder Shared-Mailbox-Rechte erweitert werden.

## Leads → E-Mail einlesen

Vor dem Laden der Nachrichten werden gewählt:

1. Microsoft-Konto
2. persönliches Postfach oder Shared Mailbox
3. Ordner

Die Auswahl wird je Benutzer gespeichert. Konto, Mailbox, Ordner, Message-ID, Internet-Message-ID und Conversation-ID werden beim Import protokolliert.

## Versand

Die Absenderauswahl ist im Angebotsversand und bei internen Lead-Mails integriert. Ein Postfach wird nur angeboten, wenn das verbundene Konto die exakt erforderlichen Scopes besitzt.

## Shared Mailboxes

Microsoft Graph stellt keine vollständige Liste aller Mailboxen bereit, für die ein Benutzer delegierte Rechte besitzt. Shared Mailboxes werden daher unter `Leads → Microsoft-Mailkonten` eingetragen.

- Lesezugriff wird sofort mit einem Graph-Aufruf geprüft.
- Send As / Send on behalf wird beim ersten echten Versand durch Exchange geprüft.
- Ohne vorherige optionale Shared-Freigabe bleibt das Eingabeformular deaktiviert.

## Sicherheit

Access- und Refresh-Tokens werden mit AES-256-GCM verschlüsselt. Als Schlüsselbasis dient der globale Anwendungsschlüssel. Ein dauerhaft gesetzter `APP_KEY` ist erforderlich.
